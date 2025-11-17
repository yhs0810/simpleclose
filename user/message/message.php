<?php
require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

// Get user info
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

// Get full name if user is a lawyer
$display_name = $username; // Default is username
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
            // Ignore error
        }
    }
}

// Check if user is logged in
if (!$user_id) {
    header('Location: ../login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Get profile image
$profile_image = null;
try {
    $pdo_temp = getDBConnection();
    $stmt = $pdo_temp->prepare("SELECT profile_image FROM user WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $profile_image = $stmt->fetchColumn();
} catch (Exception $e) {
    // Ignore error
}

// Note: Unread count is calculated from conversations query below
// to avoid duplicate counting and ensure consistency

// Initialize conversations array
$conversations = [];
$total_unread = 0;

try {
    $pdo = getDBConnection();
    
    // Get all conversations for this user (deduplicated with DISTINCT)
    $stmt = $pdo->prepare("
        SELECT DISTINCT
            c.conversation_id,
            c.post_id,
            c.buyer_id,
            c.seller_id,
            c.last_message_at,
            p.title as post_title,
            p.main_image as post_image,
            p.price as post_price,
            p.address as post_address,
            buyer.user_name as buyer_name,
            seller.user_name as seller_name,
            last_msg.message_text as last_message,
            last_msg.created_at as last_message_time,
            last_msg.sender_id as last_sender_id,
            (SELECT COUNT(*) FROM messages m 
             WHERE m.conversation_id = c.conversation_id 
             AND m.sender_id != ? 
             AND m.is_read = 0) as unread_count
        FROM conversations c
        JOIN post p ON c.post_id = p.post_id
        JOIN user buyer ON c.buyer_id = buyer.user_id
        JOIN user seller ON c.seller_id = seller.user_id
        LEFT JOIN messages last_msg ON last_msg.conversation_id = c.conversation_id
            AND last_msg.created_at = (
                SELECT MAX(created_at) 
                FROM messages 
                WHERE conversation_id = c.conversation_id
            )
        WHERE (c.buyer_id = ? OR c.seller_id = ?)
        AND c.conversation_id IN (
            SELECT MAX(conversation_id)
            FROM conversations c2
            WHERE (c2.buyer_id = ? OR c2.seller_id = ?)
            GROUP BY c2.post_id, c2.buyer_id, c2.seller_id
        )
        ORDER BY c.last_message_at DESC
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id]);
    $all_conversations = $stmt->fetchAll();

    // Ultimate deduplication: Use conversation_id as array key to ensure uniqueness
    $conversations_map = [];
    $seen_composite_keys = [];
    
    foreach ($all_conversations as $conv) {
        $conversation_id = $conv['conversation_id'];
        
        // Use conversation_id as key - this automatically prevents duplicates
        // Only keep the first occurrence
        if (!isset($conversations_map[$conversation_id])) {
            // Create composite key to prevent duplicates of same post + same buyer + same seller
            // DO NOT use min/max - buyer and seller roles are different!
            $composite_key = "{$conv['post_id']}-buyer{$conv['buyer_id']}-seller{$conv['seller_id']}";
            
            if (!isset($seen_composite_keys[$composite_key])) {
                // Initialize showing notification counts
                $conv['seller_notifications'] = 0;
                $conv['buyer_notifications'] = 0;
                $conv['pending_showings'] = 0;
                $conv['showing_updates'] = 0;
                
                // Try to get showing request notifications
                try {
                    // Check if seller_notification_seen column exists by attempting to query it
                    $showing_stmt = $pdo->prepare("
                        SELECT 
                            (SELECT COUNT(*) FROM showing_requests sr
                             WHERE sr.conversation_id = ?
                             AND sr.seller_id = ?
                             AND sr.seller_notification_seen = FALSE) as seller_count,
                            (SELECT COUNT(*) FROM showing_requests sr
                             WHERE sr.conversation_id = ?
                             AND sr.buyer_id = ?
                             AND sr.status IN ('accepted', 'declined', 'cancelled')
                             AND sr.notification_seen = FALSE) as buyer_count
                    ");
                    $showing_stmt->execute([
                        $conversation_id, $user_id,
                        $conversation_id, $user_id
                    ]);
                    $showing_counts = $showing_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($showing_counts) {
                        $conv['seller_notifications'] = (int)$showing_counts['seller_count'];
                        $conv['buyer_notifications'] = (int)$showing_counts['buyer_count'];
                        $conv['pending_showings'] = (int)$showing_counts['seller_count'];
                        $conv['showing_updates'] = (int)$showing_counts['buyer_count'];
                    }
                } catch (PDOException $e) {
                    // Column doesn't exist or other error - silently ignore and use 0
                    error_log("Showing requests notification query failed: " . $e->getMessage());
                }
                
                $conversations_map[$conversation_id] = $conv;
                $seen_composite_keys[$composite_key] = $conversation_id;
            }
        }
    }
    
    // Convert map back to indexed array while preserving order
    $conversations = array_values($conversations_map);

    // Calculate total unread including showing requests
    foreach ($conversations as &$conv) {
        // Add showing notifications to unread count
        // seller_notifications: for sellers (buyer created/updated/cancelled showing)
        // buyer_notifications: for buyers (seller accepted/declined showing)
        $showing_notifications = $conv['seller_notifications'] + $conv['buyer_notifications'];
        $conv['total_unread'] = $conv['unread_count'] + $showing_notifications;
        $total_unread += $conv['total_unread'];
    }
    unset($conv); // CRITICAL: Always unset reference variable after foreach to prevent bugs

} catch (PDOException $e) {
    // Silently handle error, conversations remains empty array
    error_log("Database error in message.php: " . $e->getMessage());
}

// Resolve image path function - moved outside of loop to prevent redeclaration
function resolveImagePath($image) {
    if (empty($image)) return '';
    if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
        return $image;
    }
    
                $possible_paths = [
                    '../../seller_panel/' . ltrim($image, './'),
                    '../seller_panel/' . ltrim($image, './'),
                    '../../' . $image,
                    $image,
                    '../../seller_panel/listing/file_upload/' . basename($image),
                    '../seller_panel/listing/file_upload/' . basename($image)
                ];
    
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    
    return '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - ListLeap</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Styles -->
    <link rel="stylesheet" href="../../css/index.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../css/view_lists.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/message.css">
</head>
<body>
    <!-- Header -->
    <header class="topbar">
        <div class="container topbar__row">
            <a class="brand" href="../../index.php">
                <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59"/>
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
                <?php if ($user_id): ?>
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
                            <?php if ($user_type === 'lawyer'): ?>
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
                            <a href="message.php" class="user-menu-item">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                </svg>
                                Messages
                                <?php if ($total_unread > 0): ?>
                                    <span class="message-badge"><?= $total_unread ?></span>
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
                            <a href="../profile/profile.php" class="user-menu-item">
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
                <?php else: ?>
                <a href="../login.php" class="btn btn--outline">Login</a>
                <a href="../register.php" class="btn btn--primary">Sign up</a>
                <?php endif; ?>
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
                <?php if ($user_id): ?>
                    <div class="user-info">
                        <p>Welcome, <?= htmlspecialchars($username) ?></p>
                    </div>
                    <a href="../../listing/intro.php" class="btn btn--outline">Create Listing</a>
                    <a href="message.php" class="btn btn--outline">
                        Messages
                        <?php if ($total_unread > 0): ?>
                            <span class="message-badge"><?= $total_unread ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="../wish_lists.php" class="btn btn--outline">Wishlist</a>
                    <a href="../../seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
                    <a href="../logout.php" class="btn btn--primary">Logout</a>
                <?php else: ?>
                <a href="../login.php" class="btn btn--outline">Login</a>
                <a href="../register.php" class="btn btn--primary">Sign up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="inbox-container">
        <div class="inbox-header">
            <h1>💬 Messages</h1>
            <p>Your conversations about property listings</p>
        </div>

        <!-- Search and Filter Bar -->
        <div class="search-filter-bar">
            <input type="text" class="search-input" id="searchInput" placeholder="Search conversations...">
            <div class="filter-buttons">
                <button class="filter-btn active" data-filter="all" onclick="filterConversations('all')">
                    All
                </button>
                <button class="filter-btn" data-filter="unread" onclick="filterConversations('unread')">
                    Unread
                    <?php if ($total_unread > 0): ?>
                        <span class="filter-badge"><?= $total_unread ?></span>
                    <?php endif; ?>
                </button>
                <button class="filter-btn" data-filter="buyer" onclick="filterConversations('buyer')">
                    As Buyer
                </button>
                <button class="filter-btn" data-filter="seller" onclick="filterConversations('seller')">
                    As Seller
                </button>
            </div>
        </div>

        <!-- Conversations List -->
        <div class="conversations-list">
            <?php if (empty($conversations)): ?>
                <div class="empty-state">
                    <i class="fas fa-comments"></i>
                    <h3>No conversations yet</h3>
                    <p>Start browsing properties to begin conversations with sellers.</p>
                </div>
            <?php else: ?>
                <?php foreach ($conversations as $conv): ?>
                    <?php
                    $is_buyer = $conv['buyer_id'] == $user_id;
                    $other_person = $is_buyer ? $conv['seller_name'] : $conv['buyer_name'];
                    $post_image = resolveImagePath($conv['post_image'] ?? '');
                    ?>
                    <a href="message_room.php?post_id=<?= $conv['post_id'] ?>&conversation_id=<?= $conv['conversation_id'] ?>" class="conversation-item <?= $conv['total_unread'] > 0 ? 'has-unread' : '' ?>" 
                         data-post-id="<?= $conv['post_id'] ?>" 
                         data-conversation-id="<?= $conv['conversation_id'] ?>"
                         data-role="<?= $is_buyer ? 'buyer' : 'seller' ?>"
                         data-unread="<?= $conv['total_unread'] ?>"
                         data-showing-count="<?= $conv['pending_showings'] + $conv['showing_updates'] ?>"
                         data-title="<?= htmlspecialchars($conv['post_title']) ?>"
                         data-person="<?= htmlspecialchars($other_person) ?>"
                         data-address="<?= htmlspecialchars($conv['post_address']) ?>"
                         style="cursor: pointer; text-decoration: none; color: inherit;">
                        <?php if (!empty($post_image) && file_exists($post_image)): ?>
                            <img src="<?= htmlspecialchars($post_image) ?>" alt="Property" class="conversation-image">
                        <?php else: ?>
                            <div class="conversation-image" style="background: #f8f9fa; display: flex; align-items: center; justify-content: center; color: #6c757d;">
                                <i class="fas fa-home" style="font-size: 24px;"></i>
                            </div>
                        <?php endif; ?>
                        
                        <div class="conversation-content">
                            <div class="conversation-header">
                                <div>
                                    <div class="conversation-title">
                                        <?php if ($conv['total_unread'] > 0): ?>
                                            <span class="unread-dot" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($conv['post_title']) ?>
                                    </div>
                                    <div class="conversation-person">
                                        <?= $is_buyer ? 'Seller' : 'Buyer' ?>: <?= htmlspecialchars($other_person) ?>
                                    </div>
                                </div>
                                <div class="conversation-meta">
                                    <div class="conversation-time">
                                        <?= $conv['last_message_time'] ? date('M j, g:i A', strtotime($conv['last_message_time'])) : '' ?>
                                    </div>
                                    <?php if ($conv['total_unread'] > 0): ?>
                                        <span class="unread-count" title="Unread messages + Showing requests"><?= $conv['total_unread'] ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="conversation-last-message <?= $conv['total_unread'] > 0 ? 'unread' : '' ?>">
                                <?php if ($conv['last_message']): ?>
                                    <?php 
                                    // Check if message is a system message (JSON format)
                                    $display_message = $conv['last_message'];
                                    if (!empty($conv['last_message']) && $conv['last_message'][0] === '{') {
                                        $decoded = json_decode($conv['last_message'], true);
                                        if ($decoded && isset($decoded['type']) && $decoded['type'] === 'schedule_update') {
                                            $display_message = "📅 Schedule updated: " . ($decoded['new_schedule'] ?? 'new time');
                                        }
                                    }
                                    ?>
                                    <?php if ($conv['last_sender_id'] == $user_id): ?>
                                        <strong>You:</strong>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($display_message) ?>
                                <?php else: ?>
                                    <em>No messages yet</em>
                                <?php endif; ?>
                            </div>
                            
                            <div class="conversation-address">
                                <i class="fas fa-map-marker-alt"></i>
                                <?= htmlspecialchars($conv['post_address']) ?>
                                <?php if ($conv['post_price']): ?>
                                    • $<?= number_format($conv['post_price']) ?>
                                <?php endif; ?>
                            </div>
                            
                            
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="js/message.js?v=<?= time() ?>"></script>
    
    <script>
        // Auto-open conversation from email link
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const conversationId = urlParams.get('conversation_id');
            
            if (conversationId) {
                // Wait for conversation cards to load
                setTimeout(() => {
                    const conversationCard = document.querySelector(`[data-conversation-id="${conversationId}"]`);
                    if (conversationCard) {
                        conversationCard.click();
                        // Scroll to the card
                        conversationCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }, 500);
            }
        });
    </script>

    <!-- Footer (match index.css footer) -->
    <footer class="footer-light">
        <div class="container foot__top">
            <div class="foot__brand">
                <a class="brand" href="../../index.php">
                    <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="155" height="45" decoding="async" fetchpriority="high"/>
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
</body>
</html>
