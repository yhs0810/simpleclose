<?php
/**
 * Resend Email Verification
 * Generates a new verification token and sends email
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';
require_once __DIR__ . '/../../admin/env_admin.php';
require_once __DIR__ . '/../../app/mailer.php';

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

try {
    $pdo = getDBConnection();
    
    // Get user info
    $stmt = $pdo->prepare("
        SELECT user_id, user_name, email, email_verified 
        FROM user 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        http_response_code(404);
        exit('User not found');
    }
    
    if ($user['email_verified']) {
        header("Location: /user/verification/profile_verification.php?email=already_verified");
        exit;
    }
    
    if (!$user['email']) {
        header("Location: /user/verification/profile_verification.php?error=no_email");
        exit;
    }
    
    // Generate new verification code (6 digits)
    $verifyCode = sprintf("%06d", random_int(0, 999999));
    $codeHash = hash('sha256', $verifyCode . '|' . $user['email']);
    $expires = (new DateTime('+30 minutes'))->format('Y-m-d H:i:s');
    
    // Update user with new code
    $updateStmt = $pdo->prepare("
        UPDATE user 
        SET email_verify_token = ?, 
            email_verify_expires = ? 
        WHERE user_id = ?
    ");
    $updateStmt->execute([$codeHash, $expires, $user['user_id']]);
    
    // Send verification email
    $emailSubject = "ListLeap Email Verification Code";
    $emailBody = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <h2 style='color: #667eea;'>Hello, {$user['user_name']}!</h2>
            <p>Please verify your email address for your ListLeap account.</p>
            <p>Please enter the verification code below on our website to verify your email:</p>
            <div style='text-align: center; margin: 30px 0;'>
                <div style='background: #f3f4f6; padding: 20px; border-radius: 10px; display: inline-block;'>
                    <div style='color: #667eea; font-size: 32px; font-weight: bold; letter-spacing: 5px;'>
                        {$verifyCode}
                    </div>
                </div>
            </div>
            <p style='color: #f59e0b; font-size: 14px; text-align: center;'>
                ⏰ This code is valid for 30 minutes.
            </p>
            <p style='color: #666; font-size: 14px; text-align: center;'>
                If you did not request this code, please ignore this email.
            </p>
            <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 20px 0;'>
            <p style='color: #9ca3af; font-size: 12px;'>This email was sent automatically.</p>
        </div>
    ";
    
    try {
        send_mail($user['email'], $emailSubject, $emailBody);
        header("Location: /user/verification/profile_verification.php?check_email=1");
        exit;
    } catch (Exception $e) {
        error_log("Email sending failed: " . $e->getMessage());
        header("Location: /user/verification/profile_verification.php?error=send_failed");
        exit;
    }
    
} catch (Exception $e) {
    error_log("Resend verification error: " . $e->getMessage());
    http_response_code(500);
    exit('An error occurred. Please try again.');
}

