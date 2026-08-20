<?php
// chatbot_endpoint.php
// Chatbot endpoint to assist users.

header('Content-Type: application/json');

// Read raw POST data
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$message = trim($data['message'] ?? '');

if (empty($message)) {
    echo json_encode(['response' => 'Please ask a question!']);
    exit();
}

$responseText = "";

// Database connection fallback
$db_available = false;
$conn = null;

try {
    if (file_exists(__DIR__ . '/config/db.php')) {
        include_once __DIR__ . '/config/db.php';
        if (isset($conn) && !$conn->connect_error) {
            $db_available = true;
        }
    }
} catch (Exception $e) {
    $db_available = false;
}

$msg_lower = strtolower($message);

// 1. Simple Greetings and Status Queries
if (in_array($msg_lower, ['hi', 'hello', 'hey', 'habari', 'jambo'])) {
    $responseText = "Hello! I am your Safari Moto Assistant. How can I help you today? You can ask me about our available vehicles, pricing, how to book, or payment methods.";
} elseif (preg_match('/\b(how are you|how\'s it going|sup|how r u)\b/', $msg_lower)) {
    $responseText = "I'm doing great, thank you for asking! Ready to help you find your next vehicle. What type of vehicle are you looking to rent?";
} elseif (preg_match('/\b(who are you|your name|what are you)\b/', $msg_lower)) {
    $responseText = "I am the Safari Moto virtual assistant, here to help you navigate our rental system, find vehicles, and guide you through payments.";
}

// 2. FAQ Queries
elseif (preg_match('/\b(how to book|how do i book|book|rent|reserve)\b/', $msg_lower)) {
    $responseText = "Booking with Safari Moto is quick and easy:\n\n" .
                    "1. Browse our vehicle listings on the homepage.\n" .
                    "2. Select a vehicle and click **View Details**.\n" .
                    "3. Enter your pickup and return dates, then click **Book Now**.\n" .
                    "4. Go to **Billing & Payments** under your account to make payment and confirm your booking.";
} elseif (preg_match('/\b(payment|pay|m-pesa|mpesa|card|cash|stk)\b/', $msg_lower)) {
    $responseText = "We support multiple secure payment options:\n\n" .
                    "• **M-Pesa**: Direct STK Push to your phone. Just enter your phone number at checkout and key in your PIN on your mobile screen.\n" .
                    "• **Credit/Debit Card**: Fast online checkout using secure card parameters.\n" .
                    "• **Cash**: Log your booking offline and settle the payment at our office to collect your keys.";
} elseif (preg_match('/\b(contact|support|phone|email|location|address|office|help)\b/', $msg_lower)) {
    $responseText = "You can get in touch with Safari Moto through:\n\n" .
                    "• **Phone**: +254 712 345 678\n" .
                    "• **Email**: support@safarimoto.co.ke\n" .
                    "• **Office**: Safari Moto Plaza, 2nd Floor, Mombasa Road, Nairobi, Kenya\n" .
                    "• Hours: Mon - Sat, 8:00 AM - 6:00 PM";
}

// 3. Database‑backed Queries (Vehicles and Pricing search)
else {
    $matched_vehicles = [];
    if ($db_available) {
        // Check for specific brand names or vehicle types in DB
        // Let's grab all vehicles to do a flexible match on name/brand/type/description
        $sql = "SELECT vehicle_name, brand, vehicle_type, price_per_day, status, description FROM vehicles";
        $result = $conn->query($sql);
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                // If query mentions the brand, type, name, or description
                $name = strtolower($row['vehicle_name']);
                $brand = strtolower($row['brand']);
                $type = strtolower($row['vehicle_type']);
                
                if (strpos($msg_lower, $name) !== false || 
                    strpos($msg_lower, $brand) !== false || 
                    strpos($msg_lower, $type) !== false) {
                    $matched_vehicles[] = $row;
                }
            }
        }
    }

    if (!empty($matched_vehicles)) {
        $responseText = "I found matching vehicles in our fleet:\n\n";
        // Limit to 4 results to keep the chat clean
        $count = 0;
        foreach ($matched_vehicles as $v) {
            if ($count >= 4) break;
            $responseText .= "• **" . $v['vehicle_name'] . "** (" . $v['vehicle_type'] . ")\n";
            $responseText .= "   Price: KES " . number_format($v['price_per_day'], 0) . "/day\n";
            $responseText .= "   Status: " . ucfirst($v['status']) . "\n";
            $responseText .= "   Info: " . $v['description'] . "\n\n";
            $count++;
        }
        $responseText .= "You can view these vehicles and lock in your booking on our main page!";
    } elseif (preg_match('/\b(vehicles|cars|bikes|motorcycle|motorcycles|fleet|show available)\b/', $msg_lower)) {
        if ($db_available) {
            $sql = "SELECT vehicle_name, price_per_day, vehicle_type FROM vehicles WHERE status='available' LIMIT 5";
            $result = $conn->query($sql);
            if ($result && $result->num_rows > 0) {
                $responseText = "Here are some of our available vehicles:\n\n";
                while ($row = $result->fetch_assoc()) {
                    $responseText .= "• **" . $row['vehicle_name'] . "** (" . $row['vehicle_type'] . ") — KES " . number_format($row['price_per_day'], 0) . "/day\n";
                }
                $responseText .= "\nHead to the homepage to see our full catalogue!";
            } else {
                $responseText = "All our vehicles are currently booked, but please check back soon or contact support for special arrangements.";
            }
        } else {
            $responseText = "We offer a diverse fleet of SUVs, Sedans, Vans, Trucks, and Motorcycles. You can view all listings and rates directly on the homepage!";
        }
    } else {
        // Fallback default response
        $responseText = "I'm not sure I understand that query. You can ask me about: \n" .
                        "• 'what vehicles do you have?'\n" .
                        "• 'how do I book a ride?'\n" .
                        "• 'what are the payment options?'\n" .
                        "• 'how can I contact customer support?'";
    }
}

echo json_encode(['response' => $responseText]);
?>
