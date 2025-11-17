<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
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
        // Create a new showing request
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        // Log received data for debugging
        error_log('=== Create Showing Request ===');
        error_log('Received data: ' . json_encode($data));
        error_log('User ID: ' . $user_id);
        
        $post_id = $data['post_id'] ?? 0;
        $conversation_id = $data['conversation_id'] ?? 0;
        $seller_id = $data['seller_id'] ?? 0;
        $seller_name = $data['seller_name'] ?? '';
        $slot = $data['slot'] ?? '';
        $message = $data['message'] ?? '';
        
        error_log("post_id: $post_id, conversation_id: $conversation_id, seller_id: $seller_id, slot: $slot");
        
        // Validate required fields (conversation_id is optional - will be created if missing)
        if (!$post_id || !$seller_id || !$slot) {
            $missing = [];
            if (!$post_id) $missing[] = 'post_id';
            if (!$seller_id) $missing[] = 'seller_id';
            if (!$slot) $missing[] = 'slot';
            
            $error_msg = 'Missing required fields: ' . implode(', ', $missing);
            error_log('ERROR: ' . $error_msg);
            echo json_encode(['success' => false, 'error' => $error_msg]);
            exit;
        }
        
        // If conversation_id is not provided, create or find a conversation
        if (!$conversation_id) {
            error_log('No conversation_id provided, creating/finding conversation...');
            
            // Try to find existing conversation
            $stmt = $pdo->prepare("
                SELECT conversation_id FROM conversations 
                WHERE post_id = ? AND buyer_id = ? AND seller_id = ?
                LIMIT 1
            ");
            $stmt->execute([$post_id, $user_id, $seller_id]);
            $existing_conv = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing_conv) {
                $conversation_id = $existing_conv['conversation_id'];
                error_log("Found existing conversation_id: $conversation_id");
            } else {
                // Create new conversation
                $stmt = $pdo->prepare("
                    INSERT INTO conversations (post_id, buyer_id, seller_id, created_at)
                    VALUES (?, ?, ?, NOW())
                ");
                $stmt->execute([$post_id, $user_id, $seller_id]);
                $conversation_id = $pdo->lastInsertId();
                error_log("Created new conversation_id: $conversation_id");
            }
        }
        
        // Get buyer info
        $stmt = $pdo->prepare("SELECT user_name FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $buyer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$buyer) {
            error_log('ERROR: Buyer not found for user_id: ' . $user_id);
            echo json_encode(['success' => false, 'error' => 'Buyer not found']);
            exit;
        }
        
        error_log('Buyer found: ' . $buyer['user_name']);
        
        // Check for existing active showing requests for this post (same property)
        // Buyer cannot have multiple schedules for the same property
        $stmt = $pdo->prepare("
            SELECT id, slot_full_text, status FROM showing_requests 
            WHERE post_id = ? 
            AND buyer_id = ? 
            AND status IN ('pending', 'accepted')
            LIMIT 1
        ");
        $stmt->execute([$post_id, $user_id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing) {
            $status_text = $existing['status'] === 'accepted' ? 'confirmed' : $existing['status'];
            error_log("ERROR: Buyer already has a $status_text showing for this property (ID: {$existing['id']})");
            echo json_encode([
                'success' => false, 
                'error' => 'You already have a showing scheduled for this property. Please cancel your existing showing before booking a new time.',
                'existing_request' => [
                    'id' => $existing['id'],
                    'slot' => $existing['slot_full_text'],
                    'status' => $existing['status']
                ]
            ]);
            exit;
        }
        
        // Parse slot to extract date and time
        // Format: "Tuesday, November 11, 2025 2:00 PM"
        $slot_parts = explode(' ', $slot);
        $slot_date = date('Y-m-d'); // Default to today, will be parsed properly
        $slot_time = end($slot_parts); // Get the time part
        
        // Insert new request - auto-accept (no seller approval needed)
        // Set seller_notification_seen to FALSE so seller gets notified
        $stmt = $pdo->prepare("
            INSERT INTO showing_requests 
            (post_id, conversation_id, buyer_id, buyer_name, seller_id, seller_name, 
             slot_date, slot_time, slot_full_text, message, status, seller_notification_seen, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'accepted', FALSE, NOW())
        ");
        
        error_log('Inserting showing request...');
        error_log("Values: post_id=$post_id, conv_id=$conversation_id, buyer_id=$user_id, buyer_name={$buyer['user_name']}, seller_id=$seller_id, seller_name=$seller_name");
        
        $stmt->execute([
            $post_id,
            $conversation_id,
            $user_id,
            $buyer['user_name'],
            $seller_id,
            $seller_name,
            $slot_date,
            $slot_time,
            $slot,
            $message
        ]);
        
        error_log('Insert successful!');
        
        $request_id = $pdo->lastInsertId();
        
        echo json_encode([
            'success' => true,
            'request_id' => $request_id,
            'message' => 'Showing request created'
        ]);
        
    } elseif ($action === 'load') {
        // Load showing requests for a conversation or post
        $conversation_id = $_GET['conversation_id'] ?? 0;
        $post_id = $_GET['post_id'] ?? 0;
        $buyer_id = $_GET['buyer_id'] ?? 0;
        
        // Priority: If buyer_id and post_id are provided, check for that buyer's requests on that post
        if ($buyer_id && $post_id) {
            $stmt = $pdo->prepare("
                SELECT * FROM showing_requests 
                WHERE post_id = ? AND buyer_id = ?
                ORDER BY created_at ASC
            ");
            $stmt->execute([$post_id, $buyer_id]);
        } elseif ($conversation_id) {
            $stmt = $pdo->prepare("
                SELECT * FROM showing_requests 
                WHERE conversation_id = ? 
                ORDER BY created_at ASC
            ");
            $stmt->execute([$conversation_id]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
            exit;
        }
        
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Convert to expected format
        $formatted_requests = array_map(function($req) {
            return [
                'id' => (int)$req['id'],
                'postId' => (int)$req['post_id'],
                'conversationId' => (int)$req['conversation_id'],
                'buyerId' => (int)$req['buyer_id'],
                'buyerName' => $req['buyer_name'],
                'sellerId' => (int)$req['seller_id'],
                'sellerName' => $req['seller_name'],
                'slot' => $req['slot_full_text'],
                'message' => $req['message'],
                'status' => $req['status'],
                'notificationSeen' => (bool)$req['notification_seen'],
                'sellerNotificationSeen' => (bool)$req['seller_notification_seen'],
                'rescheduleRequested' => (bool)$req['reschedule_requested'],
                'cancellationRequested' => (bool)$req['cancellation_requested'],
                'sellerRescheduleProposed' => (bool)$req['seller_reschedule_proposed'],
                'cancelledBy' => $req['cancelled_by'],
                'createdAt' => $req['created_at'],
                'updatedAt' => $req['updated_at']
            ];
        }, $requests);
        
        echo json_encode([
            'success' => true,
            'requests' => $formatted_requests
        ]);
        
    } elseif ($action === 'update_status') {
        // Update request status (accept/decline/cancel)
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        $request_id = $data['request_id'] ?? 0;
        $status = $data['status'] ?? '';
        
        if (!$request_id || !in_array($status, ['accepted', 'declined', 'cancelled', 'pending'])) {
            echo json_encode(['success' => false, 'error' => 'Invalid data']);
            exit;
        }
        
        // Get request to verify permissions
        $stmt = $pdo->prepare("SELECT * FROM showing_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) {
            echo json_encode(['success' => false, 'error' => 'Request not found']);
            exit;
        }
        
        // Verify user has permission (must be buyer or seller)
        if ($user_id != $request['buyer_id'] && $user_id != $request['seller_id']) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Determine who cancelled/changed the status
        $cancelled_by = null;
        if ($status === 'cancelled') {
            $cancelled_by = ($user_id == $request['buyer_id']) ? 'buyer' : 'seller';
        }
        
        // Update status
        // Notify the other party when status changes:
        // - If buyer changes status → notify seller
        // - If seller changes status → notify buyer
        $is_buyer = ($user_id == $request['buyer_id']);
        
        if ($is_buyer) {
            // Buyer updated → notify seller
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET status = ?, cancelled_by = ?, updated_at = NOW(), 
                    seller_notification_seen = FALSE
                WHERE id = ?
            ");
            $stmt->execute([$status, $cancelled_by, $request_id]);
        } else {
            // Seller updated → notify buyer
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET status = ?, cancelled_by = ?, updated_at = NOW(), 
                    notification_seen = FALSE
                WHERE id = ?
            ");
            $stmt->execute([$status, $cancelled_by, $request_id]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Status updated'
        ]);
        
    } elseif ($action === 'update') {
        // Update request details (slot, message)
        // IMPORTANT: This action does NOT change the status
        // If buyer updates a confirmed (accepted) showing, it remains confirmed
        // This allows buyers to reschedule without requiring seller approval again
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        $request_id = $data['request_id'] ?? 0;
        $slot = $data['slot'] ?? '';
        $message = $data['message'] ?? '';
        
        if (!$request_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid request_id']);
            exit;
        }
        
        // Get request to verify it's the buyer
        $stmt = $pdo->prepare("SELECT buyer_id, status FROM showing_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request || $request['buyer_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Get old schedule info before updating
        $stmt = $pdo->prepare("SELECT slot_full_text, post_id, buyer_id, seller_id FROM showing_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $old_request = $stmt->fetch(PDO::FETCH_ASSOC);
        $old_slot = $old_request['slot_full_text'];
        $post_id = $old_request['post_id'];
        $seller_id = $old_request['seller_id'];
        
        // Parse slot for date/time
        $slot_parts = explode(' ', $slot);
        $slot_date = date('Y-m-d');
        $slot_time = end($slot_parts);
        
        // Update request - status remains unchanged
        // This means 'accepted' stays 'accepted', 'pending' stays 'pending'
        // Notify seller when buyer updates the showing
        $stmt = $pdo->prepare("
            UPDATE showing_requests 
            SET slot_date = ?, slot_time = ?, slot_full_text = ?, message = ?, 
                updated_at = NOW(), notification_seen = FALSE, seller_notification_seen = FALSE
            WHERE id = ?
        ");
        $stmt->execute([$slot_date, $slot_time, $slot, $message, $request_id]);
        
        // Get or create conversation for this showing request
        $stmt = $pdo->prepare("
            SELECT conversation_id FROM conversations 
            WHERE post_id = ? AND buyer_id = ? AND seller_id = ?
        ");
        $stmt->execute([$post_id, $user_id, $seller_id]);
        $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($conversation) {
            $conversation_id = $conversation['conversation_id'];
            
            // Insert system message about schedule change
            $system_message = json_encode([
                'type' => 'schedule_update',
                'old_schedule' => $old_slot,
                'new_schedule' => $slot,
                'updated_by' => 'buyer',
                'timestamp' => date('Y-m-d H:i:s')
            ]);
            
            $stmt = $pdo->prepare("
                INSERT INTO messages (conversation_id, sender_id, message_text, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$conversation_id, $user_id, $system_message]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Request updated',
            'status_maintained' => $request['status'] // Return current status to confirm it wasn't changed
        ]);
        
    } elseif ($action === 'delete') {
        // Cancel a request (mark as cancelled instead of deleting)
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        $request_id = $data['request_id'] ?? $_POST['request_id'] ?? $_GET['request_id'] ?? 0;
        
        if (!$request_id) {
            error_log('Delete action - no request_id found. Data: ' . json_encode($data));
            echo json_encode(['success' => false, 'error' => 'Invalid request_id']);
            exit;
        }
        
        error_log('Delete action - request_id: ' . $request_id);
        
        // Get request to verify it's the buyer or seller
        $stmt = $pdo->prepare("SELECT buyer_id, seller_id FROM showing_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request || ($request['buyer_id'] != $user_id && $request['seller_id'] != $user_id)) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Determine who cancelled
        $cancelled_by = ($user_id == $request['buyer_id']) ? 'buyer' : 'seller';
        
        // Notify the other party:
        // - If buyer cancels → notify seller (seller_notification_seen = FALSE)
        // - If seller cancels → notify buyer (notification_seen = FALSE)
        if ($cancelled_by === 'buyer') {
            // Buyer cancelled → notify seller
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET status = 'cancelled', cancelled_by = ?, updated_at = NOW(), 
                    seller_notification_seen = FALSE
                WHERE id = ?
            ");
            $stmt->execute([$cancelled_by, $request_id]);
        } else {
            // Seller cancelled → notify buyer
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET status = 'cancelled', cancelled_by = ?, updated_at = NOW(), 
                    notification_seen = FALSE
                WHERE id = ?
            ");
            $stmt->execute([$cancelled_by, $request_id]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Request cancelled'
        ]);
        
    } elseif ($action === 'mark_seen') {
        // Mark notifications as seen
        $conversation_id = $_POST['conversation_id'] ?? $_GET['conversation_id'] ?? 0;
        
        if (!$conversation_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid conversation_id']);
            exit;
        }
        
        // Get conversation to determine if user is buyer or seller
        $stmt = $pdo->prepare("
            SELECT buyer_id, seller_id FROM conversations WHERE conversation_id = ?
        ");
        $stmt->execute([$conversation_id]);
        $conv = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$conv) {
            echo json_encode(['success' => false, 'error' => 'Conversation not found']);
            exit;
        }
        
        $is_buyer = ($user_id == $conv['buyer_id']);
        $is_seller = ($user_id == $conv['seller_id']);
        
        if ($is_buyer) {
            // Mark buyer notifications as seen
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET notification_seen = TRUE
                WHERE conversation_id = ? 
                AND buyer_id = ?
                AND status IN ('accepted', 'declined')
            ");
            $stmt->execute([$conversation_id, $user_id]);
        } elseif ($is_seller) {
            // Mark seller notifications as seen
            $stmt = $pdo->prepare("
                UPDATE showing_requests 
                SET seller_notification_seen = TRUE
                WHERE conversation_id = ? 
                AND seller_id = ?
            ");
            $stmt->execute([$conversation_id, $user_id]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Marked as seen'
        ]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log('Showing Request API Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
}

