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

$error = "";
$success = "";

// Ensure uploads folder exists
$uploadDir = '../assets/uploads/vehicles/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// --------------------------------------------------------------------------
// HANDLE ADD VEHICLE
// --------------------------------------------------------------------------
if (isset($_POST['add_vehicle'])) {
    $vehicle_name = trim($_POST['vehicle_name']);
    $vehicle_type = $_POST['vehicle_type'];
    $brand = trim($_POST['brand']);
    $model = trim($_POST['model']);
    $plate_number = trim($_POST['plate_number']);
    $price_per_day = floatval($_POST['price_per_day']);
    $status = $_POST['status'];
    $description = trim($_POST['description']);
    
    // Image Upload Logic
    $imageUrl = "https://images.unsplash.com/photo-1533473359331-0135ef1b58bf?auto=format&fit=crop&q=80&w=800";
    if (isset($_FILES['vehicle_image']) && $_FILES['vehicle_image']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['vehicle_image']['tmp_name'];
        $fileName = $_FILES['vehicle_image']['name'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($fileExtension, $allowedExtensions)) {
            $newFileName = 'vehicle_' . time() . '_' . rand(100, 999) . '.' . $fileExtension;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmpPath, $destPath)) {
                $imageUrl = '../assets/uploads/vehicles/' . $newFileName;
            }
        }
    }

    if (!empty($vehicle_name) && !empty($brand) && !empty($plate_number)) {
        $chk = $conn->prepare("SELECT id FROM vehicles WHERE plate_number = ? LIMIT 1");
        $chk->bind_param("s", $plate_number);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = "A vehicle with plate number " . $plate_number . " already exists.";
        } else {
            $chk->close();
            
            $stmt = $conn->prepare("
                INSERT INTO vehicles (vehicle_name, vehicle_type, brand, model, plate_number, price_per_day, image, status, description)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssdsss", $vehicle_name, $vehicle_type, $brand, $model, $plate_number, $price_per_day, $imageUrl, $status, $description);
            if ($stmt->execute()) {
                $success = "Vehicle added to fleet successfully!";
            } else {
                $error = "Failed to add vehicle: " . $conn->error;
            }
            $stmt->close();
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}

// --------------------------------------------------------------------------
// HANDLE EDIT VEHICLE (POST ACTION)
// --------------------------------------------------------------------------
if (isset($_POST['update_vehicle'])) {
    $vehicle_id = intval($_POST['vehicle_id']);
    $vehicle_name = trim($_POST['vehicle_name']);
    $vehicle_type = $_POST['vehicle_type'];
    $brand = trim($_POST['brand']);
    $model = trim($_POST['model']);
    $plate_number = trim($_POST['plate_number']);
    $price_per_day = floatval($_POST['price_per_day']);
    $status = $_POST['status'];
    $description = trim($_POST['description']);
    $existing_image = $_POST['existing_image'];
    
    $imageUrl = $existing_image;
    if (isset($_FILES['vehicle_image']) && $_FILES['vehicle_image']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['vehicle_image']['tmp_name'];
        $fileName = $_FILES['vehicle_image']['name'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($fileExtension, $allowedExtensions)) {
            $newFileName = 'vehicle_' . time() . '_' . rand(100, 999) . '.' . $fileExtension;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmpPath, $destPath)) {
                $imageUrl = '../assets/uploads/vehicles/' . $newFileName;
                
                if (strpos($existing_image, '../assets/uploads/vehicles/') === 0 && file_exists($existing_image)) {
                    unlink($existing_image);
                }
            }
        }
    }

    if (!empty($vehicle_name) && !empty($brand) && !empty($plate_number)) {
        $stmt = $conn->prepare("
            UPDATE vehicles 
            SET vehicle_name = ?, vehicle_type = ?, brand = ?, model = ?, plate_number = ?, price_per_day = ?, image = ?, status = ?, description = ?
            WHERE id = ?
        ");
        $stmt->bind_param("sssssdsssi", $vehicle_name, $vehicle_type, $brand, $model, $plate_number, $price_per_day, $imageUrl, $status, $description, $vehicle_id);
        if ($stmt->execute()) {
            $success = "Vehicle parameters updated successfully.";
        } else {
            $error = "Failed to update vehicle: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = "Please fill in all required fields.";
    }
}

// --------------------------------------------------------------------------
// HANDLE DELETE VEHICLE
// --------------------------------------------------------------------------
if (isset($_POST['delete_vehicle'])) {
    $vehicle_id = intval($_POST['vehicle_id']);
    
    $stmt = $conn->prepare("SELECT image FROM vehicles WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $vehicle_id);
    $stmt->execute();
    $img = $stmt->get_result()->fetch_assoc()['image'] ?? '';
    $stmt->close();
    
    $stmt = $conn->prepare("DELETE FROM vehicles WHERE id = ?");
    $stmt->bind_param("i", $vehicle_id);
    if ($stmt->execute()) {
        sr_log_admin($conn, $_SESSION['user_id'], 'Vehicle deleted', 'Vehicle #' . $vehicle_id);
        $success = "Vehicle removed from database.";
        if (strpos($img, '../assets/uploads/vehicles/') === 0 && file_exists($img)) {
            unlink($img);
        }
    } else {
        $error = "Failed to delete vehicle. (It might have active booking relationships)";
    }
    $stmt->close();
}

// Fetch Edit Vehicle Details if in edit mode
$edit_vehicle = null;
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $stmt = $conn->prepare("SELECT * FROM vehicles WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $edit_vehicle = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Fetch all Vehicles
$vehicles = [];
$search_query = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_param = "%" . $search_query . "%";
    $stmt = $conn->prepare("SELECT * FROM vehicles WHERE vehicle_name LIKE ? OR brand LIKE ? OR plate_number LIKE ? ORDER BY created_at DESC");
    $stmt->bind_param("sss", $search_param, $search_param, $search_param);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $vehicles[] = $row;
    }
    $stmt->close();
} else {
    $res = $conn->query("SELECT * FROM vehicles ORDER BY created_at DESC");
    while ($row = $res->fetch_assoc()) {
        $vehicles[] = $row;
    }
}

// HTML Headers
$page_title = "Manage Vehicles";
$no_nav = true;
$depth = 1;
$active_page = 'vehicles';
include '../includes/header.php';
?>

<div class="dashboard-wrapper">
    
    <!-- SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN PANEL -->
    <main class="main-panel">
        
        <div class="panel-header">
            <div>
                <h2>Manage Vehicles</h2>
                <p>Add new models, edit price rates, or update status of active fleet.</p>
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

        <!-- --------------------------------------------------------------------------
             EDIT VEHICLE PANEL
             -------------------------------------------------------------------------- -->
        <?php if ($edit_vehicle): ?>
            <div class="card-base" style="margin-bottom:24px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">
                    <p style="font-size:16px;font-weight:600;color:var(--white);margin:0;">
                        Edit Vehicle: <?php echo htmlspecialchars($edit_vehicle['vehicle_name']); ?>
                    </p>
                    <a href="manage_vehicles.php" class="btn-secondary" style="padding:6px 12px;font-size:13px;">Cancel Edit</a>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="vehicle_id" value="<?php echo $edit_vehicle['id']; ?>">
                    <input type="hidden" name="existing_image" value="<?php echo htmlspecialchars($edit_vehicle['image']); ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Vehicle Name *</label>
                                <input type="text" name="vehicle_name" value="<?php echo htmlspecialchars($edit_vehicle['vehicle_name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Category *</label>
                                <select name="vehicle_type" required>
                                    <option value="Motorcycles" <?php echo ($edit_vehicle['vehicle_type'] === 'Motorcycles') ? 'selected' : ''; ?>>Motorcycles</option>
                                    <option value="Sedans" <?php echo ($edit_vehicle['vehicle_type'] === 'Sedans') ? 'selected' : ''; ?>>Sedans</option>
                                    <option value="SUVs" <?php echo ($edit_vehicle['vehicle_type'] === 'SUVs') ? 'selected' : ''; ?>>SUVs</option>
                                    <option value="Luxury Cars" <?php echo ($edit_vehicle['vehicle_type'] === 'Luxury Cars') ? 'selected' : ''; ?>>Luxury Cars</option>
                                    <option value="Vans" <?php echo ($edit_vehicle['vehicle_type'] === 'Vans') ? 'selected' : ''; ?>>Vans</option>
                                    <option value="Trucks" <?php echo ($edit_vehicle['vehicle_type'] === 'Trucks') ? 'selected' : ''; ?>>Trucks</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Brand Name *</label>
                                <input type="text" name="brand" value="<?php echo htmlspecialchars($edit_vehicle['brand']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Model *</label>
                                <input type="text" name="model" value="<?php echo htmlspecialchars($edit_vehicle['model']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Plate Number *</label>
                                <input type="text" name="plate_number" value="<?php echo htmlspecialchars($edit_vehicle['plate_number']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Daily Price (KES) *</label>
                                <input type="number" step="0.01" name="price_per_day" value="<?php echo $edit_vehicle['price_per_day']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Availability Status</label>
                                <select name="status" required>
                                    <?php foreach (['available' => 'Available', 'reserved' => 'Reserved', 'booked' => 'Booked', 'picked up' => 'Picked Up', 'returned' => 'Returned', 'maintenance' => 'Under Maintenance', 'overdue' => 'Overdue'] as $sv => $sl): ?>
                                        <option value="<?php echo $sv; ?>" <?php echo ($edit_vehicle['status'] === $sv) ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Replace Picture</label>
                                <input type="file" name="vehicle_image" accept="image/*" style="padding:7px 12px;background:var(--surface-2);">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label>Detailed Description</label>
                                <textarea name="description" rows="3"><?php echo htmlspecialchars($edit_vehicle['description']); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <button type="submit" name="update_vehicle" class="btn-primary" style="margin-top:16px;">Save Vehicle Changes</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- FLEET TOOLBAR & GRID CONTAINER -->
        <div class="card-base">
            
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:16px;margin-bottom:24px;">
                <!-- SEARCH FORM -->
                <form method="GET" style="display:flex;gap:8px;max-width:350px;width:100%;">
                    <input type="text" name="search" placeholder="Search name, brand, plate..." value="<?php echo htmlspecialchars($search_query); ?>" style="flex:1;">
                    <button type="submit" class="btn-secondary" style="padding:10px 16px;">Search</button>
                </form>
                
                <!-- TRIGGER ADD VEHICLE MODAL -->
                <button id="addVehicleBtn" type="button" class="btn-primary">
                    <i class="fa-solid fa-plus" style="margin-right:6px;"></i>Add vehicle
                </button>
            </div>

            <!-- FLEET TABLE -->
            <?php if (empty($vehicles)): ?>
                <div style="text-align:center;padding:48px 0;">
                    <i class="fa-solid fa-car-rear" style="font-size:32px;color:var(--border-light);margin-bottom:16px;display:block;"></i>
                    <p style="color:var(--muted);font-size:14px;margin-bottom:0;">No vehicles match your fleet parameters.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>Thumbnail</th>
                                <th>Vehicle Name</th>
                                <th>Category</th>
                                <th>Plate Number</th>
                                <th>Price/Day</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($vehicles as $v): ?>
                                <tr>
                                    <td>
                                        <img src="<?php echo htmlspecialchars($v['image']); ?>" alt="Vehicle" style="width: 70px; height: 45px; object-fit: cover; border-radius:4px; border: 1px solid var(--border);">
                                    </td>
                                    <td>
                                        <div style="font-weight:600;color:var(--white);font-size:14px;"><?php echo htmlspecialchars($v['vehicle_name']); ?></div>
                                        <div style="font-size:12px;color:var(--muted);"><?php echo htmlspecialchars($v['brand'] . ' • ' . $v['model']); ?></div>
                                    </td>
                                    <td style="font-size:13px;color:var(--muted);"><?php echo htmlspecialchars($v['vehicle_type']); ?></td>
                                    <td style="color:var(--info);font-family:monospace;font-size:13px;"><?php echo htmlspecialchars($v['plate_number']); ?></td>
                                    <td style="font-weight:600;color:var(--white);">KES <?php echo number_format($v['price_per_day'], 0); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo str_replace(' ', '-', strtolower($v['status'])); ?>">
                                            <?php echo htmlspecialchars($v['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;align-items:center;">
                                            <a href="manage_vehicles.php?edit_id=<?php echo $v['id']; ?>" class="btn-secondary" style="padding:6px 12px;font-size:12px;">
                                                Edit
                                            </a>
                                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this vehicle from the database?');" style="margin:0;">
                                                <input type="hidden" name="vehicle_id" value="<?php echo $v['id']; ?>">
                                                <button type="submit" name="delete_vehicle" class="btn-danger">
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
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

<!-- --------------------------------------------------------------------------
     ADD VEHICLE MODAL (CUSTOM - NO BOOTSTRAP DEPENDENCY)
     -------------------------------------------------------------------------- -->
<div class="custom-modal-overlay" id="addVehicleModal">
    <div class="custom-modal">
        <div class="custom-modal-header">
            <h5 class="custom-modal-title">Add Fleet Vehicle</h5>
            <button type="button" class="custom-modal-close" id="closeModalBtn">&times;</button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" id="addVehicleForm">
            <div class="custom-modal-body">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <div class="form-group">
                        <label>Vehicle Name *</label>
                        <input type="text" name="vehicle_name" placeholder="Yamaha XTZ 125" required>
                    </div>
                    <div class="form-group">
                        <label>Category *</label>
                        <select name="vehicle_type" required>
                            <option value="Motorcycles">Motorcycles</option>
                            <option value="Sedans">Sedans</option>
                            <option value="SUVs">SUVs</option>
                            <option value="Luxury Cars">Luxury Cars</option>
                            <option value="Vans">Vans</option>
                            <option value="Trucks">Trucks</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Brand Name *</label>
                        <input type="text" name="brand" placeholder="Yamaha" required>
                    </div>
                    <div class="form-group">
                        <label>Model *</label>
                        <input type="text" name="model" placeholder="XTZ 125" required>
                    </div>
                    <div class="form-group">
                        <label>Plate Number *</label>
                        <input type="text" name="plate_number" placeholder="KMDQ 123A" required>
                    </div>
                    <div class="form-group">
                        <label>Daily Price (KES) *</label>
                        <input type="number" step="0.01" name="price_per_day" placeholder="1500" required>
                    </div>
                    <div class="form-group">
                        <label>Initial Status</label>
                        <select name="status" required>
                            <option value="available">Available</option>
                            <option value="reserved">Reserved</option>
                            <option value="booked">Booked</option>
                            <option value="picked up">Picked Up</option>
                            <option value="returned">Returned</option>
                            <option value="maintenance">Under Maintenance</option>
                            <option value="overdue">Overdue</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Upload Picture</label>
                        <input type="file" name="vehicle_image" accept="image/*" style="padding:7px 12px;background:var(--surface-2);">
                    </div>
                </div>
                <div class="form-group" style="margin-top:16px;">
                    <label>Detailed Description</label>
                    <textarea name="description" rows="3" placeholder="Provide vehicle details..."></textarea>
                </div>
            </div>
            <div class="custom-modal-footer">
                <button type="button" class="btn-secondary" id="cancelModalBtn">Close</button>
                <button type="submit" name="add_vehicle" class="btn-primary">Add Vehicle</button>
            </div>
        </form>
    </div>
</div>

<style>
/* ============================================================
   CUSTOM MODAL STYLES (Integrates with your design system)
   ============================================================ */
.custom-modal-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(10, 10, 10, 0.85);
    backdrop-filter: blur(4px);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.custom-modal-overlay.active {
    display: flex;
    animation: modalFadeIn 0.3s ease;
}

@keyframes modalFadeIn {
    from {
        opacity: 0;
        transform: scale(0.95);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}

.custom-modal {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-card);
    max-width: 720px;
    width: 100%;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 25px 80px rgba(0, 0, 0, 0.6);
}

.custom-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    border-bottom: 1px solid var(--border);
    flex-shrink: 0;
}

.custom-modal-title {
    font-size: 16px;
    font-weight: 600;
    color: var(--white);
    margin: 0;
    font-family: var(--font);
}

.custom-modal-close {
    background: none;
    border: none;
    color: var(--muted);
    font-size: 28px;
    cursor: pointer;
    padding: 0 4px;
    line-height: 1;
    transition: color 0.2s;
    font-family: var(--font);
}

.custom-modal-close:hover {
    color: var(--white);
}

.custom-modal-body {
    padding: 24px;
    overflow-y: auto;
    flex: 1;
}

.custom-modal-body .form-group {
    margin-bottom: 0;
}

.custom-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    padding: 16px 24px;
    border-top: 1px solid var(--border);
    flex-shrink: 0;
}

/* Grid layout for form fields */
.custom-modal-body .grid-2col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

/* Responsive adjustments */
@media (max-width: 640px) {
    .custom-modal-body .grid-2col {
        grid-template-columns: 1fr;
    }
    
    .custom-modal {
        max-height: 95vh;
        margin: 10px;
    }
    
    .custom-modal-header {
        padding: 16px 20px;
    }
    
    .custom-modal-body {
        padding: 16px 20px;
    }
    
    .custom-modal-footer {
        padding: 12px 20px;
        flex-direction: column;
    }
    
    .custom-modal-footer .btn-primary,
    .custom-modal-footer .btn-secondary {
        width: 100%;
        justify-content: center;
    }
}

/* Prevent body scroll when modal is open */
body.modal-open {
    overflow: hidden;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ============================================
    // SIDEBAR TOGGLE
    // ============================================
    const toggleBtn = document.getElementById("sidebarToggle");
    const sidebar = document.querySelector(".sidebar");
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener("click", function(e) {
            e.preventDefault();
            sidebar.classList.toggle("active");
        });
    }

    // ============================================
    // CUSTOM MODAL FUNCTIONALITY
    // ============================================
    const addBtn = document.getElementById('addVehicleBtn');
    const modal = document.getElementById('addVehicleModal');
    const closeBtn = document.getElementById('closeModalBtn');
    const cancelBtn = document.getElementById('cancelModalBtn');
    const form = document.getElementById('addVehicleForm');

    // Debug - check if elements exist
    console.log('Add Vehicle Button:', addBtn);
    console.log('Modal:', modal);

    function openModal() {
        if (modal) {
            modal.classList.add('active');
            document.body.classList.add('modal-open');
        }
    }

    function closeModal() {
        if (modal) {
            modal.classList.remove('active');
            document.body.classList.remove('modal-open');
            if (form) {
                form.reset();
            }
        }
    }

    // Open modal
    if (addBtn) {
        addBtn.addEventListener('click', function(e) {
            e.preventDefault();
            console.log('Opening modal...');
            openModal();
        });
    }

    // Close on X
    if (closeBtn) {
        closeBtn.addEventListener('click', function(e) {
            e.preventDefault();
            closeModal();
        });
    }

    // Close on Cancel
    if (cancelBtn) {
        cancelBtn.addEventListener('click', function(e) {
            e.preventDefault();
            closeModal();
        });
    }

    // Close on backdrop click
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeModal();
            }
        });
    }

    // Close on ESC key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal && modal.classList.contains('active')) {
            closeModal();
        }
    });

    // Form submission handling
    if (form) {
        form.addEventListener('submit', function(e) {
            console.log('Form submitted - will be processed by PHP');
            // Allow normal form submission
        });
    }

    console.log('Manage Vehicles page loaded successfully');
});
</script>

<?php
// Close database connection if needed
$conn->close();
?>