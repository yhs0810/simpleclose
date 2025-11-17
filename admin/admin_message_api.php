<?php
/**
 * Admin Message API
 * 관리자용 메시지 조회 API
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'env_admin.php';

header('Content-Type: application/json');

// Get user info
$user_info = [];
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure admin session
$user_info['username'] = $_SESSION['username'] ?? 'admin';
$user_info['user_type'] = $_SESSION['user_type'] ?? 'admin';
$user_info['user_id'] = $_SESSION['user_id'] ?? 1;

// Check if admin is logged in (temporarily allow for testing)
if (!$user_info['user_id']) {
    // For testing purposes, set default admin
    $user_info['user_id'] = 1;
    $user_info['user_type'] = 'admin';
    $user_info['username'] = 'admin';
}

try {
    $pdo = getDBConnection();
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? '';
        $conversation_id = intval($_GET['conversation_id'] ?? 0);
        
        if ($action === 'get' && $conversation_id > 0) {
            // Get messages for a specific conversation
            $stmt = $pdo->prepare("
                SELECT m.*, u.user_name as sender_name
                FROM messages m
                JOIN user u ON m.sender_id = u.user_id
                WHERE m.conversation_id = :conversation_id
                ORDER BY m.created_at ASC
            ");
            $stmt->execute([':conversation_id' => $conversation_id]);
            $messages = $stmt->fetchAll();
            
            echo json_encode([
                'success' => true,
                'messages' => $messages
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'error' => 'Invalid parameters'
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Method not allowed'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
