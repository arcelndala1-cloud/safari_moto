<?php
// test_mpesa_auth.php
// Test M-Pesa authentication

$consumerKey = "Qf9DHbWY9IvFuKGN11xK1nzGITTjiGkwwWydDsaEQyMssvFo";
$consumerSecret = "90a6hq6WAgiLvnXF7b9GqMk5XokelhderLbXLrycKKGzY4vtVN1fILGo4vnHIGo";

$url = "https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_HTTPGET, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERPWD, $consumerKey . ":" . $consumerSecret);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: " . $httpCode . "\n";
echo "Response: " . $response . "\n";
if ($error) {
    echo "CURL Error: " . $error . "\n";
}
?>