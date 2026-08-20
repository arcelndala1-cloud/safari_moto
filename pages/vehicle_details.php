<?php
session_start();
include '../config/db.php';
include '../includes/rental_features.php';
sr_ensure_feature_tables($conn);

$vehicle_id = $_GET['id'] ?? null;
if (!$vehicle_id) {
    header("Location: ../index.php");
    exit();
}

// Fetch Vehicle details
$stmt = $conn->prepare("SELECT * FROM vehicles WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $vehicle_id);
$stmt->execute();
$vehicle = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$vehicle) {
    die("Vehicle not found.");
}

$error = "";
$success = "";

// Handle Booking Submission
if (isset($_POST['create_booking'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['user_id'];
    $pickup_date = $_POST['pickup_date'];
    $return_date = $_POST['return_date'];
    
    // Calculate Days
    $start = new DateTime($pickup_date);
    $end = new DateTime($return_date);
    $today = new DateTime(date('Y-m-d'));
    
    if ($start < $today) {
        $error = "Pickup date cannot be in the past.";
    } elseif ($end <= $start) {
        $error = "Return date must be after the pickup date.";
    } elseif (!in_array(strtolower($vehicle['status']), ['available', 'reserved'])) {
        $error = "This vehicle is currently unavailable. Please choose another vehicle.";
    } else {
        $interval = $start->diff($end);
        $total_days = $interval->days;
        $total_price = $total_days * $vehicle['price_per_day'];
        
        // Prevent Double Booking Check
        $check_overlap = $conn->prepare("
            SELECT id FROM bookings 
            WHERE vehicle_id = ? 
            AND booking_status IN ('Pending', 'Approved', 'Picked Up', 'Active Rental', 'Overdue')
            AND (
                (pickup_date <= ? AND return_date >= ?) OR
                (pickup_date <= ? AND return_date >= ?) OR
                (pickup_date >= ? AND return_date <= ?)
            )
            LIMIT 1
        ");
        $check_overlap->bind_param("issssss", $vehicle_id, $pickup_date, $pickup_date, $return_date, $return_date, $pickup_date, $return_date);
        $check_overlap->execute();
        $overlap_result = $check_overlap->get_result();
        $check_overlap->close();
        
        if ($overlap_result->num_rows > 0) {
            $error = "This vehicle is already reserved or booked during the selected dates. Please choose another date range.";
        } else {
            // Insert Booking
            $booking_status = "Pending";
            $payment_status = "Pending";
            
            $stmt = $conn->prepare("
                INSERT INTO bookings (user_id, vehicle_id, pickup_date, return_date, total_days, total_price, booking_status, payment_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("iissidss", $user_id, $vehicle_id, $pickup_date, $return_date, $total_days, $total_price, $booking_status, $payment_status);
            
            if ($stmt->execute()) {
                $new_booking_id = $stmt->insert_id;
                $stmtUser = $conn->prepare("SELECT username, email FROM users WHERE id = ? LIMIT 1");
                $stmtUser->bind_param("i", $user_id);
                $stmtUser->execute();
                $booker = $stmtUser->get_result()->fetch_assoc();
                $stmtUser->close();
                sr_notify($conn, $user_id, null, 'Booking submitted', 'Your booking request for ' . $vehicle['vehicle_name'] . ' has been submitted.');
                sr_notify($conn, null, 'admin', 'New booking request', 'Booking #BK-00' . $new_booking_id . ' is waiting for approval.');
                if ($booker) {
                    sr_send_email($conn, $user_id, $booker['email'], 'Safari Moto booking request received', "Hello {$booker['username']}, your booking request #BK-00{$new_booking_id} for {$vehicle['vehicle_name']} has been received and is pending admin approval.");
                }
                sr_update_vehicle_status($conn, $vehicle_id);
                $_SESSION['success_msg'] = "Booking request submitted successfully! Complete your payment next.";
                header("Location: ../user/my_bookings.php");
                exit();
            } else {
                $error = "Failed to submit booking. Please try again.";
            }
            $stmt->close();
        }
    }
}

// Handle Review Submission
if (isset($_POST['submit_review'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['user_id'];
    $rating = intval($_POST['rating']);
    $review_text = trim($_POST['review_text']);
    
    if ($rating >= 1 && $rating <= 5 && !empty($review_text)) {
        $stmt = $conn->prepare("INSERT INTO reviews (user_id, vehicle_id, rating, review_text) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iiis", $user_id, $vehicle_id, $rating, $review_text);
        if ($stmt->execute()) {
            $success = "Thank you! Your review has been posted.";
        } else {
            $error = "Failed to post review: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = "Please fill in all review fields.";
    }
}

// Fetch Reviews for this vehicle
$reviews = [];
$stmt = $conn->prepare("
    SELECT r.*, u.username 
    FROM reviews r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.vehicle_id = ? 
    ORDER BY r.created_at DESC
");
$stmt->bind_param("i", $vehicle_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $reviews[] = $row;
}
$stmt->close();

$page_title = $vehicle['vehicle_name'];
$no_nav = false;
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5">
    
    <!-- BREADCRUMB -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../index.php">Home</a></li>
            <li class="breadcrumb-item"><a href="../index.php#vehicles">Fleet</a></li>
            <li class="breadcrumb-item active text-white" aria-current="page"><?php echo htmlspecialchars($vehicle['vehicle_name']); ?></li>
        </ol>
    </nav>

    <div class="row g-5">
        
        <!-- LEFT PANEL: VEHICLE PICTURE & SPECS -->
        <div class="col-lg-7">
            <div class="glass-card overflow-hidden mb-4">
                <img src="<?php echo htmlspecialchars($vehicle['image']); ?>" alt="<?php echo htmlspecialchars($vehicle['vehicle_name']); ?>" class="w-100 object-fit-cover" style="max-height: 420px;">
            </div>
            
            <div class="glass-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="text-white mb-0"><?php echo htmlspecialchars($vehicle['vehicle_name']); ?></h2>
                    <span class="badge rounded-pill fs-6 <?php echo ($vehicle['status'] === 'available') ? 'bg-success text-white' : 'bg-secondary'; ?>">
                        <?php echo htmlspecialchars($vehicle['status']); ?>
                    </span>
                </div>
                
                <h6 class="text-info text-uppercase mb-3"><?php echo htmlspecialchars($vehicle['vehicle_type']); ?></h6>
                <p class="text-muted"><?php echo htmlspecialchars($vehicle['description']); ?></p>
                
                <hr class="border-secondary my-4">
                
                <h4 class="text-white mb-3">Specifications</h4>
                <div class="row g-3">
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded bg-dark border border-secondary text-center">
                            <span class="text-muted d-block small mb-1">BRAND</span>
                            <strong class="text-white"><?php echo htmlspecialchars($vehicle['brand']); ?></strong>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded bg-dark border border-secondary text-center">
                            <span class="text-muted d-block small mb-1">MODEL</span>
                            <strong class="text-white"><?php echo htmlspecialchars($vehicle['model']); ?></strong>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded bg-dark border border-secondary text-center">
                            <span class="text-muted d-block small mb-1">PLATE NUMBER</span>
                            <strong class="text-info"><?php echo htmlspecialchars($vehicle['plate_number']); ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REVIEWS SECTION -->
            <div class="glass-card p-4">
                <h4 class="text-white mb-4"><i class="fa-solid fa-comments text-info me-2"></i>Customer Reviews</h4>
                
                <?php if (!empty($success)): ?>
                    <div class="alert alert-success border-0 py-2 fs-6 rounded-3" role="alert" style="background: rgba(25,135,84,0.15); color: #198754;">
                        <i class="fa-solid fa-circle-check me-2"></i><?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Review Form -->
                <?php if (isset($_SESSION['user_id'])): ?>
                    <form method="POST" class="mb-4 pb-4 border-bottom border-secondary">
                        <h6 class="text-white mb-2">Write a Review</h6>
                        <div class="mb-3">
                            <label class="form-label">Rating</label>
                            <select class="form-select bg-dark border-secondary text-white" name="rating" required>
                                <option value="5">⭐⭐⭐⭐⭐ (5 - Excellent)</option>
                                <option value="4">⭐⭐⭐⭐ (4 - Very Good)</option>
                                <option value="3">⭐⭐⭐ (3 - Average)</option>
                                <option value="2">⭐⭐ (2 - Poor)</option>
                                <option value="1">⭐ (1 - Terrible)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="review_text" class="form-label">Comments</label>
                            <textarea class="form-control" id="review_text" name="review_text" rows="3" placeholder="Share your experience with this vehicle..." required></textarea>
                        </div>
                        <button type="submit" name="submit_review" class="btn cyan-btn btn-sm">Post Review</button>
                    </form>
                <?php else: ?>
                    <p class="text-muted small">Please <a href="login.php">login</a> to write a review.</p>
                <?php endif; ?>

                <!-- Reviews List -->
                <?php if (empty($reviews)): ?>
                    <p class="text-muted small italic">No reviews have been posted for this vehicle yet.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($reviews as $r): ?>
                            <div class="p-3 rounded bg-dark border border-secondary">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong class="text-white"><i class="fa-solid fa-circle-user text-info me-2"></i><?php echo htmlspecialchars($r['username']); ?></strong>
                                    <span class="text-muted small"><?php echo date('M d, Y', strtotime($r['created_at'])); ?></span>
                                </div>
                                <div class="text-warning mb-2" style="font-size: 13px;">
                                    <?php for ($i=1; $i<=5; $i++): ?>
                                        <i class="fa-<?php echo ($i <= $r['rating']) ? 'solid' : 'regular'; ?> fa-star"></i>
                                    <?php endfor; ?>
                                </div>
                                <p class="text-muted small mb-0">"<?php echo htmlspecialchars($r['review_text']); ?>"</p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- RIGHT PANEL: RENTAL WIDGET & BOOKING FORM -->
        <div class="col-lg-5">
            <div class="glass-card p-4 position-sticky" style="top: 100px;">
                <h4 class="text-white mb-3">Rental Details</h4>
                <div class="d-flex align-items-baseline mb-4">
                    <span class="fs-2 fw-bold text-info me-2">KES <?php echo number_format($vehicle['price_per_day'], 2); ?></span>
                    <span class="text-muted">/ Day</span>
                </div>
                
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger border-0 text-center py-2 fs-6 rounded-3 mb-3" role="alert" style="background: rgba(220,53,69,0.15); color: #dc3545;">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i><?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <form method="POST">
                        <div class="mb-3">
                            <label for="pickup_date" class="form-label">Pickup Date</label>
                            <input type="date" class="form-control" id="pickup_date" name="pickup_date" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="return_date" class="form-label">Return Date</label>
                            <input type="date" class="form-control" id="return_date" name="return_date" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                        </div>

                        <!-- LIVE PRICING CALCULATOR -->
                        <div id="priceCalcCard" class="p-3 rounded bg-dark border border-secondary mb-4" style="display: none;">
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Rental Days:</span>
                                <strong class="text-white" id="calcDays">0 Days</strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Rate/Day:</span>
                                <strong class="text-white">KES <?php echo number_format($vehicle['price_per_day'], 0); ?></strong>
                            </div>
                            <hr class="border-secondary my-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted fw-bold">Total Price:</span>
                                <span class="fs-4 fw-bold text-info" id="calcTotal">KES 0</span>
                            </div>
                        </div>

                        <button type="submit" name="create_booking" class="btn cyan-btn w-100 py-3 text-uppercase">
                            Request Booking <i class="fa-solid fa-circle-check ms-2"></i>
                        </button>
                    </form>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fa-solid fa-lock text-muted fs-1 mb-3"></i>
                        <p class="text-muted">You must log in to submit a rental booking request.</p>
                        <a href="login.php" class="btn cyan-btn w-100 py-3">Login to Book</a>
                    </div>
                <?php endif; ?>
                
                <div class="mt-4 pt-3 border-top border-secondary text-center small text-muted">
                    <p class="mb-1"><i class="fa-solid fa-shield-halved text-info me-2"></i>Secure booking & payments</p>
                    <p class="mb-0"><i class="fa-solid fa-clock text-info me-2"></i>Free cancellation up to 24h prior</p>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- LIVE CALCULATION SCRIPT -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    const pickupInput = document.getElementById("pickup_date");
    const returnInput = document.getElementById("return_date");
    const calcCard = document.getElementById("priceCalcCard");
    const calcDays = document.getElementById("calcDays");
    const calcTotal = document.getElementById("calcTotal");
    const dailyRate = <?php echo floatval($vehicle['price_per_day']); ?>;
    
    function calculatePrice() {
        const pickupVal = pickupInput.value;
        const returnVal = returnInput.value;
        
        if (pickupVal && returnVal) {
            const date1 = new Date(pickupVal);
            const date2 = new Date(returnVal);
            
            // Calculate difference in milliseconds
            const timeDiff = date2.getTime() - date1.getTime();
            
            // Convert to days
            const daysDiff = Math.ceil(timeDiff / (1000 * 3600 * 24));
            
            if (daysDiff > 0) {
                calcDays.textContent = daysDiff + (daysDiff === 1 ? " Day" : " Days");
                calcTotal.textContent = "KES " + (daysDiff * dailyRate).toLocaleString();
                calcCard.style.display = "block";
            } else {
                calcCard.style.display = "none";
            }
        } else {
            calcCard.style.display = "none";
        }
    }
    
    if (pickupInput && returnInput) {
        pickupInput.addEventListener("change", function() {
            // Set min return date to pickup date + 1 day
            if (this.value) {
                const nextDay = new Date(this.value);
                nextDay.setDate(nextDay.getDate() + 1);
                
                const year = nextDay.getFullYear();
                const month = String(nextDay.getMonth() + 1).padStart(2, '0');
                const day = String(nextDay.getDate()).padStart(2, '0');
                
                returnInput.min = `${year}-${month}-${day}`;
            }
            calculatePrice();
        });
        
        returnInput.addEventListener("change", calculatePrice);
    }
});
</script>

<?php include '../includes/footer.php'; ?>
