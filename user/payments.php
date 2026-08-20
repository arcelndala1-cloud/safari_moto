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
$booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : null;
$error = "";
$success = "";
$active_invoice = null;

// Fetch Invoice details if booking_id is provided
if ($booking_id) {
    $stmt = $conn->prepare("
        SELECT b.*, v.vehicle_name, v.vehicle_type, v.brand, v.price_per_day
        FROM bookings b
        JOIN vehicles v ON b.vehicle_id = v.id
        WHERE b.id = ? AND b.user_id = ? AND b.payment_status IN ('Pending', 'Unpaid') AND b.booking_status NOT IN ('Cancelled', 'Rejected')
        LIMIT 1
    ");
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $active_invoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$active_invoice) {
        $error = "Invoice not found or already paid.";
    }
}

// Handle SIMULATED M-Pesa Payment - AUTOMATIC CONFIRMATION
if (isset($_POST['simulate_mpesa_payment']) && $active_invoice) {
    $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    if (strlen($phone) == 9) {
        $phone = '254' . $phone;
    } elseif (strlen($phone) == 10 && substr($phone, 0, 1) == '0') {
        $phone = '254' . substr($phone, 1);
    }
    
    if (strlen($phone) != 12 || substr($phone, 0, 3) != '254') {
        $error = "Invalid phone number. Please use format: 0712345678";
    } else {
        $amount = $active_invoice['total_price'];
        $transaction_code = 'SIM' . strtoupper(substr(md5(time() . $booking_id), 0, 7));
        $checkout_id = 'SIM_' . time() . '_' . rand(1000, 9999);
        
        // Start transaction for data integrity
        $conn->begin_transaction();
        
        try {
            // FIXED: Correct INSERT statement without user_id and with proper placeholders
            $stmt = $conn->prepare("
                INSERT INTO payments (
                    booking_id, 
                    amount, 
                    payment_method, 
                    transaction_code, 
                    checkout_request_id,
                    payment_status, 
                    payment_date,
                    confirmed_at,
                    admin_notes,
                    created_at
                ) VALUES (?, ?, 'M-Pesa (Simulated)', ?, ?, 'Paid', NOW(), NOW(), ?, NOW())
            ");
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $admin_notes = "Simulated M-Pesa payment. Phone: {$phone}, Checkout ID: {$checkout_id}";
            $stmt->bind_param("idsss", $booking_id, $amount, $transaction_code, $checkout_id, $admin_notes);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to record payment: " . $stmt->error);
            }
            $payment_id = $stmt->insert_id;
            $stmt->close();
            
            // Update booking - mark as PAID and APPROVED
            $stmtBook = $conn->prepare("
                UPDATE bookings 
                SET payment_status = 'Paid',
                    booking_status = CASE 
                        WHEN booking_status = 'Pending' THEN 'Approved' 
                        ELSE booking_status 
                    END
                WHERE id = ?
            ");
            if (!$stmtBook) {
                throw new Exception("Prepare booking update failed: " . $conn->error);
            }
            $stmtBook->bind_param("i", $booking_id);
            if (!$stmtBook->execute()) {
                throw new Exception("Failed to update booking: " . $stmtBook->error);
            }
            $stmtBook->close();
            
            // Update vehicle status to 'reserved'
            $stmtVeh = $conn->prepare("
                UPDATE vehicles v
                JOIN bookings b ON v.id = b.vehicle_id
                SET v.status = 'reserved'
                WHERE b.id = ?
            ");
            if ($stmtVeh) {
                $stmtVeh->bind_param("i", $booking_id);
                $stmtVeh->execute();
                $stmtVeh->close();
            }
            
            // Commit transaction
            $conn->commit();
            
            // Log the transaction
            if (function_exists('sr_log_admin')) {
                sr_log_admin($conn, $user_id, 'Simulated Payment Completed', 
                    "Payment #{$payment_id} for booking #BK-00{$booking_id} - Transaction: {$transaction_code}");
            }
            
            // Notify user
            if (function_exists('sr_notify')) {
                sr_notify($conn, $user_id, null, 'Payment Confirmed', 
                    "Your simulated M-Pesa payment of KES " . number_format($amount, 0) . 
                    " for {$active_invoice['vehicle_name']} has been confirmed. Transaction: {$transaction_code}");
            }
            
            // Notify admin
            if (function_exists('sr_notify')) {
                sr_notify($conn, null, 'admin', 'Payment Received (Simulated)', 
                    "User has paid KES " . number_format($amount, 0) . 
                    " for booking #BK-00{$booking_id}. Transaction: {$transaction_code}");
            }
            
            $_SESSION['success_msg'] = "✅ Payment successful! Your booking #BK-00{$booking_id} is now confirmed and approved.";
            header("Location: my_bookings.php");
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Payment processing failed: " . $e->getMessage();
        }
    }
}

// Handle Card Payment
if (isset($_POST['process_card']) && $active_invoice) {
    $cardholder = trim($_POST['cardholder'] ?? '');
    $card_number = preg_replace('/\s/', '', $_POST['cardnumber'] ?? '');
    $card_expiry = trim($_POST['cardexpiry'] ?? '');
    $card_cvv = trim($_POST['cardcvv'] ?? '');
    
    // Basic validation
    if (empty($cardholder) || strlen($cardholder) < 3) {
        $error = "Please enter a valid cardholder name.";
    } elseif (strlen($card_number) < 16) {
        $error = "Please enter a valid card number.";
    } elseif (!preg_match('/^\d{2}\/\d{2}$/', $card_expiry)) {
        $error = "Please enter expiry date in MM/YY format.";
    } elseif (strlen($card_cvv) < 3) {
        $error = "Please enter a valid CVV code.";
    } else {
        $conn->begin_transaction();
        
        try {
            $amount = $active_invoice['total_price'];
            $transaction_code = "CRD" . strtoupper(substr(md5(time() . $booking_id), 0, 7));
            
            $stmt = $conn->prepare("
                INSERT INTO payments (
                    booking_id, 
                    amount, 
                    payment_method, 
                    transaction_code, 
                    payment_status, 
                    payment_date,
                    confirmed_at,
                    admin_notes,
                    created_at
                ) VALUES (?, ?, 'Card', ?, 'Paid', NOW(), NOW(), ?, NOW())
            ");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $admin_notes = "Card payment processed. Cardholder: {$cardholder}, Last 4: " . substr($card_number, -4);
            $stmt->bind_param("idss", $booking_id, $amount, $transaction_code, $admin_notes);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to record payment: " . $stmt->error);
            }
            $stmt->close();
            
            // Update booking
            $stmtBook = $conn->prepare("
                UPDATE bookings 
                SET payment_status = 'Paid',
                    booking_status = CASE 
                        WHEN booking_status = 'Pending' THEN 'Approved' 
                        ELSE booking_status 
                    END
                WHERE id = ?
            ");
            if (!$stmtBook) {
                throw new Exception("Prepare booking update failed: " . $conn->error);
            }
            $stmtBook->bind_param("i", $booking_id);
            $stmtBook->execute();
            $stmtBook->close();
            
            // Update vehicle
            $stmtVeh = $conn->prepare("
                UPDATE vehicles v
                JOIN bookings b ON v.id = b.vehicle_id
                SET v.status = 'reserved'
                WHERE b.id = ?
            ");
            if ($stmtVeh) {
                $stmtVeh->bind_param("i", $booking_id);
                $stmtVeh->execute();
                $stmtVeh->close();
            }
            
            $conn->commit();
            
            if (function_exists('sr_notify')) {
                sr_notify($conn, $user_id, null, 'Payment Confirmed', 
                    "Your card payment for {$active_invoice['vehicle_name']} has been confirmed. Transaction: {$transaction_code}");
            }
            
            $_SESSION['success_msg'] = "✅ Card payment processed successfully! Transaction code: {$transaction_code}";
            header("Location: my_bookings.php");
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Payment processing failed: " . $e->getMessage();
        }
    }
}

// Handle Cash Payment
if (isset($_POST['process_cash']) && $active_invoice) {
    $conn->begin_transaction();
    
    try {
        $amount = $active_invoice['total_price'];
        $transaction_code = "CSH" . strtoupper(substr(md5(time() . $booking_id), 0, 7));
        
        $stmt = $conn->prepare("
            INSERT INTO payments (
                booking_id, 
                amount, 
                payment_method, 
                transaction_code, 
                payment_status, 
                payment_notes,
                created_at
            ) VALUES (?, ?, 'Cash', ?, 'Pending', 'Cash payment committed, awaiting admin confirmation', NOW())
        ");
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ids", $booking_id, $amount, $transaction_code);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to record payment: " . $stmt->error);
        }
        $stmt->close();
        
        // Update booking payment status
        $stmtBook = $conn->prepare("UPDATE bookings SET payment_status = 'Pending' WHERE id = ?");
        if (!$stmtBook) {
            throw new Exception("Prepare booking update failed: " . $conn->error);
        }
        $stmtBook->bind_param("i", $booking_id);
        $stmtBook->execute();
        $stmtBook->close();
        
        $conn->commit();
        
        if (function_exists('sr_notify')) {
            sr_notify($conn, null, 'admin', 'Cash Payment Committed', 
                "User has committed to cash payment for booking #BK-00{$booking_id}. Transaction: {$transaction_code}");
            sr_notify($conn, $user_id, null, 'Cash Payment Committed', 
                "Your cash payment commitment for {$active_invoice['vehicle_name']} has been recorded.");
        }
        
        $_SESSION['success_msg'] = "💰 Cash payment commitment recorded! Please visit our office to complete payment.";
        header("Location: my_bookings.php");
        exit();
        
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Failed to record cash payment commitment: " . $e->getMessage();
    }
}

// Fetch payment history
$payments_history = [];
$stmt = $conn->prepare("
    SELECT p.*, b.pickup_date, b.return_date, v.vehicle_name 
    FROM payments p
    JOIN bookings b ON p.booking_id = b.id
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.user_id = ?
    ORDER BY p.created_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $payments_history[] = $row;
}
$stmt->close();

// Check for session messages
if (isset($_SESSION['success_msg'])) {
    $success = $_SESSION['success_msg'];
    unset($_SESSION['success_msg']);
}
if (isset($_SESSION['error_msg'])) {
    $error = $_SESSION['error_msg'];
    unset($_SESSION['error_msg']);
}

$page_title = "Billing & Payments";
$no_nav = true;
$depth = 1;
$active_page = 'my_bookings';
$extra_css = '<style>
    .payment-method-tab {
        cursor: pointer;
        transition: all 0.2s ease;
        padding: 10px 20px;
        border: 1px solid var(--border);
        border-radius: var(--radius-input);
        background: transparent;
        color: var(--muted);
        font-family: var(--font);
        font-size: 14px;
        font-weight: 500;
    }
    .payment-method-tab.active {
        background: var(--accent);
        color: var(--black);
        border-color: var(--accent);
    }
    .payment-method-tab:hover:not(.active) {
        border-color: var(--border-light);
        color: var(--white);
    }
    .payment-pane {
        display: none;
        animation: fadeIn 0.3s ease;
    }
    .payment-pane.active {
        display: block;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .payment-summary-item {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid var(--border);
    }
    .payment-summary-item:last-child {
        border-bottom: none;
    }
    .payment-summary-item .label {
        color: var(--muted);
        font-size: 13px;
    }
    .payment-summary-item .value {
        color: var(--white);
        font-weight: 500;
        font-size: 13px;
    }
    .payment-summary-item .value.total {
        font-size: 18px;
        font-weight: 700;
        color: var(--accent);
    }
    .sim-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.85);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
    }
    .sim-overlay.active {
        display: flex;
    }
    .sim-content {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-card);
        padding: 40px;
        text-align: center;
        max-width: 400px;
        width: 90%;
    }
    .sim-spinner {
        display: inline-block;
        width: 40px;
        height: 40px;
        border: 3px solid rgba(249,115,22,0.2);
        border-top-color: var(--accent);
        border-radius: 50%;
        animation: spin 1s linear infinite;
        margin-bottom: 20px;
    }
    @keyframes spin {
        100% { transform: rotate(360deg); }
    }
    .mpesa-test-info {
        margin-top: 12px;
        padding: 12px;
        background: rgba(34, 197, 94, 0.1);
        border: 1px solid rgba(34, 197, 94, 0.25);
        border-radius: var(--radius-input);
        font-size: 12px;
        color: var(--success);
    }
    .payment-badge-paid {
        background: rgba(34, 197, 94, 0.15);
        color: var(--success);
        border: 1px solid rgba(34, 197, 94, 0.25);
        padding: 2px 10px;
        border-radius: var(--radius-input);
        font-size: 11px;
        font-weight: 600;
    }
    @media (max-width: 767.98px) {
        .payment-method-tab {
            padding: 8px 12px;
            font-size: 12px;
        }
        .payment-summary-item {
            flex-direction: column;
            gap: 4px;
        }
        .payment-summary-item .value.total {
            font-size: 16px;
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
                <h2>Billing & Payments</h2>
                <p>Complete active invoices or view historical billing transactions ledger.</p>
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

        <div class="row g-4">
            
            <!-- ACTIVE INVOICE PANEL -->
            <?php if ($active_invoice): ?>
                <div class="col-lg-5">
                    <div class="card-base" style="height:100%;">
                        <div style="margin-bottom:20px;">
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Summary</p>
                            <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Invoice Details</p>
                        </div>
                        
                        <div style="padding:16px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-card);font-size:13px;">
                            <div class="payment-summary-item">
                                <span class="label">Booking ID</span>
                                <span class="value">#BK-00<?php echo $active_invoice['id']; ?></span>
                            </div>
                            <div class="payment-summary-item">
                                <span class="label">Vehicle</span>
                                <strong class="value"><?php echo htmlspecialchars($active_invoice['vehicle_name']); ?></strong>
                            </div>
                            <div class="payment-summary-item">
                                <span class="label">Category</span>
                                <span class="value"><?php echo htmlspecialchars($active_invoice['brand'] . ' • ' . $active_invoice['vehicle_type']); ?></span>
                            </div>
                            <div class="payment-summary-item">
                                <span class="label">Pickup</span>
                                <span class="value"><?php echo date('M d, Y', strtotime($active_invoice['pickup_date'])); ?></span>
                            </div>
                            <div class="payment-summary-item">
                                <span class="label">Return</span>
                                <span class="value"><?php echo date('M d, Y', strtotime($active_invoice['return_date'])); ?></span>
                            </div>
                            <div class="payment-summary-item">
                                <span class="label">Duration</span>
                                <span class="value" style="color:var(--info);font-weight:600;"><?php echo $active_invoice['total_days']; ?> Days</span>
                            </div>
                            <div class="payment-summary-item" style="border-top:1px solid var(--border);padding-top:12px;margin-top:4px;">
                                <span class="label" style="font-weight:600;font-size:14px;">Amount Due</span>
                                <span class="value total">KES <?php echo number_format($active_invoice['total_price'], 0); ?></span>
                            </div>
                            <div class="payment-summary-item" style="border-top:1px solid var(--border);padding-top:12px;margin-top:4px;">
                                <span class="label" style="font-weight:600;font-size:14px;">Status</span>
                                <span class="value"><span class="payment-badge-paid">⚠️ Pending Payment</span></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PAYMENT METHODS -->
                <div class="col-lg-7">
                    <div class="card-base" style="height:100%;">
                        <div style="margin-bottom:20px;">
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Checkout</p>
                            <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Choose Payment Method</p>
                        </div>
                        
                        <!-- Payment Method Tabs -->
                        <div style="display:flex;gap:8px;margin-bottom:24px;flex-wrap:wrap;">
                            <button type="button" class="payment-method-tab active" data-tab="mpesa" onclick="switchPaymentTab('mpesa')">
                                <i class="fa-solid fa-mobile-screen" style="margin-right:6px;"></i> M-Pesa (Demo)
                            </button>
                            <button type="button" class="payment-method-tab" data-tab="card" onclick="switchPaymentTab('card')">
                                <i class="fa-solid fa-credit-card" style="margin-right:6px;"></i> Card
                            </button>
                            <button type="button" class="payment-method-tab" data-tab="cash" onclick="switchPaymentTab('cash')">
                                <i class="fa-solid fa-money-bill" style="margin-right:6px;"></i> Cash
                            </button>
                        </div>

                        <!-- M-Pesa Pane - SIMULATED -->
                        <div class="payment-pane active" id="pane-mpesa">
                            <form method="POST" id="mpesaForm">
                                <input type="hidden" name="simulate_mpesa_payment" value="1">
                                <p style="color:var(--muted);font-size:13px;margin-bottom:16px;">
                                    <strong>🔵 Demo Mode:</strong> Enter any M-Pesa number to simulate payment. The payment will be automatically confirmed.
                                </p>
                                <div class="form-group">
                                    <label>M-Pesa Phone Number</label>
                                    <input type="tel" id="phone" name="phone" placeholder="e.g. 0712345678" required>
                                    <small style="color:var(--muted);font-size:11px;">Format: 0712345678 (Kenyan number)</small>
                                </div>
                                <button type="button" class="btn-primary" style="width:100%;justify-content:center;padding:12px;" onclick="initiateMpesa();">
                                    <i class="fa-solid fa-bell"></i> Pay KES <?php echo number_format($active_invoice['total_price'], 0); ?>
                                </button>
                            </form>
                            <div class="mpesa-test-info">
                                <i class="fa-solid fa-info-circle"></i> 
                                <strong>Demo Mode:</strong> Payment will be confirmed immediately. No real money will be deducted.
                            </div>
                        </div>
                        
                        <!-- Card Pane -->
                        <div class="payment-pane" id="pane-card" style="display:none;">
                            <form method="POST" id="cardForm">
                                <input type="hidden" name="process_card" value="1">
                                <p style="color:var(--muted);font-size:13px;margin-bottom:16px;">
                                    Enter your card details to process payment securely.
                                </p>
                                <div class="form-group">
                                    <label>Cardholder Name</label>
                                    <input type="text" name="cardholder" placeholder="Alex Kamau" required>
                                </div>
                                <div class="form-group">
                                    <label>Card Number</label>
                                    <input type="text" name="cardnumber" placeholder="4000 1234 5678 9010" required maxlength="19">
                                </div>
                                <div class="row g-3" style="margin-bottom:16px;">
                                    <div class="col-6">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label>Expiry Date</label>
                                            <input type="text" name="cardexpiry" placeholder="MM/YY" required>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label>CVV</label>
                                            <input type="password" name="cardcvv" placeholder="123" required maxlength="4">
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn-primary" style="width:100%;justify-content:center;padding:12px;">
                                    <i class="fa-solid fa-shield-halved"></i> Pay KES <?php echo number_format($active_invoice['total_price'], 0); ?>
                                </button>
                            </form>
                        </div>

                        <!-- Cash Pane -->
                        <div class="payment-pane" id="pane-cash" style="display:none;">
                            <form method="POST" id="cashForm">
                                <input type="hidden" name="process_cash" value="1">
                                <p style="color:var(--muted);font-size:13px;margin-bottom:16px;">
                                    Commit to paying cash at our main office. Your booking will be confirmed once payment is received.
                                </p>
                                <div class="alert-base alert-warning" style="margin-bottom:16px;">
                                    <i class="fa-solid fa-circle-exclamation"></i> 
                                    Booking remains pending until cash payment is confirmed by admin.
                                </div>
                                <div class="form-group">
                                    <label>Office Location</label>
                                    <p style="color:var(--white);font-size:13px;margin:0;">
                                        <i class="fa-solid fa-location-dot" style="color:var(--accent);"></i> 
                                        Safari Moto Rentals, Nairobi CBD
                                    </p>
                                </div>
                                <button type="submit" class="btn-primary" style="width:100%;justify-content:center;padding:12px;">
                                    <i class="fa-solid fa-hand-holding-dollar"></i> Commit to Pay KES <?php echo number_format($active_invoice['total_price'], 0); ?>
                                </button>
                            </form>
                        </div>

                    </div>
                </div>
            <?php else: ?>
                <div class="col-12">
                    <div class="card-base" style="text-align:center;padding:48px 0;">
                        <i class="fa-solid fa-receipt" style="font-size:40px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                        <h4 style="color:var(--white);font-weight:600;margin-bottom:8px;">No Active Invoices</h4>
                        <p style="color:var(--muted);font-size:14px;margin-bottom:16px;">You don't have any pending payments at this time.</p>
                        <a href="my_bookings.php" class="btn-primary">Back to Bookings</a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- PAYMENT HISTORY -->
            <div class="col-12">
                <div class="card-base">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Records</p>
                        <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Payment History</p>
                    </div>
                    
                    <?php if (empty($payments_history)): ?>
                        <div style="text-align:center;padding:32px 0;">
                            <i class="fa-solid fa-receipt" style="font-size:32px;color:var(--border-light);margin-bottom:12px;display:block;"></i>
                            <p style="color:var(--muted);font-size:14px;margin:0;">No payment history found.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="custom-table">
                                <thead>
                                    <tr>
                                        <th>Receipt ID</th>
                                        <th>Vehicle</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Transaction</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments_history as $ph): ?>
                                        <tr>
                                            <td style="color:var(--accent);font-weight:600;">#PAY-00<?php echo $ph['id']; ?></td>
                                            <td><?php echo htmlspecialchars($ph['vehicle_name']); ?></td>
                                            <td style="font-weight:600;color:var(--white);">KES <?php echo number_format($ph['amount'], 0); ?></td>
                                            <td style="color:var(--muted);"><?php echo htmlspecialchars($ph['payment_method']); ?></td>
                                            <td style="font-family:monospace;font-size:12px;color:var(--info);"><?php echo htmlspecialchars($ph['transaction_code']); ?></td>
                                            <td>
                                                <?php if ($ph['payment_status'] == 'Paid'): ?>
                                                    <span class="badge-status badge-paid">✅ Paid</span>
                                                <?php elseif ($ph['payment_status'] == 'Pending'): ?>
                                                    <span class="badge-status badge-pending">⏳ Pending</span>
                                                <?php else: ?>
                                                    <span class="badge-status badge-<?php echo strtolower($ph['payment_status']); ?>">
                                                        <?php echo htmlspecialchars($ph['payment_status']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-size:12px;color:var(--muted);"><?php echo date('M d, Y H:i', strtotime($ph['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </main>
</div>

<!-- Processing Overlay -->
<div class="sim-overlay" id="simOverlay">
    <div class="sim-content">
        <div class="sim-spinner" id="simSpinner"></div>
        <h5 id="simTitle" style="color:var(--white);font-weight:600;margin-bottom:8px;">Processing Payment...</h5>
        <p id="simBody" style="color:var(--muted);font-size:14px;margin:0;">Please wait while we confirm your payment.</p>
        <button id="simCloseBtn" style="display:none;margin-top:20px;padding:8px 24px;background:var(--accent);color:var(--black);border:none;border-radius:var(--radius-input);cursor:pointer;font-weight:600;">
            Continue
        </button>
    </div>
</div>

<script>
// Payment Tab Switching
function switchPaymentTab(tab) {
    document.querySelectorAll('.payment-method-tab').forEach(t => {
        t.classList.remove('active');
    });
    document.querySelector(`.payment-method-tab[data-tab="${tab}"]`).classList.add('active');
    
    document.querySelectorAll('.payment-pane').forEach(p => {
        p.style.display = 'none';
        p.classList.remove('active');
    });
    const pane = document.getElementById('pane-' + tab);
    pane.style.display = 'block';
    pane.classList.add('active');
}

// M-Pesa Initiation - SIMULATED
function initiateMpesa() {
    const phone = document.getElementById('phone').value;
    if (!phone) {
        alert('Please enter your M-Pesa phone number.');
        return;
    }
    
    const phoneClean = phone.replace(/\D/g, '');
    if (phoneClean.length < 9) {
        alert('Please enter a valid phone number (e.g., 0712345678)');
        return;
    }
    
    const overlay = document.getElementById('simOverlay');
    const spinner = document.getElementById('simSpinner');
    const title = document.getElementById('simTitle');
    const body = document.getElementById('simBody');
    const closeBtn = document.getElementById('simCloseBtn');
    
    overlay.classList.add('active');
    spinner.style.display = 'block';
    title.innerHTML = 'Processing Payment...';
    body.innerHTML = `Simulating M-Pesa payment of KES <?php echo number_format($active_invoice['total_price'] ?? 0, 0); ?> from ${phone}.`;
    closeBtn.style.display = 'none';
    
    let countdown = 4;
    const interval = setInterval(function() {
        countdown--;
        if (countdown <= 0) {
            clearInterval(interval);
            spinner.style.display = 'none';
            title.innerHTML = '✅ Payment Successful!';
            body.innerHTML = 'Your payment has been confirmed. Your booking is now approved.';
            closeBtn.style.display = 'inline-block';
            closeBtn.innerHTML = 'Continue to My Bookings';
            closeBtn.onclick = function() {
                document.getElementById('mpesaForm').submit();
            };
            // Auto-submit after 3 seconds
            setTimeout(function() {
                document.getElementById('mpesaForm').submit();
            }, 3000);
        }
    }, 1000);
}

// Card Input Formatting
document.addEventListener('DOMContentLoaded', function() {
    const cardNumber = document.querySelector('input[name="cardnumber"]');
    if (cardNumber) {
        cardNumber.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(\d{4})(?=\d)/g, '$1 ');
            e.target.value = value;
        });
    }
    
    const cardExpiry = document.querySelector('input[name="cardexpiry"]');
    if (cardExpiry) {
        cardExpiry.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 2) {
                value = value.substring(0, 2) + '/' + value.substring(2, 4);
            }
            e.target.value = value;
        });
    }
    
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.querySelector('.sidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
    }
});

// Auto-hide alerts
document.addEventListener('DOMContentLoaded', function() {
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