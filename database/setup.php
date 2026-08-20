<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "safari_moto_db";

// Connect to MySQL server
$conn = new mysqli($host, $user, $pass);

if ($conn->connect_error) {
    die("MySQL Connection failed: " . $conn->connect_error);
}

echo "<h3>Safari Moto Database Setup</h3>";

// Create Database
$sql = "CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci";
if ($conn->query($sql) === TRUE) {
    echo "✔ Database `$dbname` created or already exists.<br>";
} else {
    die("✘ Error creating database: " . $conn->error);
}

// Select Database
$conn->select_db($dbname);

// Disable foreign key checks to drop tables
$conn->query("SET FOREIGN_KEY_CHECKS = 0;");

$tables_to_drop = ["reviews", "payments", "bookings", "vehicles", "users", "support_messages"];
foreach ($tables_to_drop as $t) {
    $conn->query("DROP TABLE IF EXISTS `$t` ");
    echo "ℹ Dropped table `$t` (if existed).<br>";
}

// Re-enable foreign key checks
$conn->query("SET FOREIGN_KEY_CHECKS = 1;");

// Create tables
$tables = [
    "users" => "CREATE TABLE `users` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(50) NOT NULL UNIQUE,
        `email` VARCHAR(100) NOT NULL UNIQUE,
        `password` VARCHAR(255) NOT NULL,
        `role` VARCHAR(20) DEFAULT 'user',
        `profile_picture` VARCHAR(255) DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "vehicles" => "CREATE TABLE `vehicles` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `vehicle_name` VARCHAR(100) NOT NULL,
        `vehicle_type` VARCHAR(50) NOT NULL,
        `brand` VARCHAR(50) NOT NULL,
        `model` VARCHAR(50) NOT NULL,
        `plate_number` VARCHAR(30) NOT NULL UNIQUE,
        `price_per_day` DECIMAL(10,2) NOT NULL,
        `image` VARCHAR(255) NOT NULL,
        `status` VARCHAR(20) DEFAULT 'available',
        `description` TEXT DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "bookings" => "CREATE TABLE `bookings` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `vehicle_id` INT NOT NULL,
        `pickup_date` DATE NOT NULL,
        `return_date` DATE NOT NULL,
        `total_days` INT NOT NULL,
        `total_price` DECIMAL(10,2) NOT NULL,
        `booking_status` VARCHAR(20) DEFAULT 'Pending',
        `payment_status` VARCHAR(20) DEFAULT 'Pending',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "payments" => "CREATE TABLE `payments` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `booking_id` INT NOT NULL,
        `amount` DECIMAL(10,2) NOT NULL,
        `payment_method` VARCHAR(50) NOT NULL,
        `transaction_code` VARCHAR(100) NOT NULL UNIQUE,
        `checkout_request_id` VARCHAR(100) DEFAULT NULL,
        `payment_status` VARCHAR(20) DEFAULT 'Pending',
        `confirmed_at` DATETIME DEFAULT NULL,
        `admin_notes` TEXT DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "reviews" => "CREATE TABLE `reviews` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `vehicle_id` INT NOT NULL,
        `rating` INT NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
        `review_text` TEXT NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "support_messages" => "CREATE TABLE `support_messages` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(100) NOT NULL,
        `email` VARCHAR(100) NOT NULL,
        `message` TEXT NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
];

foreach ($tables as $name => $query) {
    if ($conn->query($query) === TRUE) {
        echo "✔ Table `$name` created successfully.<br>";
    } else {
        die("✘ Error creating table `$name`: " . $conn->error);
    }
}

// Seed Users
echo "<h4>Seeding Users...</h4>";
$adminPassword = password_hash("AdminPassword123", PASSWORD_DEFAULT);
$userPassword = password_hash("UserPassword123", PASSWORD_DEFAULT);

$checkAdmin = $conn->query("SELECT id FROM users WHERE email='admin@safari.com'");
if ($checkAdmin->num_rows == 0) {
    $sql = "INSERT INTO users (username, email, password, role) VALUES ('Admin', 'admin@safari.com', '$adminPassword', 'admin')";
    if ($conn->query($sql) === TRUE) {
        echo "✔ Default Admin account created (admin@safari.com / AdminPassword123).<br>";
    }
}

$checkUser = $conn->query("SELECT id FROM users WHERE email='user@safari.com'");
if ($checkUser->num_rows == 0) {
    $sql = "INSERT INTO users (username, email, password, role) VALUES ('Alex Kamau', 'user@safari.com', '$userPassword', 'user')";
    if ($conn->query($sql) === TRUE) {
        echo "✔ Default User account created (user@safari.com / UserPassword123).<br>";
    }
}

// Seed Vehicles
echo "<h4>Seeding Fleet (Vehicles)...</h4>";
$vehicles_data = [
    [
        "Yamaha XTZ 125", "Motorcycles", "Yamaha", "XTZ 125", "KMDQ 123A", 1500.00,
        "https://images.unsplash.com/photo-1568772585407-9361f9bf3a87?auto=format&fit=crop&q=80&w=800",
        "available", "Versatile and fuel-efficient adventure trail motorcycle, perfect for urban navigation and light off-road riding in Kenya."
    ],
    [
        "Suzuki TS 185", "Motorcycles", "Suzuki", "TS 185", "KMDR 789B", 1200.00,
        "https://images.unsplash.com/photo-1485965120184-e220f721d03e?auto=format&fit=crop&q=80&w=800",
        "available", "Robust dual-sport motorcycle, legendary performance and high reliability for tough terrains."
    ],
    [
        "Toyota Corolla Axio", "Sedans", "Toyota", "Corolla Axio", "KCD 456X", 3500.00,
        "https://images.unsplash.com/photo-1549399542-7e3f8b79c341?auto=format&fit=crop&q=80&w=800",
        "available", "Fuel-efficient, smooth ride, and reliable sedan perfect for business and personal travel around the city."
    ],
    [
        "Subaru Impreza", "Sedans", "Subaru", "Impreza", "KCE 990Y", 4500.00,
        "https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&q=80&w=800",
        "available", "Comfortable passenger sedan with symmetrical all-wheel drive, offering excellent handling in all conditions."
    ],
    [
        "Toyota Land Cruiser V8", "SUVs", "Toyota", "Land Cruiser LC200", "KDA 777Z", 12000.00,
        "https://images.unsplash.com/photo-1533473359331-0135ef1b58bf?auto=format&fit=crop&q=80&w=800",
        "available", "The ultimate off-road king. High clearance, spacious leather interior, powerful V8 engine, and fully safari-ready."
    ],
    [
        "Toyota RAV4", "SUVs", "Toyota", "RAV4", "KCY 123W", 6500.00,
        "https://images.unsplash.com/photo-1532581291347-9c39cf10a73c?auto=format&fit=crop&q=80&w=800",
        "available", "Compact SUV offering great comfort, fuel efficiency, and mild off-road capability for family tours."
    ],
    [
        "Mercedes-Benz S-Class", "Luxury Cars", "Mercedes-Benz", "S500", "KDB 888A", 25000.00,
        "https://images.unsplash.com/photo-1618843479313-40f8afb4b4d8?auto=format&fit=crop&q=80&w=800",
        "available", "Executive premium sedan with chauffeur capability. Features high-end amenities, ambient lighting, and absolute comfort."
    ],
    [
        "Toyota HiAce Super Custom", "Vans", "Toyota", "HiAce", "KCB 987C", 8500.00,
        "https://images.unsplash.com/photo-1601584115197-04ecc0da31d7?auto=format&fit=crop&q=80&w=800",
        "available", "Spacious 9-seater passenger van, equipped with dual AC and sliding panoramic roof, perfect for family and group tours."
    ],
    [
        "Isuzu NPR Truck", "Trucks", "Isuzu", "NPR 4.5Ton", "KBG 543H", 15000.00,
        "https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&q=80&w=800",
        "available", "Heavy-duty commercial cargo truck, perfect for moving cargo, furniture, and materials across cities."
    ]
];

foreach ($vehicles_data as $v) {
    $plate = $v[4];
    $stmt = $conn->prepare("INSERT INTO vehicles (vehicle_name, vehicle_type, brand, model, plate_number, price_per_day, image, status, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sssssdsss", $v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $v[7], $v[8]);
        $stmt->execute();
        echo "✔ Fleet vehicle '{$v[0]}' inserted successfully.<br>";
        $stmt->close();
    } else {
        echo "✘ Prepare failed for vehicle '{$v[0]}': " . $conn->error . "<br>";
    }
}

// Seed Reviews
echo "<h4>Seeding Reviews...</h4>";
$resUser = $conn->query("SELECT id FROM users WHERE email='user@safari.com'")->fetch_assoc();
$resVeh = $conn->query("SELECT id FROM vehicles WHERE vehicle_name='Toyota Land Cruiser V8'")->fetch_assoc();
if ($resUser && $resVeh) {
    $stmt = $conn->prepare("INSERT INTO reviews (user_id, vehicle_id, rating, review_text) VALUES (?, ?, 5, 'The Land Cruiser was spectacular! Extremely clean and perfect for our safari tour in Masai Mara. Highly recommended!')");
    if ($stmt) {
        $stmt->bind_param("ii", $resUser['id'], $resVeh['id']);
        $stmt->execute();
        $stmt->close();
        echo "✔ Seeding initial reviews completed.<br>";
    }
}

echo "<h4>Setup complete! Back to <a href='../index.php'>Home Page</a></h4>";
$conn->close();
?>
