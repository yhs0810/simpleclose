<?php
/**
 * Check for legal documents changes API
 * Returns timestamp of last update or file count for comparison
 */

require_once '../env_admin.php';
require_once '../admin_auth.php';

// Admin authentication required
requireAdminAuth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$post_id = filter_input(INPUT_GET, 'post_id', FILTER_VALIDATE_INT);

if (!$post_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid post ID']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Get latest upload_date from legal_papers for this post
    $stmt = $pdo->prepare("
        SELECT 
            MAX(COALESCE(upload_date, created_at)) as last_update,
            COUNT(*) as file_count,
            GROUP_CONCAT(DISTINCT document_type ORDER BY document_type) as document_types
        FROM legal_papers 
        WHERE post_id = ?
    ");
    $stmt->execute([$post_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Also get item attachments count
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as item_attachment_count
        FROM legal_papers 
        WHERE post_id = ? 
        AND document_type IN ('item_attachment_photo', 'item_attachment_receipt')
    ");
    $stmt->execute([$post_id]);
    $item_result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'last_update' => $result['last_update'] ?? null,
        'file_count' => (int)($result['file_count'] ?? 0),
        'item_attachment_count' => (int)($item_result['item_attachment_count'] ?? 0),
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    error_log("Legal docs check error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error checking for changes: ' . $e->getMessage()
    ]);
}

