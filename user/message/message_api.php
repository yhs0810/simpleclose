<?php
require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

// Try to increase PHP limits for file uploads
// Note: These may not work if set at system level
@ini_set('upload_max_filesize', '100M');
@ini_set('post_max_size', '100M');
@ini_set('max_execution_time', 300);
@ini_set('max_input_time', 300);
@ini_set('memory_limit', '256M');

// Log current settings for debugging
error_log("PHP Settings - upload_max_filesize: " . ini_get('upload_max_filesize') . 
         ", post_max_size: " . ini_get('post_max_size') . 
         ", memory_limit: " . ini_get('memory_limit'));

header('Content-Type: application/json');

// Get user info
$user_info = getSafeUserInfo();
$user_id = $user_info['user_id'];

// Check if user is logged in or if it's an admin request
if (!$user_id && !isset($_GET['admin_access'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// For admin access, set a default user_id
if (!$user_id && isset($_GET['admin_access'])) {
    $user_id = 1; // Default admin user
}

try {
    $pdo = getDBConnection();

    // Handle POST request (send message)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Check if request was rejected due to size limits
        if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH'])) {
            $content_length = (int)$_SERVER['CONTENT_LENGTH'];
            $post_max_size = parseSize(ini_get('post_max_size'));
            $upload_max_filesize = parseSize(ini_get('upload_max_filesize'));
            
            if ($content_length > $post_max_size) {
                echo json_encode([
                    'success' => false, 
                    'error' => "File too large. Maximum allowed size is " . ini_get('post_max_size') . 
                              ". Your file is " . formatBytes($content_length) . 
                              ". Please contact administrator to increase server limits."
                ]);
                exit;
            }
        }
        
        // Debug logging
        error_log("POST request received - Content-Type: " . ($_SERVER['CONTENT_TYPE'] ?? 'not set'));
        error_log("POST data: " . print_r($_POST, true));
        error_log("FILES data: " . print_r($_FILES, true));
        
        // Check if this is a multipart/form-data request (file upload)
        $isFileUpload = isset($_FILES['media']);
        
        // Always try to get action from POST first, then JSON
        $action = $_POST['action'] ?? '';
        error_log("Action from POST: '$action'");
        
        if (empty($action)) {
            $input = json_decode(file_get_contents('php://input'), true);
            $action = $input['action'] ?? '';
            error_log("Action from JSON: '$action'");
        }
        
        error_log("Final action: '$action'");
        
        if ($isFileUpload) {
            // Form data request (with file)
            $conversation_id = (int)($_POST['conversation_id'] ?? 0);
            $message = trim($_POST['message'] ?? '');
            error_log("Form data - Action: '$action', Conversation: $conversation_id, Message: '$message'");
        } else {
            // JSON request (no file)
            $conversation_id = (int)($_POST['conversation_id'] ?? 0);
            $message = trim($_POST['message'] ?? '');
            if ($conversation_id === 0) {
                $input = json_decode(file_get_contents('php://input'), true);
                $conversation_id = (int)($input['conversation_id'] ?? 0);
                $message = trim($input['message'] ?? '');
            }
            error_log("JSON data - Action: '$action', Conversation: $conversation_id, Message: '$message'");
        }
        
        // If action is still empty, assume it's a send request for file uploads
        if (empty($action) && $isFileUpload) {
            $action = 'send';
            error_log("Assuming action is 'send' for file upload");
        }
        
        if ($action === 'send') {
            error_log("Send message request - Conversation: $conversation_id, Message: $message, User: $user_id, Has File: " . ($isFileUpload ? 'yes' : 'no'));
            
            // Allow empty message if there's a file attachment
            if ($conversation_id <= 0 || (empty($message) && !$isFileUpload)) {
                error_log("Invalid input - Conversation: $conversation_id, Message length: " . strlen($message) . ", Has File: " . ($isFileUpload ? 'yes' : 'no'));
                echo json_encode(['success' => false, 'error' => 'Invalid input']);
                exit;
            }
            
            // Verify user is part of this conversation
            $stmt = $pdo->prepare("
                SELECT buyer_id, seller_id 
                FROM conversations 
                WHERE conversation_id = ?
            ");
            $stmt->execute([$conversation_id]);
            $conversation = $stmt->fetch();
            
            if (!$conversation || ($conversation['buyer_id'] != $user_id && $conversation['seller_id'] != $user_id)) {
                error_log("Unauthorized access - Conversation: $conversation_id, User: $user_id, Buyer: " . ($conversation['buyer_id'] ?? 'null') . ", Seller: " . ($conversation['seller_id'] ?? 'null'));
                echo json_encode(['success' => false, 'error' => 'Unauthorized']);
                exit;
            }
            
            // Handle file upload if present
            $media_path = null;
            $media_type = null;
            
            if ($isFileUpload && isset($_FILES['media'])) {
                $file = $_FILES['media'];
                
                // Validate file upload
                if ($file['error'] === UPLOAD_ERR_OK) {
                    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'video/ogg'];
                    $file_type = $file['type'];
                    
                    if (!in_array($file_type, $allowed_types)) {
                        echo json_encode(['success' => false, 'error' => 'Invalid file type']);
                        exit;
                    }
                    
                    // Check file size (100MB limit)
                    $max_size = 100 * 1024 * 1024; // 100MB in bytes
                    if ($file['size'] > $max_size) {
                        echo json_encode(['success' => false, 'error' => 'File too large. Maximum size is 100MB.']);
                        exit;
                    }
                    
                    // Create upload directory if it doesn't exist
                    $upload_dir = __DIR__ . '/message_media/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    // Generate unique filename
                    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $filename = uniqid() . '_' . time() . '_' . substr(md5($file['name']), 0, 8) . '.' . $extension;
                    $upload_path = $upload_dir . $filename;
                    
                    // Move uploaded file
                    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                        $media_path = '/user/message/message_media/' . $filename;
                        $media_type = str_starts_with($file_type, 'image/') ? 'image' : 'video';
                        error_log("File uploaded successfully: $upload_path, Type: $media_type");
                    } else {
                        error_log("Failed to move uploaded file");
                        echo json_encode(['success' => false, 'error' => 'Failed to upload file']);
                        exit;
                    }
                } else {
                    $error_messages = [
                        UPLOAD_ERR_INI_SIZE => 'File too large (server limit exceeded)',
                        UPLOAD_ERR_FORM_SIZE => 'File too large (form limit exceeded)',
                        UPLOAD_ERR_PARTIAL => 'File upload was interrupted',
                        UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                        UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
                    ];
                    
                    $error_message = $error_messages[$file['error']] ?? 'Unknown upload error';
                    error_log("File upload error: " . $file['error'] . " - " . $error_message);
                    echo json_encode(['success' => false, 'error' => $error_message]);
                    exit;
                }
            }
            
            // Insert message with transaction to ensure data integrity
            try {
                $pdo->beginTransaction();
                
                // Prepare SQL based on whether there's a media file
                if ($media_path) {
                    $stmt = $pdo->prepare("
                        INSERT INTO messages (conversation_id, sender_id, message_text, media_path, media_type)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $result = $stmt->execute([$conversation_id, $user_id, $message, $media_path, $media_type]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO messages (conversation_id, sender_id, message_text)
                        VALUES (?, ?, ?)
                    ");
                    $result = $stmt->execute([$conversation_id, $user_id, $message]);
                }
                
                if (!$result) {
                    throw new Exception("Failed to insert message");
                }
                
                $message_id = $pdo->lastInsertId();
                
                // Update conversation last_message_at
                $stmt = $pdo->prepare("
                    UPDATE conversations 
                    SET last_message_at = NOW() 
                    WHERE conversation_id = ?
                ");
                $stmt->execute([$conversation_id]);
                
                // Commit transaction
                $pdo->commit();
                
                // Log the message for debugging
                error_log("Message sent successfully - ID: $message_id, Conversation: $conversation_id, Sender: $user_id, Text: $message, Media: $media_path");
                
                // Send email notification to recipient
                try {
                    require_once __DIR__ . '/../../app/mailer.php';
                    
                    // Determine recipient (the other person in the conversation)
                    $recipient_id = ($conversation['buyer_id'] == $user_id) 
                        ? $conversation['seller_id'] 
                        : $conversation['buyer_id'];
                    
                    // Get recipient and sender details
                    $stmt = $pdo->prepare("
                        SELECT u.email, u.user_name,
                               u.first_name, u.middle_name, u.last_name
                        FROM user u
                        WHERE u.user_id = ?
                    ");
                    $stmt->execute([$recipient_id]);
                    $recipient = $stmt->fetch();
                    
                    $stmt->execute([$user_id]);
                    $sender = $stmt->fetch();
                    
                    if ($recipient && !empty($recipient['email'])) {
                        // Format sender name
                        $sender_name_parts = array_filter([
                            $sender['first_name'],
                            $sender['middle_name'],
                            $sender['last_name']
                        ]);
                        $sender_name = !empty($sender_name_parts) 
                            ? implode(' ', $sender_name_parts) 
                            : $sender['user_name'];
                        
                        // Format recipient name
                        $recipient_name_parts = array_filter([
                            $recipient['first_name'],
                            $recipient['middle_name'],
                            $recipient['last_name']
                        ]);
                        $recipient_name = !empty($recipient_name_parts) 
                            ? implode(' ', $recipient_name_parts) 
                            : $recipient['user_name'];
                        
                        // Create email content
                        $message_preview = $message ? substr($message, 0, 100) : '[Media file]';
                        if (strlen($message) > 100) {
                            $message_preview .= '...';
                        }
                        
                        $subject = "New message from " . htmlspecialchars($sender_name) . " - ListLeap";
                        
                        $html = '
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <meta charset="UTF-8">
                            <meta name="viewport" content="width=device-width, initial-scale=1.0">
                            <style>
                                * { box-sizing: border-box; }
                                body { 
                                    font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; 
                                    line-height: 1.6; 
                                    color: #0f172a; 
                                    background: #f8fafc;
                                    margin: 0;
                                    padding: 20px;
                                }
                                .email-wrapper { 
                                    max-width: 600px; 
                                    margin: 0 auto; 
                                    background: #ffffff;
                                    border-radius: 16px;
                                    overflow: hidden;
                                    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.07);
                                }
                                .header { 
                                    background: linear-gradient(135deg, #1414B8 0%, #0e0ea3 100%); 
                                    color: white; 
                                    padding: 40px 30px; 
                                    text-align: center; 
                                }
                                .header h1 { 
                                    margin: 0; 
                                    font-size: 32px; 
                                    font-weight: 800;
                                    letter-spacing: -0.01em;
                                }
                                .header p { 
                                    margin: 8px 0 0 0; 
                                    opacity: 0.95;
                                    font-size: 16px;
                                    font-weight: 600;
                                }
                                .content { 
                                    padding: 40px 30px; 
                                }
                                .greeting { 
                                    font-size: 18px; 
                                    color: #334155; 
                                    margin-bottom: 20px;
                                }
                                .greeting strong {
                                    color: #0f172a;
                                    font-weight: 700;
                                }
                                .message-info {
                                    color: #475569;
                                    font-size: 15px;
                                    margin-bottom: 20px;
                                }
                                .message-info strong {
                                    color: #1414B8;
                                    font-weight: 600;
                                }
                                .message-box { 
                                    background: #f8fafc;
                                    border-left: 4px solid #1414B8; 
                                    padding: 20px; 
                                    margin: 25px 0; 
                                    border-radius: 8px;
                                    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
                                }
                                .message-box p { 
                                    margin: 0; 
                                    color: #0f172a; 
                                    font-size: 15px;
                                    line-height: 1.6;
                                }
                                .media-notice {
                                    background: #eef2ff;
                                    color: #1414B8;
                                    padding: 12px 16px;
                                    border-radius: 8px;
                                    font-size: 14px;
                                    margin: 20px 0;
                                    display: inline-block;
                                }
                                .button-container {
                                    text-align: center;
                                    margin: 30px 0;
                                }
                                .button { 
                                    display: inline-block; 
                                    background: #1414B8; 
                                    color: white !important; 
                                    padding: 14px 40px; 
                                    text-decoration: none; 
                                    border-radius: 10px; 
                                    font-weight: 800;
                                    font-size: 16px;
                                    box-shadow: 0 4px 12px rgba(20, 20, 184, 0.3);
                                    transition: all 0.2s ease;
                                }
                                .button:hover {
                                    background: #0e0ea3;
                                    transform: translateY(-1px);
                                }
                                .footer { 
                                    text-align: center; 
                                    padding: 30px;
                                    background: #f8fafc;
                                    border-top: 1px solid #e5e7eb;
                                }
                                .footer p { 
                                    color: #64748b; 
                                    font-size: 13px;
                                    margin: 5px 0;
                                    line-height: 1.5;
                                }
                                .divider {
                                    height: 1px;
                                    background: linear-gradient(90deg, transparent 0%, #e5e7eb 50%, transparent 100%);
                                    margin: 30px 0;
                                }
                                @media only screen and (max-width: 600px) {
                                    body { padding: 10px; }
                                    .content { padding: 30px 20px; }
                                    .header { padding: 30px 20px; }
                                    .header h1 { font-size: 24px; }
                                    .button { padding: 12px 30px; font-size: 15px; }
                                }
                            </style>
                        </head>
                        <body>
                            <div class="email-wrapper">
                                <div class="header">
                                    <h1>📬 New Message</h1>
                                    <p>ListLeap</p>
                                </div>
                                <div class="content">
                                    <p class="greeting">Hi <strong>' . htmlspecialchars($recipient_name) . '</strong>,</p>
                                    <p class="message-info">You have received a new message from <strong>' . htmlspecialchars($sender_name) . '</strong>:</p>
                                    <div class="message-box">
                                        <p>' . nl2br(htmlspecialchars($message_preview)) . '</p>
                                    </div>
                                    ' . ($media_path ? '<div class="media-notice">📎 This message includes a media attachment</div>' : '') . '
                                    <div class="button-container">
                                        <a href="' . env('APP_URL', 'http://127.0.0.1:8000') . '/user/message/message.php?conversation_id=' . $conversation_id . '" class="button">View Message</a>
                                    </div>
                                </div>
                                <div class="footer">
                                    <p><strong>This is an automated notification from ListLeap.</strong></p>
                                    <p>Please do not reply to this email.</p>
                                </div>
                            </div>
                        </body>
                        </html>';
                        
                        send_mail($recipient['email'], $subject, $html);
                        error_log("Email notification sent to: " . $recipient['email']);
                    }
                } catch (Exception $e) {
                    // Log error but don't fail the message sending
                    error_log("Failed to send email notification: " . $e->getMessage());
                }
                
                echo json_encode([
                    'success' => true,
                    'message_id' => $message_id,
                    'media_path' => $media_path,
                    'media_type' => $media_type
                ]);
            } catch (Exception $e) {
                $pdo->rollBack();
                
                // Delete uploaded file if database insert failed
                if ($media_path && file_exists($media_path)) {
                    unlink($media_path);
                }
                
                error_log("Database error when sending message: " . $e->getMessage());
                echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
                exit;
            }
        } else {
            error_log("Invalid action received: '$action'");
            echo json_encode(['success' => false, 'error' => 'Invalid action: ' . $action]);
        }
    }
    // Handle GET request (get messages)
    else if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? '';
        
        if ($action === 'get') {
            $conversation_id = (int)($_GET['conversation_id'] ?? 0);
            $since = $_GET['since'] ?? '';
            
            if ($conversation_id <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid conversation ID']);
                exit;
            }
            
            // Verify user is part of this conversation
            $stmt = $pdo->prepare("
                SELECT buyer_id, seller_id 
                FROM conversations 
                WHERE conversation_id = ?
            ");
            $stmt->execute([$conversation_id]);
            $conversation = $stmt->fetch();
            
            if (!$conversation || ($conversation['buyer_id'] != $user_id && $conversation['seller_id'] != $user_id)) {
                echo json_encode(['success' => false, 'error' => 'Unauthorized']);
                exit;
            }
            
            // Get messages
            if (!empty($since)) {
                $stmt = $pdo->prepare("
                    SELECT m.*, u.user_name as sender_name
                    FROM messages m
                    JOIN user u ON m.sender_id = u.user_id
                    WHERE m.conversation_id = ? AND m.created_at > ?
                    ORDER BY m.created_at ASC
                ");
                $stmt->execute([$conversation_id, $since]);
                error_log("Getting messages since: $since for conversation: $conversation_id");
            } else {
                $stmt = $pdo->prepare("
                    SELECT m.*, u.user_name as sender_name
                    FROM messages m
                    JOIN user u ON m.sender_id = u.user_id
                    WHERE m.conversation_id = ?
                    ORDER BY m.created_at ASC
                ");
                $stmt->execute([$conversation_id]);
                error_log("Getting all messages for conversation: $conversation_id");
            }
            
            $messages = $stmt->fetchAll();
            
            // Mark messages as read
            $stmt = $pdo->prepare("
                UPDATE messages
                SET is_read = 1
                WHERE conversation_id = ? AND sender_id != ? AND is_read = 0
            ");
            $stmt->execute([$conversation_id, $user_id]);
            
            // Log the messages for debugging
            error_log("Messages retrieved - Conversation: $conversation_id, Count: " . count($messages) . ", User: $user_id");
            foreach ($messages as $msg) {
                error_log("Retrieved message: ID=" . $msg['message_id'] . ", Sender=" . $msg['sender_id'] . " (" . $msg['sender_name'] . "), Text=" . $msg['message_text']);
            }
            
            echo json_encode([
                'success' => true,
                'messages' => $messages
            ]);
        } elseif ($action === 'mark_read') {
            $message_ids = $input['message_ids'] ?? [];
            
            if (empty($message_ids) || !is_array($message_ids)) {
                echo json_encode(['success' => false, 'error' => 'Invalid message IDs']);
                exit;
            }
            
            // Verify user has access to these messages
            $placeholders = str_repeat('?,', count($message_ids) - 1) . '?';
            $stmt = $pdo->prepare("
                SELECT m.message_id 
                FROM messages m
                JOIN conversations c ON m.conversation_id = c.conversation_id
                WHERE m.message_id IN ($placeholders)
                AND (c.buyer_id = ? OR c.seller_id = ?)
            ");
            $params = array_merge($message_ids, [$user_id, $user_id]);
            $stmt->execute($params);
            $valid_messages = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($valid_messages)) {
                echo json_encode(['success' => false, 'error' => 'No valid messages found']);
                exit;
            }
            
            // Mark messages as read
            $valid_placeholders = str_repeat('?,', count($valid_messages) - 1) . '?';
            $stmt = $pdo->prepare("
                UPDATE messages 
                SET is_read = 1 
                WHERE message_id IN ($valid_placeholders)
            ");
            $stmt->execute($valid_messages);
            
                echo json_encode(['success' => true, 'marked_count' => count($valid_messages)]);
        } elseif ($action === 'delete') {
            // Delete a message
            $message_id = (int)($_GET['message_id'] ?? 0);
            
            if ($message_id <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid message ID']);
                exit;
            }
            
            // Get message and conversation details
            $stmt = $pdo->prepare("
                SELECT m.*, c.buyer_id, c.seller_id, c.post_id
                FROM messages m
                JOIN conversations c ON m.conversation_id = c.conversation_id
                WHERE m.message_id = ?
            ");
            $stmt->execute([$message_id]);
            $message = $stmt->fetch();
            
            if (!$message) {
                echo json_encode(['success' => false, 'error' => 'Message not found']);
                exit;
            }
            
            // Check if user is the sender of this message
            if ($message['sender_id'] != $user_id) {
                echo json_encode(['success' => false, 'error' => 'You can only delete your own messages']);
                exit;
            }
            
            // Check if there are any offers in this conversation
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as offer_count
                FROM offers
                WHERE post_id = ? 
                AND (buyer_id = ? OR seller_id = ?)
            ");
            $stmt->execute([
                $message['post_id'],
                $message['buyer_id'],
                $message['seller_id']
            ]);
            $result = $stmt->fetch();
            
            if ($result['offer_count'] > 0) {
                echo json_encode([
                    'success' => false, 
                    'error' => 'Cannot delete messages after offers have been made. This conversation is part of a transaction record.'
                ]);
                exit;
            }
            
            // Delete the message
            $stmt = $pdo->prepare("DELETE FROM messages WHERE message_id = ?");
            $stmt->execute([$message_id]);
            
            // Delete associated media file if exists
            if (!empty($message['media_path'])) {
                $media_file = __DIR__ . '/../..' . $message['media_path'];
                if (file_exists($media_file)) {
                    unlink($media_file);
                }
            }
            
            echo json_encode([
                'success' => true,
                'message' => 'Message deleted successfully'
            ]);
        } elseif ($action === 'mark_conversation_read') {
            $post_id = (int)($input['post_id'] ?? 0);
            
            if ($post_id <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid post ID']);
                exit;
            }
            
            // Get conversation for this post and user
            $stmt = $pdo->prepare("
                SELECT conversation_id 
                FROM conversations 
                WHERE post_id = ? AND (buyer_id = ? OR seller_id = ?)
            ");
            $stmt->execute([$post_id, $user_id, $user_id]);
            $conversation = $stmt->fetch();
            
            if (!$conversation) {
                echo json_encode(['success' => false, 'error' => 'Conversation not found']);
                exit;
            }
            
            // Mark all messages in this conversation as read
            $stmt = $pdo->prepare("
                UPDATE messages 
                SET is_read = 1 
                WHERE conversation_id = ? AND sender_id != ?
            ");
            $stmt->execute([$conversation['conversation_id'], $user_id]);
            
            echo json_encode(['success' => true, 'conversation_id' => $conversation['conversation_id']]);
        } elseif ($action === 'check_offers') {
            // Check if conversation has any offers
            $conversation_id = (int)($_GET['conversation_id'] ?? 0);
            
            if ($conversation_id <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid conversation ID']);
                exit;
            }
            
            // Get conversation details
            $stmt = $pdo->prepare("
                SELECT buyer_id, seller_id, post_id 
                FROM conversations 
                WHERE conversation_id = ?
            ");
            $stmt->execute([$conversation_id]);
            $conversation = $stmt->fetch();
            
            if (!$conversation) {
                echo json_encode(['success' => false, 'error' => 'Conversation not found']);
                exit;
            }
            
            // Check if user is part of this conversation
            if ($conversation['buyer_id'] != $user_id && $conversation['seller_id'] != $user_id) {
                echo json_encode(['success' => false, 'error' => 'Unauthorized']);
                exit;
            }
            
            // Check if there are any offers for this conversation
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as offer_count
                FROM offers
                WHERE post_id = ? 
                AND (buyer_id = ? OR seller_id = ?)
            ");
            $stmt->execute([
                $conversation['post_id'],
                $conversation['buyer_id'],
                $conversation['seller_id']
            ]);
            $result = $stmt->fetch();
            
            echo json_encode([
                'success' => true,
                'has_offers' => $result['offer_count'] > 0,
                'offer_count' => (int)$result['offer_count']
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

// Helper functions
function parseSize($size) {
    $unit = preg_replace('/[^bkmgtpezy]/i', '', $size);
    $size = preg_replace('/[^0-9\.]/', '', $size);
    if ($unit) {
        return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
    } else {
        return round($size);
    }
}

function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}
?>

