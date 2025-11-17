<?php
/**
 * Counter Offer API
 * Handles seller's counter offer with financing condition modifications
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

if ($offer_id <= 0) {
    $response['message'] = 'Invalid offer ID.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Verify the user is the seller of this offer
    $stmt = $pdo->prepare("
        SELECT o.*, p.title as property_title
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
    
    // Get current financing data
    $current_financing = [];
    if (!empty($offer['financing'])) {
        try {
            $current_financing = json_decode($offer['financing'], true) ?: [];
        } catch (Exception $e) {
            $current_financing = [];
        }
    }
    
    // Build updated financing data
    $updated_financing = $current_financing;
    
    if ($input['financing_condition']) {
        // Keep financing condition, update fields
        if (isset($input['condition_deadline'])) {
            $updated_financing['deadline'] = $input['condition_deadline'];
        }
        if (isset($input['max_financing_percentage'])) {
            $updated_financing['maxPercentage'] = intval($input['max_financing_percentage']);
        }
        if (isset($input['require_pre_approval'])) {
            $updated_financing['requirePreApproval'] = boolval($input['require_pre_approval']);
        }
        if (isset($input['appraisal_clause'])) {
            $updated_financing['appraisalClause'] = boolval($input['appraisal_clause']);
        }
    } else {
        // Remove financing condition
        $updated_financing = null;
    }
    
    // Update deposit if provided
    $deposit_updates = [];
    if (isset($input['deposit_amount']) && $input['deposit_amount']) {
        $deposit_updates['deposit_amount_1'] = floatval($input['deposit_amount']);
    }
    if (isset($input['deposit_due_date']) && $input['deposit_due_date']) {
        $deposit_updates['deposit_date_1'] = $input['deposit_due_date'];
    }
    
    // Get current version number
    $stmt_version = $pdo->prepare("SELECT COALESCE(MAX(version), 0) as max_version FROM offers WHERE post_id = ? AND buyer_id = ?");
    $stmt_version->execute([$offer['post_id'], $offer['buyer_id']]);
    $version_result = $stmt_version->fetch();
    $new_version = ($version_result['max_version'] ?? 0) + 1;
    
    // Build update query
    $update_fields = [
        "offer_status = 'countered'",
        "updated_at = CURRENT_TIMESTAMP",
        "financing = ?",
        "version = ?"
    ];
    $update_values = [
        $updated_financing ? json_encode($updated_financing) : null,
        $new_version
    ];
    
    // Add deposit updates
    foreach ($deposit_updates as $field => $value) {
        $update_fields[] = "$field = ?";
        $update_values[] = $value;
    }
    
    // Add seller comment to message field
    if (!empty($input['seller_comment'])) {
        $update_fields[] = "message = ?";
        $update_values[] = $input['seller_comment'];
    }
    
    $update_values[] = $offer_id;
    
    $update_sql = "UPDATE offers SET " . implode(', ', $update_fields) . " WHERE offer_id = ?";
    $stmt = $pdo->prepare($update_sql);
    $stmt->execute($update_values);
    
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
        
        if ($buyer && $buyer['email'] && $seller && $offer) {
            $buyer_name = trim(($buyer['first_name'] ?? '') . ' ' . ($buyer['last_name'] ?? ''));
            if (empty($buyer_name)) {
                $buyer_name = $buyer['user_name'];
            }
            
            $seller_name = trim(($seller['first_name'] ?? '') . ' ' . ($seller['last_name'] ?? ''));
            if (empty($seller_name)) {
                $seller_name = $seller['user_name'];
            }
            
            $property_address = $offer['property_address'] ?? $offer['property_title'] ?? 'Property';
            $offer_amount_formatted = number_format($offer['offer_amount']);
            
            $subject = "Counter Offer Received - ListLeap";
            $body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #f59e0b;'>💬 Counter Offer Received</h2>
                    <p>Hello <strong>{$buyer_name}</strong>,</p>
                    <p>The seller has sent you a counter offer on the property.</p>
                    
                    <div style='background: #fffbeb; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #f59e0b;'>
                        <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                        <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                        
                        <h3 style='color: #111827; margin-top: 20px;'>Counter Offer</h3>
                        <p style='margin: 5px 0;'><strong>Seller:</strong> {$seller_name}</p>
                        <p style='margin: 5px 0;'><strong>Your Original Offer:</strong> C\${$offer_amount_formatted}</p>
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
    $response['version'] = $new_version;
    
} catch (PDOException $e) {
    error_log("Database error in counter_offer_api.php: " . $e->getMessage());
    $response['message'] = 'Database error: ' . $e->getMessage();
} catch (Exception $e) {
    error_log("General error in counter_offer_api.php: " . $e->getMessage());
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>

