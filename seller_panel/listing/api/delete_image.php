<?php
/**
 * ListLeap - Delete Image API
 * Deletes a property image
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Get and validate image_id
    $imageId = sanitizeNumeric($_POST['image_id'] ?? '');
    if (!$imageId) {
        sendError('Invalid image ID');
    }
    
    // Get image info and verify ownership
    $stmt = $pdo->prepare("
        SELECT pi.*, p.user_id 
        FROM post_images pi
        JOIN post p ON pi.post_id = p.post_id
        WHERE pi.image_id = ?
    ");
    $stmt->execute([$imageId]);
    $image = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$image) {
        sendError('Image not found', 404);
    }
    
    if ($image['user_id'] != $userId) {
        sendError('Access denied', 403);
    }
    
    // Delete file from filesystem
    $filePath = __DIR__ . '/../../' . $image['image_path'];
    if (file_exists($filePath)) {
        unlink($filePath);
    }
    
    // Delete from database
    $stmt = $pdo->prepare("DELETE FROM post_images WHERE image_id = ?");
    $stmt->execute([$imageId]);
    
    // If this was the main image, update post
    $stmt = $pdo->prepare("UPDATE post SET main_image = NULL WHERE post_id = ? AND main_image = ?");
    $stmt->execute([$image['post_id'], $image['image_path']]);
    
    sendSuccess('Image deleted successfully', [
        'image_id' => $imageId
    ]);
    
} catch (PDOException $e) {
    logError('Delete image database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'image_id' => $imageId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    logError('Delete image error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
