<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit('Unauthorized');
}

if (isset($_GET['user_id'])) {
    $other_user_id = intval($_GET['user_id']);
    $messages = getMessages($_SESSION['user_id'], $other_user_id);
    
    header('Content-Type: application/json');
    echo json_encode($messages);
} else {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'User ID required']);
}
?>