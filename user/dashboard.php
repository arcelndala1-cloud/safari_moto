<?php
session_start();
include '../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php"); exit();
}
if ($_SESSION['role'] !== 'user') {
    header("Location: ../admin/dashboard.php"); exit();
}

$user_id  = $_SESSION['user_id'];
$username = $_SESSION['username'];
$today    = date('Y-m-d');

// Stats
$stmt = $conn->prepare("SELECT COUNT(*) as c FROM bookings WHERE user_id = ?");
$stmt->bind_param("i", $user_id); $stmt->execute();
$total_bookings = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as c FROM bookings WHERE user_id = ? AND booking_status = 'Approved' AND return_date >= ?");
$stmt->bind_param("is", $user_id, $today); $stmt->execute();
$active_rentals = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as c FROM bookings WHERE user_id = ? AND booking_status = 'Completed'");
$stmt->bind_param("i", $user_id); $stmt->execute();
$completed = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as c FROM bookings WHERE user_id = ? AND payment_status = 'Pending' AND booking_status NOT IN ('Cancelled','Rejected')");
$stmt->bind_param("i", $user_id); $stmt->execute();
$pending_payments = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// Profile
$stmt = $conn->prepare("SELECT email, created_at, profile_picture FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $user_id); $stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Recent bookings
$recent = [];
$stmt = $conn->prepare("
    SELECT b.*, v.vehicle_name, v.vehicle_type, v.brand
    FROM bookings b
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
    LIMIT 5
");
$stmt->bind_param("i", $user_id); $stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) { $recent[] = $row; }
$stmt->close();

$page_title  = 'My Dashboard';
$no_nav      = true;
$depth       = 1;
$active_page = 'dashboard';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    <?php include '../includes/sidebar.php'; ?>

    <main class="main-panel">

        <!-- Header -->
        <div class="panel-header">
            <div>
                <h2>Hello, <?php echo htmlspecialchars($username); ?></h2>
                <p>Here's a summary of your rentals.</p>
            </div>
            <div style="display:flex;gap:12px;align-items:center;">
                <a href="../index.php#vehicles" class="btn-primary">
                    <i class="fa-solid fa-plus"></i> New booking
                </a>
                <button class="toggle-sidebar-btn" id="sidebarToggle">
                    <i class="fa-solid fa-bars"></i>
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Total Bookings</h5>
                        <h2><?php echo $total_bookings; ?></h2>
                    </div>
                    <div class="stat-icon orange"><i class="fa-solid fa-calendar-check"></i></div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Active Now</h5>
                        <h2><?php echo $active_rentals; ?></h2>
                    </div>
                    <div class="stat-icon green"><i class="fa-solid fa-route"></i></div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Completed</h5>
                        <h2><?php echo $completed; ?></h2>
                    </div>
                    <div class="stat-icon blue"><i class="fa-solid fa-circle-check"></i></div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Pending Payments</h5>
                        <h2><?php echo $pending_payments; ?></h2>
                    </div>
                    <div class="stat-icon yellow"><i class="fa-solid fa-clock"></i></div>
                </div>
            </div>
        </div>

        <?php if ($pending_payments > 0): ?>
        <div class="alert-base alert-warning" style="margin-bottom:32px;">
            <i class="fa-solid fa-triangle-exclamation"></i>
            You have <strong><?php echo $pending_payments; ?></strong> pending payment(s).
            <a href="my_bookings.php" style="color:var(--warning);font-weight:600;margin-left:8px;">Pay now &rarr;</a>
        </div>
        <?php endif; ?>

        <!-- Content grid -->
        <div class="row g-3">

            <!-- Recent bookings -->
            <div class="col-xl-8">
                <div class="card-base">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                        <div>
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Recent</p>
                            <p style="font-size:14px;color:var(--white);margin:0;">Your last 5 bookings</p>
                        </div>
                        <a href="my_bookings.php" class="btn-secondary" style="padding:7px 14px;font-size:13px;">View all</a>
                    </div>

                    <?php if (empty($recent)): ?>
                        <div style="text-align:center;padding:48px 0;">
                            <i class="fa-solid fa-car-rear" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                            <p style="color:var(--muted);font-size:14px;margin-bottom:16px;">No bookings yet.</p>
                            <a href="../index.php#vehicles" class="btn-primary">Browse vehicles</a>
                        </div>
                    <?php else: ?>
                    <div class="table-wrap">
                        <table class="custom-table">
                            <thead>
                                <tr>
                                    <th>Vehicle</th>
                                    <th>Pickup</th>
                                    <th>Return</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent as $b): ?>
                                <tr>
                                    <td>
                                        <p style="font-weight:600;color:var(--white);margin:0;font-size:14px;"><?php echo htmlspecialchars($b['vehicle_name']); ?></p>
                                        <p style="font-size:12px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($b['brand'] . ' · ' . $b['vehicle_type']); ?></p>
                                    </td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo date('M d, Y', strtotime($b['pickup_date'])); ?></td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo date('M d, Y', strtotime($b['return_date'])); ?></td>
                                    <td style="font-weight:600;color:var(--white);">KES <?php echo number_format($b['total_price'], 0); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo strtolower($b['booking_status']); ?>">
                                            <?php echo $b['booking_status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($b['payment_status'] === 'Pending' && !in_array($b['booking_status'], ['Cancelled','Rejected'])): ?>
                                            <a href="payments.php?booking_id=<?php echo $b['id']; ?>" class="btn-primary" style="padding:6px 12px;font-size:12px;">Pay</a>
                                        <?php else: ?>
                                            <a href="receipt.php?id=<?php echo $b['id']; ?>" class="btn-secondary" style="padding:6px 12px;font-size:12px;">Receipt</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile card -->
            <div class="col-xl-4">
                <div class="card-base" style="text-align:center;">
                    <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:20px;text-align:left;">My Profile</p>

                    <?php
                    $avatar_path = !empty($profile['profile_picture'])
                        ? '../assets/uploads/profiles/' . $profile['profile_picture']
                        : '';
                    $has_avatar  = !empty($profile['profile_picture']) && file_exists($avatar_path);
                    ?>

                    <div style="margin-bottom:16px;">
                        <?php if ($has_avatar): ?>
                            <img src="<?php echo $avatar_path; ?>"
                                 style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid var(--border-light);margin:0 auto;"
                                 alt="Avatar">
                        <?php else: ?>
                            <div style="width:72px;height:72px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;color:#fff;margin:0 auto;">
                                <?php echo strtoupper(substr($username, 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <p style="font-size:16px;font-weight:600;color:var(--white);margin-bottom:4px;"><?php echo htmlspecialchars($username); ?></p>
                    <p style="font-size:13px;color:var(--muted);margin-bottom:24px;"><?php echo htmlspecialchars($profile['email']); ?></p>

                    <div style="border:1px solid var(--border);border-radius:var(--radius-card);padding:14px;text-align:left;margin-bottom:20px;">
                        <div style="display:flex;justify-content:space-between;margin-bottom:10px;">
                            <span style="font-size:13px;color:var(--muted);">Account type</span>
                            <span style="font-size:13px;color:var(--white);font-weight:500;text-transform:capitalize;"><?php echo $_SESSION['role']; ?></span>
                        </div>
                        <div style="display:flex;justify-content:space-between;">
                            <span style="font-size:13px;color:var(--muted);">Member since</span>
                            <span style="font-size:13px;color:var(--white);font-weight:500;"><?php echo date('M Y', strtotime($profile['created_at'])); ?></span>
                        </div>
                    </div>

                    <a href="profile.php" class="btn-primary" style="width:100%;justify-content:center;padding:10px 20px;">
                        Edit profile
                    </a>
                </div>
            </div>

        </div>

    </main>
</div>

<?php ?>
