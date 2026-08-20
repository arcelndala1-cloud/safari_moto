<?php
// payment/test_callback.php
// Test M-Pesa callback simulation

$testData = [
    'Body' => [
        'stkCallback' => [
            'CheckoutRequestID' => 'ws_CO_123456789',
            'ResultCode' => 0,
            'ResultDesc' => 'Success. Request accepted for processing',
            'CallbackMetadata' => [
                'Item' => [
                    ['Name' => 'TransactionID', 'Value' => 'TEST123456'],
                    ['Name' => 'Amount', 'Value' => 1500],
                    ['Name' => 'PhoneNumber', 'Value' => 254708374149]
                ]
            ]
        ]
    ]
];

$ch = curl_init('https://yourdomain.com/payment/callback.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($testData));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n";
echo "Response: $response\n";
?>