<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $product_id = intval($_POST['product_id']);
    $action = $_POST['action'];
    
    try {
        if ($action == 'click') {
            // Track product view
            $stmt = $pdo->prepare("UPDATE products SET clicks_count = clicks_count + 1 WHERE id = ?");
            $stmt->execute([$product_id]);
            
            // Record individual view if user is logged in
            if (isset($_SESSION['user_id'])) {
                $stmt = $pdo->prepare("INSERT INTO product_views (product_id, user_id) VALUES (?, ?)");
                $stmt->execute([$product_id, $_SESSION['user_id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO product_views (product_id, ip_address) VALUES (?, ?)");
                $stmt->execute([$product_id, $_SERVER['REMOTE_ADDR']]);
            }
            
        } elseif ($action == 'like' && isset($_SESSION['user_id'])) {
            // Check if already liked
            $stmt = $pdo->prepare("SELECT id FROM product_likes WHERE product_id = ? AND user_id = ?");
            $stmt->execute([$product_id, $_SESSION['user_id']]);
            
            if ($stmt->rowCount() == 0) {
                // Add like
                $stmt = $pdo->prepare("INSERT INTO product_likes (product_id, user_id) VALUES (?, ?)");
                $stmt->execute([$product_id, $_SESSION['user_id']]);
                
                // Update product likes count
                $stmt = $pdo->prepare("UPDATE products SET likes_count = likes_count + 1 WHERE id = ?");
                $stmt->execute([$product_id]);
                
                echo json_encode(['success' => true, 'message' => 'Product liked!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Already liked this product']);
            }
            exit();
        }
        
        echo json_encode(['success' => true]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
}
?>