<?php
/**
 * Debug Tool - Show Phone Verification Code
 * For development/testing only - DO NOT use in production!
 */

require_once __DIR__ . '/../../config/env_loader.php';
require_once __DIR__ . '/../../session/session_helper.php';
require_once __DIR__ . '/../../admin/env_admin.php';

session_start();
// Debug tool - skip login requirement for development

// Get user's recent OTP
$otp = null;
try {
    $pdo = getDBConnection();
    
    // If user is logged in, get their OTP
    if (isset($_SESSION['user_id']) || isset($_SESSION['temp_user_id'])) {
        $userId = $_SESSION['user_id'] ?? $_SESSION['temp_user_id'];
        
        $stmt = $pdo->prepare("
            SELECT po.*, u.user_name, u.email 
            FROM phone_otps po
            JOIN user u ON po.user_id = u.user_id
            WHERE po.user_id = ?
            ORDER BY po.created_at DESC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $otp = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        // If not logged in, get the most recent OTP from any user
        $stmt = $pdo->prepare("
            SELECT po.*, u.user_name, u.email 
            FROM phone_otps po
            JOIN user u ON po.user_id = u.user_id
            ORDER BY po.created_at DESC
            LIMIT 1
        ");
        $stmt->execute();
        $otp = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
} catch (Exception $e) {
    die("오류: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>전화번호 인증 디버그</title>
    <link rel="stylesheet" href="css/debug_phone_code.css">
</head>
<body>
    <div class="container">
        <h1>🔍 전화번호 인증 디버그</h1>
        
        <div class="alert alert-warning">
            <strong>⚠️ 개발 전용 도구</strong><br>
            이 페이지는 개발/테스트 환경에서만 사용하세요. 프로덕션 환경에서는 삭제해야 합니다.
        </div>

        <?php if (!$otp): ?>
            <div class="alert alert-info">
                <strong>ℹ️ 코드 없음</strong><br>
                아직 전화번호 인증 코드를 요청하지 않았습니다.
                <a href="/user/verification/profile_verification.php">인증 페이지</a>에서 코드를 요청하세요.
            </div>
        <?php else: ?>
            <?php
                // Calculate all possible codes (brute force for debugging)
                $codes = [];
                for ($i = 100000; $i <= 999999; $i++) {
                    $hash = hash('sha256', $i . '|' . $otp['phone']);
                    if ($hash === $otp['code_hash']) {
                        $codes[] = $i;
                    }
                }
            ?>
            
            <h2>📱 인증 코드 정보</h2>
            
            <?php if (new DateTime() > new DateTime($otp['expires_at'])): ?>
                <div class="alert alert-warning">
                    <strong>⏰ 코드 만료됨</strong><br>
                    이 코드는 만료되었습니다. 새로운 코드를 요청하세요.
                </div>
            <?php else: ?>
                <div class="alert alert-success">
                    <strong>✅ 유효한 코드</strong><br>
                    아래 코드를 사용하여 인증할 수 있습니다.
                </div>
            <?php endif; ?>

            <div class="code-box">
                <div style="color: #6b7280; font-size: 14px; margin-bottom: 10px;">
                    SMS로 전송된 인증 코드
                </div>
                <?php if (count($codes) > 0): ?>
                    <div class="code"><?= sprintf("%06d", $codes[0]) ?></div>
                    <div style="margin-top: 10px; color: #6b7280; font-size: 14px;">
                        이 코드를 복사하여 인증 페이지에 입력하세요
                    </div>
                <?php else: ?>
                    <div style="color: #991b1b;">
                        코드를 찾을 수 없습니다. 새로운 코드를 요청하세요.
                    </div>
                <?php endif; ?>
            </div>

            <h3>📊 상세 정보</h3>
            <table>
                <tr>
                    <th>항목</th>
                    <th>값</th>
                </tr>
                <tr>
                    <td>사용자</td>
                    <td><?= htmlspecialchars($otp['user_name']) ?></td>
                </tr>
                <tr>
                    <td>이메일</td>
                    <td><?= htmlspecialchars($otp['email']) ?></td>
                </tr>
                <tr>
                    <td>전화번호</td>
                    <td><code><?= htmlspecialchars($otp['phone']) ?></code></td>
                </tr>
                <tr>
                    <td>코드 생성 시간</td>
                    <td><?= htmlspecialchars($otp['created_at']) ?></td>
                </tr>
                <tr>
                    <td>만료 시간</td>
                    <td><?= htmlspecialchars($otp['expires_at']) ?></td>
                </tr>
                <tr>
                    <td>시도 횟수</td>
                    <td><?= htmlspecialchars($otp['attempts']) ?> / 5</td>
                </tr>
                <tr>
                    <td>상태</td>
                    <td>
                        <?php if (new DateTime() > new DateTime($otp['expires_at'])): ?>
                            <span style="color: #991b1b;">❌ 만료됨</span>
                        <?php elseif ($otp['attempts'] >= 5): ?>
                            <span style="color: #991b1b;">❌ 시도 횟수 초과</span>
                        <?php else: ?>
                            <span style="color: #065f46;">✅ 유효함</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <div class="alert alert-info">
                <strong>💡 SMS가 도착하지 않는 이유</strong><br>
                <ul style="margin: 10px 0; padding-left: 20px;">
                    <li><strong>Twilio 무료 계정:</strong> 인증된 전화번호로만 SMS 전송 가능</li>
                    <li><strong>전화번호 형식:</strong> 올바른 국제 형식인지 확인 (<?= htmlspecialchars($otp['phone']) ?>)</li>
                    <li><strong>발신 번호:</strong> Twilio에서 구매한 번호가 SMS를 지원하는지 확인</li>
                    <li><strong>지연:</strong> SMS 도착까지 1-2분 소요될 수 있음</li>
                </ul>
                <p><strong>해결 방법:</strong> 위에 표시된 코드를 직접 복사하여 인증 페이지에 입력하세요.</p>
            </div>
        <?php endif; ?>

        <a href="/user/verification/profile_verification.php" class="btn">← 인증 페이지로 돌아가기</a>
        <a href="/test_twilio.php" class="btn" style="background: #6b7280;">Twilio 설정 확인</a>
    </div>
</body>
</html>

