<?php
require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';

session_start();

// 회원가입 직후 또는 로그인 사용자만 접근하도록(없어도 문제 없지만 가벼운 가드)
if (!isset($_SESSION['registration_pending']) && !isset($_SESSION['user_id'])) {
    header('Location: /user/login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification Intro - ListLeap</title>
    <link rel="stylesheet" href="../../css/index.css">
    <link rel="stylesheet" href="css/profile_verification.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <header class="header">
        <div class="header-container">
            <a class="brand" href="../../index.php">
                <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high"/>
            </a>
            <a href="../../index.php" class="back-link">← Back to Home</a>
        </div>
    </header>

    <main class="verification-main">
        <div class="verification-container">
            <div class="verification-card" style="text-align:center;">
                <div class="verification-header">
                    <div class="verification-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 1L3 5V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V5L12 1Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 12L11 14L15 10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <h1>Verification & Safety</h1>
                    <p>Complete your account verification</p>
                </div>

                <div class="section" style="margin-top:24px; text-align:center; background: rgba(255, 255, 255, 0.9);">
                    <div style="display: flex; justify-content: center; align-items: center; gap: 16px; margin-bottom: 32px;">
                        <div style="width: 80px; height: 80px; background: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 8px 24px rgba(59, 130, 246, 0.3);">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M12 1L3 5V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V5L12 1Z" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M9 12L11 14L15 10" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </div>
                        <div style="text-align: left;">
                            <h2 style="font-size: 22px; font-weight: 700; color: #1f2937; margin: 0 0 4px 0;">Secure Encryption</h2>
                            <p style="color: #6b7280; margin: 0; font-size: 14px;">Your data is encrypted and securely protected</p>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 16px; justify-content: center; margin-bottom: 28px; flex-wrap: wrap;">
                        <div style="background: #fff; border: 2px solid #e5e7eb; border-radius: 12px; padding: 16px 20px; min-width: 140px; text-align: center;">
                            <div style="width: 36px; height: 36px; background: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px;">
                                <span style="color: white; font-weight: 700; font-size: 18px;">1</span>
                            </div>
                            <strong style="display: block; color: #1f2937; font-size: 15px;">Email verification</strong>
                        </div>
                        
                        <div style="background: #fff; border: 2px solid #e5e7eb; border-radius: 12px; padding: 16px 20px; min-width: 140px; text-align: center;">
                            <div style="width: 36px; height: 36px; background: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px;">
                                <span style="color: white; font-weight: 700; font-size: 18px;">2</span>
                            </div>
                            <strong style="display: block; color: #1f2937; font-size: 15px;">Phone verification</strong>
                        </div>
                        
                        <div style="background: #fff; border: 2px solid #e5e7eb; border-radius: 12px; padding: 16px 20px; min-width: 140px; text-align: center;">
                            <div style="width: 36px; height: 36px; background: #10b981; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M5 13l4 4L19 7" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </div>
                            <strong style="display: block; color: #1f2937; font-size: 15px;">Done</strong>
                        </div>
                    </div>
                    
                    <a class="btn" href="/user/verification/verify_email.php" style="display: inline-block; text-decoration: none;">Next</a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>


