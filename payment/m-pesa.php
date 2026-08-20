<?php
// payment/m-pesa.php
// M-Pesa Daraja Sandbox STK Push Integration

require_once __DIR__ . '/../config/db.php';

class MPesa
{
    private $consumerKey;
    private $consumerSecret;
    private $shortcode;
    private $passkey;
    private $baseUrl;
    private $callbackUrl;
    private $environment;

    public function __construct()
    {
        // ==========================
        // DARAJA SANDBOX CREDENTIALS
        // ==========================
        $this->consumerKey = "Qf9DHbWY9IvFuKGN11xK1nzGITTjiGkwwWydDsaEQyMssvFo";
        $this->consumerSecret = "90a6hq6WAgiLvnXF7b9GAqMk5XokelhderLbXLrycKKGzY4vtVN1fILGo4vnHIGo";
        $this->shortcode = "174379";
        $this->passkey = "bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919";
        $this->baseUrl = "https://sandbox.safaricom.co.ke";
        $this->environment = "sandbox";
        
        // YOUR NGROK URL - UPDATE THIS WITH YOUR ACTUAL URL
        // Current ngrok URL: https://extrovertish-crinkly-kina.ngrok-free.dev
        $this->callbackUrl = "https://extrovertish-crinkly-kina.ngrok-free.dev/payment/callback.php";
    }

    /**
     * Get OAuth Access Token
     */
    private function getAccessToken()
    {
        $url = $this->baseUrl . "/oauth/v1/generate?grant_type=client_credentials";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->consumerKey . ":" . $this->consumerSecret);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->logMessage("Access Token Error: " . $error);
            return [
                "success" => false,
                "message" => $error
            ];
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->logMessage("Access Token Response: " . $response);

        if ($httpCode != 200) {
            return [
                "success" => false,
                "message" => "Failed to obtain access token. HTTP Code: " . $httpCode,
                "response" => $response
            ];
        }

        $result = json_decode($response, true);

        if (!isset($result['access_token'])) {
            return [
                "success" => false,
                "message" => "Access token missing from response.",
                "response" => $result
            ];
        }

        return [
            "success" => true,
            "token" => $result['access_token']
        ];
    }

    /**
     * Initiate STK Push
     */
    public function initiateStkPush($amount, $phone, $orderId)
    {
        $this->logMessage("=== STK Push Initiation ===");
        $this->logMessage("Amount: $amount, Phone: $phone, Order: $orderId");
        
        // Validate amount
        $amount = (int)$amount;

        if ($amount <= 0) {
            return [
                "success" => false,
                "message" => "Invalid amount."
            ];
        }

        // Format phone number
        $phone = preg_replace('/\D/', '', $phone);

        if (substr($phone, 0, 1) == "0") {
            $phone = "254" . substr($phone, 1);
        }

        if (substr($phone, 0, 3) != "254") {
            return [
                "success" => false,
                "message" => "Invalid phone number. Must be in format: 0712345678"
            ];
        }

        // Get access token
        $tokenResponse = $this->getAccessToken();
        if (!$tokenResponse["success"]) {
            $this->logMessage("Access Token Failed: " . print_r($tokenResponse, true));
            return $tokenResponse;
        }

        $accessToken = $tokenResponse["token"];
        $timestamp = date("YmdHis");
        $password = base64_encode(
            $this->shortcode .
            $this->passkey .
            $timestamp
        );

        $payload = [
            "BusinessShortCode" => $this->shortcode,
            "Password" => $password,
            "Timestamp" => $timestamp,
            "TransactionType" => "CustomerPayBillOnline",
            "Amount" => $amount,
            "PartyA" => $phone,
            "PartyB" => $this->shortcode,
            "PhoneNumber" => $phone,
            "CallBackURL" => $this->callbackUrl,
            "AccountReference" => $orderId,
            "TransactionDesc" => "Safari Moto Booking Payment"
        ];

        $this->logMessage("STK Push Payload: " . json_encode($payload));
        $this->logMessage("Callback URL: " . $this->callbackUrl);

        $url = $this->baseUrl . "/mpesa/stkpush/v1/processrequest";

        $ch = curl_init($url);

        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . $accessToken,
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->logMessage("CURL Error: " . $error);
            return [
                "success" => false,
                "message" => "CURL Error: " . $error
            ];
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->logMessage("STK Push Response (HTTP Code: $httpCode): " . $response);

        $result = json_decode($response, true);

        if ($httpCode >= 200 && $httpCode < 300) {
            // Check if response contains error
            if (isset($result['errorCode'])) {
                return [
                    "success" => false,
                    "message" => $result['errorMessage'] ?? $result['errorCode'] . " - " . ($result['errorMessage'] ?? 'Unknown error'),
                    "data" => $result
                ];
            }
            
            // Check if ResponseCode is 0 (success)
            if (isset($result['ResponseCode']) && $result['ResponseCode'] == 0) {
                return [
                    "success" => true,
                    "message" => "STK Push initiated successfully. Please check your phone.",
                    "data" => $result,
                    "checkout_request_id" => $result['CheckoutRequestID'] ?? null
                ];
            } else {
                // ResponseCode is not 0
                $errorMsg = $result['ResponseDescription'] ?? $result['CustomerMessage'] ?? 'Unknown error';
                return [
                    "success" => false,
                    "message" => "STK Push failed: " . $errorMsg,
                    "data" => $result
                ];
            }
        } else {
            return [
                "success" => false,
                "message" => "STK Push request failed. HTTP Code: " . $httpCode,
                "data" => $result
            ];
        }
    }

    /**
     * Query Payment Status
     */
    public function queryPaymentStatus($checkoutRequestId)
    {
        $this->logMessage("=== Query Payment Status ===");
        $this->logMessage("Checkout ID: " . $checkoutRequestId);

        // Get access token
        $tokenResponse = $this->getAccessToken();
        if (!$tokenResponse["success"]) {
            return $tokenResponse;
        }

        $accessToken = $tokenResponse["token"];
        $timestamp = date("YmdHis");
        $password = base64_encode(
            $this->shortcode .
            $this->passkey .
            $timestamp
        );

        $payload = [
            "BusinessShortCode" => $this->shortcode,
            "Password" => $password,
            "Timestamp" => $timestamp,
            "CheckoutRequestID" => $checkoutRequestId
        ];

        $url = $this->baseUrl . "/mpesa/stkpushquery/v1/query";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . $accessToken,
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->logMessage("CURL Error: " . $error);
            return [
                "success" => false,
                "message" => $error
            ];
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->logMessage("Query Response (HTTP Code: $httpCode): " . $response);

        $result = json_decode($response, true);

        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                "success" => true,
                "data" => $result
            ];
        } else {
            return [
                "success" => false,
                "message" => "Query request failed. HTTP Code: " . $httpCode,
                "data" => $result
            ];
        }
    }

    /**
     * Log messages for debugging
     */
    private function logMessage($message)
    {
        $logFile = __DIR__ . '/mpesa_debug.log';
        $timestamp = date('Y-m-d H:i:s');
        $log = "[$timestamp] " . $message . "\n";
        file_put_contents($logFile, $log, FILE_APPEND);
    }

    /**
     * Set callback URL (for testing purposes)
     */
    public function setCallbackUrl($url)
    {
        $this->callbackUrl = $url;
        $this->logMessage("Callback URL updated to: " . $url);
    }

    /**
     * Get the current callback URL
     */
    public function getCurrentCallbackUrl()
    {
        return $this->callbackUrl;
    }
}

/**
 * Helper function to handle M-Pesa callback responses
 */
function handleMpesaCallback($callbackData)
{
    $conn = getDbConnection();
    $logFile = __DIR__ . '/mpesa_callback.log';
    $timestamp = date('Y-m-d H:i:s');
    
    file_put_contents($logFile, "[$timestamp] Callback received: " . print_r($callbackData, true) . "\n", FILE_APPEND);
    
    // Check if it's a valid callback
    if (!isset($callbackData['Body']['stkCallback'])) {
        file_put_contents($logFile, "[$timestamp] Invalid callback data\n", FILE_APPEND);
        return false;
    }
    
    $callback = $callbackData['Body']['stkCallback'];
    $resultCode = $callback['ResultCode'] ?? 1;
    $resultDesc = $callback['ResultDesc'] ?? 'Unknown result';
    $checkoutRequestId = $callback['CheckoutRequestID'] ?? '';
    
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
    
    file_put_contents($logFile, "[$timestamp] Result Code: $resultCode, Checkout ID: $checkoutRequestId\n", FILE_APPEND);
    file_put_contents($logFile, "[$timestamp] Transaction ID: $transactionId, Amount: $amount\n", FILE_APPEND);
    
    if ($resultCode == 0) {
        // Payment successful
        $paymentStatus = 'Paid';
        $transactionCode = $transactionId ?? 'MP' . time();
    } else {
        // Payment failed
        $paymentStatus = 'Failed';
        $transactionCode = null;
    }
    
    // Update database
    $stmt = $conn->prepare("
        UPDATE payments 
        SET payment_status = ?, 
            transaction_code = COALESCE(?, transaction_code),
            confirmed_at = NOW(),
            admin_notes = CONCAT('M-Pesa callback: ', ?)
        WHERE checkout_request_id = ?
        AND payment_status = 'Pending'
    ");
    $stmt->bind_param("ssss", $paymentStatus, $transactionCode, $resultDesc, $checkoutRequestId);
    $stmt->execute();
    
    if ($stmt->affected_rows > 0) {
        file_put_contents($logFile, "[$timestamp] Payment updated: $paymentStatus\n", FILE_APPEND);
        
        // If payment was successful, update booking
        if ($paymentStatus === 'Paid') {
            $stmt2 = $conn->prepare("
                SELECT p.booking_id, b.user_id
                FROM payments p
                JOIN bookings b ON b.id = p.booking_id
                WHERE p.checkout_request_id = ?
                LIMIT 1
            ");
            $stmt2->bind_param("s", $checkoutRequestId);
            $stmt2->execute();
            $result = $stmt2->get_result();
            $payment = $result->fetch_assoc();
            $stmt2->close();
            
            if ($payment) {
                $bookingId = $payment['booking_id'];
                $userId = $payment['user_id'];
                
                // Update booking
                $stmt3 = $conn->prepare("
                    UPDATE bookings 
                    SET payment_status = 'Paid',
                        booking_status = CASE 
                            WHEN booking_status = 'Pending' THEN 'Approved' 
                            ELSE booking_status 
                        END
                    WHERE id = ?
                ");
                $stmt3->bind_param("i", $bookingId);
                $stmt3->execute();
                $stmt3->close();
                
                // Update vehicle
                $stmt4 = $conn->prepare("
                    UPDATE vehicles v
                    JOIN bookings b ON v.id = b.vehicle_id
                    SET v.status = 'reserved'
                    WHERE b.id = ?
                ");
                $stmt4->bind_param("i", $bookingId);
                $stmt4->execute();
                $stmt4->close();
                
                file_put_contents($logFile, "[$timestamp] Booking #$bookingId updated\n", FILE_APPEND);
            }
        }
    } else {
        file_put_contents($logFile, "[$timestamp] No payment found for checkout ID: $checkoutRequestId\n", FILE_APPEND);
    }
    
    $stmt->close();
    $conn->close();
    
    return true;
}
?>