<?php
require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';

session_start();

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
    $stmt = $pdo->prepare("SELECT email_verified, phone_verified, phone FROM user WHERE user_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        header('Location: /user/login.php');
        exit;
    }
    if (empty($user['email_verified'])) {
        header('Location: /user/verification/verify_email.php');
        exit;
    }
} catch (Exception $e) {
    error_log('verify_phone load error: ' . $e->getMessage());
    die('An error occurred.');
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Phone Verification - ListLeap</title>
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
                    <p>Step 2. Phone verification</p>
                </div>

                <?php if (!empty($user['phone_verified'])): ?>
                    <div class="verified">
                        <span>Phone verification completed</span>
                        <?php if (!empty($user['phone'])): ?>
                        <span style="margin-left: auto; color: #6b7280;"><?= htmlspecialchars($user['phone']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:center; margin-top:16px;">
                        <a class="btn" href="/user/login.php?verified=success">Finish</a>
                    </div>
                <?php else: ?>
                <div class="section" id="phone">
                    <h2>Phone Verification</h2>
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
                            <input type="tel" name="phone" id="phoneInput" placeholder="Phone number (e.g. 604-555-1234)" required>
                            <button class="btn" type="submit">Send Code</button>
                        </div>
                    </form>
                    <p class="info-text">Select your country code, then enter your number (e.g. 604-555-1234). We will format it appropriately.</p>

                    <form id="verifyOtpForm" action="/user/verification/api_phone_verify.php" method="post" style="margin-top: 20px;">
                        <div class="flex-form">
                            <input type="text" name="code" placeholder="6-digit verification code" pattern="[0-9]{6}" maxlength="6" style="max-width: 200px; font-size: 20px; letter-spacing: 3px; text-align: center;" required autocomplete="off">
                            <input type="hidden" name="phone" id="phoneHidden">
                            <button class="btn" type="submit">Verify</button>
                        </div>
                    </form>
                    <p class="info-text">Code is valid for 10 minutes. (Maximum 5 attempts)</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script src="js/verify_phone_only.js?v=<?= time() ?>"></script>
</body>
</html>


