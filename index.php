<?php
require_once 'session/session_helper.php';
require_once 'config/env_loader.php';

// Get user info from session with validation
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

// 변호사인 경우 풀네임 가져오기
$display_name = $username; // 기본값은 username
if ($user_type === 'lawyer' && $user_id) {
    // 세션 시작 (아직 시작되지 않았다면)
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // 세션에서 full_name 확인
    if (isset($_SESSION['full_name']) && !empty($_SESSION['full_name'])) {
        $display_name = $_SESSION['full_name'];
    } else {
        // DB에서 조회
        try {
            $pdo_display = getDBConnection();
            $stmt = $pdo_display->prepare("SELECT full_name FROM lawyer WHERE lawyer_id = ?");
            $stmt->execute([$user_id]);
            $full_name = $stmt->fetchColumn();
            if ($full_name) {
                $display_name = $full_name;
                $_SESSION['full_name'] = $full_name; // 세션에 저장
            }
        } catch (Exception $e) {
            // 에러 무시, 기본값 사용
        }
    }
}

// Get unread message count + pending showing requests if user is logged in
$unread_count = 0;
if ($user_id) {
    try {
        $pdo = getDBConnection();
        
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
            error_log("Showing requests query failed in index.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
    }
}

// Get profile image
$profile_image = null;
if ($user_id) {
    try {
        $pdo_temp = getDBConnection();
        $stmt = $pdo_temp->prepare("SELECT profile_image FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $profile_image = $stmt->fetchColumn();
    } catch (Exception $e) {
        // Ignore error
    }
}

// Get latest 3 posts for Featured Listings
$featured_posts = [];
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT p.*, u.user_name
        FROM post p
        LEFT JOIN user u ON p.user_id = u.user_id
        WHERE p.status = 'active'
        ORDER BY p.created_at DESC
        LIMIT 3
    ");
    $stmt->execute();
    $featured_posts = $stmt->fetchAll();
    
    // Get first image from post_images for each post
    foreach ($featured_posts as &$post) {
        // If main_image is empty, try to get from post_images table
        if (empty($post['main_image'])) {
            $stmt_img = $pdo->prepare("
                SELECT image_path 
                FROM post_images 
                WHERE post_id = :post_id 
                ORDER BY image_order ASC 
                LIMIT 1
            ");
            $stmt_img->execute([':post_id' => $post['post_id']]);
            $first_image = $stmt_img->fetchColumn();
            if ($first_image) {
                $post['main_image'] = $first_image;
            }
        }
    }
    unset($post); // Break reference
} catch (Exception $e) {
    $featured_posts = [];
}

?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>ListLeap — Sell or buy a home</title>
  <meta name="description" content="Create a listing, chat with buyers, sign offers, and close—on one platform." />
  <link rel="icon" href="assets/favicon.ico" sizes="any">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/index.css" />
</head>
<body>
  <!-- Top navigation -->
  <header class="topbar">
    <div class="container topbar__row">
     <a class="brand" href="/">
  <img
    src="logo/Transparent (1).png"
    alt="ListLeap"
    class="brand__logo"
    width="202"
    height="59"
    decoding="async"
    fetchpriority="high"
  />
</a>
      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="user/view_lists.php">Browse listings</a>
        <a href="#pricing">Pricing</a>
      </nav>
      
      <div class="nav-actions">
        <?php if (empty($username)): ?>
        <a href="user/login.php" class="signin">Sign in</a>
        <a href="user/register.php" class="btn btn--primary">Get started free</a>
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
            <a href="admin/admin_panel.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
              </svg>
              Admin Panel
            </a>
            <div class="user-menu-divider"></div>
            <a href="user/logout.php" class="user-menu-item logout">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
              </svg>
              Logout
            </a>
            <?php elseif ($user_type === 'lawyer'): ?>
            <a href="lawer/lawyer_panel.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
              </svg>
              Lawyer Panel
            </a>
            <div class="user-menu-divider"></div>
            <a href="user/logout.php" class="user-menu-item logout">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
              </svg>
              Logout
            </a>
            <?php else: ?>
            <a href="seller_panel/listing/intro.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
              </svg>
              Create Listing
            </a>
            <a href="user/message/message.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
              </svg>
              Messages
              <?php if ($unread_count > 0): ?>
                <span class="message-badge"><?= $unread_count ?></span>
              <?php endif; ?>
            </a>
            <a href="user/wish_lists.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
          </svg>
              Wishlist
            </a>
            <a href="seller_panel/my_lists.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
          </svg>
              My Listings
            </a>
            <div class="user-menu-divider"></div>
            <a href="user/profile/profile.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
              My Profile
            </a>
            <a href="user/offer/offers.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
              </svg>
              Offers
            </a>
            <a href="user/logout.php" class="user-menu-item logout">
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
        <a class="mobile-menu-logo" href="/">
          <img src="logo/Transparent (1).png" alt="ListLeap" width="202" height="59" />
        </a>
      </div>
      
      <nav class="mobile-menu-links">
        <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
        <a href="user/view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="#pricing" class="mobile-menu-link">Pricing</a>
      </nav>
      
      <div class="mobile-menu-actions">
        <?php if (empty($username)): ?>
          <a href="user/login.php" class="btn btn--primary">Sign in</a>
        <?php else: ?>
          <div class="user-info">
            <p>Welcome, <?= htmlspecialchars($display_name) ?></p>
          </div>
          <?php if ($user_type === 'admin'): ?>
            <a href="admin/admin_panel.php" class="btn btn--outline">Admin Panel</a>
          <?php elseif ($user_type === 'lawyer'): ?>
            <a href="lawer/lawyer_panel.php" class="btn btn--outline">Lawyer Panel</a>
          <?php else: ?>
            <a href="seller_panel/listing/intro.php" class="btn btn--outline">Create Listing</a>
            <a href="user/message/message.php" class="btn btn--outline">
              Messages
              <?php if ($unread_count > 0): ?>
                <span class="message-badge"><?= $unread_count ?></span>
              <?php endif; ?>
            </a>
            <a href="user/wish_lists.php" class="btn btn--outline">Wishlist</a>
            <a href="seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
          <?php endif; ?>
          <a href="user/logout.php" class="btn btn--primary">Logout</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  
  <!-- 1) Hero -->
  <section class="hero">
    <div class="container hero__grid">
      <div class="hero__copy">
        <h1 class="hero__title">
          Make your move simple
          <!--<span class="accent">Simple. Smart. Secure.</span> -->
        </h1>
        <p class="hero__lead">
          Listing, messaging, offers, and closing with verified buyers — on one platform.
        </p>
        <div class="cta-row">
          <a class="btn btn--primary" href="user/register.php">Get started free <span aria-hidden="true" class="arrow">→</span></a>
          <a class="btn btn--outline" href="user/view_lists.php">Browse listings</a>
        </div>

        <div class="social-proof">
          <div class="stars" aria-label="5 out of 5 stars">
            <svg viewBox="0 0 24 24" width="18" height="18" class="star"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18" class="star"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18" class="star"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18" class="star"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18" class="star"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
          </div>
          <span class="proof-copy">Open beta — join early homeowners shaping ListLeap</span>
        </div>
      </div>
      
      <aside class="hero__visual">
        <div class="video-card">
          <button class="play-btn" aria-label="Play product demo">
            <span class="play-icon">
              <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="#1414B8" stroke-width="2.5">
                <path d="M8 5v14l11-7z" />
              </svg>
            </span>
          </button>
          <p class="video-caption">Product demo</p>
        </div>
      </aside>
    </div>
  </section>

 <!-- 2) Features (three-column) -->
 <section class="featured" id="featured">
    <div class="container">
      <h2 class="section__title center">Featured Listings</h2>
      <p class="section__lead center">Explore homes available now</p>

      <div class="listing-grid">
        <?php if (!empty($featured_posts)): ?>
          <?php foreach ($featured_posts as $post): ?>
            <article class="property-card">
              <a class="property-media" href="user/post.php?post_id=<?= $post['post_id'] ?>">
                 <?php 
                 $display_image = 'img/placeholder-property.jpg'; // Default placeholder
                 if (!empty($post['main_image'])) {
                     // Check if it's a full URL
                     if (str_starts_with($post['main_image'], 'http')) {
                         $display_image = $post['main_image'];
                     } else {
                         // If path starts with 'seller_panel/', just add leading slash
                         if (str_starts_with($post['main_image'], 'seller_panel/')) {
                             $display_image = '/' . $post['main_image'];
                         }
                         // If path starts with 'listing/file_upload/', prefix with seller_panel
                         elseif (str_starts_with($post['main_image'], 'listing/file_upload/')) {
                             $display_image = '/seller_panel/' . $post['main_image'];
                         }
                         // Otherwise treat as full path from root
                         else {
                             $display_image = '/' . ltrim($post['main_image'], './');
                         }
                     }
                 }
                 
                 // Fallback: if still no image, use placeholder
                 if (empty($display_image) || $display_image === 'img/placeholder-property.jpg') {
                     $display_image = '/icon/bathroom.jpg';
                 }
                 ?>
                 <?php if (!empty($display_image)): ?>
                   <img src="<?= htmlspecialchars($display_image) ?>" 
                        alt="<?= htmlspecialchars($post['title']) ?>"
                        onerror="this.src='/icon/bathroom.jpg';" 
                        loading="lazy" />
                   <div style="display: none; width: 100%; height: 300px; background: linear-gradient(135deg, #ffeded 0%, #ffe0e0 100%); flex-direction: column; align-items: center; justify-content: center; color: #c33; font-size: 12px; font-weight: 500; padding: 20px; text-align: center;">
                     <div style="font-size: 16px; margin-bottom: 10px;">Image Load Failed</div>
                     <div style="font-size: 10px; color: #999;">Path: <?= htmlspecialchars($display_image) ?></div>
                     <div style="font-size: 10px; color: #999;">DB: <?= htmlspecialchars($post['main_image']) ?></div>
                   </div>
                 <?php else: ?>
                   <div style="width: 100%; height: 300px; background: linear-gradient(135deg, #f5f5f5 0%, #e0e0e0 100%); display: flex; flex-direction: column; align-items: center; justify-content: center; color: #999; font-size: 12px; font-weight: 500; padding: 20px; text-align: center;">
                     <div style="font-size: 16px; margin-bottom: 10px;">No Image</div>
                     <div style="font-size: 10px; color: #ccc;">DB: <?= htmlspecialchars($post['main_image'] ?? 'empty') ?></div>
                     <div style="font-size: 10px; color: #ccc;">Post ID: <?= $post['post_id'] ?></div>
                   </div>
                 <?php endif; ?>
              </a>
              <div class="property-info">
                <div class="property-price">$<?= number_format($post['price']) ?></div>
                <div class="property-address"><?= htmlspecialchars($post['title']) ?></div>
                <div class="property-city"><?= htmlspecialchars($post['address']) ?></div>
                <ul class="property-meta">
                  <li class="meta">
                    <svg viewBox="0 0 24 24"><path d="M3 10h18M7 10V7a5 5 0 0 1 10 0v3M5 10v8h14v-8" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>
                    <?= $post['bedrooms'] ?>
                  </li>
                  <li class="meta">
                    <svg viewBox="0 0 24 24"><path d="M4 11h16M6 11v8h12v-8M8 11V7a4 4 0 0 1 8 0v4" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>
                    <?= $post['bathrooms'] ?>
                  </li>
                  <li class="meta">
                    <svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zM7 7h10v10H7z" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>
                    <?= number_format($post['area']) ?> sqft
                  </li>
                </ul>
              </div>
            </article>
          <?php endforeach; ?>
        <?php else: ?>
          <!-- Fallback content when no posts are available -->
          <article class="property-card">
            <a class="property-media" href="#"><img src="https://images.unsplash.com/photo-1570129477492-45c003edd2be?q=80&w=1170&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D" alt="Sample property" /></a>
            <div class="property-info">
              <div class="property-price">$875,000</div>
              <div class="property-address">123 Maple Street</div>
              <div class="property-city">Vancouver, BC</div>
              <ul class="property-meta">
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 10h18M7 10V7a5 5 0 0 1 10 0v3M5 10v8h14v-8" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>4</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M4 11h16M6 11v8h12v-8M8 11V7a4 4 0 0 1 8 0v4" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>3</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zM7 7h10v10H7z" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>2,400 sqft</li>
              </ul>
            </div>
          </article>
          
          <article class="property-card">
            <a class="property-media" href="#"><img src="https://images.unsplash.com/photo-1494526585095-c41746248156?q=80&w=1600&auto=format&fit=crop" alt="Sample property" /></a>
            <div class="property-info">
              <div class="property-price">$1,250,000</div>
              <div class="property-address">456 Ocean View Drive</div>
              <div class="property-city">Toronto, ON</div>
              <ul class="property-meta">
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 10h18M7 10V7a5 5 0 0 1 10 0v3M5 10v8h14v-8" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>3</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M4 11h16M6 11v8h12v-8M8 11V7a4 4 0 0 1 8 0v4" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>2</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zM7 7h10v10H7z" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>1,800 sqft</li>
              </ul>
            </div>
          </article>
          
          <article class="property-card">
            <a class="property-media" href="#"><img src="https://images.unsplash.com/photo-1560448204-e02f11c3d0e2?q=80&w=1600&auto=format&fit=crop" alt="Sample property" /></a>
            <div class="property-info">
              <div class="property-price">$695,000</div>
              <div class="property-address">789 Park Avenue</div>
              <div class="property-city">Calgary, AB</div>
              <ul class="property-meta">
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 10h18M7 10V7a5 5 0 0 1 10 0v3M5 10v8h14v-8" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>3</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M4 11h16M6 11v8h12v-8M8 11V7a4 4 0 0 1 8 0v4" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>2.5</li>
                <li class="meta"><svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zM7 7h10v10H7z" stroke-width="1.8" stroke="currentColor" fill="none" stroke-linecap="round"/></svg>2,100 sqft</li>
              </ul>
            </div>
          </article>
        <?php endif; ?>
      </div>
    </div>
    
<div class="cta-actions">
        <a href="user/view_lists.php" class="btn btn--primary">Browse Listings <span class="arrow" aria-hidden="true">→</span></a>
      </div>
  </section>
 
  
  <!-- 3) Steps -->
  <section class="steps" id="how">
    <div class="container">
      <h2 class="steps__title">How ListLeap works</h2>
      <p class="steps__lead">Four simple steps to transform your real estate experience</p>

      <div class="steps__grid">
        <article class="step-card">
          <div class="icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#1b33ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
            </svg>
          </div>
          <h3>Create</h3>
          <p>List your property in minutes with our simple listing builder.</p>
        </article>

        <article class="step-card">
          <div class="icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#1b33ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4v8z"/>
            </svg>
            </div>
          <h3>Chat</h3>
          <p>Connect directly with interested buyers and sellers.</p>
        </article>

        <article class="step-card">
          <div class="icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#1b33ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <rect x="4" y="3" width="16" height="18" rx="2"/>
              <path d="M8 7h8M8 11h8M8 15h5"/>
          </svg>
          </div>
          <h3>Offer</h3>
          <p>Make and receive offers with built‑in negotiation tools.</p>
        </article>

        <article class="step-card">
          <div class="icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#1b33ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
              <path d="M22 4L12 14l-3-3"/>
          </svg>
          </div>
          <h3>Sign</h3>
          <p>Complete transactions with secure e‑signature integration.</p>
        </article>
      </div>
    </div>
  </section>

  <!-- 4) Testimonials -->
  <section class="testimonials" id="testimonials">
    <div class="container">
      <h2 class="section__title center">What our users say</h2>
      <p class="section__lead center">Real stories from real estate success stories</p>

      <div class="t-grid">
        <article class="t-card">
          <div class="stars">
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
          </div>
          <blockquote>"ListLeap made buying our first home so much easier. The direct communication with sellers was a game‑changer."</blockquote>
          <footer><div class="name">Sarah Johnson</div><div class="role">Home Buyer</div></footer>
        </article>

        <article class="t-card">
          <div class="stars">
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
          </div>
          <blockquote>"Sold my house in 2 weeks! The transparent offer process and instant messaging saved so much time."</blockquote>
          <footer><div class="name">Mike Chen</div><div class="role">Property Seller</div></footer>
        </article>

        <article class="t-card">
          <div class="stars">
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
            <svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2l3.09 6.26L22 9.27l-5 4.88L18.18 22 12 18.56 5.82 22 7 14.15l-5-4.88 6.91-1.01L12 2z" fill="#f6b400"/></svg>
          </div>
          <blockquote>"The e‑signature feature streamlined our entire closing process. Highly recommend for serious buyers and sellers."</blockquote>
          <footer><div class="name">Emily Rodriguez</div><div class="role">Real Estate Investor</div></footer>
        </article>
      </div>
    </div>
  </section>

  <!-- 5) Pricing (two-column buyers/sellers) -->
  <section id="pricing" class="pricing v2">
  <div class="container">
    <header class="pricing__header">
      <h2>Simple, transparent pricing</h2>
      <p class="muted">No hidden fees, no surprises</p>
    </header>

    <div class="pricing__grid">
      <!-- Buyers -->
      <article class="card card--buyer">
        <h3 class="card__title">Buyers</h3>
        <div class="price">
          <span class="price__value">C$0</span>
          <span class="price__note">Always free for buyers</span>
        </div>
        <ul class="benefits">
          <li>Browse all listings</li>
          <li>Direct messaging with sellers</li>
          <li>Make unlimited offers</li>
          <li>E-signature included</li>
        </ul>
      </article>

      <!-- Sellers (tabbed) -->
      <section class="seller">
        <div class="tabs" role="tablist" aria-label="Seller plans">
          <button class="tab is-active" role="tab" aria-selected="true" aria-controls="plan-complete" id="tab-complete">
            Pay on Completion
            <span class="pill">Most Popular</span>
          </button>
          <button class="tab" role="tab" aria-selected="false" aria-controls="plan-flex" id="tab-flex">
            Flexi-Pay
          </button>
          <button class="tab" role="tab" aria-selected="false" aria-controls="plan-upfront" id="tab-upfront">
            Upfront Flat
          </button>
        </div>

        <article class="panel is-active" id="plan-complete" role="tabpanel" aria-labelledby="tab-complete">
          <h3 class="card__title">Pay on Completion</h3>
          <div class="price">
            <span class="price__value">0.9%</span>
            <span class="price__note">Cap C$4,999 · Min C$499</span>
          </div>
          <p class="lead">Pay only when your sale closes</p>
        </article>

        <article class="panel" id="plan-flex" role="tabpanel" aria-labelledby="tab-flex" hidden>
          <h3 class="card__title">Flexi-Pay</h3>
          <div class="price">
            <span class="price__value">C$299</span>
            <span class="price__note">now + 0.59% at close · Cap C$4,999</span>
          </div>
          <p class="lead">Lower total than Pay on Completion if you chip in a little upfront</p>
        </article>

        <article class="panel" id="plan-upfront" role="tabpanel" aria-labelledby="tab-upfront" hidden>
          <h3 class="card__title">Upfront Flat</h3>
          <div class="price">
            <span class="price__value">C$899</span>
            <span class="price__note">one-time</span>
          </div>
          <p class="lead">No success fee, ever</p>
        </article>

        <!-- One shared list for all seller plans -->
        <div class="includes">
          <h4>Every seller plan includes</h4>
          <ul class="benefits">
            <li>Unlimited listing creation</li>
            <li>Offer management dashboard</li>
            <li>Professional photo tools</li>
            <li>Contract management & e-sign</li>
          </ul>
        </div>
      </section>
    </div>

    <p class="pricing__legal muted">
      Prices before applicable taxes (GST/HST; QST in Québec). Deposits and sale proceeds are handled by your
      lawyer/notary or brokerage trust—ListLeap never holds client funds.
    </p>
  </div>
</section>

  <!-- 6) Security with Secure Payments -->
  <section class="security" id="security">
    <div class="container">
      <h2 class="section__title center">Safe and secure</h2>
      <p class="section__lead center">Your transactions are protected every step of the way</p>

      <div class="sec-grid">
        <div class="sec-item">
          <div class="sec-icon sec-icon--green" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V7l-8-4-8 4v5c0 6 8 10 8 10z"/>
            </svg>
          </div>
          <h3>ID Verification</h3>
          <p>All users undergo identity verification for secure transactions.</p>
        </div>

        <div class="sec-item">
          <div class="sec-icon sec-icon--blue" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#1b33ff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="9"/>
              <path d="M12 7v6l4 2"/>
                </svg>
          </div>
          <h3>Audit Logs</h3>
          <p>Complete transaction history and audit trails for transparency.</p>
            </div>

        <div class="sec-item">
          <div class="sec-icon sec-icon--purple" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#7c3aed" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zM8 11c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zM8 13c-2.67 0-8 1.34-8 4v2h10v-2c0-1.38.56-2.63 1.47-3.58A7.01 7.01 0 0 0 8 13zm8 0c-.98 0-1.9.12-2.73.34A5.99 5.99 0 0 1 20 17v2h-8v-2c0-1.24.45-2.38 1.2-3.29A10.4 10.4 0 0 1 16 13z"/>
            </svg>
          </div>
          <h3>Secure E‑Sign</h3>
          <p>Legally binding electronic signatures with full encryption.</p>
        </div>

        <div class="sec-item">
          <div class="sec-icon sec-icon--teal" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="#0e7490" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="2" y="5" width="20" height="14" rx="2"/>
              <path d="M2 10h20M7 15h2m3 0h5"/>
            </svg>
          </div>
          <h3>Secure payments</h3>
          <p>Protected escrow and bank‑grade encryption for funds.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 7) Final CTA (light) + Footer (light) -->
  <section class="cta-band--light">
    <div class="container cta-band__inner">
      <h2>Ready to get started?</h2>
      <p>Join thousands of homeowners who are buying and selling without the friction.</p>
      <div class="cta-actions">
        <a href="user/register.php" class="btn btn--primary">Get started free <span class="arrow" aria-hidden="true">→</span></a>
      </div>
    </div>
  </section>

  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="#">
          <img
            src="logo/Transparent (1).png"
            alt="ListLeap"
            class="brand__logo"
            width="195"
            height="52"
            decoding="async"
            fetchpriority="high"
          />
        </a>
        <p class="foot__tag">Modern real estate marketplace connecting buyers and sellers directly.</p>
      </div>

      <div class="foot__cols">
        <div class="foot__col">
          <h4>Product</h4>
          <a href="#features">Features</a>
          <a href="#pricing">Pricing</a>
          <a href="/company/how_it_works.php">How it works</a>
        </div>
        <div class="foot__col">
          <h4>Company</h4>
          <a href="company/about.php">About</a>
          <a href="company/trust_safety.php">Trust &amp; Safety</a>
          <a href="company/Help_center.php">Help Center</a>
        </div>
        <div class="foot__col">
          <h4>Legal</h4>
          <a href="company/Privacy_Policy.php">Privacy Policy</a>
          <a href="company/Terms_of_Service.php">Terms of Service</a>
        </div>
      </div>
    </div>
    <div class="container foot__bottom">
      <span>© 2025 ListLeap. All rights reserved.</span>
    </div>
  </footer>

  <script src="js/index.js" defer></script>
</body>
</html>
