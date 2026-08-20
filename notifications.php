<?php
session_start();
include 'config/db.php';
include 'includes/rental_features.php';
sr_ensure_feature_tables($conn);

if (!isset($_SESSION['user_id'])) {
    header("Location: pages/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);
$role = $_SESSION['role'] ?? 'user';

if (isset($_POST['mark_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read=1 WHERE (user_id=? OR role=?)");
    $stmt->bind_param("is", $user_id, $role);
    $stmt->execute();
    $stmt->close();
    header("Location: notifications.php");
    exit();
}

$notifications = [];
$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id=? OR role=? ORDER BY created_at DESC LIMIT 100");
$stmt->bind_param("is", $user_id, $role);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt->close();

$page_title = 'Notifications';
$no_nav = true;
$depth = 0;
$active_page = 'notifications';
include 'includes/header.php';
?>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-panel">
        <div class="panel-header">
            <div>
                <h2>Notifications</h2>
                <p>Recent booking, refund, pickup, return, damage, and extension updates.</p>
            </div>
            <form method="POST">
                <button type="submit" name="mark_read" class="btn-secondary">Mark all read</button>
            </form>
        </div>

        <div class="card-base">
            <?php if (empty($notifications)): ?>
                <p style="color:var(--muted);font-size:14px;margin:0;">No notifications yet.</p>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:12px;">
                    <?php foreach ($notifications as $n): ?>
                        <div style="padding:16px;background:<?php echo $n['is_read'] ? 'transparent' : 'var(--surface-2)'; ?>;border:1px solid var(--border);border-radius:var(--radius-card);">
                            <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:6px;">
                                <strong style="color:var(--white);font-size:14px;"><?php echo htmlspecialchars($n['title']); ?></strong>
                                <span class="badge-status <?php echo $n['is_read'] ? 'badge-cancelled' : 'badge-pending'; ?>"><?php echo $n['is_read'] ? 'Read' : 'Unread'; ?></span>
                            </div>
                            <p style="font-size:13px;color:var(--muted);margin:0 0 6px 0;"><?php echo htmlspecialchars($n['message']); ?></p>
                            <span style="font-size:12px;color:var(--muted-light);"><?php echo date('M d, Y H:i', strtotime($n['created_at'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php ?>
