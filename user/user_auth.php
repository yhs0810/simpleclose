<?php
/**
 * User Authentication Helper
 * 사용자 페이지 접근 제어를 위한 공통 인증 함수
 * 세션 하이재킹 및 강제 사용자 변경 방지
 */

// 세션 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * 세션 보안 토큰 생성
 * @return string 보안 토큰
 */
function generateSessionToken() {
    return hash('sha256', $_SERVER['HTTP_USER_AGENT'] . $_SERVER['REMOTE_ADDR'] . session_id());
}

/**
 * 세션 보안 토큰 검증
 * @return bool 토큰이 유효하면 true, 아니면 false
 */
function validateSessionToken() {
    if (!isset($_SESSION['security_token'])) {
        return false;
    }
    
    $current_token = generateSessionToken();
    return hash_equals($_SESSION['security_token'], $current_token);
}

/**
 * URL 파라미터 조작 감지
 * @return bool 조작이 감지되면 true, 아니면 false
 */
function detectParameterTampering() {
    // 세션 관련 파라미터만 감지 (기능용 파라미터는 허용)
    $suspicious_params = ['username', 'user_type', 'admin_id', 'user_name'];
    
    foreach ($suspicious_params as $param) {
        if (isset($_GET[$param]) || isset($_POST[$param])) {
            return true;
        }
    }
    
    // user_id 파라미터의 경우, 세션의 user_id와 다른 값이면 의심스러움
    if (isset($_GET['user_id']) || isset($_POST['user_id'])) {
        $param_user_id = $_GET['user_id'] ?? $_POST['user_id'];
        $session_user_id = $_SESSION['user_id'] ?? null;
        
        // 일반 사용자는 자신의 user_id만 접근 가능
        if ($_SESSION['user_type'] !== 'admin' && $param_user_id != $session_user_id) {
            return true;
        }
    }
    
    return false;
}

/**
 * IP 주소 변경 감지
 * @return bool IP가 변경되었으면 true, 아니면 false
 */
function detectIPChange() {
    if (!isset($_SESSION['ip_address'])) {
        return false;
    }
    
    return $_SESSION['ip_address'] !== $_SERVER['REMOTE_ADDR'];
}

/**
 * User Agent 변경 감지
 * @return bool User Agent가 변경되었으면 true, 아니면 false
 */
function detectUserAgentChange() {
    if (!isset($_SESSION['user_agent'])) {
        return false;
    }
    
    return $_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT'];
}

/**
 * 사용자 권한 체크 함수 (강화된 보안)
 * @return bool 사용자 권한이 있으면 true, 없으면 false
 */
function checkUserAuth() {
    // URL 파라미터 조작 감지
    if (detectParameterTampering()) {
        // 의심스러운 파라미터가 있으면 세션 파괴
        session_destroy();
        return false;
    }
    
    // 세션이 존재하는지 확인
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || !isset($_SESSION['username'])) {
        return false;
    }
    
    // 세션 보안 토큰 검증 (IP/User Agent 변경 시 토큰 재생성)
    if (!validateSessionToken()) {
        // 토큰이 다르면 새로 생성 (IP 변경 등으로 인한 경우)
        $_SESSION['security_token'] = generateSessionToken();
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    }
    
    // 세션 유효성 검증 (2시간 후 만료)
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 7200)) {
        // 세션 만료 시 모든 세션 데이터 삭제
        session_destroy();
        return false;
    }
    
    // 마지막 활동 시간 업데이트
    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * 사용자 인증 실패 시 처리
 * @param string $redirect_url 리다이렉트할 URL (기본값: 로그인 페이지)
 */
function handleUserAuthFailure($redirect_url = 'login.php?error=session_expired') {
    // 로그인 페이지로 리다이렉트
    header('Location: ' . $redirect_url);
    exit();
}

/**
 * 사용자 페이지 접근 제어
 * 모든 사용자 페이지 상단에 include하여 사용
 */
function requireUserAuth() {
    if (!checkUserAuth()) {
        handleUserAuthFailure();
    }
}

/**
 * 사용자 정보 반환
 * @return array 사용자 정보
 */
function getUserInfo() {
    if (!checkUserAuth()) {
        return null;
    }
    
    return [
        'username' => $_SESSION['username'],
        'user_type' => $_SESSION['user_type'],
        'user_id' => $_SESSION['user_id']
    ];
}
?>
