<?php
/**
 * Logout Page
 * 사용자 로그아웃 처리
 */

session_start();

// 세션 데이터 삭제
session_unset();
session_destroy();

// 로그인 페이지로 리다이렉트
header("Location: login.php?msg=logged_out");
exit;
?>
