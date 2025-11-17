<?php
/**
 * ListLeap - Save Step 5 API
 * Saves selected pricing plan
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    $pdo->beginTransaction();
    
    // Get and validate post_id
    $postId = sanitizeNumeric($_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Verify ownership
    verifyPostOwnership($pdo, $postId, $userId);
    
    // Get and validate plan
    $planType = sanitizeString($_POST['plan_type'] ?? '');
    $allowedPlans = ['upfront', 'flexi', 'completion'];
    
    if (!in_array($planType, $allowedPlans)) {
        sendError('Invalid plan type');
    }
    
    // Update post with selected plan
    $sql = "UPDATE post SET 
            plan_type = ?,
            current_step = 5,
            updated_at = NOW()
            WHERE post_id = ? AND user_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$planType, $postId, $userId]);
    
    // Process add-ons (if tables exist)
    try {
        // Check if addons tables exist
        $stmt = $pdo->query("SHOW TABLES LIKE 'post_addons'");
        $addonsTableExists = $stmt->rowCount() > 0;
        
        if ($addonsTableExists) {
            // First, remove all existing addons for this post
            $stmt = $pdo->prepare("DELETE FROM post_addons WHERE post_id = ?");
            $stmt->execute([$postId]);
            
            // Get selected addons
            $selectedAddons = $_POST['addons'] ?? [];
            
            if (!empty($selectedAddons) && is_array($selectedAddons)) {
                // Get addon details from database
                $placeholders = str_repeat('?,', count($selectedAddons) - 1) . '?';
                $stmt = $pdo->prepare("SELECT addon_id, addon_code, price, applicable_plans 
                                       FROM listing_addons 
                                       WHERE addon_code IN ($placeholders) AND is_active = 1");
                $stmt->execute($selectedAddons);
                $addonsData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Insert selected addons
                $insertStmt = $pdo->prepare(
                    "INSERT INTO post_addons (post_id, addon_id, addon_code, quantity, price_at_purchase, status) 
                     VALUES (?, ?, ?, 1, ?, 'pending')"
                );
                
                foreach ($addonsData as $addon) {
                    // Verify addon is applicable to selected plan
                    $applicablePlans = json_decode($addon['applicable_plans'], true);
                    if (!in_array($planType, $applicablePlans)) {
                        continue; // Skip non-applicable addons
                    }
                    
                    $insertStmt->execute([
                        $postId,
                        $addon['addon_id'],
                        $addon['addon_code'],
                        $addon['price']
                    ]);
                }
            }
        }
    } catch (Exception $e) {
        // Addons tables don't exist yet - continue without saving addons
        error_log("Addons processing skipped: " . $e->getMessage());
    }
    
    $pdo->commit();
    
    sendSuccess('Plan and add-ons saved successfully', [
        'post_id' => $postId,
        'plan_type' => $planType,
        'addons_count' => count($selectedAddons ?? [])
    ]);
    
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logError('Save Step 5 database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'post_id' => $postId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logError('Save Step 5 error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
