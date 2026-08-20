<?php
session_start();
$page_title = "About Us";
$no_nav = false;
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5">
    <div style="text-align:center;margin-bottom:64px;">
        <h6 style="color:var(--accent);text-transform:uppercase;font-weight:600;letter-spacing:2px;font-size:12px;margin-bottom:12px;">Who We Are</h6>
        <h2 style="font-size:36px;font-weight:700;color:var(--white);margin:0;">About Safari Moto Rental</h2>
        <div style="width:60px;height:3px;background:var(--accent);margin:16px auto 0;"></div>
    </div>

    <!-- MISSION & VISION -->
    <div class="row g-5 align-items-center mb-5">
        <div class="col-lg-6">
            <div class="card-base" style="padding:48px;">
                <h3 style="color:var(--white);margin-bottom:24px;font-weight:600;font-size:24px;"><i class="fa-solid fa-rocket" style="color:var(--accent);margin-right:12px;"></i>Our Mission</h3>
                <p style="color:var(--muted);font-size:15px;line-height:1.7;margin-bottom:0;">
                    At Safari Moto, our mission is to redefine vehicle rentals across East Africa. We leverage digital technologies to offer seamless, transparent, and secure booking processes. By maintaining a diverse fleet of fuel-efficient motorcycles, reliable sedans, and high-performance SUVs, we support urban logistics, tourism, and business travel.
                </p>
                <h3 style="color:var(--white);margin:48px 0 24px;font-weight:600;font-size:24px;"><i class="fa-solid fa-eye" style="color:var(--accent);margin-right:12px;"></i>Our Vision</h3>
                <p style="color:var(--muted);font-size:15px;line-height:1.7;margin-bottom:0;">
                    To be the leading, most trusted digital vehicle leasing and rental platform in Kenya, offering unparalleled customer service, transparent financial rates, and environmentally conscious transportation solutions.
                </p>
            </div>
        </div>
        <div class="col-lg-6">
            <div style="border-radius:var(--radius-card);overflow:hidden;border:1px solid var(--border);">
                <img src="../assets/images/bugatti.avif" alt="Safari Moto Team" style="width:100%;min-height:400px;object-fit:cover;display:block;">
            </div>
        </div>
    </div>

    <!-- FEATURES OR MILESTONES -->
    <div class="row g-4 mt-4">
        <div class="col-md-4">
            <div class="card-base text-center" style="padding:32px;">
                <h4 style="color:var(--white);font-weight:600;margin-bottom:16px;font-size:18px;">Reliability</h4>
                <p style="color:var(--muted);font-size:14px;margin-bottom:0;line-height:1.6;">Every motorcycle and car undergoes rigorous multi-point mechanical inspection before it is handed over to clients.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card-base text-center" style="padding:32px;">
                <h4 style="color:var(--white);font-weight:600;margin-bottom:16px;font-size:18px;">Secure Ecosystem</h4>
                <p style="color:var(--muted);font-size:14px;margin-bottom:0;line-height:1.6;">Full automated checking of payments via simulated M-Pesa push prompts, secure card processing, and live ledger accounting.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card-base text-center" style="padding:32px;">
                <h4 style="color:var(--white);font-weight:600;margin-bottom:16px;font-size:18px;">Customer Focus</h4>
                <p style="color:var(--muted);font-size:14px;margin-bottom:0;line-height:1.6;">Enjoy 24/7 dedicated telephone and email customer support with roadside recovery services active nationwide.</p>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
