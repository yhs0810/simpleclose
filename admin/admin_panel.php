<?php
/**
 * Working Admin Panel - Guaranteed to show users
 */

require_once 'env_admin.php';
require_once 'admin_auth.php';

// 어드민 인증 필수
requireAdminAuth();

// 어드민 사용자 정보 가져오기
$user_info = getAdminUserInfo();

$err = '';
$success = '';
$users = [];
$posts = [];
$current_page = $_GET['tab'] ?? 'users';

// Handle user management actions
if (isset($_GET['action']) && isset($_GET['user_id'])) {
    $user_id = intval($_GET['user_id']);
    $action = $_GET['action'];
    
    try {
        $pdo = getDBConnection();
        
        if ($action === 'delete_user') {
            // Delete user with confirmation
            if ($user_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM user WHERE user_id = :user_id");
                $stmt->execute([':user_id' => $user_id]);
                $success = "User deleted successfully!";
            }
        } elseif ($action === 'block_user') {
            // Create blocked_users table if not exists
            $stmt = $pdo->query("SHOW TABLES LIKE 'blocked_users'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("
                    CREATE TABLE blocked_users (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NOT NULL,
                        blocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )
                ");
            }
            
            // Block user
            $stmt = $pdo->prepare("INSERT IGNORE INTO blocked_users (user_id) VALUES (:user_id)");
            $stmt->execute([':user_id' => $user_id]);
            $success = "User blocked successfully!";
            
        } elseif ($action === 'unblock_user') {
            // Unblock user
            $stmt = $pdo->prepare("DELETE FROM blocked_users WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $user_id]);
            $success = "User unblocked successfully!";
        }
        
    } catch (Exception $e) {
        $err = 'Action failed: ' . $e->getMessage();
    }
} elseif (isset($_GET['action']) && isset($_GET['report_id'])) {
        $report_id = intval($_GET['report_id']);
        $action = $_GET['action'];
        
        try {
            $pdo = getDBConnection();
            
            if ($action === 'review_report') {
                $stmt = $pdo->prepare("UPDATE reports SET report_status = 'reviewed', reviewed_at = NOW(), reviewed_by = :admin_id WHERE report_id = :report_id");
                $stmt->execute([':admin_id' => $user_info['user_id'], ':report_id' => $report_id]);
                $success = "Report marked as reviewed!";
            } elseif ($action === 'dismiss_report') {
                $stmt = $pdo->prepare("UPDATE reports SET report_status = 'dismissed', reviewed_at = NOW(), reviewed_by = :admin_id WHERE report_id = :report_id");
                $stmt->execute([':admin_id' => $user_info['user_id'], ':report_id' => $report_id]);
                $success = "Report dismissed!";
            } elseif ($action === 'delete_report') {
                $stmt = $pdo->prepare("DELETE FROM reports WHERE report_id = :report_id");
                $stmt->execute([':report_id' => $report_id]);
                $success = "Report deleted successfully!";
            }
        } catch (Exception $e) {
            $err = 'Failed to process report: ' . $e->getMessage();
        }
}

// Handle post management actions
if (isset($_GET['action']) && isset($_GET['post_id'])) {
    $post_id = intval($_GET['post_id']);
    $action = $_GET['action'];
    
    try {
        $pdo = getDBConnection();
        
        if ($action === 'delete_post') {
            // Check if post exists and get owner info
            $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = :post_id");
            $stmt->execute([':post_id' => $post_id]);
            $post_owner = $stmt->fetch();
            
            if ($post_owner) {
                // Only allow deletion if current user is the owner or admin
                if ($post_owner['user_id'] == $user_info['user_id'] || $user_info['user_type'] === 'admin') {
                    // Delete post
                    $stmt = $pdo->prepare("DELETE FROM post WHERE post_id = :post_id");
                    $stmt->execute([':post_id' => $post_id]);
                    $success = "Post deleted successfully!";
                } else {
                    $err = "You can only delete your own posts.";
                }
            } else {
                $err = "Post not found.";
            }
        }
        
    } catch (Exception $e) {
        $err = 'Action failed: ' . $e->getMessage();
    }
}

// Load users for sure
try {
    $pdo = getDBConnection();
    
    // Simple, guaranteed to work query
    $stmt = $pdo->query("SELECT user_id, user_name, created_at FROM user ORDER BY created_at DESC");
    $users_raw = $stmt->fetchAll();
    
    foreach ($users_raw as $user) {
        // Get post count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM post WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $user['user_id']]);
        $post_count = $stmt->fetchColumn();
        
        // Check if user is blocked
        $stmt = $pdo->query("SHOW TABLES LIKE 'blocked_users'");
        $blocked_status = '';
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->prepare("SELECT blocked_at FROM blocked_users WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $user['user_id']]);
            $blocked_result = $stmt->fetchColumn();
            $blocked_status = $blocked_result ? $blocked_result : '';
        }
        
        $users[] = [
            'user_id' => $user['user_id'],
            'user_name' => $user['user_name'],
            'created_at' => $user['created_at'],
            'post_count' => $post_count,
            'blocked_status' => $blocked_status
        ];
    }
    
    // Load posts
    $stmt = $pdo->query("
        SELECT p.*, u.user_name,
               COALESCE(r.report_count, 0) as report_count
        FROM post p 
        LEFT JOIN user u ON p.user_id = u.user_id 
        LEFT JOIN (
            SELECT post_id, COUNT(*) as report_count 
            FROM reports 
            GROUP BY post_id
        ) r ON p.post_id = r.post_id
        ORDER BY p.created_at DESC
    ");
    $posts = $stmt->fetchAll();
    
    // Load pending review posts
    $stmt = $pdo->query("
        SELECT p.*, u.user_name
        FROM post p
        LEFT JOIN user u ON p.user_id = u.user_id
        WHERE p.listing_status = 'under_review'
        ORDER BY p.published_at DESC
    ");
    $pending_posts = $stmt->fetchAll();
    
    // Calculate today's new users
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user WHERE DATE(created_at) = :today");
    $stmt->execute([':today' => $today]);
    $today_users = $stmt->fetchColumn();
    
    // Load reports with report counts per post
    $reports = [];
    $reports_count = 0;
    try {
        // Check if reports table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'reports'");
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->query("
                SELECT r.*, p.title as post_title, p.user_id as post_author_id, 
                       u1.user_name as reporter_name, u2.user_name as post_author_name,
                       (SELECT COUNT(*) FROM reports r2 WHERE r2.post_id = r.post_id) as post_report_count
                FROM reports r 
                LEFT JOIN post p ON r.post_id = p.post_id 
                LEFT JOIN user u1 ON r.reporter_user_id = u1.user_id 
                LEFT JOIN user u2 ON p.user_id = u2.user_id 
                ORDER BY r.created_at DESC
            ");
            $reports = $stmt->fetchAll();
            $reports_count = count($reports);
        }
    } catch (Exception $e) {
        // Reports table might not exist yet
        $reports = [];
        $reports_count = 0;
    }
    
    // Load legal papers
    $legal_papers = [];
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'legal_papers'");
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->query("
                SELECT lp.*, p.title as post_title, p.address, p.listing_status,
                       u.user_name, u.email,
                       CASE 
                           WHEN lp.document_type = 'rpr_title_insurance' THEN 'RPR/Title Insurance'
                           WHEN lp.document_type = 'condo_package' THEN '콘도 문서 패키지'
                           WHEN lp.document_type = 'material_defect_disclosure' THEN 'Material Defect Disclosure'
                           WHEN lp.document_type = 'dower_consent' THEN 'Dower 동의서'
                           ELSE lp.document_type
                       END as document_type_display
                FROM legal_papers lp
                LEFT JOIN post p ON lp.post_id = p.post_id
                LEFT JOIN user u ON lp.user_id = u.user_id
                ORDER BY lp.upload_date DESC
            ");
            $legal_papers = $stmt->fetchAll();
        }
    } catch (Exception $e) {
        $legal_papers = [];
    }
    
    // Load offers
    $offers = [];
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'offers'");
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->query("
                SELECT o.*, p.title as post_title, p.address, p.price as asking_price,
                       u.user_name as buyer_name, u.email as buyer_email,
                       seller.user_name as seller_name, seller.email as seller_email
                FROM offers o
                LEFT JOIN post p ON o.post_id = p.post_id
                LEFT JOIN user u ON o.user_id = u.user_id
                LEFT JOIN user seller ON p.user_id = seller.user_id
                ORDER BY o.created_at DESC
            ");
            $offers = $stmt->fetchAll();
        }
    } catch (Exception $e) {
        $offers = [];
    }
    
} catch (Exception $e) {
    $err = 'Database error: ' . $e->getMessage();
    $today_users = 0;
    $reports = [];
    $legal_papers = [];
    $offers = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Listleap</title>
    <link rel="stylesheet" href="../css/index.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Admin Panel Specific Styles */
        .admin-main {
            min-height: 100vh;
            background: #ffffff;
            padding: 2rem 0;
        }
        
        .admin-container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            overflow: hidden;
            border: 1px solid #e5e7eb;
        }
        
        .admin-header {
            background: #000000;
            color: white;
            padding: 2rem;
            text-align: center;
        }
        
        .admin-content {
            padding: 2rem;
        }
        
        table { border-collapse: collapse; width: 100%; margin: 20px 0; background: white; border-radius: 8px; overflow: hidden; }
        th, td { border: 1px solid #e5e7eb; padding: 12px; text-align: left; }
        th { background-color: #f9fafb; font-weight: 600; color: #374151; }
        tr:nth-child(even) { background-color: #f9fafb; }
        
        .stats { display: flex; gap: 20px; margin: 20px 0; }
        .stat-box { background: #000000; color: white; padding: 20px; border-radius: 12px; text-align: center; }
        .stat-box h3 { font-size: 2rem; margin: 0 0 0.5rem 0; }
        .stat-box p { margin: 0; opacity: 0.9; }
        
        .success { color: green; padding: 10px; background: #d4edda; border-radius: 5px; margin: 10px 0; }
        .error { color: red; padding: 10px; background: #f8d7da; border-radius: 5px; margin: 10px 0; }
        
        .tabs { margin: 20px 0; display: flex; }
        .tab { padding: 12px 20px; background: #f3f4f6; margin-right: 5px; cursor: pointer; border-radius: 8px 8px 0 0; text-decoration: none; color: #374151; border: 1px solid #e5e7eb; }
        .tab.active { background: #000000; color: white; border-color: #000000; }
        .tab:hover { background: #e5e7eb; }
        .tab.active:hover { background: #000000; }
        
        .action-buttons { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn-action {
            padding: 8px 16px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.875rem;
            cursor: pointer;
            text-decoration: none;
            color: #374151;
            background: #ffffff;
            transition: all 0.2s;
            font-weight: 500;
        }
        .btn-view { background: #f3f4f6; color: #374151; border-color: #d1d5db; }
        .btn-messages { background: #e0e7ff; color: #3730a3; border-color: #6366f1; }
        .btn-posts { background: #dbeafe; color: #1e40af; border-color: #3b82f6; }
        .btn-block { background: #fef3c7; color: #92400e; border-color: #fbbf24; }
        .btn-unblock { background: #d1fae5; color: #065f46; border-color: #10b981; }
        .btn-delete { background: #fee2e2; color: #991b1b; border-color: #ef4444; }
        .btn-action:hover { 
            transform: translateY(-1px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        .status-active { background: #d1fae5; color: #065f46; }
        .status-blocked { background: #fee2e2; color: #991b1b; }
        
        /* Action buttons styling */
        .action-buttons {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        
        .btn-action {
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.2s ease;
            border: 1px solid;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .btn-view {
            background: #f3f4f6;
            color: #374151;
            border-color: #d1d5db;
        }
        
        .btn-view:hover {
            background: #e5e7eb;
            color: #1f2937;
        }
        
        .btn-messages:hover {
            background: #c7d2fe;
            color: #312e81;
        }
        
        
        .btn-delete {
            background: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
        }
        
        .btn-delete:hover {
            background: #fee2e2;
            color: #b91c1c;
        }
        
        /* Reports specific styles */
        .reason-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-block;
        }
        
        .reason-spam { background: #fef3c7; color: #92400e; }
        .reason-inappropriate { background: #fecaca; color: #991b1b; }
        .reason-fake { background: #dbeafe; color: #1e40af; }
        .reason-harassment { background: #fecaca; color: #991b1b; }
        .reason-other { background: #e5e7eb; color: #374151; }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-reviewed { background: #dbeafe; color: #1e40af; }
        .status-resolved { background: #d1fae5; color: #065f46; }
        .status-dismissed { background: #e5e7eb; color: #6b7280; }
        
        .description-text {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            transition: all 0.2s ease;
        }
        
        .description-text:hover {
            background: #f3f4f6;
            padding: 4px 8px;
            border-radius: 4px;
        }
        
        .btn-review {
            background: #dbeafe;
            color: #1e40af;
            border-color: #93c5fd;
        }
        
        .btn-review:hover {
            background: #bfdbfe;
            color: #1e3a8a;
        }
        
        .btn-dismiss {
            background: #fef3c7;
            color: #92400e;
            border-color: #fde68a;
        }
        
        .btn-dismiss:hover {
            background: #fde68a;
            color: #78350f;
        }
        
        /* Report count styles */
        .report-count {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-align: center;
            min-width: 24px;
        }
        
        .report-none {
            background: #f3f4f6;
            color: #6b7280;
        }
        
        .report-high {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        
        .report-count-badge {
            display: inline-block;
            padding: 2px 6px;
            background: #fef3c7;
            color: #92400e;
            border-radius: 8px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-top: 4px;
        }
        
        .debug-info {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            padding: 24px;
            border-radius: 16px;
            margin: 20px 0;
            border: 1px solid #e2e8f0;
            width: 100%;
            max-width: none;
            float: none;
            clear: both;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
        }
        
        .debug-info::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #000000 0%, #374151 100%);
        }
        
        .debug-info h3 {
            margin: 0 0 20px 0;
            color: #1f2937;
            font-size: 1rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .debug-info .debug-items {
            display: flex;
            gap: 30px;
            flex-wrap: wrap;
        }
        
        .debug-info .debug-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.7);
            border-radius: 12px;
            border: 1px solid #e5e7eb;
            min-width: 120px;
            text-align: center;
        }
        
        .debug-info .debug-label {
            color: #6b7280;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .debug-info .debug-value {
            color: #1f2937;
            font-size: 0.85rem;
            font-weight: 600;
            background: #ffffff;
            padding: 4px 8px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        
        .debug-info .debug-value.status-active {
            background: #d1fae5;
            color: #065f46;
            border-color: #10b981;
        }
        
        .debug-info .debug-value.status-admin {
            background: #dbeafe;
            color: #1e40af;
            border-color: #3b82f6;
        }
        
        /* User Details Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 25px;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            position: relative;
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            position: absolute;
            right: 15px;
            top: 10px;
            cursor: pointer;
        }
        
        .close:hover {
            color: black;
        }
        
        .user-details {
            margin-top: 20px;
        }
        
        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        
        .detail-row:last-child {
            border-bottom: none;
        }
        
        .detail-label {
            font-weight: 600;
            color: #333;
        }
        
        .detail-value {
            color: #666;
        }
        
        /* Admin panel specific overrides for index.css */
    </style>
</head>
<body>
  <!-- Header Section -->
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
        <a href="../user/view_lists.php">Browse listings</a>
        <a href="../index.php#pricing">Pricing</a>
      </nav>
      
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
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
              </svg>
              Admin Panel
            </a>
            <div class="user-menu-divider"></div>
            <a href="../user/logout.php" class="user-menu-item logout">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
              </svg>
              Logout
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
        <h1>Admin Panel</h1>
        <p>Manage users, posts, and platform settings</p>
      </div>
      
      <div class="admin-content">
    
    <?php if ($err): ?>
        <div class="error">❌ <?= htmlspecialchars($err) ?></div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="success">✅ <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <div class="stats">
        <div class="stat-box">
            <h3><?= count($users) ?></h3>
            <p>Registered Users</p>
        </div>
        <div class="stat-box">
            <h3><?= count($posts) ?></h3>
            <p>Total Posts</p>
        </div>
        <div class="stat-box">
            <h3><?= count(array_unique(array_column($posts, 'user_id'))) ?></h3>
            <p>Users with Posts</p>
        </div>
        <div class="stat-box">
            <h3><?= $today_users ?></h3>
            <p>Today's New Users</p>
        </div>
        <div class="stat-box">
            <h3><?= $reports_count ?></h3>
            <p>Total Reports</p>
        </div>
    </div>
    
    <!-- Debug Information moved to top -->
    <div class="debug-info">
        <h3>🔧 System Status</h3>
        <div class="debug-items">
            <div class="debug-item">
                <span class="debug-label">Session</span>
                <span class="debug-value <?= session_status() === PHP_SESSION_ACTIVE ? 'status-active' : '' ?>"><?= session_status() === PHP_SESSION_ACTIVE ? 'Active' : 'Inactive' ?></span>
            </div>
            <div class="debug-item">
                <span class="debug-label">User</span>
                <span class="debug-value status-admin"><?= htmlspecialchars($user_info['username']) ?></span>
            </div>
            <div class="debug-item">
                <span class="debug-label">Role</span>
                <span class="debug-value status-admin"><?= htmlspecialchars($user_info['user_type']) ?></span>
            </div>
            <div class="debug-item">
                <span class="debug-label">Users</span>
                <span class="debug-value"><?= count($users) ?></span>
            </div>
            <div class="debug-item">
                <span class="debug-label">Posts</span>
                <span class="debug-value"><?= count($posts) ?></span>
            </div>
            <div class="debug-item">
                <span class="debug-label">Reports</span>
                <span class="debug-value"><?= $reports_count ?></span>
            </div>
        </div>
    </div>
    
    <div class="tabs">
        <span class="tab <?= $current_page === 'users' ? 'active' : '' ?>">
            <a href="?tab=users" style="text-decoration: none; color: inherit;">👥 Users (<?= count($users) ?>)</a>
        </span>
        <span class="tab <?= $current_page === 'pending' ? 'active' : '' ?>">
            <a href="?tab=pending" style="text-decoration: none; color: inherit;">⏳ Pending Reviews (<?= count($pending_posts ?? []) ?>)</a>
        </span>
        <span class="tab <?= $current_page === 'posts' ? 'active' : '' ?>">
            <a href="?tab=posts" style="text-decoration: none; color: inherit;">📝 All Posts (<?= count($posts) ?>)</a>
        </span>
        <span class="tab <?= $current_page === 'legal' ? 'active' : '' ?>">
            <a href="?tab=legal" style="text-decoration: none; color: inherit;">📄 Legal Papers (<?= count($legal_papers) ?>)</a>
        </span>
        <span class="tab <?= $current_page === 'offers' ? 'active' : '' ?>">
            <a href="?tab=offers" style="text-decoration: none; color: inherit;">💰 Offers (<?= count($offers) ?>)</a>
        </span>
        <span class="tab <?= $current_page === 'reports' ? 'active' : '' ?>">
            <a href="?tab=reports" style="text-decoration: none; color: inherit;">🚨 Reports (<?= count($reports) ?>)</a>
        </span>
    </div>
    
    <?php if ($current_page === 'users'): ?>
        <h2>👥 User Management</h2>
        <?php if (empty($users)): ?>
            <p>❌ No users found!</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Posts</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= $user['user_id'] ?></td>
                            <td><?= htmlspecialchars($user['user_name']) ?></td>
                            <td><?= $user['post_count'] ?></td>
                            <td>
                                <?php if (!empty($user['blocked_status'])): ?>
                                    <span class="status-badge status-blocked">Blocked</span>
                                <?php else: ?>
                                    <span class="status-badge status-active">Active</span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('M j, Y', strtotime($user['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="#" class="btn-action btn-view" onclick="showUserDetails(<?= $user['user_id'] ?>, '<?= htmlspecialchars($user['user_name']) ?>', <?= $user['post_count'] ?>, '<?= $user['created_at'] ?>', '<?= !$user['blocked_status'] ? 'Active' : 'Blocked' ?>')">View</a>
                                    <a href="admin_view_messages.php?user_id=<?= $user['user_id'] ?>" class="btn-action btn-messages">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        Messages
                                    </a>
                                    <a href="admin_view_all_posts.php?user_id=<?= $user['user_id'] ?>" class="btn-action btn-posts">Posts</a>
                                    <?php if (!$user['blocked_status']): ?>
                                        <a href="?action=block_user&user_id=<?= $user['user_id'] ?>" class="btn-action btn-block" onclick="return confirm('Are you sure you want to block this user?')">Block</a>
                                    <?php else: ?>
                                        <a href="?action=unblock_user&user_id=<?= $user['user_id'] ?>" class="btn-action btn-unblock" onclick="return confirm('Are you sure you want to unblock this user?')">Unblock</a>
                                    <?php endif; ?>
                                    <a href="?action=delete_user&user_id=<?= $user['user_id'] ?>" class="btn-action btn-delete" onclick="return confirm('⚠️ WARNING: This will permanently delete the user and all their data. Are you absolutely sure?')">Delete</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
    <?php elseif ($current_page === 'pending'): ?>
        <h2>⏳ Pending Reviews</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">Review and approve/reject property listings submitted by users.</p>
        <?php if (empty($pending_posts)): ?>
            <p>✅ No posts waiting for review!</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title</th>
                        <th>User</th>
                        <th>Price</th>
                        <th>Address</th>
                        <th>Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending_posts as $post): ?>
                        <tr>
                            <td><?= $post['post_id'] ?></td>
                            <td><?= htmlspecialchars($post['title']) ?></td>
                            <td><?= htmlspecialchars($post['user_name']) ?></td>
                            <td>$<?= number_format($post['price']) ?></td>
                            <td><?= htmlspecialchars(substr($post['address'], 0, 30)) ?><?= strlen($post['address']) > 30 ? '...' : '' ?></td>
                            <td><?= date('M j, Y H:i', strtotime($post['published_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="../seller_panel/listing/preview.php?draft_id=<?= $post['post_id'] ?>" class="btn-action btn-view" target="_blank" style="background: #1e5aff; color: white;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <polyline points="14,2 14,8 20,8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <line x1="16" y1="13" x2="8" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <line x1="16" y1="17" x2="8" y2="17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        Preview
                                    </a>
                                    <a href="../user/post.php?post_id=<?= $post['post_id'] ?>" class="btn-action btn-view" target="_blank">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z" stroke="currentColor" stroke-width="2"/>
                                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/>
                                        </svg>
                                        View
                                    </a>
                                    <button class="btn-action btn-unblock" onclick="approvePost(<?= $post['post_id'] ?>)">
                                        ✅ Approve
                                    </button>
                                    <button class="btn-action btn-delete" onclick="showRejectModal(<?= $post['post_id'] ?>, '<?= htmlspecialchars($post['title'], ENT_QUOTES) ?>')">
                                        ❌ Reject
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
    <?php elseif ($current_page === 'posts'): ?>
        <h2>📝 Post Management</h2>
        <?php if (empty($posts)): ?>
            <p>ℹ️ No posts found! Users haven't created any property listings yet.</p>
            <p>Tell users to:</p>
            <ol>
                <li>Go to <a href="../seller_panel/listing/intro.php">Create Listing</a></li>
                <li>Fill out the property listing form</li>
                <li>Create their first listing</li>
            </ol>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title</th>
                        <th>User</th>
                        <th>Price</th>
                        <th>Reports</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $post): ?>
                        <tr>
                            <td><?= $post['post_id'] ?></td>
                            <td><?= htmlspecialchars($post['title']) ?></td>
                            <td><?= htmlspecialchars($post['user_name']) ?></td>
                            <td>$<?= number_format($post['price']) ?></td>
                            <td>
                                <?php if ($post['report_count'] > 0): ?>
                                    <span class="report-count report-high"><?= $post['report_count'] ?></span>
                                <?php else: ?>
                                    <span class="report-count report-none">0</span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('M j, Y', strtotime($post['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="../seller_panel/listing/preview.php?draft_id=<?= $post['post_id'] ?>" class="btn-action btn-view" target="_blank" style="background: #1e5aff; color: white;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <polyline points="14,2 14,8 20,8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <line x1="16" y1="13" x2="8" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <line x1="16" y1="17" x2="8" y2="17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        Preview
                                    </a>
                                    <a href="../user/post.php?post_id=<?= $post['post_id'] ?>" class="btn-action btn-view" target="_blank">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        View
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-left: 4px;">
                                            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <polyline points="15,3 21,3 21,9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <line x1="10" y1="14" x2="21" y2="3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </a>
                                    <?php if ($post['user_id'] == $user_info['user_id'] || $user_info['user_type'] === 'admin'): ?>
                                    <a href="?action=delete_post&post_id=<?= $post['post_id'] ?>" class="btn-action btn-delete" onclick="return confirm('Are you sure you want to delete this post?')">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6h14z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        Delete
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php elseif ($current_page === 'reports'): ?>
        <h2>🚨 Reports Management</h2>
        <?php if (empty($reports)): ?>
            <p>✅ No reports found!</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Post</th>
                        <th>Reporter</th>
                        <th>Reason</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <tr>
                            <td><?= $report['report_id'] ?></td>
                            <td>
                                <a href="../user/post.php?post_id=<?= $report['post_id'] ?>" target="_blank" style="color: #3b82f6; text-decoration: none;">
                                    <?= htmlspecialchars($report['post_title']) ?>
                                </a>
                                <br>
                                <small style="color: #6b7280;">by <?= htmlspecialchars($report['post_author_name']) ?></small>
                                <br>
                                <span class="report-count-badge"><?= $report['post_report_count'] ?> reports</span>
                            </td>
                            <td><?= htmlspecialchars($report['reporter_name']) ?></td>
                            <td>
                                <span class="reason-badge reason-<?= $report['report_reason'] ?>">
                                    <?= ucfirst(str_replace('_', ' ', $report['report_reason'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($report['report_description'])): ?>
                                    <div class="description-text" onclick="showFullDescription('<?= htmlspecialchars($report['report_description'], ENT_QUOTES) ?>')" style="cursor: pointer;" title="Click to view full description">
                                        <?= htmlspecialchars(substr($report['report_description'], 0, 50)) ?><?= strlen($report['report_description']) > 50 ? '...' : '' ?>
                                    </div>
                                <?php else: ?>
                                    <span style="color: #9ca3af;">No description</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge status-<?= $report['report_status'] ?>">
                                    <?= ucfirst($report['report_status']) ?>
                                </span>
                            </td>
                            <td><?= date('M j, Y', strtotime($report['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <?php if ($report['report_status'] === 'pending'): ?>
                                        <a href="?action=review_report&report_id=<?= $report['report_id'] ?>" class="btn-action btn-review">Review</a>
                                        <a href="?action=block_user&user_id=<?= $report['post_author_id'] ?>" class="btn-action btn-block" onclick="return confirm('Are you sure you want to block this user?')">Block User</a>
                                        <a href="?action=delete_post&post_id=<?= $report['post_id'] ?>" class="btn-action btn-delete" onclick="return confirm('Are you sure you want to delete this post?')">Delete Post</a>
                                    <?php endif; ?>
                                    <a href="?action=delete_report&report_id=<?= $report['report_id'] ?>" class="btn-action btn-delete" onclick="return confirm('Are you sure you want to delete this report?')">Delete Report</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php elseif ($current_page === 'legal'): ?>
        <h2>📄 Legal Papers Management</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">View and manage legal documents uploaded by sellers.</p>
        
        <?php if (empty($legal_papers)): ?>
            <p>✅ No legal papers uploaded yet!</p>
        <?php else: ?>
            <!-- Filter Section -->
            <div style="margin-bottom: 20px; background: #f9fafb; padding: 16px; border-radius: 8px; border: 1px solid #e5e7eb;">
                <div style="display: flex; gap: 12px; align-items: center; margin-bottom: 12px;">
                    <label style="font-weight: 600; color: #374151;">🔍 Filter by User:</label>
                    <input type="text" 
                           id="legalUserFilter" 
                           placeholder="Search by username or email..." 
                           style="flex: 1; max-width: 400px; padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px;"
                           onkeyup="filterLegalPapers()">
                    <label style="font-weight: 600; color: #374151; margin-left: 20px;">📑 Document Type:</label>
                    <select id="docTypeFilter" 
                            style="padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px;"
                            onchange="filterLegalPapers()">
                        <option value="">All Types</option>
                        <option value="RPR/Title Insurance">RPR/Title Insurance</option>
                        <option value="콘도 문서 패키지">콘도 문서 패키지</option>
                        <option value="Material Defect Disclosure">Material Defect Disclosure</option>
                        <option value="Dower 동의서">Dower 동의서</option>
                    </select>
                    <button onclick="clearLegalFilters()" 
                            style="padding: 8px 16px; background: #ef4444; color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 14px;">
                        Clear
                    </button>
                </div>
                <div id="legalFilterCount" style="font-size: 14px; color: #6b7280; font-weight: 500;">
                    Showing <?= count($legal_papers) ?> of <?= count($legal_papers) ?> documents
                </div>
            </div>
            
            <table class="admin-table" id="legalPapersTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Document Type</th>
                        <th>Property</th>
                        <th>Uploaded By</th>
                        <th>File Name</th>
                        <th>Size</th>
                        <th>Upload Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($legal_papers as $doc): ?>
                        <tr>
                            <td><?= $doc['id'] ?></td>
                            <td>
                                <span style="display: inline-block; padding: 4px 8px; background: #e0f2fe; color: #0369a1; border-radius: 4px; font-size: 12px; font-weight: 600;">
                                    <?= htmlspecialchars($doc['document_type_display']) ?>
                                </span>
                            </td>
                            <td>
                                <a href="../user/post.php?post_id=<?= $doc['post_id'] ?>" target="_blank" style="color: #3b82f6; text-decoration: none;">
                                    <?= htmlspecialchars($doc['post_title']) ?>
                                </a>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($doc['address']) ?></small>
                                <br>
                                <span style="display: inline-block; padding: 2px 6px; background: #f3f4f6; color: #6b7280; border-radius: 3px; font-size: 11px; margin-top: 4px;">
                                    <?= ucfirst($doc['listing_status']) ?>
                                </span>
                            </td>
                            <td>
                                <?= htmlspecialchars($doc['user_name']) ?>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($doc['email']) ?></small>
                            </td>
                            <td>
                                <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= htmlspecialchars($doc['original_filename']) ?>">
                                    📄 <?= htmlspecialchars($doc['original_filename']) ?>
                                </div>
                            </td>
                            <td><?= number_format($doc['file_size'] / 1024, 1) ?> KB</td>
                            <td><?= date('M j, Y H:i', strtotime($doc['upload_date'])) ?></td>
                            <td>
                                <span class="status-badge status-<?= $doc['status'] ?>">
                                    <?= ucfirst($doc['status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-action btn-view">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        View PDF
                                    </a>
                                    <a href="../user/post.php?post_id=<?= $doc['post_id'] ?>" target="_blank" class="btn-action btn-posts">
                                        View Property
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php elseif ($current_page === 'offers'): ?>
        <h2>💰 Offers Management</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">View and manage offers submitted by buyers.</p>
        
        <?php if (empty($offers)): ?>
            <p>✅ No offers submitted yet!</p>
        <?php else: ?>
            <!-- Filter Section -->
            <div style="margin-bottom: 20px; background: #f9fafb; padding: 16px; border-radius: 8px; border: 1px solid #e5e7eb;">
                <div style="display: flex; gap: 12px; align-items: center; margin-bottom: 12px;">
                    <label style="font-weight: 600; color: #374151;">🔍 Filter by Buyer:</label>
                    <input type="text" 
                           id="offerBuyerFilter" 
                           placeholder="Search by buyer name or email..." 
                           style="flex: 1; max-width: 300px; padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px;"
                           onkeyup="filterOffers()">
                    <label style="font-weight: 600; color: #374151; margin-left: 20px;">👤 Filter by Seller:</label>
                    <input type="text" 
                           id="offerSellerFilter" 
                           placeholder="Search by seller name or email..." 
                           style="flex: 1; max-width: 300px; padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px;"
                           onkeyup="filterOffers()">
                    <button onclick="clearOfferFilters()" 
                            style="padding: 8px 16px; background: #ef4444; color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 14px;">
                        Clear
                    </button>
                </div>
                <div id="offerFilterCount" style="font-size: 14px; color: #6b7280; font-weight: 500;">
                    Showing <?= count($offers) ?> of <?= count($offers) ?> offers
                </div>
            </div>
            
            <table class="admin-table" id="offersTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Property</th>
                        <th>Buyer</th>
                        <th>Seller</th>
                        <th>Asking Price</th>
                        <th>Offer Amount</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($offers as $offer): ?>
                        <tr>
                            <td><?= $offer['offer_id'] ?></td>
                            <td>
                                <a href="../user/post.php?post_id=<?= $offer['post_id'] ?>" target="_blank" style="color: #3b82f6; text-decoration: none;">
                                    <?= htmlspecialchars($offer['post_title']) ?>
                                </a>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($offer['address']) ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($offer['buyer_name']) ?>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($offer['buyer_email']) ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($offer['seller_name']) ?>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($offer['seller_email']) ?></small>
                            </td>
                            <td style="font-weight: 600;">$<?= number_format($offer['asking_price']) ?></td>
                            <td style="font-weight: 600; color: #10b981;">$<?= number_format($offer['offer_amount']) ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower($offer['status'] ?? 'pending') ?>">
                                    <?= ucfirst($offer['status'] ?? 'pending') ?>
                                </span>
                            </td>
                            <td><?= date('M j, Y H:i', strtotime($offer['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="../user/post.php?post_id=<?= $offer['post_id'] ?>" target="_blank" class="btn-action btn-view">
                                        View Property
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
    
    
        </div>
      </div>
    </div>
  </main>
  
  <!-- Footer Section -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="../index.php">
          <img
            src="../logo/Transparent (1).png"
            alt="ListLeap"
            class="brand__logo"
            width="150"
            height="40"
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
  
  <!-- Description Modal -->
  <div id="descriptionModal" class="modal" style="display: none;">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Report Description</h3>
        <span class="close" onclick="closeDescriptionModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p id="fullDescription"></p>
      </div>
    </div>
  </div>
  
  <!-- User Details Modal -->
  <div id="userModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <h3>📋 User Details</h3>
      <div class="user-details" id="userDetails">
        <!-- User details will be populated by JavaScript -->
      </div>
    </div>
  </div>
  
  <!-- Reject Post Modal -->
  <div id="rejectModal" class="modal" style="display: none;">
    <div class="modal-content">
      <span class="close" onclick="closeRejectModal()">&times;</span>
      <h3 style="color: #dc2626;">❌ Reject Post</h3>
      <p style="color: #6b7280; margin: 10px 0;">You are rejecting: <strong id="rejectPostTitle"></strong></p>
      <form id="rejectForm" style="margin-top: 20px;">
        <input type="hidden" id="rejectPostId" name="post_id">
        <label for="rejectionReason" style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151;">Rejection Reason:</label>
        <textarea id="rejectionReason" name="reason" required 
          style="width: 100%; min-height: 120px; padding: 12px; border: 2px solid #e5e7eb; border-radius: 8px; font-family: inherit; resize: vertical;"
          placeholder="Please provide a clear reason for rejection (e.g., incomplete information, poor quality images, incorrect pricing, etc.)"></textarea>
        <div style="display: flex; gap: 10px; margin-top: 20px; justify-content: flex-end;">
          <button type="button" class="btn-action" onclick="closeRejectModal()" style="background: #f3f4f6; padding: 10px 20px;">Cancel</button>
          <button type="submit" class="btn-action btn-delete" style="padding: 10px 20px;">Reject Post</button>
        </div>
      </form>
    </div>
  </div>
  
  <script>
    // 1. USER DETAILS MODAL FUNCTIONALITY
    function showUserDetails(userId, username, postCount, joinedDate, status) {
        const modal = document.getElementById('userModal');
        const detailsDiv = document.getElementById('userDetails');
        
        // Format the joined date
        const formattedDate = new Date(joinedDate).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        });
        
        // Populate user details
        detailsDiv.innerHTML = `
            <div class="detail-row">
                <span class="detail-label">👤 User ID:</span>
                <span class="detail-value">#${userId}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">📝 Username:</span>
                <span class="detail-value">${username}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">📊 Posts:</span>
                <span class="detail-value">${postCount} property listings</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">📅 Joined:</span>
                <span class="detail-value">${formattedDate}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">⚡ Status:</span>
                <span class="detail-value">${status}</span>
            </div>
        `;
        
        // Show modal
        modal.style.display = 'block';
        
        // Add close functionality to the X button
        const closeBtn = modal.querySelector('.close');
        if (closeBtn) {
            closeBtn.onclick = function() {
                modal.style.display = 'none';
            }
        }
    }
    
    // Close modal when clicking X
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('userModal');
        
        // Close modal when clicking X button
        document.addEventListener('click', function(event) {
            if (event.target.classList.contains('close') && event.target.closest('#userModal')) {
                modal.style.display = 'none';
            }
        });
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
            // Also close description modal if clicking outside
            const descriptionModal = document.getElementById('descriptionModal');
            if (event.target === descriptionModal) {
                descriptionModal.style.display = 'none';
            }
        }
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && modal.style.display === 'block') {
                modal.style.display = 'none';
            }
        });
    });
    
    // 2. DROPDOWN FUNCTIONALITY - Now handled by index.js
    
    // 3. DESCRIPTION MODAL FUNCTIONS
    function showFullDescription(description) {
        const modal = document.getElementById('descriptionModal');
        const descriptionElement = document.getElementById('fullDescription');
        
        descriptionElement.textContent = description;
        modal.style.display = 'block';
    }
    
    function closeDescriptionModal() {
        const modal = document.getElementById('descriptionModal');
        modal.style.display = 'none';
    }
    
    // Ensure close button works on page load
    document.addEventListener('DOMContentLoaded', function() {
        const closeBtn = document.querySelector('#descriptionModal .close');
        if (closeBtn) {
            closeBtn.onclick = function() {
                closeDescriptionModal();
            }
        }
    });
    
    
    // 4. PAGE REFRESH AFTER ACTION (for successful block/delete)
    // Check if we have a success message and reload the page
    <?php if ($success): ?>
        setTimeout(() => {
            window.location.reload();
        }, 2000);
    <?php endif; ?>
    
    // 5. POST REVIEW FUNCTIONALITY
    function showRejectModal(postId, postTitle) {
        const modal = document.getElementById('rejectModal');
        document.getElementById('rejectPostId').value = postId;
        document.getElementById('rejectPostTitle').textContent = postTitle;
        document.getElementById('rejectionReason').value = '';
        modal.style.display = 'block';
    }
    
    function closeRejectModal() {
        const modal = document.getElementById('rejectModal');
        modal.style.display = 'none';
    }
    
    function approvePost(postId) {
        if (!confirm('Are you sure you want to approve this post? It will be published to the public listings.')) {
            return;
        }
        
        fetch('admin_post_review_api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                action: 'approve',
                post_id: postId
            })
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✅ Post approved successfully!');
                window.location.reload();
            } else {
                alert('❌ Error: ' + (d.error || 'Failed to approve post'));
            }
        })
        .catch(e => {
            alert('❌ Connection error: ' + e);
        });
    }
    
    // Handle reject form submission
    document.getElementById('rejectForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const postId = document.getElementById('rejectPostId').value;
        const reason = document.getElementById('rejectionReason').value.trim();
        
        if (!reason) {
            alert('Please provide a rejection reason');
            return;
        }
        
        fetch('admin_post_review_api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                action: 'reject',
                post_id: postId,
                reason: reason
            })
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✅ Post rejected successfully!');
                closeRejectModal();
                window.location.reload();
            } else {
                alert('❌ Error: ' + (d.error || 'Failed to reject post'));
            }
        })
        .catch(e => {
            alert('❌ Connection error: ' + e);
        });
    });
    
    // Close reject modal on outside click
    window.addEventListener('click', function(e) {
        const rejectModal = document.getElementById('rejectModal');
        if (e.target === rejectModal) {
            closeRejectModal();
        }
    });
    
    // ============================================
    // FILTER FUNCTIONS FOR LEGAL PAPERS
    // ============================================
    function filterLegalPapers() {
        try {
            const userFilter = document.getElementById('legalUserFilter');
            const docTypeFilter = document.getElementById('docTypeFilter');
            const table = document.getElementById('legalPapersTable');
            
            if (!table) {
                console.error('Legal Papers table not found!');
                return;
            }
            
            const userValue = userFilter ? userFilter.value.toLowerCase() : '';
            const docTypeValue = docTypeFilter ? docTypeFilter.value : '';
            
            const tbody = table.getElementsByTagName('tbody')[0];
            if (!tbody) {
                console.error('tbody not found!');
                return;
            }
            
            const rows = tbody.getElementsByTagName('tr');
            let visibleCount = 0;
            let totalCount = rows.length;
            
            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const cells = row.getElementsByTagName('td');
                
                if (cells.length > 3) {
                    // Get document type (column 1) - text inside span
                    const docTypeCell = cells[1];
                    const docType = docTypeCell.textContent.trim().toLowerCase();
                    
                    // Get uploaded by info (column 3) - includes name and email
                    const uploadedByCell = cells[3];
                    const uploadedBy = uploadedByCell.textContent.trim().toLowerCase();
                    
                    // Check filters
                    const matchesUser = userValue === '' || uploadedBy.includes(userValue);
                    const matchesDocType = docTypeValue === '' || docType.includes(docTypeValue.toLowerCase());
                    
                    // Show or hide row
                    if (matchesUser && matchesDocType) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                }
            }
            
            console.log(`✅ Legal Papers Filter: Showing ${visibleCount} of ${totalCount} documents`);
            
            // Update count display
            const countDisplay = document.getElementById('legalFilterCount');
            if (countDisplay) {
                countDisplay.textContent = `Showing ${visibleCount} of ${totalCount} documents`;
                countDisplay.style.color = visibleCount === 0 ? '#ef4444' : '#6b7280';
            }
            
        } catch (e) {
            console.error('❌ Error in filterLegalPapers:', e);
        }
    }
    
    function clearLegalFilters() {
        const userFilter = document.getElementById('legalUserFilter');
        const docTypeFilter = document.getElementById('docTypeFilter');
        
        if (userFilter) userFilter.value = '';
        if (docTypeFilter) docTypeFilter.value = '';
        
        filterLegalPapers();
    }
    
    // ============================================
    // FILTER FUNCTIONS FOR OFFERS
    // ============================================
    function filterOffers() {
        try {
            const buyerFilter = document.getElementById('offerBuyerFilter');
            const sellerFilter = document.getElementById('offerSellerFilter');
            const table = document.getElementById('offersTable');
            
            if (!table) {
                console.error('Offers table not found!');
                return;
            }
            
            const buyerValue = buyerFilter ? buyerFilter.value.toLowerCase() : '';
            const sellerValue = sellerFilter ? sellerFilter.value.toLowerCase() : '';
            
            const tbody = table.getElementsByTagName('tbody')[0];
            if (!tbody) {
                console.error('tbody not found!');
                return;
            }
            
            const rows = tbody.getElementsByTagName('tr');
            let visibleCount = 0;
            let totalCount = rows.length;
            
            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const cells = row.getElementsByTagName('td');
                
                if (cells.length > 3) {
                    // Get buyer info (column 2) - includes name and email
                    const buyerCell = cells[2];
                    const buyerInfo = buyerCell.textContent.trim().toLowerCase();
                    
                    // Get seller info (column 3) - includes name and email
                    const sellerCell = cells[3];
                    const sellerInfo = sellerCell.textContent.trim().toLowerCase();
                    
                    // Check filters
                    const matchesBuyer = buyerValue === '' || buyerInfo.includes(buyerValue);
                    const matchesSeller = sellerValue === '' || sellerInfo.includes(sellerValue);
                    
                    // Show or hide row
                    if (matchesBuyer && matchesSeller) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                }
            }
            
            console.log(`✅ Offers Filter: Showing ${visibleCount} of ${totalCount} offers`);
            
            // Update count display
            const countDisplay = document.getElementById('offerFilterCount');
            if (countDisplay) {
                countDisplay.textContent = `Showing ${visibleCount} of ${totalCount} offers`;
                countDisplay.style.color = visibleCount === 0 ? '#ef4444' : '#6b7280';
            }
            
        } catch (e) {
            console.error('❌ Error in filterOffers:', e);
        }
    }
    
    function clearOfferFilters() {
        const buyerFilter = document.getElementById('offerBuyerFilter');
        const sellerFilter = document.getElementById('offerSellerFilter');
        
        if (buyerFilter) buyerFilter.value = '';
        if (sellerFilter) sellerFilter.value = '';
        
        filterOffers();
    }
  </script>
  
  <!-- Include index.js for dropdown functionality -->
  <script src="../js/index.js" defer></script>
</body>
</html>
