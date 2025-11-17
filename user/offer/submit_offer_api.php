<?php
/**
 * Submit Offer API - Handle buyer signature and offer submission
 */

header('Content-Type: application/json');
require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

// Get user info
$user_info = getSafeUserInfo();
$user_id = $user_info['user_id'];

if (!$user_id) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['offer_id']) || !isset($input['signature'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

$offer_id = intval($input['offer_id']);
$signature_data = $input['signature'];

try {
    $pdo = getDBConnection();
    
    // Verify user is the buyer
    $stmt = $pdo->prepare("
        SELECT buyer_id, offer_status 
        FROM offers 
        WHERE offer_id = ?
    ");
    $stmt->execute([$offer_id]);
    $offer = $stmt->fetch();
    
    if (!$offer) {
        echo json_encode(['success' => false, 'message' => 'Offer not found']);
        exit;
    }
    
    if ($offer['buyer_id'] != $user_id) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    if ($offer['offer_status'] != 'pending') {
        echo json_encode(['success' => false, 'message' => 'Offer already submitted']);
        exit;
    }
    
    // Save signature image
    $signature_dir = '../../seller_panel/listing/file_upload/signatures/';
    if (!file_exists($signature_dir)) {
        mkdir($signature_dir, 0755, true);
    }
    
    // Convert base64 to image
    $signature_filename = 'signature_' . $offer_id . '_' . time() . '.png';
    $signature_path = $signature_dir . $signature_filename;
    
    // Remove data:image/png;base64, prefix
    $signature_base64 = preg_replace('/^data:image\/\w+;base64,/', '', $signature_data);
    $signature_decoded = base64_decode($signature_base64);
    
    if ($signature_decoded === false) {
        echo json_encode(['success' => false, 'message' => 'Invalid signature data']);
        exit;
    }
    
    file_put_contents($signature_path, $signature_decoded);
    
    // Save relative path for signature
    $relative_signature_path = 'seller_panel/listing/file_upload/signatures/' . $signature_filename;
    
    // Update offer with signature, timestamp, and change status to 'submitted'
    $update_stmt = $pdo->prepare("
        UPDATE offers 
        SET buyer_signature = ?,
            buyer_signed_at = CURRENT_TIMESTAMP,
            offer_status = 'submitted',
            updated_at = CURRENT_TIMESTAMP
        WHERE offer_id = ?
    ");
    $update_stmt->execute([$relative_signature_path, $offer_id]);
    
    // Get full offer details for email
    $stmt = $pdo->prepare("
        SELECT o.*, p.title, p.address, p.price
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        WHERE o.offer_id = ?
    ");
    $stmt->execute([$offer_id]);
    $offer_details = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Send email notification to seller
    try {
        require_once __DIR__ . '/../../app/mailer.php';
        
        // Get seller information
        $stmt = $pdo->prepare("
            SELECT u.user_name, u.email, u.first_name, u.last_name
            FROM user u
            WHERE u.user_id = ?
        ");
        $stmt->execute([$offer_details['seller_id']]);
        $seller = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get buyer information
        $stmt = $pdo->prepare("
            SELECT u.user_name, u.first_name, u.last_name
            FROM user u
            WHERE u.user_id = ?
        ");
        $stmt->execute([$offer_details['buyer_id']]);
        $buyer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($seller && $seller['email'] && $buyer && $offer_details) {
            $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
            if (trim($seller_name) === '') {
                $seller_name = $seller['user_name'];
            }
            
            $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
            if (trim($buyer_name) === '') {
                $buyer_name = $buyer['user_name'];
            }
            
            $property_address = $offer_details['address'] ?? $offer_details['title'];
            $listing_price = number_format($offer_details['price']);
            $offer_amount_formatted = number_format($offer_details['offer_amount']);
            $deposit_formatted = number_format($offer_details['deposit'] ?? 0);
            $possession_date = $offer_details['possession_date'] ?? 'Not specified';
            $expiry_hours = $offer_details['expiry_hours'] ?? 48;
            
            $subject = "New Offer Received - ListLeap";
            $body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #3B82F6;'>New Offer Received!</h2>
                    <p>Hello <strong>{$seller_name}</strong>,</p>
                    <p>You have received a new offer on your property listing.</p>
                    
                    <div style='background: #f3f4f6; padding: 20px; border-radius: 10px; margin: 20px 0;'>
                        <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                        <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                        <p style='margin: 5px 0;'><strong>Listing Price:</strong> \${$listing_price}</p>
                        
                        <h3 style='color: #111827; margin-top: 20px;'>Offer Details</h3>
                        <p style='margin: 5px 0;'><strong>Buyer:</strong> {$buyer_name}</p>
                        <p style='margin: 5px 0;'><strong>Offer Amount:</strong> <span style='color: #10b981; font-size: 18px; font-weight: bold;'>\${$offer_amount_formatted}</span></p>
                        <p style='margin: 5px 0;'><strong>Deposit:</strong> \${$deposit_formatted}</p>
                        <p style='margin: 5px 0;'><strong>Possession Date:</strong> {$possession_date}</p>
                        <p style='margin: 5px 0;'><strong>Expires:</strong> {$expiry_hours} hours</p>
                    </div>
                    
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='http://" . $_SERVER['HTTP_HOST'] . "/user/offer/offers.php' 
                           style='display: inline-block; padding: 14px 32px; background: #3B82F6; color: white; 
                                  text-decoration: none; border-radius: 8px; font-weight: 600;'>
                            View Offer Details
                        </a>
                    </div>
                    
                    <p style='color: #666; font-size: 14px;'>
                        Please review this offer and respond promptly. You can accept, reject, or send a counter-offer.
                    </p>
                    
                    <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
                    <p style='color: #999; font-size: 12px;'>
                        © 2025 ListLeap. All rights reserved.
                    </p>
                </div>
            ";
            
            send_mail($seller['email'], $subject, $body);
            error_log("Offer submitted email sent to seller: " . $seller['email']);
        }
    } catch (Exception $e) {
        // Log email error but don't fail the offer submission
        error_log("Failed to send offer submission email: " . $e->getMessage());
    }
    
    echo json_encode([
        'success' => true, 
        'message' => 'Offer submitted successfully',
        'signature_path' => $signature_filename
    ]);
    
} catch (Exception $e) {
    error_log("Submit offer error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

