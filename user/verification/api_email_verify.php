<?php
/**
 * Email Code Verification API
 * Verifies the 6-digit code sent via email
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';
require_once __DIR__ . '/../../admin/env_admin.php';

session_start();

// 임시 세션 처리 (회원가입 중인 사용자)
if (isset($_SESSION['registration_pending']) && isset($_SESSION['temp_user_id'])) {
    $userId = $_SESSION['temp_user_id'];
} else {
    // 정상 로그인된 사용자 확인
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        exit('Not logged in');
    }
    $userId = $_SESSION['user_id'];
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$code = trim($_POST['code'] ?? '');

if (!$code) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Please enter the verification code.']);
    exit;
}

// Validate code format (6 digits)
if (!preg_match('/^\d{6}$/', $code)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Verification code must be 6 digits.']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Get user info
    $stmt = $pdo->prepare("
        SELECT user_id, email, email_verify_token, email_verify_expires 
        FROM user 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'User not found.']);
        exit;
    }
    
    if (!$user['email']) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'No email address registered.']);
        exit;
    }
    
    if (!$user['email_verify_token'] || !$user['email_verify_expires']) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'No verification code issued. Please request a new code.']);
        exit;
    }
    
    // Check if code expired
    if (new DateTime() > new DateTime($user['email_verify_expires'])) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Verification code expired. Please request a new code.']);
        exit;
    }
    
    // Verify code
    $codeHash = hash('sha256', $code . '|' . $user['email']);
    
    if ($codeHash !== $user['email_verify_token']) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid verification code. Please try again.']);
        exit;
    }
    
    // Code is valid - update user
    $updateStmt = $pdo->prepare("
        UPDATE user 
        SET email_verified = 1,
            email_verify_token = NULL,
            email_verify_expires = NULL 
        WHERE user_id = ?
    ");
    $updateStmt->execute([$user['user_id']]);
    
    // Return success JSON
    http_response_code(200);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Email verified successfully!']);
    exit;
    
} catch (Exception $e) {
    error_log("Email code verification error: " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'An error occurred. Please try again.']);
    exit;
}

