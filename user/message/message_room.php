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

// Check for admin access
$is_admin_mode = isset($_GET['admin_access']) && $_GET['admin_access'] == '1';
$admin_user_id = isset($_GET['admin_user_id']) ? (int)$_GET['admin_user_id'] : 0;

// Check if user is logged in or if it's admin access
if (!$user_id && !$is_admin_mode) {
    header('Location: ../login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// If admin mode, set user_id to the admin_user_id and get actual user info
if ($is_admin_mode && $admin_user_id > 0) {
    $user_id = $admin_user_id;
    // Get actual user name from database
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT user_name FROM user WHERE user_id = ?");
        $stmt->execute([$admin_user_id]);
        $user_data = $stmt->fetch();
        $username = $user_data ? $user_data['user_name'] : 'Unknown User';
    } catch (Exception $e) {
        $username = 'Admin';
    }
}

// Get profile image (after admin mode processing)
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

// Get post_id and conversation_id from query parameter
$post_id = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
$conversation_id_param = isset($_GET['conversation_id']) ? (int)$_GET['conversation_id'] : 0;

if ($post_id <= 0) {
    header('Location: view_lists.php');
    exit;
}

try {
    $pdo = getDBConnection();

    // Get post details and seller info
    $stmt = $pdo->prepare("
        SELECT p.*, u.user_name as seller_name, u.user_id as seller_id, u.email as seller_email, u.profile_image as seller_profile_image
        FROM post p
        JOIN user u ON p.user_id = u.user_id
        WHERE p.post_id = ?
    ");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();

    if (!$post) {
        header('Location: ../view_lists.php');
        exit;
    }

    // Allow both buyer and seller to access message room
    // No need to redirect to post.php

    $seller_id = $post['seller_id'];
    
    // Determine if current user is seller or buyer
    $is_seller = ($user_id == $seller_id);
    $is_owner = $is_seller; // Owner is the seller in messaging context
    
    // Get buyer info - we need to find the actual buyer from conversations
    $buyer_id = null;
    $buyer_name = '';
    $buyer_email = '';
    $buyer_profile_image = null;
    
    // If conversation_id is provided, use it to get the exact conversation
    if ($conversation_id_param > 0) {
        $stmt = $pdo->prepare("
            SELECT c.buyer_id, c.seller_id, 
                   u.user_name as buyer_name, 
                   u.email as buyer_email,
                   u.created_at as buyer_created_at,
                   u.phone_verified as buyer_phone_verified,
                   u.email_verified as buyer_email_verified,
                   u.profile_image as buyer_profile_image
            FROM conversations c
            JOIN user u ON c.buyer_id = u.user_id
            WHERE c.conversation_id = ? AND c.post_id = ?
            AND (c.buyer_id = ? OR c.seller_id = ?)
        ");
        $stmt->execute([$conversation_id_param, $post_id, $user_id, $user_id]);
        $conversation = $stmt->fetch();
        
        if ($conversation) {
            $buyer_id = $conversation['buyer_id'];
            $buyer_name = $conversation['buyer_name'];
            $buyer_email = $conversation['buyer_email'];
            $buyer_created_at = $conversation['buyer_created_at'];
            $buyer_phone_verified = $conversation['buyer_phone_verified'];
            $buyer_email_verified = $conversation['buyer_email_verified'];
            $buyer_profile_image = $conversation['buyer_profile_image'] ?? null;
        } else {
            // Invalid conversation_id or user doesn't have access
            header('Location: ../view_lists.php');
            exit;
        }
    } else {
        // Legacy behavior when conversation_id is not provided
        if ($is_seller) {
            // If current user is seller, find the buyer from existing conversation
            $stmt = $pdo->prepare("
                SELECT buyer_id FROM conversations 
                WHERE post_id = ? AND seller_id = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$post_id, $seller_id]);
            $conversation = $stmt->fetch();
            
            if ($conversation) {
                $buyer_id = $conversation['buyer_id'];
                // Get buyer name and email
                $stmt = $pdo->prepare("
                    SELECT user_name, email, profile_image FROM user WHERE user_id = ?
                ");
                $stmt->execute([$buyer_id]);
                $buyer_info = $stmt->fetch();
                $buyer_name = $buyer_info ? $buyer_info['user_name'] : 'Unknown Buyer';
                $buyer_email = $buyer_info ? $buyer_info['email'] : '';
                $buyer_profile_image = $buyer_info ? $buyer_info['profile_image'] : null;
            } else {
                // No conversation exists yet, this shouldn't happen for sellers
                $buyer_id = null;
                $buyer_name = 'No Buyer Yet';
                $buyer_email = '';
                $buyer_profile_image = null;
            }
        } else {
            // If current user is buyer, get email from session user
            $buyer_id = $user_id;
            $buyer_name = $username;
            // Get current user's email and profile image
            $stmt = $pdo->prepare("SELECT email, profile_image FROM user WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $user_data = $stmt->fetch();
            $buyer_email = $user_data ? $user_data['email'] : '';
            $buyer_profile_image = $user_data ? $user_data['profile_image'] : null;
        }
    }
    
    // Get or create conversation
    if ($buyer_id) {
        // If conversation_id_param is provided, use it
        if ($conversation_id_param > 0) {
            $conversation_id = $conversation_id_param;
        } else {
            // Otherwise, find or create conversation
            $stmt = $pdo->prepare("
                SELECT conversation_id FROM conversations
                WHERE post_id = ? AND buyer_id = ? AND seller_id = ?
            ");
            $stmt->execute([$post_id, $buyer_id, $seller_id]);
            $conversation = $stmt->fetch();

            if ($conversation) {
                $conversation_id = $conversation['conversation_id'];
            } else {
                // Only create new conversation if current user is buyer
                if (!$is_seller) {
                    $stmt = $pdo->prepare("
                        INSERT INTO conversations (post_id, buyer_id, seller_id, last_message_at)
                        VALUES (?, ?, ?, NOW())
                    ");
                    $stmt->execute([$post_id, $buyer_id, $seller_id]);
                    $conversation_id = $pdo->lastInsertId();
                } else {
                    // Seller trying to access non-existent conversation
                    header('Location: ../view_lists.php');
                    exit;
                }
            }
        }
    } else {
        // No buyer found, redirect
        header('Location: ../view_lists.php');
        exit;
    }

    // Get all messages in this conversation
    $stmt = $pdo->prepare("
        SELECT m.*, u.user_name as sender_name, u.profile_image as sender_profile_image
        FROM messages m
        JOIN user u ON m.sender_id = u.user_id
        WHERE m.conversation_id = ?
        ORDER BY m.created_at ASC
    ");
    $stmt->execute([$conversation_id]);
    $messages = $stmt->fetchAll();

    // Mark messages as read
    $stmt = $pdo->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE conversation_id = ? AND sender_id != ? AND is_read = 0
    ");
    $stmt->execute([$conversation_id, $user_id]);
    
    // Mark showing notifications as read when user enters the conversation
    try {
        if ($is_seller) {
            // Seller: mark seller_notification_seen as TRUE
            $stmt = $pdo->prepare("
                UPDATE showing_requests
                SET seller_notification_seen = TRUE
                WHERE conversation_id = ? AND seller_id = ? AND seller_notification_seen = FALSE
            ");
            $stmt->execute([$conversation_id, $user_id]);
        } else {
            // Buyer: mark notification_seen as TRUE for accepted/declined showings
            $stmt = $pdo->prepare("
                UPDATE showing_requests
                SET notification_seen = TRUE
                WHERE conversation_id = ? AND buyer_id = ? AND notification_seen = FALSE
            ");
            $stmt->execute([$conversation_id, $user_id]);
        }
    } catch (PDOException $e) {
        // Column doesn't exist or other error - silently continue
        error_log("Showing requests notification update failed in message_room.php: " . $e->getMessage());
    }

    // Get unread message count for this user (including showing notifications)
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
        // Count showing notifications for sellers (buyer created/updated/cancelled)
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as seller_notification_count
            FROM showing_requests
            WHERE seller_id = ? 
            AND seller_notification_seen = FALSE
        ");
        $stmt->execute([$user_id]);
        $seller_notifications = $stmt->fetch()['seller_notification_count'];
        
        // Count showing notifications for buyers (seller cancelled)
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
        // Column doesn't exist or other error - silently continue
        error_log("Showing requests count query failed in message_room.php: " . $e->getMessage());
    }
    
    // Total unread count
    $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    
    // Get confirmed showing schedules for this conversation
    $stmt = $pdo->prepare("
        SELECT * FROM showing_requests
        WHERE conversation_id = ? 
        AND status = 'accepted'
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$conversation_id]);
    $confirmed_showings = $stmt->fetchAll();
    
    // Check if buyer has an active offer for this property
    $has_active_offer = false;
    $active_offer_status = null;
    if ($buyer_id && !$is_seller) {
        $stmt_check = $pdo->prepare("
            SELECT offer_id, offer_status FROM offers 
            WHERE post_id = ? AND buyer_id = ? 
            AND offer_status IN ('pending', 'submitted', 'accepted')
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt_check->execute([$post_id, $buyer_id]);
        $existing_offer = $stmt_check->fetch();
        
        if ($existing_offer) {
            $has_active_offer = true;
            $active_offer_status = $existing_offer['offer_status'];
        }
    }
    
    // Get buyer statistics (for seller's view)
    $buyer_stats = [];
    if ($is_seller && $buyer_id) {
        // Count buyer's wishlist items
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM wishlist WHERE user_id = ?");
        $stmt->execute([$buyer_id]);
        $buyer_stats['wishlist_count'] = $stmt->fetch()['count'];
        
        // Count unique conversations (properties they've inquired about)
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT post_id) as count FROM conversations WHERE buyer_id = ?");
        $stmt->execute([$buyer_id]);
        $buyer_stats['inquiries_count'] = $stmt->fetch()['count'];
        
        // Get member since date
        if (isset($buyer_created_at)) {
            $member_since = new DateTime($buyer_created_at);
            $buyer_stats['member_since'] = $member_since->format('Y');
        } else {
            $buyer_stats['member_since'] = 'N/A';
        }
        
        // Verification status
        $verifications = [];
        if (isset($buyer_email_verified) && $buyer_email_verified) {
            $verifications[] = 'Email';
        }
        if (isset($buyer_phone_verified) && $buyer_phone_verified) {
            $verifications[] = 'Phone';
        }
        $buyer_stats['verifications'] = !empty($verifications) ? implode(' & ', $verifications) : 'None';
    }
    
    // Get offers count for this post (seller's view)
    $pending_offers_count = 0;
    $total_offers_count = 0;
    if ($is_seller) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM offers WHERE post_id = ? AND offer_status = 'pending'");
        $stmt->execute([$post_id]);
        $pending_offers_count = $stmt->fetch()['count'];
        
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM offers WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $total_offers_count = $stmt->fetch()['count'];
    }
    
    // Get seller statistics (for buyer's view)
    $seller_stats = [];
    if (!$is_seller) {
        // Count seller's active listings
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM post WHERE user_id = ? AND status = 'active'");
        $stmt->execute([$seller_id]);
        $seller_stats['active_listings'] = $stmt->fetch()['count'];
        
        // Get seller member since date
        if (isset($post['seller_created_at'])) {
            $member_since = new DateTime($post['seller_created_at']);
            $seller_stats['member_since'] = $member_since->format('Y');
        } else {
            // Fallback: try to get from database
            $stmt = $pdo->prepare("SELECT created_at FROM user WHERE user_id = ?");
            $stmt->execute([$seller_id]);
            $seller_created = $stmt->fetch();
            if ($seller_created) {
                $member_since = new DateTime($seller_created['created_at']);
                $seller_stats['member_since'] = $member_since->format('Y');
            } else {
                $seller_stats['member_since'] = '2021';
            }
        }
    }

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Message about <?= htmlspecialchars($post['title']) ?> - ListLeap</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Styles -->
    <link rel="stylesheet" href="../../css/index.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../css/view_lists.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/message_room.css">
</head>
<body<?= $is_admin_mode ? ' class="admin-mode"' : '' ?>>
    <?php if ($is_admin_mode): ?>
    <!-- Admin Header (Index.css Style) -->
    <header class="topbar">
        <div class="container topbar__row">
            <!-- Logo -->
            <a class="brand" href="../../index.php">
                <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59"/>
            </a>

            <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>

            <!-- Navigation -->
            <nav class="navlinks">
                <a href="../index.php#how">How it works</a>
                <a href="../view_lists.php">Browse listings</a>
                <a href="../index.php#pricing">Pricing</a>
            </nav>

            <!-- User Menu -->
            <div class="nav-actions">
                <div class="user-dropdown">
                    <button class="user-toggle" aria-expanded="false">
                        <?php if (!empty($profile_image)): ?>
                            <img src="<?= htmlspecialchars($profile_image) ?>" alt="Profile" class="user-avatar">
                        <?php else: ?>
                            <div class="user-avatar-placeholder">
                                <?= strtoupper(substr($username, 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <span class="user-name"><?= htmlspecialchars($display_name) ?><?= $is_admin_mode ? ' (Admin)' : '' ?></span>
                        <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
                            <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <div class="user-menu">
                        <a href="../../admin/admin_panel.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M10.325 4.317C9.51375 2.56066 7.96505 1.22528 6.14415 0.608477C4.32326 -0.00832917 2.40938 -0.0588227 4.25773C-0.417005 6.10608 0.504444 7.94909 1.99746 9.01375C3.49048 10.0784 5.45692 10.1862 7.025 9.285C7.025 9.285 7.1 11 2 13.05C2 13.05 -1 16 6 17C13 18 16 21 24 17C24 17 20.975 14.925 18.975 13.125Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <span>Admin Panel</span>
                        </a>
                        <div class="user-menu-divider"></div>
                        <a href="../profile/profile.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            <span>My Profile</span>
                        </a>
                        <a href="../offer/offers.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
                            </svg>
                            <span>Offers</span>
                        </a>
                        <a href="../logout.php" class="user-menu-item logout">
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
    <?php else: ?>
    <!-- Regular Header (same as post.php) -->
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
                    </div>
                </div>
            </div>
        </div>
    </header>
    <?php endif; ?>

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
                    <p>Welcome, <?= htmlspecialchars($display_name) ?><?= $is_admin_mode ? ' (Admin)' : '' ?></p>
                </div>
                <?php if ($is_admin_mode): ?>
                <a href="../../admin/admin_panel.php" class="btn btn--outline">Admin Panel</a>
                <?php else: ?>
                <a href="../../listing/intro.php" class="btn btn--outline">Create Listing</a>
                 <a href="message.php" class="btn btn--outline">
                     Messages
                     <?php if ($unread_count > 0): ?>
                         <span class="message-badge"><?= $unread_count ?></span>
                     <?php endif; ?>
                 </a>
                <a href="../wish_lists.php" class="btn btn--outline">Wishlist</a>
                <a href="../../seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
                <?php endif; ?>
                <a href="../logout.php" class="btn btn--primary">Logout</a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <main class="wrap">
        <!-- Hero - Property Summary -->
        <section class="hero" aria-label="Property summary">
            <div class="hero-left">
                <h1 class="hero-price" aria-label="Price">C$<?= number_format($post['price']) ?></h1>
                <div class="hero-addr"><?= htmlspecialchars($post['address']) ?></div>
                <div class="specs" aria-label="Quick specs">
                    <span class="pill"><?= (int)$post['bedrooms'] ?> bed</span>
                    <span class="pill"><?= (int)$post['bathrooms'] ?> bath</span>
                    <span class="pill"><?= number_format($post['area']) ?> sqft</span>
                    <?php if (!empty($post['property_type'])): ?>
                        <span class="pill"><?= ucfirst(htmlspecialchars($post['property_type'])) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="hero-actions">
                <a href="../post.php?post_id=<?= $post_id ?>" class="btn outline">
                    <i class="fas fa-arrow-left"></i> Back to Listing
                </a>
            </div>
        </section>

        <!-- Grid: Chat + Seller Profile -->
        <section class="grid" aria-label="Main content">
            <!-- Chat Panel -->
            <article class="chat" aria-label="Chat">
                <div class="chat-header">
                    <?php if ($is_admin_mode): ?>
                        <div class="who">
                            <span class="dot" aria-hidden="true"></span>
                            <div>
                                <strong>Admin View</strong>
                                <div class="meta">Conversation between <?= htmlspecialchars($buyer_name) ?> and <?= htmlspecialchars($post['seller_name']) ?></div>
                            </div>
                        </div>
                        <div class="chat-ctas" aria-label="Quick actions">
                            <a href="../../admin/admin_panel.php" class="btn secondary">
                                <i class="fas fa-arrow-left"></i> Back to Admin
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="who">
                            <span class="dot" aria-hidden="true"></span>
                            <strong><?= $is_seller ? 'Buyer' : 'Seller' ?></strong>
                            <span class="meta">• Typically replies in 1h</span>
                        </div>
                        <div class="chat-ctas" aria-label="Quick actions">
                            <?php if ($is_seller): ?>
                                <button class="btn schedule icon icon-only" id="sellerScheduleBtn" aria-label="Manage availability">
                                    <i class="far fa-calendar"></i>
                                    <span class="notification-badge" id="sellerScheduleBadge" style="display: none;"></span>
                                </button>
                                <button class="btn call icon icon-only" aria-label="Call the buyer">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor" width="18" height="18">
                                        <path d="M2.9 4.7c-.5-1.2.2-2.6 1.5-3l2.5-.7c.9-.3 1.9.1 2.4.9l1.7 2.7c.5.8.4 1.8-.3 2.5l-1.2 1.2c.9 1.9 2.4 3.4 4.3 4.3l1.2-1.2c.7-.7 1.7-.8 2.5-.3l2.7 1.7c.8.5 1.2 1.5.9 2.4l-.7 2.5c-.4 1.3-1.8 2-3 1.5-7.2-2.8-12-7.6-14.8-14.8z"/>
                                    </svg>
                                </button>
                            <?php else: ?>
                                <button class="btn schedule icon icon-only" id="buyerScheduleBtn" aria-label="Request showing">
                                    <i class="far fa-calendar"></i>
                                    <span class="notification-badge" id="buyerScheduleBadge" style="display: none;"></span>
                                </button>
                                <button class="btn call icon icon-only" aria-label="Call the seller">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor" width="18" height="18">
                                        <path d="M2.9 4.7c-.5-1.2.2-2.6 1.5-3l2.5-.7c.9-.3 1.9.1 2.4.9l1.7 2.7c.5.8.4 1.8-.3 2.5l-1.2 1.2c.9 1.9 2.4 3.4 4.3 4.3l1.2-1.2c.7-.7 1.7-.8 2.5-.3l2.7 1.7c.8.5 1.2 1.5.9 2.4l-.7 2.5c-.4 1.3-1.8 2-3 1.5-7.2-2.8-12-7.6-14.8-14.8z"/>
                                    </svg>
                                </button>
                                <a href="../report_post.php?post_id=<?= $post_id ?>" class="btn danger icon icon-only" aria-label="Report this seller">
                                    <i class="far fa-flag"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$is_admin_mode): ?>
                <div class="pin" role="status" aria-live="polite">
                    <strong>No active showing or offer yet</strong>
                    <div class="meta">Use the buttons above to request a time or start your offer. Updates will pin here.</div>
                </div>
                <?php endif; ?>

                <div class="msgs" id="messagesContainer">
                    <?php if (empty($messages)): ?>
                        <p class="meta" style="text-align: center; color: var(--muted); font-size: 13px;">
                            <?= date('H:i') ?> • You joined the conversation
                        </p>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <?php
                            // Check if message is a system message (JSON format)
                            $is_system_message = false;
                            $system_data = null;
                            if (!empty($msg['message_text']) && $msg['message_text'][0] === '{') {
                                $decoded = json_decode($msg['message_text'], true);
                                if ($decoded && isset($decoded['type'])) {
                                    $is_system_message = true;
                                    $system_data = $decoded;
                                }
                            }
                            ?>
                            
                            <?php if ($is_system_message && $system_data['type'] === 'schedule_update'): ?>
                                <!-- System Message for Schedule Update -->
                                <div class="system-message schedule-update-message" data-message-id="<?= $msg['message_id'] ?>">
                                    <div class="system-icon">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                            <line x1="16" y1="2" x2="16" y2="6"/>
                                            <line x1="8" y1="2" x2="8" y2="6"/>
                                            <line x1="3" y1="10" x2="21" y2="10"/>
                                        </svg>
                                    </div>
                                    <div class="system-content">
                                        <div class="system-title">📅 Schedule Updated</div>
                                        <div class="schedule-change">
                                            <div class="old-schedule">
                                                <span class="schedule-label">Previous:</span>
                                                <span class="schedule-value"><?= htmlspecialchars($system_data['old_schedule']) ?></span>
                                            </div>
                                            <div class="arrow">→</div>
                                            <div class="new-schedule">
                                                <span class="schedule-label">New:</span>
                                                <span class="schedule-value"><?= htmlspecialchars($system_data['new_schedule']) ?></span>
                                            </div>
                                        </div>
                                        <div class="system-time"><?= date('M d, H:i', strtotime($msg['created_at'])) ?></div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <!-- Regular Message -->
                                <div class="message <?= $msg['sender_id'] == $user_id ? 'sent' : 'received' ?>" data-message-id="<?= $msg['message_id'] ?>">
                                    <div class="message-avatar">
                                        <?php if (!empty($msg['sender_profile_image'])): ?>
                                            <img src="<?= htmlspecialchars($msg['sender_profile_image']) ?>" alt="<?= htmlspecialchars($msg['sender_name']) ?>">
                                        <?php else: ?>
                                            <?= strtoupper(substr($msg['sender_name'], 0, 1)) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="message-content">
                                        <div class="message-sender"><?= htmlspecialchars($msg['sender_name']) ?></div>
                                        <div class="message-bubble">
                                            <?php if (!empty($msg['message_text'])): ?>
                                            <?= nl2br(htmlspecialchars($msg['message_text'])) ?>
                                            <?php endif; ?>
                                        
                                        <?php if (!empty($msg['media_path'])): ?>
                                            <?php if ($msg['media_type'] === 'image'): ?>
                                                <img src="<?= htmlspecialchars($msg['media_path']) ?>" 
                                                     alt="Attached image" 
                                                     class="message-media message-image"
                                                     onclick="window.open('<?= htmlspecialchars($msg['media_path']) ?>', '_blank')">
                                            <?php elseif ($msg['media_type'] === 'video'): ?>
                                                <video class="message-media message-video" controls>
                                                    <source src="<?= htmlspecialchars($msg['media_path']) ?>" type="video/mp4">
                                                    <source src="<?= htmlspecialchars($msg['media_path']) ?>" type="video/webm">
                                                    <source src="<?= htmlspecialchars($msg['media_path']) ?>" type="video/ogg">
                                                    Your browser does not support the video tag.
                                                </video>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="message-time" data-timestamp="<?= $msg['created_at'] ?>">
                                        <?= date('M j, Y g:i A', strtotime($msg['created_at'])) ?>
                                        <?php if ($msg['sender_id'] == $user_id): ?>
                                            <button class="message-delete-btn" 
                                                    title="Delete message"
                                                    onclick="deleteMessage(<?= $msg['message_id'] ?>, this.closest('.message'))">
                                                🗑️
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!$is_admin_mode): ?>
                <div class="composer">
                    <input type="file" id="mediaInput" accept="image/*,video/*" style="display:none;">
                    <input 
                        type="text"
                        class="message-input" 
                        id="messageInput" 
                        placeholder="Write a message to the seller…"
                        aria-label="Message input"
                    />
                    <button type="button" class="send-button" id="sendButton">Send</button>
                    <div id="mediaPreview" class="media-preview" style="display:none;">
                        <img id="previewImg" src="" alt="Preview" style="display:none;">
                        <video id="previewVideo" controls style="display:none;"></video>
                        <div id="fileInfo" style="font-size: 12px; color: #666; margin-top: 5px;"></div>
                        <button type="button" class="remove-media" onclick="removeMedia()">×</button>
                    </div>
                </div>
                <?php else: ?>
                <div class="admin-readonly-notice">
                    <div class="admin-notice-content">
                        <i class="fas fa-eye"></i>
                        <span>Admin View - Read Only Mode</span>
                        <p>You are viewing this conversation as an administrator. Message sending is disabled.</p>
                    </div>
                </div>
                <?php endif; ?>
            </article>

            <!-- Seller Profile Card -->
            <aside class="seller" aria-label="<?= $is_seller ? 'Buyer' : 'Seller' ?> profile">
                <?php if ($is_seller): ?>
                    <!-- Seller viewing Buyer's profile -->
                    <div class="row">
                        <div class="avatar" aria-hidden="true">
                            <?php if (!empty($buyer_profile_image)): ?>
                                <img src="<?= htmlspecialchars($buyer_profile_image) ?>" alt="<?= htmlspecialchars($buyer_name) ?>">
                            <?php else: ?>
                                <?= strtoupper(substr($buyer_name, 0, 2)) ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong><?= htmlspecialchars($buyer_name) ?></strong>
                            <div class="meta">
                                <?php if (!empty($buyer_stats['verifications']) && $buyer_stats['verifications'] !== 'None'): ?>
                                    <i class="fas fa-check-circle" style="color: var(--green);"></i> <?= $buyer_stats['verifications'] ?> verified
                                <?php else: ?>
                                    Potential buyer
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="trust">
                        <?php if (!empty($buyer_stats['verifications']) && $buyer_stats['verifications'] !== 'None'): ?>
                            ✅ Verified buyer • Active on ListLeap
                        <?php else: ?>
                            👤 New to ListLeap
                        <?php endif; ?>
                    </div>

                    <div class="kv" aria-label="Buyer info">
                        <div class="k">Member since</div><div><?= $buyer_stats['member_since'] ?? 'N/A' ?></div>
                        <div class="k">Properties saved</div><div><?= $buyer_stats['wishlist_count'] ?? 0 ?></div>
                        <div class="k">Inquiries sent</div><div><?= $buyer_stats['inquiries_count'] ?? 1 ?></div>
                        <div class="k">Verification</div><div><?= $buyer_stats['verifications'] ?? 'None' ?></div>
                    </div>

                    <div class="sep" aria-hidden="true"></div>

                    <div class="cta-row">
                        <button class="btn secondary" id="viewOffersBtn" onclick="openOffersModal()" style="position: relative;">
                            <i class="fas fa-hand-holding-usd"></i> View Offers
                            <?php if ($pending_offers_count > 0): ?>
                                <span class="offer-badge"><?= $pending_offers_count ?></span>
                            <?php endif; ?>
                        </button>
                        <a href="../../seller_panel/edit_post.php?post_id=<?= $post_id ?>" class="btn primary">
                            <i class="fas fa-edit"></i> Edit Listing
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Buyer viewing Seller's profile -->
                    <div class="row">
                        <div class="avatar" aria-hidden="true">
                            <?php if (!empty($post['seller_profile_image'])): ?>
                                <img src="<?= htmlspecialchars($post['seller_profile_image']) ?>" alt="<?= htmlspecialchars($post['seller_name']) ?>">
                            <?php else: ?>
                                <?= strtoupper(substr($post['seller_name'], 0, 2)) ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong><?= htmlspecialchars($post['seller_name']) ?></strong>
                            <div class="meta">Verified seller • ★ 4.9</div>
                        </div>
                    </div>

                    <div class="trust">🔒 ID & property verified • Trust account for deposits</div>

                    <div class="kv" aria-label="Seller essentials">
                        <div class="k">Member since</div><div><?= $seller_stats['member_since'] ?? '2021' ?></div>
                        <div class="k">Active listings</div><div><?= $seller_stats['active_listings'] ?? '1' ?></div>
                        <div class="k">Response time</div><div>~1 hour</div>
                        <div class="k">Languages</div><div>English, Korean</div>
                    </div>

                    <div class="sep" aria-hidden="true"></div>

                    <div class="cta-row">
                        <button class="btn secondary" onclick="openShowingModal()">Request Showing</button>
                        <?php if ($has_active_offer): ?>
                            <button class="btn primary" style="opacity: 0.6; cursor: not-allowed; pointer-events: none;">
                                <?php if ($active_offer_status === 'accepted'): ?>
                                    Offer Accepted
                                <?php elseif ($active_offer_status === 'submitted'): ?>
                                    Offer Submitted
                                <?php else: ?>
                                    Offer Pending
                                <?php endif; ?>
                            </button>
                        <?php else: ?>
                            <button class="btn primary" onclick="window.location.href='../offer/make_offer.php?post_id=<?= $post_id ?>'">Start Offer</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($confirmed_showings)): ?>
                <div class="sep" aria-hidden="true" style="margin: 16px 0;"></div>
                
                <div class="confirmed-showings-sidebar">
                    <h4 class="sidebar-title">
                        <i class="fas fa-calendar-check" style="color: var(--green);"></i>
                        Confirmed Showings
                    </h4>
                    <div class="showings-list">
                        <?php foreach ($confirmed_showings as $showing): ?>
                            <?php
                            // Parse the date from slot_full_text
                            $slot_text = $showing['slot_full_text'];
                            $created_date = new DateTime($showing['created_at']);
                            
                            // Calculate days until showing
                            $today = new DateTime();
                            $showing_date_str = explode(' ', $slot_text)[0]; // Get first part (date)
                            
                            // Display formatted info
                            ?>
                            <div class="showing-item">
                                <div class="showing-date-badge">
                                    <i class="far fa-calendar"></i>
                                </div>
                                <div class="showing-details">
                                    <div class="showing-time"><?= htmlspecialchars($slot_text) ?></div>
                                    <?php if (!empty($showing['message'])): ?>
                                    <div class="showing-note"><?= htmlspecialchars($showing['message']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="showing-item-actions">
                                    <?php if ($is_seller): ?>
                                        <button class="btn-showing-action edit" onclick="sellerRequestReschedule(<?= $showing['id'] ?>)" title="Suggest Change">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-showing-action cancel" onclick="sellerCancelShowing(<?= $showing['id'] ?>)" title="Cancel">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    <?php else: ?>
                                        <button class="btn-showing-action edit" onclick="quickRescheduleShowing(<?= $showing['id'] ?>)" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-showing-action cancel" onclick="quickCancelShowing(<?= $showing['id'] ?>)" title="Cancel">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button class="btn-view-all" onclick="<?= $is_seller ? 'openSellerSchedule(); switchTab(\'confirmed\');' : 'openBuyerSchedule(); switchBuyerTab(\'myshowings\');' ?>">
                        View All Showings <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
                <?php endif; ?>
            </aside>
        </section>
    </main>

    <!-- Seller Schedule Modal -->
    <div class="schedule-modal" id="sellerScheduleModal" style="display: none;">
        <div class="schedule-modal-overlay" onclick="closeSellerSchedule()"></div>
        <div class="schedule-modal-content">
            <div class="schedule-modal-header">
                <h3>Manage Showing Availability</h3>
                <button class="schedule-modal-close" onclick="closeSellerSchedule()">×</button>
            </div>
            <div class="schedule-modal-body">
                <div class="schedule-tabs">
                    <button class="schedule-tab active" onclick="switchTab('availability')">Set Availability</button>
                    <button class="schedule-tab" onclick="switchTab('confirmed')">Confirmed Showings <span class="badge" id="confirmedBadge">0</span></button>
                </div>
                
                <!-- Set Availability Tab -->
                <div id="availabilityTab" class="schedule-tab-content">
                    <p class="schedule-description">Set date range and time, and buyers can book in 30-minute intervals.</p>
                    
                    <!-- Add New Availability Form -->
                    <div class="add-slot-form">
                        <!-- Date Range Selection -->
                        <div class="form-section">
                            <h5 class="form-section-title">
                                <i class="far fa-calendar-alt"></i> Date Range
                            </h5>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label for="slotStartDate">Start Date</label>
                                    <input type="date" id="slotStartDate" class="form-input">
                                </div>
                                <div class="form-group">
                                    <label for="slotEndDate">End Date (max 6 months)</label>
                                    <input type="date" id="slotEndDate" class="form-input">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Schedule Type Selection -->
                        <div class="form-section">
                            <h5 class="form-section-title">
                                <i class="far fa-clock"></i> Setup Method
                            </h5>
                            <div class="schedule-type-toggle">
                                <button type="button" class="toggle-btn active" data-type="weekday" onclick="setScheduleType('weekday')">
                                    By Weekday
                                </button>
                                <button type="button" class="toggle-btn" data-type="specific" onclick="setScheduleType('specific')">
                                    Specific Date
                                </button>
                            </div>
                        </div>
                        
                        <!-- Weekday Selection (default visible) -->
                        <div id="weekdaySelection" class="form-section">
                            <h5 class="form-section-title">Select Weekdays</h5>
                            <div class="weekday-selector">
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="1">
                                    <span>Mon</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="2">
                                    <span>Tue</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="3">
                                    <span>Wed</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="4">
                                    <span>Thu</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="5">
                                    <span>Fri</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="6">
                                    <span>Sat</span>
                                </label>
                                <label class="weekday-checkbox">
                                    <input type="checkbox" value="0">
                                    <span>Sun</span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Specific Dates Selection (hidden by default) -->
                        <div id="specificDateSelection" class="form-section" style="display: none;">
                            <h5 class="form-section-title">Select Specific Date</h5>
                            <div class="form-row">
                                <div class="form-group">
                                    <input type="date" id="specificDate" class="form-input" placeholder="Select date">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Time Range -->
                        <div class="form-section">
                            <h5 class="form-section-title">
                                <i class="far fa-clock"></i> Time Range
                            </h5>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label for="slotStartTime">Start Time</label>
                                    <input type="time" id="slotStartTime" class="form-input" value="09:00">
                                </div>
                                <div class="form-group">
                                    <label for="slotEndTime">End Time</label>
                                    <input type="time" id="slotEndTime" class="form-input" value="15:00">
                                </div>
                            </div>
                            <p class="form-hint">
                                <i class="fas fa-info-circle"></i> 
                                Buyers can book in 30-minute intervals within this time range.
                            </p>
                        </div>
                        
                        <button class="btn secondary btn-add" onclick="addAvailability()">
                            <i class="fas fa-plus"></i> Add Time Slot
                        </button>
                    </div>
                    
                    <!-- Available Slots List -->
                    <div class="available-slots-section">
                        <h4>Available Time Slots</h4>
                        <div id="availabilityList" class="available-slots-list">
                            <div class="empty-state-small">
                                <p>No time slots set yet</p>
                            </div>
                        </div>
                    </div>
                    
                    <button class="btn primary btn-save-availability" onclick="saveAvailability()">
                        <i class="fas fa-save"></i> Save and Apply
                    </button>
                </div>
                
                <!-- Confirmed Showings Tab (Seller) -->
                <div id="confirmedTab" class="schedule-tab-content" style="display: none;">
                    <p class="schedule-description">Manage confirmed showing schedules.</p>
                    <div class="confirmed-showings-list">
                        <div class="empty-state">
                            <p>No confirmed showings</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Buyer Schedule Modal -->
    <div class="schedule-modal" id="buyerScheduleModal" style="display: none;">
        <div class="schedule-modal-overlay" onclick="closeBuyerSchedule()"></div>
        <div class="schedule-modal-content">
            <div class="schedule-modal-header">
                <h3>Showing Schedule</h3>
                <button class="schedule-modal-close" onclick="closeBuyerSchedule()">×</button>
            </div>
            <div class="schedule-modal-body">
                <div class="schedule-tabs">
                    <button class="schedule-tab active" onclick="switchBuyerTab('request')">Request Showing</button>
                    <button class="schedule-tab" onclick="switchBuyerTab('myshowings')">My Showings <span class="badge" id="myShowingsBadge">0</span></button>
                </div>
                
                <!-- Request Showing Tab -->
                <div id="requestTab" class="schedule-tab-content">
                    <p class="schedule-description">Select a date to see available time slots.</p>
                    
                    <!-- Date Calendar View -->
                    <div class="date-calendar" id="dateCalendar">
                        <div class="empty-state-small">
                            <p>Loading available dates...</p>
                        </div>
                    </div>
                    
                    <!-- Time Slots for Selected Date -->
                    <div id="timeSlotSection" style="display: none;">
                        <h5 class="form-section-title">
                            <i class="far fa-clock"></i> 
                            <span id="selectedDateTitle">Select Time</span>
                        </h5>
                        <div class="schedule-slots-grid" id="timeSlotsGrid">
                        </div>
                    </div>
                    
                    <div class="schedule-message">
                        <label for="buyerMessage">Optional message to seller</label>
                        <textarea id="buyerMessage" rows="3" placeholder="e.g., Hi, I'm very interested in this property..."></textarea>
                    </div>
                    <button class="btn primary" onclick="submitShowingRequest()" id="submitRequestBtn" disabled>Send Request</button>
                </div>
                
                <!-- My Showings Tab -->
                <div id="myShowingsTab" class="schedule-tab-content" style="display: none;">
                    <p class="schedule-description">Review your confirmed showings and pending requests.</p>
                    <div class="my-showings-list">
                        <div class="empty-state">
                            <p>No showings scheduled</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Offers Modal (Seller) -->
    <?php if ($is_seller): ?>
    <div class="schedule-modal" id="offersModal" style="display: none;">
        <div class="schedule-modal-overlay" onclick="closeOffersModal()"></div>
        <div class="schedule-modal-content">
            <div class="schedule-modal-header">
                <h3>Offers for this Property</h3>
                <button class="schedule-modal-close" onclick="closeOffersModal()">×</button>
            </div>
            <div class="schedule-modal-body">
                <div class="schedule-tabs">
                    <button class="schedule-tab active" onclick="switchOffersTab('pending')">
                        Pending <span class="badge" id="pendingOffersBadge"><?= $pending_offers_count ?></span>
                    </button>
                    <button class="schedule-tab" onclick="switchOffersTab('all')">
                        All Offers <span class="badge" id="allOffersBadge"><?= $total_offers_count ?></span>
                    </button>
                </div>
                
                <!-- Pending Offers Tab -->
                <div id="pendingOffersTab" class="schedule-tab-content">
                    <p class="schedule-description">Review and respond to pending offers from buyers.</p>
                    <div class="offers-list" id="pendingOffersList">
                        <div class="empty-state">
                            <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 12h6M9 16h6M17 21H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <p>No pending offers</p>
                        </div>
                    </div>
                </div>
                
                <!-- All Offers Tab -->
                <div id="allOffersTab" class="schedule-tab-content" style="display: none;">
                    <p class="schedule-description">View all offers including accepted, rejected, and withdrawn.</p>
                    <div class="offers-list" id="allOffersList">
                        <div class="empty-state">
                            <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 12h6M9 16h6M17 21H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <p>No offers yet</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // Set global variables for the JavaScript file
        window.conversationId = <?= $conversation_id ?>;
        window.userId = <?= $user_id ?>;
        window.userName = <?= json_encode($username) ?>;
        window.postId = <?= $post_id ?>;
        window.sellerId = <?= $post['seller_id'] ?? 0 ?>;
        window.sellerName = <?= json_encode($post['seller_name'] ?? 'Seller') ?>;
        window.sellerEmail = <?= json_encode($post['seller_email'] ?? '') ?>;
        window.buyerId = <?= $buyer_id ?? 0 ?>;
        window.buyerName = <?= json_encode($buyer_name ?? '') ?>;
        window.buyerEmail = <?= json_encode($buyer_email ?? '') ?>;
        window.propertyAddress = <?= json_encode($post['address'] ?? 'Property') ?>;
        window.isSeller = <?= $is_seller ? 'true' : 'false' ?>;
        
        // Check for auto-schedule parameter from post.php
        window.autoScheduleSlot = <?= isset($_GET['auto_schedule']) && $_GET['auto_schedule'] === '1' ? json_encode($_GET['slot'] ?? '') : 'null' ?>;
        window.autoScheduleMessage = <?= isset($_GET['auto_schedule']) && $_GET['auto_schedule'] === '1' ? json_encode($_GET['message'] ?? '') : 'null' ?>;
        
        // Debug: Log all global variables
        console.log('🌐 Global Variables:');
        console.log('  conversationId:', window.conversationId);
        console.log('  userId:', window.userId);
        console.log('  userName:', window.userName);
        console.log('  postId:', window.postId);
        console.log('  sellerId:', window.sellerId);
        console.log('  sellerName:', window.sellerName);
        console.log('  buyerId:', window.buyerId);
        console.log('  buyerName:', window.buyerName);
        if (window.autoScheduleSlot) {
            console.log('  🎯 Auto-schedule detected:', window.autoScheduleSlot);
        }
    </script>
    <script src="js/message_room.js"></script>
</body>
</html>

