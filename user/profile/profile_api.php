<?php
/**
 * Profile API
 * 프로필 수정 및 계정 관리 API 엔드포인트
 */

header('Content-Type: application/json');

require_once '../../config/env_loader.php';
require_once '../user_auth.php';

// 사용자 인증 필수
if (!checkUserAuth()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_info = getUserInfo();
$user_id = $user_info['user_id'];

// POST 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$action = $_POST['action'] ?? '';

try {
    $pdo = getDBConnection();
    
    switch ($action) {
        case 'update_name':
            updateName($pdo, $user_id);
            break;
            
        case 'upload_profile_image':
            uploadProfileImage($pdo, $user_id);
            break;
            
        case 'update_email':
            updateEmail($pdo, $user_id);
            break;
            
        case 'send_email_code':
            sendEmailCode($pdo, $user_id);
            break;
            
        case 'verify_email_code':
            verifyEmailCode($pdo, $user_id);
            break;
            
        case 'update_phone':
            updatePhone($pdo, $user_id);
            break;
            
        case 'send_phone_code':
            sendPhoneCode($pdo, $user_id);
            break;
            
        case 'verify_phone_code':
            verifyPhoneCode($pdo, $user_id);
            break;
            
        case 'send_reset_link':
            sendResetLink($pdo, $user_id);
            break;
            
        case 'delete_account':
            deleteAccount($pdo, $user_id);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            break;
    }
} catch (Exception $e) {
    error_log('Profile API Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
}

/**
 * Update Name Information
 */
function updateName($pdo, $user_id) {
    $first_name = trim($_POST['first_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    
    // Validation - First name and last name are required
    if (empty($first_name)) {
        echo json_encode(['success' => false, 'message' => 'First name is required.']);
        return;
    }
    
    if (empty($last_name)) {
        echo json_encode(['success' => false, 'message' => 'Last name is required.']);
        return;
    }
    
    // Length validation
    if (strlen($first_name) > 64) {
        echo json_encode(['success' => false, 'message' => 'First name cannot exceed 64 characters.']);
        return;
    }
    
    if (strlen($middle_name) > 64) {
        echo json_encode(['success' => false, 'message' => 'Middle name cannot exceed 64 characters.']);
        return;
    }
    
    if (strlen($last_name) > 64) {
        echo json_encode(['success' => false, 'message' => 'Last name cannot exceed 64 characters.']);
        return;
    }
    
    try {
        // Database update
        $stmt = $pdo->prepare("
            UPDATE user 
            SET first_name = ?, 
                middle_name = ?, 
                last_name = ?
            WHERE user_id = ?
        ");
        
        // If middle_name is empty string, save as NULL
        $middle_name_value = empty($middle_name) ? null : $middle_name;
        
        if ($stmt->execute([$first_name, $middle_name_value, $last_name, $user_id])) {
            echo json_encode([
                'success' => true, 
                'message' => 'Name information updated successfully.'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update name information.']);
        }
    } catch (Exception $e) {
        error_log('Name update error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'A server error occurred.']);
    }
}

/**
 * 프로필 이미지 업로드
 */
function uploadProfileImage($pdo, $user_id) {
    try {
        // 파일 업로드 확인
        if (!isset($_FILES['profile_image'])) {
            echo json_encode(['success' => false, 'message' => 'No file in request', 'debug' => 'FILES not set']);
            return;
        }
        
        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            $error_code = $_FILES['profile_image']['error'];
            echo json_encode(['success' => false, 'message' => 'Upload error code: ' . $error_code]);
            return;
        }

        $file = $_FILES['profile_image'];
        
        // 파일 타입 검증
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        
        // finfo가 없으면 extension으로 체크
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, $allowedTypes)) {
                echo json_encode(['success' => false, 'message' => 'Invalid file type: ' . $mimeType]);
                return;
            }
        }
        
        // 파일 크기 검증 (5MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'File too large: ' . round($file['size']/1024/1024, 2) . 'MB']);
            return;
        }
        
        // 업로드 디렉토리 생성
        $uploadDir = __DIR__ . '/uploads/';
        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                echo json_encode(['success' => false, 'message' => 'Cannot create upload directory']);
                return;
            }
        }
        
        // 쓰기 권한 확인
        if (!is_writable($uploadDir)) {
            echo json_encode(['success' => false, 'message' => 'Upload directory not writable: ' . $uploadDir]);
            return;
        }
        
        // 파일명 생성 (user_id + timestamp + 확장자)
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $fileName = 'profile_' . $user_id . '_' . time() . '.' . $extension;
        $filePath = $uploadDir . $fileName;
        $relativeUrl = '/user/profile/uploads/' . $fileName;
        
        // 기존 프로필 이미지 삭제
        try {
            $stmt = $pdo->prepare("SELECT profile_image FROM user WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $oldImage = $stmt->fetchColumn();
            
            if ($oldImage) {
                $oldImagePath = __DIR__ . '/../..' . $oldImage;
                if (file_exists($oldImagePath)) {
                    @unlink($oldImagePath);
                }
            }
        } catch (Exception $e) {
            // 이전 이미지 삭제 실패는 무시하고 계속 진행
            error_log('Could not delete old image: ' . $e->getMessage());
        }
        
        // 파일 이동
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            echo json_encode(['success' => false, 'message' => 'Cannot move uploaded file to: ' . $filePath]);
            return;
        }
        
        // 데이터베이스 업데이트
        $stmt = $pdo->prepare("UPDATE user SET profile_image = ? WHERE user_id = ?");
        
        if ($stmt->execute([$relativeUrl, $user_id])) {
            echo json_encode([
                'success' => true,
                'message' => 'Profile image updated successfully',
                'image_url' => $relativeUrl
            ]);
        } else {
            // 업로드 실패 시 파일 삭제
            @unlink($filePath);
            $errorInfo = $stmt->errorInfo();
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $errorInfo[2]]);
        }
    } catch (Exception $e) {
        error_log('Profile image upload error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    }
}

/**
 * 이메일 업데이트
 */
// Send Email Verification Code
function sendEmailCode($pdo, $user_id) {
    require_once __DIR__ . '/../../app/mailer.php';
    
    $email = trim($_POST['email'] ?? '');
    
    // 유효성 검사
    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Email is required']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        exit;
    }
    
    // Check if email is already in use by another user
    $stmt = $pdo->prepare("SELECT user_id FROM user WHERE email = ? AND user_id != ?");
    $stmt->execute([$email, $user_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'This email is already in use by another account']);
        exit;
    }
    
    try {
        // Get user name
        $stmt = $pdo->prepare("SELECT user_name FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit;
        }
        
        // Generate 6-digit verification code
        $verifyCode = sprintf("%06d", random_int(0, 999999));
        $codeHash = hash('sha256', $verifyCode . '|' . $email);
        $expires = (new DateTime('+30 minutes'))->format('Y-m-d H:i:s');
        
        // Store verification code in a temporary table or user table
        // Using user table with new email temp columns
        $updateStmt = $pdo->prepare("
            UPDATE user 
            SET email_verify_token = ?, 
                email_verify_expires = ?,
                temp_new_email = ?
            WHERE user_id = ?
        ");
        $updateStmt->execute([$codeHash, $expires, $email, $user_id]);
        
        // Send verification email
        $emailSubject = "ListLeap Email Change Verification Code";
        $emailBody = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <h2 style='color: #667eea;'>Hello, {$user['user_name']}!</h2>
                <p>You have requested to change your email address to: <strong>{$email}</strong></p>
                <p>Please enter the verification code below to confirm this change:</p>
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
                    If you did not request this change, please ignore this email.
                </p>
                <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 20px 0;'>
                <p style='color: #9ca3af; font-size: 12px;'>This email was sent automatically.</p>
            </div>
        ";
        
        try {
            send_mail($email, $emailSubject, $emailBody);
            echo json_encode(['success' => true, 'message' => 'Verification code sent']);
        } catch (Exception $e) {
            error_log("Email sending failed: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Failed to send email: ' . $e->getMessage()]);
        }
        
    } catch (Exception $e) {
        error_log("Email verification code send error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again.']);
    }
    exit;
}

// Verify Email Code and Update Email
function verifyEmailCode($pdo, $user_id) {
    $email = trim($_POST['email'] ?? '');
    $code  = trim($_POST['code'] ?? '');
    
    if (!$email || !$code) {
        echo json_encode(['success' => false, 'error' => 'Missing email or code']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'error' => 'Invalid email format']);
        exit;
    }
    
    if (!preg_match('/^\d{6}$/', $code)) {
        echo json_encode(['success' => false, 'error' => 'Verification code must be 6 digits']);
        exit;
    }
    
    try {
        // Get user info
        $stmt = $pdo->prepare("
            SELECT email_verify_token, email_verify_expires, temp_new_email
            FROM user 
            WHERE user_id = ?
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            echo json_encode(['success' => false, 'error' => 'User not found']);
            exit;
        }
        
        if (!$user['email_verify_token'] || !$user['email_verify_expires'] || !$user['temp_new_email']) {
            echo json_encode(['success' => false, 'error' => 'No verification code issued. Please request a new code.']);
            exit;
        }
        
        if ($user['temp_new_email'] !== $email) {
            echo json_encode(['success' => false, 'error' => 'Email does not match the verification request']);
            exit;
        }
        
        // Check if code expired
        if (new DateTime() > new DateTime($user['email_verify_expires'])) {
            echo json_encode(['success' => false, 'error' => 'Verification code expired. Please request a new code.']);
            exit;
        }
        
        // Verify code
        $codeHash = hash('sha256', $code . '|' . $email);
        
        if ($codeHash !== $user['email_verify_token']) {
            echo json_encode(['success' => false, 'error' => 'Invalid verification code']);
            exit;
        }
        
        // Code is valid - update email
        $updateStmt = $pdo->prepare("
            UPDATE user 
            SET email = ?, 
                email_verified = 1,
                email_verify_token = NULL,
                email_verify_expires = NULL,
                temp_new_email = NULL
            WHERE user_id = ?
        ");
        $updateStmt->execute([$email, $user_id]);
        
        // Success JSON
        echo json_encode(['success' => true]);
        exit;
        
    } catch (Exception $e) {
        error_log("Email verification error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'An error occurred. Please try again.']);
        exit;
    }
}

function updateEmail($pdo, $user_id) {
    $email = trim($_POST['email'] ?? '');
    
    // 유효성 검사
    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Email is required']);
        return;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        return;
    }
    
    // 중복 확인
    $stmt = $pdo->prepare("SELECT user_id FROM user WHERE email = ? AND user_id != ?");
    $stmt->execute([$email, $user_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'This email is already in use']);
        return;
    }
    
    // 이메일 업데이트 (인증 상태 초기화)
    $stmt = $pdo->prepare("
        UPDATE user 
        SET email = ?, 
            email_verified = 0,
            email_verify_token = NULL,
            email_verify_expires = NULL
        WHERE user_id = ?
    ");
    
    if ($stmt->execute([$email, $user_id])) {
        echo json_encode([
            'success' => true, 
            'message' => 'Email updated successfully. Please verify your new email address.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update email']);
    }
}

/**
 * 전화번호 업데이트
 */
// Send Phone Verification Code
function sendPhoneCode($pdo, $user_id) {
    require_once __DIR__ . '/../../app/sms.php';
    
    header('Content-Type: text/plain');
    
    $phone = trim($_POST['phone'] ?? '');
    
    // Remove spaces, dashes, and parentheses from phone number
    $phone = preg_replace('/[\s\-\(\)]/', '', $phone);
    
    // Validate phone number format
    if (!preg_match('/^(\+?\d{1,3})?\d{8,13}$/', $phone)) {
        http_response_code(422);
        exit('Invalid phone number format.');
    }
    
    // If number doesn't start with +, add Canada/US country code (+1)
    if ($phone[0] !== '+') {
        if (strlen($phone) === 10) {
            $phone = '+1' . $phone;
        } else {
            $phone = '+' . $phone;
        }
    }
    
    try {
        // Generate 6-digit code
        $code = random_int(100000, 999999);
        $hash = hash('sha256', $code . '|' . $phone);
        $expiresAt = (new DateTime('+10 minutes'))->format('Y-m-d H:i:s');
        
        // Store in database
        $insertStmt = $pdo->prepare("
            INSERT INTO phone_otps (user_id, phone, code_hash, expires_at) 
            VALUES (?, ?, ?, ?)
        ");
        $insertStmt->execute([$user_id, $phone, $hash, $expiresAt]);
        
        // Send SMS
        try {
            send_sms($phone, "Your ListLeap verification code is: $code (expires in 10 minutes)");
            echo "OK";
        } catch (Exception $e) {
            $errorMsg = $e->getMessage();
            error_log("SMS sending failed to {$phone}: " . $errorMsg);
            
            http_response_code(500);
            
            if (strpos($errorMsg, '21608') !== false) {
                exit('Twilio error: invalid TWILIO_FROM number. Check your .env TWILIO_FROM.');
            } elseif (strpos($errorMsg, '21606') !== false) {
                exit('This number is not verified in Twilio. Free accounts can send SMS only to verified numbers.');
            } elseif (strpos($errorMsg, '20003') !== false) {
                exit('Twilio authentication failed: invalid SID or TOKEN. Check your .env.');
            } elseif (strpos($errorMsg, '21211') !== false) {
                exit('Invalid phone number: ' . $phone);
            } else {
                exit('SMS sending failed: ' . $errorMsg);
            }
        }
        
    } catch (Exception $e) {
        error_log("Phone OTP send error: " . $e->getMessage());
        http_response_code(500);
        exit('An error occurred. Please try again.');
    }
    exit;
}

// Verify Phone Code and Update Phone Number
function verifyPhoneCode($pdo, $user_id) {
    $phone = trim($_POST['phone'] ?? '');
    $code  = trim($_POST['code'] ?? '');
    
    if (!$phone || !$code) {
        echo json_encode(['success' => false, 'error' => 'Missing phone or code']);
        exit;
    }
    
    // Normalize phone same as sending API
    $phone = preg_replace('/[\s\-\(\)]/', '', $phone);
    if (!preg_match('/^(\+?\d{1,3})?\d{8,13}$/', $phone)) {
        echo json_encode(['success' => false, 'error' => 'Invalid phone number format.']);
        exit;
    }
    if ($phone[0] !== '+') {
        if (strlen($phone) === 10) {
            $phone = '+1' . $phone;
        } else {
            $phone = '+' . $phone;
        }
    }
    
    try {
        // Get the most recent OTP for this user and phone
        $stmt = $pdo->prepare("
            SELECT * FROM phone_otps 
            WHERE user_id = ? AND phone = ? 
            ORDER BY id DESC 
            LIMIT 1
        ");
        $stmt->execute([$user_id, $phone]);
        $otp = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$otp) {
            echo json_encode(['success' => false, 'error' => 'No verification code found']);
            exit;
        }
        
        // Check if OTP expired
        if (new DateTime() > new DateTime($otp['expires_at'])) {
            echo json_encode(['success' => false, 'error' => 'Code expired. Please request a new code.']);
            exit;
        }
        
        // Check if too many attempts
        if ($otp['attempts'] >= 5) {
            echo json_encode(['success' => false, 'error' => 'Too many failed attempts. Please request a new code.']);
            exit;
        }
        
        // Verify code
        $hash = hash('sha256', $code . '|' . $phone);
        
        if ($hash !== $otp['code_hash']) {
            // Increment attempts
            $updateStmt = $pdo->prepare("UPDATE phone_otps SET attempts = attempts + 1 WHERE id = ?");
            $updateStmt->execute([$otp['id']]);
            
            echo json_encode(['success' => false, 'error' => 'Invalid code']);
            exit;
        }
        
        // Code is valid - update user's phone number
        $updateUserStmt = $pdo->prepare("
            UPDATE user 
            SET phone = ?, 
                phone_verified = 1
            WHERE user_id = ?
        ");
        $updateUserStmt->execute([$phone, $user_id]);
        
        // Delete used OTP
        $deleteStmt = $pdo->prepare("DELETE FROM phone_otps WHERE id = ?");
        $deleteStmt->execute([$otp['id']]);
        
        // Success JSON
        echo json_encode(['success' => true]);
        exit;
        
    } catch (Exception $e) {
        error_log("Phone verification error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'An error occurred. Please try again.']);
        exit;
    }
}

function updatePhone($pdo, $user_id) {
    $phone = trim($_POST['phone'] ?? '');
    
    // 유효성 검사
    if (empty($phone)) {
        echo json_encode(['success' => false, 'message' => 'Phone number is required']);
        return;
    }
    
    // 전화번호 형식 정규화 (숫자와 +, -, 공백만 허용)
    $phone = preg_replace('/[^\d+\-\s]/', '', $phone);
    
    if (strlen($phone) < 10) {
        echo json_encode(['success' => false, 'message' => 'Phone number is too short']);
        return;
    }
    
    // 전화번호 업데이트 (인증 상태 초기화)
    $stmt = $pdo->prepare("
        UPDATE user 
        SET phone = ?, 
            phone_verified = 0
        WHERE user_id = ?
    ");
    
    if ($stmt->execute([$phone, $user_id])) {
        // 기존 OTP 삭제
        $pdo->prepare("DELETE FROM phone_otps WHERE user_id = ?")->execute([$user_id]);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Phone number updated successfully. Please verify your new phone number.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update phone number']);
    }
}

/**
 * 비밀번호 리셋 링크 발송
 */
function sendResetLink($pdo, $user_id) {
    // 사용자 정보 가져오기
    $stmt = $pdo->prepare("SELECT user_name, email FROM user WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user || empty($user['email'])) {
        echo json_encode(['success' => false, 'message' => 'Email not found']);
        return;
    }
    
    $email = $user['email'];
    $username = $user['user_name'];
    
    // 리셋 토큰 생성 (64자 랜덤 문자열)
    $resetToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $resetToken);
    $expires = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');
    
    // 토큰 저장
    $stmt = $pdo->prepare("
        UPDATE user 
        SET password_reset_token = ?, 
            password_reset_expires = ?
        WHERE user_id = ?
    ");
    
    if (!$stmt->execute([$tokenHash, $expires, $user_id])) {
        echo json_encode(['success' => false, 'message' => 'Failed to generate reset token']);
        return;
    }
    
    // 이메일 발송
    require_once __DIR__ . '/../../app/mailer.php';
    
    $resetLink = "http://" . $_SERVER['HTTP_HOST'] . "/user/profile/reset_password.php?token=" . urlencode($resetToken);
    
    $subject = "Password Reset Request - Listleap";
    $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <h2 style='color: #3B82F6;'>Password Reset Request</h2>
            <p>Hello <strong>{$username}</strong>,</p>
            <p>You requested to reset your password for your Listleap account.</p>
            <p>Click the button below to set a new password:</p>
            <div style='text-align: center; margin: 30px 0;'>
                <a href='{$resetLink}' 
                   style='display: inline-block; padding: 14px 32px; background: #3B82F6; color: white; 
                          text-decoration: none; border-radius: 8px; font-weight: 600;'>
                    Reset Password
                </a>
            </div>
            <p>Or copy and paste this link into your browser:</p>
            <p style='word-break: break-all; color: #666;'>{$resetLink}</p>
            <p style='color: #ef4444; font-weight: 600; margin-top: 20px;'>
                ⚠️ This link will expire in 1 hour.
            </p>
            <p style='color: #666; font-size: 14px; margin-top: 30px;'>
                If you didn't request this password reset, please ignore this email. 
                Your password will remain unchanged.
            </p>
            <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 30px 0;'>
            <p style='color: #999; font-size: 12px;'>
                © 2025 Listleap. All rights reserved.
            </p>
        </div>
    ";
    
    try {
        send_mail($email, $subject, $body);
        echo json_encode([
            'success' => true, 
            'message' => 'Password reset link sent to your email. Please check your inbox.'
        ]);
    } catch (Exception $e) {
        error_log('Email sending error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Failed to send email. Please try again.']);
    }
}

/**
 * 계정 삭제
 */
function deleteAccount($pdo, $user_id) {
    $password = $_POST['password'] ?? '';
    
    // 유효성 검사
    if (empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Password is required']);
        return;
    }
    
    // 비밀번호 확인
    $stmt = $pdo->prepare("SELECT user_password FROM user WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user || !password_verify($password, $user['user_password'])) {
        echo json_encode(['success' => false, 'message' => 'Incorrect password']);
        return;
    }
    
    // 트랜잭션 시작
    $pdo->beginTransaction();
    
    try {
        // 관련 데이터 삭제 (CASCADE로 자동 삭제되지만 명시적으로 삭제)
        // 1. 메시지 관련
        $pdo->prepare("
            DELETE FROM messages 
            WHERE conversation_id IN (
                SELECT conversation_id FROM conversations 
                WHERE buyer_id = ? OR seller_id = ?
            )
        ")->execute([$user_id, $user_id]);
        
        $pdo->prepare("DELETE FROM conversations WHERE buyer_id = ? OR seller_id = ?")
            ->execute([$user_id, $user_id]);
        
        // 2. Showing requests
        $pdo->prepare("DELETE FROM showing_requests WHERE buyer_id = ? OR seller_id = ?")
            ->execute([$user_id, $user_id]);
        
        // 3. Wishlist
        $pdo->prepare("DELETE FROM wishlist WHERE user_id = ?")->execute([$user_id]);
        
        // 4. Phone OTPs
        $pdo->prepare("DELETE FROM phone_otps WHERE user_id = ?")->execute([$user_id]);
        
        // 5. User documents
        $pdo->prepare("DELETE FROM user_documents WHERE user_id = ?")->execute([$user_id]);
        
        // 6. Verification events
        $pdo->prepare("DELETE FROM user_verification_events WHERE user_id = ?")->execute([$user_id]);
        
        // 7. Posts (매물) 삭제
        // Post images 먼저 삭제
        $pdo->prepare("
            DELETE FROM post_images 
            WHERE post_id IN (SELECT post_id FROM post WHERE user_id = ?)
        ")->execute([$user_id]);
        
        // Posts 삭제
        $pdo->prepare("DELETE FROM post WHERE user_id = ?")->execute([$user_id]);
        
        // 8. 마지막으로 사용자 계정 삭제
        $stmt = $pdo->prepare("DELETE FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        
        // 트랜잭션 커밋
        $pdo->commit();
        
        // 세션 파괴
        session_destroy();
        
        echo json_encode(['success' => true, 'message' => 'Account deleted successfully']);
        
    } catch (Exception $e) {
        // 롤백
        $pdo->rollBack();
        error_log('Account deletion error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Failed to delete account. Please contact support.']);
    }
}
?>

