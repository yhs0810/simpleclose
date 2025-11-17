<?php
/**
 * Admin View User Messages
 * 특정 사용자의 모든 메시지를 보여주는 관리자 페이지
 */

require_once 'env_admin.php';
require_once 'admin_auth.php';

// 어드민 인증 필수
requireAdminAuth();

// 어드민 사용자 정보 가져오기
$user_info = getAdminUserInfo();

$err = '';
$success = '';
$user_messages = [];
$user_info_detail = [];
$user_id = intval($_GET['user_id'] ?? 0);
$filter_username = trim($_GET['filter_username'] ?? '');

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
            // Build query based on filter
            if (!empty($filter_username)) {
                // With username filter - use different parameter names
                $sql = "
                    SELECT DISTINCT c.*, 
                           p.title as post_title,
                           p.post_id,
                           buyer.user_name as buyer_name,
                           seller.user_name as seller_name,
                           (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.conversation_id) as message_count,
                           (SELECT m.message_text FROM messages m WHERE m.conversation_id = c.conversation_id ORDER BY m.created_at DESC LIMIT 1) as last_message,
                           (SELECT m.created_at FROM messages m WHERE m.conversation_id = c.conversation_id ORDER BY m.created_at DESC LIMIT 1) as last_message_time
                    FROM conversations c
                    JOIN post p ON c.post_id = p.post_id
                    JOIN user buyer ON c.buyer_id = buyer.user_id
                    JOIN user seller ON c.seller_id = seller.user_id
                    WHERE (c.buyer_id = ? OR c.seller_id = ?) 
                    AND (buyer.user_name LIKE ? OR seller.user_name LIKE ?)
                    ORDER BY c.last_message_at DESC";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $user_id, 
                    $user_id,
                    '%' . $filter_username . '%',
                    '%' . $filter_username . '%'
                ]);
            } else {
                // Without username filter
                $sql = "
                    SELECT DISTINCT c.*, 
                           p.title as post_title,
                           p.post_id,
                           buyer.user_name as buyer_name,
                           seller.user_name as seller_name,
                           (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.conversation_id) as message_count,
                           (SELECT m.message_text FROM messages m WHERE m.conversation_id = c.conversation_id ORDER BY m.created_at DESC LIMIT 1) as last_message,
                           (SELECT m.created_at FROM messages m WHERE m.conversation_id = c.conversation_id ORDER BY m.created_at DESC LIMIT 1) as last_message_time
                    FROM conversations c
                    JOIN post p ON c.post_id = p.post_id
                    JOIN user buyer ON c.buyer_id = buyer.user_id
                    JOIN user seller ON c.seller_id = seller.user_id
                    WHERE (c.buyer_id = ? OR c.seller_id = ?)
                    ORDER BY c.last_message_at DESC";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $user_id, 
                    $user_id
                ]);
            }
            $user_messages = $stmt->fetchAll();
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
    <title>User Messages - Admin Panel</title>
    <link rel="stylesheet" href="../css/index.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/admin_messages.css">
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
            <span class="user-name"><?= htmlspecialchars($user_info['username']) ?> (Admin)</span>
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
        <h1>User Messages Management</h1>
        <p>View and monitor user's conversations</p>
      </div>
      
      <div class="admin-content">
        <div class="admin-actions">
          <a href="admin_panel.php" class="back-button">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M19 12H5M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Back to Admin Panel
          </a>
          
          <div class="user-filter">
            <form method="GET" class="filter-form">
              <input type="hidden" name="user_id" value="<?= $user_id ?>">
              <div class="filter-group">
                <label for="filter_username" class="filter-label">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M21 21L16.65 16.65M19 11C19 15.4183 15.4183 19 11 19C6.58172 19 3 15.4183 3 11C3 6.58172 6.58172 3 11 3C15.4183 3 19 6.58172 19 11Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  </svg>
                  Filter by Username
                </label>
                <div class="filter-input-group">
                  <input type="text" 
                         id="filter_username" 
                         name="filter_username" 
                         placeholder="Enter Username" 
                         class="filter-input"
                         value="<?= htmlspecialchars($_GET['filter_username'] ?? '') ?>">
                  <button type="submit" class="filter-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M21 21L16.65 16.65M19 11C19 15.4183 15.4183 19 11 19C6.58172 19 3 15.4183 3 11C3 6.58172 6.58172 3 11 3C15.4183 3 19 6.58172 19 11Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    Search
                  </button>
                  <?php if (isset($_GET['filter_username']) && !empty($_GET['filter_username'])): ?>
                    <a href="?user_id=<?= $user_id ?>" class="clear-filter-btn">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                      </svg>
                      Clear
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            </form>
          </div>
        </div>
        
        <?php if ($err): ?>
            <div class="error">❌ <?= htmlspecialchars($err) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success">✅ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
         <?php if (!empty($user_info_detail)): ?>
             <?php if (empty($user_messages)): ?>
                <div class="empty-state">
                    <h3>No Messages Found</h3>
                    <?php if (!empty($filter_username)): ?>
                        <p>No conversations found between User #<?= $user_id ?> and users containing "<?= htmlspecialchars($filter_username) ?>".</p>
                    <?php else: ?>
                        <p>This user hasn't participated in any conversations yet.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                 <h2>User's Conversations (<?= count($user_messages) ?>)</h2>
                <?php if (!empty($filter_username)): ?>
                    <div class="filter-status">
                        <span class="filter-badge">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M21 21L16.65 16.65M19 11C19 15.4183 15.4183 19 11 19C6.58172 19 3 15.4183 3 11C3 6.58172 6.58172 3 11 3C15.4183 3 19 6.58172 19 11Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            Filtered: Conversations with users containing "<?= htmlspecialchars($filter_username) ?>"
                        </span>
                    </div>
                <?php endif; ?>
                <div class="messages-list">
                    <?php foreach ($user_messages as $conversation): ?>
                        <div class="conversation-card" data-conversation-id="<?= $conversation['conversation_id'] ?>">
                            <div class="conversation-header">
                                <div class="conversation-title">
                                    <h4><?= htmlspecialchars($conversation['post_title']) ?></h4>
                                    <span class="conversation-id">#<?= $conversation['conversation_id'] ?></span>
                                </div>
                                <div class="conversation-meta">
                                    <span class="message-count"><?= $conversation['message_count'] ?> messages</span>
                                    <span class="last-message-time"><?= date('M j, Y g:i A', strtotime($conversation['last_message_time'])) ?></span>
                                </div>
                            </div>
                            
                            <div class="conversation-participants">
                                <div class="participant">
                                    <span class="participant-label">Buyer:</span>
                                    <span class="participant-name"><?= htmlspecialchars($conversation['buyer_name']) ?></span>
                                </div>
                                <div class="participant">
                                    <span class="participant-label">Seller:</span>
                                    <span class="participant-name"><?= htmlspecialchars($conversation['seller_name']) ?></span>
                                </div>
                            </div>
                            
                            <?php if (!empty($conversation['last_message'])): ?>
                                <div class="last-message">
                                    <strong>Last Message:</strong>
                                    <p><?= htmlspecialchars(substr($conversation['last_message'], 0, 100)) ?><?= strlen($conversation['last_message']) > 100 ? '...' : '' ?></p>
                                </div>
                            <?php endif; ?>
                            
                            <div class="conversation-actions">
                                <a href="../user/message/message_room.php?conversation_id=<?= $conversation['conversation_id'] ?>&post_id=<?= $conversation['post_id'] ?>&admin_access=1&admin_user_id=<?= $user_id ?>" 
                                   class="btn btn-primary" target="_blank">
                                    Open in New Tab
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <!-- Message Modal -->
  <div id="messageModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Conversation Messages</h3>
        <span class="close">&times;</span>
      </div>
      <div class="modal-body">
        <div id="messagesContainer" class="messages-container">
          <!-- Messages will be loaded here -->
        </div>
      </div>
    </div>
  </div>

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

  <script src="js/admin_messages.js"></script>
</body>
</html>
