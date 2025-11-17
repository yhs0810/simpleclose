<?php
/**
 * Session Helper Functions
 * 세션 관리 및 사용자 인증 관련 공통 함수들
 */

/**
 * 세션 시작 및 사용자 정보 가져오기
 * @return array 사용자 정보 배열
 */
function getSessionUser() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? '',
        'user_type' => $_SESSION['user_type'] ?? '',
        'login_time' => $_SESSION['login_time'] ?? null
    ];
}

/**
 * 로그인 상태 확인
 * @return bool 로그인 여부
 */
function isLoggedIn() {
    $user = getSessionUser();
    return !empty($user['user_id']) && !empty($user['username']);
}

/**
 * 세션 유효성 검사 (로그인 시간 체크)
 * @param int $max_age 세션 최대 유효 시간 (초, 기본값: 24시간)
 * @return bool 세션 유효성
 */
function isSessionValid($max_age = 86400) {
    if (!isLoggedIn()) {
        return false;
    }
    
    $user = getSessionUser();
    if (empty($user['login_time'])) {
        return false;
    }
    
    return (time() - $user['login_time']) < $max_age;
}

/**
 * 세션 갱신
 */
function refreshSession() {
    if (isLoggedIn()) {
        $_SESSION['login_time'] = time();
    }
}

/**
 * 사용자 정보 안전하게 가져오기
 * @return array 사용자 정보 또는 빈 배열
 */
function getSafeUserInfo() {
    if (!isSessionValid()) {
        return [
            'user_id' => null,
            'username' => '',
            'user_type' => '',
            'login_time' => null
        ];
    }
    
    return getSessionUser();
}

/**
 * 로그인 필수 확인 (로그인하지 않은 경우 리다이렉트)
 * @param string $redirect_url 리다이렉트할 URL (기본값: /user/login.php)
 */
function require_login_or_redirect($redirect_url = '/user/login.php') {
    if (!isLoggedIn()) {
        header("Location: $redirect_url");
        exit;
    }
}

/**
 * 회원가입 완료 상태 확인 (일반 사용자만)
 * @return bool 회원가입 완료 여부
 */
function isRegistrationCompleted() {
    if (!isLoggedIn()) {
        return false;
    }
    
    $user = getSessionUser();
    if ($user['user_type'] !== 'user') {
        return true; // 관리자는 항상 완료된 것으로 간주
    }
    
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT registration_status FROM user WHERE user_id = ?");
        $stmt->execute([$user['user_id']]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result && $result['registration_status'] === 'completed';
    } catch (Exception $e) {
        error_log("Registration status check error: " . $e->getMessage());
        return false;
    }
}

/**
 * 회원가입 완료 필수 확인 (미완료 시 인증 페이지로 리다이렉트)
 * @param string $redirect_url 리다이렉트할 URL (기본값: /user/verification/profile_verification.php)
 */
function require_registration_completed($redirect_url = '/user/verification/profile_verification.php') {
    if (!isRegistrationCompleted()) {
        header("Location: $redirect_url");
        exit;
    }
}
?>
