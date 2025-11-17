<?php
/**
 * Offer Document View - Traditional Legal Document Style
 * 제출된 오퍼를 전통적인 법률 문서 형태로 표시
 */

require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

// Get user info
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

// Check if user is logged in
if (!$user_id) {
    header('Location: ../login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Get unread message count
$unread_count = 0;
if ($user_id) {
    try {
        $pdo_temp = getDBConnection();
        $stmt = $pdo_temp->prepare("
            SELECT COUNT(*) as unread_count
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.conversation_id
            WHERE (c.buyer_id = ? OR c.seller_id = ?) 
            AND m.sender_id != ? 
            AND m.is_read = 0
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $unread_count = $stmt->fetch()['unread_count'];
    } catch (PDOException $e) {
        $unread_count = 0;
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

// Get offer_id
$offer_id = isset($_GET['offer_id']) ? intval($_GET['offer_id']) : 0;

if ($offer_id <= 0) {
    header('Location: offers.php');
    exit;
}

// Get offer details
try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT o.*, 
               o.buyer_signature,
               o.buyer_signed_at,
               o.buyer_signed_location,
               o.buyer_initials_text,
               o.buyer_full_name,
               o.seller_signature,
               o.seller_signed_at,
               o.seller_phone,
               o.seller_email as offer_seller_email,
               o.seller_address,
               o.seller_lawyer_name,
               o.seller_lawyer_firm,
               o.seller_lawyer_phone,
               o.seller_lawyer_email,
               o.seller_lawyer_address,
               o.lawyer_id as seller_lawyer_id,
               o.buyer_lawyer_id,
               p.title as property_title, p.address as property_address, p.price as listing_price,
               p.state as property_state, p.city as property_city, p.postal_code,
               p.unit_number, p.house_number, p.street_name, p.street_type,
               p.unattached_goods, p.attached_goods_exceptions,
               buyer.user_name as buyer_username, 
               buyer.first_name as buyer_first_name,
               buyer.middle_name as buyer_middle_name,
               buyer.last_name as buyer_last_name,
               buyer.email as buyer_email,
               buyer.phone as buyer_phone_from_user,
               seller.user_name as seller_username,
               seller.first_name as seller_first_name,
               seller.middle_name as seller_middle_name,
               seller.last_name as seller_last_name,
               seller.email as seller_email,
               seller.phone as seller_phone_from_user,
               sl.full_name as seller_lawyer_full_name,
               sl.law_firm_name as seller_lawyer_firm_from_lawyer,
               sl.email as seller_lawyer_email_from_lawyer,
               sl.province as seller_lawyer_province,
               bl.full_name as buyer_lawyer_full_name,
               bl.law_firm_name as buyer_lawyer_firm_from_lawyer,
               bl.email as buyer_lawyer_email_from_lawyer
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        JOIN user buyer ON o.buyer_id = buyer.user_id
        JOIN user seller ON o.seller_id = seller.user_id
        LEFT JOIN lawyer sl ON o.lawyer_id = sl.lawyer_id
        LEFT JOIN lawyer bl ON o.buyer_lawyer_id = bl.lawyer_id
        WHERE o.offer_id = ? AND (o.buyer_id = ? OR o.seller_id = ?)
    ");
    $stmt->execute([$offer_id, $user_id, $user_id]);
    $offer = $stmt->fetch();
    
    if ($offer) {
        // Format buyer full name
        $buyer_name_parts = array_filter([
            $offer['buyer_first_name'],
            $offer['buyer_middle_name'],
            $offer['buyer_last_name']
        ]);
        // Use buyer_full_name from offers table if available, otherwise construct from user table
        if (!empty($offer['buyer_full_name'])) {
            // Already set from offers table
        } else {
            $offer['buyer_full_name'] = !empty($buyer_name_parts) 
                ? implode(' ', $buyer_name_parts) 
                : $offer['buyer_username'];
        }
        
        // Set buyer contact information (use offers table first, fallback to user table)
        $offer['buyer_phone'] = !empty($offer['buyer_phone']) ? $offer['buyer_phone'] : ($offer['buyer_phone_from_user'] ?? '');
        $offer['buyer_email'] = !empty($offer['buyer_email']) ? $offer['buyer_email'] : ($offer['buyer_email'] ?? '');
        $offer['buyer_address'] = $offer['buyer_address'] ?? '';
        
        // Set buyer lawyer information (use offers table first, fallback to lawyer table)
        if (empty($offer['buyer_lawyer_name']) && !empty($offer['buyer_lawyer_full_name'])) {
            $offer['buyer_lawyer_name'] = $offer['buyer_lawyer_full_name'];
        }
        if (empty($offer['buyer_lawyer_firm']) && !empty($offer['buyer_lawyer_firm_from_lawyer'])) {
            $offer['buyer_lawyer_firm'] = $offer['buyer_lawyer_firm_from_lawyer'];
        }
        if (empty($offer['buyer_lawyer_email']) && !empty($offer['buyer_lawyer_email_from_lawyer'])) {
            $offer['buyer_lawyer_email'] = $offer['buyer_lawyer_email_from_lawyer'];
        }
        
        // Parse buyer_signed_at for date/time components
        $buyer_signed_date = null;
        $buyer_signed_time = null;
        $buyer_signed_datetime = null;
        if (!empty($offer['buyer_signed_at'])) {
            $buyer_signed_datetime = new DateTime($offer['buyer_signed_at']);
            $buyer_signed_date = $buyer_signed_datetime->format('F j'); // e.g., "November 7"
            $buyer_signed_time = $buyer_signed_datetime->format('g:i A'); // e.g., "4:22 AM"
            $buyer_signed_year = $buyer_signed_datetime->format('Y'); // e.g., "2025"
            $buyer_signed_day = $buyer_signed_datetime->format('j'); // e.g., "7"
            $buyer_signed_month = $buyer_signed_datetime->format('F'); // e.g., "November"
            $buyer_signed_hour = (int)$buyer_signed_datetime->format('g'); // e.g., 4
            $buyer_signed_minute = (int)$buyer_signed_datetime->format('i'); // e.g., 22
            $buyer_signed_ampm = $buyer_signed_datetime->format('A'); // e.g., "AM"
        }
        
        // Format seller full name
        $seller_name_parts = array_filter([
            $offer['seller_first_name'],
            $offer['seller_middle_name'],
            $offer['seller_last_name']
        ]);
        $offer['seller_full_name'] = !empty($seller_name_parts) 
            ? implode(' ', $seller_name_parts) 
            : $offer['seller_username'];
        
        // Set seller contact information (use offers table first, fallback to user table)
        $offer['seller_phone'] = !empty($offer['seller_phone']) ? $offer['seller_phone'] : ($offer['seller_phone_from_user'] ?? '');
        $offer['seller_email'] = !empty($offer['offer_seller_email']) ? $offer['offer_seller_email'] : ($offer['seller_email'] ?? '');
        $offer['seller_address'] = $offer['seller_address'] ?? '';
        
        // Set seller lawyer information (use offers table first, fallback to lawyer table)
        if (empty($offer['seller_lawyer_name']) && !empty($offer['seller_lawyer_full_name'])) {
            $offer['seller_lawyer_name'] = $offer['seller_lawyer_full_name'];
        }
        if (empty($offer['seller_lawyer_firm']) && !empty($offer['seller_lawyer_firm_from_lawyer'])) {
            $offer['seller_lawyer_firm'] = $offer['seller_lawyer_firm_from_lawyer'];
        }
        if (empty($offer['seller_lawyer_email']) && !empty($offer['seller_lawyer_email_from_lawyer'])) {
            $offer['seller_lawyer_email'] = $offer['seller_lawyer_email_from_lawyer'];
        }
        
        // Get builder information if seller is a builder
        $builder_info = null;
        $post_id = $offer['post_id'];
        try {
            $stmt_builder = $pdo->prepare("
                SELECT lsi.*, p.seller_is_builder 
                FROM post p 
                LEFT JOIN listing_seller_info lsi ON p.post_id = lsi.post_id 
                WHERE p.post_id = ?
            ");
            $stmt_builder->execute([$post_id]);
            $builder_data = $stmt_builder->fetch(PDO::FETCH_ASSOC);
            
            if ($builder_data && $builder_data['seller_is_builder'] == 1 && !empty($builder_data['builder_legal_name'])) {
                $builder_info = $builder_data;
                // Use builder legal name as seller name
                $offer['seller_full_name'] = $builder_info['builder_legal_name'];
            }
        } catch (Exception $e) {
            // Table might not exist, ignore error
            error_log("Error fetching builder info: " . $e->getMessage());
        }
    }
    
    if (!$offer) {
        header('Location: offers.php');
        exit;
    }
    
    // Check if current user is buyer
    $is_buyer = ($offer['buyer_id'] == $user_id);
    $is_seller = ($offer['seller_id'] == $user_id);
    
    // Check if offer has been submitted (check if offer_status is not 'draft')
    $is_submitted = !in_array($offer['offer_status'], ['draft', 'pending']);
    
    // Parse JSON data with null safety
    $conditions = isset($offer['conditions']) && !empty($offer['conditions']) 
        ? json_decode($offer['conditions'], true) 
        : [];
    $financing = isset($offer['financing']) && !empty($offer['financing']) 
        ? json_decode($offer['financing'], true) 
        : [];
    
    // Ensure arrays are valid
    if (!is_array($conditions)) $conditions = [];
    if (!is_array($financing)) $financing = [];
    
    // Set default values for optional fields to prevent undefined key warnings
    $offer['deposit_holder'] = $offer['deposit_holder'] ?? 'seller_lawyer';
    $offer['chattels'] = $offer['chattels'] ?? '';
    $offer['repairs'] = $offer['repairs'] ?? '';
    $offer['closing_date'] = $offer['closing_date'] ?? '';
    $offer['possession_date'] = $offer['possession_date'] ?? '';
    $offer['deposit'] = $offer['deposit'] ?? 0;
    $offer['offer_amount'] = $offer['offer_amount'] ?? 0;
    
} catch (PDOException $e) {
    error_log("Database error in offer_file.php: " . $e->getMessage());
    die('Database error');
}

// Helper function to format currency
function formatCurrency($amount) {
    if ($amount === null || $amount === '') {
        return '$0.00';
    }
    return '$' . number_format((float)$amount, 2);
}

// Helper function to convert state abbreviation to full name
function getStateName($abbreviation) {
    $states = [
        'AB' => 'Alberta',
        'BC' => 'British Columbia',
        'MB' => 'Manitoba',
        'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador',
        'NT' => 'Northwest Territories',
        'NS' => 'Nova Scotia',
        'NU' => 'Nunavut',
        'ON' => 'Ontario',
        'PE' => 'Prince Edward Island',
        'QC' => 'Quebec',
        'SK' => 'Saskatchewan',
        'YT' => 'Yukon',
        // US States
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas',
        'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware',
        'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho',
        'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
        'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
        'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi',
        'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
        'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
        'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
        'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
        'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah',
        'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia',
        'WI' => 'Wisconsin', 'WY' => 'Wyoming', 'DC' => 'District of Columbia'
    ];
    
    $abbr = strtoupper(trim($abbreviation ?? ''));
    return $states[$abbr] ?? $abbr; // Return abbreviation if not found
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offer to Purchase Real Estate - Document #<?= $offer_id ?></title>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../css/index.css">
    <link rel="stylesheet" href="offer_document.css">
    <style>
        body {
            background: #f8f9fa;
        }
        .main-content {
            padding-top: 20px;
            min-height: calc(100vh - 200px);
        }
        /* Action Bar Sticky Position - Always below header */
        .action-bar {
            position: sticky;
            top: 64px;
            z-index: 999;
            background: #ffffff;
            border-bottom: 1px solid #e5e7eb;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 24px;
        }
        .action-bar .logo {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            color: #1f2937;
        }
        .action-bar .action-buttons {
            display: flex;
            gap: 10px;
        }
        .action-bar .btn-action {
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .action-bar .btn-print {
            background: #3b82f6;
            color: white;
        }
        .action-bar .btn-print:hover {
            background: #2563eb;
        }
        .action-bar .btn-back {
            background: #f3f4f6;
            color: #374151;
        }
        .action-bar .btn-back:hover {
            background: #e5e7eb;
        }
        /* User Dropdown Override - Make it appear above everything */
        header.topbar {
            z-index: 10000 !important;
        }
        .mobile-menu {
            z-index: 10001 !important;
        }
        .user-dropdown {
            position: relative;
        }
        .user-menu {
            position: absolute;
            z-index: 99999 !important;
        }
        /* User Menu Item Font Override - Match index.php style */
        .user-menu-item {
            font-weight: 500 !important;
            font-size: 14px !important;
            color: #334155 !important;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
        }
        .user-menu-item.logout {
            color: #dc2626 !important;
            font-weight: 600 !important;
        }
        /* Footer - Complete Override */
        .footer-light {
            background: #f8fafc !important;
            color: #0f172a !important;
            font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif !important;
        }
        .foot__top {
            display: grid !important;
            gap: 24px !important;
            padding: 26px 0 14px !important;
            grid-template-columns: 1.2fr !important;
        }
        .foot__brand .brand__name {
            font-weight: 800 !important;
            color: #0f172a !important;
        }
        .foot__tag {
            color: #64748b !important;
            max-width: 40ch !important;
            font-size: 1rem !important;
            line-height: 1.5 !important;
        }
        .foot__cols {
            display: grid !important;
            gap: 22px !important;
            grid-template-columns: repeat(3, 1fr) !important;
        }
        .foot__col {
            display: flex !important;
            flex-direction: column !important;
            gap: 8px !important;
        }
        .foot__col h4 {
            margin: 0 0 6px !important;
            font-size: 1rem !important;
            font-weight: 600 !important;
            color: #0f172a !important;
        }
        .foot__col a {
            color: #0f172a !important;
            text-decoration: none !important;
            font-size: 0.95rem !important;
            transition: all 0.2s ease !important;
        }
        .foot__col a:hover {
            text-decoration: underline !important;
            color: var(--brand) !important;
        }
        .foot__bottom {
            border-top: 1px solid var(--border) !important;
            padding: 14px 0 22px !important;
            color: #475569 !important;
            font-size: 0.95rem !important;
        }
        @media (min-width: 980px) {
            .foot__top {
                grid-template-columns: 1.2fr 1fr !important;
            }
        }
        /* ========== COMPLETE HEADER & FOOTER OVERRIDE - Match index.css exactly ========== */
        
        /* CSS Variables */
        :root {
            --bg: #ffffff;
            --text: #0f172a;
            --muted: #475569;
            --muted-2: #64748b;
            --border: #e5e7eb;
            --brand: #1414B8;
            --brand-600: #0e0ea3;
            --brand-50: #eef2ff;
            --container: 1140px;
            --shadow: 0 10px 30px rgba(15, 23, 42, 0.07);
        }
        
        /* Base Styles */
        body {
            font-family: Inter, system-ui, -apple-system, 'Segoe UI', Roboto, "Helvetica Neue", Arial, sans-serif !important;
            color: var(--text) !important;
            background: var(--bg) !important;
            font-size: 17px !important;
            line-height: 1.5 !important;
        }
        .container {
            max-width: var(--container) !important;
            margin: 0 auto !important;
            padding: 0 24px !important;
        }
        a {
            color: inherit !important;
            text-decoration: none !important;
        }
        
        /* Header - Topbar */
        .topbar {
            position: sticky !important;
            top: 0 !important;
            z-index: 10000 !important;
            background: #fff !important;
            border-bottom: 1px solid var(--border) !important;
            font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif !important;
        }
        .topbar__row {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            height: 64px !important;
            position: relative !important;
        }
        .brand {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            font-weight: 800 !important;
            color: #0f172a !important;
        }
        .brand__logo {
            display: block !important;
            width: 150px !important;
            height: auto !important;
            max-width: none !important;
            object-fit: contain !important;
        }
        .navlinks {
            display: none !important;
            align-items: center !important;
            gap: 22px !important;
            justify-content: center !important;
            flex: 1 !important;
        }
        .navlinks a {
            font-weight: 600 !important;
            color: #334155 !important;
            text-decoration: none !important;
        }
        .navlinks a:not(.btn):hover {
            color: var(--brand) !important;
        }
        .signin {
            color: #0f172a !important;
            font-weight: 600 !important;
        }
        .btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            padding: 12px 16px !important;
            border-radius: 10px !important;
            font-weight: 800 !important;
            border: 1px solid transparent !important;
            cursor: pointer !important;
            transition: transform .08s ease !important;
        }
        .btn--primary {
            background: var(--brand) !important;
            color: #fff !important;
        }
        .btn--primary:hover {
            background: var(--brand-600) !important;
            transform: translateY(-1px) !important;
        }
        .nav-actions {
            display: flex !important;
            align-items: center !important;
            gap: 16px !important;
        }
        
        /* User Dropdown */
        .user-dropdown {
            position: relative !important;
        }
        .user-toggle {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            padding: 8px 14px !important;
            background: #ffffff !important;
            border: 1.5px solid #e5e7eb !important;
            border-radius: 12px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05) !important;
        }
        .user-toggle:hover {
            background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
            border-color: var(--brand) !important;
            box-shadow: 0 4px 12px rgba(20, 20, 184, 0.15) !important;
            transform: translateY(-1px) !important;
        }
        .user-avatar {
            width: 32px !important;
            height: 32px !important;
            border-radius: 50% !important;
            object-fit: cover !important;
            border: 2px solid #e5e7eb !important;
        }
        .user-avatar-placeholder {
            width: 32px !important;
            height: 32px !important;
            border-radius: 50% !important;
            background: linear-gradient(135deg, #3B82F6 0%, #2563EB 100%) !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: white !important;
            font-weight: 700 !important;
            font-size: 14px !important;
            border: 2px solid #e5e7eb !important;
        }
        .user-name {
            font-size: 14px !important;
            font-weight: 600 !important;
            color: #1e293b !important;
        }
        .dropdown-arrow {
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            color: #64748b !important;
        }
        .user-toggle[aria-expanded="true"] .dropdown-arrow {
            transform: rotate(180deg) !important;
            color: var(--brand) !important;
        }
        .user-menu {
            position: absolute !important;
            top: calc(100% + 8px) !important;
            right: 0 !important;
            min-width: 240px !important;
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px !important;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.12), 0 8px 16px rgba(15, 23, 42, 0.08) !important;
            opacity: 0 !important;
            visibility: hidden !important;
            transform: translateY(-12px) scale(0.95) !important;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            z-index: 99999 !important;
            backdrop-filter: blur(10px) !important;
            overflow: hidden !important;
        }
        .user-dropdown:hover .user-menu,
        .user-toggle[aria-expanded="true"] + .user-menu {
            opacity: 1 !important;
            visibility: visible !important;
            transform: translateY(0) scale(1) !important;
        }
        .user-menu-item {
            display: flex !important;
            align-items: center !important;
            gap: 14px !important;
            padding: 14px 18px !important;
            color: #334155 !important;
            text-decoration: none !important;
            font-weight: 500 !important;
            font-size: 14px !important;
            transition: all 0.2s ease !important;
            position: relative !important;
            border-radius: 0 !important;
        }
        .user-menu-item:first-child {
            border-radius: 16px 16px 0 0 !important;
            padding-top: 18px !important;
        }
        .user-menu-item:last-child {
            border-radius: 0 0 16px 16px !important;
            padding-bottom: 18px !important;
        }
        .user-menu-item:hover {
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%) !important;
            color: var(--brand) !important;
            transform: translateX(4px) !important;
        }
        .user-menu-item svg {
            flex-shrink: 0 !important;
            transition: all 0.2s ease !important;
            width: 18px !important;
            height: 18px !important;
            stroke-width: 2 !important;
        }
        .user-menu-item:hover svg {
            transform: scale(1.1) !important;
            color: var(--brand) !important;
        }
        .user-menu-item.logout {
            color: #dc2626 !important;
            font-weight: 600 !important;
        }
        .user-menu-item.logout:hover {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important;
            color: #dc2626 !important;
        }
        .user-menu-divider {
            height: 1px !important;
            background: linear-gradient(90deg, transparent 0%, #e2e8f0 50%, transparent 100%) !important;
            margin: 8px 0 !important;
        }
        .message-badge {
            background: #ef4444 !important;
            color: white !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            padding: 2px 6px !important;
            border-radius: 10px !important;
            margin-left: 8px !important;
            min-width: 18px !important;
            text-align: center !important;
            display: inline-block !important;
        }
        
        @media (min-width: 980px) {
            .navlinks {
                display: flex !important;
            }
        }
        
        /* Mobile Menu */
        .mobile-menu {
            position: fixed !important;
            top: 0 !important;
            left: -100% !important;
            width: 100% !important;
            height: 100vh !important;
            background: rgba(0, 0, 0, 0.5) !important;
            z-index: 10001 !important;
            transition: left 0.3s ease !important;
        }
        .mobile-menu.active {
            left: 0 !important;
        }
        .mobile-menu-content {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 280px !important;
            height: 100vh !important;
            background: #ffffff !important;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1) !important;
            padding: 80px 0 40px 0 !important;
            transform: translateX(-100%) !important;
            transition: transform 0.3s ease !important;
        }
        .mobile-menu.active .mobile-menu-content {
            transform: translateX(0) !important;
        }
        .mobile-menu-header {
            padding: 0 24px 32px 24px !important;
            border-bottom: 1px solid #e5e7eb !important;
            margin-bottom: 32px !important;
        }
        .mobile-menu-logo {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            font-weight: 800 !important;
            font-size: 18px !important;
            color: #0f172a !important;
        }
        .mobile-menu-links {
            display: flex !important;
            flex-direction: column !important;
            gap: 8px !important;
            padding: 0 24px !important;
        }
        .mobile-menu-link {
            display: flex !important;
            align-items: center !important;
            padding: 16px 20px !important;
            color: #334155 !important;
            text-decoration: none !important;
            font-weight: 600 !important;
            border-radius: 12px !important;
            transition: all 0.2s ease !important;
        }
        .mobile-menu-link:hover {
            background: #f1f5f9 !important;
            color: #0f172a !important;
            transform: translateX(8px) !important;
        }
        .mobile-menu-actions {
            padding: 24px !important;
            border-top: 1px solid #e5e7eb !important;
            margin-top: 32px !important;
            display: flex !important;
            flex-direction: column !important;
            gap: 12px !important;
        }
        .mobile-menu-close {
            position: absolute !important;
            top: 24px !important;
            right: 24px !important;
            background: none !important;
            border: none !important;
            font-size: 24px !important;
            color: #64748b !important;
            cursor: pointer !important;
            padding: 8px !important;
            border-radius: 8px !important;
            transition: all 0.2s ease !important;
        }
        .mobile-menu-close:hover {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        
        /* Signature Pad Styles */
        .signature-pad-container {
            margin: 30px 0;
            padding: 30px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .signature-pad-container h3 {
            margin-bottom: 20px;
            color: #1f2937;
            font-size: 18px;
        }
        .signature-canvas-wrapper {
            border: 2px solid #3b82f6;
            border-radius: 8px;
            background: #ffffff;
            padding: 10px;
            margin-bottom: 15px;
        }
        #signatureCanvas {
            display: block;
            border: 1px dashed #cbd5e1;
            border-radius: 4px;
            cursor: crosshair;
            touch-action: none;
        }
        .signature-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        .btn-clear-signature {
            padding: 10px 20px;
            background: #ef4444;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 500;
        }
        .btn-clear-signature:hover {
            background: #dc2626;
        }
        .btn-submit-offer {
            padding: 14px 32px;
            background: #10b981;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        .btn-submit-offer:hover:not(:disabled) {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16,185,129,0.3);
        }
        .btn-submit-offer:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            opacity: 0.6;
        }
        .signature-status {
            margin-top: 10px;
            padding: 12px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
        }
        .signature-status.pending {
            background: #fef3c7;
            color: #92400e;
        }
        .signature-status.completed {
            background: #d1fae5;
            color: #065f46;
        }
        /* Seller Action Section */
        .seller-action-section {
            margin: 40px 0;
            padding: 0;
        }
        .action-status {
            margin-top: 20px;
            min-height: 40px;
        }
        /* Print Styles */
        @page {
            margin: 0;
            size: A4;
        }
        
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            
            @page {
                margin: 0;
            }
            
            html, body {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .document-container {
                padding: 20px !important;
                margin: 0 !important;
            }
            
            .action-bar {
                display: none !important;
            }
            .main-content {
                padding-top: 20px;
            }
            header.topbar {
                display: none !important;
            }
            footer.footer-light {
                display: none !important;
            }
            .signature-pad-container {
                display: none !important;
            }
            .seller-action-section {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="topbar">
        <div class="container topbar__row">
            <a class="brand" href="../../index.php">
                <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high" />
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
                <?php if (empty($username)): ?>
                    <a href="../login.php" class="signin">Sign in</a>
                    <a href="../register.php" class="btn btn--primary">Get started free</a>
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
                            <span class="user-name"><?= htmlspecialchars($username) ?></span>
                            <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
                                <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="user-menu">
                            <?php if ($user_type === 'admin'): ?>
                                <a href="../../admin/admin_panel.php" class="user-menu-item">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                                    </svg>
                                    Admin Panel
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
                                <a href="../message/message.php" class="user-menu-item">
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
                                <a href="offers.php" class="user-menu-item">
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
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Action Bar (Fixed Below Header) -->
    <div class="action-bar">
        <div class="logo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
            <span>Legal Document</span>
        </div>
        <div class="action-buttons">
            <button class="btn-action btn-print" onclick="printDocument()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 6 2 18 2 18 9"/>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <rect x="6" y="14" width="12" height="8"/>
                </svg>
                Print Document
            </button>
            <button class="btn-action btn-back" onclick="window.location.href='offers.php?refresh=' + new Date().getTime()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
                Back to Offers
            </button>
        </div>
    </div>

    <div class="main-content">
    <div class="watermark">OFFICIAL</div>

    <div class="document-container">
        <!-- Document Content -->
        <div style="font-family: 'Times New Roman', Times, serif; font-size: 9pt; line-height: 1.4; color: #000; max-width: 750px; margin: 0 auto; padding: 40px 20px; background: white;">
            
            <!-- Title -->
            <div style="text-align: center; font-size: 14pt; font-weight: bold; margin-bottom: 12px; letter-spacing: 0.3px;">
                RESIDENTIAL PURCHASE CONTRACT
            </div>
            
            <!-- Between -->
            <div style="text-align: center; font-size: 10pt; margin-bottom: 12px;">
                Between
            </div>
            
            <!-- Parties Table -->
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
                <tr>
                    <td style="width: 43%; text-align: center; vertical-align: top; padding: 0 10px;">
                        <div style="font-weight: bold; font-size: 10pt; margin-bottom: 10px;">THE SELLER</div>
                    </td>
                    <td style="width: 14%; text-align: center; vertical-align: middle; font-size: 10pt;">
                        and
                    </td>
                    <td style="width: 43%; text-align: center; vertical-align: top; padding: 0 10px;">
                        <div style="font-weight: bold; font-size: 10pt; margin-bottom: 10px;">THE BUYER</div>
                    </td>
                </tr>
                <tr>
                    <td style="vertical-align: top; padding: 0 10px;">
                        <div style="margin-bottom: 12px; font-size: 9pt;">
                            Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px; padding-bottom: 1px; margin-left: 3px;"><?= htmlspecialchars($offer['seller_full_name']) ?></span>
                        </div>
                        <div style="font-size: 9pt;">
                            Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px; padding-bottom: 1px; margin-left: 3px;"></span>
                        </div>
                    </td>
                    <td></td>
                    <td style="vertical-align: top; padding: 0 10px;">
                        <div style="margin-bottom: 12px; font-size: 9pt;">
                            Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px; padding-bottom: 1px; margin-left: 3px;"><?= htmlspecialchars($offer['buyer_full_name']) ?></span>
                        </div>
                        <div style="font-size: 9pt;">
                            Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px; padding-bottom: 1px; margin-left: 3px;"></span>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Separator Line -->
            <div style="border-top: 2px solid #000; margin: 15px 0;"></div>

            <!-- Section 1: THE PROPERTY -->
            <table style="width: 100%; margin: 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        1. &nbsp; &nbsp; THE PROPERTY
                    </td>
                </tr>
            </table>

            <!-- 1.1 -->
            <div style="margin-bottom: 15px;">
                <div style="margin-bottom: 8px;">
                    <strong>1.1</strong> &nbsp; The Property is:
                </div>
                
                <!-- (a) Land and buildings -->
                <div style="margin-left: 25px; margin-bottom: 10px;">
                    <div style="margin-bottom: 5px;">
                        (a) &nbsp; the land and buildings located at:
                    </div>
                    <div style="margin-left: 30px;">
                        <div style="margin-bottom: 3px; font-size: 9pt;">
                            Municipal address: 
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 431px; padding-bottom: 1px; margin-left: 3px;">
                                <?php 
                                $unitNumber = $offer['unit_number'] ?? '';
                                $houseNumber = $offer['house_number'] ?? '';
                                $streetName = $offer['street_name'] ?? '';
                                $streetType = $offer['street_type'] ?? '';
                                
                                $address = '';
                                if ($unitNumber) {
                                    $address = 'Unit ' . $unitNumber;
                                }
                                if ($houseNumber || $streetName || $streetType) {
                                    if ($address) $address .= ' ';
                                    $address .= trim($houseNumber . ' ' . $streetName . ' ' . $streetType);
                                }
                                echo htmlspecialchars($address);
                                ?>
                            </span>
                        </div>
                        <div style="margin-left: 220px; font-size: 8pt; color: #666; margin-bottom: 8px;">
                            (street number and name)
                        </div>
                        <div style="margin-bottom: 3px; font-size: 9pt;">
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 280px; padding-bottom: 1px;">
                                <?= htmlspecialchars($offer['property_municipality'] ?? $offer['property_city'] ?? '') ?>
                            </span>
                            <span style="margin: 0 5px;">,</span>
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px;">
                                <?= htmlspecialchars(getStateName($offer['property_state'] ?? '')) ?>
                            </span>
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; margin-left: 5px;">
                                <?= htmlspecialchars($offer['property_postal_code'] ?? $offer['postal_code'] ?? '') ?>
                            </span>
                        </div>
                        <div style="font-size: 8pt; color: #666; margin-bottom: 10px;">
                            <span style="display: inline-block; margin-left: 90px;">(municipality)</span>
                            <span style="display: inline-block; margin-left: 200px;">(postal code)</span>
                        </div>
                        <div style="font-size: 9pt; margin-bottom: 3px; margin-top: 10px;">
                            Legal description: &nbsp; 
                            Plan <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 75px; padding-bottom: 1px; margin: 0 2px;"><?= htmlspecialchars($offer['property_legal_plan'] ?? '') ?></span>
                            &nbsp; Block <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 65px; padding-bottom: 1px; margin: 0 2px;"><?= htmlspecialchars($offer['property_legal_block'] ?? '') ?></span>
                            &nbsp; Lot <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 65px; padding-bottom: 1px; margin: 0 2px;"><?= htmlspecialchars($offer['property_legal_lot'] ?? '') ?></span>
                            &nbsp; Other <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 65px; padding-bottom: 1px; margin: 0 2px;"><?= htmlspecialchars($offer['property_legal_other'] ?? '') ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- (b) Included Unattached Goods -->
                <div style="margin-left: 25px; margin-bottom: 10px;">
                    <div style="margin-bottom: 5px; font-size: 9pt;">
                        <strong>(b)</strong> &nbsp; Included Unattached Goods:
                    </div>
                    <div style="margin-left: 30px; font-size: 9pt; line-height: 1.6;">
                        <?php
                        // Parse unattached_goods from post table (JSON format)
                        $unattached_goods_json = $offer['unattached_goods'] ?? '';
                        $unattached_goods_array = [];
                        
                        if (!empty($unattached_goods_json)) {
                            try {
                                if (is_string($unattached_goods_json) && (strpos($unattached_goods_json, '[') === 0 || strpos($unattached_goods_json, '{') === 0)) {
                                    $decoded = json_decode($unattached_goods_json, true);
                                    
                                    if (is_array($decoded)) {
                                        // Check if it's an object format: {"applicable": "yes", "items": [...]}
                                        if (isset($decoded['items']) && is_array($decoded['items'])) {
                                            // New object format - extract items array
                                            $unattached_goods_array = $decoded['items'];
                                        } elseif (isset($decoded['applicable']) && $decoded['applicable'] === 'no') {
                                            // "Not applicable" selected
                                            $unattached_goods_array = [];
                                        } else {
                                            // Old array format: ["item1", "item2"]
                                            $unattached_goods_array = $decoded;
                                        }
                                    }
                                } else {
                                    // Legacy text format
                                    $unattached_goods_array = array_filter(array_map('trim', explode(',', $unattached_goods_json)));
                                }
                            } catch (Exception $e) {
                                error_log("Error parsing unattached_goods: " . $e->getMessage());
                                $unattached_goods_array = [];
                            }
                        }
                        
                        if (!empty($unattached_goods_array)) {
                            // Format: "Refrigerator, Stove, Dishwasher, Washer, Dryer, Pool Table."
                            $formatted_items = array_map(function($item) {
                                // Handle both string and array formats
                                if (is_array($item)) {
                                    // New format: {"name": "Refrigerator", "brand": "...", ...}
                                    return $item['name'] ?? '';
                                } else {
                                    // Old format: string
                                    $itemStr = (string)$item;
                                    // Remove "Other: " prefix if present
                                    return strpos($itemStr, 'Other: ') === 0 ? substr($itemStr, 7) : $itemStr;
                                }
                            }, $unattached_goods_array);
                            
                            // Filter out empty items
                            $formatted_items = array_filter($formatted_items, function($item) {
                                return !empty(trim($item));
                            });
                            
                            if (!empty($formatted_items)) {
                                echo htmlspecialchars(implode(', ', $formatted_items)) . '.';
                            } else {
                                echo 'None.';
                            }
                        } else {
                            echo 'None.';
                        }
                        ?>
                    </div>
                </div>
                
                <!-- (c) Excluded Attached Goods -->
                <div style="margin-left: 25px; margin-bottom: 15px;">
                    <div style="margin-bottom: 5px; font-size: 9pt;">
                        <strong>(c)</strong> &nbsp; Excluded Attached Goods:
                    </div>
                    <div style="margin-left: 30px; font-size: 9pt; line-height: 1.6;">
                        <?php
                        // Parse attached_goods_exceptions from post table (JSON format)
                        $attached_goods_json = $offer['attached_goods_exceptions'] ?? '';
                        $attached_goods_array = [];
                        
                        if (!empty($attached_goods_json)) {
                            try {
                                if (is_string($attached_goods_json) && (strpos($attached_goods_json, '[') === 0 || strpos($attached_goods_json, '{') === 0)) {
                                    $decoded = json_decode($attached_goods_json, true);
                                    
                                    if (is_array($decoded)) {
                                        // Check if it's an object format: {"applicable": "yes", "items": [...]}
                                        if (isset($decoded['items']) && is_array($decoded['items'])) {
                                            // New object format - extract items array
                                            $attached_goods_array = $decoded['items'];
                                        } elseif (isset($decoded['applicable']) && $decoded['applicable'] === 'no') {
                                            // "Not applicable" selected
                                            $attached_goods_array = [];
                                        } else {
                                            // Old array format: ["item1", "item2"]
                                            $attached_goods_array = $decoded;
                                        }
                                    }
                                } else {
                                    // Legacy text format
                                    $attached_goods_array = array_filter(array_map('trim', explode(',', $attached_goods_json)));
                                }
                            } catch (Exception $e) {
                                error_log("Error parsing attached_goods_exceptions: " . $e->getMessage());
                                $attached_goods_array = [];
                            }
                        }
                        
                        if (!empty($attached_goods_array)) {
                            // Format: "Wall-Mounted TV Bracket, Smart Thermostat, Chandelier in Dining Room."
                            $formatted_items = array_map(function($item) {
                                // Handle both string and array formats
                                if (is_array($item)) {
                                    // New format: {"name": "TV Bracket", "brand": "...", ...}
                                    return $item['name'] ?? '';
                                } else {
                                    // Old format: string
                                    $itemStr = (string)$item;
                                    // Remove "Other: " prefix if present
                                    return strpos($itemStr, 'Other: ') === 0 ? substr($itemStr, 7) : $itemStr;
                                }
                            }, $attached_goods_array);
                            
                            // Filter out empty items
                            $formatted_items = array_filter($formatted_items, function($item) {
                                return !empty(trim($item));
                            });
                            
                            if (!empty($formatted_items)) {
                                echo htmlspecialchars(implode(', ', $formatted_items)) . '.';
                            } else {
                                echo 'None.';
                            }
                        } else {
                            echo 'None.';
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- Section 2: PURCHASE PRICE AND COMPLETION DAY -->
            <table style="width: 100%; margin: 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        2. &nbsp; &nbsp; PURCHASE PRICE AND COMPLETION DAY
                    </td>
                </tr>
            </table>

            <!-- 2.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt;">
                    <strong>2.1</strong> &nbsp; &nbsp; 
                    The Purchase Price is <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 447px; padding-bottom: 1px; padding-left: 3px;">
                        <?= formatCurrency($offer['purchase_price'] ?? $offer['offer_amount'] ?? 0) ?>
                    </span>
                </div>
            </div>

            <!-- 2.2 GST -->
            <?php if ($builder_info && !empty($builder_info['gst_business_number'])): ?>
            <!-- Builder: GST is separate (not included) -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt;">
                    <strong>2.2</strong> &nbsp; 
                    The Purchase Price does not include Goods and Services Tax (GST). GST will be payable separately.
                </div>
            </div>
            <?php else: ?>
            <!-- Private seller: GST included -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt;">
                    <strong>2.2</strong> &nbsp; 
                    <?php if (isset($offer['gst_included']) && $offer['gst_included'] === 'no'): ?>
                        The Purchase Price does not include Goods and Services Tax (GST). GST will be payable separately.
                    <?php else: ?>
                    The Purchase Price includes any applicable Goods and Services Tax (GST).
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- 2.3 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt;">
                    <strong>2.3</strong> &nbsp; 
                    This contract will be completed, the Purchase Price fully paid and vacant possession given to the buyer at 12 noon on
                </div>
                <div style="font-size: 9pt; margin-left: 30px; margin-top: 3px;">
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 200px; padding-bottom: 1px; text-align: center;">
                        <?php if (!empty($offer['completion_date'])): ?>
                            <?= date('F j', strtotime($offer['completion_date'])) ?>
                        <?php endif; ?>
                    </span>
                    , 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; margin: 0 3px; text-align: center;">
                        <?php if (!empty($offer['completion_date'])): ?>
                            <?= date('y', strtotime($offer['completion_date'])) ?>
                        <?php endif; ?>
                    </span>
                    (Completion Day).
                </div>
            </div>

            <!-- 2.4 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>2.4</strong> &nbsp; 
                    The seller represents and warrants that on Completion Day, the Property will be in substantially the same condition as when this contract was accepted and the attached and unattached goods will be in normal working order.
                </div>
            </div>

            <!-- 2.5 GST (Builder) -->
            <?php if ($builder_info && !empty($builder_info['gst_business_number'])): ?>
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>2.5</strong> &nbsp; 
                    The Seller is a registered builder. The purchase price is subject to GST. Seller's GST Registration No: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; margin-left: 3px; text-align: center;">
                        <?= htmlspecialchars($builder_info['gst_business_number']) ?>
                    </span>
                </div>
            </div>
            <?php endif; ?>

            <!-- Section 3: GENERAL TERMS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        3. &nbsp; &nbsp; GENERAL TERMS
                    </td>
                </tr>
            </table>

            <!-- 3.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>3.1</strong> &nbsp; In fulfilling this contract, the seller and buyer agree to act reasonably and in good faith and agree that:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; unless the seller, buyer or both have agreed to alternate representation, the seller and buyer are each represented by their own sole agent and those agents have no agency responsibility to the other party;
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; the laws of <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> apply to this contract;
                </div>
                
                <!-- (c) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(c)</strong> &nbsp; <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> time applies to this contract. Time is of the essence, which means times and dates will be strictly followed and enforced;
                </div>
                
                <!-- (d) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(d)</strong> &nbsp; Business Day means every day but Saturday, Sunday and statutory holidays and includes all the hours of the day;
                </div>
                
                <!-- (e) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(e)</strong> &nbsp; a reference to the seller or buyer includes singular, plural, masculine and feminine;
                </div>
                
                <!-- (f) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(f)</strong> &nbsp; the seller will disclose known Material Latent Defects. Material Latent means a defect in the Property that is not discoverable through a reasonable inspection and that will affect the use or value of the Property;
                </div>
                
                <!-- (g) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(g)</strong> &nbsp; the seller and buyer are each responsible for completing their own due diligence and will assume all risks if they do not;
                </div>
                
                <!-- (h) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(h)</strong> &nbsp; the seller will ensure the seller's representations and warranties are true by:
                </div>
                
                <!-- (h)(i) -->
                <div style="margin-left: 50px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(i)</strong> &nbsp; reviewing documents such as a Real Property Report (RPR), land title and registrations on title;
                </div>
                
                <!-- (h)(ii) -->
                <div style="margin-left: 50px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(ii)</strong> &nbsp; determining non-resident status for income tax purposes and determining any dower rights; and
                </div>
                
                <!-- (h)(iii) -->
                <div style="margin-left: 50px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(iii)</strong> &nbsp; doing other needed research;
                </div>
                
                <!-- (i) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(i)</strong> &nbsp; the buyer may get independent inspections or advice on items such as land title, registrations on title, RPR, current and future use, buildings and mechanical systems, property insurance, title insurance, size of the land and buildings, interior and exterior measurements and other items important to the buyer;
                </div>
                
                <!-- (j) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(j)</strong> &nbsp; contract changes that are agreed to in writing will supersede the pre-printed clauses;
                </div>
                
                <!-- (k) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(k)</strong> &nbsp; the seller will read this contract and seek relevant advice before signing it;
                </div>
                
                <!-- (l) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(l)</strong> &nbsp; the brokerages, real estate board and listing services may keep and disclose relevant information about this transaction for reporting, statistical, multiple listing purposes; and
                </div>
                
                <!-- (m) -->
                <div style="margin-left: 25px; margin-bottom: 15px; font-size: 9pt; line-height: 1.5;">
                    <strong>(m)</strong> &nbsp; the 
                    <span style="display: inline-block; position: relative; text-align: center; vertical-align: top;">
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px;"></span>
                        <span style="display: block; font-size: 8pt; color: #666; margin-top: 1px; white-space: nowrap;">(seller's or buyer's)</span>
                    </span>
                     brokerage will provide this contract and related documents to the appointed lawyers for the purpose of closing this contract.
                </div>
            </div>

            <!-- Section 4: DEPOSITS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        4. &nbsp; &nbsp; DEPOSITS
                    </td>
                </tr>
            </table>

            <!-- 4.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.1</strong> &nbsp; &nbsp; The seller and buyer agree that clauses 4.2 through 4.8 are the terms of trust for the deposits.
                </div>
            </div>

            <!-- 4.2 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.2</strong> &nbsp; &nbsp; The seller and buyer appoint 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px; padding-bottom: 1px; padding-left: 3px;">
                        <?= htmlspecialchars($offer['trustee_name'] ?? '') ?>
                    </span>
                     as trustee for the deposit money.
                </div>
            </div>

            <!-- 4.3 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.3</strong> &nbsp; &nbsp; The buyer will pay a deposit of 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?= formatCurrency($offer['deposit_amount_1'] ?? 0) ?>
                    </span>, which will form part of the Purchase Price, to
                </div>
                <div style="font-size: 9pt; line-height: 1.5; margin-left: 30px;">
                    the trustee by 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?= htmlspecialchars($offer['deposit_method_1'] ?? '') ?>
                    </span>
                     on or before 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['deposit_date_1'])): ?>
                            <?= date('F j, Y', strtotime($offer['deposit_date_1'])) ?>
                        <?php endif; ?>
                    </span>.
                </div>
                <div style="font-size: 8pt; color: #666; margin-left: 120px; margin-top: 1px;">
                    (method of payment)
                </div>
            </div>

            <!-- 4.4 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.4</strong> &nbsp; &nbsp; The buyer will pay an additional deposit of 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 120px; padding-bottom: 1px; padding-left: 3px;">
                        <?= formatCurrency($offer['deposit_amount_2'] ?? 0) ?>
                    </span>, which will form part of the Purchase Price, to
                </div>
                <div style="font-size: 9pt; line-height: 1.5; margin-left: 30px;">
                    the trustee by 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?= htmlspecialchars($offer['deposit_method_2'] ?? '') ?>
                    </span>, on or before 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['deposit_date_2'])): ?>
                            <?= date('F j, Y', strtotime($offer['deposit_date_2'])) ?>
                        <?php endif; ?>
                    </span>.
                </div>
                <div style="font-size: 8pt; color: #666; margin-left: 120px; margin-top: 1px;">
                    (method of payment)
                </div>
            </div>

            <!-- 4.5 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.5</strong> &nbsp; &nbsp; If the buyer fails to pay a deposit by the agreed date, the seller may void this contract at the seller's option by giving the buyer written notice. The seller's option expires when the seller accepts a deposit, even if late.
                </div>
            </div>

            <!-- 4.6 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.6</strong> &nbsp; &nbsp; The trustee will deposit all deposits into a trust account within three Business Days of receipt.
                </div>
            </div>

            <!-- 4.7 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.7</strong> &nbsp; &nbsp; Interest on the deposits will not be paid to the seller or buyer.
                </div>
            </div>

            <!-- 4.8 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>4.8</strong> &nbsp; &nbsp; The deposits will be held in trust for both the seller and buyer. Provided funds are confirmed, the deposits will be disbursed, without prior notice, as follows:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; to the buyer, if after this contract is accepted:
                </div>
                
                <!-- (a)(i) -->
                <div style="margin-left: 50px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(i)</strong> &nbsp; a condition is not satisfied or waived in accordance with clause 8.4;
                </div>
                
                <!-- (a)(ii) -->
                <div style="margin-left: 50px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(ii)</strong> &nbsp; the buyer voids this contract for the seller's failure to provide a Dower Consent and Acknowledgment form in accordance with clause 7.1(b);
                </div>
                
                <!-- (a)(iii) -->
                <div style="margin-left: 50px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(iii)</strong> &nbsp; the seller voids this contract for the buyer's failure to pay a deposit; or
                </div>
                
                <!-- (a)(iv) -->
                <div style="margin-left: 50px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(iv)</strong> &nbsp; the seller fails to perform this contract;
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; to the seller, if this contract is accepted and all conditions are satisfied or waived and the buyer fails to perform this contract; or
                </div>
                
                <!-- (c) -->
                <div style="margin-left: 25px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(c)</strong> &nbsp; applied against the Fee owed by the seller by payment directly out of trust to the brokerage(s), with any excess amount paid in trust to the seller's lawyer no later than three Business Days prior to the Completion Day. Fee means the amount GST, owed to a real estate brokerage under a written service agreement.
                </div>
            </div>

            <!-- 4.9 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>4.9</strong> &nbsp; &nbsp; The disbursement of deposits, as agreed, this clause, will not prevent the seller or buyer from pursuing remedies in section 12.
                </div>
            </div>

            <!-- Section 5: LAND TITLE -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        5. &nbsp; &nbsp; LAND TITLE
                    </td>
                </tr>
            </table>

            <!-- 5.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>5.1</strong> &nbsp; &nbsp; Title to the Property will be free of all encumbrances, liens and interests except for:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; those implied by law;
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; non-financial obligations now on title such as easements, utility rights-of-way, covenants and conditions that are normally found registered against property of this nature;
                </div>
                
                <!-- (c) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(c)</strong> &nbsp; homeowner association caveats, encumbrances and similar registrations; and
                </div>
                
                <!-- (d) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(d)</strong> &nbsp; items the buyer agrees to assume in this contract.
                </div>
            </div>

            <!-- Section 6: REPRESENTATIONS AND WARRANTIES -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        6. &nbsp; &nbsp; REPRESENTATIONS AND WARRANTIES
                    </td>
                </tr>
            </table>

            <!-- 6.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>6.1</strong> &nbsp; &nbsp; The seller represents and warrants to the buyer that:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; the seller has the legal right to sell the Property;
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; the seller is not a non-resident for the purposes of the <em>Income Tax Act</em> (Canada);
                </div>
                
                <!-- (c) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(c)</strong> &nbsp; no one else has a legal right to the included attached and unattached goods;
                </div>
                
                <!-- (d) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(d)</strong> &nbsp; the current use of the land and buildings complies with the existing municipal land use bylaw and any restrictive covenant on title;
                </div>
                
                <!-- (e) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(e)</strong> &nbsp; the location of the buildings and land improvements:
                </div>
                
                <!-- (e)(i) -->
                <div style="margin-left: 55px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(i)</strong> &nbsp; is on the land and not on any easement, right-of-way or neighbouring lands unless there is a registered agreement on title or, in the case of an encroachment into municipal lands or a municipal easement or right of way, the municipality has approved the encroachment in writing; and
                </div>
                
                <!-- (e)(ii) -->
                <div style="margin-left: 55px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(ii)</strong> &nbsp; complies with any restrictive covenant on title and municipal bylaws, regulations and relaxations, or the buildings and improvements are "non-conforming buildings" as defined in the <em>Municipal Government Act</em> (<?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?>);
                </div>
                
                <!-- (f) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(f)</strong> &nbsp; known Material Latent Defects, if any, have been disclosed in writing in this contract; and
                </div>
                
                <!-- (g) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(g)</strong> &nbsp; any government and local authority notices regarding the Property, and lack of permits for any development on the Property, known to the seller have been disclosed in writing in this contract.
                </div>
            </div>

            <!-- 6.2 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>6.2</strong> &nbsp; &nbsp; The representations and warranties in this contract:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; are made as of, and will be true at, the Completion Day; and
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; will survive completion and may be enforced after the Completion Day as long as any legal action is commenced within the time period set by the <em>Limitations Act</em> (<?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?>).
                </div>
            </div>

            <!-- Section 7: DOWER -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        7. &nbsp; &nbsp; DOWER
                    </td>
                </tr>
            </table>

            <!-- 7.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>7.1</strong> &nbsp; &nbsp; The seller represents and warrants to the buyer that no spouse has dower rights in the Property. Otherwise, if dower rights do apply, the seller will:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; have the non-owner spouse sign this contract; and
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; have the completed Dower Consent and Acknowledgment form to be attached to and form part of this contract on or before 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['dower_consent_date'])): ?>
                            <?= date('F j, Y', strtotime($offer['dower_consent_date'])) ?>
                        <?php endif; ?>
                    </span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                        <?php if (!empty($offer['dower_consent_date'])): ?>
                            <?= date('y', strtotime($offer['dower_consent_date'])) ?>
                        <?php endif; ?>
                    </span>
                     (seller to enter an appropriate date).
                </div>
                
                <div style="font-size: 9pt; line-height: 1.5; margin-top: 10px;">
                    If the seller fails to provide the completed Dower Consent and Acknowledgment form by the agreed date, the buyer may void this contract at the buyer's option by giving the seller written notice. The buyer's option expires when the seller delivers the Dower Consent and Acknowledgment form, even if delivered late.
                </div>
            </div>

            <!-- Section 8: CONDITIONS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        8. &nbsp; &nbsp; CONDITIONS
                    </td>
                </tr>
            </table>

            <!-- 8.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>8.1</strong> &nbsp; &nbsp; The seller and buyer will:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; act reasonably and in good faith in trying to satisfy their own conditions, including making reasonable efforts to fulfill them; and
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; pay for any costs related to their own conditions.
                </div>
            </div>

            <!-- 8.2 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>8.2</strong> &nbsp; &nbsp; <strong>Buyer's Conditions</strong>
                </div>
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px; margin-left: 30px;">
                    The buyer's conditions are for the benefit of the buyer and are:
                </div>
                
                <!-- (a) Financing -->
                <?php if ($offer['condition_financing'] === 'yes'): ?>
                <div style="margin-left: 30px; margin-bottom: 12px; font-size: 9pt; line-height: 1.5;">
                    <div style="margin-bottom: 6px;"><strong>(a)</strong> &nbsp; <strong>Financing</strong></div>
                    <div style="margin-left: 25px;">
                        This contract is subject to the buyer securing new financing, not to exceed 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 60px; padding-bottom: 1px; padding-left: 3px;">
                            <?= htmlspecialchars($offer['condition_financing_percent'] ?? '') ?>
                        </span>% of the Purchase Price from a lender of the buyer's choice and with terms satisfactory to the buyer, on or before 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_financing_date'])): ?>
                                <?= date('g:i A', strtotime($offer['condition_financing_date'])) ?>
                            <?php endif; ?>
                        </span>
                        .m. on 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_financing_date'])): ?>
                                <?= date('F j, Y', strtotime($offer['condition_financing_date'])) ?>
                            <?php endif; ?>
                        </span>, 20
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_financing_date'])): ?>
                                <?= date('y', strtotime($offer['condition_financing_date'])) ?>
                            <?php endif; ?>
                        </span>
                        (Condition Day). The seller will cooperate by providing access to the Property on reasonable terms.
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- (b) Property Inspection -->
                <?php if ($offer['condition_inspection'] === 'yes'): ?>
                <div style="margin-left: 30px; margin-bottom: 12px; font-size: 9pt; line-height: 1.5;">
                    <div style="margin-bottom: 6px;"><strong>(b)</strong> &nbsp; <strong>Property Inspection</strong></div>
                    <div style="margin-left: 25px;">
                        This contract is subject to the buyer's satisfaction with a property inspection, conducted by a licensed home inspector, before 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_inspection_date'])): ?>
                                <?= date('g:i A', strtotime($offer['condition_inspection_date'])) ?>
                            <?php endif; ?>
                        </span>
                        :
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px;">
                            <?php if (!empty($offer['condition_inspection_date'])): ?>
                                <?= date('i', strtotime($offer['condition_inspection_date'])) ?>
                            <?php endif; ?>
                        </span>
                        .m. on 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_inspection_date'])): ?>
                                <?= date('F j, Y', strtotime($offer['condition_inspection_date'])) ?>
                            <?php endif; ?>
                        </span>, 20
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_inspection_date'])): ?>
                                <?= date('y', strtotime($offer['condition_inspection_date'])) ?>
                            <?php endif; ?>
                        </span>
                         (Condition Day). The seller will cooperate by providing access to the Property on reasonable terms.
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- (c) Sale of Buyer's Property -->
                <?php if ($offer['condition_sale_buyer_property'] === 'yes'): ?>
                <div style="margin-left: 30px; margin-bottom: 12px; font-size: 9pt; line-height: 1.5;">
                    <div style="margin-bottom: 6px;"><strong>(c)</strong> &nbsp; <strong>Sale of Buyer's Property</strong></div>
                    <div style="margin-left: 25px;">
                        This contract is subject to the sale of the buyer's property before 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_sale_date'])): ?>
                                <?= date('g:i A', strtotime($offer['condition_sale_date'])) ?>
                            <?php endif; ?>
                        </span>:
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px;">
                            <?php if (!empty($offer['condition_sale_date'])): ?>
                                <?= date('i', strtotime($offer['condition_sale_date'])) ?>
                            <?php endif; ?>
                        </span>
                        .m. on 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_sale_date'])): ?>
                                <?= date('F j, Y', strtotime($offer['condition_sale_date'])) ?>
                            <?php endif; ?>
                        </span>, 20
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_sale_date'])): ?>
                                <?= date('y', strtotime($offer['condition_sale_date'])) ?>
                            <?php endif; ?>
                        </span>
                         (Condition Day), on the terms in the Sale of Buyer's Property Schedule, selected as attached in clause 9.1.
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- (d) Additional Buyer's Conditions -->
                <div style="margin-left: 30px; margin-bottom: 12px; font-size: 9pt; line-height: 1.5;">
                    <div style="margin-bottom: 6px;"><strong>(d)</strong> &nbsp; <strong>Additional Buyer's Conditions</strong></div>
                    <div style="margin-left: 25px;">
                        <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px; padding: 2px 0;">
                            <?= nl2br(htmlspecialchars($offer['condition_additional'] ?? '')) ?>
                        </div>
                        <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                        <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                        <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                        <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                        <div style="margin-top: 10px;">
                            before 
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                                <?php if (!empty($offer['condition_additional_date'])): ?>
                                    <?= date('g:i A', strtotime($offer['condition_additional_date'])) ?>
                                <?php endif; ?>
                            </span>:
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px;">
                                <?php if (!empty($offer['condition_additional_date'])): ?>
                                    <?= date('i', strtotime($offer['condition_additional_date'])) ?>
                                <?php endif; ?>
                            </span>
                            .m. on 
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                                <?php if (!empty($offer['condition_additional_date'])): ?>
                                    <?= date('F j, Y', strtotime($offer['condition_additional_date'])) ?>
                                <?php endif; ?>
                            </span>, 20
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                                <?php if (!empty($offer['condition_additional_date'])): ?>
                                    <?= date('y', strtotime($offer['condition_additional_date'])) ?>
                                <?php endif; ?>
                            </span>
                             (Condition Day).
                        </div>
                    </div>
                </div>
            </div>

            <!-- 8.3 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>8.3</strong> &nbsp; &nbsp; <strong>Seller's Conditions</strong>
                </div>
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px; margin-left: 30px;">
                    The seller's conditions are for the benefit of the seller and are:
                </div>
                <div style="margin-left: 30px;">
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px; padding: 2px 0;">
                        <?= nl2br(htmlspecialchars($offer['condition_seller'] ?? '')) ?>
                    </div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="margin-top: 10px;">
                        before 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_seller_date'])): ?>
                                <?= date('g:i A', strtotime($offer['condition_seller_date'])) ?>
                            <?php endif; ?>
                        </span>:
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px;">
                            <?php if (!empty($offer['condition_seller_date'])): ?>
                                <?= date('i', strtotime($offer['condition_seller_date'])) ?>
                            <?php endif; ?>
                        </span>
                        .m. on 
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_seller_date'])): ?>
                                <?= date('F j, Y', strtotime($offer['condition_seller_date'])) ?>
                            <?php endif; ?>
                        </span>, 20
                        <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 40px; padding-bottom: 1px; padding-left: 3px; margin: 0 3px;">
                            <?php if (!empty($offer['condition_seller_date'])): ?>
                                <?= date('y', strtotime($offer['condition_seller_date'])) ?>
                            <?php endif; ?>
                        </span>
                         (Condition Day).
                    </div>
                </div>
            </div>

            <!-- 8.4 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>8.4</strong> &nbsp; &nbsp; <strong>Condition Notices</strong>
                </div>
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px; margin-left: 30px;">
                    Each party will give the other written notice that:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; a condition is unilaterally waived or satisfied on or before its Condition Day. If not, this contract will end after the time indicated for that Condition Day; or
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; a condition will not be waived or satisfied prior to its Condition Day. This contract will end upon that notice being given.
                </div>
            </div>

            <!-- Section 9: ATTACHMENTS AND ADDITIONAL TERMS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        9. &nbsp; &nbsp; ATTACHMENTS AND ADDITIONAL TERMS
                    </td>
                </tr>
            </table>

            <!-- 9.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px;">
                    <strong>9.1</strong> &nbsp; &nbsp; The selected documents are attached to and form part of this contract:
                </div>
                
                <div style="margin-left: 30px; font-size: 9pt; line-height: 1.8;">
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Financing Schedule (Seller Financing, Mortgage Assumption, Other Value)
                    </div>
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Tenancy Schedule
                    </div>
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Manufactured Home Schedule
                    </div>
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Sale of Buyer's Property Schedule
                    </div>
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Addendum
                    </div>
                    <div style="margin-bottom: 5px;">
                        <span style="display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 8px; vertical-align: middle;"></span>
                        Other <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 500px; padding-bottom: 1px; margin-left: 3px;"></span>
                    </div>
                </div>
            </div>

            <!-- 9.2 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>9.2</strong> &nbsp; &nbsp; Other terms:
                </div>
                
                <div style="margin-left: 30px;">
                    <?php if (!empty($offer['additional_terms'])): ?>
                    <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                        <?= nl2br(htmlspecialchars($offer['additional_terms'])) ?>
                    </div>
                    <?php else: ?>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <div style="border-bottom: 1px solid #000; min-height: 18px; margin-bottom: 8px;"></div>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (!empty($offer['tenancy_buyer_response'])): ?>
            <!-- 9.3: Buyer's Response to Tenancy Request -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>9.3</strong> &nbsp; &nbsp; Buyer's Response to Tenancy Request:
                </div>
                
                <div style="margin-left: 30px;">
                    <?php if ($offer['tenancy_buyer_response'] === 'agree'): ?>
                    <div style="font-size: 9pt; line-height: 1.5;">
                        The buyer agrees to assume existing tenancy as requested by seller.
                    </div>
                    <?php elseif ($offer['tenancy_buyer_response'] === 'vacant'): ?>
                    <div style="font-size: 9pt; line-height: 1.5;">
                        The buyer requests vacant possession on closing.
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Section 10: CLOSING PROCESS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        10. &nbsp; &nbsp; CLOSING PROCESS
                    </td>
                </tr>
            </table>

            <!-- Closing Documents Header -->
            <div style="font-size: 9pt; font-weight: bold; margin-bottom: 10px;">
                Closing Documents
            </div>

            <!-- 10.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.1</strong> &nbsp; &nbsp; The seller or seller's lawyer will deliver normal closing documents to the buyer or buyer's lawyer upon reasonable trust conditions consistent with the terms of this contract, including delivery within a reasonable time before the Completion Day to allow for confirmation of registration of documents at the Land Titles Office, obtain the advance of mortgage financing and verify the transfer of other value items.
                </div>
            </div>

            <!-- 10.2 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.2</strong> &nbsp; &nbsp; Closing documents will include an RPR showing the current improvements on the Property according to the Property's governing Association Manual of Standard Practice, with evidence of municipal compliance or non-conformance and confirming the seller's warranties about the land and buildings. This obligation will not apply if there are no structures on the land. The buyer or buyer's lawyer must have a reasonable time to review the RPR prior to submitting the transfer documents to the Land Titles Office.
                </div>
            </div>

            <!-- Payment of Costs Header -->
            <div style="font-size: 9pt; font-weight: bold; margin: 15px 0 10px 0;">
                Payment of Costs
            </div>

            <!-- 10.3 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.3</strong> &nbsp; &nbsp; The buyer will pay the Purchase Price by lawyer's trust cheque or bank draft.
                </div>
            </div>

            <!-- 10.4 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.4</strong> &nbsp; &nbsp; Items such as real estate property taxes, local improvement fees, utilities, rents, security deposits, statutory interest on security deposits, mortgage interest and homeowner association fees will be the seller's responsibility for the entire Completion Day and thereafter assumed by the buyer.
                </div>
            </div>

            <!-- 10.5 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.5</strong> &nbsp; &nbsp; The seller's lawyer may use the Purchase Price to pay and discharge all of the seller's financial obligations related to the Property. The seller's lawyer will provide the buyer's lawyer with evidence of all discharges including, where required, a certified copy of the certificate of title, within a reasonable time after Completion Day.
                </div>
            </div>

            <!-- 10.6 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.6</strong> &nbsp; &nbsp; If the seller has entered into a written service agreement with a real estate brokerage, the seller instructs the seller's lawyer to honour the terms of that agreement, including the Fee and other costs payable to the seller's brokerage.
                </div>
            </div>

            <!-- 10.7 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.7</strong> &nbsp; &nbsp; The seller will pay the costs to prepare the closing documents, including an RPR where required, costs to end an existing tenancy of the Property and provide vacant possession to the buyer, and costs to prepare, register and discharge any seller's caveat based on this contract.
                </div>
            </div>

            <!-- 10.8 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.8</strong> &nbsp; &nbsp; The buyer will pay the costs to prepare, register and discharge any buyer's caveat based on this contract and to register the transfer of land.
                </div>
            </div>

            <!-- Closing Day Delays Header -->
            <div style="font-size: 9pt; font-weight: bold; margin: 15px 0 10px 0;">
                Closing Day Delays
            </div>

            <!-- 10.9 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>10.9</strong> &nbsp; &nbsp; If the seller fails to deliver the closing documents in accordance with clause 10.1 or 10.2, then:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; the buyer's payment of the Purchase Price is deferred until the buyer or the buyer's lawyer has received the closing documents and has a reasonable time to review and register them, obtain the advance of mortgage financing and verify the transfer of other value items; and
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; if the buyer is willing and able to close in accordance with this contract and wants to take possession of the Property, then the seller will give the buyer possession upon reasonable terms which will include the payment of late interest only on the amount of mortgage being obtained by the buyer at the interest rate of that mortgage.
                </div>
            </div>

            <!-- 10.10 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 8px;">
                    <strong>10.10</strong> &nbsp; &nbsp; If the seller has complied with clauses 10.1 and 10.2 but the buyer is not able to close in accordance with this contract, then:
                </div>
                
                <!-- (a) -->
                <div style="margin-left: 30px; margin-bottom: 6px; font-size: 9pt; line-height: 1.5;">
                    <strong>(a)</strong> &nbsp; the seller may, but is not obligated to, accept late payment of the Purchase Price and give the buyer possession upon reasonable terms; and
                </div>
                
                <!-- (b) -->
                <div style="margin-left: 30px; margin-bottom: 8px; font-size: 9pt; line-height: 1.5;">
                    <strong>(b)</strong> &nbsp; if the seller agrees to accept late payment of the Purchase Price and, whether or not possession is granted, the buyer will pay late interest at the prime lending rate of the ATB Financial at the Completion Day plus 3% calculated daily from and including the Completion Day to (but excluding) the day the seller is paid in full. Payment received after 12 noon on any day will be payment as of the next Business Day.
                </div>
            </div>

            <!-- 10.11 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>10.11</strong> &nbsp; &nbsp; The seller and buyer will instruct their lawyers to follow the Western Law Societies Conveyancing Protocol in the closing of this transaction, if appropriate.
                </div>
            </div>

            <!-- Section 11: INSURANCE -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        11. &nbsp; &nbsp; INSURANCE
                    </td>
                </tr>
            </table>

            <!-- 11.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>11.1</strong> &nbsp; &nbsp; The seller bears the risk of loss or damage to the Property until the Purchase Price is paid. If such loss or damage occurs before the Purchase Price is paid, any insurance proceeds will be held in trust for the seller and buyer based on their interests.
                </div>
            </div>

            <!-- Section 12: REMEDIES -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        12. &nbsp; &nbsp; REMEDIES
                    </td>
                </tr>
            </table>

            <!-- 12.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>12.1</strong> &nbsp; &nbsp; If the seller fails or refuses to complete this contract for any other party may seek all remedies, such as claims for deposits and damages, and reasonable costs including legal fees and disbursements on a solicitor/client full indemnity basis.
                </div>
            </div>

            <!-- 12.2 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>12.2</strong> &nbsp; &nbsp; On buyer default, if the seller must seek remedies on the Property, a proof of the Property to regain possession of the Property, the seller may seek costs and other remedies.
                </div>
            </div>

            <!-- 12.3 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>12.3</strong> &nbsp; &nbsp; The seller and buyer agree that the Property is unique. On seller default, the buyer may make a claim for specific performance and other remedies.
                </div>
            </div>

            <!-- Section 13: NOTICE AND DOCUMENTS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        13. &nbsp; &nbsp; NOTICE AND DOCUMENTS
                    </td>
                </tr>
            </table>

            <!-- 13.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>13.1</strong> &nbsp; &nbsp; A notice under this contract means a written document, including notices required by this contract, and this contract when accepted.
                </div>
            </div>

            <!-- 13.2 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>13.2</strong> &nbsp; &nbsp; A notice is effective at the time the document is delivered in person or sent by fax or email.
                </div>
            </div>

            <!-- 13.3 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>13.3</strong> &nbsp; &nbsp; Giving notice means the document is transmitted by one of these methods, and regardless of the method, the notice document is recognized as an original document.
                </div>
            </div>

            <!-- 13.4 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>13.4</strong> &nbsp; &nbsp; For documents having a signature, an electronic signature, as defined in the <em>Electronic Transactions Act</em> (<?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?>), or a digitized signature will have the same force as an ink signature.
                </div>
            </div>

            <!-- Section 14: AUTHORIZATION -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        14. &nbsp; &nbsp; AUTHORIZATION
                    </td>
                </tr>
            </table>

            <!-- 14.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px;">
                    <strong>14.1</strong> &nbsp; &nbsp; The seller and buyer may each authorize a representative to send and receive notices as described above. Once authorized, notices will be effective upon being delivered in person or sent by fax or email to the authorized representative.
                </div>
                
                <table style="width: 100%; border-collapse: collapse; font-size: 9pt;">
                    <tr>
                        <td style="width: 50%; vertical-align: top; padding-right: 20px;">
                            <div style="margin-bottom: 8px;">The seller authorizes:</div>
                            <div style="font-weight: bold; margin-bottom: 10px;">Seller's Brokerage:</div>
                            <div style="margin-bottom: 5px;">Name: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                            <div style="margin-bottom: 5px;">Address: <span style="display: inline-block; border-bottom: 1px solid #000; width: 265px;"></span></div>
                            <div style="font-weight: bold; margin: 10px 0 5px 0;">Brokerage Representative:</div>
                            <div style="margin-bottom: 5px;">Name: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                            <div style="margin-bottom: 5px;">Phone: <span style="display: inline-block; border-bottom: 1px solid #000; width: 275px;"></span></div>
                            <div style="margin-bottom: 5px;">Fax: <span style="display: inline-block; border-bottom: 1px solid #000; width: 290px;"></span></div>
                            <div style="margin-bottom: 5px;">Email: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                        </td>
                        <td style="width: 50%; vertical-align: top; padding-left: 20px; border-left: 1px solid #ddd;">
                            <div style="margin-bottom: 8px;">The buyer authorizes:</div>
                            <div style="font-weight: bold; margin-bottom: 10px;">Buyer's Brokerage:</div>
                            <div style="margin-bottom: 5px;">Name: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                            <div style="margin-bottom: 5px;">Address: <span style="display: inline-block; border-bottom: 1px solid #000; width: 265px;"></span></div>
                            <div style="font-weight: bold; margin: 10px 0 5px 0;">Brokerage Representative:</div>
                            <div style="margin-bottom: 5px;">Name: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                            <div style="margin-bottom: 5px;">Phone: <span style="display: inline-block; border-bottom: 1px solid #000; width: 275px;"></span></div>
                            <div style="margin-bottom: 5px;">Fax: <span style="display: inline-block; border-bottom: 1px solid #000; width: 290px;"></span></div>
                            <div style="margin-bottom: 5px;">Email: <span style="display: inline-block; border-bottom: 1px solid #000; width: 280px;"></span></div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- 14.2 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 5px;">
                    <strong>14.2</strong> &nbsp; &nbsp; If the seller or buyer does not authorize a brokerage, then:
                </div>
                <div style="margin-left: 30px; font-size: 9pt;">
                    <div>The seller authorizes: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 500px;"></span></div>
                    <div style="margin-top: 5px;">The buyer authorizes: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 500px;"></span></div>
                </div>
            </div>

            <!-- 14.3 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>14.3</strong> &nbsp; &nbsp; If the authorization information changes, the seller and buyer agree to give written notice to the other party as soon as the change is known and to send that future notices be sent to the proper person and place.
                </div>
            </div>

            <!-- Section 15: CONFIRMATION OF CONTRACT TERMS -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        15. &nbsp; &nbsp; CONFIRMATION OF CONTRACT TERMS
                    </td>
                </tr>
            </table>

            <!-- 15.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px;">
                    <strong>15.1</strong> &nbsp; &nbsp; The seller and buyer confirm that this contract sets out all the rights and obligations they intend for the purchase and sale of the Property and that:
                </div>
                
                <div style="margin-left: 30px; font-size: 9pt; line-height: 1.5;">
                    <div style="margin-bottom: 6px;">
                        <strong>(a)</strong> &nbsp; this contract is the entire agreement between them; and
                    </div>
                    <div style="margin-bottom: 8px;">
                        <strong>(b)</strong> &nbsp; unless expressly made part of this contract, in writing:
                    </div>
                    <div style="margin-left: 25px; margin-bottom: 6px;">
                        <strong>(i)</strong> &nbsp; verbal or written collateral or side agreements or representations or warranties made by either the seller or buyer, or the seller's or buyer's brokerage or agent, have not and will not be relied on and are not part of this contract; and
                    </div>
                    <div style="margin-left: 25px; margin-bottom: 10px;">
                        <strong>(ii)</strong> &nbsp; pre-contractual representations or warranties, howsoever made, that induced either the seller or buyer into making this contract are of no legal force or effect.
                    </div>
                </div>

                <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-top: 15px;">
                    <tr>
                        <td style="width: 50%;">
                            Seller initials <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 200px;"></span>
                        </td>
                        <td style="width: 50%;">
                            Buyer initials <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 200px;"></span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Section 16: LEGAL OBLIGATIONS BEGIN -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        16. &nbsp; &nbsp; LEGAL OBLIGATIONS BEGIN
                    </td>
                </tr>
            </table>

            <!-- 16.1 -->
            <div style="margin-bottom: 20px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>16.1</strong> &nbsp; &nbsp; The legal obligations in this contract begin when the accepted contract is delivered in person or sent by fax or email. The obligations bind the seller and buyer as well as their heirs, administrators, executors, successors and assigns.
                </div>
            </div>

            <!-- Section 17: OFFER -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        17. &nbsp; &nbsp; OFFER
                    </td>
                </tr>
            </table>

            <!-- 17.1 -->
            <div style="margin-bottom: 10px;">
                <div style="font-size: 9pt; line-height: 1.5;">
                    <strong>17.1</strong> &nbsp; &nbsp; The buyer offers to buy the Property according to the terms of this contract.
                </div>
            </div>

            <!-- 17.2 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px;">
                    <strong>17.2</strong> &nbsp; &nbsp; This offer/counter offer will be open for written acceptance until 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['expires_at'])): ?>
                            <?= date('g:i A', strtotime($offer['expires_at'])) ?>
                        <?php endif; ?>
                    </span>
                    .m. on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['expires_at'])): ?>
                            <?= date('F j, Y', strtotime($offer['expires_at'])) ?>
                        <?php endif; ?>
                    </span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['expires_at'])): ?>
                            <?= date('y', strtotime($offer['expires_at'])) ?>
                        <?php endif; ?>
                    </span>.
                </div>
                
                <div style="font-size: 9pt; margin-bottom: 10px;">
                    Signed and dated at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['buyer_signed_location'])): ?>
                            <?= htmlspecialchars($offer['buyer_signed_location']) ?>
                        <?php endif; ?>
                    </span>, 
                    <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_hour)): ?>
                            <?= $buyer_signed_hour ?>
                        <?php endif; ?>
                    </span>:
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 30px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_minute)): ?>
                            <?= str_pad($buyer_signed_minute, 2, '0', STR_PAD_LEFT) ?>
                        <?php endif; ?>
                    </span>
                    <?php if (isset($buyer_signed_ampm)): ?>
                        <?= strtolower($buyer_signed_ampm) ?>
                    <?php else: ?>
                        .m.
                    <?php endif; ?>
                    on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_month) && isset($buyer_signed_day)): ?>
                            <?= $buyer_signed_month ?> <?= $buyer_signed_day ?>
                        <?php endif; ?>
                    </span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_year)): ?>
                            <?= substr($buyer_signed_year, -2) ?>
                        <?php endif; ?>
                    </span>.
                </div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin: 15px 0;">
                    <tr>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;">
                                <?php if (!empty($offer['buyer_signature'])): ?>
                                    <img src="../../<?= htmlspecialchars($offer['buyer_signature']) ?>" alt="Buyer Signature" style="max-width: 200px; height: auto;">
                                <?php endif; ?>
                            </div>
                        </td>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 34%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Buyer Signature</td>
                        <td style="padding: 2px 5px;">Witness Signature</td>
                        <td style="padding: 2px 5px;">Witness Name (print)</td>
                    </tr>
                </table>

                <div style="font-size: 9pt; margin: 15px 0 10px 0;">
                    Signed and dated at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (!empty($offer['buyer_signed_location'])): ?>
                            <?= htmlspecialchars($offer['buyer_signed_location']) ?>
                        <?php endif; ?>
                    </span>, 
                    <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_hour)): ?>
                            <?= $buyer_signed_hour ?>
                        <?php endif; ?>
                    </span>:
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 30px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_minute)): ?>
                            <?= str_pad($buyer_signed_minute, 2, '0', STR_PAD_LEFT) ?>
                        <?php endif; ?>
                    </span>
                    <?php if (isset($buyer_signed_ampm)): ?>
                        <?= strtolower($buyer_signed_ampm) ?>
                    <?php else: ?>
                        .m.
                    <?php endif; ?>
                    on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_month) && isset($buyer_signed_day)): ?>
                            <?= $buyer_signed_month ?> <?= $buyer_signed_day ?>
                        <?php endif; ?>
                    </span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;">
                        <?php if (isset($buyer_signed_year)): ?>
                            <?= substr($buyer_signed_year, -2) ?>
                        <?php endif; ?>
                    </span>.
                </div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin-bottom: 20px;">
                    <tr>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 34%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Buyer Signature</td>
                        <td style="padding: 2px 5px;">Witness Signature</td>
                        <td style="padding: 2px 5px;">Witness Name (print)</td>
                    </tr>
                </table>
            </div>

            <!-- Section 18: ACCEPTANCE -->
            <table style="width: 100%; margin: 20px 0 15px 0; border-collapse: collapse;">
                <tr>
                    <td style="background: #000; color: #fff; padding: 4px 10px; font-weight: bold; font-size: 10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        18. &nbsp; &nbsp; ACCEPTANCE
                    </td>
                </tr>
            </table>

            <!-- 18.1 -->
            <div style="margin-bottom: 15px;">
                <div style="font-size: 9pt; line-height: 1.5; margin-bottom: 10px;">
                    <strong>18.1</strong> &nbsp; &nbsp; The seller agrees to sell the Property according to the terms of this contract.
                </div>
                
                <div style="font-size: 9pt; margin-bottom: 10px;">
                    Signed and dated at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 
                    <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;"></span>:
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 30px; padding-bottom: 1px; padding-left: 3px;"></span>
                    .m. on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;"></span>.
                </div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin: 15px 0;">
                    <tr>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;">
                                <?php if (!empty($offer['seller_signature'])): ?>
                                    <img src="../../<?= htmlspecialchars($offer['seller_signature']) ?>" alt="Seller Signature" style="max-width: 200px; height: auto;">
                                <?php endif; ?>
                            </div>
                        </td>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 34%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Seller Signature</td>
                        <td style="padding: 2px 5px;">Witness Signature</td>
                        <td style="padding: 2px 5px;">Witness Name (print)</td>
                    </tr>
                </table>

                <div style="font-size: 9pt; margin: 15px 0 10px 0;">
                    Signed and dated at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 
                    <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;"></span>:
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 30px; padding-bottom: 1px; padding-left: 3px;"></span>
                    .m. on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;"></span>.
                </div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin-bottom: 20px;">
                    <tr>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 33%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 34%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Seller Signature</td>
                        <td style="padding: 2px 5px;">Witness Signature</td>
                        <td style="padding: 2px 5px;">Witness Name (print)</td>
                    </tr>
                </table>

                <!-- Non-owner spouse signature -->
                <div style="font-size: 9pt; font-weight: bold; margin: 20px 0 10px 0;">
                    Non-owner spouse signature (when dower rights apply):
                </div>

                <div style="font-size: 9pt; margin: 10px 0;">
                    Signed and dated at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 
                    <?= htmlspecialchars(getStateName($offer['property_state'] ?? 'AB')) ?> at 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 50px; padding-bottom: 1px; padding-left: 3px;"></span>:
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 30px; padding-bottom: 1px; padding-left: 3px;"></span>
                    .m. on 
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px; padding-bottom: 1px; padding-left: 3px;"></span>, 20
                    <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 25px; padding-bottom: 1px; padding-left: 3px;"></span>.
                </div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin: 15px 0 30px 0;">
                    <tr>
                        <td style="width: 50%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 50%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Non-Owner Spouse Signature</td>
                        <td style="padding: 2px 5px;">Non-Owner Spouse Name (print)</td>
                    </tr>
                </table>

                <table style="width: 100%; border-collapse: separate; border-spacing: 10px 0; font-size: 9pt; margin-bottom: 20px;">
                    <tr>
                        <td style="width: 50%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 20px 5px 5px 5px; min-height: 40px;"></div>
                        </td>
                        <td style="width: 50%; padding: 0; vertical-align: bottom;">
                            <div style="border-bottom: 1px solid #000; padding: 5px; min-height: 40px;"></div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 5px;">Witness Signature</td>
                        <td style="padding: 2px 5px;">Witness Name (print)</td>
                    </tr>
                </table>
            </div>

            <!-- Additional Information -->
            <div style="font-size: 9pt; font-weight: bold; margin: 30px 0 15px 0;">
                The following is for information purposes and has no effect on the contract's terms:
            </div>

            <!-- REJECTION -->
            <div style="font-size: 9pt; font-weight: bold; margin: 15px 0 10px 0;">
                REJECTION
            </div>
            <div style="font-size: 9pt; margin-bottom: 15px;">
                I do not accept this offer/counter offer. No counter offer is being made.
            </div>
            
            <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 20px;">
                <tr>
                    <td style="width: 50%; padding-right: 10px;">
                        Date: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"></span>
                    </td>
                    <td style="width: 50%; padding-left: 10px;">
                        Date: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 10px 10px 0 0;">
                        Seller: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"></span>
                    </td>
                    <td style="padding: 10px 0 0 10px;">
                        Buyer: <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"></span>
                    </td>
                </tr>
            </table>

            <!-- CONVEYANCING INFORMATION -->
            <div style="font-size: 9pt; font-weight: bold; margin: 30px 0 15px 0;">
                CONVEYANCING INFORMATION
            </div>

            <table style="width: 100%; border-collapse: collapse; font-size: 9pt;">
                <tr>
                    <td style="width: 50%; vertical-align: top; padding-right: 20px;">
                        <div style="font-weight: bold; margin-bottom: 10px;">Seller's Information:</div>
                        <div style="margin-bottom: 5px;">Address <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"><?php if (!empty($offer['seller_address'])): ?><?= htmlspecialchars($offer['seller_address']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px;">Phone <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px;"><?php if (!empty($offer['seller_phone'])): ?><?= htmlspecialchars($offer['seller_phone']) ?><?php endif; ?></span> Fax <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px;"></span></div>
                        <div style="margin-bottom: 5px;">Email <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 260px;"><?php if (!empty($offer['seller_email'])): ?><?= htmlspecialchars($offer['seller_email']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px;">Lawyer Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 210px;"><?php if (!empty($offer['seller_lawyer_name'])): ?><?= htmlspecialchars($offer['seller_lawyer_name']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Firm <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"><?php if (!empty($offer['seller_lawyer_firm'])): ?><?= htmlspecialchars($offer['seller_lawyer_firm']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Address <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 230px;"><?php if (!empty($offer['seller_lawyer_address'])): ?><?= htmlspecialchars($offer['seller_lawyer_address']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Phone <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 110px;"><?php if (!empty($offer['seller_lawyer_phone'])): ?><?= htmlspecialchars($offer['seller_lawyer_phone']) ?><?php endif; ?></span> Fax <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px;"></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Email <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 230px;"><?php if (!empty($offer['seller_lawyer_email'])): ?><?= htmlspecialchars($offer['seller_lawyer_email']) ?><?php endif; ?></span></div>
                    </td>
                    <td style="width: 50%; vertical-align: top; padding-left: 20px; border-left: 1px solid #ddd;">
                        <div style="font-weight: bold; margin-bottom: 10px;">Buyer's Information:</div>
                        <div style="margin-bottom: 5px;">Address <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"><?php if (!empty($offer['buyer_address'])): ?><?= htmlspecialchars($offer['buyer_address']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px;">Phone <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 150px;"><?php if (!empty($offer['buyer_phone'])): ?><?= htmlspecialchars($offer['buyer_phone']) ?><?php endif; ?></span> Fax <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 100px;"></span></div>
                        <div style="margin-bottom: 5px;">Email <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 260px;"><?php if (!empty($offer['buyer_email'])): ?><?= htmlspecialchars($offer['buyer_email']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px;">Lawyer Name <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 210px;"><?php if (!empty($offer['buyer_lawyer_name'])): ?><?= htmlspecialchars($offer['buyer_lawyer_name']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Firm <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 250px;"><?php if (!empty($offer['buyer_lawyer_firm'])): ?><?= htmlspecialchars($offer['buyer_lawyer_firm']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Address <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 230px;"><?php if (!empty($offer['buyer_lawyer_address'])): ?><?= htmlspecialchars($offer['buyer_lawyer_address']) ?><?php endif; ?></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Phone <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 110px;"><?php if (!empty($offer['buyer_lawyer_phone'])): ?><?= htmlspecialchars($offer['buyer_lawyer_phone']) ?><?php endif; ?></span> Fax <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 80px;"></span></div>
                        <div style="margin-bottom: 5px; margin-left: 20px;">Email <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 230px;"><?php if (!empty($offer['buyer_lawyer_email'])): ?><?= htmlspecialchars($offer['buyer_lawyer_email']) ?><?php endif; ?></span></div>
                    </td>
                </tr>
            </table>

        </div>
                    </div>
                </div>

    <!-- Footer -->
    <footer class="footer-light">
        <div class="container foot__top">
            <div class="foot__brand">
                <a class="brand" href="../../index.php">
                    <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high" />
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

    <script src="../../js/index.js"></script>
    <script>
        // Print Document Function
        function printDocument() {
            // Show alert with instructions
            const userConfirmed = confirm(
                'PDF로 저장하기 전에:\n\n' +
                '1. 인쇄 대화상자가 열리면\n' +
                '2. "추가 설정" 또는 "설정"을 클릭하세요\n' +
                '3. "헤더 및 푸터" 옵션을 끄기(OFF)로 설정하세요\n' +
                '4. 그런 다음 PDF로 저장하세요\n\n' +
                '계속하시겠습니까?'
            );
            
            if (userConfirmed) {
                window.print();
            }
        }
        
        // Signature Pad JavaScript
        const canvas = document.getElementById('signatureCanvas');
        if (canvas) {
            const ctx = canvas.getContext('2d');
            let isDrawing = false;
            let hasSignature = false;
            
            // Set canvas size to match display size
            function resizeCanvas() {
                const rect = canvas.getBoundingClientRect();
                canvas.width = rect.width;
                canvas.height = rect.height;
            }
            resizeCanvas();
            window.addEventListener('resize', resizeCanvas);
            
            // Drawing functions
            function startDrawing(e) {
                isDrawing = true;
                const rect = canvas.getBoundingClientRect();
                const x = (e.clientX || e.touches[0].clientX) - rect.left;
                const y = (e.clientY || e.touches[0].clientY) - rect.top;
                ctx.beginPath();
                ctx.moveTo(x, y);
            }
            
            function draw(e) {
                if (!isDrawing) return;
                e.preventDefault();
                const rect = canvas.getBoundingClientRect();
                const x = (e.clientX || e.touches[0].clientX) - rect.left;
                const y = (e.clientY || e.touches[0].clientY) - rect.top;
                
                ctx.lineWidth = 2;
                ctx.lineCap = 'round';
                ctx.strokeStyle = '#000';
                ctx.lineTo(x, y);
                ctx.stroke();
                
                hasSignature = true;
                updateSubmitButton();
            }
            
            function stopDrawing() {
                isDrawing = false;
            }
            
            // Mouse events
            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseout', stopDrawing);
            
            // Touch events
            canvas.addEventListener('touchstart', startDrawing);
            canvas.addEventListener('touchmove', draw);
            canvas.addEventListener('touchend', stopDrawing);
            
            // Clear signature
            window.clearSignature = function() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                hasSignature = false;
                updateSubmitButton();
            };
            
            // Update submit button state
            function updateSubmitButton() {
                const submitBtn = document.getElementById('submitOfferBtn');
                const statusDiv = document.getElementById('signatureStatus');
                
                if (hasSignature) {
                    submitBtn.disabled = false;
                    statusDiv.className = 'signature-status completed';
                    statusDiv.innerHTML = '✅ Signature completed. You can now submit the offer.';
                } else {
                    submitBtn.disabled = true;
                    statusDiv.className = 'signature-status pending';
                    statusDiv.innerHTML = '⚠️ The submit button will be enabled once you complete your signature.';
                }
            }
            
            // Submit offer
            window.submitOffer = function() {
                if (!hasSignature) {
                    alert('Please complete your signature first.');
                    return;
                }
                
                if (!confirm('Do you want to submit this offer? You cannot modify it after submission.')) {
                    return;
                }
                
                // Get signature as base64
                const signatureData = canvas.toDataURL();
                
                // Send to server
                const submitBtn = document.getElementById('submitOfferBtn');
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle></svg> Submitting...';
                
                fetch('submit_offer_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        offer_id: <?= $offer_id ?>,
                        signature: signatureData
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Offer submitted successfully!');
                        window.location.href = 'offers.php';
                    } else {
                        alert('Error: ' + (data.message || 'Failed to submit offer.'));
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg> Submit Offer';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while submitting the offer.');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg> Submit Offer';
                });
            };
        }
        
        // Seller action functions
        let sellerSignaturePad = null;
        
        function showAcceptConfirm() {
            // Hide the options and show signature section
            const actionSection = document.getElementById('sellerActionSection');
            
            actionSection.innerHTML = `
                <h3 style="text-align: center; font-size: 14pt; margin-bottom: 20px; margin-top: 30px;">ACCEPTANCE - SELLER'S SIGNATURE REQUIRED</h3>
                
                <div style="max-width: 700px; margin: 0 auto; padding: 30px; border: 2px solid #333; background: white;">
                    <p style="text-align: center; margin-bottom: 25px; font-size: 10pt; line-height: 1.6;">
                        By signing below, you hereby accept the foregoing Offer on the terms and conditions as stated 
                        and agree to complete the sale of the Property to the Buyer.
                    </p>
                    
                    <div style="margin-bottom: 20px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 10px; font-size: 10pt;">Seller's Signature:</label>
                        <canvas id="sellerSignatureCanvas" style="border: 2px solid #333; width: 100%; height: 150px; cursor: crosshair; background: #fafafa;"></canvas>
        </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: center; margin-top: 20px;">
                        <button type="button" id="clearSellerSig" style="padding: 10px 20px; background: white; border: 1px solid #666; border-radius: 4px; cursor: pointer; font-size: 10pt;">
                            Clear Signature
                        </button>
                        <button type="button" id="submitAccept" disabled style="padding: 10px 30px; background: #10b981; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; font-size: 10pt;">
                            Submit Acceptance
                        </button>
                        <button type="button" onclick="location.reload()" style="padding: 10px 20px; background: white; border: 1px solid #666; border-radius: 4px; cursor: pointer; font-size: 10pt;">
                            Cancel
                        </button>
    </div>

                    <p id="sellerSigStatus" style="text-align: center; margin-top: 15px; font-size: 9pt; color: #666;">
                        ⚠️ Please sign above to enable the submit button.
                    </p>
                </div>
            `;
            
            // Initialize signature pad
            setTimeout(() => {
                const canvas = document.getElementById('sellerSignatureCanvas');
                const ctx = canvas.getContext('2d');
                
                // Set canvas size
                canvas.width = canvas.offsetWidth;
                canvas.height = 150;
                
                let isDrawing = false;
                let lastX = 0;
                let lastY = 0;
                
                canvas.addEventListener('mousedown', (e) => {
                    isDrawing = true;
                    const rect = canvas.getBoundingClientRect();
                    lastX = e.clientX - rect.left;
                    lastY = e.clientY - rect.top;
                });
                
                canvas.addEventListener('mousemove', (e) => {
                    if (!isDrawing) return;
                    
                    const rect = canvas.getBoundingClientRect();
                    const x = e.clientX - rect.left;
                    const y = e.clientY - rect.top;
                    
                    ctx.beginPath();
                    ctx.moveTo(lastX, lastY);
                    ctx.lineTo(x, y);
                    ctx.strokeStyle = '#000';
                    ctx.lineWidth = 2;
                    ctx.lineCap = 'round';
                    ctx.stroke();
                    
                    lastX = x;
                    lastY = y;
                    
                    updateSellerSubmitButton();
                });
                
                canvas.addEventListener('mouseup', () => {
                    isDrawing = false;
                });
                
                canvas.addEventListener('mouseleave', () => {
                    isDrawing = false;
                });
                
                // Touch events
                canvas.addEventListener('touchstart', (e) => {
                    e.preventDefault();
                    isDrawing = true;
                    const rect = canvas.getBoundingClientRect();
                    const touch = e.touches[0];
                    lastX = touch.clientX - rect.left;
                    lastY = touch.clientY - rect.top;
                });
                
                canvas.addEventListener('touchmove', (e) => {
                    e.preventDefault();
                    if (!isDrawing) return;
                    
                    const rect = canvas.getBoundingClientRect();
                    const touch = e.touches[0];
                    const x = touch.clientX - rect.left;
                    const y = touch.clientY - rect.top;
                    
                    ctx.beginPath();
                    ctx.moveTo(lastX, lastY);
                    ctx.lineTo(x, y);
                    ctx.strokeStyle = '#000';
                    ctx.lineWidth = 2;
                    ctx.lineCap = 'round';
                    ctx.stroke();
                    
                    lastX = x;
                    lastY = y;
                    
                    updateSellerSubmitButton();
                });
                
                canvas.addEventListener('touchend', () => {
                    isDrawing = false;
                });
                
                // Clear button
                document.getElementById('clearSellerSig').onclick = () => {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    updateSellerSubmitButton();
                };
                
                // Submit button
                document.getElementById('submitAccept').onclick = () => {
                    submitSellerAcceptance(canvas);
                };
            }, 100);
        }
        
        function updateSellerSubmitButton() {
            const canvas = document.getElementById('sellerSignatureCanvas');
            const ctx = canvas.getContext('2d');
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            let hasSignature = false;
            
            for (let i = 0; i < imageData.data.length; i += 4) {
                if (imageData.data[i + 3] > 0) {
                    hasSignature = true;
                    break;
                }
            }
            
            const submitBtn = document.getElementById('submitAccept');
            const statusText = document.getElementById('sellerSigStatus');
            
            if (hasSignature) {
                submitBtn.disabled = false;
                submitBtn.style.opacity = '1';
                submitBtn.style.cursor = 'pointer';
                statusText.innerHTML = '✓ Signature completed. You may now submit.';
                statusText.style.color = '#10b981';
            } else {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.5';
                submitBtn.style.cursor = 'not-allowed';
                statusText.innerHTML = '⚠️ Please sign above to enable the submit button.';
                statusText.style.color = '#666';
            }
        }
        
        function submitSellerAcceptance(canvas) {
            const submitBtn = document.getElementById('submitAccept');
            submitBtn.disabled = true;
            submitBtn.innerHTML = 'Processing...';
            
            const signatureData = canvas.toDataURL('image/png');
            
            console.log('Submitting seller acceptance...');
            console.log('Offer ID:', <?= $offer_id ?>);
            console.log('Signature data length:', signatureData.length);
            
            fetch('seller_action_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'accept',
                    offer_id: <?= $offer_id ?>,
                    signature: signatureData,
                    message: ''
                })
            })
            .then(response => {
                console.log('Response status:', response.status);
                return response.json();
            })
            .then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    alert('Offer accepted successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || data.error || 'Failed to accept offer'));
                    console.error('Server error:', data);
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = 'Submit Acceptance';
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                alert('An error occurred. Please try again.\nCheck browser console for details.');
                submitBtn.disabled = false;
                submitBtn.innerHTML = 'Submit Acceptance';
            });
        }
        
        function showDeclineConfirm() {
            const reason = prompt('Please provide a reason for declining this offer (optional):');
            if (reason !== null) { // User clicked OK (even if empty string)
                handleSellerAction('decline', reason);
            }
        }
        
        function showCounterForm() {
            const currentAmount = <?= $offer['offer_amount'] ?>;
            const counterAmount = prompt('Enter your counter offer amount:\n(Current offer: $' + currentAmount.toLocaleString() + ')');
            
            if (counterAmount !== null && counterAmount.trim() !== '') {
                const amount = parseFloat(counterAmount.replace(/[^0-9.]/g, ''));
                
                if (isNaN(amount) || amount <= 0) {
                    alert('Please enter a valid amount.');
                    return;
                }
                
                const message = prompt('Add a message to explain your counter offer (optional):');
                if (message !== null) {
                    handleSellerAction('counter', message, amount);
                }
            }
        }
        
        function handleSellerAction(action, message = '', counterAmount = 0) {
            const actionSection = document.getElementById('sellerActionSection');
            const actionStatus = document.getElementById('actionStatus');
            
            // Hide action section and show loading
            actionSection.style.pointerEvents = 'none';
            actionSection.style.opacity = '0.5';
            
            // Show loading
            actionStatus.innerHTML = '<div style="text-align: center; padding: 20px;"><div style="display: inline-block; width: 30px; height: 30px; border: 3px solid #f3f3f3; border-top: 3px solid #3498db; border-radius: 50%; animation: spin 1s linear infinite;"></div><p style="margin-top: 10px; color: #666;">Processing...</p></div>';
            
            fetch('seller_action_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    offer_id: <?= $offer_id ?>,
                    action: action,
                    message: message,
                    counter_amount: counterAmount
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    let successMessage = '';
                    if (action === 'accept') {
                        successMessage = '✅ Offer accepted successfully!';
                    } else if (action === 'decline') {
                        successMessage = '❌ Offer declined.';
                    } else if (action === 'counter') {
                        successMessage = '💬 Counter offer sent successfully!';
                    }
                    
                    actionStatus.innerHTML = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0;">' + successMessage + '</div>';
                    
                    // Redirect after 2 seconds
                    setTimeout(() => {
                        window.location.href = 'offers.php';
                    }, 2000);
                } else {
                    actionStatus.innerHTML = '<div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0;">❌ Error: ' + (data.message || 'Failed to process action.') + '</div>';
                    buttons.forEach(btn => btn.disabled = false);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                actionStatus.innerHTML = '<div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0;">❌ An error occurred. Please try again.</div>';
                buttons.forEach(btn => btn.disabled = false);
            });
        }
    </script>
    
    <style>
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</body>
</html>
