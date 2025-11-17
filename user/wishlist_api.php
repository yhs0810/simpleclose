<?php
/**
 * Wishlist API
 * 찜목록 추가/제거 API
 */

session_start();
require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please login to use wishlist']);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$post_id = intval($_POST['post_id'] ?? 0);

if ($post_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid post ID']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    if ($action === 'add') {
        // Check if user is trying to add their own post
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = :post_id");
        $stmt->execute([':post_id' => $post_id]);
        $post_owner = $stmt->fetch();
        
        if ($post_owner && $post_owner['user_id'] == $user_id) {
            echo json_encode(['success' => false, 'message' => 'You cannot add your own post to wishlist']);
            exit;
        }
        
        // Add to wishlist
        $stmt = $pdo->prepare("INSERT IGNORE INTO wishlist (user_id, post_id) VALUES (:user_id, :post_id)");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        
        if ($stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Added to wishlist', 'action' => 'added']);
        } else {
            echo json_encode(['success' => true, 'message' => 'Already in wishlist', 'action' => 'already_added']);
        }
        
    } elseif ($action === 'remove') {
        // Remove from wishlist
        $stmt = $pdo->prepare("DELETE FROM wishlist WHERE user_id = :user_id AND post_id = :post_id");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        
        echo json_encode(['success' => true, 'message' => 'Removed from wishlist', 'action' => 'removed']);
        
    } elseif ($action === 'check') {
        // Check if in wishlist
        $stmt = $pdo->prepare("SELECT wishlist_id FROM wishlist WHERE user_id = :user_id AND post_id = :post_id");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        
        $in_wishlist = $stmt->fetch() !== false;
        echo json_encode(['success' => true, 'in_wishlist' => $in_wishlist]);
        
    } elseif ($action === 'toggle') {
        // Toggle wishlist status
        $stmt = $pdo->prepare("SELECT wishlist_id FROM wishlist WHERE user_id = :user_id AND post_id = :post_id");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        
        if ($stmt->fetch() !== false) {
            // Remove from wishlist
            $stmt = $pdo->prepare("DELETE FROM wishlist WHERE user_id = :user_id AND post_id = :post_id");
            $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
            echo json_encode(['success' => true, 'in_wishlist' => false, 'message' => 'Removed from wishlist']);
        } else {
            // Check if user is trying to add their own post
            $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = :post_id");
            $stmt->execute([':post_id' => $post_id]);
            $post_owner = $stmt->fetch();
            
            if ($post_owner && $post_owner['user_id'] == $user_id) {
                echo json_encode(['success' => false, 'message' => 'You cannot add your own post to wishlist']);
                exit;
            }
            
            // Add to wishlist
            $stmt = $pdo->prepare("INSERT INTO wishlist (user_id, post_id) VALUES (:user_id, :post_id)");
            $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
            echo json_encode(['success' => true, 'in_wishlist' => true, 'message' => 'Added to wishlist']);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>
