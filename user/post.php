<?php
/**
 * Property Detail Page (SEO Optimized)
 * Modern Design inspired by Realtor.ca
 */

require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// ============================================
// 1. SESSION & PARAMS
// ============================================
$user_info = getSafeUserInfo();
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
            error_log("Showing requests query failed in post.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
    }
}

$post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;

if ($post_id <= 0) {
    header('HTTP/1.1 404 Not Found');
    $error_message = 'Invalid property ID';
    include 'error_page.php';
    exit;
}

// ============================================
// HELPER FUNCTIONS
// ============================================
function resolveImagePath($image) {
    if (empty($image)) return '';
    if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
        return $image;
    }
    // If path already starts with seller_panel/, just add leading slash
    if (str_starts_with($image, 'seller_panel/')) {
        return '/' . $image;
    }
    // If path starts with listing/file_upload/, prefix with seller_panel
    if (str_starts_with($image, 'listing/file_upload/')) {
        return '/seller_panel/' . $image;
    }
    // Otherwise, treat as relative path
    return '/' . ltrim($image, './');
}

// ============================================
// 2. DATABASE - Optimized Queries
// ============================================
$post = null;
$post_images = [];
$similar_properties = [];
$is_owner = false;
$is_wishlisted = false;

try {
    $pdo = getDBConnection();
    
    // Single JOIN query for post + seller info
    $stmt = $pdo->prepare("
        SELECT 
            p.*,
            p.listing_status,
            u.user_name,
            u.user_id as seller_id,
            u.profile_image as seller_profile_image
        FROM post p
        INNER JOIN user u ON p.user_id = u.user_id
        WHERE p.post_id = :post_id
        LIMIT 1
    ");
    $stmt->execute([':post_id' => $post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        error_log("Post not found: post_id={$post_id}");
        header('HTTP/1.1 404 Not Found');
        $error_message = 'Property not found or no longer available';
        include 'error_page.php';
        exit;
    }
    
    // Parse highlights (property features) and renovations_data
    $property_features = [];
    if (!empty($post['highlights'])) {
        $decoded = json_decode($post['highlights'], true);
        if (is_array($decoded)) {
            // Handle both formats:
            // 1. Indexed array: ['new_roof', 'energy_efficient', ...]
            // 2. Associative array: ['new_roof' => true, 'energy_efficient' => true, ...]
            if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
                // It's an associative array, get the keys where value is truthy
                foreach ($decoded as $key => $value) {
                    if ($value) {
                        $property_features[] = $key;
                    }
                }
            } else {
                // It's already an indexed array
                $property_features = $decoded;
            }
        }
    }
    
    $renovations = [];
    if (!empty($post['renovations_data'])) {
        $decoded = json_decode($post['renovations_data'], true);
        if (is_array($decoded)) {
            $renovations = $decoded;
        }
    }
    
    // Parse detached_data for Services, Exterior, Roof, Heating, Cooling
    $detached_data = [];
    $detached_services = [];
    $detached_exterior = [];
    $detached_roof = [];
    $detached_heating = [];
    $detached_cooling = [];
    if (!empty($post['detached_data'])) {
        $decoded = json_decode($post['detached_data'], true);
        if (is_array($decoded)) {
            $detached_data = $decoded;
            $detached_services = $decoded['services'] ?? [];
            $detached_exterior = $decoded['exterior'] ?? [];
            $detached_roof = $decoded['roof'] ?? [];
            $detached_heating = $decoded['heating'] ?? [];
            $detached_cooling = $decoded['cooling'] ?? [];
        }
    }
    
    // Parse semi_detached_data for Services, Exterior, Roof, Heating, Cooling
    $semi_detached_data = [];
    $semi_detached_services = [];
    $semi_detached_exterior = [];
    $semi_detached_roof = [];
    $semi_detached_heating = [];
    $semi_detached_cooling = [];
    if (!empty($post['semi_detached_data'])) {
        $decoded = json_decode($post['semi_detached_data'], true);
        if (is_array($decoded)) {
            $semi_detached_data = $decoded;
            $semi_detached_services = $decoded['services'] ?? [];
            $semi_detached_exterior = $decoded['exterior'] ?? [];
            $semi_detached_roof = $decoded['roof'] ?? [];
            $semi_detached_heating = $decoded['heating'] ?? [];
            $semi_detached_cooling = $decoded['cooling'] ?? [];
        }
    }
    
    // Parse energy equipment data
    $energy_equipment = [];
    $energy_equipment_applicable = 'no';
    // Try both column names: energy_equipment_json and energy_equipment
    $energy_json = $post['energy_equipment_json'] ?? $post['energy_equipment'] ?? null;
    if (!empty($energy_json)) {
        $json_string = $energy_json;
        $decoded = json_decode($json_string, true);
        
        if ($decoded !== null && is_array($decoded)) {
            // Check if it's the new format (object with applicable and equipment array)
            if (isset($decoded['applicable']) && isset($decoded['equipment'])) {
                $energy_equipment_applicable = $decoded['applicable'] ?? 'no';
                $energy_equipment = is_array($decoded['equipment']) ? $decoded['equipment'] : [];
            } else {
                // Old format - array of equipment
                $energy_equipment = $decoded;
                $energy_equipment_applicable = 'yes';
            }
        }
    }
    
    // Parse condo energy equipment data
    $condo_energy_equipment = null;
    $condo_energy_equipment_applicable = 'no';
    if (!empty($post['condo_energy_equipment_json'])) {
        $decoded = json_decode($post['condo_energy_equipment_json'], true);
        if (is_array($decoded)) {
            $condo_energy_equipment = $decoded;
            $condo_energy_equipment_applicable = $decoded['applicable'] ?? 'no';
        }
    }
    
    // Check ownership and admin status
    $is_owner = ($user_id && $user_id == $post['seller_id']);
    $is_admin = ($user_type === 'admin');
    
    // Check if post is under review - only owner or admin can view
    if ($post['listing_status'] === 'under_review' && !$is_owner && !$is_admin) {
        header('HTTP/1.1 404 Not Found');
        $error_message = 'This listing is currently under review';
        include 'error_page.php';
        exit;
    }
    
    // Check if post is not active (except owner or admin can view)
    if ($post['status'] !== 'active' && !$is_owner && !$is_admin) {
        header('HTTP/1.1 404 Not Found');
        $error_message = 'Property not found or no longer available';
        include 'error_page.php';
        exit;
    }
    
    // Get images (ordered by priority)
    $stmt = $pdo->prepare("
        SELECT image_path
        FROM post_images
        WHERE post_id = :post_id
        ORDER BY image_order ASC
    ");
    $stmt->execute([':post_id' => $post_id]);
    $post_images = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Organize images: main_image first, then others (no duplicates)
    $organized_images = [];
    if (!empty($post['main_image'])) {
        $organized_images[] = $post['main_image'];
    }
    foreach ($post_images as $img) {
        if ($img !== $post['main_image']) {
            $organized_images[] = $img;
        }
    }
    $post_images = array_values(array_unique($organized_images));
    
    // Check wishlist status (if logged in and not owner)
    if ($user_id && !$is_owner) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count 
            FROM wishlist 
            WHERE user_id = :user_id AND post_id = :post_id
        ");
        $stmt->execute([':user_id' => $user_id, ':post_id' => $post_id]);
        $is_wishlisted = $stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0;
    }
    
    // Get similar properties
    $address_parts = explode(',', $post['address']);
    $city = isset($address_parts[1]) ? trim($address_parts[1]) : '';
    
    $stmt = $pdo->prepare("
        SELECT 
            p.post_id,
            p.title,
            p.price,
            p.address,
            p.bedrooms,
            p.bathrooms,
            p.area,
            p.property_type,
            p.main_image
        FROM post p
        WHERE p.post_id != :post_id
          AND p.status = 'active'
          AND (p.property_type = :property_type1 OR p.address LIKE :city)
        ORDER BY 
            CASE WHEN p.property_type = :property_type2 THEN 0 ELSE 1 END,
            ABS(p.price - :price)
        LIMIT 4
    ");
    
    $stmt->execute([
        ':post_id' => $post_id,
        ':property_type1' => $post['property_type'],
        ':property_type2' => $post['property_type'],
        ':city' => "%{$city}%",
        ':price' => $post['price']
    ]);
    $similar_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Fill in missing images for similar properties
    foreach ($similar_properties as $key => $similar) {
        if (empty($similar['main_image'])) {
            $stmt = $pdo->prepare("
                SELECT image_path 
                FROM post_images 
                WHERE post_id = :post_id 
                ORDER BY image_order ASC 
                LIMIT 1
            ");
            $stmt->execute([':post_id' => $similar['post_id']]);
            $first_image = $stmt->fetchColumn();
            if ($first_image) {
                $similar_properties[$key]['main_image'] = $first_image;
            }
        }
    }
    
    // Check for existing submitted offers (if user is logged in and not owner)
    $has_submitted_offer = false;
    $submitted_offer_status = '';
    if ($user_id && !$is_owner) {
        try {
            $stmt_check_submitted = $pdo->prepare("
                SELECT offer_id, offer_status, buyer_signature
                FROM offers 
                WHERE post_id = ? AND buyer_id = ? 
                AND (
                    offer_status IN ('submitted', 'accepted', 'rejected', 'countered', 'withdrawn')
                    OR (offer_status = 'pending' AND buyer_signature IS NOT NULL)
                )
                ORDER BY created_at DESC
                LIMIT 1
            ");
            $stmt_check_submitted->execute([$post_id, $user_id]);
            $submitted_offer = $stmt_check_submitted->fetch();
            
            if ($submitted_offer) {
                $has_submitted_offer = true;
                $status_map = [
                    'submitted' => 'submitted',
                    'accepted' => 'accepted',
                    'rejected' => 'rejected',
                    'countered' => 'countered',
                    'withdrawn' => 'withdrawn',
                    'pending' => 'pending'
                ];
                $submitted_offer_status = ucfirst($status_map[$submitted_offer['offer_status']] ?? 'processed');
            }
        } catch (PDOException $e) {
            error_log("Error checking submitted offer in post.php: " . $e->getMessage());
            // Silently continue - allow access if check fails
        }
    }
    
} catch (PDOException $e) {
    error_log("Database error in post.php: " . $e->getMessage());
    $error_message = 'Database error. Please try again later.';
    include 'error_page.php';
    exit;
}

// ============================================
// 3. SEO META TAGS
// ============================================
$page_title = htmlspecialchars($post['title']) . " - $" . number_format($post['price']);
$page_description = substr(strip_tags($post['description']), 0, 155);
$page_image = !empty($post_images[0]) ? resolveImagePath($post_images[0]) : '';
$canonical_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $_SERVER['REQUEST_URI'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    
    <!-- SEO Meta Tags -->
    <meta name="description" content="<?= htmlspecialchars($page_description) ?>">
    <link rel="canonical" href="<?= htmlspecialchars($canonical_url) ?>">
    
    <!-- Open Graph -->
    <meta property="og:title" content="<?= $page_title ?>">
    <meta property="og:description" content="<?= htmlspecialchars($page_description) ?>">
    <meta property="og:image" content="<?= $page_image ?>">
    <meta property="og:type" content="website">
    
    <!-- Styles -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/index.css?v=<?= time() ?>">
    <link rel="stylesheet" href="css/view_lists.css?v=<?= time() ?>">
    <link rel="stylesheet" href="css/post_new.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php if (!$is_owner && $user_id): ?>
    <link rel="stylesheet" href="message/css/message_room.css">
    <?php endif; ?>
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" 
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" 
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    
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
            <a class="brand" href="/">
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
                <a href="#pricing">Pricing</a>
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
                <?php endif; ?>
            </div>
        </div>
    </div>

    <main class="post-page">
        <!-- Breadcrumbs -->
        <nav class="breadcrumbs" aria-label="breadcrumb">
            <div class="container">
                <a href="../index.php">Home</a>
                <span>›</span>
                <a href="view_lists.php">Listings</a>
                <span>›</span>
                <span><?= htmlspecialchars($post['property_type']) ?></span>
                <span>›</span>
                <span class="current">Listing #<?= $post_id ?></span>
            </div>
        </nav>

        <!-- Under Review Notice (Owner & Admin) -->
        <?php if ($post['listing_status'] === 'under_review' && ($is_owner || $is_admin)): ?>
        <div class="container" style="margin: 20px auto;">
            <div style="background: #fef3c7; border: 2px solid #fbbf24; border-radius: 12px; padding: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="font-size: 32px;">⏳</div>
                    <div style="flex: 1;">
                        <h3 style="margin: 0 0 8px 0; color: #92400e; font-size: 18px; font-weight: 700;">Listing Under Review</h3>
                        <?php if ($is_admin): ?>
                        <p style="margin: 0; color: #78350f; font-size: 14px; line-height: 1.5;">
                            <strong>Admin View:</strong> This listing is pending review. You can approve or reject it from the 
                            <a href="../admin/admin_panel.php?tab=pending" style="color: #1e5aff; text-decoration: underline;">Admin Panel</a>.
                        </p>
                        <?php else: ?>
                        <p style="margin: 0; color: #78350f; font-size: 14px; line-height: 1.5;">
                            Your listing is currently being reviewed by our admin team. Once approved, it will be visible to potential buyers. 
                            You'll be notified when the review is complete.
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Image Grid -->
        <section class="image-grid" role="region" aria-label="Property photos">
            <div class="container">
                <?php if (!empty($post_images)): ?>
                    <div class="grid-layout">
                        <!-- Main Image -->
                        <div class="main-image-wrapper">
                            <img src="<?= htmlspecialchars(resolveImagePath($post_images[0])) ?>" 
                                 alt="<?= htmlspecialchars($post['title']) ?>" 
                                 class="main-image"
                                 onerror="this.src='../icon/bathroom.jpg'">
                        </div>
                        
                        <!-- Secondary Images -->
                        <?php for ($i = 1; $i < min(5, count($post_images)); $i++): ?>
                            <div class="secondary-image-wrapper">
                                <img src="<?= htmlspecialchars(resolveImagePath($post_images[$i])) ?>" 
                                     alt="Image <?= $i ?>" 
                                     class="secondary-image"
                                     onerror="this.src='../icon/bathroom.jpg'">
                            </div>
                        <?php endfor; ?>
                        
                        <!-- All Photos Button (shown when 5+ images) -->
                        <?php if (count($post_images) >= 5): ?>
                            <button class="all-photos-btn" onclick="showAllPhotos()">
                                <i class="fas fa-th"></i> All photos (<?= count($post_images) ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="no-images">
                        <i class="fas fa-image"></i>
                        <p>No images available</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Header Info -->
        <section class="property-header">
            <div class="container">
                <div class="header-left">
                    <?php if (!empty($post['headline'])): ?>
                        <p class="property-headline"><?= htmlspecialchars($post['headline']) ?></p>
                    <?php endif; ?>
                    <h1 class="property-title"><?= htmlspecialchars($post['title']) ?></h1>
                    <h2 class="price">$<?= number_format($post['price']) ?></h2>
                    <p class="meta">
                        <?= ucwords(str_replace('_', ' ', htmlspecialchars($post['property_type']))) ?> • 
                        <?= htmlspecialchars($post['address']) ?>
                    </p>
                    
                </div>
                <div class="header-actions">
                    <button class="btn-outline" onclick="shareProperty()">
                        <i class="fas fa-share-alt"></i> Share
                    </button>
                    <?php if (!$is_owner && $user_id): ?>
                        <button class="btn-outline <?= $is_wishlisted ? 'wishlisted' : '' ?>" 
                                onclick="toggleWishlist(<?= $post_id ?>)" 
                                id="wishlist-btn">
                            <i class="<?= $is_wishlisted ? 'fas' : 'far' ?> fa-heart"></i> Save
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Content Grid -->
        <section class="content-grid">
            <div class="container">
                <!-- Left Column -->
                <div class="left-column">
                    <!-- Description Card -->
                    <div class="card">
                        <div class="card-header">
                            <h2>Listing Description</h2>
                        </div>
                        <div class="card-body">
                            <p><?= nl2br(htmlspecialchars($post['description'])) ?></p>
                        </div>
                    </div>

                    <!-- Building Information -->
                    <div class="card">
                        <div class="card-header">
                            <h2>Building</h2>
                        </div>
                        <div class="card-body">
                            <!-- Bedrooms & Bathrooms -->
                            <div class="info-section">
                                <h3>Bedrooms & Bathrooms</h3>
                                <div class="info-grid-2">
                                    <div class="info-item">
                                        <span class="label">Bedrooms</span>
                                        <span class="value"><?= (int)$post['bedrooms'] ?></span>
                                    </div>
                                    <div class="info-item">
                                        <span class="label">Bathrooms</span>
                                        <span class="value"><?= (int)$post['bathrooms'] ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Property Details -->
                            <div class="info-section">
                                <h3>Property Details</h3>
                                <div class="info-grid-2">
                                    <div class="info-item">
                                        <span class="label">Property Type</span>
                                        <span class="value"><?= ucwords(str_replace('_', ' ', htmlspecialchars($post['property_type']))) ?></span>
                                    </div>
                                    <div class="info-item">
                                        <span class="label">Square Footage</span>
                                        <span class="value"><?= number_format($post['area']) ?> sqft</span>
                                    </div>
                                    <div class="info-item">
                                        <span class="label">Parking Spaces</span>
                                        <span class="value"><?= (int)$post['parking'] ?></span>
                                    </div>
                                    <div class="info-item">
                                        <span class="label">Status</span>
                                        <span class="value"><?= ucfirst(htmlspecialchars($post['status'])) ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Detached Property Details (Services, Exterior, Roof, Heating, Cooling) -->
                            <?php if ($post['property_type'] === 'detached_single_family' && !empty($detached_data)): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h3 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600; color: #111827;">Additional Details</h3>
                                
                                <!-- Services -->
                                <?php if (!empty($detached_services)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Services</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $service_labels = [
                                            'water' => 'Water',
                                            'sewer' => 'Sewer',
                                            'electricity' => 'Electricity',
                                            'gas' => 'Gas',
                                            'internet' => 'Internet'
                                        ];
                                        foreach ($detached_services as $service): 
                                            // Check if it's a standard service or custom service
                                            if (isset($service_labels[$service])) {
                                                $label = $service_labels[$service];
                                            } else {
                                                // Custom service: convert from snake_case to Title Case
                                                $label = ucwords(str_replace('_', ' ', $service));
                                            }
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Exterior -->
                                <?php if (!empty($detached_exterior)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Exterior</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $exterior_labels = [
                                            'vinyl' => 'Vinyl',
                                            'stucco' => 'Stucco',
                                            'brick' => 'Brick',
                                            'wood' => 'Wood',
                                            'metal' => 'Metal'
                                        ];
                                        foreach ($detached_exterior as $exterior): 
                                            $label = $exterior_labels[$exterior] ?? ucwords(str_replace('_', ' ', $exterior));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detached_data['exterior_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($detached_data['exterior_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Roof -->
                                <?php if (!empty($detached_roof)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Roof</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $roof_labels = [
                                            'asphalt_shingles' => 'Asphalt Shingles',
                                            'metal' => 'Metal',
                                            'tile' => 'Tile',
                                            'flat_membrane' => 'Flat / Membrane'
                                        ];
                                        foreach ($detached_roof as $roof): 
                                            $label = $roof_labels[$roof] ?? ucwords(str_replace('_', ' ', $roof));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detached_data['roof_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($detached_data['roof_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Heating -->
                                <?php if (!empty($detached_heating)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Heating</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $heating_labels = [
                                            'forced_air_gas' => 'Forced Air (Gas)',
                                            'electric_baseboard' => 'Electric Baseboard',
                                            'in_floor_heating' => 'In-floor Heating',
                                            'hot_water_boiler' => 'Hot Water Boiler'
                                        ];
                                        foreach ($detached_heating as $heating): 
                                            $label = $heating_labels[$heating] ?? ucwords(str_replace('_', ' ', $heating));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detached_data['heating_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($detached_data['heating_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Cooling -->
                                <?php if (!empty($detached_cooling) && !in_array('none', $detached_cooling)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Cooling</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $cooling_labels = [
                                            'central_ac' => 'Central AC',
                                            'window_ac' => 'Window AC',
                                            'heat_pump' => 'Heat Pump',
                                            'evaporative_cooler' => 'Evaporative Cooler'
                                        ];
                                        foreach ($detached_cooling as $cooling): 
                                            if ($cooling === 'none') continue;
                                            $label = $cooling_labels[$cooling] ?? ucwords(str_replace('_', ' ', $cooling));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detached_data['cooling_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($detached_data['cooling_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php elseif (!empty($detached_cooling) && in_array('none', $detached_cooling)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Cooling</span>
                                    <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                        None
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Highlights -->
                                <?php if (!empty($property_features)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">HIGHLIGHTS</span>
                                    <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; flex-wrap: nowrap; gap: 8px; width: 100%;">
                                        <?php 
                                        $feature_labels = [
                                            'pool' => 'Pool',
                                            'garage' => 'Garage',
                                            'fireplace' => 'Fireplace',
                                            'hardwood' => 'Hardwood Floors',
                                            'hardwood_floors' => 'Hardwood Floors',
                                            'granite' => 'Granite Countertops',
                                            'stainless' => 'Stainless Steel Appliances',
                                            'central_air' => 'Central Air',
                                            'walk_in_closet' => 'Walk-in Closet',
                                            'new_roof' => 'New Roof',
                                            'energy_efficient' => 'Energy Efficient',
                                            'balcony' => 'Balcony',
                                            'gym' => 'Gym',
                                            'concierge' => 'Concierge',
                                            'security' => 'Security System',
                                            'parking' => 'Parking',
                                            'elevator' => 'Elevator',
                                            'laundry' => 'Laundry',
                                            'dishwasher' => 'Dishwasher',
                                            'microwave' => 'Microwave',
                                            'refrigerator' => 'Refrigerator',
                                            'washer_dryer' => 'Washer/Dryer',
                                            'patio' => 'Patio',
                                            'yard' => 'Yard',
                                            'deck' => 'Deck',
                                            'basement' => 'Basement',
                                            'attic' => 'Attic',
                                            'storage' => 'Storage',
                                            'workshop' => 'Workshop',
                                            'greenhouse' => 'Greenhouse',
                                            'shed' => 'Shed',
                                            'barn' => 'Barn'
                                        ];
                                        
                                        foreach ($property_features as $feature):
                                            // Normalize feature key (handle both array keys and values)
                                            $feature_key = is_string($feature) ? $feature : (string)$feature;
                                            
                                            // Always ensure underscore is removed and words are capitalized
                                            if (isset($feature_labels[$feature_key])) {
                                                $display_name = $feature_labels[$feature_key];
                                            } else {
                                                // Convert snake_case to Title Case
                                                $display_name = ucwords(str_replace('_', ' ', $feature_key));
                                            }
                                            
                                            // Final safety check: remove any remaining underscores
                                            $display_name = str_replace('_', ' ', $display_name);
                                            $display_name = ucwords($display_name);
                                        ?>
                                        <li style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: #374151; width: 100%; flex-shrink: 0;">
                                            <span style="color: #14b8a6; font-weight: 700; flex-shrink: 0;">✓</span>
                                            <span><?= htmlspecialchars($display_name) ?></span>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Semi-Detached Property Details (Services, Exterior, Roof, Heating, Cooling) -->
                            <?php if ($post['property_type'] === 'semi_detached_duplex' && !empty($semi_detached_data)): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h3 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600; color: #111827;">Additional Details</h3>
                                
                                <!-- Services -->
                                <?php if (!empty($semi_detached_services)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Services</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $service_labels = [
                                            'water' => 'Water',
                                            'sewer' => 'Sewer',
                                            'electricity' => 'Electricity',
                                            'gas' => 'Gas',
                                            'internet' => 'Internet'
                                        ];
                                        foreach ($semi_detached_services as $service): 
                                            // Check if it's a standard service or custom service
                                            if (isset($service_labels[$service])) {
                                                $label = $service_labels[$service];
                                            } else {
                                                // Custom service: convert from snake_case to Title Case
                                                $label = ucwords(str_replace('_', ' ', $service));
                                            }
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Exterior -->
                                <?php if (!empty($semi_detached_exterior)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Exterior</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $exterior_labels = [
                                            'vinyl' => 'Vinyl',
                                            'stucco' => 'Stucco',
                                            'brick' => 'Brick',
                                            'wood' => 'Wood',
                                            'metal' => 'Metal'
                                        ];
                                        foreach ($semi_detached_exterior as $exterior): 
                                            $label = $exterior_labels[$exterior] ?? ucwords(str_replace('_', ' ', $exterior));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($semi_detached_data['exterior_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($semi_detached_data['exterior_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Roof -->
                                <?php if (!empty($semi_detached_roof)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Roof</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $roof_labels = [
                                            'asphalt_shingles' => 'Asphalt Shingles',
                                            'metal' => 'Metal',
                                            'tile' => 'Tile',
                                            'flat_membrane' => 'Flat / Membrane'
                                        ];
                                        foreach ($semi_detached_roof as $roof): 
                                            $label = $roof_labels[$roof] ?? ucwords(str_replace('_', ' ', $roof));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($semi_detached_data['roof_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($semi_detached_data['roof_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Heating -->
                                <?php if (!empty($semi_detached_heating)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Heating</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $heating_labels = [
                                            'forced_air_gas' => 'Forced Air (Gas)',
                                            'electric_baseboard' => 'Electric Baseboard',
                                            'in_floor_heating' => 'In-floor Heating',
                                            'hot_water_boiler' => 'Hot Water Boiler'
                                        ];
                                        foreach ($semi_detached_heating as $heating): 
                                            $label = $heating_labels[$heating] ?? ucwords(str_replace('_', ' ', $heating));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($semi_detached_data['heating_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($semi_detached_data['heating_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Cooling -->
                                <?php if (!empty($semi_detached_cooling) && !in_array('none', $semi_detached_cooling)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Cooling</span>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php 
                                        $cooling_labels = [
                                            'central_ac' => 'Central AC',
                                            'window_ac' => 'Window AC',
                                            'heat_pump' => 'Heat Pump',
                                            'evaporative_cooler' => 'Evaporative Cooler'
                                        ];
                                        foreach ($semi_detached_cooling as $cooling): 
                                            if ($cooling === 'none') continue;
                                            $label = $cooling_labels[$cooling] ?? ucwords(str_replace('_', ' ', $cooling));
                                        ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($semi_detached_data['cooling_other'])): ?>
                                            <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                                <?= htmlspecialchars($semi_detached_data['cooling_other']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php elseif (!empty($semi_detached_cooling) && in_array('none', $semi_detached_cooling)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">Cooling</span>
                                    <span style="display: inline-block; padding: 6px 12px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; color: #374151;">
                                        None
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Highlights -->
                                <?php if (!empty($property_features)): ?>
                                <div style="margin-bottom: 16px;">
                                    <span class="label" style="display: block; margin-bottom: 8px; font-weight: 500; color: #374151;">HIGHLIGHTS</span>
                                    <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; flex-wrap: nowrap; gap: 8px; width: 100%;">
                                        <?php 
                                        $feature_labels = [
                                            'pool' => 'Pool',
                                            'garage' => 'Garage',
                                            'fireplace' => 'Fireplace',
                                            'hardwood' => 'Hardwood Floors',
                                            'hardwood_floors' => 'Hardwood Floors',
                                            'granite' => 'Granite Countertops',
                                            'stainless' => 'Stainless Steel Appliances',
                                            'central_air' => 'Central Air',
                                            'walk_in_closet' => 'Walk-in Closet',
                                            'new_roof' => 'New Roof',
                                            'energy_efficient' => 'Energy Efficient',
                                            'balcony' => 'Balcony',
                                            'gym' => 'Gym',
                                            'concierge' => 'Concierge',
                                            'security' => 'Security System',
                                            'parking' => 'Parking',
                                            'elevator' => 'Elevator',
                                            'laundry' => 'Laundry',
                                            'dishwasher' => 'Dishwasher',
                                            'microwave' => 'Microwave',
                                            'refrigerator' => 'Refrigerator',
                                            'washer_dryer' => 'Washer/Dryer',
                                            'patio' => 'Patio',
                                            'yard' => 'Yard',
                                            'deck' => 'Deck',
                                            'basement' => 'Basement',
                                            'attic' => 'Attic',
                                            'storage' => 'Storage',
                                            'workshop' => 'Workshop',
                                            'greenhouse' => 'Greenhouse',
                                            'shed' => 'Shed',
                                            'barn' => 'Barn'
                                        ];
                                        
                                        foreach ($property_features as $feature):
                                            // Normalize feature key (handle both array keys and values)
                                            $feature_key = is_string($feature) ? $feature : (string)$feature;
                                            
                                            // Always ensure underscore is removed and words are capitalized
                                            if (isset($feature_labels[$feature_key])) {
                                                $display_name = $feature_labels[$feature_key];
                                            } else {
                                                // Convert snake_case to Title Case
                                                $display_name = ucwords(str_replace('_', ' ', $feature_key));
                                            }
                                            
                                            // Final safety check: remove any remaining underscores
                                            $display_name = str_replace('_', ' ', $display_name);
                                            $display_name = ucwords($display_name);
                                        ?>
                                        <li style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: #374151; width: 100%; flex-shrink: 0;">
                                            <span style="color: #14b8a6; font-weight: 700; flex-shrink: 0;">✓</span>
                                            <span><?= htmlspecialchars($display_name) ?></span>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Property Features -->
                    <?php if (!empty($property_features)): ?>
                    <div class="card">
                        <div class="card-header">
                            <h2>Property Features</h2>
                        </div>
                        <div class="card-body">
                            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                <?php 
                                // Map feature keys to display names
                                $feature_labels = [
                                    'pool' => 'Pool',
                                    'garage' => 'Garage',
                                    'fireplace' => 'Fireplace',
                                    'hardwood' => 'Hardwood Floors',
                                    'hardwood_floors' => 'Hardwood Floors',
                                    'granite' => 'Granite Countertops',
                                    'stainless' => 'Stainless Steel Appliances',
                                    'central_air' => 'Central Air',
                                    'walk_in_closet' => 'Walk-in Closet',
                                    'new_roof' => 'New Roof',
                                    'energy_efficient' => 'Energy Efficient',
                                    'balcony' => 'Balcony',
                                    'gym' => 'Gym',
                                    'concierge' => 'Concierge',
                                    'security' => 'Security System',
                                    'parking' => 'Parking',
                                    'elevator' => 'Elevator',
                                    'laundry' => 'Laundry',
                                    'dishwasher' => 'Dishwasher',
                                    'microwave' => 'Microwave',
                                    'refrigerator' => 'Refrigerator',
                                    'washer_dryer' => 'Washer/Dryer',
                                    'patio' => 'Patio',
                                    'yard' => 'Yard',
                                    'deck' => 'Deck',
                                    'basement' => 'Basement',
                                    'attic' => 'Attic',
                                    'storage' => 'Storage',
                                    'workshop' => 'Workshop',
                                    'greenhouse' => 'Greenhouse',
                                    'shed' => 'Shed',
                                    'barn' => 'Barn'
                                ];
                                
                                foreach ($property_features as $feature):
                                    // Normalize feature key (handle both array keys and values)
                                    $feature_key = is_string($feature) ? $feature : (string)$feature;
                                    
                                    // Always ensure underscore is removed and words are capitalized
                                    if (isset($feature_labels[$feature_key])) {
                                        $display_name = $feature_labels[$feature_key];
                                    } else {
                                        // Convert snake_case to Title Case
                                        $display_name = ucwords(str_replace('_', ' ', $feature_key));
                                    }
                                    
                                    // Final safety check: remove any remaining underscores
                                    $display_name = str_replace('_', ' ', $display_name);
                                    $display_name = ucwords($display_name);
                                ?>
                                <span style="display: inline-flex; align-items: center; padding: 8px 12px; background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 14px; font-weight: 500; color: #374151;">
                                    <?= htmlspecialchars($display_name) ?>
                                </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Renovations / Upgrades -->
                    <?php if (!empty($renovations)): ?>
                    <div class="card">
                        <div class="card-header">
                            <h2>Renovations / Upgrades</h2>
                        </div>
                        <div class="card-body">
                            <?php 
                            $renovation_labels = [
                                'kitchen_remodel' => 'Kitchen Remodel',
                                'bathroom_remodel' => 'Bathroom Remodel',
                                'flooring_upgrade' => 'Flooring Upgrade',
                                'windows_doors' => 'Windows/Doors',
                                'roof' => 'Roof',
                                'exterior_siding' => 'Exterior Siding'
                            ];
                            
                            // Process each renovation type
                            $renovation_types = [
                                'kitchen_remodel' => [
                                    'label' => 'Kitchen Remodel',
                                    'year_key' => 'kitchen_year',
                                    'details_key' => 'kitchen_changes',
                                    'details_label' => 'Major Changes (Counters/Cabinets/Appliances)'
                                ],
                                'bathroom_remodel' => [
                                    'label' => 'Bathroom Remodel',
                                    'year_key' => 'bathroom_year',
                                    'details_key' => null,
                                    'details_label' => null
                                ],
                                'flooring_upgrade' => [
                                    'label' => 'Flooring Upgrade',
                                    'year_key' => 'flooring_year',
                                    'details_key' => 'flooring_material',
                                    'details_label' => 'Material'
                                ],
                                'windows_doors' => [
                                    'label' => 'Windows/Doors',
                                    'year_key' => 'windows_year',
                                    'details_key' => 'windows_glass',
                                    'details_label' => 'Glass Spec (Double/Triple Pane)'
                                ],
                                'roof' => [
                                    'label' => 'Roof',
                                    'year_key' => 'roof_year',
                                    'details_key' => null,
                                    'details_label' => null
                                ],
                                'exterior_siding' => [
                                    'label' => 'Exterior Siding',
                                    'year_key' => 'siding_year',
                                    'details_key' => null,
                                    'details_label' => null
                                ]
                            ];
                            
                            foreach ($renovation_types as $type_key => $type_info): 
                                // Check if this renovation type is selected
                                if (isset($renovations[$type_key]) && $renovations[$type_key] === true):
                                    $display_name = $type_info['label'];
                                    
                                    // Get year
                                    $year = isset($renovations[$type_info['year_key']]) && !empty($renovations[$type_info['year_key']]) 
                                        ? $renovations[$type_info['year_key']] 
                                        : null;
                                    
                                    // Get details (changes, material, glass, etc.)
                                    $details = null;
                                    $details_label = null;
                                    if ($type_info['details_key'] && isset($renovations[$type_info['details_key']]) && !empty($renovations[$type_info['details_key']])) {
                                        $details = $renovations[$type_info['details_key']];
                                        $details_label = $type_info['details_label'];
                                        
                                        // Format glass spec
                                        if ($type_key === 'windows_doors' && $details === 'double') {
                                            $details = 'Double Pane';
                                        } elseif ($type_key === 'windows_doors' && $details === 'triple') {
                                            $details = 'Triple Pane';
                                        }
                                    }
                                    
                                    // Only show if at least one field has data
                                    if ($year || $details):
                            ?>
                            <div style="margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #e5e7eb;">
                                <h3 style="margin: 0 0 12px 0; font-size: 16px; font-weight: 600; color: #111827;">
                                    <?= htmlspecialchars($display_name) ?>
                                </h3>
                                <?php if ($year): ?>
                                <p style="margin: 4px 0; font-size: 14px; color: #6b7280;">
                                    <strong>Year:</strong> <?= htmlspecialchars($year) ?>
                                </p>
                                <?php endif; ?>
                                <?php if ($details && $details_label): ?>
                                <p style="margin: 4px 0; font-size: 14px; color: #374151;">
                                    <strong><?= htmlspecialchars($details_label) ?>:</strong> <?= htmlspecialchars($details) ?>
                                </p>
                                <?php endif; ?>
                            </div>
                            <?php 
                                    endif;
                                endif;
                            endforeach; 
                            ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Energy & Equipment -->
                    <?php 
                    // Show Energy & Equipment section if applicable is 'yes' and we have equipment
                    $has_energy_equipment = false;
                    $valid_equipment = [];
                    
                    // Check if we have energy equipment data
                    // More lenient check - show if applicable is 'yes' and we have any equipment array
                    if ($energy_equipment_applicable === 'yes' && is_array($energy_equipment) && count($energy_equipment) > 0) {
                        // Filter out completely empty equipment items
                        foreach ($energy_equipment as $eq) {
                            if (is_array($eq)) {
                                // Consider equipment valid if it has at least one meaningful field
                                // Check all possible fields
                                $has_valid_data = false;
                                
                                // Check type (including other_type)
                                if (isset($eq['type']) && trim($eq['type']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['other_type']) && trim($eq['other_type']) !== '') {
                                    $has_valid_data = true;
                                }
                                
                                // Check other fields (use OR, not elseif)
                                if (isset($eq['model_capacity']) && trim($eq['model_capacity']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['installed_year']) && trim($eq['installed_year']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['installer']) && trim($eq['installer']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['memo']) && trim($eq['memo']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['ownership']) && trim($eq['ownership']) !== '') {
                                    $has_valid_data = true;
                                }
                                if (isset($eq['monitoring_transfer']) && $eq['monitoring_transfer']) {
                                    $has_valid_data = true;
                                }
                                
                                if ($has_valid_data) {
                                    $valid_equipment[] = $eq;
                                }
                            }
                        }
                        
                        if (count($valid_equipment) > 0) {
                            $has_energy_equipment = true;
                            $energy_equipment = $valid_equipment; // Use filtered array
                        }
                    }
                    ?>
                    <?php if ($has_energy_equipment): ?>
                    <div class="card">
                        <div class="card-header">
                            <h2>Energy & Equipment</h2>
                        </div>
                        <div class="card-body">
                            <?php 
                            $equipment_type_labels = [
                                'solar_pv' => 'Solar PV',
                                'battery' => 'Battery',
                                'heat_pump' => 'Heat Pump',
                                'ev_charger' => 'EV Charger',
                                'boiler' => 'Boiler',
                                'ac' => 'AC',
                                'water_heater' => 'Water Heater',
                                'other' => 'Other'
                            ];
                            
                            $ownership_labels = [
                                'owned' => 'Owned',
                                'financed' => 'Financed',
                                'lease_ppa' => 'Lease/PPA'
                            ];
                            
                            foreach ($energy_equipment as $index => $equipment): 
                                if (!is_array($equipment)) {
                                    continue; // Skip invalid equipment
                                }
                                
                                // Skip only if ALL key fields are completely empty (more lenient check)
                                $has_any_data = false;
                                if (!empty($equipment['type']) || !empty($equipment['other_type']) ||
                                    !empty($equipment['model_capacity']) || 
                                    !empty($equipment['installed_year']) ||
                                    !empty($equipment['installer']) ||
                                    !empty($equipment['memo']) ||
                                    !empty($equipment['ownership']) ||
                                    (isset($equipment['monitoring_transfer']) && $equipment['monitoring_transfer'])) {
                                    $has_any_data = true;
                                }
                                
                                if (!$has_any_data) {
                                    continue; // Skip completely empty equipment
                                }
                                
                                $equipment_type = $equipment['type'] ?? '';
                                $type_label = isset($equipment_type_labels[$equipment_type]) 
                                    ? $equipment_type_labels[$equipment_type] 
                                    : ($equipment['other_type'] ?? ucwords(str_replace('_', ' ', $equipment_type)));
                                
                                $ownership = $equipment['ownership'] ?? 'owned';
                                $ownership_label = isset($ownership_labels[$ownership]) 
                                    ? $ownership_labels[$ownership] 
                                    : 'Owned';
                            ?>
                            <div style="margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid #e5e7eb;">
                                <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 600; color: #111827;">
                                    <?= htmlspecialchars($type_label) ?>
                                </h3>
                                
                                <div style="display: flex; flex-direction: column; gap: 10px;">
                                    <?php if (!empty($equipment['type']) || !empty($equipment['other_type'])): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Equipment Type:</span>
                                        <span style="font-size: 14px; color: #374151;"><?= htmlspecialchars($type_label) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($equipment['installed_year'])): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Installation Year:</span>
                                        <span style="font-size: 14px; color: #374151;"><?= htmlspecialchars($equipment['installed_year']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($equipment['model_capacity'])): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Capacity/Model:</span>
                                        <span style="font-size: 14px; color: #374151;"><?= htmlspecialchars($equipment['model_capacity']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($equipment['installer'])): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Installer:</span>
                                        <span style="font-size: 14px; color: #374151;"><?= htmlspecialchars($equipment['installer']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($ownership)): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Ownership Type:</span>
                                        <span style="font-size: 14px; color: #374151;"><?= htmlspecialchars($ownership_label) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($equipment['monitoring_transfer']) && $equipment['monitoring_transfer']): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Monitoring Account Transfer:</span>
                                        <span style="font-size: 14px; color: #374151;">Yes</span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($equipment['memo'])): ?>
                                    <div style="display: flex; align-items: start;">
                                        <span style="min-width: 180px; font-size: 14px; font-weight: 600; color: #6b7280;">Memo:</span>
                                        <span style="font-size: 14px; color: #374151; flex: 1;"><?= nl2br(htmlspecialchars($equipment['memo'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Property Summary -->
                    <div class="card">
                        <div class="card-header">
                            <h2>Property Summary</h2>
                        </div>
                        <div class="card-body">
                            <div class="info-grid-2">
                                <div class="info-item">
                                    <span class="label">🏠 Property Type</span>
                                    <span class="value"><?= ucwords(str_replace('_', ' ', htmlspecialchars($post['property_type']))) ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="label">🛏 Bedrooms</span>
                                    <span class="value"><?= (int)$post['bedrooms'] ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="label">🛁 Bathrooms</span>
                                    <span class="value"><?= (int)$post['bathrooms'] ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="label">📐 Square Footage</span>
                                    <span class="value"><?= number_format($post['area']) ?> sqft</span>
                                </div>
                                <div class="info-item">
                                    <span class="label">🚗 Parking</span>
                                    <span class="value"><?= (int)$post['parking'] ?> spaces</span>
                                </div>
                                <div class="info-item">
                                    <span class="label">📍 Address</span>
                                    <span class="value"><?= htmlspecialchars($post['address']) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Map -->
                    <?php if (!empty($post['latitude']) && !empty($post['longitude'])): ?>
                    <div class="card">
                        <div class="card-header">
                            <h2>Location</h2>
                        </div>
                        <div class="card-body">
                            <div id="property-map" class="property-map"></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column (Sidebar) -->
                <div class="right-column">
                    <!-- Seller Profile -->
                    <div class="card">
                        <div class="card-header seller-header">
                            <div class="seller-avatar">
                                <?php if (!empty($post['seller_profile_image'])): ?>
                                    <img src="<?= htmlspecialchars($post['seller_profile_image']) ?>" alt="<?= htmlspecialchars($post['user_name']) ?>">
                                <?php else: ?>
                                    <?= strtoupper(substr($post['user_name'], 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="seller-info">
                                <h3><?= htmlspecialchars($post['user_name']) ?></h3>
                                <span class="verified">✔ Verified</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if ($is_owner): ?>
                                <a href="../seller_panel/edit_post.php?post_id=<?= $post_id ?>" class="btn-primary">
                                    <i class="fas fa-edit"></i> Edit Listing
                                </a>
                            <?php else: ?>
                                <a href="offer/make_offer.php?post_id=<?= $post_id ?>" class="btn-primary start-offer-link" style="margin-bottom: 10px;">
                                    <i class="fas fa-hand-holding-usd"></i> Start Offer
                                </a>
                                <button class="btn-primary" onclick="requestViewing()">
                                    <i class="fas fa-calendar"></i> Request Viewing
                                </button>
                                <button class="btn-outline mt-2">
                                    <i class="fas fa-phone"></i> Call
                                </button>
                                <a href="message/message_room.php?post_id=<?= $post_id ?>" class="btn-outline mt-2">
                                    <i class="fas fa-envelope"></i> Send Message
                                </a>
                                <a href="report_post.php?post_id=<?= $post_id ?>" class="btn-outline mt-2" style="color: #dc2626; border-color: #dc2626;">
                                    <i class="fas fa-flag"></i> Report Post
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Mortgage Calculator -->
                    <div class="card">
                        <div class="card-header">
                            <h2>Mortgage Calculator (CAD)</h2>
                        </div>
                        <div class="card-body">
                            <div class="calculator">
                                <div class="calc-input">
                                    <label>Home Price</label>
                                    <input type="number" id="homePrice" value="<?= $post['price'] ?>" class="calc-field">
                                </div>
                                <div class="calc-input">
                                    <label>Down Payment</label>
                                    <input type="number" id="downPayment" value="<?= floor($post['price'] * 0.20) ?>" class="calc-field">
                                </div>
                                <div class="calc-input">
                                    <label>Interest Rate (%)</label>
                                    <input type="number" id="interestRate" value="4.79" step="0.01" class="calc-field">
                                </div>
                                <div class="calc-input">
                                    <label>Amortization (years)</label>
                                    <input type="number" id="amortYears" value="25" class="calc-field">
                                </div>

                                <div class="calc-divider"></div>

                                <div class="calc-checkbox">
                                    <input type="checkbox" id="includeTax" checked>
                                    <label for="includeTax">Include Property Tax</label>
                                </div>
                                <div class="calc-input" id="taxInput">
                                    <label>Property Tax (annual)</label>
                                    <input type="number" id="taxAnnual" value="2737" class="calc-field">
                                </div>

                                <div class="calc-checkbox">
                                    <input type="checkbox" id="includeInsurance" checked>
                                    <label for="includeInsurance">Include Insurance</label>
                                </div>
                                <div class="calc-input" id="insInput">
                                    <label>Insurance (annual)</label>
                                    <input type="number" id="insAnnual" value="1200" class="calc-field">
                                </div>

                                <div class="calc-checkbox">
                                    <input type="checkbox" id="includeHoa">
                                    <label for="includeHoa">Include HOA</label>
                                </div>
                                <div class="calc-input" id="hoaInput" style="display:none;">
                                    <label>HOA (monthly)</label>
                                    <input type="number" id="hoaMonthly" value="0" class="calc-field">
                                </div>

                                <div class="calc-divider"></div>

                                <div class="calc-results">
                                    <div class="result-row">
                                        <span>Loan Principal</span>
                                        <strong id="loanPrincipal">$0</strong>
                                    </div>
                                    <div class="result-row">
                                        <span>Mortgage (monthly)</span>
                                        <strong id="mortgageMonthly">$0</strong>
                                    </div>
                                    <div class="result-row">
                                        <span>Taxes/Ins/HOA (monthly)</span>
                                        <strong id="extrasMonthly">$0</strong>
                                    </div>
                                    <div class="result-row total">
                                        <span>Total Monthly</span>
                                        <strong id="totalMonthly">$0</strong>
                                    </div>
                                </div>

                                <p class="calc-disclaimer">
                                    Estimates only. Excludes utilities and one-time closing costs.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Similar Properties -->
        <?php if (!empty($similar_properties)): ?>
        <section class="similar-section">
            <div class="container">
                <h2>Similar Properties</h2>
                <div class="similar-grid">
                    <?php foreach ($similar_properties as $similar): ?>
                        <a href="post.php?post_id=<?= $similar['post_id'] ?>" class="similar-card">
                            <div class="similar-image">
                                <?php if (!empty($similar['main_image'])): ?>
                                    <img src="<?= htmlspecialchars(resolveImagePath($similar['main_image'])) ?>" 
                                         alt="<?= htmlspecialchars($similar['title']) ?>"
                                         loading="lazy"
                                         onerror="this.parentElement.innerHTML='<div class=\'placeholder\'><i class=\'fas fa-image\'></i></div>'">
                                <?php else: ?>
                                    <div class="placeholder"><i class="fas fa-image"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="similar-content">
                                <div class="similar-price">$<?= number_format($similar['price']) ?></div>
                                <div class="similar-details">
                                    <?= $similar['bedrooms'] ?> bd • 
                                    <?= $similar['bathrooms'] ?> ba • 
                                    <?= number_format($similar['area']) ?> sqft
                                </div>
                                <div class="similar-address"><?= htmlspecialchars($similar['address']) ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <!-- Photo Gallery Modal -->
    <div id="photoGalleryModal" class="gallery-modal">
        <div class="gallery-modal-content">
            <button class="gallery-close" onclick="closeGallery()">&times;</button>
            
            <div class="gallery-container">
                <!-- Left: Photo Grid -->
                <div class="gallery-photos">
                    <h2 class="gallery-title">All Photos (<?= count($post_images) ?>)</h2>
                    <div class="gallery-grid">
                        <?php foreach ($post_images as $index => $img): ?>
                            <div class="gallery-photo-item" onclick="openLightbox(<?= $index ?>)">
                                <img src="<?= htmlspecialchars(resolveImagePath($img)) ?>" 
                                     alt="Property image <?= $index + 1 ?>"
                                     onerror="this.src='../icon/bathroom.jpg'">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Right: Seller Profile -->
                <div class="gallery-sidebar">
                    <div class="card">
                        <div class="card-header seller-header">
                            <div class="seller-avatar">
                                <?php if (!empty($post['seller_profile_image'])): ?>
                                    <img src="<?= htmlspecialchars($post['seller_profile_image']) ?>" alt="<?= htmlspecialchars($post['user_name']) ?>">
                                <?php else: ?>
                                    <?= strtoupper(substr($post['user_name'], 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="seller-info">
                                <h3><?= htmlspecialchars($post['user_name']) ?></h3>
                                <span class="verified">✔ Verified</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if ($is_owner): ?>
                                <a href="../seller_panel/edit_post.php?post_id=<?= $post_id ?>" class="btn-primary">
                                    <i class="fas fa-edit"></i> Edit Listing
                                </a>
                            <?php else: ?>
                                <a href="offer/make_offer.php?post_id=<?= $post_id ?>" class="btn-primary start-offer-link" style="margin-bottom: 10px;">
                                    <i class="fas fa-hand-holding-usd"></i> Start Offer
                                </a>
                                <button class="btn-primary" onclick="requestViewing()">
                                    <i class="fas fa-calendar"></i> Request Viewing
                                </button>
                                <button class="btn-outline mt-2">
                                    <i class="fas fa-phone"></i> Call
                                </button>
                                <a href="message/message_room.php?post_id=<?= $post_id ?>" class="btn-outline mt-2">
                                    <i class="fas fa-envelope"></i> Send Message
                                </a>
                                <a href="report_post.php?post_id=<?= $post_id ?>" class="btn-outline mt-2" style="color: #dc2626; border-color: #dc2626;">
                                    <i class="fas fa-flag"></i> Report Post
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Property Summary in Gallery -->
                    <div class="card">
                        <div class="card-header">
                            <h2><?= htmlspecialchars($post['title']) ?></h2>
                        </div>
                        <div class="card-body">
                            <div class="gallery-price">$<?= number_format($post['price']) ?></div>
                            <div class="gallery-meta">
                                <div class="meta-item">
                                    <i class="fas fa-bed"></i> <?= (int)$post['bedrooms'] ?> beds
                                </div>
                                <div class="meta-item">
                                    <i class="fas fa-bath"></i> <?= (int)$post['bathrooms'] ?> baths
                                </div>
                                <div class="meta-item">
                                    <i class="fas fa-ruler-combined"></i> <?= number_format($post['area']) ?> sqft
                                </div>
                                <div class="meta-item">
                                    <i class="fas fa-car"></i> <?= (int)$post['parking'] ?> parking
                                </div>
                            </div>
                            <div class="gallery-address">
                                <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($post['address']) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Image Lightbox -->
    <div id="imageLightbox" class="lightbox">
        <button class="lightbox-close" onclick="closeLightbox()">&times;</button>
        <button class="lightbox-prev" onclick="prevImage()"><i class="fas fa-chevron-left"></i></button>
        <button class="lightbox-next" onclick="nextImage()"><i class="fas fa-chevron-right"></i></button>
        <img id="lightboxImage" src="" alt="Property image">
        <div class="lightbox-counter">
            <span id="lightboxCounter"></span>
        </div>
    </div>

    <script>
        // Set global variables for the JavaScript file
        window.postId = <?= $post_id ?>;
        window.postTitle = <?= json_encode($post['title']) ?>;
        window.postPrice = '$<?= number_format($post['price']) ?> - <?= addslashes($post['title']) ?>';
        window.postImages = <?= json_encode(array_map('resolveImagePath', $post_images)) ?>;
        <?php if (!empty($post['latitude']) && !empty($post['longitude'])): ?>
        window.postLatitude = <?= $post['latitude'] ?>;
        window.postLongitude = <?= $post['longitude'] ?>;
        window.postAddress = <?= json_encode($post['address']) ?>;
        <?php endif; ?>
    </script>
    <?php if (!empty($post['latitude']) && !empty($post['longitude'])): ?>
    <script>
        // Leaflet 지도 초기화
        document.addEventListener('DOMContentLoaded', function() {
            const mapEl = document.getElementById('property-map');
            if (mapEl && window.postLatitude && window.postLongitude) {
                try {
                    // 지도 초기화
                    const map = L.map('property-map', {
                        center: [window.postLatitude, window.postLongitude],
                        zoom: 15,
                        zoomControl: true,
                        scrollWheelZoom: false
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

                    // 파란색 핀 마커 생성
                    const customIcon = L.divIcon({
                        className: 'custom-marker-pin-blue',
                        html: `<div class="marker-pin-wrapper-blue">
                            <div class="marker-pin-blue">
                                <div class="pin-head-blue">
                                    <div class="pin-icon-blue">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="white">
                                            <path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/>
                                        </svg>
                                    </div>
                                </div>
                                <div class="pin-point-blue"></div>
                            </div>
                        </div>`,
                        iconSize: [60, 60],
                        iconAnchor: [30, 60],
                        popupAnchor: [0, -60]
                    });

                    // 마커 추가
                    const marker = L.marker([window.postLatitude, window.postLongitude], {
                        icon: customIcon
                    }).addTo(map);

                    // 팝업 내용
                    const popupContent = `
                        <div class="map-popup-content-detail">
                            <div class="popup-title-detail">${window.postTitle || 'Property'}</div>
                            <div class="popup-address-detail">${window.postAddress || ''}</div>
                        </div>
                    `;
                    
                    marker.bindPopup(popupContent);

                    console.log('Leaflet 지도 초기화 완료');
                } catch (error) {
                    console.error('지도 초기화 오류:', error);
                    mapEl.innerHTML = '<div style="padding: 40px; text-align: center; color: #666;">지도를 불러올 수 없습니다.</div>';
                }
            }
        });
    </script>
    <?php endif; ?>
    
    <?php if (!$is_owner && $user_id): ?>
    <!-- Schedule Modal for Request Viewing -->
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
    
    <!-- Load message_room.js functions BEFORE post.js -->
    <script>
        // Set global variables BEFORE loading message_room.js
        window.postId = <?= $post_id ?>;
        window.userId = <?= $user_id ?>;
        window.userName = <?= json_encode($username) ?>;
        window.sellerId = <?= $post['seller_id'] ?>;
        window.sellerName = <?= json_encode($post['seller_name']) ?>;
        window.conversationId = null; // Will be created when redirecting to message room
        window.isSeller = false; // Buyer is requesting viewing
        
        // Override submitShowingRequest to redirect to message room after successful booking
        window.redirectToMessageRoomAfterBooking = true;
        
        // Function to initialize after message_room.js loads
        window.initPostPageAfterMessageRoom = function() {
            console.log('✅ message_room.js loaded, initializing post.php handlers...');
            
            // Wait a bit to ensure all functions are available
            setTimeout(function() {
                // Override submitShowingRequest to redirect to message room after successful booking
                if (typeof submitShowingRequest === 'function') {
                    const originalSubmitShowingRequest = submitShowingRequest;
                    
                    // Override submitShowingRequest to redirect after success
                    window.submitShowingRequest = async function() {
                        try {
                            // Call original function
                            await originalSubmitShowingRequest();
                            
                            // Only redirect if booking was successful (no duplicate error)
                            // Check if duplicate booking was detected
                            if (window.redirectToMessageRoomAfterBooking && window.postId && !window.duplicateBookingDetected) {
                                // Small delay to let any alerts show
                                setTimeout(() => {
                                    // Only redirect if no duplicate booking was detected
                                    if (!window.duplicateBookingDetected && window.location.pathname.includes('post.php')) {
                                        const buyerMessageTextarea = document.getElementById('buyerMessage');
                                        const message = buyerMessageTextarea ? buyerMessageTextarea.value : '';
                                        const params = new URLSearchParams({
                                            post_id: window.postId,
                                            auto_schedule: '1',
                                            slot: window.selectedSlotValue || selectedSlotValue || '',
                                            message: message
                                        });
                                        
                                        // Redirect to message room only if booking was successful
                                        window.location.href = 'message/message_room.php?' + params.toString();
                                    }
                                }, 500);
                            }
                        } catch (error) {
                            // If duplicate booking error, don't redirect - just return
                            if (error.message && (error.message.includes('이미 예약') || error.message.includes('already have a showing'))) {
                                console.log('❌ Duplicate booking detected, not redirecting');
                                return;
                            }
                            console.error('Error in submitShowingRequest override:', error);
                            // Don't redirect on error
                        }
                    };
                    console.log('✅ submitShowingRequest override set');
                } else {
                    console.warn('⚠️ submitShowingRequest function not found');
                }
                
                // Override requestViewing to call openBuyerSchedule
                if (typeof openBuyerSchedule === 'function') {
                    // Override requestViewing function
                    window.requestViewing = function() {
                        console.log('🔘 Request Viewing called from post.php');
                        console.log('  Calling openBuyerSchedule...');
                        try {
                            openBuyerSchedule();
                        } catch (error) {
                            console.error('❌ Error in openBuyerSchedule:', error);
                            console.error('Error stack:', error.stack);
                            alert('Error opening schedule modal: ' + error.message);
                            // Fallback: redirect to message room
                            window.location.href = 'message/message_room.php?post_id=' + window.postId;
                        }
                    };
                    console.log('✅ requestViewing override set to call openBuyerSchedule');
                } else {
                    console.error('❌ openBuyerSchedule function not found after message_room.js load');
                    console.error('Available functions:', Object.keys(window).filter(k => typeof window[k] === 'function' && k.includes('Schedule')));
                }
            }, 100); // Small delay to ensure everything is ready
        };
    </script>
    <script src="message/js/message_room.js" onload="initPostPageAfterMessageRoom()"></script>
    <script>
        // Also try on DOMContentLoaded as backup
        document.addEventListener('DOMContentLoaded', function() {
            // Check if message_room.js functions are available
            if (typeof openBuyerSchedule === 'function') {
                console.log('✅ openBuyerSchedule available on DOMContentLoaded');
                // Ensure requestViewing is set
                if (typeof requestViewing === 'function' && requestViewing.toString().includes('openBuyerSchedule')) {
                    console.log('✅ requestViewing already set correctly');
                } else {
                    console.log('⚠️ Setting requestViewing override on DOMContentLoaded');
                    window.requestViewing = function() {
                        console.log('🔘 Request Viewing called (DOMContentLoaded handler)');
                        if (typeof openBuyerSchedule === 'function') {
                            openBuyerSchedule();
                        } else {
                            window.location.href = 'message/message_room.php?post_id=' + window.postId;
                        }
                    };
                }
            }
        });
    </script>
    <script src="js/post.js"></script>
    <?php endif; ?>
</body>
</html>
