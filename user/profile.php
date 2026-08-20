<?php
session_start();
include '../config/db.php';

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
$error = "";
$success = "";

// Handle Profile Details Update
if (isset($_POST['update_details'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    
    if (!empty($username) && !empty($email)) {
        // Check if email is already taken by another user
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
        $check->bind_param("si", $email, $user_id);
        $check->execute();
        $check_res = $check->get_result();
        $check->close();
        
        if ($check_res->num_rows > 0) {
            $error = "This email is already in use by another account.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET username = ?, email = ? WHERE id = ?");
            $stmt->bind_param("ssi", $username, $email, $user_id);
            if ($stmt->execute()) {
                $_SESSION['username'] = $username;
                $_SESSION['fullname'] = $username;
                $success = "Profile details updated successfully.";
            } else {
                $error = "Failed to update profile: " . $conn->error;
            }
            $stmt->close();
        }
    } else {
        $error = "Please fill in all fields.";
    }
}

// Handle Password Change
if (isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (!empty($current_password) && !empty($new_password) && !empty($confirm_password)) {
        // Fetch current password hash
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user_pass = $stmt->get_result()->fetch_assoc()['password'];
        $stmt->close();
        
        if (!password_verify($current_password, $user_pass)) {
            $error = "Incorrect current password.";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match.";
        } elseif (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters long.";
        } else {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed, $user_id);
            if ($stmt->execute()) {
                $success = "Password changed successfully.";
            } else {
                $error = "Failed to change password: " . $conn->error;
            }
            $stmt->close();
        }
    } else {
        $error = "Please fill in all password fields.";
    }
}

// Handle Profile Photo Upload
if (isset($_POST['upload_avatar'])) {
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['avatar']['tmp_name'];
        $fileName = $_FILES['avatar']['name'];
        $fileSize = $_FILES['avatar']['size'];
        $fileType = $_FILES['avatar']['type'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($fileExtension, $allowedExtensions)) {
            if ($fileSize < 2 * 1024 * 1024) { // Max 2MB
                // Create directory if not exists
                $uploadDir = '../assets/uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                // Set unique file name
                $newFileName = 'avatar_' . $user_id . '_' . time() . '.' . $fileExtension;
                $destPath = $uploadDir . $newFileName;
                
                if (move_uploaded_file($fileTmpPath, $destPath)) {
                    // Fetch existing avatar and delete it if exists
                    $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE id = ? LIMIT 1");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $old_pic = $stmt->get_result()->fetch_assoc()['profile_picture'];
                    $stmt->close();
                    
                    if (!empty($old_pic) && file_exists($uploadDir . $old_pic)) {
                        unlink($uploadDir . $old_pic);
                    }
                    
                    // Update database
                    $stmt = $conn->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                    $stmt->bind_param("si", $newFileName, $user_id);
                    if ($stmt->execute()) {
                        $success = "Profile picture updated successfully.";
                    } else {
                        $error = "Failed to update profile picture in database.";
                    }
                    $stmt->close();
                } else {
                    $error = "Failed to move uploaded file.";
                }
            } else {
                $error = "File is too large. Max size is 2MB.";
            }
        } else {
            $error = "Invalid file type. Allowed formats: JPG, JPEG, PNG, WEBP.";
        }
    } else {
        $error = "Error during file upload.";
    }
}

// Fetch current user details
$stmt = $conn->prepare("SELECT username, email, created_at, profile_picture FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

// HTML Headers
$page_title = "My Profile";
$no_nav = true;
$depth = 1;
$active_page = 'profile';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>My Profile</h2>
                <p>Update your credentials, change password, or manage profile pictures.</p>
            </div>
            <div>
                <button class="toggle-sidebar-btn" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            </div>
        </div>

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

        <div class="row g-4">
            
            <!-- LEFT COLUMN: AVATAR WIDGET -->
            <div class="col-lg-4">
                <div class="card-base text-center h-100">
                    <div style="margin-bottom:20px;text-align:left;">
                        <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Identity</p>
                        <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Profile Picture</p>
                    </div>
                    
                    <form method="POST" enctype="multipart/form-data">
                        <div style="position:relative;width:120px;height:120px;margin:0 auto 24px;">
                            <?php 
                            $avatar_path = !empty($profile['profile_picture']) ? '../assets/uploads/profiles/' . $profile['profile_picture'] : '';
                            if (!empty($profile['profile_picture']) && file_exists($avatar_path)): ?>
                                <img src="<?php echo $avatar_path; ?>" id="avatarPreview" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%;border:2px solid var(--border);">
                            <?php else: ?>
                                <div id="avatarPreviewFallback" style="width:100%;height:100%;background:var(--accent);color:var(--black);display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:700;border-radius:50%;">
                                    <?php echo strtoupper(substr($profile['username'], 0, 1)); ?>
                                </div>
                            <?php endif; ?>
                            
                            <label for="avatarInput" style="position:absolute;bottom:0;right:0;background:var(--surface-2);color:var(--white);border:1px solid var(--border);border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:var(--transition-fast);">
                                <i class="fa-solid fa-pen" style="font-size:12px;"></i>
                            </label>
                            <input type="file" id="avatarInput" name="avatar" accept="image/*" style="display: none;" onchange="previewImage(this);">
                        </div>
                        
                        <p style="color:var(--muted);font-size:13px;margin-bottom:16px;">Allowed: JPG, PNG, WEBP (Max 2MB)</p>
                        
                        <button type="submit" name="upload_avatar" id="saveAvatarBtn" class="btn-primary" style="display:none;margin:0 auto;">
                            Save Photo <i class="fa-solid fa-floppy-disk" style="margin-left:6px;"></i>
                        </button>
                    </form>

                    <div style="margin-top:32px;padding-top:24px;border-top:1px solid var(--border);text-align:left;font-size:13px;">
                        <div style="display:flex;justify-content:space-between;margin-bottom:12px;">
                            <span style="color:var(--muted);">Username:</span>
                            <strong style="color:var(--white);"><?php echo htmlspecialchars($profile['username']); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-bottom:12px;">
                            <span style="color:var(--muted);">Email:</span>
                            <strong style="color:var(--white);"><?php echo htmlspecialchars($profile['email']); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;">
                            <span style="color:var(--muted);">Member Since:</span>
                            <strong style="color:var(--white);"><?php echo date('d M Y', strtotime($profile['created_at'])); ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: UPDATE FORMS -->
            <div class="col-lg-8">
                <div style="display:flex;flex-direction:column;gap:24px;">
                    
                    <!-- EDIT DETAILS -->
                    <div class="card-base">
                        <div style="margin-bottom:20px;">
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Settings</p>
                            <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Account Details</p>
                        </div>
                        <form method="POST">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Username</label>
                                        <input type="text" name="username" value="<?php echo htmlspecialchars($profile['username']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Email Address</label>
                                        <input type="email" name="email" value="<?php echo htmlspecialchars($profile['email']); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="update_details" class="btn-primary" style="margin-top:8px;">
                                Save Details
                            </button>
                        </form>
                    </div>

                    <!-- CHANGE PASSWORD -->
                    <div class="card-base">
                        <div style="margin-bottom:20px;">
                            <p style="font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;">Security</p>
                            <p style="font-size:16px;color:var(--white);font-weight:600;margin:0;">Change Password</p>
                        </div>
                        <form method="POST">
                            <div class="form-group">
                                <label>Current Password</label>
                                <input type="password" name="current_password" required>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>New Password</label>
                                        <input type="password" name="new_password" placeholder="Min. 6 chars" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Confirm New Password</label>
                                        <input type="password" name="confirm_password" required>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="change_password" class="btn-primary" style="margin-top:8px;">
                                Change Password
                            </button>
                        </form>
                    </div>

                </div>
            </div>

        </div>

    </main>
</div>

<!-- Image Preview and Toggle save button script -->
<script>
function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('avatarPreview');
            const previewFallback = document.getElementById('avatarPreviewFallback');
            
            if (preview) {
                preview.src = e.target.result;
            } else if (previewFallback) {
                // Replace fallback div with img tag dynamically
                const img = document.createElement('img');
                img.id = 'avatarPreview';
                img.src = e.target.result;
                img.style.width = '100%';
                img.style.height = '100%';
                img.style.objectFit = 'cover';
                img.style.borderRadius = '50%';
                img.style.border = '2px solid var(--border)';
                previewFallback.parentNode.replaceChild(img, previewFallback);
            }
            
            document.getElementById('saveAvatarBtn').style.display = 'flex';
        }
        reader.readAsDataURL(input.files[0]);
    }
}

// Sidebar toggle handler
document.addEventListener("DOMContentLoaded", function() {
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
