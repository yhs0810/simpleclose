<?php
/**
 * Seller Action API
 * Handles seller's responses to offers: accept, decline, counter
 */

require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

// Get input
$input = json_decode(file_get_contents('php://input'), true);
$offer_id = isset($input['offer_id']) ? intval($input['offer_id']) : 0;
$action = $input['action'] ?? ''; // 'accept', 'decline', 'counter'
$message = $input['message'] ?? '';
$counter_amount = isset($input['counter_amount']) ? floatval($input['counter_amount']) : 0;

if ($offer_id <= 0 || !in_array($action, ['accept', 'decline', 'counter'])) {
    $response['message'] = 'Invalid offer ID or action.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Verify the user is the seller of this offer
    $stmt = $pdo->prepare("
        SELECT o.seller_id, o.offer_status, o.buyer_id, p.title as property_title
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        WHERE o.offer_id = ?
    ");
    $stmt->execute([$offer_id]);
    $offer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$offer) {
        $response['message'] = 'Offer not found.';
        echo json_encode($response);
        exit;
    }
    
    if ($offer['seller_id'] != $user_id) {
        $response['message'] = 'You are not authorized to respond to this offer.';
        echo json_encode($response);
        exit;
    }
    
    if (!in_array($offer['offer_status'], ['pending', 'submitted'])) {
        $response['message'] = 'This offer has already been processed.';
        echo json_encode($response);
        exit;
    }
    
    // Process action
    if ($action === 'accept') {
        // Get signature data
        $signature = $input['signature'] ?? '';
        
        if (empty($signature)) {
            $response['message'] = 'Signature is required to accept the offer.';
            echo json_encode($response);
            exit;
        }
        
        // Decode Base64 signature
        $signature_data = $signature;
        if (strpos($signature_data, 'data:image/png;base64,') === 0) {
            $signature_data = str_replace('data:image/png;base64,', '', $signature_data);
        }
        $signature_decoded = base64_decode($signature_data);
        
        if ($signature_decoded === false) {
            $response['message'] = 'Invalid signature data.';
            echo json_encode($response);
            exit;
        }
        
        // Save signature image (same as buyer signature)
        $signature_dir = __DIR__ . '/../../seller_panel/listing/file_upload/signatures/';
        
        // Create directory if it doesn't exist
        if (!file_exists($signature_dir)) {
            if (!mkdir($signature_dir, 0755, true)) {
                $response['message'] = 'Failed to create signature directory.';
                error_log('Failed to create directory: ' . $signature_dir);
                echo json_encode($response);
                exit;
            }
        }
        
        $signature_filename = 'seller_sig_' . $offer_id . '_' . time() . '.png';
        $signature_path = $signature_dir . $signature_filename;
        
        // Save relative path for database (same format as buyer signature)
        $signature_relative_path = 'seller_panel/listing/file_upload/signatures/' . $signature_filename;
        
        // Log for debugging
        error_log('Seller signature - Dir: ' . $signature_dir);
        error_log('Seller signature - Path: ' . $signature_path);
        error_log('Seller signature - Relative: ' . $signature_relative_path);
        
        // Save signature file
        $bytes_written = file_put_contents($signature_path, $signature_decoded);
        if ($bytes_written === false || $bytes_written === 0) {
            $response['message'] = 'Failed to save signature image. Path: ' . $signature_path;
            error_log('Failed to write signature file: ' . $signature_path);
            echo json_encode($response);
            exit;
        }
        
        // Verify file exists
        if (!file_exists($signature_path)) {
            $response['message'] = 'Signature file was not created.';
            error_log('Signature file does not exist after writing: ' . $signature_path);
            echo json_encode($response);
            exit;
        }
        
        error_log('Signature saved successfully: ' . $signature_path . ' (' . $bytes_written . ' bytes)');
        
        // Try to update offer with acceptance and signature
        try {
            $stmt = $pdo->prepare("
                UPDATE offers 
                SET offer_status = 'accepted',
                    seller_signature = ?,
                    seller_signed_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE offer_id = ?
            ");
            $stmt->execute([$signature_relative_path, $offer_id]);
            
            // Check if update was successful
            if ($stmt->rowCount() === 0) {
                $response['message'] = 'Failed to update offer. Offer ID: ' . $offer_id;
                error_log('No rows updated for offer_id: ' . $offer_id);
                echo json_encode($response);
                exit;
            }
            
            error_log('Offer updated successfully. Offer ID: ' . $offer_id . ', Signature: ' . $signature_relative_path);
        } catch (PDOException $e) {
            $response['message'] = 'Database error: ' . $e->getMessage();
            error_log('Database error updating offer: ' . $e->getMessage());
            echo json_encode($response);
            exit;
        }
        
        // Send email notification to buyer
        try {
            require_once __DIR__ . '/../../app/mailer.php';
            
            // Get buyer information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.email, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$offer['buyer_id']]);
            $buyer = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get seller information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get full offer details
            $stmt = $pdo->prepare("
                SELECT o.*, p.title, p.address, p.price
                FROM offers o
                JOIN post p ON o.post_id = p.post_id
                WHERE o.offer_id = ?
            ");
            $stmt->execute([$offer_id]);
            $offer_details = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $offer_details) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $offer_details['address'] ?? $offer_details['title'];
                $offer_amount_formatted = number_format($offer_details['offer_amount']);
                
                $subject = "Offer Accepted - ListLeap";
                $body = "
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                        <h2 style='color: #10b981;'>🎉 Congratulations! Your Offer Was Accepted!</h2>
                        <p>Hello <strong>{$buyer_name}</strong>,</p>
                        <p>Great news! The seller has accepted your offer on the property.</p>
                        
                        <div style='background: #f0fdf4; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #10b981;'>
                            <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                            <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                            
                            <h3 style='color: #111827; margin-top: 20px;'>Accepted Offer</h3>
                            <p style='margin: 5px 0;'><strong>Seller:</strong> {$seller_name}</p>
                            <p style='margin: 5px 0;'><strong>Offer Amount:</strong> <span style='color: #10b981; font-size: 18px; font-weight: bold;'>\${$offer_amount_formatted}</span></p>
                            <p style='margin: 5px 0;'><strong>Status:</strong> <span style='color: #10b981; font-weight: bold;'>✓ ACCEPTED</span></p>
                        </div>
                        
                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='http://" . $_SERVER['HTTP_HOST'] . "/user/offer/offers.php' 
                               style='display: inline-block; padding: 14px 32px; background: #10b981; color: white; 
                                      text-decoration: none; border-radius: 8px; font-weight: 600;'>
                                View Offer Details
                            </a>
                        </div>
                        
                        <p style='color: #666; font-size: 14px;'>
                            Next steps: Please review the offer details and proceed with the transaction process. You may need to contact the seller to finalize the agreement.
                        </p>
                        
                        <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
                        <p style='color: #999; font-size: 12px;'>
                            © 2025 ListLeap. All rights reserved.
                        </p>
                    </div>
                ";
                
                send_mail($buyer['email'], $subject, $body);
                error_log("Offer acceptance email sent to buyer: " . $buyer['email']);
            }
        } catch (Exception $e) {
            error_log("Failed to send offer acceptance email: " . $e->getMessage());
        }
        
        $response['success'] = true;
        $response['message'] = 'Offer accepted successfully.';
        
    } elseif ($action === 'decline') {
        // Decline the offer
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'rejected',
                message = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE offer_id = ?
        ");
        $stmt->execute([$message, $offer_id]);
        
        // Send email notification to buyer
        try {
            require_once __DIR__ . '/../../app/mailer.php';
            
            // Get buyer information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.email, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$offer['buyer_id']]);
            $buyer = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get seller information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get full offer details
            $stmt = $pdo->prepare("
                SELECT o.*, p.title, p.address, p.price
                FROM offers o
                JOIN post p ON o.post_id = p.post_id
                WHERE o.offer_id = ?
            ");
            $stmt->execute([$offer_id]);
            $offer_details = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $offer_details) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $offer_details['address'] ?? $offer_details['title'];
                $offer_amount_formatted = number_format($offer_details['offer_amount']);
                
                $subject = "Offer Declined - ListLeap";
                $body = "
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                        <h2 style='color: #ef4444;'>Offer Declined</h2>
                        <p>Hello <strong>{$buyer_name}</strong>,</p>
                        <p>Unfortunately, the seller has declined your offer on the property.</p>
                        
                        <div style='background: #fef2f2; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #ef4444;'>
                            <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                            <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                            
                            <h3 style='color: #111827; margin-top: 20px;'>Declined Offer</h3>
                            <p style='margin: 5px 0;'><strong>Seller:</strong> {$seller_name}</p>
                            <p style='margin: 5px 0;'><strong>Your Offer Amount:</strong> \${$offer_amount_formatted}</p>
                            <p style='margin: 5px 0;'><strong>Status:</strong> <span style='color: #ef4444; font-weight: bold;'>✗ DECLINED</span></p>
                        </div>
                        
                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='http://" . $_SERVER['HTTP_HOST'] . "/user/view_lists.php' 
                               style='display: inline-block; padding: 14px 32px; background: #3B82F6; color: white; 
                                      text-decoration: none; border-radius: 8px; font-weight: 600;'>
                                Browse Other Properties
                            </a>
                        </div>
                        
                        <p style='color: #666; font-size: 14px;'>
                            Don't be discouraged! Keep looking for your perfect property. You can browse our listings to find other great opportunities.
                        </p>
                        
                        <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
                        <p style='color: #999; font-size: 12px;'>
                            © 2025 ListLeap. All rights reserved.
                        </p>
                    </div>
                ";
                
                send_mail($buyer['email'], $subject, $body);
                error_log("Offer rejection email sent to buyer: " . $buyer['email']);
            }
        } catch (Exception $e) {
            error_log("Failed to send offer rejection email: " . $e->getMessage());
        }
        
        $response['success'] = true;
        $response['message'] = 'Offer declined.';
        
    } elseif ($action === 'counter') {
        // Counter offer
        if ($counter_amount <= 0) {
            $response['message'] = 'Invalid counter offer amount.';
            echo json_encode($response);
            exit;
        }
        
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'countered',
                counter_amount = ?,
                message = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE offer_id = ?
        ");
        $stmt->execute([$counter_amount, $message, $offer_id]);
        
        // Send email notification to buyer
        try {
            require_once __DIR__ . '/../../app/mailer.php';
            
            // Get buyer information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.email, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$offer['buyer_id']]);
            $buyer = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get seller information
            $stmt = $pdo->prepare("
                SELECT u.user_name, u.first_name, u.last_name
                FROM user u
                WHERE u.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get full offer details
            $stmt = $pdo->prepare("
                SELECT o.*, p.title, p.address, p.price
                FROM offers o
                JOIN post p ON o.post_id = p.post_id
                WHERE o.offer_id = ?
            ");
            $stmt->execute([$offer_id]);
            $offer_details = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $offer_details) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $offer_details['address'] ?? $offer_details['title'];
                $original_offer_formatted = number_format($offer_details['offer_amount']);
                $counter_amount_formatted = number_format($counter_amount);
                
                $subject = "Counter Offer Received - ListLeap";
                $body = "
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                        <h2 style='color: #f59e0b;'>💬 Counter Offer Received</h2>
                        <p>Hello <strong>{$buyer_name}</strong>,</p>
                        <p>The seller has sent you a counter offer on the property.</p>
                        
                        <div style='background: #fffbeb; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #f59e0b;'>
                            <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                            <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                            
                            <h3 style='color: #111827; margin-top: 20px;'>Offer Comparison</h3>
                            <p style='margin: 5px 0;'><strong>Seller:</strong> {$seller_name}</p>
                            <p style='margin: 5px 0;'><strong>Your Original Offer:</strong> \${$original_offer_formatted}</p>
                            <p style='margin: 5px 0;'><strong>Seller's Counter Offer:</strong> <span style='color: #f59e0b; font-size: 18px; font-weight: bold;'>\${$counter_amount_formatted}</span></p>
                            <p style='margin: 5px 0;'><strong>Status:</strong> <span style='color: #f59e0b; font-weight: bold;'>💬 COUNTER OFFER</span></p>
                        </div>
                        
                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='http://" . $_SERVER['HTTP_HOST'] . "/user/offer/offers.php' 
                               style='display: inline-block; padding: 14px 32px; background: #f59e0b; color: white; 
                                      text-decoration: none; border-radius: 8px; font-weight: 600;'>
                                Review Counter Offer
                            </a>
                        </div>
                        
                        <p style='color: #666; font-size: 14px;'>
                            Please review the counter offer and decide whether to accept, decline, or negotiate further. Counter offers typically require a prompt response.
                        </p>
                        
                        <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
                        <p style='color: #999; font-size: 12px;'>
                            © 2025 ListLeap. All rights reserved.
                        </p>
                    </div>
                ";
                
                send_mail($buyer['email'], $subject, $body);
                error_log("Counter offer email sent to buyer: " . $buyer['email']);
            }
        } catch (Exception $e) {
            error_log("Failed to send counter offer email: " . $e->getMessage());
        }
        
        $response['success'] = true;
        $response['message'] = 'Counter offer sent successfully.';
    }
    
} catch (PDOException $e) {
    error_log("Database error in seller_action_api.php: " . $e->getMessage());
    $response['message'] = 'Database error: ' . $e->getMessage();
} catch (Exception $e) {
    error_log("General error in seller_action_api.php: " . $e->getMessage());
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>

