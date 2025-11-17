<?php
/**
 * Phone OTP Send API
 * Generates and sends a 6-digit OTP code via SMS
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';
require_once __DIR__ . '/../../admin/env_admin.php';
require_once __DIR__ . '/../../app/sms.php';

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

// Remove spaces, dashes, and parentheses from phone number
$phone = preg_replace('/[\s\-\(\)]/', '', $phone);

// Validate phone number format
// Accept: +16045551234, 6045551234, 604-555-1234, etc.
if (!preg_match('/^(\+?\d{1,3})?\d{8,13}$/', $phone)) {
    http_response_code(422);
    exit('Invalid phone number format.');
}

// If number doesn't start with +, add Canada/US country code (+1)
if ($phone[0] !== '+') {
    // Canadian/US number (10 digits)
    if (strlen($phone) === 10) {
        $phone = '+1' . $phone;
    } else {
        // Assume it already has country code 1
        $phone = '+' . $phone;
    }
}

try {
    $pdo = getDBConnection();
    
    // Check if email is verified first
    $stmt = $pdo->prepare("SELECT email_verified FROM user WHERE user_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user || !$user['email_verified']) {
        http_response_code(403);
        exit('Verify email first');
    }
    
    // Generate 6-digit code
    $code = random_int(100000, 999999);
    $hash = hash('sha256', $code . '|' . $phone);
    $expiresAt = (new DateTime('+10 minutes'))->format('Y-m-d H:i:s');
    
    // Store in database
    $insertStmt = $pdo->prepare("
        INSERT INTO phone_otps (user_id, phone, code_hash, expires_at) 
        VALUES (?, ?, ?, ?)
    ");
    $insertStmt->execute([$userId, $phone, $hash, $expiresAt]);
    
    // Send SMS
    try {
        send_sms($phone, "Your ListLeap verification code is: $code (expires in 10 minutes)");
        echo "OK";
    } catch (Exception $e) {
        $errorMsg = $e->getMessage();
        error_log("SMS sending failed to {$phone}: " . $errorMsg);
        
        http_response_code(500);
        
        // Provide more specific error messages
        if (strpos($errorMsg, '21608') !== false) {
            exit('Twilio error: invalid TWILIO_FROM number. Check your .env TWILIO_FROM.');
        } elseif (strpos($errorMsg, '21606') !== false) {
            exit('This number is not verified in Twilio. Free accounts can send SMS only to verified numbers.');
        } elseif (strpos($errorMsg, '20003') !== false) {
            exit('Twilio authentication failed: invalid SID or TOKEN. Check your .env.');
        } elseif (strpos($errorMsg, '21211') !== false) {
            exit('Invalid phone number: ' . $phone);
        } else {
            exit('SMS sending failed: ' . $errorMsg);
        }
    }
    
} catch (Exception $e) {
    error_log("Phone OTP send error: " . $e->getMessage());
    http_response_code(500);
    exit('An error occurred. Please try again.');
}

