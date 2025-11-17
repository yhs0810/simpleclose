<?php
/**
 * Lawyer Authentication Helper
 * 변호사 페이지 접근 제어를 위한 공통 인증 함수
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
    // 세션 관련 파라미터만 감지
    $suspicious_params = ['username', 'user_type', 'lawyer_id', 'email'];
    
    foreach ($suspicious_params as $param) {
        if (isset($_GET[$param]) || isset($_POST[$param])) {
            return true;
        }
    }
    
    // lawyer_id 파라미터의 경우, 세션의 lawyer_id와 다른 값이면 의심스러움
    if (isset($_GET['lawyer_id']) || isset($_POST['lawyer_id'])) {
        $param_lawyer_id = $_GET['lawyer_id'] ?? $_POST['lawyer_id'];
        $session_lawyer_id = $_SESSION['lawyer_id'] ?? null;
        
        // 변호사가 아닌 경우에만 lawyer_id 변경을 차단
        if ($_SESSION['user_type'] !== 'lawyer' && $param_lawyer_id != $session_lawyer_id) {
            return true;
        }
    }
    
    return false;
}

/**
 * 변호사 권한 체크 함수 (강화된 보안)
 * @return bool 변호사 권한이 있으면 true, 없으면 false
 */
function checkLawyerAuth() {
    // URL 파라미터 조작 감지
    if (detectParameterTampering()) {
        // 의심스러운 파라미터가 있으면 세션 파괴
        session_destroy();
        return false;
    }
    
    // 세션이 존재하는지 확인
    if (!isset($_SESSION['lawyer_id']) || !isset($_SESSION['user_type']) || !isset($_SESSION['username'])) {
        return false;
    }
    
    // 변호사 타입인지 확인
    if ($_SESSION['user_type'] !== 'lawyer') {
        return false;
    }
    
    // 세션 보안 토큰 검증
    if (!validateSessionToken()) {
        // 토큰이 다르면 새로 생성 (IP 변경 등으로 인한 경우)
        $_SESSION['security_token'] = generateSessionToken();
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    }
    
    // 세션 유효성 검증 (1시간 후 만료)
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 3600)) {
        // 세션 만료 시 모든 세션 데이터 삭제
        session_destroy();
        return false;
    }
    
    // 마지막 활동 시간 업데이트
    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * 변호사 인증 실패 시 처리
 * @param string $redirect_url 리다이렉트할 URL (기본값: 로그인 페이지)
 */
function handleLawyerAuthFailure($redirect_url = '../user/login.php?error=lawyer_required') {
    // 로그인 페이지로 리다이렉트
    header('Location: ' . $redirect_url);
    exit();
}

/**
 * 변호사 페이지 접근 제어
 * 모든 변호사 페이지 상단에 include하여 사용
 */
function requireLawyerAuth() {
    if (!checkLawyerAuth()) {
        handleLawyerAuthFailure();
    }
}

/**
 * 변호사 사용자 정보 반환
 * @return array 변호사 사용자 정보
 */
function getLawyerUserInfo() {
    if (!checkLawyerAuth()) {
        return null;
    }
    
    return [
        'username' => $_SESSION['username'],
        'user_type' => $_SESSION['user_type'],
        'lawyer_id' => $_SESSION['lawyer_id'],
        'full_name' => $_SESSION['full_name'] ?? '',
        'email' => $_SESSION['email'] ?? ''
    ];
}
?>

