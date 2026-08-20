<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);

// Authentication & RBAC Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit();
}
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../user/dashboard.php");
    exit();
}

// --------------------------------------------------------------------------
// REPORT AGGREGATES
// --------------------------------------------------------------------------

// 1. Daily Bookings Report (created today)
$today = date('Y-m-d');

if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="safari-moto-reports.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Report', 'Metric', 'Value']);
    $exports = [
        'Rentals' => "SELECT booking_status metric, COUNT(*) value FROM bookings GROUP BY booking_status",
        'Revenue' => "SELECT payment_status metric, COALESCE(SUM(amount),0) value FROM payments GROUP BY payment_status",
        'Refunds' => "SELECT status metric, COALESCE(SUM(refund_amount),0) value FROM refunds GROUP BY status",
        'Damages' => "SELECT status metric, COALESCE(SUM(penalty_amount),0) value FROM damages GROUP BY status",
        'Maintenance' => "SELECT status metric, COUNT(*) value FROM vehicles WHERE status IN ('maintenance','under maintenance') GROUP BY status",
        'Customer Activity' => "SELECT u.username metric, COUNT(b.id) value FROM users u LEFT JOIN bookings b ON u.id=b.user_id WHERE u.role='user' GROUP BY u.id ORDER BY value DESC",
        'Vehicle Utilization' => "SELECT v.vehicle_name metric, COUNT(b.id) value FROM vehicles v LEFT JOIN bookings b ON v.id=b.vehicle_id GROUP BY v.id ORDER BY value DESC"
    ];
    foreach ($exports as $name => $sql) {
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                fputcsv($out, [$name, $row['metric'], $row['value']]);
            }
        }
    }
    fclose($out);
    exit();
}
$daily_bookings = [];
$sqlDaily = "
    SELECT b.*, u.username, v.vehicle_name 
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE DATE(b.created_at) = '$today'
    ORDER BY b.created_at DESC
";
$resDaily = $conn->query($sqlDaily);
while ($row = $resDaily->fetch_assoc()) {
    $daily_bookings[] = $row;
}

// 2. Monthly Income Report
$monthly_income = [];
$sqlMonthly = "
    SELECT MONTHNAME(created_at) as month_name, YEAR(created_at) as year, SUM(amount) as income, COUNT(*) as txn_count 
    FROM payments 
    WHERE payment_status = 'Paid'
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC
";
$resMonthly = $conn->query($sqlMonthly);
while ($row = $resMonthly->fetch_assoc()) {
    $monthly_income[] = $row;
}

// 3. Most Rented Vehicles
$popular_vehicles = [];
$sqlPopular = "
    SELECT v.vehicle_name, v.vehicle_type, v.brand, COUNT(b.id) as rental_count, SUM(b.total_price) as gross_revenue
    FROM bookings b
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.booking_status IN ('Approved', 'Completed')
    GROUP BY b.vehicle_id
    ORDER BY rental_count DESC
    LIMIT 5
";
$resPopular = $conn->query($sqlPopular);
while ($row = $resPopular->fetch_assoc()) {
    $popular_vehicles[] = $row;
}

// 4. Active Users Report (Top Spenders)
$active_users = [];
$sqlActive = "
    SELECT u.username, u.email, COUNT(b.id) as bookings_count, SUM(b.total_price) as amount_spent
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    WHERE b.booking_status IN ('Approved', 'Completed')
    GROUP BY b.user_id
    ORDER BY amount_spent DESC
    LIMIT 5
";
$resActive = $conn->query($sqlActive);
while ($row = $resActive->fetch_assoc()) {
    $active_users[] = $row;
}

$refund_report = [];
$resRefund = $conn->query("SELECT status, COUNT(*) count_items, SUM(refund_amount) total_refunds, SUM(penalty_amount) total_penalties FROM refunds GROUP BY status");
if ($resRefund) { while ($row = $resRefund->fetch_assoc()) { $refund_report[] = $row; } }

$damage_report = [];
$resDamage = $conn->query("SELECT d.*, u.username, v.vehicle_name FROM damages d JOIN users u ON d.user_id=u.id JOIN vehicles v ON d.vehicle_id=v.id ORDER BY d.created_at DESC LIMIT 10");
if ($resDamage) { while ($row = $resDamage->fetch_assoc()) { $damage_report[] = $row; } }

$maintenance_report = [];
$resMaint = $conn->query("SELECT vehicle_name, plate_number, status FROM vehicles WHERE status IN ('maintenance','under maintenance') ORDER BY vehicle_name ASC");
if ($resMaint) { while ($row = $resMaint->fetch_assoc()) { $maintenance_report[] = $row; } }

// HTML Headers
$page_title = "Reports & Analytics";
$no_nav = true;
$depth = 1;
$active_page = 'reports';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Reports & Analytics</h2>
                <p>System performance audit, daily rental registrations, and monthly income summaries.</p>
            </div>
            <div style="display:flex;gap:12px;align-items:center;" class="no-print">
                <button class="btn-secondary" onclick="window.print();">
                    <i class="fa-solid fa-print"></i> Export PDF
                </button>
                <a class="btn-secondary" href="reports.php?export=excel">
                    <i class="fa-solid fa-file-excel"></i> Export Excel
                </a>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

        <div class="row g-4">
            
            <!-- POPULAR FLEET -->
            <div class="col-lg-6">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Analytics</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Most Rented Vehicles</p>
                    </div>
                    
                    <?php if (empty($popular_vehicles)): ?>
                        <p style="color:var(--muted);font-size:14px;">No records to analyze.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="custom-table">
                                <thead>
                                    <tr>
                                        <th>Vehicle</th>
                                        <th>Category</th>
                                        <th>Trips</th>
                                        <th style="text-align:right;">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($popular_vehicles as $pv): ?>
                                        <tr>
                                            <td style="font-weight:600;color:var(--white);"><?php echo htmlspecialchars($pv['vehicle_name']); ?></td>
                                            <td style="color:var(--muted);"><?php echo htmlspecialchars($pv['vehicle_type']); ?></td>
                                            <td style="font-weight:600;color:var(--info);"><?php echo $pv['rental_count']; ?></td>
                                            <td style="text-align:right;font-weight:600;color:var(--success);">KES <?php echo number_format($pv['gross_revenue'], 0); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ACTIVE USERS -->
            <div class="col-lg-6">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Analytics</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Top Renter Accounts</p>
                    </div>
                    
                    <?php if (empty($active_users)): ?>
                        <p style="color:var(--muted);font-size:14px;">No renter records to analyze.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="custom-table">
                                <thead>
                                    <tr>
                                        <th>Renter</th>
                                        <th>Bookings</th>
                                        <th style="text-align:right;">Spent</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($active_users as $au): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight:600;color:var(--white);"><?php echo htmlspecialchars($au['username']); ?></div>
                                                <div style="font-size:12px;color:var(--muted);"><?php echo htmlspecialchars($au['email']); ?></div>
                                            </td>
                                            <td style="font-weight:600;color:var(--info);"><?php echo $au['bookings_count']; ?></td>
                                            <td style="text-align:right;font-weight:600;color:var(--success);">KES <?php echo number_format($au['amount_spent'], 0); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- MONTHLY INCOME STATS -->
            <div class="col-md-7">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Revenue</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Monthly Summary</p>
                    </div>
                    
                    <?php if (empty($monthly_income)): ?>
                        <p style="color:var(--muted);font-size:14px;">No payments have been received yet.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="custom-table">
                                <thead>
                                    <tr>
                                        <th>Month / Year</th>
                                        <th>Transactions</th>
                                        <th style="text-align:right;">Gross Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($monthly_income as $mi): ?>
                                        <tr>
                                            <td style="font-weight:600;color:var(--white);"><?php echo $mi['month_name'] . ' ' . $mi['year']; ?></td>
                                            <td style="color:var(--muted);"><?php echo $mi['txn_count']; ?> paid receipts</td>
                                            <td style="text-align:right;font-weight:600;color:var(--accent);">KES <?php echo number_format($mi['income'], 0); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- DAILY ACTIVITY PANEL -->
            <div class="col-md-5">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Activity</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Today's Bookings (<?php echo date('M d, Y'); ?>)</p>
                    </div>
                    
                    <?php if (empty($daily_bookings)): ?>
                        <div style="text-align:center;padding:48px 0;">
                            <i class="fa-solid fa-calendar-xmark" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                            <p style="color:var(--muted);font-size:14px;margin-bottom:0;">No bookings registered today.</p>
                        </div>
                    <?php else: ?>
                        <div style="display:flex;flex-direction:column;gap:12px;max-height:380px;overflow-y:auto;padding-right:8px;">
                            <?php foreach ($daily_bookings as $db): ?>
                                <div style="padding:16px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-card);">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                                        <strong style="color:var(--accent);font-size:13px;">#BK-00<?php echo $db['id']; ?></strong>
                                        <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($db['booking_status'])); ?>">
                                            <?php echo htmlspecialchars($db['booking_status']); ?>
                                        </span>
                                    </div>
                                    <p style="font-size:13px;color:var(--muted);margin:0 0 4px 0;">Customer: <span style="color:var(--white);font-weight:500;"><?php echo htmlspecialchars($db['username']); ?></span></p>
                                    <p style="font-size:13px;color:var(--muted);margin:0;">Vehicle: <span style="color:var(--white);font-weight:500;"><?php echo htmlspecialchars($db['vehicle_name']); ?></span></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Refunds</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Refund totals and penalty deductions</p>
                    </div>
                    <?php if (empty($refund_report)): ?>
                        <p style="color:var(--muted);font-size:14px;">No refund records yet.</p>
                    <?php else: ?>
                        <div class="table-wrap"><table class="custom-table"><thead><tr><th>Status</th><th>Requests</th><th>Refunds</th><th>Penalties</th></tr></thead><tbody>
                        <?php foreach ($refund_report as $rf): ?>
                            <tr><td><?php echo htmlspecialchars($rf['status']); ?></td><td><?php echo $rf['count_items']; ?></td><td>KES <?php echo number_format($rf['total_refunds'], 0); ?></td><td>KES <?php echo number_format($rf['total_penalties'], 0); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card-base" style="height:100%;">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Maintenance</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Vehicles currently under maintenance</p>
                    </div>
                    <?php if (empty($maintenance_report)): ?>
                        <p style="color:var(--muted);font-size:14px;">No vehicles are marked for maintenance.</p>
                    <?php else: ?>
                        <div class="table-wrap"><table class="custom-table"><thead><tr><th>Vehicle</th><th>Plate</th><th>Status</th></tr></thead><tbody>
                        <?php foreach ($maintenance_report as $mr): ?>
                            <tr><td><?php echo htmlspecialchars($mr['vehicle_name']); ?></td><td><?php echo htmlspecialchars($mr['plate_number']); ?></td><td><?php echo htmlspecialchars($mr['status']); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12">
                <div class="card-base">
                    <div style="margin-bottom:20px;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Damages</p>
                        <p style="font-size:14px;color:var(--white);margin:0;">Recent damage reports and charges</p>
                    </div>
                    <?php if (empty($damage_report)): ?>
                        <p style="color:var(--muted);font-size:14px;">No damage records yet.</p>
                    <?php else: ?>
                        <div class="table-wrap"><table class="custom-table"><thead><tr><th>Booking</th><th>Customer</th><th>Vehicle</th><th>Repair Cost</th><th>Penalty</th><th>Date</th></tr></thead><tbody>
                        <?php foreach ($damage_report as $dr): ?>
                            <tr><td>#BK-00<?php echo $dr['booking_id']; ?></td><td><?php echo htmlspecialchars($dr['username']); ?></td><td><?php echo htmlspecialchars($dr['vehicle_name']); ?></td><td>KES <?php echo number_format($dr['repair_cost'], 0); ?></td><td>KES <?php echo number_format($dr['penalty_amount'], 0); ?></td><td><?php echo date('M d, Y', strtotime($dr['created_at'])); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </main>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const toggleBtn = document.getElementById("sidebarToggle");
    const sidebar = document.querySelector(".sidebar");
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener("click", function() {
            sidebar.classList.toggle("active");
        });
    }
});
</script>

<?php ?>
