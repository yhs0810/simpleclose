<?php
/**
 * Check Condo Document Status API
 * Checks if all required condo documents are uploaded and updates status
 */

session_start();
require_once __DIR__ . '/../../../config/env_loader.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Get POST data
$rawData = file_get_contents('php://input');
$jsonData = json_decode($rawData, true);

$post_id = $jsonData['post_id'] ?? 0;

if (!$post_id) {
    echo json_encode(['success' => false, 'error' => 'Invalid post ID']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Verify post ownership
    $stmt = $pdo->prepare("SELECT user_id, property_type FROM post WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        echo json_encode(['success' => false, 'error' => 'Post not found']);
        exit;
    }
    
    if ((int)$post['user_id'] !== $user_id) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    // Check if it's a condo property
    $is_condo = isset($post['property_type']) && strpos(strtolower($post['property_type']), 'condo') !== false;
    
    if (!$is_condo) {
        echo json_encode(['success' => true, 'all_required_uploaded' => false, 'message' => 'Not a condo property']);
        exit;
    }
    
    // Check if there's an accepted offer
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM offers WHERE post_id = ? AND offer_status = 'accepted'");
    $stmt->execute([$post_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $has_accepted_offer = ($result['cnt'] > 0);
    
    if (!$has_accepted_offer) {
        echo json_encode(['success' => true, 'all_required_uploaded' => false, 'message' => 'No accepted offer yet']);
        exit;
    }
    
    // Get all legal documents for this post
    $stmt = $pdo->prepare("SELECT document_type FROM legal_papers WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $docs = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Required documents
    $required_docs = ['condo_estoppel', 'condo_bylaws', 'condo_financial', 'condo_reserve_fund', 'condo_insurance'];
    
    // Check which documents are uploaded
    $uploaded_docs = array_unique($docs);
    $all_required_uploaded = true;
    
    foreach ($required_docs as $doc_type) {
        if (!in_array($doc_type, $uploaded_docs)) {
            $all_required_uploaded = false;
            break;
        }
    }
    
    // Update post status if all required documents are uploaded
    if ($all_required_uploaded) {
        // Check if closing_status column exists
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'closing_status'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $closingStatusExists = ($result['cnt'] > 0);
        
        if ($closingStatusExists) {
            $stmt = $pdo->prepare("UPDATE post SET closing_status = 'ready_to_close' WHERE post_id = ?");
            $stmt->execute([$post_id]);
        }
    }
    
    echo json_encode([
        'success' => true,
        'all_required_uploaded' => $all_required_uploaded,
        'uploaded_docs' => $uploaded_docs,
        'required_docs' => $required_docs
    ]);
    
} catch (Exception $e) {
    error_log("Error checking condo document status: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Server error']);
}
?>

