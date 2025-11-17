<?php
/**
 * ListLeap - Publish Listing API
 * Publishes a draft listing
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

/**
 * Send invitation email to manually entered lawyer
 */
function sendLawyerInvitationEmail($lawyer_data, $post) {
    try {
        $to = $lawyer_data['work_email'] ?? '';
        $subject = 'Invitation to Join SimpleClose - Listing #' . $post['post_id'];
        $lawyer_name = $lawyer_data['lawyer_name'] ?? 'Lawyer';
        $firm_name = $lawyer_data['firm_name'] ?? '';
        
        $message = "Dear " . htmlspecialchars($lawyer_name) . ",\n\n";
        $message .= "You have been designated as the trust holder/lawyer for a property listing on SimpleClose.\n\n";
        $message .= "Property Details:\n";
        $message .= "- Address: " . htmlspecialchars($post['address'] ?? 'N/A') . "\n";
        $message .= "- Price: CA$" . number_format($post['price'] ?? 0, 2) . "\n";
        $message .= "- Listing ID: #" . $post['post_id'] . "\n\n";
        $message .= "To access and manage this listing, please register for a SimpleClose lawyer account.\n\n";
        $message .= "Registration Link: " . (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . "/lawyer/register.php?invite_token=" . generateInviteToken($post['post_id'], $lawyer_data['work_email']) . "\n\n";
        $message .= "If you have any questions, please contact SimpleClose support.\n\n";
        $message .= "Best regards,\n";
        $message .= "SimpleClose Team";
        
        $headers = "From: SimpleClose <noreply@simpleclose.com>\r\n";
        $headers .= "Reply-To: support@simpleclose.com\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        
        return mail($to, $subject, $message, $headers);
        
    } catch (Exception $e) {
        error_log("Error sending lawyer invitation email: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate invite token for lawyer registration
 */
function generateInviteToken($post_id, $email) {
    // Simple token generation - in production, use a more secure method
    return base64_encode($post_id . ':' . $email . ':' . time());
}

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Get JSON data if sent as JSON
    $input = file_get_contents('php://input');
    $jsonData = json_decode($input, true);
    
    // Get post_id from either JSON or POST
    $postId = sanitizeNumeric($jsonData['post_id'] ?? $_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Verify ownership and get post data
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$postId, $userId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        sendError('Post not found', 404);
    }
    
    // Validate required fields
    $errors = [];
    
    if (empty($post['property_type'])) $errors[] = 'Property type';
    if (empty($post['area']) || $post['area'] < 100) $errors[] = 'Area (min 100 sqft)';
    if (empty($post['address'])) $errors[] = 'Address';
    if (empty($post['title'])) $errors[] = 'Title';
    if (empty($post['description'])) $errors[] = 'Description';
    if (empty($post['price']) || $post['price'] < 10000) $errors[] = 'Price (min CA$10,000)';
    if (empty($post['plan_type'])) $errors[] = 'Pricing plan';
    
    // Check minimum photos
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM post_images WHERE post_id = ?");
    $stmt->execute([$postId]);
    $photoCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    if ($photoCount < 5) {
        $errors[] = 'Minimum 5 photos';
    }
    
    if (!empty($errors)) {
        sendError('Cannot publish. Missing: ' . implode(', ', $errors), 400);
    }
    
    // Update status to under_review (pending admin approval)
    $stmt = $pdo->prepare("
        UPDATE post SET 
            listing_status = 'under_review',
            status = 'pending',
            published_at = NOW(),
            updated_at = NOW()
        WHERE post_id = ? AND user_id = ?
    ");
    $stmt->execute([$postId, $userId]);
    
    // Handle lawyer_stub creation if manual lawyer is selected
    if (empty($post['lawyer_id']) && !empty($post['manual_lawyer_info'])) {
        // Parse manual lawyer info
        $manual_lawyer_data = json_decode($post['manual_lawyer_info'], true);
        
        if ($manual_lawyer_data && !empty($manual_lawyer_data['work_email'])) {
            // Check if lawyer_stub table exists
            $lawyer_stub_table_exists = false;
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.TABLES 
                                     WHERE TABLE_SCHEMA = DATABASE() 
                                     AND TABLE_NAME = 'lawyer_stub'");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $lawyer_stub_table_exists = ($result['cnt'] > 0);
            } catch (Exception $e) {
                error_log("Error checking lawyer_stub table: " . $e->getMessage());
            }
            
            if (!$lawyer_stub_table_exists) {
                // Create lawyer_stub table if it doesn't exist
                try {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS lawyer_stub (
                        stub_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        post_id INT UNSIGNED NOT NULL,
                        firm_name VARCHAR(255) NOT NULL,
                        lawyer_name VARCHAR(255) NOT NULL,
                        work_email VARCHAR(255) NOT NULL,
                        phone VARCHAR(50),
                        province VARCHAR(100),
                        contact_window VARCHAR(100),
                        office_address VARCHAR(500),
                        status ENUM('pending', 'invited', 'registered') DEFAULT 'pending',
                        invited_at DATETIME DEFAULT NULL,
                        registered_at DATETIME DEFAULT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (stub_id),
                        INDEX idx_post_id (post_id),
                        INDEX idx_status (status),
                        INDEX idx_email (work_email),
                        FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                    $lawyer_stub_table_exists = true;
                } catch (Exception $e) {
                    error_log("Error creating lawyer_stub table: " . $e->getMessage());
                }
            }
            
            if ($lawyer_stub_table_exists) {
                // Check if stub already exists for this post
                $stmt = $pdo->prepare("SELECT stub_id, status FROM lawyer_stub WHERE post_id = ?");
                $stmt->execute([$postId]);
                $existing_stub = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$existing_stub) {
                    // Create new lawyer_stub record
                    $stmt = $pdo->prepare("
                        INSERT INTO lawyer_stub 
                        (post_id, firm_name, lawyer_name, work_email, phone, province, contact_window, office_address, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                    ");
                    $stmt->execute([
                        $postId,
                        $manual_lawyer_data['firm_name'] ?? '',
                        $manual_lawyer_data['lawyer_name'] ?? '',
                        $manual_lawyer_data['work_email'] ?? '',
                        $manual_lawyer_data['phone'] ?? '',
                        $manual_lawyer_data['province'] ?? '',
                        $manual_lawyer_data['contact_window'] ?? '',
                        $manual_lawyer_data['office_address'] ?? ''
                    ]);
                    $stub_id = $pdo->lastInsertId();
                    
                    // Send invitation email
                    $email_sent = sendLawyerInvitationEmail($manual_lawyer_data, $post);
                    
                    if ($email_sent) {
                        // Update status to 'invited'
                        $stmt = $pdo->prepare("
                            UPDATE lawyer_stub 
                            SET status = 'invited', invited_at = NOW() 
                            WHERE stub_id = ?
                        ");
                        $stmt->execute([$stub_id]);
                    }
                } elseif ($existing_stub['status'] === 'pending') {
                    // Resend invitation if still pending
                    $email_sent = sendLawyerInvitationEmail($manual_lawyer_data, $post);
                    
                    if ($email_sent) {
                        $stmt = $pdo->prepare("
                            UPDATE lawyer_stub 
                            SET status = 'invited', invited_at = NOW() 
                            WHERE stub_id = ?
                        ");
                        $stmt->execute([$existing_stub['stub_id']]);
                    }
                }
            }
        }
    }
    
    // Clear draft session
    unset($_SESSION['draft_post_id']);
    
    sendSuccess('Listing submitted for review. Admin will review and approve shortly.', [
        'post_id' => $postId,
        'status' => 'under_review'
    ]);
    
} catch (PDOException $e) {
    logError('Publish database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'post_id' => $postId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    logError('Publish error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
