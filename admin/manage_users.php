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

$admin_id = $_SESSION['user_id'];
$error = "";
$success = "";

// Handle User Deletion
if (isset($_POST['delete_user'])) {
    $target_user_id = intval($_POST['user_id']);
    
    if ($target_user_id === $admin_id) {
        $error = "Security Violation: You cannot delete your own admin account.";
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $target_user_id);
        if ($stmt->execute()) {
            sr_log_admin($conn, $admin_id, 'User deleted', 'User #' . $target_user_id);
            $success = "User account deleted successfully.";
        } else {
            $error = "Failed to delete user: " . $conn->error;
        }
        $stmt->close();
    }
}

// Fetch all users
$users = [];
$search_query = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_param = "%" . $search_query . "%";
    $stmt = $conn->prepare("SELECT id, username, email, role, created_at FROM users WHERE username LIKE ? OR email LIKE ? ORDER BY created_at DESC");
    $stmt->bind_param("ss", $search_param, $search_param);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $users[] = $row;
    }
    $stmt->close();
} else {
    $res = $conn->query("SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC");
    while ($row = $res->fetch_assoc()) {
        $users[] = $row;
    }
}

// HTML Headers
$page_title = "Manage Users";
$no_nav = true;
$depth = 1;
$active_page = 'users';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Manage Users</h2>
                <p>Audit, search, and delete registered client profiles within the system.</p>
            </div>
            <div>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

        <?php if (!empty($success)): ?>
            <div class="alert-base alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert-base alert-error">
                <i class="fa-solid fa-circle-xmark"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="card-base">
            
            <!-- SEARCH TOOLBAR -->
            <form method="GET" style="display:flex;gap:8px;margin-bottom:24px;max-width:400px;">
                <input type="text" name="search" placeholder="Search by name or email..." value="<?php echo htmlspecialchars($search_query); ?>" style="flex:1;">
                <button type="submit" class="btn-secondary" style="padding:10px 16px;">Search</button>
                <?php if (!empty($search_query)): ?>
                    <a href="manage_users.php" class="btn-secondary" style="padding:10px 16px;">Clear</a>
                <?php endif; ?>
            </form>

            <?php if (empty($users)): ?>
                <div style="text-align:center;padding:48px 0;">
                    <i class="fa-solid fa-users-slash" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                    <p style="color:var(--muted);font-size:14px;margin-bottom:0;">No users match your search query.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>Client ID</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Date Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td style="color:var(--accent);font-weight:600;">#USR-00<?php echo $u['id']; ?></td>
                                    <td>
                                        <div style="font-weight:600;color:var(--white);font-size:14px;">
                                            <i class="fa-solid fa-circle-user" style="color:var(--muted);margin-right:6px;"></i>
                                            <?php echo htmlspecialchars($u['username']); ?>
                                        </div>
                                    </td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo htmlspecialchars($u['email']); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo ($u['role'] === 'admin') ? 'rejected' : 'approved'; ?>" style="text-transform:uppercase;">
                                            <?php echo htmlspecialchars($u['role']); ?>
                                        </span>
                                    </td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo date('M d, Y H:i', strtotime($u['created_at'])); ?></td>
                                    <td>
                                        <?php if ($u['id'] !== $admin_id): ?>
                                            <form method="POST" onsubmit="return confirm('WARNING: Deleting this user will permanently erase all associated bookings and transaction logs. Proceed?');" style="margin:0;">
                                                <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                                <button type="submit" name="delete_user" class="btn-danger">
                                                    Delete
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span style="font-size:12px;color:var(--muted);">Logged In (Self)</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<?php ?>
