<?php
/**
 * Get Offer Details API
 * Returns full offer details for counter offer editing
 */

require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit;
}

// Get user info
$user_info = getSafeUserInfo();
$user_id = $user_info['user_id'];

if (!$user_id) {
    $response['message'] = 'User not logged in.';
    echo json_encode($response);
    exit;
}

$offer_id = isset($_GET['offer_id']) ? intval($_GET['offer_id']) : 0;

if ($offer_id <= 0) {
    $response['message'] = 'Invalid offer ID.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Get full offer details
    $stmt = $pdo->prepare("
        SELECT o.*,
               p.title as property_title,
               p.address as property_address,
               p.price as listing_price
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        WHERE o.offer_id = ?
        AND o.seller_id = ?
    ");
    $stmt->execute([$offer_id, $user_id]);
    $offer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$offer) {
        $response['message'] = 'Offer not found or unauthorized.';
        echo json_encode($response);
        exit;
    }
    
    $response['success'] = true;
    $response['offer'] = $offer;
    
} catch (PDOException $e) {
    error_log("Database error in get_offer_details_api.php: " . $e->getMessage());
    $response['message'] = 'Database error: ' . $e->getMessage();
} catch (Exception $e) {
    error_log("General error in get_offer_details_api.php: " . $e->getMessage());
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>

