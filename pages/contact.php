<?php
session_start();
include '../config/db.php';

$success = "";
$error = "";

if (isset($_POST['submit_message'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $message = trim($_POST['message']);

    if (!empty($name) && !empty($email) && !empty($message)) {
        $stmt = $conn->prepare("INSERT INTO support_messages (name, email, message) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sss", $name, $email, $message);
            if ($stmt->execute()) {
                $success = "Your message has been sent successfully. We will get back to you shortly!";
            } else {
                $error = "Failed to send message: " . $conn->error;
            }
            $stmt->close();
        } else {
            $error = "Database query error.";
        }
    } else {
        $error = "Please fill in all fields.";
    }
}

$page_title = "Contact Support";
$no_nav = false;
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5">
    <div style="text-align:center;margin-bottom:64px;">
        <h6 style="color:var(--accent);text-transform:uppercase;font-weight:600;letter-spacing:2px;font-size:12px;margin-bottom:12px;">Support Desk</h6>
        <h2 style="font-size:36px;font-weight:700;color:var(--white);margin:0;">Get in Touch</h2>
        <div style="width:60px;height:3px;background:var(--accent);margin:16px auto 0;"></div>
        <p style="color:var(--muted);font-size:15px;margin-top:24px;">Have questions about our vehicle rental system, rates, or custom packages? Send us a message.</p>
    </div>

    <div class="row g-5 justify-content-center">
        <!-- CONTACT FORM -->
        <div class="col-lg-6">
            <div class="card-base" style="padding:48px;">
                <h4 style="color:var(--white);font-weight:600;font-size:20px;margin-bottom:32px;"><i class="fa-solid fa-paper-plane" style="color:var(--accent);margin-right:12px;"></i>Send Message</h4>
                
                <?php if (!empty($success)): ?>
                    <div class="alert-base alert-success" style="margin-bottom:24px;">
                        <i class="fa-solid fa-circle-check"></i>
                        <?php echo $success; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="alert-base alert-error" style="margin-bottom:24px;">
                        <i class="fa-solid fa-circle-xmark"></i>
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="name" placeholder="Name" required>
                    </div>

                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="email" placeholder="[EMAIL_ADDRESS]" required>
                    </div>

                    <div class="form-group" style="margin-bottom:32px;">
                        <label>Message</label>
                        <textarea name="message" rows="5" placeholder="Write your message here..." required></textarea>
                    </div>

                    <button type="submit" name="submit_message" class="btn-primary" style="width:100%;justify-content:center;padding:14px;">
                        Send Message
                    </button>
                </form>
            </div>
        </div>

        <!-- CONTACT DETAILS -->
        <div class="col-lg-5">
            <div class="card-base" style="padding:48px;height:100%;display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <h4 style="color:var(--white);font-weight:600;font-size:20px;margin-bottom:32px;"><i class="fa-solid fa-circle-info" style="color:var(--accent);margin-right:12px;"></i>Contact Information</h4>
                    
                    <div style="display:flex;gap:20px;align-items:flex-start;margin-bottom:32px;">
                        <div style="font-size:20px;color:var(--accent);"><i class="fa-solid fa-location-dot"></i></div>
                        <div>
                            <h6 style="color:var(--white);font-weight:600;margin:0 0 8px;font-size:15px;">Our Office</h6>
                            <p style="color:var(--muted);font-size:14px;margin:0;">Safari Plaza, 3rd Floor, Westlands, Nairobi, Kenya</p>
                        </div>
                    </div>

                    <div style="display:flex;gap:20px;align-items:flex-start;margin-bottom:32px;">
                        <div style="font-size:20px;color:var(--accent);"><i class="fa-solid fa-phone"></i></div>
                        <div>
                            <h6 style="color:var(--white);font-weight:600;margin:0 0 8px;font-size:15px;">Phone Number</h6>
                            <p style="color:var(--muted);font-size:14px;margin:0;">+254 700 000 000 / +254 711 111 111</p>
                        </div>
                    </div>

                    <div style="display:flex;gap:20px;align-items:flex-start;margin-bottom:32px;">
                        <div style="font-size:20px;color:var(--accent);"><i class="fa-solid fa-envelope"></i></div>
                        <div>
                            <h6 style="color:var(--white);font-weight:600;margin:0 0 8px;font-size:15px;">Email Address</h6>
                            <p style="color:var(--muted);font-size:14px;margin:0;">support@safarimotorental.com</p>
                        </div>
                    </div>

                    <div style="display:flex;gap:20px;align-items:flex-start;">
                        <div style="font-size:20px;color:var(--accent);"><i class="fa-solid fa-clock"></i></div>
                        <div>
                            <h6 style="color:var(--white);font-weight:600;margin:0 0 8px;font-size:15px;">Working Hours</h6>
                            <p style="color:var(--muted);font-size:14px;margin:0 0 4px;">Monday – Saturday: 8:00 AM – 6:00 PM</p>
                            <p style="color:var(--muted);font-size:14px;margin:0;">Sunday: Closed (Online Bookings Available 24/7)</p>
                        </div>
                    </div>
                </div>

                <div style="margin-top:48px;padding-top:32px;border-top:1px solid var(--border);">
                    <h6 style="color:var(--white);font-weight:600;margin:0 0 16px;font-size:15px;">Follow Us</h6>
                    <div style="display:flex;gap:12px;">
                        <a href="#" class="btn-secondary" style="padding:12px;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;"><i class="fa-brands fa-facebook-f"></i></a>
                        <a href="#" class="btn-secondary" style="padding:12px;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;"><i class="fa-brands fa-twitter"></i></a>
                        <a href="#" class="btn-secondary" style="padding:12px;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;"><i class="fa-brands fa-instagram"></i></a>
                        <a href="#" class="btn-secondary" style="padding:12px;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;"><i class="fa-brands fa-linkedin-in"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
