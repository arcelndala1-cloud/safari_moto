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
if ($_SESSION['role'] !== 'user') {
    header("Location: ../admin/dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle Cancellation Action
if (isset($_POST['cancel_booking'])) {
    $booking_id = intval($_POST['booking_id']);
    
    $stmt = $conn->prepare("SELECT b.*, u.email, u.username, v.vehicle_name FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.id = ? AND b.user_id = ? LIMIT 1");
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($booking) {
        if (in_array($booking['booking_status'], ['Pending', 'Approved'])) {
            $refund = sr_create_refund($conn, $booking, 'Customer cancellation');
            $stmt = $conn->prepare("UPDATE bookings SET booking_status = 'Cancelled' WHERE id = ?");
            $stmt->bind_param("i", $booking_id);
            
            if ($stmt->execute()) {
                sr_update_vehicle_status($conn, intval($booking['vehicle_id']));
                $refund_text = ($booking['payment_status'] === 'Paid')
                    ? " Refund request created for KES " . number_format($refund['refund'], 0) . " after penalty of KES " . number_format($refund['penalty'], 0) . "."
                    : "";
                sr_notify($conn, $user_id, null, 'Booking cancelled', 'Your booking #' . $booking_id . ' has been cancelled.' . $refund_text);
                sr_notify($conn, null, 'admin', 'Booking cancelled', 'Customer cancelled booking #BK-00' . $booking_id . '.');
                sr_send_email($conn, $user_id, $booking['email'], 'Safari Moto booking cancelled', "Hello {$booking['username']}, your booking #BK-00{$booking_id} for {$booking['vehicle_name']} has been cancelled.{$refund_text}");
                $_SESSION['success_msg'] = "Booking request cancelled successfully." . $refund_text;
            } else {
                $_SESSION['error_msg'] = "Failed to cancel booking. Please try again.";
            }
            $stmt->close();
        } else {
            $_SESSION['error_msg'] = "This booking cannot be cancelled in its current status.";
        }
    } else {
        $_SESSION['error_msg'] = "Booking not found.";
    }
    
    header("Location: my_bookings.php");
    exit();
}

// Handle Rental Extension Request
if (isset($_POST['request_extension'])) {
    $booking_id = intval($_POST['booking_id']);
    $new_return_date = $_POST['requested_return_date'] ?? '';
    $reason = trim($_POST['extension_reason'] ?? '');

    // Allow extension for more statuses
    $stmt = $conn->prepare("SELECT * FROM bookings WHERE id = ? AND user_id = ? AND booking_status IN ('Pending','Approved','Picked Up','Active Rental','Overdue') LIMIT 1");
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$booking) {
        $_SESSION['error_msg'] = "Extension is only available for active bookings.";
    } elseif (empty($new_return_date)) {
        $_SESSION['error_msg'] = "Please select a new return date.";
    } elseif (strtotime($new_return_date) <= strtotime($booking['return_date'])) {
        $_SESSION['error_msg'] = "New return date must be after the current return date (" . date('M d, Y', strtotime($booking['return_date'])) . ").";
    } elseif (empty($reason)) {
        $_SESSION['error_msg'] = "Please provide a reason for the extension.";
    } else {
        $chk = $conn->prepare("SELECT id FROM extension_requests WHERE booking_id = ? AND status = 'Pending' LIMIT 1");
        $chk->bind_param("i", $booking_id);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();

        if ($exists) {
            $_SESSION['error_msg'] = "You already have a pending extension request for this booking.";
        } else {
            $stmt = $conn->prepare("INSERT INTO extension_requests (booking_id, user_id, current_return_date, requested_return_date, reason, status, created_at) VALUES (?, ?, ?, ?, ?, 'Pending', NOW())");
            $stmt->bind_param("iisss", $booking_id, $user_id, $booking['return_date'], $new_return_date, $reason);
            if ($stmt->execute()) {
                $user_stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
                $user_stmt->bind_param("i", $user_id);
                $user_stmt->execute();
                $user = $user_stmt->get_result()->fetch_assoc();
                $user_stmt->close();
                
                $vehicle_stmt = $conn->prepare("SELECT vehicle_name FROM vehicles WHERE id = ?");
                $vehicle_stmt->bind_param("i", $booking['vehicle_id']);
                $vehicle_stmt->execute();
                $vehicle = $vehicle_stmt->get_result()->fetch_assoc();
                $vehicle_stmt->close();
                
                sr_notify($conn, null, 'admin', 'Extension Request', 
                    "User {$user['username']} requested extension for booking #BK-00{$booking_id} from " . 
                    date('M d, Y', strtotime($booking['return_date'])) . " to " . 
                    date('M d, Y', strtotime($new_return_date)) . ". Reason: {$reason}");
                
                sr_notify($conn, $user_id, null, 'Extension Request Submitted', 
                    "Your extension request for {$vehicle['vehicle_name']} has been submitted for admin approval.");
                
                $_SESSION['success_msg'] = "Extension request submitted successfully! Admin will review your request shortly.";
            } else {
                $_SESSION['error_msg'] = "Failed to submit extension request: " . $conn->error;
            }
            $stmt->close();
        }
    }
    header("Location: my_bookings.php");
    exit();
}

// Handle Deletion Action
if (isset($_POST['delete_booking'])) {
    $booking_id = intval($_POST['booking_id']);
    
    $stmt = $conn->prepare("SELECT id FROM bookings WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($booking) {
        $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
        $stmt->bind_param("i", $booking_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_msg'] = "Booking deleted successfully.";
        } else {
            $_SESSION['error_msg'] = "Failed to delete booking. Please try again.";
        }
        $stmt->close();
    } else {
        $_SESSION['error_msg'] = "Booking not found.";
    }
    
    header("Location: my_bookings.php");
    exit();
}

$bookings = [];
$stmt = $conn->prepare("
    SELECT b.*, v.vehicle_name, v.vehicle_type, v.brand, v.image, v.price_per_day
    FROM bookings b
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();

$pending_extensions = [];
if (!empty($bookings)) {
    $booking_ids = array_column($bookings, 'id');
    $ids_string = implode(',', array_fill(0, count($booking_ids), '?'));
    $stmt = $conn->prepare("SELECT * FROM extension_requests WHERE booking_id IN ($ids_string) AND status = 'Pending'");
    $stmt->bind_param(str_repeat('i', count($booking_ids)), ...$booking_ids);
    $stmt->execute();
    $ext_res = $stmt->get_result();
    while ($ext = $ext_res->fetch_assoc()) {
        $pending_extensions[$ext['booking_id']] = $ext;
    }
    $stmt->close();
}

$page_title = "My Bookings";
$no_nav = true;
$depth = 1;
$active_page = 'my_bookings';
$extra_css = '<style>
    .booking-card {
        padding: 0;
        overflow: hidden;
        display: flex;
        flex-direction: row;
        height: 100%;
        transition: border-color 0.3s ease;
    }
    .booking-card:hover {
        border-color: var(--border-light);
    }
    .booking-thumb {
        width: 190px;
        min-width: 190px;
        position: relative;
    }
    .booking-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .booking-thumb .vehicle-type-badge {
        position: absolute;
        top: 12px;
        left: 12px;
        background: rgba(10,10,10,0.85);
        border: 1px solid var(--border);
        color: var(--white);
        font-size: 11px;
        font-weight: 500;
        padding: 4px 10px;
        border-radius: var(--radius-input);
    }
    .booking-actions-wrap {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: flex-end;
        align-items: center;
    }
    .booking-progress {
        margin-top: 14px;
        border-top: 1px solid var(--border);
        padding-top: 10px;
    }
    .booking-progress summary {
        cursor: pointer;
        color: var(--muted);
        font-size: 12px;
        font-weight: 600;
        list-style: none;
    }
    .booking-progress summary::-webkit-details-marker {
        display: none;
    }
    .booking-progress summary span {
        color: var(--white);
        font-weight: 600;
    }
    .booking-progress-steps {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        margin-top: 10px;
    }
    .extension-form-wrapper {
        margin-top: 12px;
        padding: 16px;
        background: var(--surface-2);
        border: 1px solid var(--border);
        border-radius: var(--radius-input);
        animation: slideDown 0.3s ease;
    }
    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    .extension-pending-badge {
        display: inline-block;
        padding: 4px 12px;
        background: rgba(234, 179, 8, 0.15);
        color: var(--warning);
        border: 1px solid rgba(234, 179, 8, 0.25);
        border-radius: var(--radius-input);
        font-size: 12px;
        font-weight: 500;
    }
    .btn-extend {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        background-color: var(--surface-2);
        color: var(--info);
        border: 1px solid var(--info);
        border-radius: var(--radius-input);
        font-family: var(--font);
        font-size: 13px;
        font-weight: 500;
        padding: 7px 14px;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
    }
    .btn-extend:hover {
        background-color: rgba(59, 130, 246, 0.1);
        border-color: var(--info);
        color: var(--info);
    }
    .btn-extend:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
    @media (max-width: 767.98px) {
        .booking-card {
            flex-direction: column;
        }
        .booking-thumb {
            width: 100%;
            min-width: 0;
            height: 190px;
        }
        .booking-actions-wrap {
            justify-content: flex-start;
            margin-top: 12px;
        }
        .booking-actions-wrap .btn-primary,
        .booking-actions-wrap .btn-secondary,
        .booking-actions-wrap .btn-danger,
        .booking-actions-wrap .btn-extend {
            font-size: 12px;
            padding: 6px 12px;
        }
        .extension-form-wrapper form > div {
            grid-template-columns: 1fr !important;
        }
    }
</style>';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <?php include '../includes/sidebar.php'; ?>

    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>My Bookings</h2>
                <p>Track, pay, or cancel your current and upcoming vehicle reservations.</p>
            </div>
            <div>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

        <?php if (isset($_SESSION['success_msg'])): ?>
            <div class="alert-base alert-success" style="margin-bottom:24px;">
                <i class="fa-solid fa-circle-check"></i>
                <?php echo htmlspecialchars($_SESSION['success_msg']); unset($_SESSION['success_msg']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_msg'])): ?>
            <div class="alert-base alert-error" style="margin-bottom:24px;">
                <i class="fa-solid fa-circle-xmark"></i>
                <?php echo htmlspecialchars($_SESSION['error_msg']); unset($_SESSION['error_msg']); ?>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php if (empty($bookings)): ?>
                <div class="col-12">
                    <div class="card-base" style="text-align:center;padding:64px 0;">
                        <i class="fa-solid fa-car-rear" style="font-size:40px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                        <h4 style="color:var(--white);font-weight:600;margin-bottom:8px;">No Bookings Found</h4>
                        <p style="color:var(--muted);font-size:14px;margin-bottom:24px;">You do not have any active or pending booking requests.</p>
                        <a href="../index.php#vehicles" class="btn-primary" style="padding:10px 24px;font-size:15px;">Browse Available Fleet</a>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($bookings as $b): 
                    $has_pending_extension = isset($pending_extensions[$b['id']]);
                    // Show extend button for more statuses
                    $can_extend = in_array($b['booking_status'], ['Pending', 'Approved', 'Picked Up', 'Active Rental', 'Overdue']);
                    // Also show if booking is not cancelled or rejected
                    if (!$can_extend && !in_array($b['booking_status'], ['Cancelled', 'Rejected'])) {
                        $can_extend = true;
                    }
                ?>
                    <div class="col-12">
                        <div class="card-base booking-card">
                            
                            <div class="booking-thumb">
                                <img src="<?php echo htmlspecialchars($b['image']); ?>" alt="Vehicle" loading="lazy">
                                <span class="vehicle-type-badge">
                                    <?php echo htmlspecialchars($b['vehicle_type']); ?>
                                </span>
                            </div>
                            
                            <div style="padding:20px;display:flex;flex-direction:column;justify-content:space-between;flex-grow:1;">
                                <div>
                                    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
                                        <h4 style="color:var(--white);font-weight:600;font-size:16px;margin:0;"><?php echo htmlspecialchars($b['vehicle_name']); ?></h4>
                                        <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($b['booking_status'])); ?>">
                                            <?php echo htmlspecialchars($b['booking_status']); ?>
                                        </span>
                                    </div>
                                    <p style="color:var(--muted);font-size:13px;margin-bottom:16px;">
                                        <?php echo htmlspecialchars($b['brand']); ?> • KES <?php echo number_format($b['price_per_day'], 0); ?> / day
                                    </p>
                                    
                                    <div style="padding:12px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-input);margin-bottom:16px;">
                                        <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;">
                                            <span style="color:var(--muted);">Pickup:</span>
                                            <span style="color:var(--white);font-weight:500;"><?php echo date('D, M d, Y', strtotime($b['pickup_date'])); ?></span>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;">
                                            <span style="color:var(--muted);">Return:</span>
                                            <span style="color:var(--white);font-weight:500;"><?php echo date('D, M d, Y', strtotime($b['return_date'])); ?></span>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;margin-bottom:12px;font-size:13px;">
                                            <span style="color:var(--muted);">Duration:</span>
                                            <span style="color:var(--info);font-weight:600;"><?php echo $b['total_days']; ?> <?php echo ($b['total_days'] == 1) ? 'Day' : 'Days'; ?></span>
                                        </div>
                                        <div style="border-top:1px solid var(--border);padding-top:10px;display:flex;justify-content:space-between;font-size:13px;">
                                            <span style="color:var(--muted);font-weight:600;">Total Price:</span>
                                            <span style="color:var(--white);font-weight:600;">KES <?php echo number_format($b['total_price'], 0); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                                    <div>
                                        <span style="display:block;font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">Payment</span>
                                        <span class="badge-status badge-<?php echo strtolower($b['payment_status']); ?>">
                                            <?php echo htmlspecialchars($b['payment_status']); ?>
                                        </span>
                                        <?php if ($has_pending_extension): ?>
                                            <span class="extension-pending-badge" style="margin-left:8px;">
                                                <i class="fa-solid fa-clock"></i> Extension Pending
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="booking-actions-wrap">
                                        <?php if ($b['payment_status'] === 'Pending' && !in_array($b['booking_status'], ['Cancelled', 'Rejected'])): ?>
                                            <a href="payments.php?booking_id=<?php echo $b['id']; ?>" class="btn-primary" style="padding:7px 14px;font-size:13px;">
                                                <i class="fa-solid fa-credit-card"></i> Pay Now
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($b['payment_status'] === 'Paid'): ?>
                                            <a href="receipt.php?id=<?php echo $b['id']; ?>" class="btn-secondary" style="padding:7px 14px;font-size:13px;">
                                                <i class="fa-solid fa-receipt"></i>
                                            </a>
                                        <?php endif; ?>

                                        <!-- EXTEND BUTTON - ALWAYS VISIBLE IF NOT CANCELLED/REJECTED -->
                                        <?php if (!in_array($b['booking_status'], ['Cancelled', 'Rejected'])): ?>
                                            <?php if ($has_pending_extension): ?>
                                                <button type="button" class="btn-extend" style="opacity:0.6;cursor:not-allowed;" disabled>
                                                    <i class="fa-solid fa-hourglass-half"></i> Extending...
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn-extend" onclick="toggleExtensionForm(<?php echo $b['id']; ?>)">
                                                    <i class="fa-solid fa-calendar-plus"></i> Extend
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if (in_array($b['booking_status'], ['Pending', 'Approved'])): ?>
                                            <?php $penalty_preview = sr_cancellation_penalty($b); ?>
                                            <form method="POST" onsubmit="return confirm('Cancel this booking? <?php echo $penalty_preview > 0 ? 'A same-day cancellation penalty of KES ' . number_format($penalty_preview, 0) . ' will be deducted from any refund.' : 'No cancellation penalty applies today.'; ?>');" style="margin:0;">
                                                <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                <button type="submit" name="cancel_booking" class="btn-danger" style="padding:7px 14px;font-size:13px;">
                                                    <i class="fa-solid fa-xmark"></i> Cancel
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <form method="POST" onsubmit="return confirm('Are you sure you want to permanently delete this booking?');" style="margin:0;">
                                            <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                            <button type="submit" name="delete_booking" class="btn-secondary" style="padding:7px 14px;font-size:13px;color:var(--danger);border-color:rgba(239,68,68,0.25);">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <!-- Extension Form -->
                                <?php if (!in_array($b['booking_status'], ['Cancelled', 'Rejected']) && !$has_pending_extension): ?>
                                    <div class="extension-form-wrapper" id="extensionForm<?php echo $b['id']; ?>" style="display:none;">
                                        <form method="POST">
                                            <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                            <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end;">
                                                <div class="form-group" style="margin:0;">
                                                    <label style="font-size:12px;color:var(--muted);">New Return Date</label>
                                                    <input type="date" 
                                                           name="requested_return_date" 
                                                           min="<?php echo date('Y-m-d', strtotime($b['return_date'] . ' +1 day')); ?>"
                                                           value="<?php echo date('Y-m-d', strtotime($b['return_date'] . ' +3 days')); ?>"
                                                           required
                                                           style="width:100%;">
                                                </div>
                                                <div class="form-group" style="margin:0;">
                                                    <label style="font-size:12px;color:var(--muted);">Reason</label>
                                                    <input type="text" 
                                                           name="extension_reason" 
                                                           placeholder="e.g., Need extra days for safari"
                                                           required
                                                           style="width:100%;">
                                                </div>
                                                <div style="display:flex;gap:8px;">
                                                    <button type="button" class="btn-secondary" style="padding:7px 14px;font-size:13px;" onclick="toggleExtensionForm(<?php echo $b['id']; ?>)">
                                                        Cancel
                                                    </button>
                                                    <button type="submit" name="request_extension" class="btn-primary" style="padding:7px 14px;font-size:13px;">
                                                        <i class="fa-solid fa-paper-plane"></i> Submit
                                                    </button>
                                                </div>
                                            </div>
                                            <div style="margin-top:8px;font-size:12px;color:var(--muted);">
                                                <i class="fa-solid fa-info-circle"></i> 
                                                Current return date: <strong style="color:var(--white);"><?php echo date('M d, Y', strtotime($b['return_date'])); ?></strong>
                                                <?php if (in_array($b['booking_status'], ['Pending', 'Approved'])): ?>
                                                    <span style="color:var(--warning);margin-left:8px;">
                                                        <i class="fa-solid fa-triangle-exclamation"></i> Note: Extension will be processed after booking is confirmed.
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </form>
                                    </div>
                                <?php endif; ?>

                                <?php list($progress_steps, $active_step) = sr_booking_progress_steps($b); ?>
                                <details class="booking-progress">
                                    <summary>Progress: <span><?php echo htmlspecialchars($progress_steps[$active_step]); ?></span></summary>
                                    <div class="booking-progress-steps">
                                        <?php foreach ($progress_steps as $idx => $step): ?>
                                            <span class="badge-status <?php echo $idx <= $active_step ? 'badge-approved' : 'badge-cancelled'; ?>" style="font-size:10px;">
                                                <?php echo htmlspecialchars($step); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </details>

                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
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
});

function toggleExtensionForm(id) {
    const form = document.getElementById("extensionForm" + id);
    if (form) {
        if (form.style.display === "none" || form.style.display === "") {
            form.style.display = "block";
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            form.style.display = "none";
        }
    }
}

document.addEventListener('click', function(event) {
    const extensionForms = document.querySelectorAll('.extension-form-wrapper');
    extensionForms.forEach(form => {
        if (form.style.display === 'block') {
            const isClickInside = form.contains(event.target);
            const isExtendButton = event.target.closest('.btn-extend');
            if (!isClickInside && !isExtendButton) {
                form.style.display = 'none';
            }
        }
    });
});
</script>

<?php include '../includes/footer.php'; ?>