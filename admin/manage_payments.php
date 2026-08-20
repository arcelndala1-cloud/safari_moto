<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);

// Authentication & RBAC Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit();
}
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../user/dashboard.php");
    exit();
}

$error = "";
$success = "";

// --------------------------------------------------------------------------
// HANDLE PAYMENT CONFIRMATION (For Cash Payments)
// --------------------------------------------------------------------------
if (isset($_POST['confirm_payment'])) {
    $payment_id = intval($_POST['payment_id']);
    
    // Fetch details to update the corresponding booking
    $stmt = $conn->prepare("SELECT booking_id FROM payments WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $pay = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($pay) {
        $booking_id = $pay['booking_id'];
        
        $conn->begin_transaction();
        
        // Confirm the payment and keep the booking ledger in sync.
        $stmtPay = $conn->prepare("UPDATE payments SET payment_status = 'Paid', confirmed_at = NOW() WHERE id = ? AND payment_status = 'Pending'");
        $stmtPay->bind_param("i", $payment_id);
        $stmtPay->execute();
        $stmtPay->close();
        
        // Update booking payment status to Paid
        $stmtBook = $conn->prepare("UPDATE bookings SET payment_status = 'Paid', booking_status = CASE WHEN booking_status = 'Pending' THEN 'Approved' ELSE booking_status END WHERE id = ?");
        $stmtBook->bind_param("i", $booking_id);
        $stmtBook->execute();
        $stmtBook->close();

        // Fetch vehicle_id and booking_status to perform automatic transition
        $stmtDetail = $conn->prepare("SELECT vehicle_id, booking_status FROM bookings WHERE id = ? LIMIT 1");
        $stmtDetail->bind_param("i", $booking_id);
        $stmtDetail->execute();
        $booking = $stmtDetail->get_result()->fetch_assoc();
        $stmtDetail->close();

        if ($booking && $booking['booking_status'] === 'Pending') {
            // Update booking status to Approved
            $stmtUpdate = $conn->prepare("UPDATE bookings SET booking_status = 'Approved' WHERE id = ?");
            $stmtUpdate->bind_param("i", $booking_id);
            $stmtUpdate->execute();
            $stmtUpdate->close();
            
            // Set vehicle to 'rented'
            $stmtVeh = $conn->prepare("UPDATE vehicles SET status = 'rented' WHERE id = ?");
            $stmtVeh->bind_param("i", $booking['vehicle_id']);
            $stmtVeh->execute();
            $stmtVeh->close();
        }
        
        if ($conn->commit()) {
            $stmtUser = $conn->prepare("SELECT b.user_id, u.email, u.username, v.vehicle_name FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.id=? LIMIT 1");
            $stmtUser->bind_param("i", $booking_id);
            $stmtUser->execute();
            $paidBooking = $stmtUser->get_result()->fetch_assoc();
            $stmtUser->close();
            if ($paidBooking) {
                sr_notify($conn, intval($paidBooking['user_id']), null, 'Payment confirmed', 'Payment for ' . $paidBooking['vehicle_name'] . ' has been confirmed.');
                sr_send_email($conn, intval($paidBooking['user_id']), $paidBooking['email'], 'Safari Moto payment confirmed', "Hello {$paidBooking['username']}, your payment for {$paidBooking['vehicle_name']} has been confirmed.");
            }
            sr_log_admin($conn, $_SESSION['user_id'], 'Payment confirmed', 'Payment #' . $payment_id);
            $success = "Payment receipt confirmed and booking approved successfully!";
        } else {
            $conn->rollback();
            $error = "Transaction failed. Payment status could not be verified.";
        }
    } else {
        $error = "Payment record not found.";
    }
}

// --------------------------------------------------------------------------
// HANDLE REFUND PROCESSING
// --------------------------------------------------------------------------
if (isset($_POST['process_refund'])) {
    $refund_id = intval($_POST['refund_id']);
    $stmt = $conn->prepare("UPDATE refunds SET status='Processed', processed_at=NOW() WHERE id=? AND status='Pending'");
    $stmt->bind_param("i", $refund_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $stmt->close();
        $stmt = $conn->prepare("SELECT r.*, u.email, u.username FROM refunds r JOIN users u ON r.user_id=u.id WHERE r.id=? LIMIT 1");
        $stmt->bind_param("i", $refund_id);
        $stmt->execute();
        $refund = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($refund) {
            $msg = "Your refund for booking #BK-00{$refund['booking_id']} has been processed. Refund amount: KES " . number_format($refund['refund_amount'], 0) . ". Penalty deducted: KES " . number_format($refund['penalty_amount'], 0) . ".";
            sr_notify($conn, intval($refund['user_id']), null, 'Refund processed', $msg);
            sr_send_email($conn, intval($refund['user_id']), $refund['email'], 'Safari Moto refund processed', "Hello {$refund['username']}, {$msg}");
        }
        sr_log_admin($conn, $_SESSION['user_id'], 'Refund processed', 'Refund #' . $refund_id);
        $success = "Refund processed successfully.";
    } else {
        $stmt->close();
        $error = "Refund not found or already processed.";
    }
}

// Fetch payments log
$payments = [];
$filter_status = $_GET['status'] ?? 'all';
$search_query = "";

$base_sql = "
    SELECT p.*, b.pickup_date, b.return_date, u.username, v.vehicle_name 
    FROM payments p
    JOIN bookings b ON p.booking_id = b.id
    JOIN users u ON b.user_id = u.id
    JOIN vehicles v ON b.vehicle_id = v.id
";

$where_clauses = [];
$params = [];
$types = "";

if ($filter_status !== 'all') {
    $where_clauses[] = "p.payment_status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_param = "%" . $search_query . "%";
    $where_clauses[] = "(u.username LIKE ? OR p.transaction_code LIKE ?)";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ss";
}

if (!empty($where_clauses)) {
    $base_sql .= " WHERE " . implode(" AND ", $where_clauses);
}

$base_sql .= " ORDER BY p.created_at DESC";

$stmt = $conn->prepare($base_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $payments[] = $row;
}
$stmt->close();

$refunds = [];
$resRefunds = $conn->query("SELECT r.*, u.username FROM refunds r JOIN users u ON r.user_id=u.id ORDER BY r.created_at DESC");
if ($resRefunds) {
    while ($row = $resRefunds->fetch_assoc()) {
        $refunds[] = $row;
    }
}

// HTML Headers
$page_title = "Manage Payments";
$no_nav = true;
$depth = 1;
$active_page = 'payments';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Manage Payments</h2>
                <p>Review processing card receipts, M-Pesa codes, or approve cash payments.</p>
            </div>
            <div>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

        <?php if (!empty($success)): ?>
            <div class="alert-base alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert-base alert-error">
                <i class="fa-solid fa-circle-xmark"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- FILTER BAR -->
        <div class="card-base" style="margin-bottom:24px;padding:20px;">
            <div class="row g-3 justify-content-between align-items-center">
                <div class="col-md-8">
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <?php
                        $statuses = ['all' => 'All', 'Paid' => 'Paid', 'Pending' => 'Pending', 'Failed' => 'Failed'];
                        foreach ($statuses as $val => $label):
                            $is_active = ($filter_status === $val);
                            $active_border = $is_active ? 'var(--accent)' : 'var(--border-light)';
                            $active_color = $is_active ? 'var(--white)' : 'var(--muted)';
                            $active_bg = $is_active ? 'var(--surface-2)' : 'transparent';
                        ?>
                        <a href="manage_payments.php?status=<?php echo $val; ?>" style="padding:6px 14px;border:1px solid <?php echo $active_border; ?>;border-radius:var(--radius-input);font-size:13px;font-weight:500;color:<?php echo $active_color; ?>;text-decoration:none;background:<?php echo $active_bg; ?>;transition:border-color 150ms;">
                            <?php echo $label; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <form method="GET" style="display:flex;gap:8px;">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status); ?>">
                        <input type="text" name="search" placeholder="Client, transaction code..." value="<?php echo htmlspecialchars($search_query); ?>" style="flex:1;">
                        <button type="submit" class="btn-secondary" style="padding:10px 16px;">Search</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TRANSACTIONS TABLE -->
        <?php if (!empty($refunds)): ?>
        <div class="card-base" style="margin-bottom:24px;">
            <div style="margin-bottom:20px;">
                <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Refund Requests</p>
                <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Cancellation refunds and penalty deductions</p>
            </div>
            <div class="table-wrap">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Refund</th>
                            <th>Customer</th>
                            <th>Booking</th>
                            <th>Original</th>
                            <th>Penalty</th>
                            <th>Refund</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($refunds as $r): ?>
                        <tr>
                            <td style="color:var(--accent);font-weight:600;">#RF-00<?php echo $r['id']; ?></td>
                            <td><?php echo htmlspecialchars($r['username']); ?></td>
                            <td>#BK-00<?php echo $r['booking_id']; ?></td>
                            <td>KES <?php echo number_format($r['original_amount'], 0); ?></td>
                            <td style="color:var(--warning);">KES <?php echo number_format($r['penalty_amount'], 0); ?></td>
                            <td style="color:var(--success);font-weight:600;">KES <?php echo number_format($r['refund_amount'], 0); ?></td>
                            <td><span class="badge-status badge-<?php echo strtolower($r['status']) === 'processed' ? 'approved' : 'pending'; ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                            <td>
                                <?php if ($r['status'] === 'Pending'): ?>
                                <form method="POST" onsubmit="return confirm('Process this refund now?');" style="margin:0;">
                                    <input type="hidden" name="refund_id" value="<?php echo $r['id']; ?>">
                                    <button type="submit" name="process_refund" class="btn-success">Process</button>
                                </form>
                                <?php else: ?>
                                <span style="font-size:12px;color:var(--muted);">Processed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- TRANSACTIONS TABLE -->
        <div class="card-base">
            <?php if (empty($payments)): ?>
                <div style="text-align:center;padding:48px 0;">
                    <i class="fa-solid fa-file-invoice-dollar" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                    <p style="color:var(--muted);font-size:14px;margin-bottom:0;">No transactions recorded in ledger matching filters.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>Receipt ID</th>
                                <th>Customer</th>
                                <th>Vehicle</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Transaction Code</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr>
                                    <td style="color:var(--accent);font-weight:600;">#PAY-00<?php echo $p['id']; ?></td>
                                    <td>
                                        <div style="font-weight:600;color:var(--white);font-size:14px;"><?php echo htmlspecialchars($p['username']); ?></div>
                                    </td>
                                    <td>
                                        <div style="color:var(--white);font-size:14px;"><?php echo htmlspecialchars($p['vehicle_name']); ?></div>
                                    </td>
                                    <td style="font-weight:600;color:var(--white);">KES <?php echo number_format($p['amount'], 0); ?></td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo htmlspecialchars($p['payment_method']); ?></td>
                                    <td style="color:var(--warning);font-family:monospace;font-size:13px;"><?php echo htmlspecialchars($p['transaction_code']); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo strtolower($p['payment_status']); ?>">
                                            <?php echo htmlspecialchars($p['payment_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;align-items:center;">
                                            <?php if ($p['payment_status'] === 'Pending'): ?>
                                                <?php
                                                $confirm_msg = "Are you sure you want to confirm payment #PAY-00" . $p['id'] . "?";
                                                if ($p['payment_method'] === 'Cash') {
                                                    $confirm_msg = "Do you verify physical cash has been collected for #PAY-00" . $p['id'] . "?";
                                                } elseif (stripos($p['payment_method'], 'M-Pesa') !== false) {
                                                    $confirm_msg = "Do you verify the M-Pesa transaction is verified for #PAY-00" . $p['id'] . "?";
                                                }
                                                ?>
                                                <form method="POST" onsubmit="return confirm('<?php echo htmlspecialchars($confirm_msg, ENT_QUOTES); ?>');" style="margin:0;">
                                                    <input type="hidden" name="payment_id" value="<?php echo $p['id']; ?>">
                                                    <button type="submit" name="confirm_payment" class="btn-success">
                                                        Confirm
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <a href="../user/receipt.php?id=<?php echo $p['booking_id']; ?>" class="btn-secondary" style="padding:7px 12px;">
                                                <i class="fa-solid fa-receipt"></i> Invoice
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<?php ?>
