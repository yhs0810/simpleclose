<?php
/**
 * Password Reset API
 * 비밀번호 리셋 링크 발송
 */

require_once '../config/env_loader.php';
require_once '../app/mailer.php';

// POST 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: reset_password.php');
    exit();
}

$identifier = trim($_POST['identifier'] ?? '');

// 유효성 검사
if (empty($identifier)) {
    header('Location: reset_password.php?error=empty');
    exit();
}

try {
    $pdo = getDBConnection();
    
    // 이메일 형식인지 확인
    $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);
    
    // 사용자 정보 가져오기 (username 또는 email로 검색)
    if ($isEmail) {
        $stmt = $pdo->prepare("SELECT user_id, user_name, email FROM user WHERE email = ?");
    } else {
        $stmt = $pdo->prepare("SELECT user_id, user_name, email FROM user WHERE user_name = ?");
    }
    
    $stmt->execute([$identifier]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user || empty($user['email'])) {
        header('Location: reset_password.php?error=not_found');
        exit();
    }
    
    $user_id = $user['user_id'];
    $username = $user['user_name'];
    $email = $user['email'];
    
    // 리셋 토큰 생성 (64자 랜덤 문자열)
    $resetToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $resetToken);
    $expires = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');
    
    // 토큰 저장
    $stmt = $pdo->prepare("
        UPDATE user 
        SET password_reset_token = ?, 
            password_reset_expires = ?
        WHERE user_id = ?
    ");
    
    if (!$stmt->execute([$tokenHash, $expires, $user_id])) {
        header('Location: reset_password.php?error=db_error');
        exit();
    }
    
    // 리셋 링크 생성
    $resetLink = "http://" . $_SERVER['HTTP_HOST'] . "/user/profile/reset_password.php?token=" . urlencode($resetToken);
    
    // 이메일 발송
    $subject = "Password Reset Request - Listleap";
    $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <h2 style='color: #3B82F6;'>Password Reset Request</h2>
            <p>Hello <strong>{$username}</strong>,</p>
            <p>We received a request to reset your password for your Listleap account.</p>
            <p>Click the button below to set a new password:</p>
            <div style='text-align: center; margin: 30px 0;'>
                <a href='{$resetLink}' 
                   style='display: inline-block; padding: 14px 32px; background: #3B82F6; color: white; 
                          text-decoration: none; border-radius: 8px; font-weight: 600;'>
                    Reset Password
                </a>
            </div>
            <p>Or copy and paste this link into your browser:</p>
            <p style='word-break: break-all; color: #666;'>{$resetLink}</p>
            <p style='color: #ef4444; font-weight: 600; margin-top: 20px;'>
                ⚠️ This link will expire in 1 hour.
            </p>
            <p style='color: #666; font-size: 14px; margin-top: 30px;'>
                If you didn't request this password reset, please ignore this email. 
                Your password will remain unchanged.
            </p>
            <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
            <p style='color: #999; font-size: 12px;'>
                © 2025 Listleap. All rights reserved.
            </p>
        </div>
    ";
    
    try {
        send_mail($email, $subject, $body);
        header('Location: reset_password.php?sent=success');
        exit();
    } catch (Exception $e) {
        error_log('Password reset email sending error: ' . $e->getMessage());
        header('Location: reset_password.php?error=send_failed');
        exit();
    }
    
} catch (Exception $e) {
    error_log('Password reset error: ' . $e->getMessage());
    header('Location: reset_password.php?error=unknown');
    exit();
}
?>

