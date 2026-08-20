<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$path_prefix = isset($depth) ? str_repeat('../', $depth) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' | Safari Moto' : 'Safari Moto — Vehicle Rental'; ?></title>
    <meta name="description" content="Safari Moto Rental System — Book motorcycles, sedans, SUVs and more. Fast, reliable, straightforward.">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Inter Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Design System -->
    <link href="<?php echo $path_prefix; ?>assets/css/style.css" rel="stylesheet">
    <?php if (isset($extra_css)) echo $extra_css; ?>
    <script>
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme === 'light') {
            document.documentElement.classList.add('light-theme');
        }
        function toggleTheme() {
            const root = document.documentElement;
            if (root.classList.contains('light-theme')) {
                root.classList.remove('light-theme');
                localStorage.setItem('theme', 'dark');
            } else {
                root.classList.add('light-theme');
                localStorage.setItem('theme', 'light');
            }
        }
    </script>
</head>
<body>

<?php if (!isset($no_nav) || !$no_nav): ?>
<!-- PUBLIC NAVIGATION -->
<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container-fluid px-0" style="max-width:1200px;margin:0 auto;padding:0 48px;">

        <a class="navbar-brand d-flex align-items-center gap-2" href="<?php echo $path_prefix; ?>index.php" style="gap:10px;">
            <div class="brand-icon" style="width:28px;height:28px;background:var(--accent);border-radius:4px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px;flex-shrink:0;">
                <i class="fa-solid fa-motorcycle"></i>
            </div>
            <span style="font-size:15px;font-weight:700;color:var(--white);letter-spacing:-0.2px;">Safari Moto</span>
        </a>

        <button class="navbar-toggler border-0 p-2" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavbar">
            <i class="fa-solid fa-bars" style="color:var(--muted);font-size:16px;"></i>
        </button>

        <div class="collapse navbar-collapse" id="publicNavbar">
            <ul class="navbar-nav mx-auto gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link px-3 py-4" href="<?php echo $path_prefix; ?>index.php">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link px-3 py-4" href="<?php echo $path_prefix; ?>index.php#vehicles">Fleet</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link px-3 py-4" href="<?php echo $path_prefix; ?>pages/about.php">About</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link px-3 py-4" href="<?php echo $path_prefix; ?>pages/faq.php">FAQ</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link px-3 py-4" href="<?php echo $path_prefix; ?>pages/contact.php">Contact</a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-3">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?php echo ($_SESSION['role'] === 'admin') ? $path_prefix . 'admin/dashboard.php' : $path_prefix . 'user/dashboard.php'; ?>"
                       style="font-size:14px;color:var(--muted);text-decoration:none;font-weight:400;transition:color 150ms;">
                        Dashboard
                    </a>
                    <a href="<?php echo $path_prefix; ?>pages/logout.php" class="btn-primary" style="padding:8px 18px;font-size:14px;">
                        Sign out
                    </a>
                <?php else: ?>
                    <a href="<?php echo $path_prefix; ?>pages/login.php"
                       style="font-size:14px;color:var(--muted);text-decoration:none;font-weight:400;transition:color 150ms;">
                        Sign in
                    </a>
                    <a href="<?php echo $path_prefix; ?>pages/register.php" class="btn-primary" style="padding:8px 18px;font-size:14px;">
                        Get started
                    </a>
                <?php endif; ?>
                <button class="btn btn-outline-secondary" onclick="toggleTheme()" style="border:none; padding:8px 12px; font-size:16px;" title="Toggle Theme">
                    <i class="fa-solid fa-circle-half-stroke" style="color:var(--muted);"></i>
                </button>
            </div>
        </div>

    </div>
</nav>
<?php endif; ?>
