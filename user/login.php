<?php
/**
 * Login Page
 * - Authentication using admin, buyer, seller tables
 * - Username/password validation
 * - Register and Home buttons at bottom
 */

// Load environment variables
require_once '../config/env_loader.php';

$err = '';
$notice = '';
if (isset($_GET['msg']) && $_GET['msg'] === 'registered') {
  $notice = 'Registration completed. Please login with your username/password.';
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'forced_logout') {
  $notice = 'Your session has been terminated due to login from another location. Please login again.';
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'password_reset') {
  $notice = '✅ Password reset successfully! You can now login with your new password.';
} elseif (isset($_GET['verified']) && $_GET['verified'] === 'success') {
  $notice = '✅ Phone verification completed successfully! Please login to continue.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = $_POST['username'] ?? '';
  $password = $_POST['password'] ?? '';

  // 전각 → 반각 + trim
  if (function_exists('mb_convert_kana')) $username = mb_convert_kana($username, 'as');
  $username = trim($username);
  $password = (string)$password;

  if ($username === '' || $password === '') {
    $err = 'Please enter username/password.';
  } else {
    // Get database connection
    try {
      $pdo = getDBConnection();
    } catch (Exception $e) {
      $err = 'Database connection failed. Please contact administrator.';
      // For debugging, you can temporarily uncomment the line below to see the actual error
      // $err = 'Database connection failed: ' . $e->getMessage();
    }

    if ($err === '') {
      // DB에서 username으로 조회 (admin, lawyer, user 테이블 확인)
      $user_data = null;
      $user_type = null;
      
      // 1. admin 테이블 확인
      $st = $pdo->prepare("SELECT admin_id, username, password FROM admin WHERE username = :u LIMIT 1");
      $st->execute([':u' => $username]);
      $row = $st->fetch();
      
      if ($row) {
        $user_data = $row;
        $user_type = 'admin';
      } else {
        // 2. lawyer 테이블 확인 (이메일로 로그인)
        $st = $pdo->prepare("SELECT lawyer_id, email, password_hash, full_name, status FROM lawyer WHERE email = :u LIMIT 1");
        $st->execute([':u' => $username]);
        $row = $st->fetch();
        
        if ($row) {
          // 변호사 계정 상태 확인
          if ($row['status'] === 'suspended') {
            $err = 'Your account has been suspended. Please contact administrator.';
            $user_data = null;
          } else {
            $user_data = [
              'lawyer_id' => $row['lawyer_id'],
              'email' => $row['email'],
              'password' => $row['password_hash'],
              'full_name' => $row['full_name']
            ];
            $user_type = 'lawyer';
          }
        } else {
          // 3. user 테이블 확인 (registration_status 포함)
        $st = $pdo->prepare("SELECT user_id, user_name, user_password, registration_status FROM user WHERE user_name = :u LIMIT 1");
        $st->execute([':u' => $username]);
        $row = $st->fetch();
        
        if ($row) {
          $user_data = $row;
          $user_type = 'user';
          
          // Check if user is blocked
          $stmt = $pdo->query("SHOW TABLES LIKE 'blocked_users'");
          if ($stmt->rowCount() > 0) {
            $stmt = $pdo->prepare("SELECT user_id FROM blocked_users WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $row['user_id']]);
            $blocked_user = $stmt->fetch();
            
            if ($blocked_user) {
              $err = 'Your account has been blocked. Please contact administrator.';
              $user_data = null; // Prevent login
              }
            }
          }
        }
      }

      if (!$user_data) {
        if ($err === '') {
          $err = 'Invalid username or password.';
        }
      } else {
        
        // 비밀번호 검증
        $stored = (string)($user_data['password'] ?? $user_data['user_password'] ?? '');
        $ok = false;

        // bcrypt 해시면 password_verify, 아니면 평문/레거시 정확 비교
        if (preg_match('/^\$2[ayb]\$\d{2}\$/', $stored)) {
          $ok = password_verify($password, $stored);
        } else {
          $ok = hash_equals($stored, $password);
        }

        if ($ok) {
          // 변호사의 경우 세션 설정
          if ($user_type === 'lawyer') {
            session_start();
            session_regenerate_id(true);
            
            $_SESSION['lawyer_id'] = $user_data['lawyer_id'];
            $_SESSION['user_id'] = $user_data['lawyer_id']; // 호환성을 위해
            $_SESSION['username'] = $user_data['email'];
            $_SESSION['user_type'] = 'lawyer';
            $_SESSION['full_name'] = $user_data['full_name'];
            $_SESSION['email'] = $user_data['email'];
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            
            $_SESSION['security_token'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] . $_SERVER['REMOTE_ADDR'] . session_id());
            $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
            $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
            
            header("Location: ../index.php");
            exit;
          }
          
          // 일반 사용자의 경우 registration_status 확인
          if ($user_type === 'user' && isset($user_data['registration_status']) && $user_data['registration_status'] !== 'completed') {
            // 미완료 사용자를 인증 페이지로 리다이렉트
            session_start();
            $_SESSION['temp_user_id'] = $user_data['user_id'];
            $_SESSION['temp_username'] = $user_data['user_name'];
            $_SESSION['registration_pending'] = true;
            
            header('Location: /user/verification/profile_verification.php?incomplete_registration=1');
            exit;
          } else {
            // Login successful - set session and redirect
            session_start();
            
            // 기존 세션 완전 삭제 (세션 고정 공격 방지)
            session_regenerate_id(true);
            
            $_SESSION['user_id'] = $user_data['admin_id'] ?? $user_data['user_id'];
            $_SESSION['username'] = $user_data['username'] ?? $user_data['user_name'];
            $_SESSION['user_type'] = $user_type;
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            
            // 세션 보안 토큰 생성 (세션 하이재킹 방지)
            $_SESSION['security_token'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] . $_SERVER['REMOTE_ADDR'] . session_id());
            $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
            $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
            
            header("Location: ../index.php");
            exit;
          }
        } else {
          $err = 'Invalid username or password.';
        }
      }
    }
  }
}
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Listleap</title>
  <link rel="stylesheet" href="../css/index.css">
  <link rel="stylesheet" href="css/login.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header: Brand left, Back to Home right -->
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
      <a href="../index.php" class="back-link">← Back to Home</a>
    </div>
  </header>

  <!-- Login Section -->
  <main class="login-main">
    <div class="login-background">
      <div class="login-overlay"></div>
    </div>
    
    <div class="login-container">
      <div class="login-card">
        <div class="login-header">
          <div class="login-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M2 17L12 22L22 17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M2 12L12 17L22 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </div>
          <h2>Welcome back</h2>
          <p>Sign in to continue to Listleap</p>
        </div>

        <?php if (!empty($notice)): ?>
          <div class="alert alert-success">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <?= htmlspecialchars($notice) ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($err)): ?>
          <div class="alert alert-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <?= htmlspecialchars($err) ?>
          </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" class="login-form">
          <div class="form-group">
            <label for="username">Username</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21M16 7C16 9.20914 14.2091 11 12 11C9.79086 11 8 9.20914 8 7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <input type="text" id="username" name="username" autocomplete="username" required placeholder="Enter your username">
            </div>
          </div>
          
          <div class="form-group">
            <label for="password">Password</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2" stroke="currentColor" stroke-width="2"/>
                <circle cx="12" cy="16" r="1" fill="currentColor"/>
                <path d="M7 11V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V11" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <input type="password" id="password" name="password" autocomplete="current-password" required placeholder="Enter your password">
            </div>
          </div>
          
          <button class="btn-login" type="submit">
            <span>Sign In</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M5 12H19M19 12L12 5M19 12L12 19" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
        </form>

        <div class="login-footer">
          <div class="divider">
            <span>or</span>
          </div>
          <p>Don't have an account? <a href="register.php" class="link">Create one</a></p>
          <p><a href="reset_password.php" class="link">Forgot password?</a></p>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
