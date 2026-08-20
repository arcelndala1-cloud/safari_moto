<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);
sr_send_due_reminders($conn);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php"); exit();
}
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../user/dashboard.php"); exit();
}

$today = date('Y-m-d');

// Stats
$r = $conn->query("SELECT SUM(amount) as e FROM payments WHERE payment_status='Paid'");
$total_earnings = $r->fetch_assoc()['e'] ?? 0;

$r = $conn->query("SELECT COUNT(*) as c FROM bookings WHERE booking_status='Approved' AND return_date >= '$today'");
$active_rentals = $r->fetch_assoc()['c'] ?? 0;

$r = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='user'");
$total_users = $r->fetch_assoc()['c'] ?? 0;

$r = $conn->query("SELECT COUNT(*) as c FROM vehicles WHERE status='available'");
$available_vehicles = $r->fetch_assoc()['c'] ?? 0;

$r = $conn->query("SELECT COUNT(*) as c FROM bookings WHERE booking_status='Pending'");
$pending_count = $r->fetch_assoc()['c'] ?? 0;

$dashboard_counts = [];
$count_queries = [
    'Pending bookings' => "SELECT COUNT(*) c FROM bookings WHERE booking_status='Pending'",
    'Approved bookings' => "SELECT COUNT(*) c FROM bookings WHERE booking_status='Approved'",
    'Rejected bookings' => "SELECT COUNT(*) c FROM bookings WHERE booking_status='Rejected'",
    'Cancelled bookings' => "SELECT COUNT(*) c FROM bookings WHERE booking_status='Cancelled'",
    'Picked-up vehicles' => "SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Picked Up','Active Rental','Overdue')",
    'Available vehicles' => "SELECT COUNT(*) c FROM vehicles WHERE status='available'",
    'Vehicles under maintenance' => "SELECT COUNT(*) c FROM vehicles WHERE status IN ('maintenance','under maintenance')",
    'Overdue rentals' => "SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Picked Up','Active Rental','Approved') AND return_date < '$today'",
    'Vehicles due for return' => "SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Picked Up','Active Rental') AND return_date = '$today'",
    'Extension requests' => "SELECT COUNT(*) c FROM extension_requests WHERE status='Pending'",
    'Refund requests' => "SELECT COUNT(*) c FROM refunds WHERE status='Pending'",
    'Damage reports' => "SELECT COUNT(*) c FROM damages"
];
foreach ($count_queries as $label => $sql) {
    $r = $conn->query($sql);
    $dashboard_counts[$label] = $r ? intval($r->fetch_assoc()['c'] ?? 0) : 0;
}

$remaining_rentals = [];
$res = $conn->query("SELECT b.id, b.return_date, u.username, v.vehicle_name, DATEDIFF(b.return_date, '$today') AS days_left FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.booking_status IN ('Picked Up','Active Rental','Approved') ORDER BY b.return_date ASC LIMIT 6");
if ($res) { while ($row = $res->fetch_assoc()) { $remaining_rentals[] = $row; } }

// Monthly revenue for chart
$months = []; $revenues = [];
$res = $conn->query("SELECT MONTHNAME(created_at) as m, SUM(amount) as rev FROM payments WHERE payment_status='Paid' GROUP BY MONTH(created_at) ORDER BY MONTH(created_at)");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) { $months[] = $row['m']; $revenues[] = floatval($row['rev']); }
} else {
    $months = [date('F')]; $revenues = [floatval($total_earnings)];
}

// Booking status breakdown
$status_labels = []; $status_counts = [];
$res = $conn->query("SELECT booking_status, COUNT(*) as c FROM bookings GROUP BY booking_status");
if ($res) { while ($row = $res->fetch_assoc()) { $status_labels[] = $row['booking_status']; $status_counts[] = intval($row['c']); } }

// Recent 5 bookings
$recent = [];
$res = $conn->query("SELECT b.*, u.username, v.vehicle_name FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id ORDER BY b.created_at DESC LIMIT 5");
if ($res) { while ($row = $res->fetch_assoc()) { $recent[] = $row; } }

$page_title = 'Admin Dashboard';
$no_nav     = true;
$depth      = 1;
$active_page = 'dashboard';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    <?php include '../includes/sidebar.php'; ?>

    <main class="main-panel">

        <!-- Header -->
        <div class="panel-header">
            <div>
                <h2>Dashboard</h2>
                <p>System overview for <?php echo date('l, F j, Y'); ?></p>
            </div>
            <button class="toggle-sidebar-btn" id="sidebarToggle">
                <i class="fa-solid fa-bars"></i>
            </button>
        </div>

        <?php if ($pending_count > 0): ?>
        <div class="alert-base alert-warning" style="margin-bottom:32px;">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span>
                <strong><?php echo $pending_count; ?> booking<?php echo $pending_count > 1 ? 's' : ''; ?></strong>
                waiting for approval.
                <a href="manage_bookings.php" style="color:var(--warning);font-weight:600;margin-left:8px;">Review now &rarr;</a>
            </span>
        </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Total Revenue</h5>
                        <h2>KES <?php echo number_format($total_earnings, 0); ?></h2>
                    </div>
                    <div class="stat-icon orange">
                        <i class="fa-solid fa-money-bill-trend-up"></i>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Active Rentals</h5>
                        <h2><?php echo $active_rentals; ?></h2>
                    </div>
                    <div class="stat-icon green">
                        <i class="fa-solid fa-route"></i>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Registered Users</h5>
                        <h2><?php echo $total_users; ?></h2>
                    </div>
                    <div class="stat-icon blue">
                        <i class="fa-solid fa-users"></i>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-info">
                        <h5>Fleet Available</h5>
                        <h2><?php echo $available_vehicles; ?></h2>
                    </div>
                    <div class="stat-icon yellow">
                        <i class="fa-solid fa-car"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts -->
        <div class="card-base" style="margin-bottom:24px;">
            <div style="margin-bottom:20px;">
                <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Operations</p>
                <p style="font-size:14px;color:var(--white);margin:0;">Booking, fleet, refund, extension, and damage workload</p>
            </div>
            <div class="row g-3">
                <?php foreach ($dashboard_counts as $label => $count): ?>
                <div class="col-sm-6 col-xl-3">
                    <div style="padding:16px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-card);height:100%;">
                        <p style="font-size:12px;color:var(--muted);margin-bottom:6px;"><?php echo htmlspecialchars($label); ?></p>
                        <h3 style="font-size:24px;margin:0;color:var(--white);"><?php echo $count; ?></h3>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!empty($remaining_rentals)): ?>
        <div class="card-base" style="margin-bottom:24px;">
            <div style="margin-bottom:20px;">
                <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Remaining Rental Period</p>
                <p style="font-size:14px;color:var(--white);margin:0;">Upcoming returns and overdue rentals</p>
            </div>
            <div class="table-wrap">
                <table class="custom-table">
                    <thead><tr><th>Booking</th><th>Customer</th><th>Vehicle</th><th>Return Date</th><th>Remaining</th></tr></thead>
                    <tbody>
                        <?php foreach ($remaining_rentals as $rr): ?>
                        <tr>
                            <td style="color:var(--accent);font-weight:600;">#BK-00<?php echo $rr['id']; ?></td>
                            <td><?php echo htmlspecialchars($rr['username']); ?></td>
                            <td><?php echo htmlspecialchars($rr['vehicle_name']); ?></td>
                            <td><?php echo date('M d, Y', strtotime($rr['return_date'])); ?></td>
                            <td><span class="badge-status <?php echo intval($rr['days_left']) < 0 ? 'badge-rejected' : (intval($rr['days_left']) === 0 ? 'badge-pending' : 'badge-approved'); ?>"><?php echo intval($rr['days_left']) < 0 ? abs(intval($rr['days_left'])) . ' days overdue' : intval($rr['days_left']) . ' days'; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Charts -->
        <div class="row g-3 mb-4">
            <div class="col-lg-8">
                <div class="card-base">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                        <div>
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Revenue</p>
                            <p style="font-size:14px;color:var(--white);margin:0;">Monthly earnings (KES)</p>
                        </div>
                    </div>
                    <div style="height:260px;">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card-base">
                    <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Booking Status</p>
                    <p style="font-size:14px;color:var(--white);margin-bottom:20px;">Breakdown by status</p>
                    <div style="height:260px;display:flex;align-items:center;justify-content:center;">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Bookings -->
        <div class="card-base">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                <div>
                    <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Recent Activity</p>
                    <p style="font-size:14px;color:var(--white);margin:0;">Last 5 bookings</p>
                </div>
                <a href="manage_bookings.php" class="btn-secondary" style="padding:7px 14px;font-size:13px;">View all</a>
            </div>

            <?php if (empty($recent)): ?>
                <p style="color:var(--muted);font-size:14px;text-align:center;padding:32px 0;">No bookings yet.</p>
            <?php else: ?>
            <div class="table-wrap">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Days</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $rb): ?>
                        <tr>
                            <td style="color:var(--accent);font-weight:600;">#<?php echo $rb['id']; ?></td>
                            <td><?php echo htmlspecialchars($rb['username']); ?></td>
                            <td><?php echo htmlspecialchars($rb['vehicle_name']); ?></td>
                            <td><?php echo $rb['total_days']; ?> days</td>
                            <td style="font-weight:600;">KES <?php echo number_format($rb['total_price'], 0); ?></td>
                            <td>
                                <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($rb['booking_status'])); ?>">
                                    <?php echo $rb['booking_status']; ?>
                                </span>
                            </td>
                            <td style="color:var(--muted);font-size:13px;"><?php echo date('M d, Y', strtotime($rb['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const CHART_GRID  = 'rgba(255,255,255,0.06)';
const CHART_TICK  = '#888';
const CHART_FONT  = "'Inter', sans-serif";

// Revenue Chart
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($months); ?>,
        datasets: [{
            label: 'Revenue (KES)',
            data: <?php echo json_encode($revenues); ?>,
            backgroundColor: 'rgba(249,115,22,0.15)',
            borderColor: '#F97316',
            borderWidth: 2,
            borderRadius: 4,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: {
                grid: { color: CHART_GRID },
                ticks: { color: CHART_TICK, font: { family: CHART_FONT, size: 12 } }
            },
            x: {
                grid: { color: CHART_GRID },
                ticks: { color: CHART_TICK, font: { family: CHART_FONT, size: 12 } }
            }
        }
    }
});

// Status Chart
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($status_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($status_counts); ?>,
            backgroundColor: [
                'rgba(234,179,8,0.8)',
                'rgba(34,197,94,0.8)',
                'rgba(239,68,68,0.8)',
                'rgba(59,130,246,0.8)',
                'rgba(136,136,136,0.8)'
            ],
            borderColor: '#111111',
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: { color: CHART_TICK, font: { family: CHART_FONT, size: 11 }, padding: 12 }
            }
        },
        cutout: '60%'
    }
});
</script>

<?php ?>
