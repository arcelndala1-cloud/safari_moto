<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$path_prefix = isset($depth) ? str_repeat('../', $depth) : '';
$current_role     = $_SESSION['role']     ?? 'user';
$current_username = $_SESSION['fullname'] ?? ($_SESSION['username'] ?? 'Guest');
$active_page      = $active_page ?? '';
$unread_notifications = 0;
if (isset($conn) && isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/rental_features.php';
    sr_ensure_feature_tables($conn);
    $uid = intval($_SESSION['user_id']);
    $stmtNotif = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE is_read=0 AND (user_id=? OR role=?)");
    $stmtNotif->bind_param("is", $uid, $current_role);
    $stmtNotif->execute();
    $unread_notifications = intval($stmtNotif->get_result()->fetch_assoc()['c'] ?? 0);
    $stmtNotif->close();
}
?>
<aside class="sidebar" id="appSidebar">

    <!-- Brand -->
    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="fa-solid fa-motorcycle"></i>
        </div>
        <span class="brand-name">Safari Moto</span>
    </div>

    <!-- User -->
    <div class="sidebar-user">
        <div class="sidebar-user-info">
            <div class="user-avatar">
                <i class="fa-solid fa-user"></i>
            </div>
            <div>
                <p class="user-name"><?php echo htmlspecialchars($current_username); ?></p>
                <p class="user-role"><?php echo htmlspecialchars($current_role); ?></p>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="sidebar-nav">

        <?php if ($current_role === 'admin'): ?>
        <!-- ADMIN NAV -->
        <p class="nav-section-label">Overview</p>
        <ul>
            <li class="<?php echo ($active_page === 'dashboard') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/dashboard.php">
                    <i class="fa-solid fa-gauge"></i>
                    <span>Dashboard</span>
                </a>
            </li>
        </ul>

        <p class="nav-section-label" style="margin-top:8px;">Management</p>
        <ul>
            <li class="<?php echo ($active_page === 'vehicles') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/manage_vehicles.php">
                    <i class="fa-solid fa-car"></i>
                    <span>Vehicles</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'bookings') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/manage_bookings.php">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>Bookings</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'payments') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/manage_payments.php">
                    <i class="fa-solid fa-credit-card"></i>
                    <span>Payments</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'users') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/manage_users.php">
                    <i class="fa-solid fa-users"></i>
                    <span>Users</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'reports') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>admin/reports.php">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Reports</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'notifications') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>notifications.php">
                    <i class="fa-solid fa-bell"></i>
                    <span>Notifications<?php echo $unread_notifications > 0 ? ' (' . $unread_notifications . ')' : ''; ?></span>
                </a>
            </li>
        </ul>

        <?php else: ?>
        <!-- USER NAV -->
        <p class="nav-section-label">My Account</p>
        <ul>
            <li class="<?php echo ($active_page === 'dashboard') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>user/dashboard.php">
                    <i class="fa-solid fa-gauge"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'my_bookings') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>user/my_bookings.php">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>My Bookings</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'booking_history') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>user/booking_history.php">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>History</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'profile') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>user/profile.php">
                    <i class="fa-solid fa-user-gear"></i>
                    <span>Profile</span>
                </a>
            </li>
            <li class="<?php echo ($active_page === 'notifications') ? 'active' : ''; ?>">
                <a href="<?php echo $path_prefix; ?>notifications.php">
                    <i class="fa-solid fa-bell"></i>
                    <span>Notifications<?php echo $unread_notifications > 0 ? ' (' . $unread_notifications . ')' : ''; ?></span>
                </a>
            </li>
        </ul>
        <?php endif; ?>

        <p class="nav-section-label" style="margin-top:8px;">Navigation</p>
        <ul>
            <li>
                <a href="<?php echo $path_prefix; ?>index.php">
                    <i class="fa-solid fa-house"></i>
                    <span>Home</span>
                </a>
            </li>
        </ul>

    </nav>

    <!-- Footer -->
    <div class="sidebar-footer">
        <button onclick="toggleTheme()" class="btn-secondary w-100" style="justify-content:center;margin-bottom:12px;">
            <i class="fa-solid fa-circle-half-stroke"></i> Toggle Theme
        </button>
        <a href="<?php echo $path_prefix; ?>pages/logout.php" class="btn-danger w-100" style="justify-content:center;">
            <i class="fa-solid fa-right-from-bracket"></i>
            Sign out
        </a>
    </div>

</aside>
