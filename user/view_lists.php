<?php
/**
 * View Lists Page
 * 부동산 매물 목록 조회 및 상세 보기 페이지
 */

require_once '../config/env_loader.php';
require_once 'user_auth.php';

// 사용자 인증 필수
requireUserAuth();

// 사용자 정보 가져오기
$user_info = getUserInfo();
$username  = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id   = $user_info['user_id'];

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

// Get profile image
$profile_image = null;
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT profile_image FROM user WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $profile_image = $stmt->fetchColumn();
} catch (Exception $e) {
    // Ignore error
}

// Get unread message count + pending showing requests if user is logged in
$unread_count = 0;
if ($user_id) {
    try {
        if (!isset($pdo)) {
            $pdo = getDBConnection();
        }
        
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
        
        // Try to count showing notifications (may fail if table/columns don't exist)
        try {
            // Count showing notifications for sellers
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as seller_notification_count
                FROM showing_requests
                WHERE seller_id = ? 
                AND seller_notification_seen = FALSE
            ");
            $stmt->execute([$user_id]);
            $seller_notifications = $stmt->fetch()['seller_notification_count'];
            
            // Count showing notifications for buyers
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
            // Column doesn't exist or other error - silently ignore and use 0
            error_log("Showing requests query failed in view_lists.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
    }
}

$post_id = intval($_GET['post_id'] ?? 0);

$properties  = [];
$post        = null;
$post_images = [];
$err         = '';

/* ---------------------------
   Helpers
---------------------------- */
function resolveImagePath($image) {
  if (empty($image)) return '';
  if (str_starts_with($image, 'http')) return $image;

  // 시도할 경로들 (상대 경로 기준)
  $candidates = [
    // seller_panel/listing/file_upload 우선
    '../seller_panel/listing/file_upload/' . basename($image),
    'seller_panel/listing/file_upload/'   . basename($image),
    // 원래 경로 조합들
    '../seller_panel/' . $image,
    'seller_panel/'    . $image,
    '../' . $image,
    $image,
    // file_upload 루트에 존재할 수도 있음
    '../listing/file_upload/' . basename($image),
    'listing/file_upload/'    . basename($image),
  ];

  foreach ($candidates as $path) {
    if (@file_exists($path)) return $path;
  }
  // 못 찾으면 원본 반환(브라우저 onerror로 placeholder 처리)
  return $image;
}

/* ---------------------------
   DB
---------------------------- */
try {
  $pdo = getDBConnection();

  if ($post_id > 0) {
    // 단건 상세
    $stmt = $pdo->prepare("
      SELECT p.*, u.user_name
      FROM post p
      JOIN user u ON p.user_id = u.user_id
      WHERE p.post_id = :post_id AND p.status = 'active'
    ");
    $stmt->execute([':post_id' => $post_id]);
    $post = $stmt->fetch();

    if ($post) {
      // 이미지
      $stmt = $pdo->prepare("
        SELECT image_path
        FROM post_images
        WHERE post_id = :post_id
        ORDER BY image_order ASC
      ");
      $stmt->execute([':post_id' => $post_id]);
      $post_images = $stmt->fetchAll(PDO::FETCH_COLUMN);

      // main_image를 맨 앞으로 + 중복 제거
      if (!empty($post['main_image'])) {
        $post_images = array_values(array_filter($post_images, fn($img) => $img !== $post['main_image']));
        array_unshift($post_images, $post['main_image']);
      }

      // 경로 보정 + null 제거
      $tmp = [];
      foreach ($post_images as $img) {
        $fixed = resolveImagePath($img);
        if (!empty($fixed)) $tmp[] = $fixed;
      }
      $post_images = $tmp;
    } else {
      $err = 'Post not found or no longer available.';
    }
  } else {
    // 전체 목록 (유저별 순번 포함)
    $stmt = $pdo->prepare("
      SELECT
        p.*,
        u.user_name,
        (
          SELECT COUNT(*) + 1
          FROM post p2
          WHERE p2.user_id = p.user_id
            AND p2.status = 'active'
            AND (p2.created_at < p.created_at OR (p2.created_at = p.created_at AND p2.post_id < p.post_id))
        ) AS user_post_number
      FROM post p
      LEFT JOIN user u ON p.user_id = u.user_id
      WHERE p.status = 'active'
      ORDER BY u.user_name ASC, user_post_number ASC, p.created_at ASC, p.post_id ASC
    ");
    $stmt->execute();
    $properties = $stmt->fetchAll();

    // 각 매물 이미지
    for ($i = 0, $n = count($properties); $i < $n; $i++) {
      $stmt = $pdo->prepare("
        SELECT image_path
        FROM post_images
        WHERE post_id = :post_id
        ORDER BY image_order ASC
      ");
      $stmt->execute([':post_id' => $properties[$i]['post_id']]);
      $properties[$i]['images'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
  }
} catch (Exception $e) {
  $err = 'Database error: ' . $e->getMessage();
}

?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $post ? htmlspecialchars($post['title']) : 'Browse Properties' ?> - Listleap</title>
  <link rel="stylesheet" href="../css/index.css?v=<?= time() ?>">
  <link rel="stylesheet" href="css/view_lists.css?v=<?= time() ?>">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Leaflet CSS -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" 
    integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
  <!-- Leaflet MarkerCluster CSS -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
  
  <!-- Leaflet JS -->
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" 
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
  <!-- Leaflet MarkerCluster JS -->
  <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
  
  <!-- Map API Keys -->
  <script>
    // MapTiler API Key for map tiles (Google Maps style)
    window.MAPTILER_API_KEY = '<?= htmlspecialchars(env('MAPTILER_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
    // Mapbox API Key for address geocoding
    window.MAPBOX_API_KEY = '<?= htmlspecialchars(env('MAPBOX_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
  </script>
</head>
<body>
  <!-- Header -->
  <header class="topbar">
    <div class="container topbar__row">
      <a class="brand" href="../index.php">
        <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high"/>
      </a>

      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="view_lists.php">Browse listings</a>
        <a href="../index.php#pricing">Pricing</a>
      </nav>

      <div class="nav-actions">
        <?php if (empty($username)): ?>
          <a href="login.php" class="signin">Sign in</a>
          <a href="register.php" class="btn btn--primary">Get started free</a>
        <?php else: ?>
          <div class="user-dropdown">
            <button class="user-toggle" aria-expanded="false">
              <?php if (!empty($profile_image)): ?>
                <img src="<?= htmlspecialchars($profile_image) ?>" alt="Profile" class="user-avatar">
              <?php else: ?>
                <div class="user-avatar-placeholder">
                  <?= strtoupper(substr($username, 0, 1)) ?>
                </div>
              <?php endif; ?>
              <span class="user-name"><?= htmlspecialchars($display_name) ?></span>
              <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
                <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </button>
            <div class="user-menu">
              <?php if ($user_type === 'admin'): ?>
                <a href="../admin/admin_panel.php" class="user-menu-item">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                  </svg>
                  Admin Panel
                </a>
                <div class="user-menu-divider"></div>
                <a href="logout.php" class="user-menu-item logout">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                  </svg>
                  Logout
                </a>
              <?php elseif ($user_type === 'lawyer'): ?>
                <a href="../lawer/lawyer_panel.php" class="user-menu-item">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                  </svg>
                  Lawyer Panel
                </a>
                <div class="user-menu-divider"></div>
                <a href="logout.php" class="user-menu-item logout">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                  </svg>
                  Logout
                </a>
              <?php else: ?>
                <a href="../seller_panel/listing/intro.php" class="user-menu-item">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
                  </svg>
                  Create Listing
                </a>
                <a href="message/message.php" class="user-menu-item">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                  </svg>
                  Messages
                  <?php if ($unread_count > 0): ?>
                    <span class="message-badge"><?= $unread_count ?></span>
                  <?php endif; ?>
                </a>
                <a href="wish_lists.php" class="user-menu-item">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                  </svg>
                  Wishlist
                </a>
              <a href="../seller_panel/my_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
                </svg>
                My Listings
              </a>
              <div class="user-menu-divider"></div>
              <a href="profile/profile.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                  <circle cx="12" cy="7" r="4"/>
                </svg>
                My Profile
              </a>
              <a href="offer/offers.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                  <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
                </svg>
                Offers
              </a>
              <a href="logout.php" class="user-menu-item logout">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                  </svg>
                  Logout
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <!-- Mobile Menu -->
  <div class="mobile-menu" id="mobileMenu">
    <div class="mobile-menu-content">
      <button class="mobile-menu-close" id="mobileMenuClose">×</button>
      
      <div class="mobile-menu-header">
        <a class="mobile-menu-logo" href="../index.php">
          <img src="../logo/Transparent (1).png" alt="ListLeap" width="202" height="59" />
        </a>
      </div>
      
      <nav class="mobile-menu-links">
        <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
        <a href="view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="../index.php#pricing" class="mobile-menu-link">Pricing</a>
      </nav>
      
      <div class="mobile-menu-actions">
        <?php if (empty($username)): ?>
          <a href="login.php" class="btn btn--primary">Sign in</a>
        <?php else: ?>
          <div class="user-info">
            <p>Welcome, <?= htmlspecialchars($username) ?></p>
          </div>
          <?php if ($user_type === 'admin'): ?>
            <a href="../admin/admin_panel.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
              </svg>
              Admin Panel
            </a>
          <?php elseif ($user_type === 'lawyer'): ?>
            <a href="../lawer/lawyer_panel.php" class="btn btn--outline">Lawyer Panel</a>
          <?php else: ?>
            <a href="../seller_panel/listing/intro.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
              </svg>
              Create Listing
            </a>
            <a href="message/message.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
              </svg>
              Messages
              <?php if ($unread_count > 0): ?>
                <span class="message-badge"><?= $unread_count ?></span>
              <?php endif; ?>
            </a>
            <a href="wish_lists.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
              </svg>
              Wishlist
            </a>
            <a href="../seller_panel/my_lists.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
              </svg>
              My Listings
            </a>
            <a href="profile/profile.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
              My Profile
            </a>
            <a href="offer/offers.php" class="btn btn--outline">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
              </svg>
              Offers
            </a>
          <?php endif; ?>
          <a href="logout.php" class="btn btn--primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 8px;">
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
            </svg>
            Logout
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Main -->
  <main class="view-lists-main">
    <div class="view-lists-container">
      <?php if ($err): ?>
        <div class="error-section">
          <h2>Error</h2>
          <p><?= htmlspecialchars($err) ?></p>
          <a href="view_lists.php" class="btn-back">← Back to Properties</a>
        </div>

      <?php elseif ($post): ?>
        <!-- 상세 페이지 -->
        <div class="property-detail-page">
          <!-- Hero Image Gallery -->
          <div class="detail-hero-gallery">
            <?php if (!empty($post_images)): ?>
              <div class="detail-main-image">
                <img id="mainImage" src="<?= htmlspecialchars($post_images[0]) ?>" alt="<?= htmlspecialchars($post['title']) ?>">
                <?php if (count($post_images) > 1): ?>
                  <div class="gallery-controls">
                    <button class="gallery-nav-btn prev-btn" onclick="previousImage()" aria-label="Previous image">
                      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="15 18 9 12 15 6"></polyline>
                      </svg>
                    </button>
                    <button class="gallery-nav-btn next-btn" onclick="nextImage()" aria-label="Next image">
                      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="9 18 15 12 9 6"></polyline>
                      </svg>
                    </button>
                  </div>
                  <div class="image-counter">
                    <span id="imageCounter">1 / <?= count($post_images) ?></span>
                  </div>
                <?php endif; ?>
              </div>
              <?php if (count($post_images) > 1): ?>
                <div class="detail-thumbnail-gallery">
                  <?php foreach ($post_images as $idx => $img): ?>
                    <div class="detail-thumbnail <?= $idx === 0 ? 'active' : '' ?>" onclick="showImage(<?= $idx ?>)">
                      <img src="<?= htmlspecialchars($img) ?>" alt="Thumbnail <?= $idx + 1 ?>">
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            <?php else: ?>
              <div class="detail-no-image">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                  <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                  <circle cx="8.5" cy="8.5" r="1.5"></circle>
                  <polyline points="21 15 16 10 5 21"></polyline>
                </svg>
                <p>No images available</p>
              </div>
            <?php endif; ?>
          </div>

          <!-- Property Information -->
          <div class="detail-content-container">
            <div class="detail-main-info">
              <div class="detail-header">
                <div class="detail-title-section">
                  <h1 class="detail-title"><?= htmlspecialchars($post['title']) ?></h1>
                  <div class="detail-address">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                      <circle cx="12" cy="10" r="3"></circle>
                    </svg>
                    <span><?= htmlspecialchars($post['address']) ?></span>
                  </div>
                </div>
                <div class="detail-price">$<?= number_format($post['price']) ?></div>
              </div>

              <div class="detail-specs">
                <div class="spec-item">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                  </svg>
                  <div class="spec-content">
                    <span class="spec-label">Bedrooms</span>
                    <span class="spec-value"><?= $post['bedrooms'] ?></span>
                  </div>
                </div>
                <div class="spec-item">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 6h6v6H9z"></path>
                    <path d="M20 14h-2v-2h-2v2h-2v2h2v2h2v-2h2z"></path>
                    <path d="M6 18h4v-4H6z"></path>
                  </svg>
                  <div class="spec-content">
                    <span class="spec-label">Bathrooms</span>
                    <span class="spec-value"><?= $post['bathrooms'] ?></span>
                  </div>
                </div>
                <div class="spec-item">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                  </svg>
                  <div class="spec-content">
                    <span class="spec-label">Area</span>
                    <span class="spec-value"><?= number_format($post['area']) ?> sq ft</span>
                  </div>
                </div>
                <div class="spec-item">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="7"></rect>
                    <rect x="14" y="3" width="7" height="7"></rect>
                    <rect x="14" y="14" width="7" height="7"></rect>
                    <rect x="3" y="14" width="7" height="7"></rect>
                  </svg>
                  <div class="spec-content">
                    <span class="spec-label">Type</span>
                    <span class="spec-value"><?= ucfirst($post['property_type']) ?></span>
                  </div>
                </div>
              </div>

              <div class="detail-description">
                <h2 class="description-title">Description</h2>
                <p class="description-text"><?= nl2br(htmlspecialchars($post['description'])) ?></p>
              </div>

              <div class="detail-meta">
                <div class="meta-row">
                  <span class="meta-label">Listed by</span>
                  <span class="meta-value"><?= htmlspecialchars($post['user_name']) ?></span>
                </div>
                <div class="meta-row">
                  <span class="meta-label">Posted on</span>
                  <span class="meta-value"><?= date('F j, Y', strtotime($post['created_at'])) ?></span>
                </div>
                <?php if (!empty($post['contact_info'])): ?>
                  <div class="meta-row contact-row">
                    <span class="meta-label">Contact</span>
                    <span class="meta-value contact-link"><?= htmlspecialchars($post['contact_info']) ?></span>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="detail-actions">
              <a href="view_lists.php" class="btn-secondary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <line x1="19" y1="12" x2="5" y2="12"></line>
                  <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                Back to listings
              </a>
              <?php if ($user_id && $post['user_id'] != $user_id): ?>
                <button onclick="toggleWishlist(<?= $post['post_id'] ?>)" class="btn-wishlist-new" id="wishlist-btn-<?= $post['post_id'] ?>">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                  </svg>
                  <span id="wishlist-text-<?= $post['post_id'] ?>">Save</span>
                </button>
                <a href="report_post.php?post_id=<?= $post['post_id'] ?>" class="btn-report-new">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                  </svg>
                  Report
                </a>
              <?php endif; ?>
            </div>
          </div>
        </div>

      <?php else: ?>
        <!-- 목록 페이지 -->
        <div class="properties-list-view">
          <?php if (empty($properties)): ?>
            <div class="empty-state">
              <h3>No properties available</h3>
              <p>Check back later for new listings</p>
            </div>
          <?php else: ?>
            <div class="map-properties-layout">
              <!-- Mobile Bottom Nav (fixed at bottom, always visible) -->
              <div class="mobile-bottom-nav-list" id="mobileBottomNav">
                <button class="mobile-nav-btn active" id="mobileMapBtn">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon>
                    <line x1="8" y1="2" x2="8" y2="18"></line>
                    <line x1="16" y1="6" x2="16" y2="22"></line>
                  </svg>
                  Map
                </button>
                <button class="mobile-nav-btn" id="mobileListBtnInside">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="3" width="7" height="7"></rect>
                    <rect x="14" y="3" width="7" height="7"></rect>
                    <rect x="14" y="14" width="7" height="7"></rect>
                    <rect x="3" y="14" width="7" height="7"></rect>
                  </svg>
                  Browse
                </button>
                <a href="wish_lists.php" class="mobile-nav-btn">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                  </svg>
                  Favorites
                </a>
              </div>

              <div class="map-section">
                <div id="map" class="google-map"></div>
              </div>

              <div class="properties-section" id="propertiesSection">
                <div class="properties-header">
                  <div class="filter-bar">
                    <div class="filter-group">
                      <label class="filter-label">Where</label>
                      <input type="text" id="locationFilter" class="filter-input" placeholder="Search locations" />
                    </div>
                    <div class="filter-group">
                      <label class="filter-label">Beds</label>
                      <select id="bedsFilter" class="filter-select">
                        <option value="">Any</option>
                        <option value="1">1</option>
                        <option value="2">2</option>
                        <option value="3">3</option>
                        <option value="4">4</option>
                        <option value="5">5+</option>
                      </select>
                    </div>
                    <div class="filter-group">
                      <label class="filter-label">Baths</label>
                      <select id="bathsFilter" class="filter-select">
                        <option value="">Any</option>
                        <option value="1">1</option>
                        <option value="2">2</option>
                        <option value="3">3</option>
                        <option value="4">4+</option>
                      </select>
                    </div>
                    <div class="filter-group">
                      <label class="filter-label">Min Price</label>
                      <input type="number" id="minPriceFilter" class="filter-input" placeholder="Min price" min="0" step="1000" />
                    </div>
                    <div class="filter-group">
                      <label class="filter-label">Max Price</label>
                      <input type="number" id="maxPriceFilter" class="filter-input" placeholder="Max price" min="0" step="1000" />
                    </div>
                    <button id="searchBtn" class="filter-btn">
                      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                      </svg>
                      Search
                    </button>
                  </div>
                  <div id="resultsCount" class="results-count"><?= count($properties) ?> homes for sale</div>
                </div>

                <div id="propertiesList" class="properties-list">
                  <?php foreach ($properties as $property): ?>
                    <?php
                      // 대표 이미지 결정 (main_image → images[0])
                      $display_image = '';
                      if (!empty($property['main_image'])) {
                        $display_image = resolveImagePath($property['main_image']);
                      } elseif (!empty($property['images'])) {
                        $display_image = resolveImagePath($property['images'][0]);
                      }
                    ?>
                    <div class="property-item" onclick="viewProperty(<?= $property['post_id'] ?>)"
                         data-post-id="<?= $property['post_id'] ?>"
                         data-lat="<?= htmlspecialchars($property['latitude'] ?? '') ?>"
                         data-lng="<?= htmlspecialchars($property['longitude'] ?? '') ?>"
                         data-address="<?= htmlspecialchars($property['address']) ?>">

                      <div class="property-image">
                        <?php if (!empty($display_image)): ?>
                          <img src="<?= htmlspecialchars($display_image) ?>" alt="<?= htmlspecialchars($property['title']) ?>"
                               onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                          <div class="placeholder-image" style="display:none">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                              <path d="M3 9L12 2L21 9V20a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9Z" stroke="currentColor" stroke-width="2"/>
                            </svg>
                          </div>
                        <?php else: ?>
                          <div class="placeholder-image">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                              <path d="M3 9L12 2L21 9V20a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9Z" stroke="currentColor" stroke-width="2"/>
                            </svg>
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="property-content">
                        <div class="property-price">$<?= number_format($property['price']) ?></div>
                        <div class="property-details-line">
                          <span class="detail-with-icon">
                            <img src="../icon/bedroom.jpg" alt="bedroom" width="16" height="16">
                            <?= $property['bedrooms'] ?> bds
                          </span>
                          <span>•</span>
                          <span class="detail-with-icon">
                            <img src="../icon/bathroom.jpg" alt="bathroom" width="16" height="16">
                            <?= $property['bathrooms'] ?> ba
                          </span>
                          <span>•</span>
                          <span><?= number_format($property['area']) ?> sqft</span>
                          <span>•</span>
                          <span><?= ucfirst($property['property_type']) ?></span>
                        </div>
                        <div class="property-address"><?= htmlspecialchars($property['address']) ?></div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <!-- 상세 이미지 갤러리용 -->
  <script data-images='<?= json_encode($post_images) ?>' src="js/view_lists.js"></script>

  <script>
    // ====== 공통 ======
    function viewProperty(postId){ location.href = `post.php?post_id=${postId}`; }

    function escapeHtml(str){
      return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;')
        .replace(/'/g,'&#039;');
    }

    // ====== Wishlist ======
    function toggleWishlist(postId){
      fetch('wishlist_api.php', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'action=check&post_id='+postId
      }).then(r=>r.json()).then(data=>{
        if(!data.success) return;
        if(data.in_wishlist) removeFromWishlist(postId);
        else addToWishlist(postId);
      }).catch(()=>alert('An error occurred. Please try again.'));
    }
    function addToWishlist(postId){
      fetch('wishlist_api.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'action=add&post_id='+postId})
      .then(r=>r.json()).then(d=>{ if(d.success) updateWishlistButton(postId,true); else alert(d.message||'Failed'); });
    }
    function removeFromWishlist(postId){
      fetch('wishlist_api.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'action=remove&post_id='+postId})
      .then(r=>r.json()).then(d=>{ if(d.success) updateWishlistButton(postId,false); else alert(d.message||'Failed'); });
    }
    function checkWishlistStatus(postId){
      fetch('wishlist_api.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'action=check&post_id='+postId})
      .then(r=>r.json()).then(d=>{ if(d.success) updateWishlistButton(postId, d.in_wishlist); });
    }
    function updateWishlistButton(postId, inWishlist){
      const btn  = document.getElementById('wishlist-btn-'+postId);
      const text = document.getElementById('wishlist-text-'+postId);
      if(!btn || !text) return;
      if(inWishlist){ 
        btn.classList.add('wishlisted'); 
        text.textContent='Saved'; 
      } else { 
        btn.classList.remove('wishlisted'); 
        text.textContent='Save'; 
      }
    }

    // ====== Check Wishlist Status on Page Load ======
    <?php if ($post && $user_id && $post['user_id'] != $user_id): ?>
    document.addEventListener('DOMContentLoaded', function() {
      checkWishlistStatus(<?= $post['post_id'] ?>);
    });
    <?php endif; ?>

    // ====== Filter Functionality ======
    <?php if (empty($post) && !empty($properties)): ?>
    let allProperties = <?= json_encode($properties, JSON_UNESCAPED_UNICODE) ?>;
    let filteredProperties = [...allProperties];
    
    // 필터 기능 초기화
    document.addEventListener('DOMContentLoaded', function() {
      const searchBtn = document.getElementById('searchBtn');
      if (searchBtn) {
        searchBtn.addEventListener('click', applyFilters);
      }
      
      // Enter 키로도 검색 가능
      const locationFilter = document.getElementById('locationFilter');
      const minPriceFilter = document.getElementById('minPriceFilter');
      const maxPriceFilter = document.getElementById('maxPriceFilter');
      
      if (locationFilter) {
        locationFilter.addEventListener('keypress', function(e) {
          if (e.key === 'Enter') {
            applyFilters();
          }
        });
      }
      
      if (minPriceFilter) {
        minPriceFilter.addEventListener('keypress', function(e) {
          if (e.key === 'Enter') {
            applyFilters();
          }
        });
      }
      
      if (maxPriceFilter) {
        maxPriceFilter.addEventListener('keypress', function(e) {
          if (e.key === 'Enter') {
            applyFilters();
          }
        });
      }
    });
    
    function applyFilters() {
      const location = document.getElementById('locationFilter').value.toLowerCase().trim();
      const beds = document.getElementById('bedsFilter').value;
      const baths = document.getElementById('bathsFilter').value;
      const minPrice = document.getElementById('minPriceFilter').value;
      const maxPrice = document.getElementById('maxPriceFilter').value;
      
      console.log('필터 적용:', { location, beds, baths, minPrice, maxPrice });
      
      // Price validation
      if (minPrice && maxPrice && parseInt(minPrice) > parseInt(maxPrice)) {
        alert('Minimum price cannot be greater than maximum price.');
        return;
      }
      
      // 필터링 로직
      filteredProperties = allProperties.filter(property => {
        // 위치 필터
        if (location && !property.address.toLowerCase().includes(location)) {
          return false;
        }
        
        // 침실 필터
        if (beds) {
          const propertyBeds = parseInt(property.bedrooms);
          const filterBeds = parseInt(beds);
          if (beds === '5' && propertyBeds < 5) {
            return false;
          } else if (beds !== '5' && propertyBeds !== filterBeds) {
            return false;
          }
        }
        
        // 욕실 필터
        if (baths) {
          const propertyBaths = parseInt(property.bathrooms);
          const filterBaths = parseInt(baths);
          if (baths === '4' && propertyBaths < 4) {
            return false;
          } else if (baths !== '4' && propertyBaths !== filterBaths) {
            return false;
          }
        }
        
        // 가격 필터
        const propertyPrice = parseInt(property.price);
        if (minPrice && propertyPrice < parseInt(minPrice)) {
          return false;
        }
        if (maxPrice && propertyPrice > parseInt(maxPrice)) {
          return false;
        }
        
        return true;
      });
      
      console.log('필터링된 매물 수:', filteredProperties.length);
      
      // UI 업데이트
      updatePropertiesList();
      updateResultsCount();
      updateMapMarkers();
    }
    
    // JavaScript에서 이미지 경로 처리 함수
    function resolveImagePathJS(image) {
      if (!image || image.trim() === '') return '';
      if (image.startsWith('http')) return image;
      
      // 파일명만 추출
      const filename = image.split('/').pop();
      
      // 시도할 경로들 (JavaScript 기준)
      const candidates = [
        // seller_panel/listing/file_upload 우선
        '../seller_panel/listing/file_upload/' + filename,
        'seller_panel/listing/file_upload/' + filename,
        // 원래 경로 조합들
        '../seller_panel/' + image,
        'seller_panel/' + image,
        '../' + image,
        image,
        // file_upload 루트에 존재할 수도 있음
        '../listing/file_upload/' + filename,
        'listing/file_upload/' + filename,
      ];
      
      // 첫 번째 후보 경로를 반환
      return candidates[0];
    }
    
    // 이미지 로딩 실패 시 대체 경로 시도
    function handleImageError(img, originalSrc) {
      const candidates = [
        '../seller_panel/listing/file_upload/' + originalSrc.split('/').pop(),
        'seller_panel/listing/file_upload/' + originalSrc.split('/').pop(),
        '../seller_panel/' + originalSrc,
        'seller_panel/' + originalSrc,
        '../' + originalSrc,
        originalSrc,
        '../listing/file_upload/' + originalSrc.split('/').pop(),
        'listing/file_upload/' + originalSrc.split('/').pop(),
      ];
      
      let currentIndex = candidates.indexOf(originalSrc);
      if (currentIndex < candidates.length - 1) {
        img.src = candidates[currentIndex + 1];
      } else {
        // 모든 경로 시도 실패 시 placeholder 표시
        img.style.display = 'none';
        const placeholder = img.nextElementSibling;
        if (placeholder) {
          placeholder.style.display = 'flex';
        }
      }
    }
    
    function updatePropertiesList() {
      const propertiesList = document.getElementById('propertiesList');
      if (!propertiesList) return;
      
      if (filteredProperties.length === 0) {
        propertiesList.innerHTML = `
          <div style="padding: 40px; text-align: center; color: #666;">
            <h3>No properties found</h3>
            <p>Try adjusting your search criteria</p>
          </div>
        `;
        return;
      }
      
      let html = '';
      filteredProperties.forEach(property => {
        // 대표 이미지 결정 및 경로 처리
        let displayImage = '';
        if (property.main_image && property.main_image.trim() !== '') {
          displayImage = resolveImagePathJS(property.main_image);
        } else if (property.images && property.images.length > 0 && property.images[0].trim() !== '') {
          displayImage = resolveImagePathJS(property.images[0]);
        }
        
        html += `
          <div class="property-item" onclick="viewProperty(${property.post_id})"
               data-post-id="${property.post_id}"
               data-lat="${property.latitude || ''}"
               data-lng="${property.longitude || ''}"
               data-address="${escapeHtml(property.address)}">
            <div class="property-image">
              ${displayImage ? 
                `<img src="${escapeHtml(displayImage)}" alt="${escapeHtml(property.title)}" 
                     onerror="handleImageError(this, '${escapeHtml(displayImage)}')"
                     onload="this.nextElementSibling.style.display='none';">
                 <div class="placeholder-image" style="display:none">
                   <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                     <path d="M3 9L12 2L21 9V20a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9Z" stroke="currentColor" stroke-width="2"/>
                   </svg>
                 </div>` :
                `<div class="placeholder-image">
                   <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                     <path d="M3 9L12 2L21 9V20a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9Z" stroke="currentColor" stroke-width="2"/>
                   </svg>
                 </div>`
              }
            </div>
            <div class="property-content">
              <div class="property-price">$${Number(property.price).toLocaleString()}</div>
              <div class="property-details-line">
                <span class="detail-with-icon">
                  <img src="../icon/bedroom.jpg" alt="bedroom" width="16" height="16">
                  ${property.bedrooms} bds
                </span>
                <span>•</span>
                <span class="detail-with-icon">
                  <img src="../icon/bathroom.jpg" alt="bathroom" width="16" height="16">
                  ${property.bathrooms} ba
                </span>
                <span>•</span>
                <span>${Number(property.area).toLocaleString()} sqft</span>
                <span>•</span>
                <span>${property.property_type.charAt(0).toUpperCase() + property.property_type.slice(1)}</span>
              </div>
              <div class="property-address">${escapeHtml(property.address)}</div>
            </div>
          </div>
        `;
      });
      
      propertiesList.innerHTML = html;
    }
    
    function updateResultsCount() {
      const resultsCount = document.getElementById('resultsCount');
      if (resultsCount) {
        const minPrice = document.getElementById('minPriceFilter').value;
        const maxPrice = document.getElementById('maxPriceFilter').value;
        
        let priceRangeText = '';
        if (minPrice || maxPrice) {
          const min = minPrice ? `$${parseInt(minPrice).toLocaleString()}` : 'Any';
          const max = maxPrice ? `$${parseInt(maxPrice).toLocaleString()}` : 'Any';
          priceRangeText = ` (${min} - ${max})`;
        }
        
        resultsCount.textContent = `${filteredProperties.length} homes for sale${priceRangeText}`;
      }
    }
    
    function updateMapMarkers() {
      if (typeof addPropertyMarkers === 'function') {
        addPropertyMarkers(filteredProperties);
      }
    }
    
    // ====== Mobile Map/List Toggle ======
    document.addEventListener('DOMContentLoaded', function() {
      const mobileMapBtn = document.getElementById('mobileMapBtn');
      const mobileListBtnInside = document.getElementById('mobileListBtnInside');
      const propertiesSection = document.getElementById('propertiesSection');
      const mapSection = document.querySelector('.map-section');
      
      // CRITICAL: Force mobile layout
      function forceMobileLayout() {
        console.log('🔧 forceMobileLayout 실행, 화면 너비:', window.innerWidth);
        
        if (window.innerWidth <= 768) {
          const propertiesList = document.querySelector('.properties-list');
          const propertyItems = document.querySelectorAll('.property-item');
          
          console.log('📋 properties-list:', propertiesList);
          console.log('🏠 property-item 개수:', propertyItems.length);
          
          if (propertiesList) {
            propertiesList.style.setProperty('display', 'flex', 'important');
            propertiesList.style.setProperty('flex-direction', 'column', 'important');
            propertiesList.style.setProperty('width', '100%', 'important');
            propertiesList.style.setProperty('grid-template-columns', 'none', 'important');
            console.log('✅ properties-list 스타일 적용됨');
          }
          
          propertyItems.forEach((item, index) => {
            item.style.setProperty('display', 'flex', 'important');
            item.style.setProperty('flex-direction', 'column', 'important');
            item.style.setProperty('width', '100%', 'important');
            item.style.setProperty('max-width', '100%', 'important');
            item.style.setProperty('height', '500px', 'important');
            item.style.setProperty('min-height', '500px', 'important');
            item.style.setProperty('max-height', '500px', 'important');
            item.style.setProperty('margin', '0', 'important');
            item.style.setProperty('box-shadow', '0 1px 3px rgba(0, 0, 0, 0.1)', 'important');
            item.style.setProperty('border-radius', '12px', 'important');
            
            const img = item.querySelector('.property-image');
            if (img) {
              img.style.setProperty('height', '300px', 'important');
              img.style.setProperty('width', '100%', 'important');
              img.style.setProperty('border-radius', '12px 12px 0 0', 'important');
            }
            
            if (index === 0) {
              console.log('✅ 첫 번째 property-item 스타일:', {
                display: item.style.display,
                flexDirection: item.style.flexDirection,
                width: item.style.width
              });
            }
          });
          
          console.log('✅ 모든 스타일 적용 완료');
        } else {
          console.log('ℹ️ 데스크톱 모드 (너비 > 768px)');
        }
      }
      
      // Apply on load
      setTimeout(function() {
        forceMobileLayout();
        console.log('🚀 초기 레이아웃 적용');
      }, 100);
      
      // Apply on resize
      window.addEventListener('resize', forceMobileLayout);
      
      // Mobile navigation toggle (only on mobile)
      if (propertiesSection && mapSection && window.innerWidth <= 768) {
        // Show map view
        if (mobileMapBtn) {
          mobileMapBtn.addEventListener('click', function() {
            propertiesSection.classList.remove('active');
            mapSection.classList.remove('hidden');
            
            // Update button states
            mobileMapBtn.classList.add('active');
            mobileListBtnInside.classList.remove('active');
            
            console.log('🗺️ 지도 뷰로 전환');
          });
        }
        
        // Show browse/list view
        if (mobileListBtnInside) {
          mobileListBtnInside.addEventListener('click', function() {
            propertiesSection.classList.add('active');
            mapSection.classList.add('hidden');
            
            // Update button states
            mobileMapBtn.classList.remove('active');
            mobileListBtnInside.classList.add('active');
            
            console.log('📋 Browse 뷰로 전환');
            setTimeout(forceMobileLayout, 100);
          });
        }
      }
    });

    // ====== Map (목록 페이지일 때만) ======
    let map, markers = [], markerClusterGroup = null;
    
    // 가격 포맷팅 함수 (간단하게)
    function formatPrice(price) {
      if (price >= 1000000) {
        return (price / 1000000).toFixed(1) + 'M';
      } else if (price >= 1000) {
        return (price / 1000).toFixed(0) + 'K';
      }
      return price.toLocaleString();
    }
    
    // 매물 카드로 스크롤하는 함수
    function scrollToProperty(postId) {
      const propertyCard = document.querySelector(`.property-item[data-post-id="${postId}"]`);
      if (propertyCard) {
        // 모바일에서 리스트 뷰로 전환
        if (window.innerWidth <= 768) {
          const propertiesSection = document.getElementById('propertiesSection');
          const mapSection = document.querySelector('.map-section');
          const mobileMapBtn = document.getElementById('mobileMapBtn');
          const mobileListBtn = document.getElementById('mobileListBtnInside');
          
          if (propertiesSection && mapSection) {
            propertiesSection.classList.add('active');
            mapSection.classList.add('hidden');
            if (mobileMapBtn) mobileMapBtn.classList.remove('active');
            if (mobileListBtn) mobileListBtn.classList.add('active');
          }
        }
        
        // 카드로 스크롤
        propertyCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        
        // 하이라이트 효과
        propertyCard.classList.add('highlight-property');
        setTimeout(() => {
          propertyCard.classList.remove('highlight-property');
        }, 2000);
      }
    }
    
    // 전역으로 노출
    window.scrollToProperty = scrollToProperty;
    
    // 전역 맵 초기화 함수
    function initMap() {
      console.log('Leaflet 지도 초기화 시작');
      const el = document.getElementById('map');
      if(!el) {
        console.error('맵 컨테이너를 찾을 수 없습니다');
        return;
      }

      try {
        // 캘거리 지역 경계 좌표 (남서, 북동)
        const calgaryBounds = [
          [50.8429, -114.3136], // 남서 (Southwest)
          [51.2131, -113.8754]  // 북동 (Northeast)
        ];

        // Leaflet 지도 초기화 - 캘거리 중심으로 (제한 없음)
        map = L.map('map', {
          center: [51.0447, -114.0719], // 캘거리 중심 좌표
          zoom: 11, // 캘거리 도시 전체가 잘 보이도록 줌 레벨 조정
          zoomControl: true,
          closePopupOnClick: true // 지도 클릭 시 팝업 닫기
        });

        // Leaflet 기본 attribution prefix 제거 (MapTiler와 OpenStreetMap만 표시)
        map.attributionControl.setPrefix('');

        // MapTiler Streets 타일 레이어 (Google Maps 스타일)
        const maptilerKey = window.MAPTILER_API_KEY || '';
        if (maptilerKey) {
          L.tileLayer(`https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=${maptilerKey}`, {
            attribution: '© <a href="https://www.maptiler.com/copyright/" target="_blank">MapTiler</a> © <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
            maxZoom: 22
          }).addTo(map);
        } else {
          // Fallback to OpenStreetMap if API key not set
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
          maxZoom: 19
        }).addTo(map);
        }

        // 캘거리 경계 표시 제거 (자유로운 지도 탐색 가능)

        // 마커 클러스터 그룹 초기화
        markerClusterGroup = L.markerClusterGroup({
          maxClusterRadius: 50,
          spiderfyOnMaxZoom: true,
          showCoverageOnHover: false,
          zoomToBoundsOnClick: true
        });

        console.log('Leaflet 지도 초기화 완료 - 캘거리 중심');
        addPropertyMarkers(<?= json_encode($properties, JSON_UNESCAPED_UNICODE) ?>);
      } catch (error) {
        console.error('맵 초기화 오류:', error);
        const mapContainer = document.getElementById('map');
        if (mapContainer) {
          mapContainer.innerHTML = `
            <div style="padding: 40px; text-align: center; background: #f8f9fa; border: 2px dashed #dee2e6; border-radius: 8px; height: 100%;">
              <div style="font-size: 48px; margin-bottom: 16px;">🗺️</div>
              <h3 style="color: #495057; margin-bottom: 12px;">지도를 불러올 수 없습니다</h3>
              <p style="color: #6c757d;">지도 초기화 중 오류가 발생했습니다.</p>
            </div>
          `;
        }
      }
    }

    // 페이지 로드 시 지도 초기화
    document.addEventListener('DOMContentLoaded', function() {
      if (document.getElementById('map')) {
        initMap();
      }
    });

    function addPropertyMarkers(data){
      // 기존 마커 제거
      if (markerClusterGroup) {
        markerClusterGroup.clearLayers();
      }
      markers = [];

      if (!map) {
        console.error('지도가 초기화되지 않았습니다');
        return;
      }

      const bounds = [];

      data.forEach(p => {
        const lat = parseFloat(p.latitude), lng = parseFloat(p.longitude);
        if (isNaN(lat) || isNaN(lng)) return;

        // 빨간색 핀 커스텀 아이콘 생성
        const customIcon = L.divIcon({
          className: 'custom-marker-pin',
          html: `<div class="marker-pin-wrapper" data-post-id="${p.post_id}">
            <div class="marker-pin">
              <div class="pin-head">
                <div class="pin-price">$${formatPrice(Number(p.price||0))}</div>
              </div>
              <div class="pin-point"></div>
            </div>
          </div>`,
          iconSize: [60, 60],
          iconAnchor: [30, 60],
          popupAnchor: [0, -60]
        });

        // 마커 생성
        const marker = L.marker([lat, lng], { icon: customIcon });

        // 이미지 경로 처리
        let imageUrl = '';
        if (p.main_image && p.main_image.trim() !== '') {
          imageUrl = resolveImagePathJS(p.main_image);
        } else if (p.images && p.images.length > 0 && p.images[0].trim() !== '') {
          imageUrl = resolveImagePathJS(p.images[0]);
        }

        // 팝업 내용 생성 (이미지 포함)
        const popupContent = `
          <div class="map-popup-content">
            ${imageUrl ? `
              <div class="popup-image">
                <img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(p.title||'')}" 
                     onerror="this.parentElement.style.display='none'">
              </div>
            ` : ''}
            <div class="popup-info">
              <div class="popup-title">${escapeHtml(p.title||'')}</div>
              <div class="popup-address">${escapeHtml(p.address||'')}</div>
              <div class="popup-price">$${Number(p.price||0).toLocaleString()}</div>
              <div class="popup-details">
                <span>${p.bedrooms} beds</span> • 
                <span>${p.bathrooms} baths</span> • 
                <span>${Number(p.area).toLocaleString()} sqft</span>
              </div>
              <button onclick="window.location.href='post.php?post_id=${p.post_id}'" class="popup-view-btn">
                View Property
              </button>
            </div>
          </div>
        `;

        marker.bindPopup(popupContent);
        
        // 마커 클릭 시 매물 카드로 스크롤
        marker.on('click', function() {
          scrollToProperty(p.post_id);
        });
        
        markers.push(marker);
        markerClusterGroup.addLayer(marker);
        bounds.push([lat, lng]);
      });

      // 마커 클러스터 그룹을 지도에 추가
      if (markerClusterGroup) {
        map.addLayer(markerClusterGroup);
      }

      // 캘거리 기본 경계 (매물이 없을 때 사용)
      const calgaryDefaultBounds = [
        [50.8429, -114.3136], // 남서
        [51.2131, -113.8754]  // 북동
      ];

      // 모든 마커가 보이도록 지도 범위 조정
      if (bounds.length > 0) {
        // 매물이 있을 때: 매물 위치에 맞춰 조정하되, 최소 줌 레벨 유지
        const boundsPadding = bounds.length === 1 ? [100, 100] : [50, 50];
        map.fitBounds(bounds, { 
          padding: boundsPadding,
          maxZoom: 14 // 단일 매물일 때 너무 확대되지 않도록
        });
      } else {
        // 매물이 없을 때: 캘거리 전체 영역 표시
        map.fitBounds(calgaryDefaultBounds, { padding: [30, 30] });
        console.log('매물이 없습니다. 캘거리 전체 영역을 표시합니다.');
      }
    }
    <?php endif; ?>
  </script>

  <!-- Footer -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="../index.php">
          <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high"/>
        </a>
        <p class="foot__tag">Modern real estate marketplace connecting buyers and sellers directly.</p>
      </div>
      <div class="foot__cols">
        <div class="foot__col">
          <h4>Product</h4>
          <a href="../index.php#features">Features</a>
          <a href="../index.php#pricing">Pricing</a>
          <a href="/company/how_it_works.php">How it works</a>
        </div>
        <div class="foot__col">
          <h4>Company</h4>
          <a href="../company/about.php">About</a>
          <a href="../company/trust_safety.php">Trust &amp; Safety</a>
          <a href="../company/Help_center.php">Help Center</a>
        </div>
        <div class="foot__col">
          <h4>Legal</h4>
          <a href="../company/Privacy_Policy.php">Privacy Policy</a>
          <a href="../company/Terms_of_Service.php">Terms of Service</a>
        </div>
      </div>
    </div>
    <div class="container foot__bottom">
      <span>© 2025 ListLeap. All rights reserved.</span>
    </div>
  </footer>

  <script src="../js/index.js" defer></script>
</body>
</html>
