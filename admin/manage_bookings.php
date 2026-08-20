<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);
sr_send_due_reminders($conn);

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
// HANDLE BOOKING STATE TRANSITION (Approve / Reject / Complete)
// --------------------------------------------------------------------------
if (isset($_POST['update_status'])) {
    $booking_id = intval($_POST['booking_id']);
    $new_status = $_POST['status']; // Approved, Rejected, Completed, Cancelled
    $decline_reason = trim($_POST['decline_reason'] ?? '');
    
    $stmt = $conn->prepare("SELECT b.*, u.email, u.username, v.vehicle_name FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.id = ? LIMIT 1");
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($booking) {
        $vehicle_id = $booking['vehicle_id'];
        if ($new_status === 'Rejected' && $decline_reason === '') {
            $error = "Please include a reason when declining a booking.";
        } else {
        
        $conn->begin_transaction();
        
        $stmtUpdate = $conn->prepare("UPDATE bookings SET booking_status = ? WHERE id = ?");
        $stmtUpdate->bind_param("si", $new_status, $booking_id);
        $stmtUpdate->execute();
        $stmtUpdate->close();
        
        if ($new_status === 'Approved') {
            $stmtVeh = $conn->prepare("UPDATE vehicles SET status = 'reserved' WHERE id = ?");
            $stmtVeh->bind_param("i", $vehicle_id);
            $stmtVeh->execute();
            $stmtVeh->close();
        } elseif ($new_status === 'Completed' || $new_status === 'Rejected' || $new_status === 'Cancelled') {
            $today = date('Y-m-d');
            $chkActive = $conn->query("SELECT id FROM bookings WHERE vehicle_id = $vehicle_id AND booking_status = 'Approved' AND pickup_date <= '$today' AND return_date >= '$today'");
            if ($chkActive->num_rows === 0) {
                $stmtVeh = $conn->prepare("UPDATE vehicles SET status = 'available' WHERE id = ?");
                $stmtVeh->bind_param("i", $vehicle_id);
                $stmtVeh->execute();
                $stmtVeh->close();
            }
        }
        
        if ($conn->commit()) {
            sr_update_vehicle_status($conn, intval($vehicle_id));
            $message = "Your booking #BK-00{$booking_id} for {$booking['vehicle_name']} is now {$new_status}.";
            if ($new_status === 'Rejected') {
                $message .= " Reason: " . $decline_reason;
            }
            sr_notify($conn, intval($booking['user_id']), null, 'Booking ' . strtolower($new_status), $message);
            sr_send_email($conn, intval($booking['user_id']), $booking['email'], 'Safari Moto booking ' . strtolower($new_status), "Hello {$booking['username']}, {$message}");
            sr_log_admin($conn, $_SESSION['user_id'], 'Booking status updated', 'Booking #' . $booking_id . ' changed to ' . $new_status);
            $success = "Booking status successfully updated to " . $new_status;
        } else {
            $conn->rollback();
            $error = "Transaction failed. Status could not be updated.";
        }
        }
    } else {
        $error = "Booking not found.";
    }
}

// --------------------------------------------------------------------------
// HANDLE EXTENSION DECISION
// --------------------------------------------------------------------------
if (isset($_POST['decide_extension'])) {
    $request_id = intval($_POST['request_id']);
    $decision = $_POST['extension_status'];
    $admin_reason = trim($_POST['admin_reason'] ?? '');

    if ($decision === 'Rejected' && $admin_reason === '') {
        $error = "Please include a reason before rejecting an extension request.";
    } else {
        $stmt = $conn->prepare("SELECT er.*, b.vehicle_id, b.total_price, b.pickup_date, b.return_date, u.email, u.username, v.vehicle_name FROM extension_requests er JOIN bookings b ON er.booking_id=b.id JOIN users u ON er.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE er.id=? AND er.status='Pending' LIMIT 1");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $req = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($req) {
            $conn->begin_transaction();
            
            if ($decision === 'Approved') {
                // Calculate new total based on extended days
                $start = new DateTime($req['pickup_date']);
                $end = new DateTime($req['requested_return_date']);
                $days = max(1, $start->diff($end)->days);
                
                // Get daily rate from original booking
                $original_days = (new DateTime($req['pickup_date']))->diff(new DateTime($req['return_date']))->days;
                if ($original_days < 1) $original_days = 1;
                $daily_rate = floatval($req['total_price']) / $original_days;
                $new_total = $days * $daily_rate;
                
                // Update booking with new dates and total
                $stmtBook = $conn->prepare("UPDATE bookings SET return_date=?, total_days=?, total_price=? WHERE id=?");
                $stmtBook->bind_param("sidi", $req['requested_return_date'], $days, $new_total, $req['booking_id']);
                $stmtBook->execute();
                $stmtBook->close();
                
                // Update vehicle status if needed
                $stmtVeh = $conn->prepare("UPDATE vehicles SET status = 'reserved' WHERE id = ?");
                $stmtVeh->bind_param("i", $req['vehicle_id']);
                $stmtVeh->execute();
                $stmtVeh->close();
                
                // Notify about new total
                $notification_msg = "Your extension request for {$req['vehicle_name']} has been approved. New return date: " . 
                                   date('M d, Y', strtotime($req['requested_return_date'])) . 
                                   ". New total: KES " . number_format($new_total, 0);
            } else {
                $notification_msg = "Your extension request for {$req['vehicle_name']} has been rejected. Reason: {$admin_reason}";
            }
            
            // Update the request using columns available in the installed schema.
            $stmtReq = $conn->prepare("UPDATE extension_requests SET status=?, admin_reason=?, decided_at=NOW() WHERE id=?");
            if (!$stmtReq) {
                throw new Exception("Could not prepare extension decision: " . $conn->error);
            }
            $stmtReq->bind_param("ssi", $decision, $admin_reason, $request_id);
            if (!$stmtReq->execute()) {
                throw new Exception("Could not save extension decision: " . $stmtReq->error);
            }
            $stmtReq->close();

            if ($conn->commit()) {
                // Notify user
                sr_notify($conn, intval($req['user_id']), null, 'Extension ' . strtolower($decision), $notification_msg);
                sr_send_email($conn, intval($req['user_id']), $req['email'], 'Safari Moto extension ' . strtolower($decision), 
                    "Hello {$req['username']}, \n\n{$notification_msg}\n\nThank you,\nSafari Moto Team");
                sr_log_admin($conn, $_SESSION['user_id'], 'Extension ' . strtolower($decision), 'Request #' . $request_id);
                $success = "Extension request {$decision} successfully.";
            } else {
                $conn->rollback();
                $error = "Could not update extension request.";
            }
        } else {
            $error = "Extension request not found or already decided.";
        }
    }
}

// Fetch Bookings with filter/search
$bookings = [];
$filter_status = $_GET['status'] ?? 'all';
$search_query = "";

$base_sql = "
    SELECT b.*, u.username, u.email, v.vehicle_name, v.plate_number 
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN vehicles v ON b.vehicle_id = v.id
";

$where_clauses = [];
$params = [];
$types = "";

if ($filter_status === 'active') {
    // Active rentals include approved bookings currently within their rental dates
    // as well as rentals already picked up or overdue.
    $where_clauses[] = "((b.booking_status = 'Approved' AND b.pickup_date <= CURDATE() AND b.return_date >= CURDATE()) OR b.booking_status IN ('Picked Up', 'Active Rental', 'Overdue'))";
} elseif ($filter_status !== 'all') {
    $where_clauses[] = "b.booking_status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_param = "%" . $search_query . "%";
    $where_clauses[] = "(u.username LIKE ? OR v.vehicle_name LIKE ? OR v.plate_number LIKE ?)";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

if (!empty($where_clauses)) {
    $base_sql .= " WHERE " . implode(" AND ", $where_clauses);
}

$base_sql .= " ORDER BY b.created_at DESC";

$stmt = $conn->prepare($base_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();

// Get extension requests with user and vehicle details
$extension_requests = [];
$resExt = $conn->query("
    SELECT er.*, u.username, u.email, v.vehicle_name, b.booking_status 
    FROM extension_requests er 
    JOIN users u ON er.user_id = u.id 
    JOIN bookings b ON er.booking_id = b.id 
    JOIN vehicles v ON b.vehicle_id = v.id 
    WHERE er.status='Pending' 
    ORDER BY er.created_at ASC
");
if ($resExt) {
    while ($row = $resExt->fetch_assoc()) {
        $extension_requests[] = $row;
    }
}

// HTML Headers
$page_title = "Manage Bookings";
$no_nav = true;
$depth = 1;
$active_page = 'bookings';
$extra_css = '<style>
    .booking-scroll-wrap {
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
    }
    .booking-scroll-wrap table {
        min-width: 1180px;
    }
    .booking-actions {
        display: flex;
        gap: 6px;
        align-items: center;
        flex-wrap: nowrap;
        min-width: max-content;
    }
    .booking-actions form {
        flex-shrink: 0;
    }
    .booking-actions input[type="text"] {
        min-width: 120px;
    }
    .extension-badge {
        display: inline-block;
        padding: 2px 10px;
        border-radius: var(--radius-input);
        font-size: 11px;
        font-weight: 500;
    }
    .extension-badge-pending {
        background: rgba(234, 179, 8, 0.15);
        color: var(--warning);
        border: 1px solid rgba(234, 179, 8, 0.25);
    }
    .extension-badge-approved {
        background: rgba(34, 197, 94, 0.15);
        color: var(--success);
        border: 1px solid rgba(34, 197, 94, 0.25);
    }
    .extension-badge-rejected {
        background: rgba(239, 68, 68, 0.15);
        color: var(--danger);
        border: 1px solid rgba(239, 68, 68, 0.25);
    }
    .extension-request-card {
        background: var(--surface-2);
        border: 1px solid var(--border);
        border-radius: var(--radius-card);
        padding: 16px;
        margin-bottom: 12px;
    }
    .extension-request-card:last-child {
        margin-bottom: 0;
    }
    .extension-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
        font-size: 13px;
        color: var(--muted);
    }
    .extension-meta strong {
        color: var(--white);
    }
    @media (max-width: 767.98px) {
        .booking-actions {
            flex-wrap: wrap;
        }
        .booking-actions input[type="text"] {
            min-width: 100px;
            width: 100%;
        }
        .extension-meta {
            flex-direction: column;
            gap: 8px;
        }
    }
</style>';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Manage Bookings</h2>
                <p>Approve new orders, reject overlaps, or close completed rentals.</p>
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

        <!-- EXTENSION REQUESTS SECTION -->
        <?php if (!empty($extension_requests)): ?>
        <div class="card-base" style="margin-bottom:24px;border-color:var(--warning);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <div>
                    <p style="font-size:12px;font-weight:600;color:var(--warning);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">
                        <i class="fa-solid fa-clock"></i> Pending Extension Requests
                    </p>
                    <p style="font-size:14px;color:var(--muted);margin:0;">
                        <?php echo count($extension_requests); ?> request(s) awaiting your decision
                    </p>
                </div>
                <span class="badge-status badge-pending" style="font-size:13px;">
                    <?php echo count($extension_requests); ?> Pending
                </span>
            </div>
            
            <?php foreach ($extension_requests as $er): ?>
            <div class="extension-request-card">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px;">
                    <div style="flex:1;">
                        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:8px;">
                            <h4 style="color:var(--white);font-size:15px;font-weight:600;margin:0;">
                                <?php echo htmlspecialchars($er['vehicle_name']); ?>
                            </h4>
                            <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($er['booking_status'])); ?>">
                                <?php echo htmlspecialchars($er['booking_status']); ?>
                            </span>
                        </div>
                        <div class="extension-meta">
                            <span><strong>Customer:</strong> <?php echo htmlspecialchars($er['username']); ?></span>
                            <span><strong>Booking:</strong> #BK-00<?php echo $er['booking_id']; ?></span>
                            <span><strong>Current Return:</strong> <?php echo date('M d, Y', strtotime($er['current_return_date'])); ?></span>
                            <span><strong>Requested:</strong> <?php echo date('M d, Y', strtotime($er['requested_return_date'])); ?></span>
                            <span><strong>Reason:</strong> <?php echo htmlspecialchars($er['reason']); ?></span>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <form method="POST" style="margin:0;" onsubmit="return confirm('Approve this extension request?');">
                            <input type="hidden" name="request_id" value="<?php echo $er['id']; ?>">
                            <input type="hidden" name="extension_status" value="Approved">
                            <button type="submit" name="decide_extension" class="btn-success" style="padding:7px 16px;">
                                <i class="fa-solid fa-check"></i> Approve
                            </button>
                        </form>
                        <form method="POST" style="margin:0;display:flex;gap:6px;" onsubmit="return confirm('Reject this extension request? The reason will be sent to the customer.');">
                            <input type="hidden" name="request_id" value="<?php echo $er['id']; ?>">
                            <input type="hidden" name="extension_status" value="Rejected">
                            <input type="text" name="admin_reason" placeholder="Rejection reason..." required style="width:160px;padding:6px 10px;font-size:12px;background:var(--surface);">
                            <button type="submit" name="decide_extension" class="btn-danger" style="padding:7px 16px;">
                                <i class="fa-solid fa-xmark"></i> Reject
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- FILTER TOOLBAR -->
        <div class="card-base" style="margin-bottom:24px;padding:20px;">
            <div class="row g-3 justify-content-between align-items-center">
                <div class="col-md-8">
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <?php
                        $statuses = ['all' => 'All', 'Pending' => 'Pending', 'Approved' => 'Approved', 'active' => 'Active Rentals', 'Picked Up' => 'Picked Up', 'Active Rental' => 'Active Rental', 'Overdue' => 'Overdue', 'Returned' => 'Returned', 'Completed' => 'Completed', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled'];
                        foreach ($statuses as $val => $label):
                            $is_active = ($filter_status === $val);
                            $active_border = $is_active ? 'var(--accent)' : 'var(--border-light)';
                            $active_color = $is_active ? 'var(--white)' : 'var(--muted)';
                            $active_bg = $is_active ? 'var(--surface-2)' : 'transparent';
                            
                            // Count for each status
                            $count_sql = "SELECT COUNT(*) as count FROM bookings b";
                            if ($val === 'active') {
                                $count_sql .= " WHERE ((b.booking_status = 'Approved' AND b.pickup_date <= CURDATE() AND b.return_date >= CURDATE()) OR b.booking_status IN ('Picked Up', 'Active Rental', 'Overdue'))";
                            } elseif ($val !== 'all') {
                                $count_sql .= " WHERE b.booking_status = '$val'";
                            }
                            $count_res = $conn->query($count_sql);
                            $count = $count_res ? $count_res->fetch_assoc()['count'] : 0;
                        ?>
                        <a href="manage_bookings.php?status=<?php echo $val; ?>" style="padding:6px 14px;border:1px solid <?php echo $active_border; ?>;border-radius:var(--radius-input);font-size:13px;font-weight:500;color:<?php echo $active_color; ?>;text-decoration:none;background:<?php echo $active_bg; ?>;transition:border-color 150ms;display:flex;align-items:center;gap:6px;">
                            <?php echo $label; ?>
                            <span style="background:var(--surface-2);padding:1px 8px;border-radius:10px;font-size:11px;color:var(--muted);"><?php echo $count; ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <form method="GET" style="display:flex;gap:8px;">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status); ?>">
                        <input type="text" name="search" placeholder="Client, vehicle, plate..." value="<?php echo htmlspecialchars($search_query); ?>" style="flex:1;">
                        <button type="submit" class="btn-secondary" style="padding:10px 16px;">
                            <i class="fa-solid fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- BOOKINGS TABLE -->
        <div class="card-base">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <p style="font-size:14px;color:var(--muted);margin:0;">
                    <strong style="color:var(--white);"><?php echo count($bookings); ?></strong> booking(s) found
                </p>
                <a href="manage_bookings.php?status=all" class="btn-secondary" style="padding:6px 12px;font-size:12px;">
                    <i class="fa-solid fa-rotate"></i> Reset Filters
                </a>
            </div>
            
            <?php if (empty($bookings)): ?>
                <div style="text-align:center;padding:48px 0;">
                    <i class="fa-solid fa-calendar-xmark" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                    <p style="color:var(--muted);font-size:14px;margin-bottom:0;">No bookings found matching filters.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap booking-scroll-wrap">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Customer</th>
                                <th>Vehicle</th>
                                <th>Dates</th>
                                <th>Billing</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td style="color:var(--accent);font-weight:600;">#BK-00<?php echo $b['id']; ?></td>
                                    <td>
                                        <p style="font-weight:600;color:var(--white);margin:0;font-size:14px;"><?php echo htmlspecialchars($b['username']); ?></p>
                                        <p style="font-size:12px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($b['email']); ?></p>
                                    </td>
                                    <td>
                                        <p style="color:var(--white);margin:0;font-size:14px;"><?php echo htmlspecialchars($b['vehicle_name']); ?></p>
                                        <p style="font-size:12px;color:var(--info);margin:0;font-family:monospace;"><?php echo htmlspecialchars($b['plate_number']); ?></p>
                                    </td>
                                    <td>
                                        <p style="font-size:13px;color:var(--muted);margin:0;"><?php echo date('M d', strtotime($b['pickup_date'])); ?> – <?php echo date('M d, Y', strtotime($b['return_date'])); ?></p>
                                        <p style="font-size:12px;color:var(--info);margin:0;"><?php echo $b['total_days']; ?> days</p>
                                    </td>
                                    <td style="font-weight:600;color:var(--white);">KES <?php echo number_format($b['total_price'], 0); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo strtolower($b['payment_status']); ?>">
                                            <?php echo htmlspecialchars($b['payment_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($b['booking_status'])); ?>">
                                            <?php echo htmlspecialchars($b['booking_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="booking-actions">
                                            <!-- Approve/Reject for Pending -->
                                            <?php if ($b['booking_status'] === 'Pending'): ?>
                                                <form method="POST" style="margin:0;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                    <input type="hidden" name="status" value="Approved">
                                                    <button type="submit" name="update_status" class="btn-success" style="padding:5px 12px;font-size:12px;">
                                                        <i class="fa-solid fa-check"></i>
                                                    </button>
                                                </form>
                                                <form method="POST" onsubmit="return confirm('Reject this booking? The entered reason will be sent to the customer.');" style="margin:0;display:flex;gap:4px;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                    <input type="hidden" name="status" value="Rejected">
                                                    <input type="text" name="decline_reason" placeholder="Reason" required style="width:100px;padding:5px 8px;font-size:11px;background:var(--surface);">
                                                    <button type="submit" name="update_status" class="btn-danger" style="padding:5px 12px;font-size:12px;">
                                                        <i class="fa-solid fa-xmark"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <!-- Pickup Button -->
                                            <?php if ($b['booking_status'] === 'Approved'): ?>
                                                <a href="pickup_return.php?action=pickup&booking_id=<?php echo $b['id']; ?>" class="btn-primary-sm" style="padding:5px 12px;font-size:12px;">
                                                    <i class="fa-solid fa-car"></i> Pickup
                                                </a>
                                            <?php endif; ?>

                                            <!-- Return Button -->
                                            <?php if (in_array($b['booking_status'], ['Picked Up', 'Active Rental', 'Overdue'])): ?>
                                                <a href="pickup_return.php?action=return&booking_id=<?php echo $b['id']; ?>" class="btn-primary-sm" style="padding:5px 12px;font-size:12px;background:var(--info);">
                                                    <i class="fa-solid fa-arrow-rotate-left"></i> Return
                                                </a>
                                            <?php endif; ?>

                                            <!-- Complete Button -->
                                            <?php if ($b['booking_status'] === 'Returned'): ?>
                                                <form method="POST" style="margin:0;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                    <input type="hidden" name="status" value="Completed">
                                                    <button type="submit" name="update_status" class="btn-success" style="padding:5px 12px;font-size:12px;">
                                                        <i class="fa-solid fa-circle-check"></i> Complete
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- Receipt Button -->
                                            <a href="../user/receipt.php?id=<?php echo $b['id']; ?>" class="btn-secondary" style="padding:5px 12px;font-size:12px;" target="_blank">
                                                <i class="fa-solid fa-receipt"></i>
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

<script>
document.addEventListener("DOMContentLoaded", function() {
    const toggleBtn = document.getElementById("sidebarToggle");
    const sidebar = document.querySelector(".sidebar");
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener("click", function() {
            sidebar.classList.toggle("active");
        });
    }
    
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert-base');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s ease';
            alert.style.opacity = '0';
            setTimeout(() => {
                alert.style.display = 'none';
            }, 500);
        }, 5000);
    });
});
</script>

<?php include '../includes/footer.php'; ?>