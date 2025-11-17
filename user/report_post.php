<?php
/**
 * Report Post Page
 * 게시물 신고 페이지
 */

session_start();
require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// Get user info
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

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

$post_id = intval($_GET['post_id'] ?? 0);
$err = '';
$success = '';

// Get post information
$post = null;
if ($post_id > 0) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            SELECT p.*, u.user_name 
            FROM post p 
            LEFT JOIN user u ON p.user_id = u.user_id 
            WHERE p.post_id = :post_id
        ");
        $stmt->execute([':post_id' => $post_id]);
        $post = $stmt->fetch();
        
        if (!$post) {
            $err = 'Post not found.';
        } elseif ($post['user_id'] == $user_id) {
            $err = 'You cannot report your own post.';
        }
    } catch (Exception $e) {
        $err = 'Failed to load post: ' . $e->getMessage();
    }
} else {
    $err = 'Invalid post ID.';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $post) {
    $report_reason = $_POST['report_reason'] ?? '';
    $report_description = trim($_POST['report_description'] ?? '');
    
    if (empty($report_reason)) {
        $err = 'Please select a reason for reporting.';
    } else {
        try {
            $pdo = getDBConnection();
            
            // Check if user already reported this post
            $stmt = $pdo->prepare("SELECT report_id FROM reports WHERE post_id = :post_id AND reporter_user_id = :user_id");
            $stmt->execute([':post_id' => $post_id, ':user_id' => $user_id]);
            
            if ($stmt->fetch()) {
                $err = 'You have already reported this post.';
            } else {
                // Insert report
                $stmt = $pdo->prepare("
                    INSERT INTO reports (post_id, reporter_user_id, report_reason, report_description) 
                    VALUES (:post_id, :user_id, :reason, :description)
                ");
                $stmt->execute([
                    ':post_id' => $post_id,
                    ':user_id' => $user_id,
                    ':reason' => $report_reason,
                    ':description' => $report_description
                ]);
                
                $success = 'Thank you for your report. We will review it shortly.';
            }
        } catch (Exception $e) {
            $err = 'Failed to submit report: ' . $e->getMessage();
        }
    }
}
?>

<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Report Post - Listleap</title>
  <link rel="stylesheet" href="../css/index.css">
  <link rel="stylesheet" href="css/report_post.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <!-- Header -->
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
        <a href="../index.php" class="navlinks__link">Home</a>
        <a href="../listing/intro.php" class="navlinks__link">Selling</a>
        <a href="view_lists.php" class="navlinks__link">Buying</a>
      </nav>
      
      <div class="user-dropdown">
        <button class="user-toggle" aria-label="User menu" aria-expanded="false">
          <?php if (!empty($profile_image)): ?>
            <img src="<?= htmlspecialchars($profile_image) ?>" alt="Profile" class="user-avatar">
          <?php else: ?>
            <div class="user-avatar-placeholder">
              <?= strtoupper(substr($username, 0, 1)) ?>
            </div>
          <?php endif; ?>
          <span class="user-toggle__name"><?= htmlspecialchars($username) ?><?= $user_type === 'admin' ? ' (Admin)' : '' ?></span>
          <svg class="user-toggle__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M19 9L12 16L5 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </button>
        
        <div class="user-menu">
          <?php if ($user_type !== 'admin'): ?>
          <a href="../seller_panel/my_lists.php?user=<?= urlencode($username) ?>&type=<?= urlencode($user_type) ?>" class="user-menu-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M9 5H7C6.46957 5 5.96086 5.21071 5.58579 5.58579C5.21071 5.96086 5 6.46957 5 7V19C5 19.5304 5.21071 20.0391 5.58579 20.4142C5.96086 20.7893 6.46957 21 7 21H17C17.5304 21 18.0391 20.7893 18.4142 20.4142C18.7893 20.0391 19 19.5304 19 19V7C19 6.46957 18.7893 5.96086 18.4142 5.58579C18.96086 5.21071 17.5304 5 17 5H15M9 5C9 4.46957 9.21071 3.96086 9.58579 3.58579C9.96086 3.21071 10.4696 3 11 3H13C13.5304 3 14.0391 3.21071 14.4142 3.58579C14.7893 3.96086 15 4.46957 15 5M9 5C9 5.53043 9.21071 6.03914 9.58579 6.41421C9.96086 6.78929 10.4696 7 11 7H13C13.5304 7 14.0391 6.78929 14.4142 6.41421C14.7893 6.03914 15 5.53043 15 5M9 9H15M9 13H15M9 17H15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>My Lists</span>
          </a>
          <a href="wish_lists.php" class="user-menu-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M20.84 4.61C20.3292 4.099 19.7228 3.69364 19.0554 3.41708C18.3879 3.14052 17.6725 2.99817 16.95 2.99817C16.2275 2.99817 15.5121 3.14052 14.8446 3.41708C14.1772 3.69364 13.5708 4.099 13.06 4.61L12 5.67L10.94 4.61C9.9083 3.5783 8.50903 2.9987 7.05 2.9987C5.59096 2.9987 4.19169 3.5783 3.16 4.61C2.1283 5.6417 1.5487 7.04096 1.5487 8.5C1.5487 9.95904 2.1283 11.3583 3.16 12.39L12 21.23L20.84 12.39C21.351 11.8792 21.7563 11.2728 22.0329 10.6053C22.3095 9.93789 22.4518 9.22248 22.4518 8.5C22.4518 7.77752 22.3095 7.06211 22.0329 6.39467C21.7563 5.72723 21.351 5.1208 20.84 4.61Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Wishlist</span>
          </a>
          <a href="profile/profile.php" class="user-menu-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
              <circle cx="12" cy="7" r="4"/>
            </svg>
            <span>My Profile</span>
          </a>
          <a href="offer/offers.php" class="user-menu-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
              <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
            </svg>
            <span>Offers</span>
          </a>
          <?php endif; ?>
          <?php if ($user_type === 'admin'): ?>
          <a href="../admin/admin_panel.php" class="user-menu-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M10.325 4.317C9.51375 2.56066 7.96505 1.22528 6.14415 0.608477C4.32326 -0.00832917 2.40938 -0.0588227 4.25773C-0.417005 6.10608 0.504444 7.94909 1.99746 9.01375C3.49048 10.0784 5.45692 10.1862 7.025 9.285C7.025 9.285 7.1 11 2 13.05C2 13.05 -1 16 6 17C13 18 16 21 24 17C24 17 20.975 14.925 18.975 13.125Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Admin Panel</span>
          </a>
          <?php endif; ?>
          <a href="logout.php" class="user-menu-item logout-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9M16 17L21 12L16 7M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Logout</span>
          </a>
        </div>
      </div>
    </div>
  </header>

  <!-- Main Content -->
  <main class="report-main">
    <div class="report-container">
      <div class="report-card">
        <div class="report-header">
          <h1>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <line x1="4" y1="22" x2="4" y2="15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Report Post
          </h1>
          <p>Help us maintain a safe community by reporting inappropriate content.</p>
        </div>
        
        <div class="report-content">
          <?php if ($err): ?>
            <div class="alert alert-error">❌ <?= htmlspecialchars($err) ?></div>
          <?php endif; ?>
          
          <?php if ($success): ?>
            <div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div>
          <?php endif; ?>
          
          <?php if ($post && !$success): ?>
            <!-- Post Preview -->
            <div class="post-preview">
              <h3><?= htmlspecialchars($post['title']) ?></h3>
              <p>Posted by <?= htmlspecialchars($post['user_name']) ?> on <?= date('F j, Y', strtotime($post['created_at'])) ?></p>
            </div>
            
            <!-- Report Form -->
            <form method="POST">
              <div class="form-group">
                <label for="report_reason">Reason for reporting:</label>
                <select name="report_reason" id="report_reason" required>
                  <option value="">Select a reason...</option>
                  <option value="spam">Spam</option>
                  <option value="inappropriate">Inappropriate content</option>
                  <option value="fake">Fake or misleading information</option>
                  <option value="harassment">Harassment or bullying</option>
                  <option value="other">Other</option>
                </select>
              </div>
              
              <div class="form-group">
                <label for="report_description">Additional details (optional):</label>
                <textarea 
                  name="report_description" 
                  id="report_description" 
                  placeholder="Please provide any additional information that might help us understand your concern..."
                ></textarea>
              </div>
              
              <div class="form-actions">
                <a href="post.php?post_id=<?= $post_id ?>" class="btn-cancel">Cancel</a>
                <button type="submit" class="btn-submit">Submit Report</button>
              </div>
            </form>
          <?php elseif (!$post && !$success): ?>
            <div class="alert alert-error">
              <p>Unable to load the post you're trying to report.</p>
              <a href="view_lists.php" class="btn-cancel">Back to Properties</a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </main>

  <script src="../js/index.js" defer></script>
</body>
</html>
