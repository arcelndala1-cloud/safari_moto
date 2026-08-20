<?php
session_start();
$page_title = "Frequently Asked Questions";
$no_nav = false;
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5" style="max-width: 800px;">
    <div style="text-align:center;margin-bottom:64px;">
        <h6 style="color:var(--accent);text-transform:uppercase;font-weight:600;letter-spacing:2px;font-size:12px;margin-bottom:12px;">Support Desk</h6>
        <h2 style="font-size:36px;font-weight:700;color:var(--white);margin:0;">Frequently Asked Questions</h2>
        <div style="width:60px;height:3px;background:var(--accent);margin:16px auto 0;"></div>
        <p style="color:var(--muted);font-size:15px;margin-top:24px;">Find answers to the most common questions about renting a vehicle with Safari Moto.</p>
    </div>

    <!-- FAQ ACCORDION -->
    <div class="accordion accordion-flush card-base" id="faqAccordion" style="padding:16px;">
        
        <div class="accordion-item" style="background:transparent;border:none;border-bottom:1px solid var(--border);">
            <h2 class="accordion-header" id="faq-headingOne">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-collapseOne" aria-expanded="false" aria-controls="faq-collapseOne" style="background:transparent;color:var(--white);font-weight:600;box-shadow:none;padding:24px 16px;">
                    1. What are the requirements to rent a vehicle?
                </button>
            </h2>
            <div id="faq-collapseOne" class="accordion-collapse collapse" aria-labelledby="faq-headingOne" data-bs-parent="#faqAccordion">
                <div class="accordion-body" style="color:var(--muted);font-size:14px;padding:0 16px 24px;">
                    To rent a vehicle with Safari Moto, you must:
                    <ul style="margin:12px 0 0;padding-left:24px;line-height:1.6;">
                        <li>Be at least 21 years old (25 years old for luxury vehicles).</li>
                        <li>Possess a valid Kenyan Driving License or an International Driving Permit for foreign nationals.</li>
                        <li>Provide a copy of your National ID or Passport.</li>
                        <li>Submit a refundable security deposit or agree to standard liability parameters.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="accordion-item" style="background:transparent;border:none;border-bottom:1px solid var(--border);">
            <h2 class="accordion-header" id="faq-headingTwo">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-collapseTwo" aria-expanded="false" aria-controls="faq-collapseTwo" style="background:transparent;color:var(--white);font-weight:600;box-shadow:none;padding:24px 16px;">
                    2. How does the booking and payment workflow work?
                </button>
            </h2>
            <div id="faq-collapseTwo" class="accordion-collapse collapse" aria-labelledby="faq-headingTwo" data-bs-parent="#faqAccordion">
                <div class="accordion-body" style="color:var(--muted);font-size:14px;padding:0 16px 24px;">
                    Booking is fully digital:
                    <ol style="margin:12px 0 0;padding-left:24px;line-height:1.6;">
                        <li>Create a free account or login to your dashboard.</li>
                        <li>Explore our fleet, select your pickup/return dates, and submit a booking request.</li>
                        <li>Go to the Payments page from your dashboard and choose M-Pesa, Card, or Cash.</li>
                        <li>Once the transaction is completed (or approved by an admin for cash payments), your booking will be set to Approved.</li>
                        <li>Generate and print your booking receipt and pick up your vehicle!</li>
                    </ol>
                </div>
            </div>
        </div>

        <div class="accordion-item" style="background:transparent;border:none;border-bottom:1px solid var(--border);">
            <h2 class="accordion-header" id="faq-headingThree">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-collapseThree" aria-expanded="false" aria-controls="faq-collapseThree" style="background:transparent;color:var(--white);font-weight:600;box-shadow:none;padding:24px 16px;">
                    3. Do you offer delivery or does the renter pick up the vehicle?
                </button>
            </h2>
            <div id="faq-collapseThree" class="accordion-collapse collapse" aria-labelledby="faq-headingThree" data-bs-parent="#faqAccordion">
                <div class="accordion-body" style="color:var(--muted);font-size:14px;padding:0 16px 24px;line-height:1.6;">
                    Renters can pick up their booked vehicle directly from our main offices in Westlands, Nairobi. However, we also provide home or office delivery services across Nairobi and parts of Kiambu, Machakos, and Kajiado counties at a small convenience fee, which can be selected during checkout or coordinated with our customer support desk.
                </div>
            </div>
        </div>

        <div class="accordion-item" style="background:transparent;border:none;border-bottom:1px solid var(--border);">
            <h2 class="accordion-header" id="faq-headingFour">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-collapseFour" aria-expanded="false" aria-controls="faq-collapseFour" style="background:transparent;color:var(--white);font-weight:600;box-shadow:none;padding:24px 16px;">
                    4. Are the vehicles tracking-enabled and insured?
                </button>
            </h2>
            <div id="faq-collapseFour" class="accordion-collapse collapse" aria-labelledby="faq-headingFour" data-bs-parent="#faqAccordion">
                <div class="accordion-body" style="color:var(--muted);font-size:14px;padding:0 16px 24px;line-height:1.6;">
                    Yes! Every single vehicle in our fleet is fully covered under Comprehensive Commercial Car Hire Insurance. Additionally, all vehicles feature real-time GPS tracking devices linked to our 24/7 security control room. In the event of an emergency or breakdown, roadside assistance will be sent immediately to your location.
                </div>
            </div>
        </div>

        <div class="accordion-item" style="background:transparent;border:none;">
            <h2 class="accordion-header" id="faq-headingFive">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-collapseFive" aria-expanded="false" aria-controls="faq-collapseFive" style="background:transparent;color:var(--white);font-weight:600;box-shadow:none;padding:24px 16px;">
                    5. What is the cancellation policy?
                </button>
            </h2>
            <div id="faq-collapseFive" class="accordion-collapse collapse" aria-labelledby="faq-headingFive" data-bs-parent="#faqAccordion">
                <div class="accordion-body" style="color:var(--muted);font-size:14px;padding:0 16px 24px;">
                    We offer free cancellation for any booking request that has not yet started.
                    <ul style="margin:12px 0 0;padding-left:24px;line-height:1.6;">
                        <li>If a booking is cancelled **at least 24 hours prior** to the pickup date, you will receive a full 100% refund.</li>
                        <li>If cancelled **within 24 hours**, a 10% processing fee is deducted and the remainder is credited to your payments account.</li>
                        <li>Bookings cannot be cancelled once the rental period has commenced.</li>
                    </ul>
                </div>
            </div>
        </div>

    </div>

    <div style="text-align:center;margin-top:48px;">
        <p style="color:var(--muted);font-size:14px;">Still have questions? Reach out to our team on the <a href="contact.php" style="color:var(--accent);text-decoration:none;">Contact Support</a> page or call +254 700 000 000.</p>
    </div>
</div>

<!-- Custom Accordion Chevron Overwrite -->
<style>
.accordion-button::after {
    filter: invert(1);
}
.accordion-button:not(.collapsed) {
    background-color: transparent !important;
    color: var(--accent) !important;
}
</style>

<?php include '../includes/footer.php'; ?>
