<?php
/**
 * Password Reset Request Page
 * 비밀번호 찾기 - 이메일/유저네임 입력
 */

require_once '../config/env_loader.php';

$message = '';
$messageType = '';

// 성공/에러 메시지 처리
if (isset($_GET['sent']) && $_GET['sent'] === 'success') {
    $message = 'Password reset link has been sent to your email. Please check your inbox.';
    $messageType = 'success';
} elseif (isset($_GET['error'])) {
    $messageType = 'error';
    switch ($_GET['error']) {
        case 'not_found':
            $message = 'No account found with that username or email.';
            break;
        case 'send_failed':
            $message = 'Failed to send email. Please try again.';
            break;
        default:
            $message = 'An error occurred. Please try again.';
    }
}
?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password - Listleap</title>
  <link rel="stylesheet" href="../css/index.css">
  <link rel="stylesheet" href="css/login.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header -->
  <header class="header">
    <div class="header-container">
      <a class="brand" href="../index.php">
        <img
          src="../logo/Transparent (1).png"
          alt="ListLeap"
          class="brand__logo"
          width="155"
          height="45"
          decoding="async"
          fetchpriority="high"
        />
      </a>
      <a href="login.php" class="back-link">← Back to Login</a>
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
              <circle cx="12" cy="12" r="10"/>
              <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
              <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
          </div>
          <h2>Reset Password</h2>
          <p>Enter your username or email to receive a password reset link</p>
        </div>

        <?php if (!empty($message)): ?>
          <div class="alert alert-<?= $messageType ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <?php if ($messageType === 'success'): ?>
                <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
              <?php else: ?>
                <path d="M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
              <?php endif; ?>
            </svg>
            <?= htmlspecialchars($message) ?>
          </div>
        <?php endif; ?>

        <form id="resetForm" method="post" action="reset_password_api.php" class="login-form">
          <div class="form-group">
            <label for="identifier">Username or Email</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
              <input 
                type="text" 
                id="identifier" 
                name="identifier" 
                required 
                placeholder="Enter your username or email"
                autocomplete="off"
              >
            </div>
            <p class="form-hint">We'll send a password reset link to your registered email</p>
          </div>
          
          <button class="btn-login" type="submit" id="submitBtn">
            <span>Send Reset Link</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M22 2L11 13M22 2L15 22L11 13M22 2L2 9L11 13"/>
            </svg>
          </button>
        </form>

        <div class="login-footer">
          <div class="divider">
            <span>or</span>
          </div>
          <p>Remember your password? <a href="login.php" class="link">Sign in</a></p>
          <p>Don't have an account? <a href="register.php" class="link">Create one</a></p>
        </div>
      </div>
    </div>
  </main>

  <script>
    // Form submission handling
    document.getElementById('resetForm').addEventListener('submit', function(e) {
      const submitBtn = document.getElementById('submitBtn');
      const btnText = submitBtn.querySelector('span');
      
      submitBtn.disabled = true;
      btnText.textContent = 'Sending...';
    });
  </script>
</body>
</html>

