<?php
/**
 * Email Verification Token Handler
 * Verifies user email address using token sent via email
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../admin/env_admin.php';
session_start();

$token = $_GET['token'] ?? '';

if (!$token) {
    http_response_code(400);
    exit('Missing token');
}

try {
    $pdo = getDBConnection();
    
    // Find user by token
    $stmt = $pdo->prepare("
        SELECT user_id, email_verify_expires 
        FROM user 
        WHERE email_verify_token = ?
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        http_response_code(400);
        exit('Invalid token');
    }
    
    // Check if token expired
    if (new DateTime() > new DateTime($user['email_verify_expires'])) {
        exit('Token expired. Please request a new verification email.');
    }
    
    // Update user - mark email as verified
    $updateStmt = $pdo->prepare("
        UPDATE user 
        SET email_verified = 1,
            email_verify_token = NULL,
            email_verify_expires = NULL 
        WHERE user_id = ?
    ");
    $updateStmt->execute([$user['user_id']]);
    
    // Log user in
    $_SESSION['user_id'] = $user['user_id'];
    
    // Get username for session
    $userStmt = $pdo->prepare("SELECT user_name FROM user WHERE user_id = ?");
    $userStmt->execute([$user['user_id']]);
    $userData = $userStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $_SESSION['username'] = $userData['user_name'];
        $_SESSION['login_time'] = time();
    }
    
    // Redirect to verification page
    header("Location: /user/verification/profile_verification.php?email=ok");
    exit;
    
} catch (Exception $e) {
    error_log("Email verification error: " . $e->getMessage());
    http_response_code(500);
    exit('An error occurred during verification. Please try again.');
}

