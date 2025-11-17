<?php
/**
 * ListLeap - Resubmit Rejected Post for Review API
 * Allows sellers to resubmit rejected posts after editing
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Get JSON data
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    $postId = sanitizeNumeric($data['post_id'] ?? $_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Verify ownership and status
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$postId, $userId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        sendError('Post not found', 404);
    }
    
    // Only allow resubmission of rejected posts
    if ($post['listing_status'] !== 'rejected') {
        sendError('Only rejected posts can be resubmitted', 400);
    }
    
    // Validate required fields before resubmission
    $errors = [];
    
    if (empty($post['property_type'])) $errors[] = 'Property type';
    if (empty($post['area']) || $post['area'] < 100) $errors[] = 'Area (min 100 sqft)';
    if (empty($post['address'])) $errors[] = 'Address';
    if (empty($post['title'])) $errors[] = 'Title';
    if (empty($post['description'])) $errors[] = 'Description';
    if (empty($post['price']) || $post['price'] < 10000) $errors[] = 'Price (min CA$10,000)';
    if (empty($post['plan_type'])) $errors[] = 'Pricing plan';
    
    // Check minimum photos
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM post_images WHERE post_id = ?");
    $stmt->execute([$postId]);
    $photoCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    if ($photoCount < 5) {
        $errors[] = 'Minimum 5 photos';
    }
    
    if (!empty($errors)) {
        sendError('Cannot resubmit. Missing or incomplete: ' . implode(', ', $errors), 400);
    }
    
    // Update status to under_review
    $stmt = $pdo->prepare("
        UPDATE post SET 
            listing_status = 'under_review',
            status = 'pending',
            rejection_reason = NULL,
            reviewed_by = NULL,
            reviewed_at = NULL,
            published_at = NOW(),
            updated_at = NOW()
        WHERE post_id = ? AND user_id = ?
    ");
    $stmt->execute([$postId, $userId]);
    
    sendSuccess('Post resubmitted for review successfully', [
        'post_id' => $postId,
        'status' => 'under_review'
    ]);
    
} catch (PDOException $e) {
    logError('Resubmit database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'post_id' => $postId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    logError('Resubmit error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}

