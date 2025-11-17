<?php
/**
 * Reset Password API (with Token)
 * 토큰 확인 후 새 비밀번호 저장
 */

header('Content-Type: application/json');

require_once '../../config/env_loader.php';

// POST 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$token = $_POST['token'] ?? '';
$newPassword = $_POST['new_password'] ?? '';

// 유효성 검사
if (empty($token)) {
    echo json_encode(['success' => false, 'message' => 'Token is required']);
    exit();
}

if (empty($newPassword)) {
    echo json_encode(['success' => false, 'message' => 'New password is required']);
    exit();
}

if (strlen($newPassword) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
    exit();
}

try {
    $pdo = getDBConnection();
    
    // 토큰 확인
    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare("
        SELECT user_id, password_reset_expires 
        FROM user 
        WHERE password_reset_token = ?
    ");
    $stmt->execute([$tokenHash]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset link']);
        exit();
    }
    
    // 만료 확인
    if (new DateTime() > new DateTime($user['password_reset_expires'])) {
        echo json_encode(['success' => false, 'message' => 'This reset link has expired']);
        exit();
    }
    
    // 새 비밀번호 해시화
    $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT);
    
    // 비밀번호 업데이트 및 토큰 제거
    $stmt = $pdo->prepare("
        UPDATE user 
        SET user_password = ?,
            password_reset_token = NULL,
            password_reset_expires = NULL
        WHERE user_id = ?
    ");
    
    if ($stmt->execute([$passwordHash, $user['user_id']])) {
        echo json_encode([
            'success' => true, 
            'message' => 'Password reset successfully! Redirecting to login...'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update password']);
    }
    
} catch (Exception $e) {
    error_log('Reset password API error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
}
?>
