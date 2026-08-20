<?php
session_start();
include '../config/db.php';

if (isset($_SESSION['user_id'])) {
    header("Location: " . ($_SESSION['role'] === 'admin' ? '../admin/dashboard.php' : '../user/dashboard.php'));
    exit();
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $username  = trim($_POST['username']  ?? '');
    $email     = trim($_POST['email']     ?? '');
    $password  = trim($_POST['password']  ?? '');
    $password2 = trim($_POST['password2'] ?? '');

    if (empty($username) || empty($email) || empty($password) || empty($password2)) {
        $error = 'All fields are required.';
    } elseif (strlen($username) < 3) {
        $error = 'Username must be at least 3 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = 'Password must contain at least one uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = 'Password must contain at least one lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = 'Password must contain at least one number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $error = 'Password must contain at least one special character (e.g., @, $, !, %, etc.).';
    } elseif ($password !== $password2) {
        $error = 'Passwords do not match.';
    } else {
        // Check duplicates
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1");
        $stmt->bind_param("ss", $email, $username);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = 'An account with that email or username already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $role   = 'user';
            $ins = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
            $ins->bind_param("ssss", $username, $email, $hashed, $role);
            if ($ins->execute()) {
                $_SESSION['reg_success'] = 'Account created. You can now sign in.';
                header("Location: login.php");
                exit();
            } else {
                $error = 'Registration failed. Please try again.';
            }
            $ins->close();
        }
        $stmt->close();
    }
}

$page_title = 'Register';
$no_nav     = true;
$depth      = 1;
include '../includes/header.php';
?>

<div class="auth-page">
    <div class="auth-container" style="max-width:440px;">

        <!-- Brand -->
        <a href="../index.php" class="auth-brand">
            <div class="brand-icon">
                <i class="fa-solid fa-motorcycle"></i>
            </div>
            <span class="brand-text">Safari Moto</span>
        </a>

        <!-- Card -->
        <div class="auth-card">
            <h1>Create an account</h1>
            <p class="auth-subtitle">Fill in your details to get started.</p>

            <?php if (!empty($error)): ?>
                <div class="alert-base alert-error mb-3">
                    <i class="fa-solid fa-circle-xmark"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username"
                           placeholder="e.g. Alex"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                           required>
                </div>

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
                           placeholder="At least 8 characters"
                           required>
                    <small style="color:var(--muted); font-size:11px; display:block; margin-top:4px; line-height: 1.4;">
                        Must contain at least 8 characters, with uppercase, lowercase, numbers, and special symbols (e.g. @, $, !, %, etc.).
                    </small>
                </div>

                <div class="form-group">
                    <label for="password2">Confirm password</label>
                    <input type="password" id="password2" name="password2"
                           placeholder="Repeat your password"
                           required>
                </div>

                <button type="submit" name="register" class="btn-primary w-100 mt-2"
                        style="width:100%;padding:11px 20px;font-size:15px;border-radius:4px;">
                    Create account
                </button>
            </form>

            <div class="auth-divider">
                Already have an account? <a href="login.php">Sign in</a>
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