<?php
session_start();
include 'config/db.php';

// Fetch vehicles (filter by type/keyword if provided)
$filter_type    = trim($_GET['type']    ?? 'all');
$filter_keyword = trim($_GET['keyword'] ?? '');

$where_clauses = ["status = 'available'"];
$params        = [];
$types         = '';

if ($filter_type !== 'all' && !empty($filter_type)) {
    $where_clauses[] = "vehicle_type = ?";
    $params[] = $filter_type;
    $types   .= 's';
}
if (!empty($filter_keyword)) {
    $where_clauses[] = "(vehicle_name LIKE ? OR brand LIKE ? OR model LIKE ?)";
    $kw = '%' . $filter_keyword . '%';
    $params[] = $kw; $params[] = $kw; $params[] = $kw;
    $types   .= 'sss';
}

$where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
$sql       = "SELECT * FROM vehicles $where_sql ORDER BY created_at DESC";
$vehicles  = [];

if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) { $vehicles[] = $row; }
    $stmt->close();
} else {
    $result = $conn->query($sql);
    if ($result) { while ($row = $result->fetch_assoc()) { $vehicles[] = $row; } }
}

// Fetch reviews
$testimonials = [];
$res = $conn->query("SELECT r.*, u.username, v.vehicle_name FROM reviews r JOIN users u ON r.user_id=u.id JOIN vehicles v ON r.vehicle_id=v.id ORDER BY r.created_at DESC LIMIT 6");
if ($res) { while ($row = $res->fetch_assoc()) { $testimonials[] = $row; } }

// Counts for stats bar
$res = $conn->query("SELECT COUNT(*) as c FROM vehicles"); $total_vehicles = $res->fetch_assoc()['c'] ?? 0;
$res = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='user'"); $total_users = $res->fetch_assoc()['c'] ?? 0;
$res = $conn->query("SELECT COUNT(*) as c FROM bookings WHERE booking_status='Completed'"); $total_completed = $res->fetch_assoc()['c'] ?? 0;

$page_title = 'Vehicle Rental in Kenya — Safari Moto';
$depth      = 0;
include 'includes/header.php';
?>

<!-- HERO -->
<section class="hero-section">
    <div style="max-width:1200px;margin:0 auto;">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <p class="hero-eyebrow">Vehicle Rental — Nairobi &amp; beyond</p>
                <h1 class="hero-title">
                    Rent a vehicle.<br>Get moving.
                </h1>
                <p class="hero-subtitle">
                    Choose from motorcycles, sedans, SUVs, vans, and luxury cars.
                    Book online, pick up the same day.
                </p>
                <div class="hero-cta-group">
                    <a href="#vehicles" class="btn-primary" style="padding:12px 24px;font-size:15px;">
                        Browse fleet <i class="fa-solid fa-arrow-down ms-1"></i>
                    </a>
                    <?php if (!isset($_SESSION['user_id'])): ?>
                    <a href="pages/register.php" class="btn-secondary" style="padding:12px 24px;font-size:15px;">
                        Create account
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <!-- Quick search card -->
                <div class="card-base">
                    <p style="font-size:13px;font-weight:600;color:var(--white);margin-bottom:16px;">Quick search</p>
                    <form method="GET" action="#vehicles">
                        <div class="form-group">
                            <label for="type">Category</label>
                            <select id="type" name="type">
                                <option value="all" <?php echo ($filter_type === 'all') ? 'selected' : ''; ?>>All categories</option>
                                <?php foreach (['Motorcycles','Sedans','SUVs','Luxury Cars','Vans','Trucks'] as $t): ?>
                                <option value="<?php echo $t; ?>" <?php echo ($filter_type === $t) ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="keyword">Search</label>
                            <input type="text" id="keyword" name="keyword"
                                   placeholder="e.g. Toyota, Honda, Prado"
                                   value="<?php echo htmlspecialchars($filter_keyword); ?>">
                        </div>
                        <button type="submit" class="btn-primary" style="width:100%;padding:10px 20px;margin-top:8px;">
                            Search vehicles
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- STATS BAR -->
<section style="background-color:var(--surface);border-bottom:1px solid var(--border);padding:32px 48px;">
    <div style="max-width:1200px;margin:0 auto;">
        <div class="row text-center g-4">
            <div class="col-6 col-md-3">
                <p style="font-size:28px;font-weight:700;color:var(--white);margin-bottom:4px;"><?php echo $total_vehicles; ?>+</p>
                <p style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin:0;">Vehicles</p>
            </div>
            <div class="col-6 col-md-3">
                <p style="font-size:28px;font-weight:700;color:var(--white);margin-bottom:4px;"><?php echo $total_users; ?>+</p>
                <p style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin:0;">Registered users</p>
            </div>
            <div class="col-6 col-md-3">
                <p style="font-size:28px;font-weight:700;color:var(--white);margin-bottom:4px;"><?php echo $total_completed; ?>+</p>
                <p style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin:0;">Rentals completed</p>
            </div>
            <div class="col-6 col-md-3">
                <p style="font-size:28px;font-weight:700;color:var(--white);margin-bottom:4px;">24/7</p>
                <p style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin:0;">Support available</p>
            </div>
        </div>
    </div>
</section>

<!-- FLEET SECTION -->
<section id="vehicles" class="page-section" style="padding:64px 48px;">
    <div style="max-width:1200px;margin:0 auto;">

        <div class="section-header">
            <p class="section-label">Our Fleet</p>
            <h2 class="section-title">Available vehicles</h2>
            <p class="section-desc">Every vehicle is inspected before your rental. What you see is what you get.</p>
        </div>

        <!-- Category filter tabs -->
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:32px;">
            <?php
            $cats = ['all' => 'All', 'Motorcycles' => 'Motorcycles', 'Sedans' => 'Sedans',
                     'SUVs' => 'SUVs', 'Luxury Cars' => 'Luxury', 'Vans' => 'Vans', 'Trucks' => 'Trucks'];
            foreach ($cats as $val => $label):
                $active_tab = ($filter_type === $val) ? 'var(--accent)' : 'var(--border)';
                $active_col = ($filter_type === $val) ? 'var(--white)' : 'var(--muted)';
            ?>
            <a href="?type=<?php echo urlencode($val); ?>#vehicles"
               style="padding:7px 16px;border:1px solid <?php echo $active_tab; ?>;border-radius:4px;font-size:13px;font-weight:500;color:<?php echo $active_col; ?>;text-decoration:none;background:<?php echo ($filter_type === $val) ? 'rgba(249,115,22,0.1)' : 'transparent'; ?>;transition:border-color 150ms;">
                <?php echo $label; ?>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($vehicles)): ?>
            <div style="text-align:center;padding:80px 0;border:1px solid var(--border);border-radius:8px;">
                <i class="fa-solid fa-car-rear" style="font-size:40px;color:var(--border-light);display:block;margin-bottom:20px;"></i>
                <p style="color:var(--muted);font-size:15px;margin-bottom:16px;">No vehicles match your search.</p>
                <a href="index.php#vehicles" class="btn-secondary" style="padding:9px 18px;">Clear filter</a>
            </div>
        <?php else: ?>
        <div class="row g-3">
            <?php foreach ($vehicles as $v):
                $img_src = !empty($v['image']) ? (filter_var($v['image'], FILTER_VALIDATE_URL) ? $v['image'] : 'assets/uploads/' . $v['image']) : 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?w=600&auto=format&fit=crop&q=80';
                $dot_color = $v['status'] === 'available' ? 'var(--success)' : ($v['status'] === 'rented' ? 'var(--info)' : 'var(--warning)');
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="vehicle-card">
                    <div class="vehicle-img-wrap">
                        <img src="<?php echo htmlspecialchars($img_src); ?>"
                             alt="<?php echo htmlspecialchars($v['vehicle_name']); ?>"
                             onerror="this.src='https://images.unsplash.com/photo-1503376780353-7e6692767b70?w=600&auto=format&fit=crop&q=80'">
                        <span class="vehicle-type-tag"><?php echo htmlspecialchars($v['vehicle_type']); ?></span>
                        <div class="vehicle-status-dot" style="background:rgba(10,10,10,0.8);padding:4px 10px;border-radius:4px;border:1px solid var(--border);">
                            <span class="dot" style="background:<?php echo $dot_color; ?>;"></span>
                            <span style="font-size:11px;color:var(--white);font-weight:500;text-transform:capitalize;"><?php echo $v['status']; ?></span>
                        </div>
                    </div>
                    <div class="vehicle-card-body">
                        <p class="vehicle-card-title"><?php echo htmlspecialchars($v['vehicle_name']); ?></p>
                        <p class="vehicle-card-brand"><?php echo htmlspecialchars($v['brand'] . ' · ' . $v['model']); ?></p>

                        <div class="vehicle-card-meta">
                            <span><i class="fa-solid fa-tag"></i> <?php echo htmlspecialchars($v['vehicle_type']); ?></span>
                            <span><i class="fa-solid fa-id-card"></i> <?php echo htmlspecialchars($v['plate_number']); ?></span>
                        </div>

                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <div class="vehicle-price">
                                KES <?php echo number_format($v['price_per_day'], 0); ?>
                                <span>/ day</span>
                            </div>
                            <?php if ($v['status'] === 'available'): ?>
                                <a href="pages/vehicle_details.php?id=<?php echo $v['id']; ?>" class="btn-primary" style="padding:8px 16px;font-size:13px;">
                                    Book now
                                </a>
                            <?php else: ?>
                                <span class="badge-status badge-rented">Unavailable</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- WHY US -->
<section class="page-section" style="padding:64px 48px;background-color:var(--surface);">
    <div style="max-width:1200px;margin:0 auto;">
        <div class="section-header">
            <p class="section-label">Why Safari Moto</p>
            <h2 class="section-title">Straightforward rental</h2>
            <p class="section-desc">No hidden fees, no long queues, no surprises. Here's how it works.</p>
        </div>
        <div class="row g-3">
            <div class="col-md-6 col-lg-3">
                <div class="feature-item">
                    <div class="feature-icon"><i class="fa-solid fa-magnifying-glass"></i></div>
                    <p class="feature-title">Pick a vehicle</p>
                    <p class="feature-desc">Browse the fleet, filter by category, and choose what fits your trip.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-item">
                    <div class="feature-icon"><i class="fa-solid fa-calendar-days"></i></div>
                    <p class="feature-title">Select your dates</p>
                    <p class="feature-desc">Set pickup and return dates. The total price is calculated upfront.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-item">
                    <div class="feature-icon"><i class="fa-solid fa-money-bill-wave"></i></div>
                    <p class="feature-title">Pay your way</p>
                    <p class="feature-desc">M-Pesa, card, or cash on pickup. No deposit traps.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-item">
                    <div class="feature-icon"><i class="fa-solid fa-key"></i></div>
                    <p class="feature-title">Pick up and go</p>
                    <p class="feature-desc">Get approved, collect your vehicle, and hit the road.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- REVIEWS -->
<?php if (!empty($testimonials)): ?>
<section class="page-section" style="padding:64px 48px;">
    <div style="max-width:1200px;margin:0 auto;">
        <div class="section-header">
            <p class="section-label">Reviews</p>
            <h2 class="section-title">What customers say</h2>
        </div>
        <div class="row g-3">
            <?php foreach ($testimonials as $t): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card-base" style="height:100%;">
                    <!-- Stars -->
                    <div style="margin-bottom:12px;">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fa-solid fa-star" style="color:<?php echo $i <= $t['rating'] ? 'var(--accent)' : 'var(--border-light)'; ?>;font-size:13px;"></i>
                        <?php endfor; ?>
                    </div>
                    <p style="font-size:14px;color:var(--muted);line-height:1.7;margin-bottom:16px;">
                        "<?php echo htmlspecialchars($t['review_text']); ?>"
                    </p>
                    <div style="border-top:1px solid var(--border);padding-top:14px;display:flex;justify-content:space-between;align-items:center;">
                        <div>
                            <p style="font-size:13px;font-weight:600;color:var(--white);margin:0;"><?php echo htmlspecialchars($t['username']); ?></p>
                            <p style="font-size:12px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($t['vehicle_name']); ?></p>
                        </div>
                        <span style="font-size:11px;color:var(--muted-light);"><?php echo date('M Y', strtotime($t['created_at'])); ?></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- CTA BANNER -->
<section style="padding:64px 48px;background-color:var(--surface);border-top:1px solid var(--border);">
    <div style="max-width:700px;margin:0 auto;text-align:center;">
        <p class="section-label">Ready?</p>
        <h2 class="section-title" style="margin-bottom:12px;">Find your vehicle today</h2>
        <p style="color:var(--muted);font-size:15px;margin-bottom:32px;">
            Create an account in under a minute and book your first rental.
        </p>
        <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="<?php echo ($_SESSION['role'] === 'admin') ? 'admin/dashboard.php' : 'user/dashboard.php'; ?>" class="btn-primary" style="padding:12px 28px;font-size:15px;">Go to dashboard</a>
            <?php else: ?>
                <a href="pages/register.php" class="btn-primary" style="padding:12px 28px;font-size:15px;">Create account</a>
                <a href="pages/login.php" class="btn-secondary" style="padding:12px 28px;font-size:15px;">Sign in</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>