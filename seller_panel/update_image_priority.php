<?php
session_start();
require_once '../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_id = intval($_POST['post_id'] ?? 0);
    $image_id = intval($_POST['image_id'] ?? 0);
    $direction = $_POST['direction'] ?? ''; // 'up' or 'down'
    
    if ($post_id <= 0 || $image_id <= 0 || !in_array($direction, ['up', 'down'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        exit();
    }
    
    try {
        $pdo = getDBConnection();
        
        // Check if user owns this post
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ? AND user_id = ?");
        $stmt->execute([$post_id, $_SESSION['user_id']]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Post not found or access denied']);
            exit();
        }
        
        // Get current image order
        $stmt = $pdo->prepare("SELECT image_order FROM post_images WHERE image_id = ? AND post_id = ?");
        $stmt->execute([$image_id, $post_id]);
        $current_order = $stmt->fetchColumn();
        
        if ($current_order === false) {
            echo json_encode(['success' => false, 'message' => 'Image not found']);
            exit();
        }
        
        // Get target order
        if ($direction === 'up') {
            $target_order = $current_order - 1;
        } else {
            $target_order = $current_order + 1;
        }
        
        // Check if target order exists
        $stmt = $pdo->prepare("SELECT image_id FROM post_images WHERE post_id = ? AND image_order = ?");
        $stmt->execute([$post_id, $target_order]);
        $target_image_id = $stmt->fetchColumn();
        
        if ($target_image_id === false) {
            echo json_encode(['success' => false, 'message' => 'Cannot move image']);
            exit();
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Swap orders
            $stmt = $pdo->prepare("UPDATE post_images SET image_order = ? WHERE image_id = ?");
            $stmt->execute([$target_order, $image_id]);
            $stmt->execute([$current_order, $target_image_id]);
            
            // Update main_image in post table (first image becomes main)
            $stmt = $pdo->prepare("SELECT image_path FROM post_images WHERE post_id = ? ORDER BY image_order ASC LIMIT 1");
            $stmt->execute([$post_id]);
            $main_image = $stmt->fetchColumn();
            
            if ($main_image) {
                $stmt = $pdo->prepare("UPDATE post SET main_image = ? WHERE post_id = ?");
                $stmt->execute([$main_image, $post_id]);
            }
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Image priority updated']);
            
        } catch (Exception $e) {
            $pdo->rollback();
            throw $e;
        }
        
    } catch (Exception $e) {
        error_log("Priority update error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>
