<?php

// Load environment variables
require_once '../config/env_loader.php';

$err = '';
$ok  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $first_name = $_POST['first_name'] ?? '';
    $middle_name = $_POST['middle_name'] ?? '';
    $last_name = $_POST['last_name'] ?? '';
    $email    = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $password2= $_POST['password2'] ?? '';

    // 전각 → 반각 + trim
    if (function_exists('mb_convert_kana')) $username = mb_convert_kana($username, 'as');
    $username = trim($username);
    $first_name = trim($first_name);
    $middle_name = trim($middle_name);
    $last_name = trim($last_name);
    $email = trim($email);

    // 1) 기본 검증
    if ($username === '' || $first_name === '' || $last_name === '' || $email === '' || $password === '' || $password2 === '') {
        $err = 'Please fill in all required fields.';
    } elseif ($password !== $password2) {
        $err = 'Passwords do not match.';
    } elseif (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)) {
        $err = 'Username must be 3-32 characters (letters, numbers, underscore only).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    }

    // 2) DB
    if ($err === '') {
        try {
            $pdo = getDBConnection();
        } catch (Exception $e) {
            $err = 'Database connection failed. Please contact administrator.';
        }
    }

    // 3) 중복 체크 + 저장
    if ($err === '') {
        try {
            // 아이디 중복 체크 (완료된 계정만 확인)
            $st = $pdo->prepare("SELECT user_id, registration_status FROM user WHERE user_name=:u LIMIT 1");
            $st->execute([':u'=>$username]);
            $existingUser = $st->fetch();
            
            if ($existingUser) {
                // 완료된 계정이면 중복 오류
                if ($existingUser['registration_status'] === 'completed') {
                    $err = 'Username already exists.';
                } else {
                    // 미완료 계정이면 관련 데이터와 함께 삭제
                    $deleteUserId = $existingUser['user_id'];
                    
                    // 관련 테이블에서 데이터 삭제
                    $pdo->prepare("DELETE FROM phone_otps WHERE user_id = ?")->execute([$deleteUserId]);
                    $pdo->prepare("DELETE FROM user_documents WHERE user_id = ?")->execute([$deleteUserId]);
                    $pdo->prepare("DELETE FROM user_verification_events WHERE user_id = ?")->execute([$deleteUserId]);
                    
                    // 마지막에 user 테이블에서 삭제
                    $deleteStmt = $pdo->prepare("DELETE FROM user WHERE user_id = ?");
                    $deleteStmt->execute([$deleteUserId]);
                }
            }
            
            if ($err === '') {
                // 이메일 중복 체크 (완료된 계정만 확인)
                $emailCheck = $pdo->prepare("SELECT user_id, registration_status FROM user WHERE email=:e LIMIT 1");
                $emailCheck->execute([':e'=>$email]);
                $existingEmail = $emailCheck->fetch();
                
                if ($existingEmail) {
                    // 완료된 계정이면 중복 오류
                    if ($existingEmail['registration_status'] === 'completed') {
                        $err = 'Email already exists.';
                    } else {
                        // 미완료 계정이면 관련 데이터와 함께 삭제
                        $deleteUserId = $existingEmail['user_id'];
                        
                        // 관련 테이블에서 데이터 삭제
                        $pdo->prepare("DELETE FROM phone_otps WHERE user_id = ?")->execute([$deleteUserId]);
                        $pdo->prepare("DELETE FROM user_documents WHERE user_id = ?")->execute([$deleteUserId]);
                        $pdo->prepare("DELETE FROM user_verification_events WHERE user_id = ?")->execute([$deleteUserId]);
                        
                        // 마지막에 user 테이블에서 삭제
                        $deleteStmt = $pdo->prepare("DELETE FROM user WHERE user_id = ?");
                        $deleteStmt->execute([$deleteUserId]);
                    }
                }
            }
            
            if ($err === '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    // 이메일 인증 코드 생성 (6자리)
                    require_once __DIR__ . '/../app/mailer.php';
                    $verifyCode = sprintf("%06d", random_int(0, 999999));
                    $codeHash = hash('sha256', $verifyCode . '|' . $email);
                    $expires = (new DateTime('+30 minutes'))->format('Y-m-d H:i:s');
                    
                    // 사용자 생성 (registration_status를 pending으로 설정)
                    $ins = $pdo->prepare("
                        INSERT INTO user (user_name, user_password, first_name, middle_name, last_name, email, email_verify_token, email_verify_expires, registration_status) 
                        VALUES (:u, :p, :fn, :mn, :ln, :e, :t, :exp, 'pending')
                    ");
                    $ins->execute([
                        ':u' => $username, 
                        ':p' => $hash,
                        ':fn' => $first_name,
                        ':mn' => $middle_name !== '' ? $middle_name : null,
                        ':ln' => $last_name,
                        ':e' => $email,
                        ':t' => $codeHash,
                        ':exp' => $expires
                    ]);
                    
                    $newUserId = $pdo->lastInsertId();
                    
                    // 인증 이메일 발송
                    try {
                        $emailSubject = "ListLeap Email Verification Code";
                        $emailBody = "
                            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                                <h2 style='color: #667eea;'>Welcome, {$username}!</h2>
                                <p>Thank you for joining ListLeap.</p>
                                <p>Please enter the verification code below on our website to verify your email:</p>
                                <div style='text-align: center; margin: 30px 0;'>
                                    <div style='background: #f3f4f6; padding: 20px; border-radius: 10px; display: inline-block;'>
                                        <div style='color: #667eea; font-size: 32px; font-weight: bold; letter-spacing: 5px;'>
                                            {$verifyCode}
                                        </div>
                                    </div>
                                </div>
                                <p style='color: #f59e0b; font-size: 14px; text-align: center;'>
                                    ⏰ This code is valid for 30 minutes.
                                </p>
                                <p style='color: #666; font-size: 14px; text-align: center;'>
                                    If you did not request this code, please ignore this email.
                                </p>
                                <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 20px 0;'>
                                <p style='color: #9ca3af; font-size: 12px;'>This email was sent automatically.</p>
                            </div>
                        ";
                        
                        send_mail($email, $emailSubject, $emailBody);
                        
                        // 임시 세션 설정 (인증 완료 전까지는 제한된 접근)
                        session_start();
                        $_SESSION['temp_user_id'] = $newUserId;
                        $_SESSION['temp_username'] = $username;
                        $_SESSION['registration_pending'] = true;
                        
                        // 새 인트로 페이지로 리다이렉트 (1단계 안내 화면)
                        header('Location: /user/verification/verification_intro.php');
                        exit;
                    } catch (Exception $e) {
                        error_log("Email sending failed: " . $e->getMessage());
                        // 이메일 전송 실패해도 가입은 성공 (임시 세션으로 설정)
                        session_start();
                        $_SESSION['temp_user_id'] = $newUserId;
                        $_SESSION['temp_username'] = $username;
                        $_SESSION['registration_pending'] = true;
                        
                        header('Location: /user/verification/verification_intro.php?error=email_send_failed');
                        exit;
                    }
                }
        } catch (Throwable $e) {
            error_log("Registration error: " . $e->getMessage());
            $err = 'An error occurred while saving.';
        }
    }
}
?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register - Listleap</title>
  <link rel="stylesheet" href="../css/index.css">
  <link rel="stylesheet" href="css/register.css">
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

  <!-- Register Section -->
  <main class="register-main">
    <div class="register-background">
      <div class="register-overlay"></div>
    </div>
    
    <div class="register-container">
      <div class="register-card">
        <div class="register-header">
          <div class="register-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M16 21V19C16 17.9391 15.5786 16.9217 14.8284 16.1716C14.0783 15.4214 13.0609 15 12 15H5C3.93913 15 2.92172 15.4214 2.17157 16.1716C1.42143 16.9217 1 17.9391 1 19V21M12.5 7C12.5 9.20914 10.7091 11 8.5 11C6.29086 11 4.5 9.20914 4.5 7C4.5 4.79086 6.29086 3 8.5 3C10.7091 3 12.5 4.79086 12.5 7ZM23 21V19C22.9993 18.1137 22.7044 17.2528 22.1614 16.5523C21.6184 15.8519 20.8581 15.3516 20 15.13M16 3.13C16.8604 3.35031 17.623 3.85071 18.1676 4.55232C18.7122 5.25392 19.0078 6.11683 19.0078 7.005C19.0078 7.89317 18.7122 8.75608 18.1676 9.45768C17.623 10.1593 16.8604 10.6597 16 10.88M16 3.13C15.1396 3.35031 14.377 3.85071 13.8324 4.55232C13.2878 5.25392 12.9922 6.11683 12.9922 7.005C12.9922 7.89317 13.2878 8.75608 13.8324 9.45768C14.377 10.1593 15.1396 10.6597 16 10.88" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </div>
          <h2>Create your account</h2>
          <p>Join Listleap and start your journey</p>
        </div>

        <?php if ($err): ?>
          <div class="alert alert-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <?= htmlspecialchars($err) ?>
          </div>
        <?php endif; ?>
        <?php if ($ok): ?>
          <div class="alert alert-success">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <?= htmlspecialchars($ok) ?>
          </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" class="register-form">
          <div class="form-group">
            <label for="username">Username</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21M16 7C16 9.20914 14.2091 11 12 11C9.79086 11 8 9.20914 8 7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <input type="text" id="username" name="username" autocomplete="username" required placeholder="Choose a username">
            </div>
          </div>

          <div class="name-row">
            <div class="form-group">
              <label for="first_name">First Name <span class="required">*</span></label>
              <div class="input-wrapper">
                <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21M16 7C16 9.20914 14.2091 11 12 11C9.79086 11 8 9.20914 8 7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input type="text" id="first_name" name="first_name" autocomplete="given-name" required placeholder="First name">
              </div>
            </div>

            <div class="form-group">
              <label for="middle_name">Middle Name <span class="optional">(optional)</span></label>
              <div class="input-wrapper">
                <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21M16 7C16 9.20914 14.2091 11 12 11C9.79086 11 8 9.20914 8 7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input type="text" id="middle_name" name="middle_name" autocomplete="additional-name" placeholder="Middle name">
              </div>
            </div>

            <div class="form-group">
              <label for="last_name">Last Name <span class="required">*</span></label>
              <div class="input-wrapper">
                <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21M16 7C16 9.20914 14.2091 11 12 11C9.79086 11 8 9.20914 8 7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input type="text" id="last_name" name="last_name" autocomplete="family-name" required placeholder="Last name">
              </div>
            </div>
          </div>

          <div class="form-group">
            <label for="email">Email</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 4H20C21.1 4 22 4.9 22 6V18C22 19.1 21.1 20 20 20H4C2.9 20 2 19.1 2 18V6C2 4.9 2.9 4 4 4Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M22 6L12 13L2 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <input type="email" id="email" name="email" autocomplete="email" required placeholder="your-email@example.com">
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
              <input type="password" id="password" name="password" autocomplete="new-password" required placeholder="Create a password">
            </div>
          </div>
          
          <div class="form-group">
            <label for="password2">Confirm Password</label>
            <div class="input-wrapper">
              <svg class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2" stroke="currentColor" stroke-width="2"/>
                <circle cx="12" cy="16" r="1" fill="currentColor"/>
                <path d="M7 11V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V11" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <input type="password" id="password2" name="password2" autocomplete="new-password" required placeholder="Confirm your password">
            </div>
          </div>
          
          
          <button class="btn-register" type="submit">
            <span>Create Account</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M16 21V19C16 17.9391 15.5786 16.9217 14.8284 16.1716C14.0783 15.4214 13.0609 15 12 15H5C3.93913 15 2.92172 15.4214 2.17157 16.1716C1.42143 16.9217 1 17.9391 1 19V21M12.5 7C12.5 9.20914 10.7091 11 8.5 11C6.29086 11 4.5 9.20914 4.5 7C4.5 4.79086 6.29086 3 8.5 3C10.7091 3 12.5 4.79086 12.5 7ZM23 21V19C22.9993 18.1137 22.7044 17.2528 22.1614 16.5523C21.6184 15.8519 20.8581 15.3516 20 15.13M16 3.13C16.8604 3.35031 17.623 3.85071 18.1676 4.55232C18.7122 5.25392 19.0078 6.11683 19.0078 7.005C19.0078 7.89317 18.7122 8.75608 18.1676 9.45768C17.623 10.1593 16.8604 10.6597 16 10.88M16 3.13C15.1396 3.35031 14.377 3.85071 13.8324 4.55232C13.2878 5.25392 12.9922 6.11683 12.9922 7.005C12.9922 7.89317 13.2878 8.75608 13.8324 9.45768C14.377 10.1593 15.1396 10.6597 16 10.88" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
        </form>

        <div class="register-footer">
          <div class="divider">
            <span>or</span>
          </div>
          <p>Already have an account? <a href="login.php" class="link">Sign in</a></p>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
