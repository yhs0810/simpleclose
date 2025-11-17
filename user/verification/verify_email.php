<?php
require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';

session_start();

// 회원가입 진행 중 임시 세션 또는 로그인 사용자 허용
if (isset($_SESSION['registration_pending']) && isset($_SESSION['temp_user_id'])) {
    $userId = $_SESSION['temp_user_id'];
} elseif (isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];
} else {
    header('Location: /user/login.php');
    exit;
}

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT user_name, email, email_verified FROM user WHERE user_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        header('Location: /user/login.php');
        exit;
    }
    if (!empty($user['email_verified'])) {
        header('Location: /user/verification/verify_phone.php');
        exit;
    }
} catch (Exception $e) {
    error_log('verify_email load error: ' . $e->getMessage());
    die('An error occurred.');
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - ListLeap</title>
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
            <div class="verification-card">
                <div class="verification-header">
                    <div class="verification-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 1L3 5V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V5L12 1Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 12L11 14L15 10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <h1>Verification & Safety</h1>
                    <p>Step 1. Email verification</p>
                </div>

                <div class="section" id="email">
                    <h2>Email Verification</h2>
                    <p>We sent a 6-digit verification code to <strong><?= htmlspecialchars($user['email']) ?></strong>.</p>
                    <p class="info-text">Please check your email and enter the verification code below. (Valid for 30 minutes)</p>

                    <form id="emailVerifyForm" action="/user/verification/api_email_verify.php" method="post" style="margin-top: 15px;">
                        <div class="flex-form">
                            <input type="text" name="code" id="emailCodeInput" placeholder="6-digit verification code" pattern="[0-9]{6}" maxlength="6" style="max-width: 200px; font-size: 20px; letter-spacing: 3px; text-align: center;" required autocomplete="off">
                            <button class="btn" type="submit">Verify</button>
                        </div>
                        <div id="emailError" style="color: #dc2626; background: #fee; padding: 10px; border-radius: 5px; margin-top: 10px; display: none; font-weight: 500;"></div>
                        <div id="emailSuccess" style="color: #16a34a; background: #f0fdf4; padding: 10px; border-radius: 5px; margin-top: 10px; display: none; font-weight: 500;"></div>
                    </form>

                    <form action="/user/verification/resend_email_verification.php" method="post" style="margin-top: 10px;">
                        <button class="btn" type="submit" style="background: #6b7280;">Resend Code</button>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <script src="js/verify_email_only.js?v=<?= time() ?>"></script>
</body>
</html>

