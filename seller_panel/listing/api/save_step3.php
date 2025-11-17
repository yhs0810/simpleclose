<?php
/**
 * ListLeap - Save Step 3 API
 * Saves pricing information
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Get and validate post_id
    $postId = sanitizeNumeric($_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Verify ownership
    verifyPostOwnership($pdo, $postId, $userId);
    
    // Get and sanitize form data
    $price = sanitizeNumeric($_POST['price'] ?? '');
    $aiEstimatedPrice = sanitizeNumeric($_POST['ai_estimated_price'] ?? '');
    $isDraft = isset($_POST['is_draft']) && $_POST['is_draft'] === '1';
    
    // Monthly expenses (optional)
    $monthlyTaxes = sanitizeNumeric($_POST['monthly_taxes'] ?? '0');
    $monthlyHoa = sanitizeNumeric($_POST['monthly_hoa'] ?? '0');
    $monthlyUtilities = sanitizeNumeric($_POST['monthly_utilities'] ?? '0');
    $monthlyInsurance = sanitizeNumeric($_POST['monthly_insurance'] ?? '0');
    
    // Validate price (if not draft)
    if (!$isDraft) {
        if (!$price || $price < 10000) {
            sendError('Minimum price is CA$10,000');
        }
    }
    
    // Update post
    $sql = "UPDATE post SET 
            price = ?,
            ai_estimated_price = ?,
            monthly_taxes = ?,
            monthly_hoa = ?,
            monthly_utilities = ?,
            monthly_insurance = ?,
            current_step = 3,
            updated_at = NOW()
            WHERE post_id = ? AND user_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $price,
        $aiEstimatedPrice,
        $monthlyTaxes,
        $monthlyHoa,
        $monthlyUtilities,
        $monthlyInsurance,
        $postId,
        $userId
    ]);
    
    sendSuccess('Pricing saved successfully', [
        'post_id' => $postId,
        'price' => $price
    ]);
    
} catch (PDOException $e) {
    logError('Step 3 database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'post_id' => $postId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    logError('Step 3 error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
