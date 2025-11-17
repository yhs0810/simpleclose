<?php
/**
 * Admin View All Posts
 * 특정 사용자의 모든 게시물을 보여주는 관리자 페이지
 */

require_once 'env_admin.php';
require_once 'admin_auth.php';

// 어드민 인증 필수
requireAdminAuth();

// 어드민 사용자 정보 가져오기
$user_info = getAdminUserInfo();

$err = '';
$success = '';
$user_posts = [];
$user_info_detail = [];
$user_id = intval($_GET['user_id'] ?? 0);

if ($user_id <= 0) {
    $err = 'Invalid user ID.';
} else {
    try {
        $pdo = getDBConnection();
        
        // Get user information
        $stmt = $pdo->prepare("SELECT user_id, user_name, created_at FROM user WHERE user_id = :user_id LIMIT 1");
        $stmt->execute([':user_id' => $user_id]);
        $user_info_detail = $stmt->fetch();
        
        if (!$user_info_detail) {
            $err = 'User not found.';
        } else {
            // Get user's posts with images (중복 제거 및 고유 포스트 ID 보장)
            $stmt = $pdo->prepare("
                SELECT DISTINCT p.*, 
                       (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.post_id) as image_count
                FROM post p 
                WHERE p.user_id = :user_id 
                ORDER BY p.post_id ASC
            ");
            $stmt->execute([':user_id' => $user_id]);
            $user_posts = $stmt->fetchAll();
            
            // 포스트 ID 중복 제거 (추가 보안)
            $unique_posts = [];
            $seen_post_ids = [];
            
            foreach ($user_posts as $post) {
                $post_id = $post['post_id'];
                if (!in_array($post_id, $seen_post_ids)) {
                    $seen_post_ids[] = $post_id;
                    $unique_posts[] = $post;
                }
            }
            $user_posts = $unique_posts;
            
            // Get images for each post (각 포스트의 고유한 이미지들)
            foreach ($user_posts as &$post) {
                $stmt = $pdo->prepare("
                    SELECT DISTINCT image_path 
                    FROM post_images 
                    WHERE post_id = :post_id 
                    ORDER BY image_order ASC
                ");
                $stmt->execute([':post_id' => $post['post_id']]);
                $post['images'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
        }
    } catch (Exception $e) {
        $err = 'Database error: ' . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Posts - Admin Panel</title>
    <link rel="stylesheet" href="../css/index.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/admin_view_all_posts.css">
</head>
<body>
  <!-- Header Section (Index.css Style) -->
  <header class="topbar">
    <div class="container topbar__row">
      <!-- Logo -->
      <a class="brand" href="../index.php">
        <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59"/>
      </a>

      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <!-- Navigation -->
      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="../user/view_lists.php">Browse listings</a>
        <a href="../index.php#pricing">Pricing</a>
      </nav>

      <!-- User Menu -->
      <div class="nav-actions">
        <div class="user-dropdown">
          <button class="user-toggle" aria-expanded="false">
            <span class="user-name"><?= htmlspecialchars($user_info['username']) ?></span>
            <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
              <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
          <div class="user-menu">
            <a href="admin_panel.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M10.325 4.317C9.51375 2.56066 7.96505 1.22528 6.14415 0.608477C4.32326 -0.00832917 2.40938 -0.0588227 4.25773C-0.417005 6.10608 0.504444 7.94909 1.99746 9.01375C3.49048 10.0784 5.45692 10.1862 7.025 9.285C7.025 9.285 7.1 11 2 13.05C2 13.05 -1 16 6 17C13 18 16 21 24 17C24 17 20.975 14.925 18.975 13.125Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <span>Admin Panel</span>
            </a>
            <a href="../user/logout.php" class="user-menu-item logout">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9M16 17L21 12L16 7M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <span>Logout</span>
            </a>
          </div>
        </div>
      </div>
    </div>
  </header>
  
  <!-- Admin Main Content -->
  <main class="admin-main">
    <div class="admin-container">
      <!-- Admin Header -->
      <div class="admin-header">
        <h1>User Posts Management</h1>
        <p>View and manage user's property listings</p>
      </div>
      
      <div class="admin-content">
        <a href="admin_panel.php" class="back-button">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M19 12H5M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          Back to Admin Panel
        </a>
        
        
        <?php if ($success): ?>
            <div class="success">✅ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if (!empty($user_info_detail)): ?>
            <div class="user-info">
                <h3>👤 User Information</h3>
                <p><strong>Username:</strong> <?= htmlspecialchars($user_info_detail['user_name']) ?></p>
                <p><strong>User ID:</strong> #<?= $user_info_detail['user_id'] ?></p>
                <p><strong>Joined:</strong> <?= date('M j, Y', strtotime($user_info_detail['created_at'])) ?></p>
                <p><strong>Total Posts:</strong> <?= count($user_posts) ?></p>
                
            </div>
            
            <?php if (empty($user_posts)): ?>
                <div class="empty-state">
                    <h3>No Posts Found</h3>
                    <p>This user hasn't created any property listings yet.</p>
                </div>
            <?php else: ?>
                <h2>📝 User's Property Listings (<?= count($user_posts) ?>)</h2>
                <div class="posts-grid">
                    <?php foreach ($user_posts as $post): ?>
                        <div class="post-card">
                        <a href="../seller_panel/listing/preview.php?draft_id=<?= $post['post_id'] ?>" class="preview-link" target="_blank" style="position: absolute; top: 12px; right: 12px; padding: 8px 16px; background: #1e5aff; color: white; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; z-index: 10; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                <polyline points="14,2 14,8 20,8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                <line x1="16" y1="13" x2="8" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                <line x1="16" y1="17" x2="8" y2="17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            Preview
                        </a>
                        <a href="../user/post.php?post_id=<?= $post['post_id'] ?>" style="text-decoration: none; color: inherit;" target="_blank">
                            <div class="post-image-container">
                                <?php 
                                $display_image = '';
                                if (!empty($post['main_image']) && file_exists($post['main_image'])) {
                                    $display_image = $post['main_image'];
                                } elseif (!empty($post['images']) && file_exists($post['images'][0])) {
                                    $display_image = $post['images'][0];
                                }
                                ?>
                                <?php if (!empty($display_image)): ?>
                                    <img src="<?= htmlspecialchars($display_image) ?>" alt="<?= htmlspecialchars($post['title']) ?>" class="post-image">
                                <?php else: ?>
                                    <div class="post-image" style="display: flex; align-items: center; justify-content: center; background: #f3f4f6;">
                                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="post-content">
                                <h3 class="post-title"><?= htmlspecialchars($post['title']) ?></h3>
                                <p class="post-price">$<?= number_format($post['price']) ?></p>
                                
                                <div class="post-details">
                                    <span>🛏️ <?= $post['bedrooms'] ?> bed</span>
                                    <span>🚿 <?= $post['bathrooms'] ?> bath</span>
                                    <span>📐 <?= number_format($post['area']) ?> sq ft</span>
                                </div>
                                
                                <p class="post-address">📍 <?= htmlspecialchars($post['address']) ?></p>
                                
                                <p class="post-description"><?= htmlspecialchars(substr($post['description'], 0, 120)) ?><?= strlen($post['description']) > 120 ? '...' : '' ?></p>
                                
                                <div class="post-meta">
                                    <span class="post-status status-<?= $post['status'] ?>"><?= ucfirst($post['status']) ?></span>
                                    <span><?= date('M j, Y', strtotime($post['created_at'])) ?></span>
                                </div>
                            </div>
                        </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <!-- Footer -->
  <footer class="footer-light">
    <div class="container">
      <div class="foot__top">
        <div class="foot__brand">
          <div class="brand">
            <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59"/>
          </div>
          <p class="foot__tag">Find your perfect home with ListLeap - the smartest way to buy and sell properties.</p>
        </div>
        <div class="foot__cols">
          <div class="foot__col">
            <h4>Product</h4>
            <a href="/company/how_it_works.php">How it works</a>
            <a href="../user/view_lists.php">Browse listings</a>
            <a href="../index.php#pricing">Pricing</a>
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
      <div class="foot__bottom">
        <p>&copy; 2024 ListLeap. All rights reserved. | Admin Panel</p>
      </div>
    </div>
  </footer>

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
        <a href="../user/view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="../index.php#pricing" class="mobile-menu-link">Pricing</a>
        <div class="mobile-menu-divider"></div>
        <a href="admin_panel.php" class="mobile-menu-link">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M10.325 4.317C9.51375 2.56066 7.96505 1.22528 6.14415 0.608477C4.32326 -0.00832917 2.40938 -0.0588227 4.25773C-0.417005 6.10608 0.504444 7.94909 1.99746 9.01375C3.49048 10.0784 5.45692 10.1862 7.025 9.285C7.025 9.285 7.1 11 2 13.05C2 13.05 -1 16 6 17C13 18 16 21 24 17C24 17 20.975 14.925 18.975 13.125Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          Admin Panel
        </a>
        <a href="../user/logout.php" class="mobile-menu-link logout">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9M16 17L21 12L16 7M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          Logout
        </a>
      </nav>
    </div>
  </div>

  <script src="js/admin_panel.js"></script>
</body>
</html>
