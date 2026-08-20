<?php
/**
 * Safari Moto — Database Seed Script
 * ====================================
 * Run this file ONCE from the browser:
 *   http://localhost/safari_moto/database/seed.php
 *
 * Creates:
 *   Admin  → admin@safarimoto.com  / Admin@1234
 *   User   → user@safarimoto.com   / User@1234
 *   + 6 sample vehicles
 *
 * IMPORTANT: Delete or restrict this file after running it.
 */

include '../config/db.php';

$log = [];

// ── Helper ──────────────────────────────────────────────────
function insert_user(mysqli $conn, string $username, string $email, string $plain_password, string $role): string {
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->close();
        return "⚠️  User <strong>$email</strong> already exists — skipped.";
    }
    $stmt->close();

    $hash = password_hash($plain_password, PASSWORD_DEFAULT);
    $ins  = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
    $ins->bind_param("ssss", $username, $email, $hash, $role);
    if ($ins->execute()) {
        return "✅ Created <strong>$role</strong> → <strong>$email</strong> / <code>$plain_password</code>";
    }
    return "❌ Failed to create $email: " . $conn->error;
}

function insert_vehicle(mysqli $conn, array $v): string {
    $stmt = $conn->prepare("SELECT id FROM vehicles WHERE plate_number = ? LIMIT 1");
    $stmt->bind_param("s", $v['plate']);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->close();
        return "⚠️  Vehicle <strong>{$v['plate']}</strong> already exists — skipped.";
    }
    $stmt->close();

    $ins = $conn->prepare("
        INSERT INTO vehicles (vehicle_name, vehicle_type, brand, model, plate_number, price_per_day, image, status, description)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'available', ?)
    ");
    $ins->bind_param("sssssdss",
        $v['name'], $v['type'], $v['brand'], $v['model'],
        $v['plate'], $v['price'], $v['image'], $v['desc']
    );
    if ($ins->execute()) {
        return "✅ Vehicle <strong>{$v['name']}</strong> ({$v['plate']}) added.";
    }
    return "❌ Failed: " . $conn->error;
}

// ── Users ────────────────────────────────────────────────────
$log[] = "<h3>Users</h3>";
$log[] = insert_user($conn, 'Admin',    'admin@safarimoto.com', 'Admin@1234', 'admin');
$log[] = insert_user($conn, 'JohnDoe',  'user@safarimoto.com',  'User@1234',  'user');

// ── Vehicles ─────────────────────────────────────────────────
$log[] = "<h3 style='margin-top:24px;'>Vehicles</h3>";

$vehicles = [
    [
        'name'  => 'Honda CB300R',
        'type'  => 'Motorcycles',
        'brand' => 'Honda',
        'model' => 'CB300R',
        'plate' => 'KDA 001A',
        'price' => 2500.00,
        'image' => 'https://images.unsplash.com/photo-1558981806-ec527fa84c39?w=600&auto=format&fit=crop&q=80',
        'desc'  => 'Lightweight and reliable city commuter. Comfortable for both short and long rides.',
    ],
    [
        'name'  => 'Yamaha MT-07',
        'type'  => 'Motorcycles',
        'brand' => 'Yamaha',
        'model' => 'MT-07',
        'plate' => 'KDB 002B',
        'price' => 3200.00,
        'image' => 'https://images.unsplash.com/photo-1558981359-219d6364c9c8?w=600&auto=format&fit=crop&q=80',
        'desc'  => 'Mid-range naked motorcycle with great torque. Good for highway cruising.',
    ],
    [
        'name'  => 'Toyota Corolla',
        'type'  => 'Sedans',
        'brand' => 'Toyota',
        'model' => 'Corolla',
        'plate' => 'KCA 100C',
        'price' => 4500.00,
        'image' => 'https://images.unsplash.com/photo-1541899481282-d53bffe3c35d?w=600&auto=format&fit=crop&q=80',
        'desc'  => 'Dependable family sedan. Fuel-efficient with air conditioning and comfortable seating.',
    ],
    [
        'name'  => 'Toyota Land Cruiser Prado',
        'type'  => 'SUVs',
        'brand' => 'Toyota',
        'model' => 'Prado',
        'plate' => 'KCG 500D',
        'price' => 9500.00,
        'image' => 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?w=600&auto=format&fit=crop&q=80',
        'desc'  => 'Full-size 4x4 capable of handling rough terrain. Ideal for safaris and upcountry travel.',
    ],
    [
        'name'  => 'Toyota Hiace Van',
        'type'  => 'Vans',
        'brand' => 'Toyota',
        'model' => 'Hiace',
        'plate' => 'KDG 300E',
        'price' => 7500.00,
        'image' => 'https://images.unsplash.com/photo-1506015391300-4802dc74316d?w=600&auto=format&fit=crop&q=80',
        'desc'  => '14-seater matatu-style van. Good for group travel and airport transfers.',
    ],
    [
        'name'  => 'Mercedes-Benz E-Class',
        'type'  => 'Luxury Cars',
        'brand' => 'Mercedes-Benz',
        'model' => 'E-Class',
        'plate' => 'KDF 001F',
        'price' => 15000.00,
        'image' => 'https://images.unsplash.com/photo-1618843479313-40f8afb4b4d8?w=600&auto=format&fit=crop&q=80',
        'desc'  => 'Executive luxury sedan. Chauffeur-driven option available. Ideal for corporate events.',
    ],
];

foreach ($vehicles as $v) {
    $log[] = insert_vehicle($conn, $v);
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seed — Safari Moto</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', sans-serif;
            background: #0a0a0a;
            color: #ffffff;
            min-height: 100vh;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 64px 24px;
        }
        .container {
            width: 100%;
            max-width: 640px;
        }
        .header {
            border-bottom: 1px solid #222;
            padding-bottom: 24px;
            margin-bottom: 32px;
        }
        .header h1 {
            font-size: 22px;
            font-weight: 700;
            color: #ffffff;
            margin-bottom: 6px;
        }
        .header p {
            font-size: 14px;
            color: #888;
        }
        h3 {
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #555;
            margin-bottom: 12px;
        }
        .log-item {
            font-size: 14px;
            padding: 10px 14px;
            border: 1px solid #222;
            border-radius: 6px;
            background: #111;
            margin-bottom: 8px;
            line-height: 1.5;
        }
        code {
            background: #191919;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 13px;
            color: #F97316;
        }
        .cta {
            margin-top: 32px;
            padding: 20px;
            border: 1px solid #222;
            border-radius: 8px;
            background: #111;
        }
        .cta h4 { font-size: 15px; font-weight: 600; margin-bottom: 8px; }
        .cta p  { font-size: 13px; color: #888; margin-bottom: 16px; }
        .btn-orange {
            display: inline-block;
            background: #F97316;
            color: #fff;
            padding: 10px 20px;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
        }
        .warning {
            margin-top: 16px;
            padding: 12px 14px;
            border: 1px solid rgba(234,179,8,0.3);
            border-radius: 6px;
            background: rgba(234,179,8,0.06);
            font-size: 13px;
            color: #EAB308;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Safari Moto — Database Seed</h1>
            <p>Results from running the seed script. Each item below shows what was created or skipped.</p>
        </div>

        <?php foreach ($log as $line): ?>
            <?php if (str_starts_with($line, '<h3')): ?>
                <?php echo $line; ?>
            <?php else: ?>
                <div class="log-item"><?php echo $line; ?></div>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="cta">
            <h4>Setup complete</h4>
            <p>Your default accounts are ready. Head to the login page to sign in.</p>
            <a href="../pages/login.php" class="btn-orange">Go to Login &rarr;</a>
        </div>

        <div class="warning">
            ⚠️ &nbsp;Remove or restrict access to <code>database/seed.php</code> on a production server.
        </div>
    </div>
</body>
</html>
