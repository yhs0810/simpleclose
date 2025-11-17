<?php
require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// Get user info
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

// Get unread message count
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
        
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as seller_notification_count
                FROM showing_requests
                WHERE seller_id = ? 
                AND seller_notification_seen = FALSE
            ");
            $stmt->execute([$user_id]);
            $seller_notifications = $stmt->fetch()['seller_notification_count'];
            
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
            error_log("Showing requests query failed: " . $e->getMessage());
        }
        
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error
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
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>How It Works — ListLeap</title>
  <meta name="description" content="Learn how to buy or sell a home on ListLeap. Step-by-step guide for both buyers and sellers." />
  <link rel="icon" href="../assets/favicon.ico" sizes="any">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/about.css" />
  <style>
    /* ========== CSS from index.css - Header & Footer ========== */
    
    /* Design tokens */
    :root{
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
    
    /* Base */
    *{box-sizing:border-box}
    html,body{height:100%}
    body{ margin:0; color:var(--text); font-family: Inter, system-ui, -apple-system, Segoe UI, Roboto, "Helvetica Neue", Arial; background: var(--bg); font-size: 17px; line-height: 1.5 }
    img{max-width:100%; display:block}
    a{color:inherit; text-decoration:none}
    .container{max-width:var(--container); margin:0 auto; padding:0 24px}
    
    /* Topbar */
    .topbar{ position:sticky; top:0; z-index:30; background:#fff; border-bottom: 1px solid var(--border) }
    .topbar__row{ display:flex; align-items:center; justify-content:space-between; height:83px; position: relative }
    .brand{ display:flex; align-items:center; gap:10px; font-weight:800 }
    .nav-toggle{ 
      background:none; 
      border:0; 
      display:grid; 
      gap:4px; 
      position: absolute;
      left: 150px;
      top: 50%;
      transform: translateY(-50%);
      z-index: 40;
    }
    .nav-toggle span{ width:22px; height:2px; background:#0f172a; border-radius:999px }
    .navlinks{ display:none; align-items:center; gap:22px; justify-content: center; flex: 1; }
    
    /* Mobile menu */
    .mobile-menu {
      position: fixed;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100vh;
      background: rgba(0, 0, 0, 0.5);
      z-index: 1000;
      transition: left 0.3s ease;
    }
    
    .mobile-menu.active, .mobile-menu.open {
      left: 0;
    }
    
    .mobile-menu-content {
      position: absolute;
      top: 0;
      left: 0;
      width: 280px;
      height: 100vh;
      background: #ffffff;
      box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
      padding: 80px 0 40px 0;
      transform: translateX(-100%);
      transition: transform 0.3s ease;
    }
    
    .mobile-menu.active .mobile-menu-content,
    .mobile-menu.open .mobile-menu-content {
      transform: translateX(0);
    }
    
    .mobile-menu-header {
      padding: 0 24px 32px 24px;
      border-bottom: 1px solid #e5e7eb;
      margin-bottom: 32px;
    }
    
    .mobile-menu-logo {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 800;
      font-size: 18px;
      color: #0f172a;
    }
    
    .mobile-menu-links {
      display: flex;
      flex-direction: column;
      gap: 8px;
      padding: 0 24px;
    }
    
    .mobile-menu-link {
      display: flex;
      align-items: center;
      padding: 16px 20px;
      color: #334155;
      text-decoration: none;
      font-weight: 600;
      border-radius: 12px;
      transition: all 0.2s ease;
    }
    
    .mobile-menu-link:hover {
      background: #f1f5f9;
      color: #0f172a;
      transform: translateX(8px);
    }
    
    .mobile-menu-actions {
      padding: 24px;
      border-top: 1px solid #e5e7eb;
      margin-top: 32px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    
    .mobile-menu-close {
      position: absolute;
      top: 24px;
      right: 24px;
      background: none;
      border: none;
      font-size: 24px;
      color: #64748b;
      cursor: pointer;
      padding: 8px;
      border-radius: 8px;
      transition: all 0.2s ease;
    }
    
    .mobile-menu-close:hover {
      background: #f1f5f9;
      color: #0f172a;
    }
    
    .navlinks a{font-weight:600 }
    .navlinks a:not(.btn) {
      color: #334155;
    }
    .navlinks a.btn--primary,
    .navlinks a.btn--primary:hover,
    .navlinks a.btn--primary:focus-visible {
      color: #fff;
    }
    .signin{ color:#0f172a; font-weight:600 }
    .btn{ display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 16px; border-radius:10px; font-weight:800; border:1px solid transparent; cursor:pointer; transition: transform .08s ease }
    .btn--primary{ background:var(--brand); color:#fff }
    .btn--primary:hover{ background:var(--brand-600); transform: translateY(-1px) }
    .nav-actions {
      display: flex;
      align-items: center;
      gap: 16px;
    }
    
    @media (min-width: 980px){ 
      .navlinks{display:flex} 
      .nav-toggle{display:none} 
      .nav-actions{display:flex}
    }
    
    @media (max-width: 979px) {
      .nav-actions .btn--primary {
        display: none;
      }
      .nav-toggle {
        position: absolute;
        left: 150px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 40;
      }
    }
    
    /* User Dropdown */
    .user-dropdown {
      position: relative;
      display: inline-block;
    }
    
    .user-toggle {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 10px 16px;
      background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      color: var(--text);
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
    }
    
    .user-toggle:hover {
      background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%);
      border-color: var(--brand);
      box-shadow: 0 4px 12px rgba(20, 20, 184, 0.15);
      transform: translateY(-1px);
    }
    
    .user-avatar {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid #e5e7eb;
    }
    
    .user-avatar-placeholder {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background: linear-gradient(135deg, #3B82F6 0%, #2563EB 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 700;
      font-size: 14px;
      border: 2px solid #e5e7eb;
    }
    
    .user-name {
      font-size: 14px;
      font-weight: 600;
      color: #1e293b;
    }
    
    .dropdown-arrow {
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      color: #64748b;
    }
    
    .user-toggle[aria-expanded="true"] .dropdown-arrow {
      transform: rotate(180deg);
      color: var(--brand);
    }
    
    .user-menu {
      position: absolute;
      top: calc(100% + 8px);
      right: 0;
      min-width: 240px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 20px 40px rgba(15, 23, 42, 0.12), 0 8px 16px rgba(15, 23, 42, 0.08);
      opacity: 0;
      visibility: hidden;
      transform: translateY(-12px) scale(0.95);
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      z-index: 50;
      backdrop-filter: blur(10px);
      overflow: hidden;
    }
    
    .user-menu.show,
    .user-dropdown:hover .user-menu,
    .user-toggle[aria-expanded="true"] + .user-menu {
      opacity: 1;
      visibility: visible;
      transform: translateY(0) scale(1);
    }
    
    .user-menu-item {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 18px;
      color: #334155;
      text-decoration: none;
      font-weight: 500;
      font-size: 14px;
      transition: all 0.2s ease;
      position: relative;
      border-radius: 0;
    }
    
    .user-menu-item:first-child {
      border-radius: 16px 16px 0 0;
      padding-top: 18px;
    }
    
    .user-menu-item:last-child {
      border-radius: 0 0 16px 16px;
      padding-bottom: 18px;
    }
    
    .user-menu-item:hover {
      background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
      color: var(--brand);
      transform: translateX(4px);
    }
    
    .user-menu-item svg {
      flex-shrink: 0;
      transition: all 0.2s ease;
      width: 18px;
      height: 18px;
      stroke-width: 2;
    }
    
    .user-menu-item:hover svg {
      transform: scale(1.1);
      color: var(--brand);
    }
    
    .user-menu-item.logout {
      color: #dc2626;
      font-weight: 600;
    }
    
    .user-menu-item.logout:hover {
      background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
      color: #dc2626;
    }
    
    .user-menu-divider {
      height: 1px;
      background: linear-gradient(90deg, transparent 0%, #e2e8f0 50%, transparent 100%);
      margin: 8px 0;
    }
    
    .user-menu-item {
      animation: slideInFromRight 0.3s ease forwards;
    }
    
    .user-menu-item:nth-child(1) { animation-delay: 0.05s; }
    .user-menu-item:nth-child(2) { animation-delay: 0.1s; }
    .user-menu-item:nth-child(3) { animation-delay: 0.15s; }
    .user-menu-item:nth-child(4) { animation-delay: 0.2s; }
    
    @keyframes slideInFromRight {
      from {
        opacity: 0;
        transform: translateX(20px);
      }
      to {
        opacity: 1;
        transform: translateX(0);
      }
    }
    
    /* Light footer */
    .footer-light{ background:#f8fafc; color:#0f172a }
    .foot__top{ display:grid; gap:24px; padding: 26px 0 14px; grid-template-columns: 1.2fr }
    .foot__brand{ display:flex; flex-direction:column; gap:12px }
    .foot__brand .brand{ display:inline-flex }
    .foot__tag{ color:#64748b; max-width:40ch; margin:0 }
    .foot__cols{ display:grid; gap:22px; grid-template-columns: repeat(3, 1fr) }
    .foot__col{ display:flex; flex-direction:column; gap:8px }
    .foot__col h4{ margin:0 0 6px; font-size:1rem }
    .foot__col a{ color:#0f172a }
    .foot__col a:hover{ text-decoration:underline }
    .foot__bottom{ border-top:1px solid var(--border); padding: 14px 0 22px; color:#475569; font-size:.95rem }
    @media (min-width: 980px){ .foot__top{ grid-template-columns: 1.2fr 1fr } }
    
    /* Message Badge */
    .message-badge {
      background: #ef4444;
      color: white;
      font-size: 11px;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 10px;
      margin-left: 8px;
      min-width: 18px;
      text-align: center;
      display: inline-block;
    }
    
    .user-menu-item {
      position: relative;
    }
    
    .btn .message-badge {
      position: absolute;
      top: -8px;
      right: -8px;
      background: #ef4444;
      color: white;
      font-size: 10px;
      padding: 2px 5px;
      border-radius: 8px;
      min-width: 16px;
      text-align: center;
    }
    
    /* Logo styling */
    .brand__logo {
      display: block;
      width: 150px;
      height: auto;
      object-fit: contain;
      max-width: none;
    }
    
    /* ========== Page-specific styles ========== */
    
    .how-it-works-hero {
      background: linear-gradient(135deg, #1414B8 0%, #0e0ea3 100%);
      color: white;
      padding: 120px 20px 80px;
      text-align: center;
    }
    
    .how-it-works-hero h1 {
      font-size: clamp(32px, 5vw, 56px);
      font-weight: 800;
      margin: 0 0 20px;
      line-height: 1.2;
    }
    
    .how-it-works-hero p {
      font-size: clamp(16px, 2.5vw, 20px);
      opacity: 0.95;
      max-width: 700px;
      margin: 0 auto;
      line-height: 1.6;
    }
    
    .process-section {
      padding: 80px 20px;
      max-width: 1200px;
      margin: 0 auto;
    }
    
    .role-tabs {
      display: flex;
      justify-content: center;
      gap: 20px;
      margin-bottom: 60px;
    }
    
    .role-tab {
      padding: 16px 40px;
      font-size: 18px;
      font-weight: 600;
      border: 2px solid #e5e7eb;
      border-radius: 12px;
      background: white;
      cursor: pointer;
      transition: all 0.3s ease;
    }
    
    .role-tab:hover {
      border-color: #1414B8;
      color: #1414B8;
    }
    
    .role-tab.active {
      background: #1414B8;
      color: white;
      border-color: #1414B8;
    }
    
    .role-content {
      display: none;
    }
    
    .role-content.active {
      display: block;
    }
    
    .section-title {
      font-size: clamp(28px, 4vw, 40px);
      font-weight: 700;
      margin: 0 0 50px;
      text-align: center;
      color: #0f172a;
    }
    
    .steps-grid {
      display: grid;
      gap: 40px;
    }
    
    .step-card {
      display: grid;
      grid-template-columns: 80px 1fr;
      gap: 30px;
      padding: 40px;
      background: white;
      border: 2px solid #e5e7eb;
      border-radius: 16px;
      transition: all 0.3s ease;
    }
    
    .step-card:hover {
      border-color: #1414B8;
      box-shadow: 0 10px 40px rgba(20, 20, 184, 0.1);
      transform: translateY(-4px);
    }
    
    .step-number {
      width: 80px;
      height: 80px;
      background: linear-gradient(135deg, #1414B8 0%, #0e0ea3 100%);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 32px;
      font-weight: 800;
      color: white;
      flex-shrink: 0;
    }
    
    .step-content h3 {
      font-size: 24px;
      font-weight: 700;
      margin: 0 0 12px;
      color: #0f172a;
    }
    
    .step-content p {
      font-size: 16px;
      line-height: 1.7;
      color: #475569;
      margin: 0 0 16px;
    }
    
    .step-content ul {
      list-style: none;
      padding: 0;
      margin: 0;
    }
    
    .step-content li {
      padding: 8px 0 8px 28px;
      position: relative;
      color: #64748b;
      font-size: 15px;
    }
    
    .step-content li:before {
      content: "✓";
      position: absolute;
      left: 0;
      color: #1414B8;
      font-weight: 700;
      font-size: 18px;
    }
    
    .cta-section {
      background: linear-gradient(135deg, #f8faff 0%, #eef2ff 100%);
      padding: 80px 20px;
      text-align: center;
      margin-top: 80px;
    }
    
    .cta-section h2 {
      font-size: clamp(28px, 4vw, 40px);
      font-weight: 700;
      margin: 0 0 20px;
      color: #0f172a;
    }
    
    .cta-section p {
      font-size: 18px;
      color: #475569;
      margin: 0 0 40px;
      max-width: 600px;
      margin-left: auto;
      margin-right: auto;
    }
    
    .cta-buttons {
      display: flex;
      gap: 20px;
      justify-content: center;
      flex-wrap: wrap;
    }
    
    .btn-cta {
      padding: 16px 40px;
      font-size: 18px;
      font-weight: 600;
      border-radius: 12px;
      text-decoration: none;
      transition: all 0.3s ease;
      display: inline-block;
    }
    
    .btn-cta.primary {
      background: #1414B8;
      color: white;
      border: 2px solid #1414B8;
    }
    
    .btn-cta.primary:hover {
      background: #0e0ea3;
      border-color: #0e0ea3;
      transform: translateY(-2px);
      box-shadow: 0 10px 30px rgba(20, 20, 184, 0.3);
    }
    
    .btn-cta.secondary {
      background: white;
      color: #1414B8;
      border: 2px solid #1414B8;
    }
    
    .btn-cta.secondary:hover {
      background: #f8faff;
      transform: translateY(-2px);
    }
    
    @media (max-width: 768px) {
      .role-tabs {
        flex-direction: column;
        gap: 12px;
      }
      
      .role-tab {
        width: 100%;
      }
      
      .step-card {
        grid-template-columns: 1fr;
        gap: 20px;
        padding: 30px;
      }
      
      .step-number {
        margin: 0 auto;
      }
      
      .cta-buttons {
        flex-direction: column;
        align-items: center;
      }
      
      .btn-cta {
        width: 100%;
        max-width: 300px;
      }
    }
  </style>
</head>
<body>
  <!-- Top navigation -->
  <header class="topbar">
    <div class="container topbar__row">
      <a class="brand" href="/">
        <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high" />
      </a>
      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="../user/view_lists.php">Browse listings</a>
        <a href="#pricing">Pricing</a>
      </nav>

      <div class="nav-actions">
        <?php if ($username): ?>
          <div class="user-dropdown">
            <button class="user-toggle" aria-label="User menu">
              <?php if ($profile_image): ?>
                <img src="<?= htmlspecialchars($profile_image) ?>" alt="<?= htmlspecialchars($username) ?>" class="user-avatar">
              <?php else: ?>
                <div class="user-avatar-placeholder">
                  <?= strtoupper(substr($username, 0, 2)) ?>
                </div>
              <?php endif; ?>
              <span class="user-name"><?= htmlspecialchars($display_name) ?></span>
              <span class="dropdown-arrow">▾</span>
            </button>

            <div class="user-menu">
              <a href="../user/profile/profile.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                  <circle cx="12" cy="7" r="4"/>
                </svg>
                Profile
              </a>
              <a href="../user/message/message.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
                Messages
                <?php if ($unread_count > 0): ?>
                  <span class="message-badge"><?= $unread_count ?></span>
                <?php endif; ?>
              </a>
              <a href="../user/wish_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
                Favorites
              </a>
              <a href="../seller_panel/my_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                  <polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
                My Listings
              </a>
              <a href="../user/offer/offers.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                  <polyline points="14 2 14 8 20 8"/>
                  <line x1="16" y1="13" x2="8" y2="13"/>
                  <line x1="16" y1="17" x2="8" y2="17"/>
                  <polyline points="10 9 9 9 8 9"/>
                </svg>
                Offers
              </a>
              <a href="../user/logout.php" class="user-menu-item logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                  <polyline points="16 17 21 12 16 7"/>
                  <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                Sign out
              </a>
            </div>
          </div>
        <?php else: ?>
          <a href="../user/login.php" class="signin">Sign in</a>
          <a href="../seller_panel/listing/intro.php" class="btn btn--primary">List your home</a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Mobile menu -->
    <div class="mobile-menu">
      <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
      <a href="../user/view_lists.php" class="mobile-menu-link">Browse listings</a>
      <a href="#pricing" class="mobile-menu-link">Pricing</a>
      <?php if (!$username): ?>
        <a href="../user/login.php" class="mobile-menu-link">Sign in</a>
        <a href="../seller_panel/listing/intro.php" class="mobile-menu-link">List your home</a>
      <?php endif; ?>
    </div>
  </header>

  <!-- Hero Section -->
  <section class="how-it-works-hero">
    <h1>How ListLeap Works</h1>
    <p>Whether you're buying or selling a home, ListLeap makes the process simple, transparent, and secure. Learn how to get started below.</p>
  </section>

  <!-- Process Section -->
  <section class="process-section">
    <div class="role-tabs">
      <button class="role-tab active" onclick="showRole('buyer')">
        🏡 For Buyers
      </button>
      <button class="role-tab" onclick="showRole('seller')">
        💼 For Sellers
      </button>
    </div>

    <!-- Buyer Process -->
    <div id="buyer-content" class="role-content active">
      <h2 class="section-title">How to Buy a Home on ListLeap</h2>
      
      <div class="steps-grid">
        <div class="step-card">
          <div class="step-number">1</div>
          <div class="step-content">
            <h3>Create Your Account</h3>
            <p>Sign up for free and complete your profile. Verify your email and phone number to build trust with sellers.</p>
            <ul>
              <li>Quick registration process</li>
              <li>Secure email and phone verification</li>
              <li>Upload profile photo (optional)</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">2</div>
          <div class="step-content">
            <h3>Browse Listings</h3>
            <p>Search through available properties by location, price, property type, and more. Save your favorites to your wishlist.</p>
            <ul>
              <li>Advanced search filters</li>
              <li>High-quality photos and detailed descriptions</li>
              <li>Save favorites for easy access</li>
              <li>View property details and seller information</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">3</div>
          <div class="step-content">
            <h3>Contact the Seller</h3>
            <p>Connect directly with property owners through our secure messaging system. Ask questions, request additional information, or schedule a showing.</p>
            <ul>
              <li>Real-time direct messaging</li>
              <li>Request property showings</li>
              <li>Share documents and photos</li>
              <li>Receive instant notifications</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">4</div>
          <div class="step-content">
            <h3>Schedule a Showing</h3>
            <p>Book a convenient time to view the property in person. Sellers can accept, decline, or propose alternative times.</p>
            <ul>
              <li>Easy scheduling interface</li>
              <li>Calendar integration</li>
              <li>Instant confirmation from sellers</li>
              <li>Flexible rescheduling options</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">5</div>
          <div class="step-content">
            <h3>Make an Offer</h3>
            <p>Submit a formal offer with all terms and conditions. Our guided process helps you include all necessary details.</p>
            <ul>
              <li>Step-by-step offer creation</li>
              <li>Include price, deposit, and conditions</li>
              <li>Add financing details if applicable</li>
              <li>Set closing and possession dates</li>
              <li>Help tooltips for every field</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">6</div>
          <div class="step-content">
            <h3>Sign Electronically</h3>
            <p>Review your offer document and sign electronically using our secure signature pad. Your signature is legally binding.</p>
            <ul>
              <li>Secure electronic signature</li>
              <li>Review full legal document</li>
              <li>Print or download PDF copy</li>
              <li>Instant delivery to seller</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">7</div>
          <div class="step-content">
            <h3>Wait for Seller Response</h3>
            <p>Sellers can accept, counter, or decline your offer. You'll receive instant notifications about any updates.</p>
            <ul>
              <li>Track offer status in real-time</li>
              <li>Receive email and in-app notifications</li>
              <li>View seller's response and signature</li>
              <li>Negotiate with counter offers if needed</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">8</div>
          <div class="step-content">
            <h3>Complete Conditions & Close</h3>
            <p>Once your offer is accepted, work with your lawyer and mortgage lender to fulfill all conditions and close the deal.</p>
            <ul>
              <li>Complete home inspection</li>
              <li>Secure financing approval</li>
              <li>Review title and legal documents</li>
              <li>Pay deposit to trust account</li>
              <li>Coordinate with your lawyer for closing</li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <!-- Seller Process -->
    <div id="seller-content" class="role-content">
      <h2 class="section-title">How to Sell a Home on ListLeap</h2>
      
      <div class="steps-grid">
        <div class="step-card">
          <div class="step-number">1</div>
          <div class="step-content">
            <h3>Create Your Account</h3>
            <p>Sign up and verify your identity to build buyer confidence. Complete your profile with contact information.</p>
            <ul>
              <li>Free seller registration</li>
              <li>Verify email and phone number</li>
              <li>Add professional profile photo</li>
              <li>Build your seller reputation</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">2</div>
          <div class="step-content">
            <h3>Create Your Listing</h3>
            <p>Follow our step-by-step listing creation process to showcase your property with stunning photos and detailed information.</p>
            <ul>
              <li>Guided listing workflow</li>
              <li>Upload multiple high-quality photos</li>
              <li>Add property details and features</li>
              <li>Set your asking price</li>
              <li>Include virtual tours or videos</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">3</div>
          <div class="step-content">
            <h3>Manage Inquiries</h3>
            <p>Respond to buyer messages and questions through our messaging system. Build relationships with serious buyers.</p>
            <ul>
              <li>Receive instant notifications</li>
              <li>Chat with multiple buyers</li>
              <li>Share additional information</li>
              <li>Track all conversations in one place</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">4</div>
          <div class="step-content">
            <h3>Schedule Showings</h3>
            <p>Accept or propose showing times that work for you. Manage your showing calendar and confirm appointments.</p>
            <ul>
              <li>View showing requests instantly</li>
              <li>Accept or propose alternative times</li>
              <li>Calendar integration</li>
              <li>Prepare your home for viewings</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">5</div>
          <div class="step-content">
            <h3>Receive Offers</h3>
            <p>Get notified when buyers submit offers. Review all offer details including price, conditions, and timelines.</p>
            <ul>
              <li>Instant offer notifications</li>
              <li>View complete offer documents</li>
              <li>See buyer's electronic signature</li>
              <li>Compare multiple offers</li>
              <li>Track offer expiration dates</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">6</div>
          <div class="step-content">
            <h3>Respond to Offers</h3>
            <p>Accept, counter, or decline offers. Sign electronically to accept or provide counter-offer details.</p>
            <ul>
              <li>Three response options: Accept, Counter, Decline</li>
              <li>Electronic signature for acceptance</li>
              <li>Provide counter-offer terms</li>
              <li>Include personal message to buyers</li>
              <li>Legally binding acceptance</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">7</div>
          <div class="step-content">
            <h3>Negotiate Terms</h3>
            <p>Work with buyers to finalize all terms. Handle counter offers and condition negotiations through the platform.</p>
            <ul>
              <li>Back-and-forth negotiation</li>
              <li>Adjust price or conditions</li>
              <li>Flexible closing dates</li>
              <li>All communications documented</li>
            </ul>
          </div>
        </div>

        <div class="step-card">
          <div class="step-number">8</div>
          <div class="step-content">
            <h3>Complete the Sale</h3>
            <p>Once you've accepted an offer, work with your lawyer to fulfill conditions and complete the transaction.</p>
            <ul>
              <li>Coordinate with your lawyer</li>
              <li>Allow for buyer's inspection</li>
              <li>Ensure title is clear</li>
              <li>Receive deposit in trust</li>
              <li>Complete on closing date</li>
              <li>Arrange possession handover</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA Section -->
  <section class="cta-section">
    <h2>Ready to Get Started?</h2>
    <p>Join thousands of buyers and sellers who trust ListLeap for their real estate transactions.</p>
    <div class="cta-buttons">
      <a href="../seller_panel/listing/intro.php" class="btn-cta primary">List Your Home</a>
      <a href="../user/view_lists.php" class="btn-cta secondary">Browse Listings</a>
    </div>
  </section>

  <!-- Footer -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="/">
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
          <a href="../user/view_lists.php">Features</a>
          <a href="#pricing">Pricing</a>
          <a href="/company/how_it_works.php">How it works</a>
        </div>
        <div class="foot__col">
          <h4>Company</h4>
          <a href="about.php">About</a>
          <a href="trust_safety.php">Trust &amp; Safety</a>
          <a href="Help_center.php">Help Center</a>
        </div>
        <div class="foot__col">
          <h4>Legal</h4>
          <a href="Privacy_Policy.php">Privacy Policy</a>
          <a href="Terms_of_Service.php">Terms of Service</a>
        </div>
      </div>
    </div>
    <div class="container foot__bottom">
      &copy; <?= date('Y') ?> ListLeap. All rights reserved.
    </div>
  </footer>

  <script>
    // Role tab switching
    function showRole(role) {
      // Update tabs
      const tabs = document.querySelectorAll('.role-tab');
      tabs.forEach(tab => tab.classList.remove('active'));
      event.target.classList.add('active');
      
      // Update content
      const contents = document.querySelectorAll('.role-content');
      contents.forEach(content => content.classList.remove('active'));
      document.getElementById(role + '-content').classList.add('active');
    }

    // Mobile menu toggle
    const navToggle = document.querySelector('.nav-toggle');
    const mobileMenu = document.querySelector('.mobile-menu');
    
    if (navToggle && mobileMenu) {
      navToggle.addEventListener('click', () => {
        const isExpanded = navToggle.getAttribute('aria-expanded') === 'true';
        navToggle.setAttribute('aria-expanded', !isExpanded);
        mobileMenu.classList.toggle('open');
      });
    }

    // User dropdown
    const userToggle = document.querySelector('.user-toggle');
    const userMenu = document.querySelector('.user-menu');
    
    if (userToggle && userMenu) {
      userToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        userMenu.classList.toggle('show');
      });

      document.addEventListener('click', (e) => {
        if (!userToggle.contains(e.target) && !userMenu.contains(e.target)) {
          userMenu.classList.remove('show');
        }
      });
    }
  </script>
</body>
</html>

