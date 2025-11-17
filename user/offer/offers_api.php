<?php
// Start output buffering immediately to prevent any output from breaking JSON response
ob_start();

// Set error handler to catch all errors
set_error_handler(function($severity, $message, $file, $line) {
    if (error_reporting() === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/env_loader.php';

/**
 * Safely send JSON response
 * Clears output buffer before sending JSON to prevent corruption
 */
function sendJsonResponse($data, $httpCode = 200) {
    // Clear any output buffer
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Set HTTP status code
    http_response_code($httpCode);
    
    // Ensure Content-Type header is set
    header('Content-Type: application/json; charset=utf-8');
    
    // Send JSON response
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    sendJsonResponse(['success' => false, 'error' => 'Not authenticated'], 401);
}

$user_id = $_SESSION['user_id'];

// Get action from GET, POST, or JSON body
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$jsonData = null;

// If no action yet and it's a POST request, try to get from JSON body
if (empty($action) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawData = file_get_contents('php://input');
    $jsonData = json_decode($rawData, true);
    if ($jsonData && isset($jsonData['action'])) {
        $action = $jsonData['action'];
    }
}

try {
    $pdo = getDBConnection();
    
    if ($action === 'create') {
        // Create a new offer
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $post_id = $jsonData['post_id'] ?? 0;
        $seller_id = $jsonData['seller_id'] ?? 0;
        $buyer_id = $jsonData['buyer_id'] ?? $user_id;
        $offer_amount = $jsonData['offer_amount'] ?? 0;
        $deposit = $jsonData['deposit'] ?? 0;
        $expiry_hours = $jsonData['expiry_hours'] ?? 48;
        $possession_date = $jsonData['possession_date'] ?? '';
        $message = $jsonData['message'] ?? '';
        $conditions = $jsonData['conditions'] ?? [];
        $expires_at = $jsonData['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+48 hours'));
        
        if (!$post_id || !$seller_id || !$offer_amount) {
            echo json_encode(['success' => false, 'error' => 'Missing required fields']);
            exit;
        }
        
        // Verify the post exists and get seller
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$post) {
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit;
        }
        
        if ($post['user_id'] != $seller_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid seller']);
            exit;
        }
        
        // Check if buyer is trying to make offer on own property
        if ($buyer_id == $seller_id) {
            echo json_encode(['success' => false, 'error' => 'Cannot make offer on your own property']);
            exit;
        }
        
        // Check if buyer already has a pending offer on this property
        $stmt = $pdo->prepare("
            SELECT offer_id FROM offers 
            WHERE post_id = ? AND buyer_id = ? AND offer_status = 'pending'
        ");
        $stmt->execute([$post_id, $buyer_id]);
        $existing_offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing_offer) {
            echo json_encode([
                'success' => false, 
                'error' => 'You already have a pending offer on this property. Please wait for the seller to respond.',
                'existing_offer_id' => $existing_offer['offer_id']
            ]);
            exit;
        }
        
        // Get additional fields
        $deposit_holder = $jsonData['deposit_holder'] ?? 'seller_lawyer';
        $closing_date = $jsonData['closing_date'] ?? null;
        $financing = $jsonData['financing'] ?? [];
        $chattels = $jsonData['chattels'] ?? '';
        $repairs = $jsonData['repairs'] ?? '';
        
        // Convert to JSON strings
        $conditions_json = json_encode($conditions);
        $financing_json = json_encode($financing);
        
        // Try to insert offer with new columns, fall back to basic columns if they don't exist
        try {
            // Insert offer with all columns
            $stmt = $pdo->prepare("
                INSERT INTO offers 
                (post_id, seller_id, buyer_id, offer_amount, deposit, deposit_holder, 
                 expiry_hours, possession_date, closing_date, message, conditions, 
                 financing, chattels, repairs, expires_at, offer_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
            ");
            
            $stmt->execute([
                $post_id,
                $seller_id,
                $buyer_id,
                $offer_amount,
                $deposit,
                $deposit_holder,
                $expiry_hours,
                $possession_date,
                $closing_date,
                $message,
                $conditions_json,
                $financing_json,
                $chattels,
                $repairs,
                $expires_at
            ]);
        } catch (PDOException $e) {
            // If columns don't exist, insert with basic columns only
            error_log("Trying basic offer insert: " . $e->getMessage());
            
            // Combine all details into the message field
            $detailed_message = $message . "\n\n";
            $detailed_message .= "Deposit: $" . number_format($deposit) . "\n";
            $detailed_message .= "Possession: " . $possession_date . "\n";
            $detailed_message .= "Expiry: " . $expiry_hours . " hours\n";
            if (!empty($conditions)) {
                $detailed_message .= "Conditions: " . implode(', ', array_keys(array_filter($conditions))) . "\n";
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO offers 
                (post_id, seller_id, buyer_id, offer_amount, message, expires_at, offer_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())
            ");
            
            $stmt->execute([
                $post_id,
                $seller_id,
                $buyer_id,
                $offer_amount,
                $detailed_message,
                $expires_at
            ]);
        }
        
        $offer_id = $pdo->lastInsertId();
        
        // Note: Email will be sent only after buyer signs and submits the offer
        // This happens in submit_offer_api.php
        
        echo json_encode([
            'success' => true,
            'offer_id' => $offer_id,
            'message' => 'Offer created successfully. Please sign and submit to complete.'
        ]);
        
    } elseif ($action === 'fetch') {
        // Fetch offers for a post (seller only)
        $post_id = $_GET['post_id'] ?? 0;
        $status_filter = $_GET['status'] ?? 'all'; // 'pending', 'all'
        
        if (!$post_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid post_id']);
            exit;
        }
        
        // Verify user is the seller
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$post || $post['user_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Build query based on status filter
        // Only show offers that have been submitted (signed by buyer)
        if ($status_filter === 'pending') {
            $sql = "
                SELECT o.*, u.user_name as buyer_name, u.email as buyer_email, u.profile_image as buyer_profile_image
                FROM offers o
                JOIN user u ON o.buyer_id = u.user_id
                WHERE o.post_id = ? 
                AND o.offer_status IN ('pending', 'submitted')
                AND o.buyer_signature IS NOT NULL
                ORDER BY o.created_at DESC
            ";
        } else {
            $sql = "
                SELECT o.*, u.user_name as buyer_name, u.email as buyer_email, u.profile_image as buyer_profile_image
                FROM offers o
                JOIN user u ON o.buyer_id = u.user_id
                WHERE o.post_id = ?
                AND o.buyer_signature IS NOT NULL
                ORDER BY o.created_at DESC
            ";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$post_id]);
        $offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format offers
        $formatted_offers = array_map(function($offer) {
            return [
                'offer_id' => (int)$offer['offer_id'],
                'post_id' => (int)$offer['post_id'],
                'buyer_id' => (int)$offer['buyer_id'],
                'buyer_name' => $offer['buyer_name'],
                'buyer_email' => $offer['buyer_email'],
                'buyer_profile_image' => $offer['buyer_profile_image'],
                'seller_id' => (int)$offer['seller_id'],
                'offer_amount' => (float)$offer['offer_amount'],
                'message' => $offer['message'],
                'offer_status' => $offer['offer_status'],
                'counter_amount' => $offer['counter_amount'] ? (float)$offer['counter_amount'] : null,
                'expires_at' => $offer['expires_at'],
                'created_at' => $offer['created_at'],
                'updated_at' => $offer['updated_at']
            ];
        }, $offers);
        
        echo json_encode([
            'success' => true,
            'offers' => $formatted_offers
        ]);
        
    } elseif ($action === 'accept') {
        // Accept an offer
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? 0;
        
        if (!$offer_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid offer_id']);
            exit;
        }
        
        // Get offer and verify seller
        $stmt = $pdo->prepare("SELECT * FROM offers WHERE offer_id = ?");
        $stmt->execute([$offer_id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$offer || $offer['seller_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Update offer status
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'accepted', updated_at = NOW()
            WHERE offer_id = ?
        ");
        $stmt->execute([$offer_id]);
        
        // Optionally: reject all other pending offers for this post
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'rejected', updated_at = NOW()
            WHERE post_id = ? AND offer_id != ? AND offer_status = 'pending'
        ");
        $stmt->execute([$offer['post_id'], $offer_id]);
        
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
            $stmt->execute([$offer['seller_id']]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get post information
            $stmt = $pdo->prepare("
                SELECT title, address, price
                FROM post
                WHERE post_id = ?
            ");
            $stmt->execute([$offer['post_id']]);
            $post_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $post_info) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $post_info['address'] ?? $post_info['title'];
                $offer_amount_formatted = number_format($offer['offer_amount']);
                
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
            }
        } catch (Exception $e) {
            error_log("Failed to send offer acceptance email: " . $e->getMessage());
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Offer accepted'
        ]);
        
    } elseif ($action === 'reject') {
        // Reject an offer
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? 0;
        
        if (!$offer_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid offer_id']);
            exit;
        }
        
        // Get offer and verify seller
        $stmt = $pdo->prepare("SELECT * FROM offers WHERE offer_id = ?");
        $stmt->execute([$offer_id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$offer || $offer['seller_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Update offer status
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'rejected', updated_at = NOW()
            WHERE offer_id = ?
        ");
        $stmt->execute([$offer_id]);
        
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
            $stmt->execute([$offer['seller_id']]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get post information
            $stmt = $pdo->prepare("
                SELECT title, address, price
                FROM post
                WHERE post_id = ?
            ");
            $stmt->execute([$offer['post_id']]);
            $post_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $post_info) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $post_info['address'] ?? $post_info['title'];
                $offer_amount_formatted = number_format($offer['offer_amount']);
                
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
            }
        } catch (Exception $e) {
            error_log("Failed to send offer rejection email: " . $e->getMessage());
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Offer rejected'
        ]);
        
    } elseif ($action === 'counter') {
        // Counter an offer
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? 0;
        $counter_amount = $jsonData['counter_amount'] ?? 0;
        
        if (!$offer_id || !$counter_amount) {
            echo json_encode(['success' => false, 'error' => 'Invalid data']);
            exit;
        }
        
        // Get offer and verify seller
        $stmt = $pdo->prepare("SELECT * FROM offers WHERE offer_id = ?");
        $stmt->execute([$offer_id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$offer || $offer['seller_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Update offer with counter
        $stmt = $pdo->prepare("
            UPDATE offers 
            SET offer_status = 'countered', counter_amount = ?, updated_at = NOW()
            WHERE offer_id = ?
        ");
        $stmt->execute([$counter_amount, $offer_id]);
        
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
            $stmt->execute([$offer['seller_id']]);
            $seller = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get post information
            $stmt = $pdo->prepare("
                SELECT title, address, price
                FROM post
                WHERE post_id = ?
            ");
            $stmt->execute([$offer['post_id']]);
            $post_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($buyer && $buyer['email'] && $seller && $post_info) {
                $buyer_name = $buyer['first_name'] . ' ' . $buyer['last_name'];
                if (trim($buyer_name) === '') {
                    $buyer_name = $buyer['user_name'];
                }
                
                $seller_name = $seller['first_name'] . ' ' . $seller['last_name'];
                if (trim($seller_name) === '') {
                    $seller_name = $seller['user_name'];
                }
                
                $property_address = $post_info['address'] ?? $post_info['title'];
                $original_offer_formatted = number_format($offer['offer_amount']);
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
            }
        } catch (Exception $e) {
            error_log("Failed to send counter offer email: " . $e->getMessage());
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Counter offer sent'
        ]);
        
    } elseif ($action === 'withdraw') {
        // Withdraw an offer (buyer only)
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? 0;
        
        if (!$offer_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid offer_id']);
            exit;
        }
        
        // Get offer and verify buyer
        $stmt = $pdo->prepare("SELECT * FROM offers WHERE offer_id = ?");
        $stmt->execute([$offer_id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$offer) {
            echo json_encode(['success' => false, 'error' => 'Offer not found']);
            exit;
        }
        
        if ($offer['buyer_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized. Only the buyer can withdraw their offer.']);
            exit;
        }
        
        // Check if offer can be withdrawn (only pending or submitted status)
        if (!in_array($offer['offer_status'], ['pending', 'submitted'])) {
            echo json_encode([
                'success' => false, 
                'error' => 'Cannot withdraw this offer. It has already been ' . $offer['offer_status'] . '.'
            ]);
            exit;
        }
        
        // Delete the offer from database
        $stmt = $pdo->prepare("
            DELETE FROM offers 
            WHERE offer_id = ?
        ");
        $stmt->execute([$offer_id]);
        
        // Check if deletion was successful
        $rowCount = $stmt->rowCount();
        
        if ($rowCount > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'Offer withdrawn and deleted successfully',
                'offer_id' => $offer_id
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'error' => 'Failed to delete offer. Please try again.'
            ]);
        }
        
    } elseif ($action === 'save_draft') {
        // Save draft offer (임시저장)
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? null;
        $post_id = $jsonData['post_id'] ?? 0;
        $seller_id = $jsonData['seller_id'] ?? 0;
        $buyer_id = $jsonData['buyer_id'] ?? $user_id;
        
        if (!$post_id || !$seller_id) {
            echo json_encode(['success' => false, 'error' => 'Missing required fields']);
            exit;
        }
        
        // Helper function to convert empty string to null for date/datetime fields
        $dateOrNull = function($value) {
            if (empty($value) || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
                return null;
            }
            return $value;
        };
        
        // Helper function to convert empty string to 0 for numeric fields
        $numericOrZero = function($value) {
            if ($value === '' || $value === null) {
                return 0;
            }
            return floatval($value);
        };
        
        // Prepare all fields
        $fields = [
            // Property information
            'property_municipal_address' => $jsonData['property_municipal_address'] ?? '',
            'property_municipality' => $jsonData['property_municipality'] ?? '',
            'property_postal_code' => $jsonData['property_postal_code'] ?? '',
            'property_legal_plan' => $jsonData['property_legal_plan'] ?? '',
            'property_legal_block' => $jsonData['property_legal_block'] ?? '',
            'property_legal_lot' => $jsonData['property_legal_lot'] ?? '',
            'property_legal_other' => $jsonData['property_legal_other'] ?? '',
            'unattached_goods' => $jsonData['unattached_goods'] ?? '',
            'attached_goods_exceptions' => $jsonData['attached_goods_exceptions'] ?? '',
            
            // Price and completion
            'purchase_price' => $numericOrZero($jsonData['purchase_price'] ?? 0),
            'gst_included' => $jsonData['gst_included'] ?? 'yes',
            'completion_date' => $dateOrNull($jsonData['completion_date'] ?? null),
            'completion_time' => $jsonData['completion_time'] ?? '12:00:00',
            
            // Deposits
            'deposit_amount_1' => $numericOrZero($jsonData['deposit_amount_1'] ?? 0),
            'deposit_method_1' => $jsonData['deposit_method_1'] ?? '',
            'deposit_date_1' => $dateOrNull($jsonData['deposit_date_1'] ?? null),
            'deposit_amount_2' => $numericOrZero($jsonData['deposit_amount_2'] ?? 0),
            'deposit_method_2' => $jsonData['deposit_method_2'] ?? '',
            'deposit_date_2' => $dateOrNull($jsonData['deposit_date_2'] ?? null),
            'trustee_name' => $jsonData['trustee_name'] ?? '',
            
            // Conditions
            'condition_financing' => $jsonData['condition_financing'] ?? 'no',
            'condition_financing_percent' => $numericOrZero($jsonData['condition_financing_percent'] ?? null),
            'condition_financing_date' => $dateOrNull($jsonData['condition_financing_date'] ?? null),
            'condition_financing_lender' => $jsonData['condition_financing_lender'] ?? '',
            'condition_inspection' => $jsonData['condition_inspection'] ?? 'no',
            'condition_inspection_date' => $dateOrNull($jsonData['condition_inspection_date'] ?? null),
            'condition_sale_buyer_property' => $jsonData['condition_sale_buyer_property'] ?? 'no',
            'buyer_property_address' => $jsonData['buyer_property_address'] ?? '',
            'condition_sale_date' => $dateOrNull($jsonData['condition_sale_date'] ?? null),
            'condition_removal_date' => $dateOrNull($jsonData['condition_removal_date'] ?? null),
            'condition_additional' => $jsonData['condition_additional'] ?? '',
            'condition_additional_date' => $dateOrNull($jsonData['condition_additional_date'] ?? null),
            'condition_seller' => $jsonData['condition_seller'] ?? '',
            'condition_seller_date' => $dateOrNull($jsonData['condition_seller_date'] ?? null),
            
            // Additional property details
            'title_encumbrances' => $jsonData['title_encumbrances'] ?? '',
            'dower_rights_apply' => $jsonData['dower_rights_apply'] ?? 'no',
            'dower_consent_date' => $dateOrNull($jsonData['dower_consent_date'] ?? null),
            'rpr_required' => $jsonData['rpr_required'] ?? 'yes',
            'possession_terms' => $jsonData['possession_terms'] ?? '',
            
            // Attachments
            'attachment_financing' => $jsonData['attachment_financing'] ?? 'no',
            'attachment_tenancy' => $jsonData['attachment_tenancy'] ?? 'no',
            'attachment_manufactured_home' => $jsonData['attachment_manufactured_home'] ?? 'no',
            'attachment_sale_buyer_property' => $jsonData['attachment_sale_buyer_property'] ?? 'no',
            'attachment_addendum' => $jsonData['attachment_addendum'] ?? 'no',
            'attachment_other' => $jsonData['attachment_other'] ?? '',
            'additional_terms' => $jsonData['additional_terms'] ?? '',
            'message' => $jsonData['message'] ?? '',
            
            // Tenancy buyer response (ENUM: 'agree', 'vacant', or NULL)
            'tenancy_buyer_response' => (!empty($jsonData['tenancy_buyer_response']) && in_array($jsonData['tenancy_buyer_response'], ['agree', 'vacant'])) 
                ? $jsonData['tenancy_buyer_response'] 
                : null,
            'tenancy_seller_docs_business_days' => !empty($jsonData['tenancy_seller_docs_business_days']) ? intval($jsonData['tenancy_seller_docs_business_days']) : null,
            
            // Vacant possession details
            'tenancy_vacancy_deadline' => $dateOrNull($jsonData['tenancy_vacancy_deadline'] ?? null),
            'tenancy_remedy_extend' => $jsonData['tenancy_remedy_extend'] ?? 'no',
            'tenancy_remedy_extend_business_days' => !empty($jsonData['tenancy_remedy_extend_business_days']) ? intval($jsonData['tenancy_remedy_extend_business_days']) : null,
            'tenancy_remedy_holdback' => $jsonData['tenancy_remedy_holdback'] ?? 'no',
            'tenancy_remedy_holdback_amount' => $jsonData['tenancy_remedy_holdback_amount'] ?? '',
            'tenancy_remedy_holdback_release_business_days' => !empty($jsonData['tenancy_remedy_holdback_release_business_days']) ? intval($jsonData['tenancy_remedy_holdback_release_business_days']) : null,
            'tenancy_remedy_terminate' => $jsonData['tenancy_remedy_terminate'] ?? 'no',
            
            // Financing Schedule details - convert empty strings to null for DECIMAL/INT fields
            // Handle financing_schedule_type (can be array or comma-separated string)
            'financing_schedule_type' => (isset($jsonData['financing_schedule_type'])) 
                ? (is_array($jsonData['financing_schedule_type']) 
                    ? implode(',', $jsonData['financing_schedule_type']) 
                    : (is_string($jsonData['financing_schedule_type']) ? $jsonData['financing_schedule_type'] : ''))
                : '',
            'financing_schedule_type_other_desc' => $jsonData['financing_schedule_type_other_desc'] ?? '',
            'financing_schedule_principal' => (empty($jsonData['financing_schedule_principal']) || $jsonData['financing_schedule_principal'] === '') ? null : floatval($jsonData['financing_schedule_principal']),
            'financing_schedule_amount' => (empty($jsonData['financing_schedule_amount']) || $jsonData['financing_schedule_amount'] === '') ? null : floatval($jsonData['financing_schedule_amount']),
            'financing_schedule_interest_rate' => (empty($jsonData['financing_schedule_interest_rate']) || $jsonData['financing_schedule_interest_rate'] === '') ? null : floatval($jsonData['financing_schedule_interest_rate']),
            'financing_schedule_interest_rate_type' => $jsonData['financing_schedule_interest_rate_type'] ?? '',
            'financing_schedule_interest_rate_basis' => $jsonData['financing_schedule_interest_rate_basis'] ?? '',
            'financing_schedule_amortization_years' => (empty($jsonData['financing_schedule_amortization_years']) || $jsonData['financing_schedule_amortization_years'] === '') ? null : intval($jsonData['financing_schedule_amortization_years']),
            'financing_schedule_term' => (empty($jsonData['financing_schedule_term']) || $jsonData['financing_schedule_term'] === '') ? null : intval($jsonData['financing_schedule_term']),
            'financing_schedule_term_unit' => $jsonData['financing_schedule_term_unit'] ?? '',
            'financing_schedule_payment_schedule' => $jsonData['financing_schedule_payment_schedule'] ?? '',
            'financing_schedule_payment_schedule_other' => $jsonData['financing_schedule_payment_schedule_other'] ?? '',
            'financing_schedule_first_payment_date' => $dateOrNull($jsonData['financing_schedule_first_payment_date'] ?? null),
            'financing_schedule_prepayment_privilege' => $jsonData['financing_schedule_prepayment_privilege'] ?? '',
            'financing_schedule_prepayment_percent' => (empty($jsonData['financing_schedule_prepayment_percent']) || $jsonData['financing_schedule_prepayment_percent'] === '') ? null : floatval($jsonData['financing_schedule_prepayment_percent']),
            'financing_schedule_prepayment_other' => $jsonData['financing_schedule_prepayment_other'] ?? '',
            // Handle financing_schedule_security (can be array or JSON string)
            'financing_schedule_security' => (isset($jsonData['financing_schedule_security'])) 
                ? (is_array($jsonData['financing_schedule_security']) 
                    ? json_encode($jsonData['financing_schedule_security']) 
                    : (is_string($jsonData['financing_schedule_security']) ? $jsonData['financing_schedule_security'] : ''))
                : '',
            'financing_schedule_security_other' => $jsonData['financing_schedule_security_other'] ?? '',
            'financing_schedule_due_on_sale' => $jsonData['financing_schedule_due_on_sale'] ?? '',
            'financing_schedule_current_lender' => $jsonData['financing_schedule_current_lender'] ?? '',
            'financing_schedule_current_rate_term' => $jsonData['financing_schedule_current_rate_term'] ?? '',
            'financing_schedule_lender_consent_deadline' => $dateOrNull($jsonData['financing_schedule_lender_consent_deadline'] ?? null),
            'financing_schedule_conditions_precedent_date' => $dateOrNull($jsonData['financing_schedule_conditions_precedent_date'] ?? null),
            // Handle financing_schedule_documents_provided (can be array or JSON string)
            'financing_schedule_documents_provided' => (isset($jsonData['financing_schedule_documents_provided'])) 
                ? (is_array($jsonData['financing_schedule_documents_provided']) 
                    ? json_encode($jsonData['financing_schedule_documents_provided']) 
                    : (is_string($jsonData['financing_schedule_documents_provided']) ? $jsonData['financing_schedule_documents_provided'] : ''))
                : '',
            'financing_schedule_documents_provided_other' => $jsonData['financing_schedule_documents_provided_other'] ?? '',
            'financing_schedule_monthly_payment' => (empty($jsonData['financing_schedule_monthly_payment']) || $jsonData['financing_schedule_monthly_payment'] === '') ? null : floatval($jsonData['financing_schedule_monthly_payment']),
            'financing_schedule_lender' => $jsonData['financing_schedule_lender'] ?? '',
            'financing_schedule_notes' => $jsonData['financing_schedule_notes'] ?? '',
            
            // Buyer information
            'buyer_full_name' => $jsonData['buyer_full_name'] ?? '',
            'buyer_phone' => $jsonData['buyer_phone'] ?? '',
            'buyer_email' => $jsonData['buyer_email'] ?? '',
            'buyer_address' => $jsonData['buyer_address'] ?? '',
            // Buyer lawyer - check if buyer_lawyer_id is selected or manual input
            'buyer_lawyer_id' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown' && !empty($jsonData['buyer_lawyer_id'])) 
                ? (int)$jsonData['buyer_lawyer_id'] : null,
            'buyer_lawyer_name' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_name'] ?? '')),
            'buyer_lawyer_firm' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_firm'] ?? '')),
            'buyer_lawyer_phone' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_phone'] ?? '')),
            'buyer_lawyer_email' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_email'] ?? '')),
            'buyer_lawyer_address' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_address'] ?? '')),
            'buyer_authorized_representative' => $jsonData['buyer_authorized_representative'] ?? '',
            'offer_open_until' => $dateOrNull($jsonData['offer_open_until'] ?? null),
            
            // Progress tracking
            'form_step_completed' => $jsonData['form_step_completed'] ?? 1,
            'form_data_json' => $jsonData['form_data_json'] ?? '',
            'offer_status' => 'draft'
        ];
        
        // Check if buyer_lawyer_id column exists
        $buyer_lawyer_id_column_exists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'offers' 
                                 AND COLUMN_NAME = 'buyer_lawyer_id'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $buyer_lawyer_id_column_exists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking buyer_lawyer_id column: " . $e->getMessage());
        }
        
        // Remove buyer_lawyer_id from fields if column doesn't exist
        if (!$buyer_lawyer_id_column_exists && isset($fields['buyer_lawyer_id'])) {
            unset($fields['buyer_lawyer_id']);
        }
        
        if ($offer_id) {
            // Update existing draft
            $updateFields = [];
            $updateValues = [];
            foreach ($fields as $key => $value) {
                // Special handling for numeric fields to prevent empty string errors
                if ($key === 'offer_amount' || $key === 'purchase_price') {
                    $value = (empty($value) || $value === '') ? 0 : floatval($value);
                }
                // Handle financing schedule numeric fields
                if (in_array($key, ['financing_schedule_amount', 'financing_schedule_interest_rate', 'financing_schedule_monthly_payment'])) {
                    if ($value === '' || $value === null) {
                        $value = null;
                    } else {
                        $value = floatval($value);
                    }
                }
                if ($key === 'financing_schedule_term') {
                    if ($value === '' || $value === null) {
                        $value = null;
                    } else {
                        $value = intval($value);
                    }
                }
                $updateFields[] = "$key = ?";
                $updateValues[] = $value;
            }
            $updateValues[] = $offer_id;
            
            $sql = "UPDATE offers SET " . implode(', ', $updateFields) . ", updated_at = NOW() WHERE offer_id = ?";
            try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($updateValues);
            
            echo json_encode([
                'success' => true,
                'offer_id' => $offer_id,
                'message' => 'Draft updated successfully'
            ]);
            } catch (PDOException $e) {
                error_log("Draft update error: " . $e->getMessage() . " | SQL: " . $sql);
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to update draft. Database error: ' . $e->getMessage(),
                    'details' => $e->getMessage(),
                    'sql_state' => $e->getCode()
                ]);
            }
        } else {
            // Create new draft
            $fields['post_id'] = $post_id;
            $fields['seller_id'] = $seller_id;
            $fields['buyer_id'] = $buyer_id;
            // Ensure offer_amount is a valid number, not empty string
            $purchase_price = $jsonData['purchase_price'] ?? 0;
            $fields['offer_amount'] = (empty($purchase_price) || $purchase_price === '') ? 0 : floatval($purchase_price);
            
            $columns = array_keys($fields);
            $placeholders = array_fill(0, count($fields), '?');
            
            $sql = "INSERT INTO offers (" . implode(', ', $columns) . ", created_at) 
                    VALUES (" . implode(', ', $placeholders) . ", NOW())";
            
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_values($fields));
                $new_offer_id = $pdo->lastInsertId();
                
                echo json_encode([
                    'success' => true,
                    'offer_id' => $new_offer_id,
                    'message' => 'Draft saved successfully'
                ]);
            } catch (PDOException $e) {
                error_log("Draft save error: " . $e->getMessage() . " | SQL: " . ($sql ?? 'N/A'));
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to save draft. Database error: ' . $e->getMessage(),
                    'details' => $e->getMessage(),
                    'sql_state' => $e->getCode()
                ]);
            }
        }
        
    } elseif ($action === 'create_full') {
        // Create full offer with all residential contract fields
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        
        $offer_id = $jsonData['offer_id'] ?? null;
        $post_id = $jsonData['post_id'] ?? 0;
        $seller_id = $jsonData['seller_id'] ?? 0;
        $buyer_id = $jsonData['buyer_id'] ?? $user_id;
        
        if (!$post_id || !$seller_id) {
            sendJsonResponse(['success' => false, 'error' => 'Missing required fields'], 400);
        }
        
        // Check for existing submitted offers (prevent duplicate submissions)
        // Check if buyer already has a fully submitted offer for this property
        $stmt_check_duplicate = $pdo->prepare("
            SELECT offer_id, offer_status, buyer_signature
            FROM offers 
            WHERE post_id = ? AND buyer_id = ? 
            AND (
                offer_status IN ('submitted', 'accepted', 'rejected', 'countered', 'withdrawn')
                OR (offer_status = 'pending' AND buyer_signature IS NOT NULL)
            )
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt_check_duplicate->execute([$post_id, $buyer_id]);
        $existing_submitted_offer = $stmt_check_duplicate->fetch();
        
        // If there's a submitted offer and we're not updating the same draft, reject
        if ($existing_submitted_offer) {
            // Only allow if we're updating the same draft (offer_id matches)
            if (!$offer_id || $existing_submitted_offer['offer_id'] != $offer_id) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'You have already submitted an offer for this property. The offer status is: ' . ucfirst($existing_submitted_offer['offer_status']) . '.',
                    'existing_offer_id' => $existing_submitted_offer['offer_id']
                ], 400);
            }
        }
        
        // If updating an existing offer, verify it's a draft and belongs to this buyer
        if ($offer_id) {
            $stmt_check_ownership = $pdo->prepare("
                SELECT offer_id, offer_status, buyer_id, buyer_signature
                FROM offers 
                WHERE offer_id = ? AND buyer_id = ?
            ");
            $stmt_check_ownership->execute([$offer_id, $buyer_id]);
            $existing_offer = $stmt_check_ownership->fetch();
            
            if (!$existing_offer) {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'Offer not found or you do not have permission to update it.'
                ], 403);
            }
            
            // Prevent updating if offer is already submitted (has signature or status is not draft)
            if ($existing_offer['buyer_signature'] || $existing_offer['offer_status'] !== 'draft') {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'This offer has already been submitted and cannot be modified.'
                ], 400);
            }
        }
        
        // Helper function to convert empty string to null for date/datetime fields
        $dateOrNull = function($value) {
            if (empty($value) || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
                return null;
            }
            return $value;
        };
        
        // Helper function to convert empty string to 0 for numeric fields
        $numericOrZero = function($value) {
            if ($value === '' || $value === null) {
                return 0;
            }
            return floatval($value);
        };
        
        // Prepare all fields (same as save_draft but with status 'pending')
        $fields = [
            // Property information
            'property_municipal_address' => $jsonData['property_municipal_address'] ?? '',
            'property_municipality' => $jsonData['property_municipality'] ?? '',
            'property_postal_code' => $jsonData['property_postal_code'] ?? '',
            'property_legal_plan' => $jsonData['property_legal_plan'] ?? '',
            'property_legal_block' => $jsonData['property_legal_block'] ?? '',
            'property_legal_lot' => $jsonData['property_legal_lot'] ?? '',
            'property_legal_other' => $jsonData['property_legal_other'] ?? '',
            'unattached_goods' => $jsonData['unattached_goods'] ?? '',
            'attached_goods_exceptions' => $jsonData['attached_goods_exceptions'] ?? '',
            
            // Price and completion
            'purchase_price' => $numericOrZero($jsonData['purchase_price'] ?? 0),
            'gst_included' => $jsonData['gst_included'] ?? 'yes',
            'completion_date' => $dateOrNull($jsonData['completion_date'] ?? null),
            'completion_time' => $jsonData['completion_time'] ?? '12:00:00',
            
            // Deposits
            'deposit_amount_1' => $numericOrZero($jsonData['deposit_amount_1'] ?? 0),
            'deposit_method_1' => $jsonData['deposit_method_1'] ?? '',
            'deposit_date_1' => $dateOrNull($jsonData['deposit_date_1'] ?? null),
            'deposit_amount_2' => $numericOrZero($jsonData['deposit_amount_2'] ?? 0),
            'deposit_method_2' => $jsonData['deposit_method_2'] ?? '',
            'deposit_date_2' => $dateOrNull($jsonData['deposit_date_2'] ?? null),
            'trustee_name' => $jsonData['trustee_name'] ?? '',
            
            // Conditions
            'condition_financing' => $jsonData['condition_financing'] ?? 'no',
            'condition_financing_percent' => $numericOrZero($jsonData['condition_financing_percent'] ?? null),
            'condition_financing_date' => $dateOrNull($jsonData['condition_financing_date'] ?? null),
            'condition_financing_lender' => $jsonData['condition_financing_lender'] ?? '',
            'condition_inspection' => $jsonData['condition_inspection'] ?? 'no',
            'condition_inspection_date' => $dateOrNull($jsonData['condition_inspection_date'] ?? null),
            'condition_sale_buyer_property' => $jsonData['condition_sale_buyer_property'] ?? 'no',
            'buyer_property_address' => $jsonData['buyer_property_address'] ?? '',
            'condition_sale_date' => $dateOrNull($jsonData['condition_sale_date'] ?? null),
            'condition_removal_date' => $dateOrNull($jsonData['condition_removal_date'] ?? null),
            'condition_additional' => $jsonData['condition_additional'] ?? '',
            'condition_additional_date' => $dateOrNull($jsonData['condition_additional_date'] ?? null),
            'condition_seller' => $jsonData['condition_seller'] ?? '',
            'condition_seller_date' => $dateOrNull($jsonData['condition_seller_date'] ?? null),
            
            // Additional property details
            'title_encumbrances' => $jsonData['title_encumbrances'] ?? '',
            'dower_rights_apply' => $jsonData['dower_rights_apply'] ?? 'no',
            'dower_consent_date' => $dateOrNull($jsonData['dower_consent_date'] ?? null),
            'rpr_required' => $jsonData['rpr_required'] ?? 'yes',
            'possession_terms' => $jsonData['possession_terms'] ?? '',
            
            // Attachments
            'attachment_financing' => $jsonData['attachment_financing'] ?? 'no',
            'attachment_tenancy' => $jsonData['attachment_tenancy'] ?? 'no',
            'attachment_manufactured_home' => $jsonData['attachment_manufactured_home'] ?? 'no',
            'attachment_sale_buyer_property' => $jsonData['attachment_sale_buyer_property'] ?? 'no',
            'attachment_addendum' => $jsonData['attachment_addendum'] ?? 'no',
            'attachment_other' => $jsonData['attachment_other'] ?? '',
            'additional_terms' => $jsonData['additional_terms'] ?? '',
            'message' => $jsonData['message'] ?? '',
            
            // Tenancy buyer response (ENUM: 'agree', 'vacant', or NULL)
            'tenancy_buyer_response' => (!empty($jsonData['tenancy_buyer_response']) && in_array($jsonData['tenancy_buyer_response'], ['agree', 'vacant'])) 
                ? $jsonData['tenancy_buyer_response'] 
                : null,
            'tenancy_seller_docs_business_days' => !empty($jsonData['tenancy_seller_docs_business_days']) ? intval($jsonData['tenancy_seller_docs_business_days']) : null,
            
            // Vacant possession details
            'tenancy_vacancy_deadline' => $dateOrNull($jsonData['tenancy_vacancy_deadline'] ?? null),
            'tenancy_remedy_extend' => $jsonData['tenancy_remedy_extend'] ?? 'no',
            'tenancy_remedy_extend_business_days' => !empty($jsonData['tenancy_remedy_extend_business_days']) ? intval($jsonData['tenancy_remedy_extend_business_days']) : null,
            'tenancy_remedy_holdback' => $jsonData['tenancy_remedy_holdback'] ?? 'no',
            'tenancy_remedy_holdback_amount' => $jsonData['tenancy_remedy_holdback_amount'] ?? '',
            'tenancy_remedy_holdback_release_business_days' => !empty($jsonData['tenancy_remedy_holdback_release_business_days']) ? intval($jsonData['tenancy_remedy_holdback_release_business_days']) : null,
            'tenancy_remedy_terminate' => $jsonData['tenancy_remedy_terminate'] ?? 'no',
            
            // Financing Schedule details - convert empty strings to null for DECIMAL/INT fields
            // Handle financing_schedule_type (can be array or comma-separated string)
            'financing_schedule_type' => (isset($jsonData['financing_schedule_type'])) 
                ? (is_array($jsonData['financing_schedule_type']) 
                    ? implode(',', $jsonData['financing_schedule_type']) 
                    : (is_string($jsonData['financing_schedule_type']) ? $jsonData['financing_schedule_type'] : ''))
                : '',
            'financing_schedule_type_other_desc' => $jsonData['financing_schedule_type_other_desc'] ?? '',
            'financing_schedule_principal' => (empty($jsonData['financing_schedule_principal']) || $jsonData['financing_schedule_principal'] === '') ? null : floatval($jsonData['financing_schedule_principal']),
            'financing_schedule_amount' => (empty($jsonData['financing_schedule_amount']) || $jsonData['financing_schedule_amount'] === '') ? null : floatval($jsonData['financing_schedule_amount']),
            'financing_schedule_interest_rate' => (empty($jsonData['financing_schedule_interest_rate']) || $jsonData['financing_schedule_interest_rate'] === '') ? null : floatval($jsonData['financing_schedule_interest_rate']),
            'financing_schedule_interest_rate_type' => $jsonData['financing_schedule_interest_rate_type'] ?? '',
            'financing_schedule_interest_rate_basis' => $jsonData['financing_schedule_interest_rate_basis'] ?? '',
            'financing_schedule_amortization_years' => (empty($jsonData['financing_schedule_amortization_years']) || $jsonData['financing_schedule_amortization_years'] === '') ? null : intval($jsonData['financing_schedule_amortization_years']),
            'financing_schedule_term' => (empty($jsonData['financing_schedule_term']) || $jsonData['financing_schedule_term'] === '') ? null : intval($jsonData['financing_schedule_term']),
            'financing_schedule_term_unit' => $jsonData['financing_schedule_term_unit'] ?? '',
            'financing_schedule_payment_schedule' => $jsonData['financing_schedule_payment_schedule'] ?? '',
            'financing_schedule_payment_schedule_other' => $jsonData['financing_schedule_payment_schedule_other'] ?? '',
            'financing_schedule_first_payment_date' => $dateOrNull($jsonData['financing_schedule_first_payment_date'] ?? null),
            'financing_schedule_prepayment_privilege' => $jsonData['financing_schedule_prepayment_privilege'] ?? '',
            'financing_schedule_prepayment_percent' => (empty($jsonData['financing_schedule_prepayment_percent']) || $jsonData['financing_schedule_prepayment_percent'] === '') ? null : floatval($jsonData['financing_schedule_prepayment_percent']),
            'financing_schedule_prepayment_other' => $jsonData['financing_schedule_prepayment_other'] ?? '',
            // Handle financing_schedule_security (can be array or JSON string)
            'financing_schedule_security' => (isset($jsonData['financing_schedule_security'])) 
                ? (is_array($jsonData['financing_schedule_security']) 
                    ? json_encode($jsonData['financing_schedule_security']) 
                    : (is_string($jsonData['financing_schedule_security']) ? $jsonData['financing_schedule_security'] : ''))
                : '',
            'financing_schedule_security_other' => $jsonData['financing_schedule_security_other'] ?? '',
            'financing_schedule_due_on_sale' => $jsonData['financing_schedule_due_on_sale'] ?? '',
            'financing_schedule_current_lender' => $jsonData['financing_schedule_current_lender'] ?? '',
            'financing_schedule_current_rate_term' => $jsonData['financing_schedule_current_rate_term'] ?? '',
            'financing_schedule_lender_consent_deadline' => $dateOrNull($jsonData['financing_schedule_lender_consent_deadline'] ?? null),
            'financing_schedule_conditions_precedent_date' => $dateOrNull($jsonData['financing_schedule_conditions_precedent_date'] ?? null),
            // Handle financing_schedule_documents_provided (can be array or JSON string)
            'financing_schedule_documents_provided' => (isset($jsonData['financing_schedule_documents_provided'])) 
                ? (is_array($jsonData['financing_schedule_documents_provided']) 
                    ? json_encode($jsonData['financing_schedule_documents_provided']) 
                    : (is_string($jsonData['financing_schedule_documents_provided']) ? $jsonData['financing_schedule_documents_provided'] : ''))
                : '',
            'financing_schedule_documents_provided_other' => $jsonData['financing_schedule_documents_provided_other'] ?? '',
            'financing_schedule_monthly_payment' => (empty($jsonData['financing_schedule_monthly_payment']) || $jsonData['financing_schedule_monthly_payment'] === '') ? null : floatval($jsonData['financing_schedule_monthly_payment']),
            'financing_schedule_lender' => $jsonData['financing_schedule_lender'] ?? '',
            'financing_schedule_notes' => $jsonData['financing_schedule_notes'] ?? '',
            
            // Buyer information
            'buyer_full_name' => $jsonData['buyer_full_name'] ?? '',
            'buyer_phone' => $jsonData['buyer_phone'] ?? '',
            'buyer_email' => $jsonData['buyer_email'] ?? '',
            'buyer_address' => $jsonData['buyer_address'] ?? '',
            // Buyer lawyer - check if buyer_lawyer_id is selected or manual input
            'buyer_lawyer_id' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown' && !empty($jsonData['buyer_lawyer_id'])) 
                ? (int)$jsonData['buyer_lawyer_id'] : null,
            'buyer_lawyer_name' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_name'] ?? '')),
            'buyer_lawyer_firm' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_firm'] ?? '')),
            'buyer_lawyer_phone' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_phone'] ?? '')),
            'buyer_lawyer_email' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_email'] ?? '')),
            'buyer_lawyer_address' => (isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'none') 
                ? '' : ((isset($jsonData['buyer_lawyer_selection_mode']) && $jsonData['buyer_lawyer_selection_mode'] === 'dropdown') 
                    ? '' : ($jsonData['buyer_lawyer_address'] ?? '')),
            'buyer_authorized_representative' => $jsonData['buyer_authorized_representative'] ?? '',
            'offer_open_until' => $dateOrNull($jsonData['offer_open_until'] ?? null),
            
            // Signature
            'buyer_signature_data' => $jsonData['buyer_signature_data'] ?? '',
            'buyer_signed_location' => $jsonData['buyer_signed_location'] ?? '',
            'buyer_initials_text' => $jsonData['buyer_initials_text'] ?? '',
            'entire_agreement_confirmed' => $jsonData['entire_agreement_confirmed'] ?? 'no',
            
            // Progress tracking
            'form_step_completed' => 7,
            'form_data_json' => $jsonData['form_data_json'] ?? '',
            'offer_status' => 'pending',
            'expires_at' => $dateOrNull($jsonData['offer_open_until'] ?? date('Y-m-d H:i:s', strtotime('+48 hours')))
        ];
        
        // Save signature image if provided
        if (!empty($fields['buyer_signature_data'])) {
            $signature_dir = '../../seller_panel/listing/file_upload/signatures/';
            if (!file_exists($signature_dir)) {
                mkdir($signature_dir, 0755, true);
            }
            
            $signature_filename = 'contract_' . time() . '_' . $buyer_id . '.png';
            $signature_path = $signature_dir . $signature_filename;
            
            $signature_base64 = preg_replace('/^data:image\/\w+;base64,/', '', $fields['buyer_signature_data']);
            $signature_decoded = base64_decode($signature_base64);
            
            if ($signature_decoded !== false) {
                file_put_contents($signature_path, $signature_decoded);
                $fields['buyer_signature'] = 'seller_panel/listing/file_upload/signatures/' . $signature_filename;
                $fields['buyer_signed_at'] = date('Y-m-d H:i:s');
            }
        }
        
        // Remove buyer_signature_data from fields (we saved it as buyer_signature)
        unset($fields['buyer_signature_data']);
        
        // Check if buyer_lawyer_id column exists
        $buyer_lawyer_id_column_exists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'offers' 
                                 AND COLUMN_NAME = 'buyer_lawyer_id'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $buyer_lawyer_id_column_exists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking buyer_lawyer_id column in create_full: " . $e->getMessage());
        }
        
        // Remove buyer_lawyer_id from fields if column doesn't exist
        if (!$buyer_lawyer_id_column_exists && isset($fields['buyer_lawyer_id'])) {
            unset($fields['buyer_lawyer_id']);
        }
        
        if ($offer_id) {
            // Update existing draft to submitted
            $updateFields = [];
            $updateValues = [];
            foreach ($fields as $key => $value) {
                // Special handling for numeric fields to prevent empty string errors
                if ($key === 'offer_amount' || $key === 'purchase_price') {
                    $value = (empty($value) || $value === '') ? 0 : floatval($value);
                }
                // Handle financing schedule numeric fields
                if (in_array($key, ['financing_schedule_amount', 'financing_schedule_interest_rate', 'financing_schedule_monthly_payment'])) {
                    if ($value === '' || $value === null) {
                        $value = null;
                    } else {
                        $value = floatval($value);
                    }
                }
                if ($key === 'financing_schedule_term') {
                    if ($value === '' || $value === null) {
                        $value = null;
                    } else {
                        $value = intval($value);
                    }
                }
                $updateFields[] = "$key = ?";
                $updateValues[] = $value;
            }
            $updateValues[] = $offer_id;
            
            $sql = "UPDATE offers SET " . implode(', ', $updateFields) . ", updated_at = NOW() WHERE offer_id = ?";
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($updateValues);
                
                $final_offer_id = $offer_id;
            } catch (PDOException $e) {
                error_log("Create full offer update error: " . $e->getMessage() . " | SQL: " . $sql);
                sendJsonResponse([
                    'success' => false,
                    'error' => 'Failed to update offer. Database error: ' . $e->getMessage(),
                    'details' => $e->getMessage(),
                    'sql_state' => $e->getCode()
                ], 500);
            }
        } else {
            // Create new offer
            $fields['post_id'] = $post_id;
            $fields['seller_id'] = $seller_id;
            $fields['buyer_id'] = $buyer_id;
            // Ensure offer_amount is a valid number, not empty string
            $purchase_price = $jsonData['purchase_price'] ?? 0;
            $fields['offer_amount'] = (empty($purchase_price) || $purchase_price === '') ? 0 : floatval($purchase_price);
            
            $columns = array_keys($fields);
            $placeholders = array_fill(0, count($fields), '?');
            
            $sql = "INSERT INTO offers (" . implode(', ', $columns) . ", created_at) 
                    VALUES (" . implode(', ', $placeholders) . ", NOW())";
            
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_values($fields));
                $final_offer_id = $pdo->lastInsertId();
            } catch (PDOException $e) {
                error_log("Full offer creation error: " . $e->getMessage());
                sendJsonResponse([
                    'success' => false,
                    'error' => 'Failed to create offer. Database error: ' . $e->getMessage()
                ], 500);
            }
        }
        
        // Ensure final_offer_id is set
        if (!isset($final_offer_id) || empty($final_offer_id)) {
            error_log("Error: final_offer_id is not set after offer creation/update");
            sendJsonResponse([
                'success' => false,
                'error' => 'Failed to create or update offer. Offer ID is missing.'
            ], 500);
        }
        
        // Generate Financing Schedule PDF if attachment_financing is 'yes'
        if (isset($fields['attachment_financing']) && $fields['attachment_financing'] === 'yes') {
            try {
                require_once __DIR__ . '/api/generate_financing_schedule_pdf.php';
                
                $financing_data = [
                    'type' => $fields['financing_schedule_type'] ?? '',
                    'type_other_desc' => $fields['financing_schedule_type_other_desc'] ?? '',
                    'principal' => $fields['financing_schedule_principal'] ?? '',
                    'amount' => $fields['financing_schedule_amount'] ?? '',
                    'interest_rate' => $fields['financing_schedule_interest_rate'] ?? '',
                    'interest_rate_type' => $fields['financing_schedule_interest_rate_type'] ?? '',
                    'interest_rate_basis' => $fields['financing_schedule_interest_rate_basis'] ?? '',
                    'amortization_years' => $fields['financing_schedule_amortization_years'] ?? '',
                    'term' => $fields['financing_schedule_term'] ?? '',
                    'term_unit' => $fields['financing_schedule_term_unit'] ?? '',
                    'payment_schedule' => $fields['financing_schedule_payment_schedule'] ?? '',
                    'payment_schedule_other' => $fields['financing_schedule_payment_schedule_other'] ?? '',
                    'first_payment_date' => $fields['financing_schedule_first_payment_date'] ?? '',
                    'prepayment_privilege' => $fields['financing_schedule_prepayment_privilege'] ?? '',
                    'prepayment_percent' => $fields['financing_schedule_prepayment_percent'] ?? '',
                    'prepayment_other' => $fields['financing_schedule_prepayment_other'] ?? '',
                    'security' => $fields['financing_schedule_security'] ?? '',
                    'security_other' => $fields['financing_schedule_security_other'] ?? '',
                    'due_on_sale' => $fields['financing_schedule_due_on_sale'] ?? '',
                    'current_lender' => $fields['financing_schedule_current_lender'] ?? '',
                    'current_rate_term' => $fields['financing_schedule_current_rate_term'] ?? '',
                    'lender_consent_deadline' => $fields['financing_schedule_lender_consent_deadline'] ?? '',
                    'conditions_precedent_date' => $fields['financing_schedule_conditions_precedent_date'] ?? '',
                    'documents_provided' => $fields['financing_schedule_documents_provided'] ?? '',
                    'documents_provided_other' => $fields['financing_schedule_documents_provided_other'] ?? '',
                    'monthly_payment' => $fields['financing_schedule_monthly_payment'] ?? '',
                    'lender' => $fields['financing_schedule_lender'] ?? '',
                    'notes' => $fields['financing_schedule_notes'] ?? ''
                ];
                
                // Start nested output buffering for PDF generation
                $ob_level = ob_get_level();
                ob_start();
                
                $pdf_result = generateFinancingSchedulePDF($pdo, $final_offer_id, $post_id, $buyer_id, $financing_data);
                
                // Clean nested output buffer
                if (ob_get_level() > $ob_level) {
                    ob_end_clean();
                }
                
                if ($pdf_result) {
                    error_log("Financing Schedule PDF generated successfully: " . $pdf_result);
                } else {
                    error_log("Failed to generate Financing Schedule PDF");
                }
            } catch (Exception $e) {
                // Clean output buffer in case of error
                $ob_level = ob_get_level();
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
                error_log("Error generating Financing Schedule PDF: " . $e->getMessage());
                // Don't fail the offer creation if PDF generation fails
            }
        }
        
        // Send notification email to seller
        try {
            require_once __DIR__ . '/../../app/mailer.php';
            
            $stmt = $pdo->prepare("SELECT title, address, price FROM post WHERE post_id = ?");
            $stmt->execute([$post_id]);
            $post_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $stmt = $pdo->prepare("SELECT user_name, email, first_name, last_name FROM user WHERE user_id = ?");
            $stmt->execute([$seller_id]);
            $seller_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($seller_info && $seller_info['email'] && $post_info) {
                $seller_name = trim($seller_info['first_name'] . ' ' . $seller_info['last_name']);
                if ($seller_name === '') $seller_name = $seller_info['user_name'];
                
                $buyer_name = $jsonData['buyer_full_name'] ?? 'A buyer';
                $offer_amount = number_format($jsonData['purchase_price'] ?? 0);
                $property_address = $post_info['address'] ?? $post_info['title'];
                
                $subject = "New Offer Received - ListLeap";
                $body = "
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                        <h2 style='color: #10b981;'>🎉 New Offer Received!</h2>
                        <p>Hello <strong>{$seller_name}</strong>,</p>
                        <p>You have received a new offer on your property listing.</p>
                        
                        <div style='background: #f0fdf4; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #10b981;'>
                            <h3 style='color: #111827; margin-top: 0;'>Property Details</h3>
                            <p style='margin: 5px 0;'><strong>Address:</strong> {$property_address}</p>
                            
                            <h3 style='color: #111827; margin-top: 20px;'>Offer Details</h3>
                            <p style='margin: 5px 0;'><strong>Buyer:</strong> {$buyer_name}</p>
                            <p style='margin: 5px 0;'><strong>Offer Amount:</strong> <span style='color: #10b981; font-size: 18px; font-weight: bold;'>\${$offer_amount}</span></p>
                        </div>
                        
                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='http://" . $_SERVER['HTTP_HOST'] . "/user/offer/offers.php?post_id={$post_id}' 
                               style='display: inline-block; padding: 14px 32px; background: #10b981; color: white; 
                                      text-decoration: none; border-radius: 8px; font-weight: 600;'>
                                View Offer Details
                            </a>
                        </div>
                        
                        <p style='color: #666; font-size: 14px;'>
                            Please review the offer and respond promptly. You can accept, reject, or make a counter offer.
                        </p>
                        
                        <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
                        <p style='color: #999; font-size: 12px;'>
                            © 2025 ListLeap. All rights reserved.
                        </p>
                    </div>
                ";
                
                send_mail($seller_info['email'], $subject, $body);
            }
        } catch (Exception $e) {
            error_log("Failed to send offer notification email: " . $e->getMessage());
        }
        
        sendJsonResponse([
            'success' => true,
            'offer_id' => $final_offer_id,
            'message' => 'Offer submitted successfully'
        ]);
        
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Invalid action'], 400);
    }
    
} catch (Exception $e) {
    // Log detailed error information
    $errorDetails = [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ];
    
    error_log('Offers API Error: ' . json_encode($errorDetails));
    
    // Send error response
    sendJsonResponse([
        'success' => false,
        'error' => 'Server error occurred',
        'message' => $e->getMessage(),
        'details' => (ini_get('display_errors') ? $errorDetails : null)
    ], 500);
} catch (Error $e) {
    // Catch PHP 7+ Errors (fatal errors)
    $errorDetails = [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ];
    
    error_log('Offers API Fatal Error: ' . json_encode($errorDetails));
    
    sendJsonResponse([
        'success' => false,
        'error' => 'Server error occurred',
        'message' => $e->getMessage(),
        'details' => (ini_get('display_errors') ? $errorDetails : null)
    ], 500);
}

