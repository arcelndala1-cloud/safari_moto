<?php
session_start();
$vehicle_id = $_GET['id'] ?? null;
if ($vehicle_id) {
    header("Location: vehicle_details.php?id=" . intval($vehicle_id));
} else {
    header("Location: ../index.php");
}
exit();
?>