<?php
/**
 * Reset Password Page (with Token)
 * 이메일 링크를 통해 접근 - 새 비밀번호 설정
 */

require_once '../../config/env_loader.php';

$token = $_GET['token'] ?? '';
$err = '';
$tokenValid = false;
$userEmail = '';

if (empty($token)) {
    $err = 'Invalid reset link. Please request a new password reset.';
} else {
    try {
        $pdo = getDBConnection();
        
        // 토큰 확인
        $tokenHash = hash('sha256', $token);
        $stmt = $pdo->prepare("
            SELECT user_id, user_name, email, password_reset_expires 
            FROM user 
            WHERE password_reset_token = ?
        ");
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            $err = 'Invalid or expired reset link. Please request a new password reset.';
        } elseif (new DateTime() > new DateTime($user['password_reset_expires'])) {
            $err = 'This reset link has expired. Please request a new password reset.';
        } else {
            $tokenValid = true;
            $userEmail = $user['email'];
        }
    } catch (Exception $e) {
        error_log('Reset password page error: ' . $e->getMessage());
        $err = 'An error occurred. Please try again.';
    }
}
?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Set New Password - Listleap</title>
  <link rel="stylesheet" href="../../css/index.css">
  <link rel="stylesheet" href="../css/login.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header -->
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
      <a href="../login.php" class="back-link">← Back to Login</a>
    </div>
  </header>

  <!-- Reset Password Section -->
  <main class="login-main">
    <div class="login-background">
      <div class="login-overlay"></div>
    </div>
    
    <div class="login-container">
      <div class="login-card">
        <div class="login-header">
          <div class="login-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
              <circle cx="12" cy="16" r="1" fill="currentColor"/>
              <path d="M7 11V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V11" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </div>
          <h2>Set New Password</h2>
          <?php if ($tokenValid): ?>
            <p>Enter your new password for <strong><?= htmlspecialchars($userEmail) ?></strong></p>
          <?php else: ?>
            <p>Reset your password</p>
          <?php endif; ?>
        </div>

        <?php if (!empty($err)): ?>
          <div class="alert alert-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
            </svg>
            <?= htmlspecialchars($err) ?>
          </div>
          <div style="text-align: center; margin-top: 20px;">
            <a href="../reset_password.php" class="btn-login" style="display: inline-flex;">
              <span>Request New Reset Link</span>
            </a>
          </div>
        <?php else: ?>
          <div id="messageContainer"></div>

          <form id="resetPasswordForm" class="login-form">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
            
            <div class="form-group">
              <label for="new_password">New Password</label>
              <div class="input-wrapper">
                <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                  <circle cx="12" cy="16" r="1" fill="currentColor"/>
                  <path d="M7 11V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V11" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input 
                  type="password" 
                  id="new_password" 
                  name="new_password" 
                  required 
                  placeholder="Enter new password"
                  minlength="6"
                >
              </div>
              <p class="form-hint">Minimum 6 characters</p>
            </div>

            <div class="form-group">
              <label for="confirm_password">Confirm New Password</label>
              <div class="input-wrapper">
                <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                  <circle cx="12" cy="16" r="1" fill="currentColor"/>
                  <path d="M7 11V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V11" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input 
                  type="password" 
                  id="confirm_password" 
                  name="confirm_password" 
                  required 
                  placeholder="Confirm new password"
                  minlength="6"
                >
              </div>
            </div>
            
            <button class="btn-login" type="submit" id="submitBtn">
              <span>Reset Password</span>
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M5 12H19M19 12L12 5M19 12L12 19" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </button>
          </form>
        <?php endif; ?>

        <div class="login-footer">
          <p>Remember your password? <a href="../login.php" class="link">Sign in</a></p>
        </div>
      </div>
    </div>
  </main>

  <script src="js/reset_password.js"></script>
</body>
</html>
