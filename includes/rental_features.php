<?php
if (!function_exists('sr_ensure_feature_tables')) {
    function sr_ensure_feature_tables($conn)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $queries = [
            "CREATE TABLE IF NOT EXISTS notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                role VARCHAR(20) DEFAULT NULL,
                title VARCHAR(160) NOT NULL,
                message TEXT NOT NULL,
                is_read TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (user_id),
                INDEX (role),
                INDEX (is_read)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS email_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                email VARCHAR(160) NOT NULL,
                subject VARCHAR(180) NOT NULL,
                message TEXT NOT NULL,
                status VARCHAR(30) DEFAULT 'Queued',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS extension_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL,
                user_id INT NOT NULL,
                current_return_date DATE NOT NULL,
                requested_return_date DATE NOT NULL,
                reason TEXT NOT NULL,
                status VARCHAR(20) DEFAULT 'Pending',
                admin_reason TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                decided_at DATETIME DEFAULT NULL,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS pickup_records (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL,
                customer_name VARCHAR(120) NOT NULL,
                collector_name VARCHAR(120) NOT NULL,
                id_number VARCHAR(80) NOT NULL,
                pickup_datetime DATETIME NOT NULL,
                vehicle_condition TEXT NOT NULL,
                fuel_level VARCHAR(60) NOT NULL,
                mileage INT NOT NULL,
                confirmed TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS return_records (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL,
                return_datetime DATETIME NOT NULL,
                vehicle_condition TEXT NOT NULL,
                fuel_level VARCHAR(60) NOT NULL,
                mileage INT NOT NULL,
                damage_details TEXT DEFAULT NULL,
                estimated_repair_cost DECIMAL(10,2) DEFAULT 0,
                late_penalty DECIMAL(10,2) DEFAULT 0,
                damage_charge DECIMAL(10,2) DEFAULT 0,
                confirmed TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS damages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL,
                vehicle_id INT NOT NULL,
                user_id INT NOT NULL,
                description TEXT NOT NULL,
                repair_cost DECIMAL(10,2) DEFAULT 0,
                penalty_amount DECIMAL(10,2) DEFAULT 0,
                status VARCHAR(30) DEFAULT 'Recorded',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
                FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS refunds (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL,
                user_id INT NOT NULL,
                original_amount DECIMAL(10,2) NOT NULL,
                penalty_amount DECIMAL(10,2) DEFAULT 0,
                refund_amount DECIMAL(10,2) NOT NULL,
                reason TEXT DEFAULT NULL,
                status VARCHAR(30) DEFAULT 'Pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                processed_at DATETIME DEFAULT NULL,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS admin_action_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                admin_id INT DEFAULT NULL,
                action VARCHAR(160) NOT NULL,
                details TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (admin_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];

        foreach ($queries as $sql) {
            $conn->query($sql);
        }
    }

    function sr_notify($conn, $user_id, $role, $title, $message)
    {
        sr_ensure_feature_tables($conn);
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, role, title, message) VALUES (?, ?, ?, ?)");
        $uid = $user_id ? intval($user_id) : null;
        $stmt->bind_param("isss", $uid, $role, $title, $message);
        $stmt->execute();
        $stmt->close();
    }

    function sr_send_email($conn, $user_id, $email, $subject, $message)
    {
        sr_ensure_feature_tables($conn);
        $status = 'Logged';
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $headers = "From: no-reply@safarimoto.local\r\nContent-Type: text/plain; charset=UTF-8";
            $status = @mail($email, $subject, $message, $headers) ? 'Sent' : 'Logged';
        }
        $stmt = $conn->prepare("INSERT INTO email_notifications (user_id, email, subject, message, status) VALUES (?, ?, ?, ?, ?)");
        $uid = $user_id ? intval($user_id) : null;
        $stmt->bind_param("issss", $uid, $email, $subject, $message, $status);
        $stmt->execute();
        $stmt->close();
    }

    function sr_log_admin($conn, $admin_id, $action, $details = '')
    {
        sr_ensure_feature_tables($conn);
        $stmt = $conn->prepare("INSERT INTO admin_action_logs (admin_id, action, details) VALUES (?, ?, ?)");
        $aid = $admin_id ? intval($admin_id) : null;
        $stmt->bind_param("iss", $aid, $action, $details);
        $stmt->execute();
        $stmt->close();
    }

    function sr_cancellation_penalty($booking)
    {
        $today = date('Y-m-d');
        if (($booking['pickup_date'] ?? '') === $today) {
            return round(floatval($booking['total_price']) * 0.20, 2);
        }
        return 0.00;
    }

    function sr_create_refund($conn, $booking, $reason)
    {
        sr_ensure_feature_tables($conn);
        if (($booking['payment_status'] ?? '') !== 'Paid') {
            return ['penalty' => 0, 'refund' => 0, 'status' => 'Not required'];
        }
        $penalty = sr_cancellation_penalty($booking);
        $original = floatval($booking['total_price']);
        $refund = max(0, $original - $penalty);

        $stmt = $conn->prepare("INSERT INTO refunds (booking_id, user_id, original_amount, penalty_amount, refund_amount, reason, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
        $stmt->bind_param("iiddds", $booking['id'], $booking['user_id'], $original, $penalty, $refund, $reason);
        $stmt->execute();
        $stmt->close();

        return ['penalty' => $penalty, 'refund' => $refund, 'status' => 'Pending'];
    }

    function sr_update_vehicle_status($conn, $vehicle_id)
    {
        $today = date('Y-m-d');
        $status = 'available';

        $stmt = $conn->prepare("SELECT booking_status, pickup_date, return_date FROM bookings WHERE vehicle_id = ? AND booking_status IN ('Approved','Picked Up','Active Rental','Overdue') ORDER BY pickup_date ASC");
        $stmt->bind_param("i", $vehicle_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if ($row['booking_status'] === 'Picked Up' || $row['booking_status'] === 'Active Rental') {
                $status = ($row['return_date'] < $today) ? 'overdue' : 'picked up';
                break;
            }
            if ($row['pickup_date'] <= $today && $row['return_date'] >= $today) {
                $status = 'booked';
                break;
            }
            if ($row['pickup_date'] > $today) {
                $status = 'reserved';
                break;
            }
        }
        $stmt->close();

        $stmt = $conn->prepare("UPDATE vehicles SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $vehicle_id);
        $stmt->execute();
        $stmt->close();
    }

    function sr_booking_progress_steps($booking)
    {
        $status = $booking['booking_status'] ?? 'Pending';
        $payment = $booking['payment_status'] ?? 'Pending';
        $steps = ['Booking Submitted', 'Approved', 'Paid', 'Ready for Pickup', 'Picked Up', 'Active Rental', 'Returned', 'Completed'];
        $active = 0;
        if (in_array($status, ['Approved', 'Picked Up', 'Active Rental', 'Returned', 'Completed', 'Overdue'])) $active = 1;
        if ($payment === 'Paid') $active = max($active, 2);
        if ($status === 'Approved' && $payment === 'Paid') $active = max($active, 3);
        if (in_array($status, ['Picked Up', 'Active Rental', 'Overdue'])) $active = 5;
        if ($status === 'Returned') $active = 6;
        if ($status === 'Completed') $active = 7;
        return [$steps, $active];
    }

    function sr_send_due_reminders($conn)
    {
        sr_ensure_feature_tables($conn);
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $today = date('Y-m-d');
        $sql = "SELECT b.*, u.email, u.username, v.vehicle_name FROM bookings b JOIN users u ON b.user_id=u.id JOIN vehicles v ON b.vehicle_id=v.id WHERE b.booking_status='Approved' AND b.payment_status='Paid' AND b.pickup_date IN (?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $tomorrow, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($b = $res->fetch_assoc()) {
            $kind = ($b['pickup_date'] === $today) ? 'ready for collection today' : 'scheduled for pickup tomorrow';
            $subject = "Safari Moto pickup reminder";
            $message = "Hello {$b['username']}, your {$b['vehicle_name']} booking is {$kind}. Booking #BK-00{$b['id']}.";
            $dup = $conn->prepare("SELECT id FROM email_notifications WHERE user_id=? AND subject=? AND message=? AND DATE(created_at)=CURDATE() LIMIT 1");
            $dup->bind_param("iss", $b['user_id'], $subject, $message);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();
            if (!$exists) {
                sr_send_email($conn, $b['user_id'], $b['email'], $subject, $message);
                sr_notify($conn, $b['user_id'], null, 'Pickup reminder', $message);
            }
        }
        $stmt->close();
    }
}
?>
