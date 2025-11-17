<?php
/**
 * Wish Lists Page
 * 사용자의 찜목록을 보여주는 페이지
 */

session_start();
require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// Get user info from session
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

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
if ($user_id) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT profile_image FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $profile_image = $stmt->fetchColumn();
    } catch (Exception $e) {
        // Ignore error
    }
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
        
        $pending_requests = 0;
        $status_updates = 0;
        
        // Try to count showing requests (may fail if table/columns don't exist)
        try {
            // Count pending showing requests for sellers
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as pending_count
                FROM showing_requests
                WHERE seller_id = ? 
                AND status = 'pending'
            ");
            $stmt->execute([$user_id]);
            $pending_requests = $stmt->fetch()['pending_count'];
            
            // Count status updates (accepted/declined) for buyers that haven't been seen
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as update_count
                FROM showing_requests
                WHERE buyer_id = ? 
                AND status IN ('accepted', 'declined')
                AND notification_seen = FALSE
            ");
            $stmt->execute([$user_id]);
            $status_updates = $stmt->fetch()['update_count'];
        } catch (PDOException $e) {
            // Showing requests feature not available - silently continue
            error_log("Showing requests query failed in wish_lists.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $pending_requests + $status_updates;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
        error_log("Database error in wish_lists.php: " . $e->getMessage());
    }
}

$err = '';
$success = '';
$wishlist_items = [];

// Check if user is logged in
if (!$user_id) {
    header("Location: login.php");
    exit;
}

// Handle wishlist removal
if (isset($_GET['action']) && $_GET['action'] === 'remove' && isset($_GET['post_id'])) {
    $post_id = intval($_GET['post_id']);
    
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("DELETE FROM wishlist WHERE user_id = :user_id AND post_id = :post_id");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        
        if ($stmt->rowCount() > 0) {
            $success = "Item removed from wishlist!";
        } else {
            $err = "Item not found in wishlist.";
        }
    } catch (Exception $e) {
        $err = 'Failed to remove item: ' . $e->getMessage();
    }
}

// Load wishlist items
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT w.*, p.*, u.user_name,
               (SELECT image_path FROM post_images WHERE post_id = p.post_id ORDER BY image_order LIMIT 1) as first_image
        FROM wishlist w
        LEFT JOIN post p ON w.post_id = p.post_id
        LEFT JOIN user u ON p.user_id = u.user_id
        WHERE w.user_id = :user_id
        ORDER BY w.created_at DESC
    ");
    $stmt->execute([':user_id' => $user_id]);
    $wishlist_items = $stmt->fetchAll();
} catch (Exception $e) {
    $err = 'Failed to load wishlist: ' . $e->getMessage();
}
?>

<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Wishlist - Listleap</title>
  <link rel="stylesheet" href="../css/index.css">
  <link rel="stylesheet" href="css/buy_dashboard.css">
  <link rel="stylesheet" href="css/wish_lists.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header (match index.php) -->
  <header class="topbar">
    <div class="container topbar__row">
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
        <div class="user-info">
          <p>Welcome, <?= htmlspecialchars($display_name) ?></p>
        </div>
        <?php if ($user_type === 'admin'): ?>
          <a href="../admin/admin_panel.php" class="btn btn--outline">Admin Panel</a>
        <?php else: ?>
          <a href="../seller_panel/listing/intro.php" class="btn btn--outline">Create Listing</a>
          <a href="message/message.php" class="btn btn--outline">
            Messages
            <?php if ($unread_count > 0): ?>
              <span class="message-badge"><?= $unread_count ?></span>
            <?php endif; ?>
          </a>
          <a href="wish_lists.php" class="btn btn--outline">Wishlist</a>
          <a href="../seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn--primary">Logout</a>
      </div>
    </div>
  </div>

  <!-- Main Content -->
  <main class="wishlist-main">
    <div class="wishlist-container">
      <div class="wishlist-header">
        <h1>My Wishlist</h1>
        <p>Properties you've saved for later</p>
      </div>
      
      <?php if ($err): ?>
        <div class="alert alert-error">❌ <?= htmlspecialchars($err) ?></div>
      <?php endif; ?>
      
      <?php if ($success): ?>
        <div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div>
      <?php endif; ?>
      
      <?php if (empty($wishlist_items)): ?>
        <div class="empty-wishlist">
          <h3>Your wishlist is empty</h3>
          <p>Start browsing properties and add them to your wishlist!</p>
          <a href="view_lists.php" class="btn-browse">Browse Properties</a>
        </div>
      <?php else: ?>
        <div class="wishlist-grid">
          <?php foreach ($wishlist_items as $item): ?>
            <div class="wishlist-card">
               <?php 
               $display_image = '';
               if (!empty($item['first_image'])) {
                   // Check if it's a full URL
                   if (str_starts_with($item['first_image'], 'http')) {
                       $display_image = $item['first_image'];
                   } else {
                       // Try different path combinations
                       $possible_paths = [
                           '../seller_panel/' . $item['first_image'],
                           'seller_panel/' . $item['first_image'],
                           $item['first_image'],
                           '../' . $item['first_image'],
                           'listing/file_upload/' . basename($item['first_image']),
                           '../listing/file_upload/' . basename($item['first_image'])
                       ];
                       
                       foreach ($possible_paths as $path) {
                           if (file_exists($path)) {
                               $display_image = $path;
                               break;
                           }
                       }
                   }
               }
               ?>
              <?php if (!empty($display_image)): ?>
                <img src="<?= htmlspecialchars($display_image) ?>" alt="<?= htmlspecialchars($item['title']) ?>" class="wishlist-card-image">
             <?php else: ?>
                <div class="wishlist-card-image" style="display: flex; align-items: center; justify-content: center; color: #9ca3af;">
                  <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  </svg>
                </div>
              <?php endif; ?>
              
              <div class="wishlist-card-content">
                <h3 class="wishlist-card-title"><?= htmlspecialchars($item['title']) ?></h3>
                <div class="wishlist-card-price">$<?= number_format($item['price']) ?></div>
                
                <div class="wishlist-card-details">
                  <div class="wishlist-card-detail">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <?= $item['bedrooms'] ?> bed
                  </div>
                  <div class="wishlist-card-detail">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <?= $item['bathrooms'] ?> bath
                  </div>
                  <div class="wishlist-card-detail">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <?= number_format($item['area']) ?> sq ft
                  </div>
                </div>
                
                <div class="wishlist-card-actions">
                  <a href="post.php?post_id=<?= $item['post_id'] ?>" class="btn-view">View Details</a>
                  <a href="?action=remove&post_id=<?= $item['post_id'] ?>" class="btn-remove" onclick="return confirm('Remove from wishlist?')">Remove</a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <!-- Footer (match index.php) -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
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

  <script src="../js/index.js"></script>
</body>
</html>
