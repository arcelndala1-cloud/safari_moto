<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit();
}
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../user/dashboard.php");
    exit();
}

$action = $_GET['action'] ?? 'pickup';
$booking_id = intval($_GET['booking_id'] ?? ($_POST['booking_id'] ?? 0));
$error = "";
$success = "";

$stmt = $conn->prepare("SELECT b.*, u.username, u.email, v.vehicle_name, v.plate_number FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.id=? LIMIT 1");
$stmt->bind_param("i", $booking_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    die("Booking not found.");
}

if (isset($_POST['record_pickup'])) {
    $customer_name = trim($_POST['customer_name'] ?? '');
    $collector_name = trim($_POST['collector_name'] ?? '');
    $id_number = trim($_POST['id_number'] ?? '');
    $pickup_datetime = $_POST['pickup_datetime'] ?? '';
    $vehicle_condition = trim($_POST['vehicle_condition'] ?? '');
    $fuel_level = trim($_POST['fuel_level'] ?? '');
    $mileage = intval($_POST['mileage'] ?? 0);
    $confirmed = isset($_POST['confirmed']) ? 1 : 0;

    if (!$confirmed || $customer_name === '' || $collector_name === '' || $id_number === '' || $pickup_datetime === '' || $vehicle_condition === '' || $fuel_level === '' || $mileage < 0) {
        $error = "Please complete all pickup fields and tick the confirmation checkbox.";
    } else {
        $conn->begin_transaction();
        $stmt = $conn->prepare("INSERT INTO pickup_records (booking_id, customer_name, collector_name, id_number, pickup_datetime, vehicle_condition, fuel_level, mileage, confirmed) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssssii", $booking_id, $customer_name, $collector_name, $id_number, $pickup_datetime, $vehicle_condition, $fuel_level, $mileage, $confirmed);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("UPDATE bookings SET booking_status='Picked Up' WHERE id=?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("UPDATE vehicles SET status='picked up' WHERE id=?");
        $stmt->bind_param("i", $booking['vehicle_id']);
        $stmt->execute();
        $stmt->close();

        if ($conn->commit()) {
            sr_notify($conn, intval($booking['user_id']), null, 'Vehicle picked up', 'Your vehicle pickup for booking #BK-00' . $booking_id . ' has been confirmed.');
            sr_send_email($conn, intval($booking['user_id']), $booking['email'], 'Safari Moto vehicle picked up', "Hello {$booking['username']}, pickup for {$booking['vehicle_name']} has been confirmed.");
            sr_log_admin($conn, $_SESSION['user_id'], 'Vehicle pickup recorded', 'Booking #' . $booking_id);
            header("Location: manage_bookings.php?status=Picked%20Up");
            exit();
        }
        $conn->rollback();
        $error = "Pickup could not be recorded.";
    }
}

if (isset($_POST['record_return'])) {
    $return_datetime = $_POST['return_datetime'] ?? '';
    $vehicle_condition = trim($_POST['vehicle_condition'] ?? '');
    $fuel_level = trim($_POST['fuel_level'] ?? '');
    $mileage = intval($_POST['mileage'] ?? 0);
    $damage_details = trim($_POST['damage_details'] ?? '');
    $repair_cost = floatval($_POST['estimated_repair_cost'] ?? 0);
    $confirmed = isset($_POST['confirmed']) ? 1 : 0;

    if (!$confirmed || $return_datetime === '' || $vehicle_condition === '' || $fuel_level === '' || $mileage < 0 || $repair_cost < 0) {
        $error = "Please complete all return fields and tick the confirmation checkbox.";
    } else {
        $scheduled = new DateTime($booking['return_date'] . ' 23:59:59');
        $actual = new DateTime($return_datetime);
        $late_days = ($actual > $scheduled) ? max(1, $scheduled->diff($actual)->days) : 0;
        $daily_rate = floatval($booking['total_price']) / max(1, intval($booking['total_days']));
        $late_penalty = $late_days * $daily_rate;
        $damage_charge = $damage_details !== '' ? $repair_cost : 0;

        $conn->begin_transaction();
        $stmt = $conn->prepare("INSERT INTO return_records (booking_id, return_datetime, vehicle_condition, fuel_level, mileage, damage_details, estimated_repair_cost, late_penalty, damage_charge, confirmed) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssisdddi", $booking_id, $return_datetime, $vehicle_condition, $fuel_level, $mileage, $damage_details, $repair_cost, $late_penalty, $damage_charge, $confirmed);
        $stmt->execute();
        $stmt->close();

        if ($damage_details !== '') {
            $stmt = $conn->prepare("INSERT INTO damages (booking_id, vehicle_id, user_id, description, repair_cost, penalty_amount) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiisdd", $booking_id, $booking['vehicle_id'], $booking['user_id'], $damage_details, $repair_cost, $damage_charge);
            $stmt->execute();
            $stmt->close();
        }

        $next_vehicle_status = $damage_details !== '' ? 'maintenance' : 'available';
        $stmt = $conn->prepare("UPDATE bookings SET booking_status='Returned' WHERE id=?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("UPDATE vehicles SET status=? WHERE id=?");
        $stmt->bind_param("si", $next_vehicle_status, $booking['vehicle_id']);
        $stmt->execute();
        $stmt->close();

        if ($conn->commit()) {
            $charge_text = " Late penalty: KES " . number_format($late_penalty, 0) . ". Damage charge: KES " . number_format($damage_charge, 0) . ".";
            sr_notify($conn, intval($booking['user_id']), null, 'Vehicle returned', 'Your return for booking #BK-00' . $booking_id . ' has been recorded.' . $charge_text);
            sr_send_email($conn, intval($booking['user_id']), $booking['email'], 'Safari Moto return recorded', "Hello {$booking['username']}, return for {$booking['vehicle_name']} has been recorded.{$charge_text}");
            sr_log_admin($conn, $_SESSION['user_id'], 'Vehicle return recorded', 'Booking #' . $booking_id);
            header("Location: manage_bookings.php?status=Returned");
            exit();
        }
        $conn->rollback();
        $error = "Return could not be recorded.";
    }
}

$page_title = ($action === 'return') ? 'Vehicle Return' : 'Vehicle Pickup';
$no_nav = true;
$depth = 1;
$active_page = 'bookings';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main-panel">
        <div class="panel-header">
            <div>
                <h2><?php echo $action === 'return' ? 'Vehicle Return' : 'Vehicle Pickup'; ?></h2>
                <p>#BK-00<?php echo $booking['id']; ?> - <?php echo htmlspecialchars($booking['vehicle_name']); ?> (<?php echo htmlspecialchars($booking['plate_number']); ?>)</p>
            </div>
            <a href="manage_bookings.php" class="btn-secondary">Back</a>
        </div>

        <?php if ($error): ?><div class="alert-base alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert-base alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

        <div class="card-base">
            <?php if ($action === 'return'): ?>
            <form method="POST">
                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                <div class="row g-3">
                    <div class="col-md-4"><div class="form-group"><label>Return date and time</label><input type="datetime-local" name="return_datetime" required></div></div>
                    <div class="col-md-4"><div class="form-group"><label>Fuel level</label><input type="text" name="fuel_level" placeholder="Full, 3/4, Half" required></div></div>
                    <div class="col-md-4"><div class="form-group"><label>Mileage</label><input type="number" name="mileage" min="0" required></div></div>
                    <div class="col-12"><div class="form-group"><label>Vehicle condition</label><textarea name="vehicle_condition" rows="3" required></textarea></div></div>
                    <div class="col-md-8"><div class="form-group"><label>Damage details</label><textarea name="damage_details" rows="3" placeholder="Leave blank if no damage"></textarea></div></div>
                    <div class="col-md-4"><div class="form-group"><label>Estimated repair cost</label><input type="number" step="0.01" min="0" name="estimated_repair_cost" value="0"></div></div>
                    <div class="col-12"><label style="display:flex;gap:8px;align-items:center;"><input type="checkbox" name="confirmed" required style="width:auto;"> Return details confirmed</label></div>
                </div>
                <button type="submit" name="record_return" class="btn-primary" style="margin-top:16px;">Record Return</button>
            </form>
            <?php else: ?>
            <form method="POST">
                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                <div class="row g-3">
                    <div class="col-md-6"><div class="form-group"><label>Customer name</label><input type="text" name="customer_name" value="<?php echo htmlspecialchars($booking['username']); ?>" required></div></div>
                    <div class="col-md-6"><div class="form-group"><label>Person collecting vehicle</label><input type="text" name="collector_name" required></div></div>
                    <div class="col-md-4"><div class="form-group"><label>National ID / Passport</label><input type="text" name="id_number" required></div></div>
                    <div class="col-md-4"><div class="form-group"><label>Pickup date and time</label><input type="datetime-local" name="pickup_datetime" required></div></div>
                    <div class="col-md-2"><div class="form-group"><label>Fuel level</label><input type="text" name="fuel_level" required></div></div>
                    <div class="col-md-2"><div class="form-group"><label>Mileage</label><input type="number" name="mileage" min="0" required></div></div>
                    <div class="col-12"><div class="form-group"><label>Vehicle condition</label><textarea name="vehicle_condition" rows="3" required></textarea></div></div>
                    <div class="col-12"><label style="display:flex;gap:8px;align-items:center;"><input type="checkbox" name="confirmed" required style="width:auto;"> Pickup details confirmed</label></div>
                </div>
                <button type="submit" name="record_pickup" class="btn-primary" style="margin-top:16px;">Confirm Pickup</button>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php ?>
