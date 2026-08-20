<?php
session_start();
include '../config/db.php';

// Authentication & RBAC Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$booking_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$booking_id) {
    header("Location: dashboard.php");
    exit();
}

// Fetch booking details (check role: users can only see their own receipts, admins can see all)
$role_check_sql = ($_SESSION['role'] === 'admin') ? "" : "AND b.user_id = $user_id";

$query = "
    SELECT b.*, u.username, u.email, v.vehicle_name, v.vehicle_type, v.brand, v.model, v.plate_number, v.price_per_day
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.id = ? $role_check_sql
    LIMIT 1
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $booking_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    die("Error: Booking record not found or unauthorized access.");
}

// Fetch payment details associated with the booking
$stmt = $conn->prepare("SELECT * FROM payments WHERE booking_id = ? LIMIT 1");
$stmt->bind_param("i", $booking_id);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// HTML Headers
$page_title = "Receipt #BK-00" . $booking['id'];
$no_nav = true; // No general navbar during printable layout
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5" style="max-width:900px;margin:0 auto;padding:40px 20px;">
    
    <!-- NAVIGATION/ACTION BUTTONS BAR (HIDDEN IN PRINT) -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:32px;" class="no-print">
        <a href="<?php echo ($_SESSION['role'] === 'admin') ? '../admin/manage_bookings.php' : 'my_bookings.php'; ?>" class="btn-secondary" style="padding:10px 16px;">
            <i class="fa-solid fa-arrow-left" style="margin-right:6px;"></i> Back to Dashboard
        </a>
        <button class="btn-primary" onclick="window.print();" style="padding:10px 16px;">
            <i class="fa-solid fa-print" style="margin-right:6px;"></i> Print / Download PDF
        </button>
    </div>

    <!-- PRINT CARD LAYOUT -->
    <div class="card-base print-card" style="padding:48px;">
        
        <!-- HEADER ROW -->
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:24px;margin-bottom:48px;">
            <div>
                <span style="font-size:24px;font-weight:700;color:var(--white);display:flex;align-items:center;">
                    <i class="fa-solid fa-motorcycle" style="color:var(--accent);margin-right:8px;"></i> Safari Moto
                </span>
                <p style="color:var(--muted);font-size:13px;margin:8px 0 0;">Premium Vehicle Rental Service</p>
                <p style="color:var(--muted);font-size:13px;margin:0;">Nairobi, Kenya</p>
            </div>
            <div style="text-align:right;">
                <h2 style="color:var(--white);font-weight:700;font-size:24px;text-transform:uppercase;margin:0 0 4px;"><?php echo ($booking['payment_status'] === 'Paid') ? 'Receipt' : 'Invoice'; ?></h2>
                <h5 style="color:var(--info);font-weight:600;margin:0 0 8px;">#BK-00<?php echo $booking['id']; ?></h5>
                <p style="color:var(--muted);font-size:13px;margin:0;">Date Issued: <?php echo date('d M Y', strtotime($booking['created_at'])); ?></p>
            </div>
        </div>

        <div style="border-top:1px solid var(--border);margin-bottom:32px;"></div>

        <!-- BILLING INFO -->
        <div style="display:flex;flex-wrap:wrap;gap:48px;margin-bottom:48px;">
            <div style="flex:1;">
                <h6 style="color:var(--accent);font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;">Billed To</h6>
                <h5 style="color:var(--white);font-weight:600;margin-bottom:4px;font-size:16px;"><?php echo htmlspecialchars($booking['username']); ?></h5>
                <p style="color:var(--muted);font-size:13px;margin:0;">Email: <?php echo htmlspecialchars($booking['email']); ?></p>
                <p style="color:var(--muted);font-size:13px;margin:0;">Client ID: #USR-00<?php echo $booking['user_id']; ?></p>
            </div>
            <div style="flex:1;text-align:right;">
                <h6 style="color:var(--accent);font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;">Rental Schedule</h6>
                <p style="color:var(--white);font-size:14px;margin-bottom:4px;">Pickup: <strong><?php echo date('d M Y', strtotime($booking['pickup_date'])); ?></strong></p>
                <p style="color:var(--white);font-size:14px;margin-bottom:4px;">Return: <strong><?php echo date('d M Y', strtotime($booking['return_date'])); ?></strong></p>
                <p style="color:var(--info);font-size:14px;margin:0;">Duration: <strong><?php echo $booking['total_days']; ?> <?php echo ($booking['total_days'] == 1) ? 'Day' : 'Days'; ?></strong></p>
            </div>
        </div>

        <!-- VEHICLE SPECIFICATION SUMMARY -->
        <h5 style="color:var(--white);font-weight:600;font-size:16px;margin-bottom:16px;">Vehicle Details</h5>
        <div class="table-wrap" style="margin-bottom:48px;border:1px solid var(--border);border-radius:var(--radius-card);">
            <table class="custom-table" style="margin:0;">
                <thead style="background:var(--surface-2);">
                    <tr>
                        <th style="text-align:left;">Vehicle Description</th>
                        <th>Type</th>
                        <th>Plate Number</th>
                        <th>Rate/Day</th>
                        <th style="text-align:right;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="text-align:left;">
                            <span style="font-weight:600;color:var(--white);font-size:14px;display:block;"><?php echo htmlspecialchars($booking['vehicle_name']); ?></span>
                            <span style="color:var(--muted);font-size:12px;"><?php echo htmlspecialchars($booking['brand'] . ' • ' . $booking['model']); ?></span>
                        </td>
                        <td style="color:var(--white);"><?php echo htmlspecialchars($booking['vehicle_type']); ?></td>
                        <td style="color:var(--info);font-family:monospace;"><?php echo htmlspecialchars($booking['plate_number']); ?></td>
                        <td style="color:var(--white);">KES <?php echo number_format($booking['price_per_day'], 0); ?></td>
                        <td style="text-align:right;font-weight:600;color:var(--white);">KES <?php echo number_format($booking['total_price'], 0); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- PAYMENT DETAILS / LEDGER SUMMARY -->
        <div style="display:flex;flex-wrap:wrap;gap:48px;align-items:flex-end;">
            <div style="flex:1;min-width:250px;">
                <?php if ($payment): ?>
                    <h6 style="color:var(--accent);font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;">Payment Details</h6>
                    <div style="padding:16px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-card);font-size:13px;">
                        <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                            <span style="color:var(--muted);">Transaction Code:</span>
                            <strong style="color:var(--info);font-family:monospace;"><?php echo htmlspecialchars($payment['transaction_code']); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                            <span style="color:var(--muted);">Payment Method:</span>
                            <span style="color:var(--white);"><?php echo htmlspecialchars($payment['payment_method']); ?></span>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                            <span style="color:var(--muted);">Paid On:</span>
                            <span style="color:var(--white);"><?php echo date('d M Y H:i', strtotime($payment['created_at'])); ?></span>
                        </div>
                        <div style="display:flex;justify-content:space-between;border-top:1px solid var(--border);padding-top:8px;margin-top:8px;">
                            <span style="color:var(--muted);">Payment Status:</span>
                            <span style="color:var(--success);font-weight:600;text-transform:uppercase;">
                                <i class="fa-solid fa-circle-check" style="margin-right:4px;"></i><?php echo htmlspecialchars($payment['payment_status']); ?>
                            </span>
                        </div>
                    </div>
                <?php else: ?>
                    <div style="padding:16px;background:rgba(234,179,8,0.1);border:1px solid rgba(234,179,8,0.2);border-radius:var(--radius-card);color:var(--warning);font-size:13px;">
                        <i class="fa-solid fa-circle-exclamation" style="margin-right:8px;"></i>Awaiting payment confirmation. Please navigate to the Payments screen in your dashboard to process payment.
                    </div>
                <?php endif; ?>
            </div>
            
            <div style="flex:1;min-width:250px;text-align:right;">
                <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:14px;">
                    <span style="color:var(--muted);">Subtotal:</span>
                    <strong style="color:var(--white);">KES <?php echo number_format($booking['total_price'], 2); ?></strong>
                </div>
                <div style="display:flex;justify-content:space-between;margin-bottom:16px;font-size:14px;">
                    <span style="color:var(--muted);">Tax (0%):</span>
                    <strong style="color:var(--white);">KES 0.00</strong>
                </div>
                <div style="border-top:1px solid var(--border);margin-bottom:16px;"></div>
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="color:var(--muted);font-weight:600;font-size:16px;">Grand Total:</span>
                    <span style="font-size:24px;font-weight:700;color:var(--accent);">KES <?php echo number_format($booking['total_price'], 2); ?></span>
                </div>
            </div>
        </div>

        <!-- RENTAL TERMS MINI CLAUSE -->
        <div style="margin-top:64px;padding-top:24px;border-top:1px solid var(--border);text-align:center;color:var(--muted);font-size:11px;">
            <p style="margin-bottom:4px;">All rentals are subject to Safari Moto's standard Terms & Conditions and Rental Agreement policies.</p>
            <p style="margin:0;">Safari Plaza, 3rd Floor, Westlands, Nairobi, Kenya | support@safarimotorental.com | +254 700 000 000</p>
        </div>

    </div>
</div>

<?php include '../includes/footer.php'; ?>
