<?php
// payment/callback.php
// M-Pesa Daraja STK Push Instant Payment Notification (IPN) Callback Handler

// Skip ngrok browser warning
header("ngrok-skip-browser-warning: true");

// Set JSON header response
header("Content-Type: application/json");

// Log raw callback payload for debugging
$rawPayload = file_get_contents('php://input');
$logFile = __DIR__ . '/callback_log.txt';
$timestamp = date("Y-m-d H:i:s");

file_put_contents($logFile, "[$timestamp] === NEW CALLBACK ===\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Raw Payload: " . $rawPayload . "\n", FILE_APPEND);

// Check if we have valid input
if (empty($rawPayload)) {
    file_put_contents($logFile, "[$timestamp] Empty payload received\n", FILE_APPEND);
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Empty payload"]);
    exit();
}

$data = json_decode($rawPayload, true);

// Check if JSON is valid
if (json_last_error() !== JSON_ERROR_NONE) {
    file_put_contents($logFile, "[$timestamp] JSON decode error: " . json_last_error_msg() . "\n", FILE_APPEND);
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid JSON"]);
    exit();
}

if (!isset($data['Body']['stkCallback'])) {
    file_put_contents($logFile, "[$timestamp] Invalid payload structure\n", FILE_APPEND);
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid payload"]);
    exit();
}

$callback = $data['Body']['stkCallback'];
$checkoutRequestID = $callback['CheckoutRequestID'] ?? '';
$resultCode = intval($callback['ResultCode'] ?? -1);
$resultDesc = $callback['ResultDesc'] ?? '';

// Get transaction details from callback metadata
$transactionId = null;
$amount = 0;
$phoneNumber = null;

if (isset($callback['CallbackMetadata']['Item'])) {
    foreach ($callback['CallbackMetadata']['Item'] as $item) {
        if ($item['Name'] === 'TransactionID') {
            $transactionId = $item['Value'] ?? null;
        } elseif ($item['Name'] === 'Amount') {
            $amount = $item['Value'] ?? 0;
        } elseif ($item['Name'] === 'PhoneNumber') {
            $phoneNumber = $item['Value'] ?? null;
        }
    }
}

// Log all relevant information
file_put_contents($logFile, "[$timestamp] Checkout ID: $checkoutRequestID\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Result Code: $resultCode\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Result Desc: $resultDesc\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Transaction ID: $transactionId\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Amount: $amount\n", FILE_APPEND);
file_put_contents($logFile, "[$timestamp] Phone: $phoneNumber\n", FILE_APPEND);

// Include DB configuration
require_once __DIR__ . '/../config/db.php';

// Check if database connection is successful
if (!$conn) {
    file_put_contents($logFile, "[$timestamp] Database connection failed!\n", FILE_APPEND);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit();
}

// Start transaction for data integrity
$conn->begin_transaction();

try {
    if ($resultCode === 0 && !empty($checkoutRequestID)) {
        // Payment was successful!
        file_put_contents($logFile, "[$timestamp] Payment successful for checkout: $checkoutRequestID\n", FILE_APPEND);
        
        // First, check if payment already exists and is already processed
        $checkStmt = $conn->prepare("
            SELECT id, payment_status, booking_id 
            FROM payments 
            WHERE checkout_request_id = ? 
            LIMIT 1
        ");
        $checkStmt->bind_param("s", $checkoutRequestID);
        $checkStmt->execute();
        $existingPayment = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        
        if ($existingPayment && $existingPayment['payment_status'] === 'Paid') {
            file_put_contents($logFile, "[$timestamp] Payment already processed as Paid. Skipping duplicate.\n", FILE_APPEND);
            $conn->commit();
            echo json_encode([
                "status" => "success",
                "message" => "Payment already processed.",
                "checkout_id" => $checkoutRequestID,
                "transaction_id" => $transactionId
            ]);
            $conn->close();
            exit();
        }
        
        // Update payments table using checkout_request_id
        $stmt = $conn->prepare("
            UPDATE payments 
            SET payment_status = 'Paid', 
                transaction_code = COALESCE(?, transaction_code),
                confirmed_at = NOW(),
                admin_notes = CONCAT('M-Pesa successful: ', ?)
            WHERE checkout_request_id = ?
        ");
        
        if (!$stmt) {
            throw new Exception("Failed to prepare payment update statement: " . $conn->error);
        }
        
        $stmt->bind_param("sss", $transactionId, $resultDesc, $checkoutRequestID);
        $stmt->execute();
        $affectedRows = $stmt->affected_rows;
        $stmt->close();
        
        file_put_contents($logFile, "[$timestamp] Payments updated: $affectedRows row(s)\n", FILE_APPEND);
        
        // Find the corresponding booking_id from the payments table
        $stmtFind = $conn->prepare("
            SELECT p.booking_id, b.user_id
            FROM payments p
            JOIN bookings b ON b.id = p.booking_id
            WHERE p.checkout_request_id = ?
            LIMIT 1
        ");
        
        if ($stmtFind) {
            $stmtFind->bind_param("s", $checkoutRequestID);
            $stmtFind->execute();
            $res = $stmtFind->get_result()->fetch_assoc();
            $stmtFind->close();

            if ($res) {
                $bookingId = $res['booking_id'];
                $userId = $res['user_id'];
                
                file_put_contents($logFile, "[$timestamp] Found booking #$bookingId for user #$userId\n", FILE_APPEND);
                
                // Update booking payment_status to 'Paid'
                $stmtBook = $conn->prepare("
                    UPDATE bookings 
                    SET payment_status = 'Paid',
                        booking_status = CASE 
                            WHEN booking_status = 'Pending' THEN 'Approved' 
                            ELSE booking_status 
                        END
                    WHERE id = ?
                ");
                if ($stmtBook) {
                    $stmtBook->bind_param("i", $bookingId);
                    $stmtBook->execute();
                    $stmtBook->close();
                    file_put_contents($logFile, "[$timestamp] Booking #$bookingId updated to Paid\n", FILE_APPEND);
                }
                
                // Update vehicle status to 'reserved'
                $stmtVeh = $conn->prepare("
                    UPDATE vehicles v
                    JOIN bookings b ON v.id = b.vehicle_id
                    SET v.status = 'reserved'
                    WHERE b.id = ?
                ");
                if ($stmtVeh) {
                    $stmtVeh->bind_param("i", $bookingId);
                    $stmtVeh->execute();
                    $stmtVeh->close();
                    file_put_contents($logFile, "[$timestamp] Vehicle status updated to reserved\n", FILE_APPEND);
                }
                
                // Send notification to user
                try {
                    // Get user details
                    $stmtUser = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
                    $stmtUser->bind_param("i", $userId);
                    $stmtUser->execute();
                    $user = $stmtUser->get_result()->fetch_assoc();
                    $stmtUser->close();
                    
                    if ($user) {
                        // Insert notification
                        $stmtNotif = $conn->prepare("
                            INSERT INTO notifications (user_id, title, message, type, created_at) 
                            VALUES (?, 'Payment Confirmed', ?, 'payment', NOW())
                        ");
                        $notifMsg = "Your M-Pesa payment of KES " . number_format($amount, 0) . 
                                   " for booking #BK-00$bookingId has been confirmed. Transaction: $transactionId";
                        $stmtNotif->bind_param("is", $userId, $notifMsg);
                        $stmtNotif->execute();
                        $stmtNotif->close();
                        
                        file_put_contents($logFile, "[$timestamp] Notification sent to user #$userId\n", FILE_APPEND);
                        
                        // Send email
                        if (function_exists('sr_send_email')) {
                            sr_send_email($conn, $userId, $user['email'], 'Payment Confirmed - Safari Moto', 
                                "Hello {$user['username']},\n\n" .
                                "Your M-Pesa payment for booking #BK-00$bookingId has been confirmed.\n" .
                                "Amount: KES " . number_format($amount, 0) . "\n" .
                                "Transaction ID: $transactionId\n\n" .
                                "Your booking is now confirmed and approved.\n\n" .
                                "Thank you for choosing Safari Moto!"
                            );
                            file_put_contents($logFile, "[$timestamp] Email sent to {$user['email']}\n", FILE_APPEND);
                        }
                    }
                } catch (Exception $e) {
                    file_put_contents($logFile, "[$timestamp] Notification error: " . $e->getMessage() . "\n", FILE_APPEND);
                }
            } else {
                file_put_contents($logFile, "[$timestamp] No booking found for checkout: $checkoutRequestID\n", FILE_APPEND);
            }
        }
        
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Callback processed successfully. Payment marked as Paid.",
            "checkout_id" => $checkoutRequestID,
            "transaction_id" => $transactionId,
            "amount" => $amount
        ]);
        
    } else {
        // Payment was cancelled or failed
        file_put_contents($logFile, "[$timestamp] Payment failed or cancelled: $resultDesc\n", FILE_APPEND);
        
        if (!empty($checkoutRequestID)) {
            // Check if payment already exists
            $checkStmt = $conn->prepare("
                SELECT id, payment_status 
                FROM payments 
                WHERE checkout_request_id = ? 
                LIMIT 1
            ");
            $checkStmt->bind_param("s", $checkoutRequestID);
            $checkStmt->execute();
            $existingPayment = $checkStmt->get_result()->fetch_assoc();
            $checkStmt->close();
            
            if ($existingPayment && $existingPayment['payment_status'] !== 'Failed') {
                // Mark payment as 'Failed'
                $stmt = $conn->prepare("
                    UPDATE payments 
                    SET payment_status = 'Failed', 
                        admin_notes = CONCAT('M-Pesa failed: ', ?),
                        confirmed_at = NOW()
                    WHERE checkout_request_id = ?
                ");
                if ($stmt) {
                    $stmt->bind_param("ss", $resultDesc, $checkoutRequestID);
                    $stmt->execute();
                    $stmt->close();
                    file_put_contents($logFile, "[$timestamp] Payment marked as Failed\n", FILE_APPEND);
                }
            } else {
                file_put_contents($logFile, "[$timestamp] Payment already failed or not found\n", FILE_APPEND);
            }
        }
        
        $conn->commit();
        
        echo json_encode([
            "status" => "failed",
            "message" => "Payment failed or cancelled.",
            "result_code" => $resultCode,
            "result_desc" => $resultDesc
        ]);
    }
    
} catch (Exception $e) {
    $conn->rollback();
    file_put_contents($logFile, "[$timestamp] Exception: " . $e->getMessage() . "\n", FILE_APPEND);
    file_put_contents($logFile, "[$timestamp] Stack trace: " . $e->getTraceAsString() . "\n", FILE_APPEND);
    
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Internal server error: " . $e->getMessage()
    ]);
}

// Close database connection
$conn->close();

file_put_contents($logFile, "[$timestamp] === CALLBACK COMPLETE ===\n\n", FILE_APPEND);
?>