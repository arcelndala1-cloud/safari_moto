<?php
session_start();
include '../config/db.php';

// Already logged in — redirect
if (isset($_SESSION['user_id'])) {
    header("Location: " . ($_SESSION['role'] === 'admin' ? '../admin/dashboard.php' : '../user/dashboard.php'));
    exit();
}

$error   = '';
$success = '';

if (isset($_SESSION['reg_success'])) {
    $success = $_SESSION['reg_success'];
    unset($_SESSION['reg_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        $error = 'Please fill in both fields.';
    } else {
        $stmt = $conn->prepare("SELECT id, username, email, password, role FROM users WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    $_SESSION['user_id']  = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['fullname'] = $user['username'];
                    $_SESSION['role']     = $user['role'];
                    header("Location: " . ($user['role'] === 'admin' ? '../admin/dashboard.php' : '../user/dashboard.php'));
                    exit();
                } else {
                    $error = 'Wrong password. Please try again.';
                }
            } else {
                $error = 'No account found with that email.';
            }
            $stmt->close();
        } else {
            $error = 'Database error. Please try again.';
        }
    }
}

$page_title = 'Sign in';
$no_nav     = true;
$depth      = 1;
include '../includes/header.php';
?>

<div class="auth-page">
    <div class="auth-container">

        <!-- Brand -->
        <a href="../index.php" class="auth-brand">
            <div class="brand-icon">
                <i class="fa-solid fa-motorcycle"></i>
            </div>
            <span class="brand-text">Safari Moto</span>
        </a>

        <!-- Card -->
        <div class="auth-card">
            <h1>Sign in</h1>
            <p class="auth-subtitle">Enter your email and password to continue.</p>

            <?php if (!empty($error)): ?>
                <div class="alert-base alert-error mb-3">
                    <i class="fa-solid fa-circle-xmark"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert-base alert-success mb-3">
                    <i class="fa-solid fa-circle-check"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email"
                           placeholder="you@example.com"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password"
                           placeholder="••••••••"
                           required>
                </div>

                <button type="submit" name="login" class="btn-primary w-100 mt-2"
                        style="width:100%;padding:11px 20px;font-size:15px;border-radius:4px;">
                    Sign in
                </button>
            </form>

            <div class="auth-divider">
                Don't have an account? <a href="register.php">Register</a>
            </div>

            <div style="text-align:center;">
                <a href="../index.php" style="font-size:13px;color:var(--muted);">
                    <i class="fa-solid fa-arrow-left me-1"></i> Back to home
                </a>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>