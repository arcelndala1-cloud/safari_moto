<?php
// keepalive.php
// Keepalive endpoint to extend the user's active session.

session_start();

header('Content-Type: application/json');

if (isset($_SESSION['user_id'])) {
    // Touch session variable to update last activity time
    $_SESSION['last_activity'] = time();
    
    echo json_encode([
        'status' => 'success',
        'message' => 'Session extended.'
    ]);
} else {
    http_response_code(401);
    echo json_encode([
        'status' => 'unauthorized',
        'message' => 'No active session found.'
    ]);
}
?>
