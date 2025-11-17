<?php
/**
 * ListLeap - AI Price Estimation API
 * Provides AI-based property price estimation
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
    $jsonData = json_decode($input, true);
    
    // Get post_id
    $postId = sanitizeNumeric($jsonData['post_id'] ?? $_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Get property data from database
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$postId, $userId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        sendError('Post not found', 404);
    }
    
    $area = $post['area'];
    $bedrooms = $post['bedrooms'];
    $bathrooms = $post['bathrooms'];
    $propertyType = $post['property_type'];
    
    // Validate required data
    if (!$area || !$propertyType) {
        sendError('Area and property type are required');
    }
    
    // Simple estimation algorithm (placeholder for real AI)
    // In production, this would call an actual ML model or external API
    $basePrice = $area * 300; // $300 per sqft base
    
    // Adjust for bedrooms/bathrooms
    $basePrice += ($bedrooms * 10000);
    $basePrice += ($bathrooms * 8000);
    
    // Adjust for property type
    $typeMultiplier = [
        'house' => 1.2,
        'condo' => 0.9,
        'townhouse' => 1.0,
        'apartment' => 0.8,
        'other' => 1.0
    ];
    $basePrice *= ($typeMultiplier[$propertyType] ?? 1.0);
    
    // Adjust for age (removed - built_year field no longer exists)
    // Age-based adjustments removed
    
    // Round to nearest 5000
    $estimatedPrice = round($basePrice / 5000) * 5000;
    
    // Add range (±10%)
    $minPrice = round($estimatedPrice * 0.9 / 5000) * 5000;
    $maxPrice = round($estimatedPrice * 1.1 / 5000) * 5000;
    
    // Save to database
    $stmt = $pdo->prepare("UPDATE post SET ai_estimated_price = ? WHERE post_id = ?");
    $stmt->execute([$estimatedPrice, $postId]);
    
    sendSuccess('Estimation complete', [
        'estimated_price' => $estimatedPrice,
        'price_range' => [
            'min' => $minPrice,
            'max' => $maxPrice
        ],
        'confidence' => 'medium',
        'note' => 'This is a preliminary estimate. Actual market value may vary.'
    ]);
    
} catch (Exception $e) {
    logError('AI estimate error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown'
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
