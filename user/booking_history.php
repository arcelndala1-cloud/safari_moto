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
if ($_SESSION['role'] !== 'user') {
    header("Location: ../admin/dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build the query with filters
$sql = "
    SELECT b.*, v.vehicle_name, v.vehicle_type, v.brand, v.image, v.price_per_day 
    FROM bookings b
    JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.user_id = ?
";
$params = [$user_id];
$types = "i";

if ($filter_status !== 'all') {
    $sql .= " AND b.booking_status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($search_query)) {
    $search = "%" . $search_query . "%";
    $sql .= " AND (v.vehicle_name LIKE ? OR v.brand LIKE ? OR v.vehicle_type LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types .= "sss";
}

$sql .= " ORDER BY b.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get statistics
$total_bookings = count($bookings);
$completed = 0;
$cancelled = 0;
$pending = 0;
$approved = 0;
$total_spent = 0;

foreach ($bookings as $b) {
    if ($b['booking_status'] === 'Completed') $completed++;
    elseif ($b['booking_status'] === 'Cancelled') $cancelled++;
    elseif ($b['booking_status'] === 'Pending') $pending++;
    elseif ($b['booking_status'] === 'Approved') $approved++;
    if ($b['payment_status'] === 'Paid') {
        $total_spent += $b['total_price'];
    }
}

// HTML Headers
$page_title = "Booking History";
$no_nav = true;
$depth = 1;
$active_page = 'booking_history';
$extra_css = '
<style>
    .stat-card-mini {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-card);
        padding: 16px 20px;
        text-align: center;
        transition: border-color 0.2s ease;
    }
    .stat-card-mini:hover {
        border-color: var(--border-light);
    }
    .stat-card-mini .number {
        font-size: 22px;
        font-weight: 700;
        color: var(--white);
        display: block;
    }
    .stat-card-mini .label {
        font-size: 11px;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-top: 2px;
    }
    .stat-card-mini .number.green { color: var(--success); }
    .stat-card-mini .number.orange { color: var(--warning); }
    .stat-card-mini .number.red { color: var(--danger); }
    .stat-card-mini .number.blue { color: var(--info); }
    .stat-card-mini .number.accent { color: var(--accent); }
    
    .status-filter-tab {
        padding: 6px 16px;
        border: 1px solid var(--border);
        border-radius: var(--radius-input);
        font-size: 13px;
        font-weight: 500;
        color: var(--muted);
        background: transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        display: inline-block;
    }
    .status-filter-tab:hover {
        border-color: var(--border-light);
        color: var(--white);
    }
    .status-filter-tab.active {
        background: var(--accent);
        color: var(--black);
        border-color: var(--accent);
    }
    .status-filter-tab .count {
        background: var(--surface-2);
        padding: 1px 8px;
        border-radius: 10px;
        font-size: 11px;
        margin-left: 4px;
    }
    .status-filter-tab.active .count {
        background: rgba(0,0,0,0.2);
    }
    
    .history-card {
        transition: border-color 0.2s ease;
    }
    .history-card:hover {
        border-color: var(--border-light);
    }
    .vehicle-thumb-small {
        width: 60px;
        height: 45px;
        object-fit: cover;
        border-radius: 4px;
        border: 1px solid var(--border);
    }
    @media (max-width: 767.98px) {
        .stat-card-mini .number {
            font-size: 18px;
        }
        .status-filter-tab {
            font-size: 12px;
            padding: 4px 12px;
        }
    }
</style>
';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Booking History</h2>
                <p>Review all your previous rental orders, receipts, and cancellation records.</p>
            </div>
            <div>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number accent"><?php echo $total_bookings; ?></span>
                    <span class="label">Total</span>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number blue"><?php echo $approved; ?></span>
                    <span class="label">Active</span>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number orange"><?php echo $pending; ?></span>
                    <span class="label">Pending</span>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number green"><?php echo $completed; ?></span>
                    <span class="label">Completed</span>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number red"><?php echo $cancelled; ?></span>
                    <span class="label">Cancelled</span>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="stat-card-mini">
                    <span class="number accent">KES <?php echo number_format($total_spent, 0); ?></span>
                    <span class="label">Total Spent</span>
                </div>
            </div>
        </div>

        <div class="card-base">
            
            <!-- FILTERS & SEARCH -->
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:16px;margin-bottom:24px;">
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <?php
                    $statuses = [
                        'all' => 'All',
                        'Pending' => 'Pending',
                        'Approved' => 'Approved',
                        'Picked Up' => 'Picked Up',
                        'Active Rental' => 'Active Rental',
                        'Returned' => 'Returned',
                        'Completed' => 'Completed',
                        'Cancelled' => 'Cancelled',
                        'Rejected' => 'Rejected'
                    ];
                    foreach ($statuses as $val => $label):
                        $is_active = ($filter_status === $val);
                        $count = 0;
                        foreach ($bookings as $b) {
                            if ($val === 'all' || $b['booking_status'] === $val) $count++;
                        }
                        if ($count == 0 && $val !== 'all') continue;
                    ?>
                    <a href="?status=<?php echo $val; ?>&search=<?php echo urlencode($search_query); ?>" 
                       class="status-filter-tab <?php echo $is_active ? 'active' : ''; ?>">
                        <?php echo $label; ?>
                        <span class="count"><?php echo $count; ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
                
                <form method="GET" style="display:flex;gap:8px;max-width:300px;width:100%;">
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status); ?>">
                    <input type="text" name="search" placeholder="Search vehicle, brand..." 
                           value="<?php echo htmlspecialchars($search_query); ?>" 
                           style="flex:1;padding:8px 12px;background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-input);color:var(--white);">
                    <button type="submit" class="btn-secondary" style="padding:8px 16px;">
                        <i class="fa-solid fa-search"></i>
                    </button>
                    <?php if (!empty($search_query) || $filter_status !== 'all'): ?>
                        <a href="history.php" class="btn-secondary" style="padding:8px 12px;">
                            <i class="fa-solid fa-times"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if (empty($bookings)): ?>
                <div style="text-align:center;padding:48px 0;">
                    <i class="fa-solid fa-folder-open" style="font-size:48px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                    <h4 style="color:var(--white);font-weight:600;margin-bottom:8px;">No Bookings Found</h4>
                    <p style="color:var(--muted);font-size:14px;margin-bottom:16px;">
                        <?php if (!empty($search_query) || $filter_status !== 'all'): ?>
                            No bookings match your current filters.
                        <?php else: ?>
                            You haven't made any bookings yet.
                        <?php endif; ?>
                    </p>
                    <?php if (!empty($search_query) || $filter_status !== 'all'): ?>
                        <a href="history.php" class="btn-secondary">Clear Filters</a>
                    <?php else: ?>
                        <a href="../index.php#vehicles" class="btn-primary">Browse Vehicles</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="custom-table" id="historyTable">
                        <thead>
                            <tr>
                                <th>Booking</th>
                                <th>Vehicle</th>
                                <th>Dates</th>
                                <th>Duration</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td style="color:var(--accent);font-weight:600;font-size:13px;">
                                        #BK-00<?php echo $b['id']; ?>
                                        <div style="font-size:11px;color:var(--muted);font-weight:400;">
                                            <?php echo date('M d, Y', strtotime($b['created_at'])); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:12px;">
                                            <img src="<?php echo htmlspecialchars($b['image'] ?? '../assets/images/default-car.jpg'); ?>" 
                                                 alt="Vehicle" class="vehicle-thumb-small">
                                            <div>
                                                <div style="font-weight:600;color:var(--white);font-size:14px;">
                                                    <?php echo htmlspecialchars($b['vehicle_name']); ?>
                                                </div>
                                                <div style="font-size:12px;color:var(--muted);">
                                                    <?php echo htmlspecialchars($b['brand'] . ' • ' . $b['vehicle_type']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="font-size:13px;color:var(--muted);">
                                        <div><?php echo date('M d', strtotime($b['pickup_date'])); ?></div>
                                        <div>→ <?php echo date('M d, Y', strtotime($b['return_date'])); ?></div>
                                    </td>
                                    <td style="font-size:13px;color:var(--info);font-weight:600;">
                                        <?php echo $b['total_days']; ?> <?php echo ($b['total_days'] == 1) ? 'day' : 'days'; ?>
                                    </td>
                                    <td style="font-weight:600;color:var(--white);">
                                        KES <?php echo number_format($b['total_price'], 0); ?>
                                    </td>
                                    <td>
                                        <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($b['booking_status'])); ?>">
                                            <?php echo htmlspecialchars($b['booking_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-status badge-<?php echo strtolower($b['payment_status']); ?>">
                                            <?php echo htmlspecialchars($b['payment_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                            <a href="receipt.php?id=<?php echo $b['id']; ?>" 
                                               class="btn-secondary" style="padding:6px 12px;font-size:12px;" 
                                               title="View Invoice">
                                                <i class="fa-solid fa-receipt"></i>
                                            </a>
                                            <?php if ($b['booking_status'] === 'Completed'): ?>
                                                <a href="review.php?booking_id=<?php echo $b['id']; ?>" 
                                                   class="btn-secondary" style="padding:6px 12px;font-size:12px;" 
                                                   title="Write Review">
                                                    <i class="fa-solid fa-star"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Summary Footer -->
                <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                    <p style="color:var(--muted);font-size:13px;margin:0;">
                        Showing <strong style="color:var(--white);"><?php echo count($bookings); ?></strong> booking(s)
                    </p>
                    <p style="color:var(--muted);font-size:13px;margin:0;">
                        Total Spent: <strong style="color:var(--accent);">KES <?php echo number_format($total_spent, 0); ?></strong>
                    </p>
                </div>
            <?php endif; ?>

        </div>

    </main>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    // Sidebar toggle handler
    const toggleBtn = document.getElementById("sidebarToggle");
    const sidebar = document.querySelector(".sidebar");
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener("click", function() {
            sidebar.classList.toggle("active");
        });
    }
});
</script>

<?php include '../includes/footer.php'; ?>