<?php
/**
 * Profile Verification Page
 * Combined page for email and phone verification
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';
require_once __DIR__ . '/../../admin/env_admin.php';

session_start();

// 임시 세션 처리 (회원가입 중인 사용자)
if (isset($_SESSION['registration_pending']) && isset($_SESSION['temp_user_id'])) {
    $userId = $_SESSION['temp_user_id'];
    $username = $_SESSION['temp_username'];
} else {
    // 정상 로그인된 사용자 확인
    if (!isset($_SESSION['user_id'])) {
        header("Location: /user/login.php");
        exit;
    }
    $userId = $_SESSION['user_id'];
}

try {
    $pdo = getDBConnection();
    
    // Get user verification status
    $stmt = $pdo->prepare("
        SELECT user_name, email, email_verified, phone, phone_verified, registration_status 
        FROM user 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        header("Location: /user/login.php");
        exit;
    }
    
} catch (Exception $e) {
    error_log("Verification page error: " . $e->getMessage());
    die("An error occurred. Please try again.");
}

// Check for success messages
$emailSuccess = isset($_GET['email']) && $_GET['email'] === 'ok';
$phoneSuccess = isset($_GET['phone']) && $_GET['phone'] === 'ok';
$checkEmail = isset($_GET['check_email']);
$incompleteRegistration = isset($_GET['incomplete_registration']);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification & Safety - ListLeap</title>
    <link rel="stylesheet" href="../../css/index.css">
    <link rel="stylesheet" href="css/profile_verification.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <!-- Header: Brand left, Back to Home right -->
    <header class="header">
        <div class="header-container">
            <a class="brand" href="../../index.php">
                <img
                    src="../../logo/Transparent (1).png"
                    alt="ListLeap"
                    class="brand__logo"
                    width="155"
                    height="45"
                    decoding="async"
                    fetchpriority="high"
                />
            </a>
            <a href="../../index.php" class="back-link">← Back to Home</a>
        </div>
    </header>

    <!-- Verification Section -->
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
                    <p>Complete your account verification</p>
                </div>

        <?php if ($emailSuccess): ?>
        <div class="success-message">
            Email verification completed!
        </div>
        <?php endif; ?>

        <?php if ($incompleteRegistration): ?>
        <div class="success-message" style="background: #fef3c7; color: #92400e; border: 1px solid #f59e0b;">
            Registration incomplete. Please complete email and phone verification.
        </div>
        <?php endif; ?>

        <?php if ($phoneSuccess): ?>
        <div class="success-message" id="phoneSuccessMessage">
            Phone verification completed! Registration is 100% complete!
        </div>
        <?php endif; ?>

        <!-- Steps Intro (like listing intro) -->
        <div class="section steps-intro">
            <div class="steps-left">
                <h2 style="font-size: 34px; line-height:1.15; margin:0 0 8px; font-weight:800">Account verification is easy</h2>
                <p style="color:#6b7280; font-weight:500; margin:0 0 6px">Verify your email, then your phone number to unlock full features.</p>
            </div>
            <div class="steps-right">
                <div class="step-item">
                    <div class="step-num">1</div>
                    <div class="step-text">
                        <strong>Email verification</strong>
                        <p>Check your inbox and enter the 6-digit code.</p>
                    </div>
                </div>
                <div class="step-item">
                    <div class="step-num">2</div>
                    <div class="step-text">
                        <strong>Phone verification</strong>
                        <p>Receive a text message and confirm your code.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Email Verification Section -->
        <div class="section" id="email">
            <h2>Email Verification</h2>
            <?php if (!$user['email_verified']): ?>
                <?php if ($user['email']): ?>
                    <p>We sent a 6-digit verification code to <strong><?= htmlspecialchars($user['email']) ?></strong>.</p>
                    <p class="info-text">Please check your email and enter the verification code below. (Valid for 30 minutes)</p>
                    
                    <form id="emailVerifyForm" action="/user/verification/api_email_verify.php" method="post" style="margin-top: 15px;">
                        <div class="flex-form">
                            <input 
                                type="text" 
                                name="code" 
                                id="emailCodeInput"
                                placeholder="6-digit verification code" 
                                pattern="[0-9]{6}" 
                                maxlength="6"
                                style="max-width: 200px; font-size: 20px; letter-spacing: 3px; text-align: center;"
                                required
                                autocomplete="off"
                            >
                            <button class="btn" type="submit">Verify</button>
                        </div>
                        <div id="emailError" style="color: #dc2626; background: #fee; padding: 10px; border-radius: 5px; margin-top: 10px; display: none; font-weight: 500;"></div>
                        <div id="emailSuccess" style="color: #16a34a; background: #f0fdf4; padding: 10px; border-radius: 5px; margin-top: 10px; display: none; font-weight: 500;"></div>
                    </form>
                    
                    <form action="/user/verification/resend_email_verification.php" method="post" style="margin-top: 10px;">
                        <button class="btn" type="submit" style="background: #6b7280;">Resend Code</button>
                    </form>
                <?php else: ?>
                    <div class="warning">
                        No email registered. Please add an email in your profile settings.
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="verified">
                    <span>Email verification completed</span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Phone Verification Section (hidden when check_email=1 and email not verified) -->
        <?php if (!($checkEmail && !$user['email_verified'])): ?>
        <div class="section" id="phone">
            <h2>Phone Verification</h2>
            <?php if (!$user['email_verified']): ?>
                <div class="warning">
                    Please verify your email first before phone verification.
                </div>
            <?php elseif (!$user['phone_verified']): ?>
                <p>Receive a verification code via phone number.</p>
                <form id="sendOtpForm" action="/user/verification/api_phone_send.php" method="post">
                    <div class="flex-form">
                        <select id="countryCode" name="country_code" class="select-basic" aria-label="Country code">
                            <option value="+1" selected>+1 (CA/US)</option>
                            <option value="+44">+44 (UK)</option>
                            <option value="+61">+61 (AU)</option>
                            <option value="+81">+81 (JP)</option>
                            <option value="+82">+82 (KR)</option>
                            <option value="+852">+852 (HK)</option>
                            <option value="+65">+65 (SG)</option>
                            <option value="+49">+49 (DE)</option>
                            <option value="+971">+971 (UAE)</option>
                        </select>
                        <input 
                            type="tel" 
                            name="phone" 
                            id="phoneInput" 
                            placeholder="Phone number (e.g. 604-555-1234)" 
                            required
                        >
                        <button class="btn" type="submit">Send Code</button>
                    </div>
                </form>
                <p class="info-text">Select your country code, then enter your number (e.g. 604-555-1234). We will format it appropriately.</p>
                
                <form id="verifyOtpForm" action="/user/verification/api_phone_verify.php" method="post" style="margin-top: 20px;">
                    <div class="flex-form">
                        <input 
                            type="text" 
                            name="code" 
                            placeholder="6-digit verification code" 
                            pattern="[0-9]{6}" 
                            maxlength="6"
                            style="max-width: 200px; font-size: 20px; letter-spacing: 3px; text-align: center;"
                            required
                            autocomplete="off"
                        >
                        <input type="hidden" name="phone" id="phoneHidden">
                        <button class="btn" type="submit">Verify</button>
                    </div>
                </form>
                <p class="info-text">Code is valid for 10 minutes. (Maximum 5 attempts)</p>
            <?php else: ?>
                <div class="verified">
                    <span>Phone verification completed</span>
                    <?php if ($user['phone']): ?>
                        <span style="margin-left: auto; color: #6b7280;"><?= htmlspecialchars($user['phone']) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

                <a href="../../index.php" class="back-link">← Back to Home</a>
                
                <?php if (!$user['phone_verified']): ?>
                <div style="text-align: center; margin-top: 20px;">
                    <a href="/user/verification/debug_phone_code.php" style="color: #6b7280; text-decoration: none; font-size: 14px; opacity: 0.8;">
                        🔍 SMS not arriving? (Debug tool)
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script src="js/profile_verification.js?v=<?= time() ?>"></script>
</body>
</html>

