<?php
/**
 * Phone OTP Verification API
 * Verifies the 6-digit OTP code sent via SMS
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

$phone = trim($_POST['phone'] ?? '');
$code  = trim($_POST['code'] ?? '');

if (!$phone || !$code) {
    http_response_code(422);
    exit('Missing phone or code');
}

// Normalize phone same as sending API
$phone = preg_replace('/[\s\-\(\)]/', '', $phone);
if (!preg_match('/^(\+?\d{1,3})?\d{8,13}$/', $phone)) {
    http_response_code(200);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Invalid phone number format.']);
    exit;
}
if ($phone[0] !== '+') {
    if (strlen($phone) === 10) {
        $phone = '+1' . $phone;
    } else {
        $phone = '+' . $phone;
    }
}

try {
    $pdo = getDBConnection();
    
    // Get the most recent OTP for this user and phone
    $stmt = $pdo->prepare("
        SELECT * FROM phone_otps 
        WHERE user_id = ? AND phone = ? 
        ORDER BY id DESC 
        LIMIT 1
    ");
    $stmt->execute([$userId, $phone]);
    $otp = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$otp) {
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'No OTP found']);
        exit;
    }
    
    // Check if OTP expired
    if (new DateTime() > new DateTime($otp['expires_at'])) {
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Code expired. Please request a new code.']);
        exit;
    }
    
    // Check if too many attempts
    if ($otp['attempts'] >= 5) {
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Too many failed attempts. Please request a new code.']);
        exit;
    }
    
    // Verify code
    $hash = hash('sha256', $code . '|' . $phone);
    
    if ($hash !== $otp['code_hash']) {
        // Increment attempts
        $updateStmt = $pdo->prepare("UPDATE phone_otps SET attempts = attempts + 1 WHERE id = ?");
        $updateStmt->execute([$otp['id']]);
        
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid code']);
        exit;
    }
    
    // Code is valid - update user
    $updateUserStmt = $pdo->prepare("
        UPDATE user 
        SET phone = ?, 
            phone_verified = 1,
            registration_status = 'completed'
        WHERE user_id = ?
    ");
    $updateUserStmt->execute([$phone, $userId]);
    
    // Delete used OTP
    $deleteStmt = $pdo->prepare("DELETE FROM phone_otps WHERE id = ?");
    $deleteStmt->execute([$otp['id']]);
    
    // Success JSON
    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
    
} catch (Exception $e) {
    error_log("Phone verification error: " . $e->getMessage());
    http_response_code(500);
    exit('An error occurred. Please try again.');
}

