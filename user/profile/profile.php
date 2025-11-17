<?php
/**
 * User Profile Page
 * 사용자 프로필 조회 및 수정 페이지
 */

require_once '../../config/env_loader.php';
require_once '../user_auth.php';

// 사용자 인증 필수
requireUserAuth();

// 사용자 정보 가져오기
$user_info = getUserInfo();
$user_id   = $user_info['user_id'];
$username  = $user_info['username'];
$user_type = $user_info['user_type'];

// 변호사인 경우 풀네임 가져오기
$display_name = $username; // 기본값은 username
if ($user_type === 'lawyer' && $user_id) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['full_name']) && !empty($_SESSION['full_name'])) {
        $display_name = $_SESSION['full_name'];
    } else {
        try {
            $pdo_display = getDBConnection();
            $stmt = $pdo_display->prepare("SELECT full_name FROM lawyer WHERE lawyer_id = ?");
            $stmt->execute([$user_id]);
            $full_name = $stmt->fetchColumn();
            if ($full_name) {
                $display_name = $full_name;
                $_SESSION['full_name'] = $full_name;
            }
        } catch (Exception $e) {
            // 에러 무시
        }
    }
}

// 데이터베이스에서 상세 정보 가져오기
$user_data = null;
$err = '';

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT user_name, email, email_verified, phone, phone_verified, 
               id_verified, id_verification_status, created_at, profile_image,
               first_name, middle_name, last_name
        FROM user
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user_data) {
        $err = 'User not found.';
    }
} catch (Exception $e) {
    $err = 'Database error: ' . $e->getMessage();
}

// Get unread message count
$unread_count = 0;
try {
    // Count unread messages
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread_count
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.conversation_id
        WHERE (c.buyer_id = ? OR c.seller_id = ?) 
        AND m.sender_id != ? 
        AND m.is_read = 0
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $unread_messages = $stmt->fetch()['unread_count'];
    
    $seller_notifications = 0;
    $buyer_notifications = 0;
    
    // Try to count showing notifications
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as seller_notification_count
            FROM showing_requests
            WHERE seller_id = ? 
            AND seller_notification_seen = FALSE
        ");
        $stmt->execute([$user_id]);
        $seller_notifications = $stmt->fetch()['seller_notification_count'];
        
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as buyer_notification_count
            FROM showing_requests
            WHERE buyer_id = ? 
            AND status IN ('accepted', 'declined', 'cancelled')
            AND notification_seen = FALSE
        ");
        $stmt->execute([$user_id]);
        $buyer_notifications = $stmt->fetch()['buyer_notification_count'];
    } catch (PDOException $e) {
        error_log("Showing requests query failed: " . $e->getMessage());
    }
    
    $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
} catch (PDOException $e) {
    // Silently handle error
}
?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile - Listleap</title>
  <link rel="stylesheet" href="../../css/index.css?v=<?= time() ?>">
  <link rel="stylesheet" href="css/profile.css?v=<?= time() ?>">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header -->
  <header class="topbar">
    <div class="container topbar__row">
      <a class="brand" href="../../index.php">
        <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high"/>
      </a>

      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="../view_lists.php">Browse listings</a>
        <a href="../../index.php#pricing">Pricing</a>
      </nav>

      <div class="nav-actions">
        <div class="user-dropdown">
          <button class="user-toggle" aria-expanded="false">
            <span class="user-name"><?= htmlspecialchars($display_name) ?></span>
            <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
              <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
          <div class="user-menu">
            <?php if ($user_type === 'admin'): ?>
              <a href="../../admin/admin_panel.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                  <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                </svg>
                Admin Panel
              </a>
              <div class="user-menu-divider"></div>
              <a href="../logout.php" class="user-menu-item logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                </svg>
                Logout
              </a>
            <?php elseif ($user_type === 'lawyer'): ?>
              <a href="../../lawer/lawyer_panel.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                  <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                </svg>
                Lawyer Panel
              </a>
              <div class="user-menu-divider"></div>
              <a href="../logout.php" class="user-menu-item logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                </svg>
                Logout
              </a>
            <?php else: ?>
              <a href="../../seller_panel/listing/intro.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
                </svg>
                Create Listing
              </a>
              <a href="../message/message.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
                Messages
                <?php if ($unread_count > 0): ?>
                  <span class="message-badge"><?= $unread_count ?></span>
                <?php endif; ?>
              </a>
              <a href="../wish_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
                Wishlist
              </a>
              <a href="../../seller_panel/my_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
                </svg>
                My Listings
              </a>
              <div class="user-menu-divider"></div>
              <a href="profile.php" class="user-menu-item active">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                  <circle cx="12" cy="7" r="4"/>
                </svg>
                My Profile
              </a>
              <a href="../offer/offers.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                  <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
                </svg>
                Offers
              </a>
              <a href="../logout.php" class="user-menu-item logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                </svg>
                Logout
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- Mobile Menu -->
  <div class="mobile-menu" id="mobileMenu">
    <div class="mobile-menu-content">
      <button class="mobile-menu-close" id="mobileMenuClose">×</button>
      
      <div class="mobile-menu-header">
        <a class="mobile-menu-logo" href="../../index.php">
          <img src="../../logo/Transparent (1).png" alt="ListLeap" width="202" height="59" />
        </a>
      </div>
      
      <nav class="mobile-menu-links">
        <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
        <a href="../view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="../../index.php#pricing" class="mobile-menu-link">Pricing</a>
      </nav>
      
      <div class="mobile-menu-actions">
        <div class="user-info">
          <p>Welcome, <?= htmlspecialchars($display_name) ?></p>
        </div>
        <?php if ($user_type === 'admin'): ?>
          <a href="../../admin/admin_panel.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
              <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
            </svg>
            Admin Panel
          </a>
        <?php else: ?>
          <a href="../../seller_panel/listing/intro.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
            </svg>
            Create Listing
          </a>
          <a href="../message/message.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
            </svg>
            Messages
            <?php if ($unread_count > 0): ?>
              <span class="message-badge"><?= $unread_count ?></span>
            <?php endif; ?>
          </a>
          <a href="../wish_lists.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            Wishlist
          </a>
          <a href="../../seller_panel/my_lists.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
            </svg>
            My Listings
          </a>
          <a href="profile.php" class="btn btn--primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
              <circle cx="12" cy="7" r="4"/>
            </svg>
            My Profile
          </a>
          <a href="../offer/offers.php" class="btn btn--outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
              <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
            </svg>
            Offers
          </a>
        <?php endif; ?>
        <a href="../logout.php" class="btn btn--outline">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
          </svg>
          Logout
        </a>
      </div>
    </div>
  </div>

  <!-- Main Content -->
  <main class="profile-main">
    <div class="profile-container">
      <?php if ($err): ?>
        <div class="error-message">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
          <?= htmlspecialchars($err) ?>
        </div>
      <?php else: ?>
        <!-- Profile Header -->
        <div class="profile-header">
          <div class="profile-avatar-container">
            <div class="profile-avatar" id="profileAvatar">
              <?php if (!empty($user_data['profile_image'])): ?>
                <img src="<?= htmlspecialchars($user_data['profile_image']) ?>" alt="Profile" class="profile-avatar-img">
              <?php else: ?>
                <svg width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                  <circle cx="12" cy="7" r="4"/>
                </svg>
              <?php endif; ?>
            </div>
            <button type="button" class="profile-avatar-upload" id="uploadAvatarBtn">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                <circle cx="12" cy="13" r="4"/>
              </svg>
            </button>
            <input type="file" id="profileImageInput" accept="image/*" style="display: none;">
          </div>
          <div class="profile-header-info">
            <h1 class="profile-username"><?= htmlspecialchars($user_data['user_name']) ?></h1>
            <?php 
            // 전체 이름 표시 (이름 + 미들네임 + 성)
            $full_name_parts = array_filter([
                $user_data['first_name'] ?? '',
                $user_data['middle_name'] ?? '',
                $user_data['last_name'] ?? ''
            ]);
            $full_name = implode(' ', $full_name_parts);
            
            if (!empty($full_name)): 
            ?>
              <p class="profile-full-name" style="color: #6b7280; font-size: 16px; margin-top: 4px;">
                <?= htmlspecialchars($full_name) ?>
              </p>
            <?php endif; ?>
            <p class="profile-joined">Member since <?= date('F Y', strtotime($user_data['created_at'])) ?></p>
          </div>
        </div>

        <!-- Verification Status -->
        <div class="verification-status-card">
          <h2 class="section-title">Verification Status</h2>
          <div class="verification-badges">
            <div class="verification-badge <?= $user_data['email_verified'] ? 'verified' : 'unverified' ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                <polyline points="22,6 12,13 2,6"/>
              </svg>
              <span>Email <?= $user_data['email_verified'] ? 'Verified' : 'Not Verified' ?></span>
            </div>
            <div class="verification-badge <?= $user_data['phone_verified'] ? 'verified' : 'unverified' ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
              </svg>
              <span>Phone <?= $user_data['phone_verified'] ? 'Verified' : 'Not Verified' ?></span>
            </div>
            <div class="verification-badge <?= $user_data['id_verified'] ? 'verified' : 'unverified' ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="16" rx="2"/>
                <line x1="7" y1="10" x2="7.01" y2="10"/>
                <line x1="11" y1="10" x2="17" y2="10"/>
                <line x1="7" y1="14" x2="7.01" y2="14"/>
                <line x1="11" y1="14" x2="17" y2="14"/>
              </svg>
              <span>ID <?= $user_data['id_verified'] ? 'Verified' : 'Not Verified' ?></span>
            </div>
          </div>
          <?php if (!$user_data['email_verified'] || !$user_data['phone_verified'] || !$user_data['id_verified']): ?>
            <a href="../verification/profile_verification.php" class="btn-verify">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
              </svg>
              Complete Verification
            </a>
          <?php endif; ?>
        </div>

        <!-- Success/Error Messages -->
        <div id="messageContainer"></div>

        <!-- Account Information -->
        <div class="profile-section">
          <h2 class="section-title">Account Information</h2>
          
          <!-- Name Fields (Read-only) -->
          <div class="form-group">
            <label class="form-label">First Name</label>
            <input type="text" class="form-input" value="<?= htmlspecialchars($user_data['first_name'] ?? '') ?>" readonly disabled>
          </div>

          <div class="form-group">
            <label class="form-label">Middle Name</label>
            <input type="text" class="form-input" value="<?= htmlspecialchars($user_data['middle_name'] ?? 'N/A') ?>" readonly disabled>
          </div>

          <div class="form-group">
            <label class="form-label">Last Name</label>
            <input type="text" class="form-input" value="<?= htmlspecialchars($user_data['last_name'] ?? '') ?>" readonly disabled>
            <p class="form-hint">Name information cannot be changed after registration</p>
          </div>

          <!-- Username (Read-only) -->
          <div class="form-group" style="margin-top: 32px;">
            <label class="form-label">Username</label>
            <input type="text" class="form-input" value="<?= htmlspecialchars($user_data['user_name']) ?>" readonly disabled>
            <p class="form-hint">Username cannot be changed</p>
          </div>

          <!-- Email -->
          <div class="form-group">
            <label class="form-label">Email Address</label>
            <div class="input-with-badge">
              <input type="email" id="emailInput" class="form-input" value="<?= htmlspecialchars($user_data['email']) ?>" readonly>
              <?php if ($user_data['email_verified']): ?>
                <span class="input-badge verified">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="20 6 9 17 4 12"/>
                  </svg>
                  Verified
                </span>
              <?php endif; ?>
            </div>
            <button type="button" id="changeEmailBtn" class="btn-secondary">
              <?= $user_data['email_verified'] ? 'Change Email' : 'Verify Email' ?>
            </button>
            
            <!-- New Email Input Section (hidden by default) -->
            <div id="newEmailSection" style="display: none; margin-top: 16px;">
              <div class="form-group" style="margin-top: 0;">
                <label class="form-label">New Email Address</label>
                <input type="email" id="newEmailInput" class="form-input" placeholder="Enter new email address">
              </div>
              <div style="display: flex; gap: 12px;">
                <button type="button" id="sendEmailCodeBtn" class="btn-primary">Send Verification Code</button>
                <button type="button" id="cancelNewEmailBtn" class="btn-secondary">Cancel</button>
              </div>
            </div>
            
            <!-- Email Verification Section (hidden by default) -->
            <div id="emailVerificationSection" style="display: none; margin-top: 16px;">
              <div class="verification-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #3b82f6;">
                  <circle cx="12" cy="12" r="10"/>
                  <path d="M12 16v-4M12 8h.01"/>
                </svg>
                <p>A 6-digit verification code has been sent to your new email address. Please enter it below to confirm the change.</p>
              </div>
              <div class="form-group" style="margin-top: 12px;">
                <label class="form-label">Verification Code</label>
                <input type="text" id="emailCodeInput" class="form-input" placeholder="Enter 6-digit code" maxlength="6" pattern="[0-9]{6}">
              </div>
              <div style="display: flex; gap: 12px;">
                <button type="button" id="verifyEmailCodeBtn" class="btn-primary">Verify & Update Email</button>
                <button type="button" id="cancelEmailVerificationBtn" class="btn-secondary">Cancel</button>
              </div>
            </div>
          </div>

          <!-- Phone -->
          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <div class="input-with-badge">
              <input type="tel" id="phoneInput" class="form-input" value="<?= htmlspecialchars($user_data['phone'] ?? '') ?>" readonly>
              <?php if ($user_data['phone_verified']): ?>
                <span class="input-badge verified">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="20 6 9 17 4 12"/>
                  </svg>
                  Verified
                </span>
              <?php endif; ?>
            </div>
            <button type="button" id="changePhoneBtn" class="btn-secondary">
              <?= $user_data['phone_verified'] ? 'Change Phone Number' : 'Verify Phone Number' ?>
            </button>
            
            <!-- New Phone Input Section (hidden by default) -->
            <div id="newPhoneSection" style="display: none; margin-top: 16px;">
              <div class="form-group" style="margin-top: 0;">
                <label class="form-label">New Phone Number</label>
                <input type="tel" id="newPhoneInput" class="form-input" placeholder="Enter new phone number (e.g., +1-604-555-1234)">
              </div>
              <div style="display: flex; gap: 12px;">
                <button type="button" id="sendPhoneCodeBtn" class="btn-primary">Send Verification Code</button>
                <button type="button" id="cancelNewPhoneBtn" class="btn-secondary">Cancel</button>
              </div>
            </div>
            
            <!-- SMS Verification Section (hidden by default) -->
            <div id="phoneVerificationSection" style="display: none; margin-top: 16px;">
              <div class="verification-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #3b82f6;">
                  <circle cx="12" cy="12" r="10"/>
                  <path d="M12 16v-4M12 8h.01"/>
                </svg>
                <p>A 6-digit verification code has been sent to your phone. Please enter it below to confirm your new phone number.</p>
              </div>
              <div class="form-group" style="margin-top: 12px;">
                <label class="form-label">Verification Code</label>
                <input type="text" id="phoneCodeInput" class="form-input" placeholder="Enter 6-digit code" maxlength="6" pattern="[0-9]{6}">
              </div>
              <div style="display: flex; gap: 12px;">
                <button type="button" id="verifyPhoneCodeBtn" class="btn-primary">Verify & Update Phone</button>
                <button type="button" id="cancelPhoneVerificationBtn" class="btn-secondary">Cancel</button>
              </div>
            </div>
          </div>
        </div>

        <!-- Change Password -->
        <div class="profile-section">
          <h2 class="section-title">Change Password</h2>
          
          <div class="password-reset-info">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <line x1="12" y1="16" x2="12" y2="12"/>
              <line x1="12" y1="8" x2="12.01" y2="8"/>
            </svg>
            <div>
              <p class="info-title">Reset via Email</p>
              <p class="info-text">
                For security, we'll send a password reset link to <strong><?= htmlspecialchars($user_data['email']) ?></strong>. 
                Click the link in the email to set a new password.
              </p>
            </div>
          </div>

          <button type="button" id="sendResetLinkBtn" class="btn-primary">Send Password Reset Link</button>
        </div>

        <!-- Danger Zone -->
        <div class="profile-section danger-zone">
          <h2 class="section-title">Danger Zone</h2>
          <p class="danger-zone-description">
            Once you delete your account, there is no going back. Please be certain.
          </p>
          <button type="button" id="deleteAccountBtn" class="btn-danger">Delete My Account</button>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Delete Account</h3>
        <button class="modal-close" id="closeDeleteModal">×</button>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete your account? This action cannot be undone.</p>
        <p class="warning-text">All your listings, messages, and data will be permanently deleted.</p>
        <div class="form-group">
          <label class="form-label">Enter your password to confirm</label>
          <input type="password" id="deletePassword" class="form-input" placeholder="Enter your password">
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn-secondary" id="cancelDeleteBtn">Cancel</button>
        <button class="btn-danger" id="confirmDeleteBtn">Delete Account</button>
      </div>
    </div>
  </div>

  <!-- Footer -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="../../index.php">
          <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high"/>
        </a>
        <p class="foot__tag">Modern real estate marketplace connecting buyers and sellers directly.</p>
      </div>
      <div class="foot__cols">
        <div class="foot__col">
          <h4>Product</h4>
          <a href="../../index.php#features">Features</a>
          <a href="../../index.php#pricing">Pricing</a>
          <a href="/company/how_it_works.php">How it works</a>
        </div>
        <div class="foot__col">
          <h4>Company</h4>
          <a href="../../company/about.php">About</a>
          <a href="../../company/trust_safety.php">Trust &amp; Safety</a>
          <a href="../../company/Help_center.php">Help Center</a>
        </div>
        <div class="foot__col">
          <h4>Legal</h4>
          <a href="../../company/Privacy_Policy.php">Privacy Policy</a>
          <a href="../../company/Terms_of_Service.php">Terms of Service</a>
        </div>
      </div>
    </div>
    <div class="container foot__bottom">
      <span>© 2025 ListLeap. All rights reserved.</span>
    </div>
  </footer>

  <script src="../../js/index.js" defer></script>
  <script src="js/profile.js" defer></script>
</body>
</html>

