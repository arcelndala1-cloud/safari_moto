<?php
session_start();
$page_title = "Terms of Service & Rental Agreement";
$no_nav = false;
$depth = 1;
include '../includes/header.php';
?>

<div class="container py-5" style="max-width: 900px;">
    <div class="text-center mb-5">
        <h6 class="text-info text-uppercase fw-semibold" style="letter-spacing: 2px;">Legal Documents</h6>
        <h2 class="h1 fw-bold text-white">Terms of Service & Rental Agreement</h2>
        <div class="mx-auto mt-2" style="width: 60px; height: 3px; background: var(--primary-cyan);"></div>
    </div>

    <div class="glass-card p-4 p-md-5 text-muted small" style="line-height: 1.8;">
        
        <h4 class="text-white mb-3">1. Definitions and Parties</h4>
        <p>
            This agreement is entered into between **Safari Moto Rental System** (hereinafter referred to as the "Company/Owner") and the registered user booking a vehicle (hereinafter referred to as the "Customer/Renter"). By using our system, creating an account, or submitting a booking request, the Customer agrees to all terms set forth herein.
        </p>

        <h4 class="text-white mt-4 mb-3">2. Vehicle Condition and Maintenance</h4>
        <p>
            The Company guarantees that every vehicle undergoes a rigid pre-rental inspection. The vehicle is delivered to the Customer in a clean, road-worthy condition with a full tank of fuel (or matching parameter). The Customer agrees to return the vehicle in the same condition at the designated date and time.
        </p>

        <h4 class="text-white mt-4 mb-3">3. Fuel Policy</h4>
        <p>
            All vehicles are rented with a full tank of fuel or an recorded level. The Customer is expected to return the vehicle with the exact same fuel level. If returned with less fuel, the Customer will be charged for the difference at current local market rates plus a refueling administrative fee of KES 500.
        </p>

        <h4 class="text-white mt-4 mb-3">4. Security Deposit and Financial Liability</h4>
        <p>
            Depending on the vehicle category (e.g. SUVs, Luxury Cars, Trucks), a security deposit may be required before picking up the keys. 
            The Customer is fully liable for:
        </p>
        <ul>
            <li>Any traffic violations, parking tickets, or fines accumulated during the rental duration.</li>
            <li>Damage caused to tires, rims, windows, or interiors not covered under standard insurance.</li>
            <li>Mechanical damage arising from incorrect fuel usage, negligent driving, or overloading.</li>
        </ul>

        <h4 class="text-white mt-4 mb-3">5. Late Returns and Fees</h4>
        <p>
            Vehicles must be returned before or at the exact return date and time specified in the booking receipt. A grace period of 59 minutes is granted. Returns exceeding the grace period are subject to late return fees calculated as:
            <br>
            <strong>Overtime Fee:</strong> KES 500 per hour, up to the full daily rate if late by more than 3 hours.
        </p>

        <h4 class="text-white mt-4 mb-3">6. Restricted Uses and Prohibited Actions</h4>
        <p>
            The vehicle shall NOT be driven or used:
        </p>
        <ol>
            <li>By any person not registered as an authorized driver in the booking files.</li>
            <li>Under the influence of alcohol, drugs, or illegal substances.</li>
            <li>To propel or tow any other vehicle or trailer without explicit written permission.</li>
            <li>For racing, speed tests, or commercial goods transport violating local zoning laws.</li>
            <li>Outside the geographical borders of the Republic of Kenya.</li>
        </ol>

        <h4 class="text-white mt-4 mb-3">7. GPS Tracking and Right to Recover</h4>
        <p>
            The Company installs real-time GPS tracking systems in all vehicles. In the event of a breach of this agreement, failure to pay, suspected theft, or driving into prohibited borders (e.g., border crossing warnings), the Company reserves the immediate, unilateral right to disable the vehicle ignition remotely and recover the vehicle without prior notice at the Customer's expense.
        </p>

        <div class="p-3 rounded bg-dark border border-secondary mt-5 text-center">
            <p class="mb-0 text-white fw-bold">If you have questions regarding this agreement, please contact legal@safarimotorental.com</p>
        </div>

    </div>
</div>
<?php include '../includes/footer.php'; ?>
