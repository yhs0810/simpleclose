<?php
require_once '../../config/env_loader.php';
require_once '../../session/session_helper.php';

// Check if user is logged in
$user_info = getSafeUserInfo();
if (!$user_info) {
    die('Please log in first');
}

try {
    $pdo = getDBConnection();
    
    echo "<h2>Debug Messages for User: " . htmlspecialchars($user_info['user_name']) . "</h2>";
    
    // Get all conversations for this user
    $stmt = $pdo->prepare("
        SELECT c.*, p.title as post_title, 
               buyer.user_name as buyer_name, 
               seller.user_name as seller_name
        FROM conversations c
        JOIN posts p ON c.post_id = p.post_id
        JOIN user buyer ON c.buyer_id = buyer.user_id
        JOIN user seller ON c.seller_id = seller.user_id
        WHERE c.buyer_id = ? OR c.seller_id = ?
        ORDER BY c.created_at DESC
    ");
    $stmt->execute([$user_info['user_id'], $user_info['user_id']]);
    $conversations = $stmt->fetchAll();
    
    echo "<h3>Conversations:</h3>";
    foreach ($conversations as $conv) {
        echo "<div style='border: 1px solid #ccc; margin: 10px; padding: 10px;'>";
        echo "<strong>Conversation ID:</strong> " . $conv['conversation_id'] . "<br>";
        echo "<strong>Post:</strong> " . htmlspecialchars($conv['post_title']) . "<br>";
        echo "<strong>Buyer:</strong> " . htmlspecialchars($conv['buyer_name']) . "<br>";
        echo "<strong>Seller:</strong> " . htmlspecialchars($conv['seller_name']) . "<br>";
        echo "<strong>Last Message:</strong> " . $conv['last_message_at'] . "<br>";
        
        // Get messages for this conversation
        $stmt2 = $pdo->prepare("
            SELECT m.*, u.user_name as sender_name
            FROM messages m
            JOIN user u ON m.sender_id = u.user_id
            WHERE m.conversation_id = ?
            ORDER BY m.created_at ASC
        ");
        $stmt2->execute([$conv['conversation_id']]);
        $messages = $stmt2->fetchAll();
        
        echo "<strong>Messages (" . count($messages) . "):</strong><br>";
        foreach ($messages as $msg) {
            echo "&nbsp;&nbsp;- " . htmlspecialchars($msg['sender_name']) . ": " . htmlspecialchars($msg['message_text']) . " (" . $msg['created_at'] . ")<br>";
        }
        echo "</div>";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
