<?php
/**
 * Admin Post Review API
 * Approve or reject posts submitted by users
 */

require_once 'env_admin.php';
require_once 'admin_auth.php';

// Require admin authentication
requireAdminAuth();
$admin_info = getAdminUserInfo();

header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get JSON input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

$action = $data['action'] ?? '';
$postId = intval($data['post_id'] ?? 0);

if (!$action || !$postId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Verify post exists and is under review
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ?");
    $stmt->execute([$postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Post not found']);
        exit;
    }
    
    if ($post['listing_status'] !== 'under_review') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Post is not under review']);
        exit;
    }
    
    if ($action === 'approve') {
        // Approve the post - set status to active
        $stmt = $pdo->prepare("
            UPDATE post 
            SET listing_status = 'active',
                status = 'active',
                reviewed_by = ?,
                reviewed_at = NOW(),
                rejection_reason = NULL
            WHERE post_id = ?
        ");
        $stmt->execute([$admin_info['user_id'], $postId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Post approved successfully',
            'post_id' => $postId
        ]);
        
    } elseif ($action === 'reject') {
        $reason = trim($data['reason'] ?? '');
        
        if (!$reason) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Rejection reason is required']);
            exit;
        }
        
        // Reject the post
        $stmt = $pdo->prepare("
            UPDATE post 
            SET listing_status = 'rejected',
                status = 'draft',
                reviewed_by = ?,
                reviewed_at = NOW(),
                rejection_reason = ?
            WHERE post_id = ?
        ");
        $stmt->execute([$admin_info['user_id'], $reason, $postId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Post rejected successfully',
            'post_id' => $postId
        ]);
        
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log("Admin post review error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error occurred']);
}

