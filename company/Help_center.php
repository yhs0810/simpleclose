<?php
require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// Get user info from session with validation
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
        $pdo_temp = getDBConnection();
        $stmt = $pdo_temp->prepare("SELECT profile_image FROM user WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $profile_image = $stmt->fetchColumn();
    } catch (Exception $e) {
        // Ignore error
    }
}

// Get unread message count if user is logged in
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
            error_log("Showing requests query failed in Help_center.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
        error_log("Database error in Help_center.php: " . $e->getMessage());
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Help Center — ListLeap</title>
  <meta name="description" content="Find answers to common questions and get support for your ListLeap experience." />
  <link rel="icon" href="../assets/favicon.ico" sizes="any">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/index.css" />
  <link rel="stylesheet" href="css/about.css" />
</head>
<body>
  <!-- Top navigation -->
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
        <?php if (empty($username)): ?>
        <a href="../user/login.php" class="signin">Sign in</a>
        <a href="../user/register.php" class="btn btn--primary">Get started free</a>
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
            <a href="../user/logout.php" class="user-menu-item logout">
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
              Wishlist
            </a>
            <a href="../seller_panel/my_lists.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
              </svg>
              My Listings
            </a>
            <div class="user-menu-divider"></div>
            <a href="../user/profile/profile.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
              My Profile
            </a>
            <a href="../user/offers.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
              </svg>
              Offers
            </a>
            <a href="../user/logout.php" class="user-menu-item logout">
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
          <img src="../logo/Transparent (1).png" alt="ListLeap" width="195" height="52" />
        </a>
      </div>
      <nav class="mobile-menu-links">
        <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
        <a href="../user/view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="../index.php#pricing" class="mobile-menu-link">Pricing</a>
      </nav>
      <div class="mobile-menu-actions">
        <?php if (empty($username)): ?>
        <a href="../user/login.php" class="btn btn--outline">Sign in</a>
        <a href="../user/register.php" class="btn btn--primary">Get started free</a>
        <?php else: ?>
        <div class="user-info">
          <p>Welcome, <?= htmlspecialchars($display_name) ?></p>
        </div>
        <?php if ($user_type !== 'admin'): ?>
        <a href="../seller_panel/listing/intro.php" class="btn btn--outline">Create Listing</a>
        <a href="../user/message/message.php" class="btn btn--outline">
          Messages
          <?php if ($unread_count > 0): ?>
            <span class="message-badge"><?= $unread_count ?></span>
          <?php endif; ?>
        </a>
        <a href="../user/wish_lists.php" class="btn btn--outline">Wishlist</a>
        <a href="../seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
        <?php endif; ?>
        <a href="../user/logout.php" class="btn btn--primary">Logout</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Hero Section -->
  <section class="about-hero">
    <div class="container">
      <div class="about-hero-content">
        <h1 class="about-hero-title">ListLeap User Guide</h1>
        <p class="about-hero-subtitle">Complete step-by-step instructions to help you get the most out of ListLeap.</p>
      </div>
    </div>
  </section>

  <!-- Getting Started -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Getting Started</span>
        <h2 class="about-heading">Welcome to ListLeap</h2>
        <p class="about-text">
          ListLeap is a modern real estate marketplace that connects buyers and sellers directly. 
          Experience transparent and efficient transactions without traditional agent commissions. 
          This guide will walk you through everything you need to know to buy or sell property on our platform.
        </p>
      </div>
    </div>
  </section>

  <!-- For Buyers Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">For Buyers</span>
        <h2 class="about-heading">Finding & Purchasing Your Dream Property</h2>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #4CAF50;">
          <strong style="font-size: 18px; color: #2c3e50;">📝 Step 1: Create Your Account</strong><br><br>
          Start your journey by creating a free ListLeap account. Enter your email address and phone number, 
          then verify both by entering the codes sent to you via email and SMS. Account verification is essential 
          for platform security and helps build trust within our community. Once verified, you'll have full access 
          to all features including messaging, wishlist, and showing requests.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #2196F3;">
          <strong style="font-size: 18px; color: #2c3e50;">🔍 Step 2: Search for Properties</strong><br><br>
          Click "Browse listings" in the top menu to view all available properties. Use our powerful search filters 
          to narrow down results by location, price range, number of bedrooms and bathrooms, square footage, and more. 
          Switch to map view to see properties visually in your desired neighborhood. You can also save search criteria 
          for quick access later. Each listing includes detailed information, high-quality photos, and property descriptions.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #FF9800;">
          <strong style="font-size: 18px; color: #2c3e50;">❤️ Step 3: Save to Wishlist</strong><br><br>
          Found a property you love? Click the heart icon to add it to your wishlist. Access your saved properties 
          anytime from the "Wishlist" menu in the top navigation. This feature is perfect for comparing multiple 
          properties side-by-side. You can add notes to each saved property and organize them by priority.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #9C27B0;">
          <strong style="font-size: 18px; color: #2c3e50;">💬 Step 4: Contact the Seller</strong><br><br>
          Click the "Message" button on any property details page to start a conversation with the seller. 
          Ask questions about the property, neighborhood, recent renovations, or any other concerns. All messages 
          are encrypted and stored securely on the platform. You can also share photos, videos, and documents 
          through the messaging system. Sellers typically respond within 24 hours.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #F44336;">
          <strong style="font-size: 18px; color: #2c3e50;">📅 Step 5: Schedule a Showing</strong><br><br>
          Ready to see the property in person? Click "Schedule Showing" in the message thread to book a viewing. 
          Choose from the seller's available time slots or request a custom time that works for you. Once confirmed, 
          the showing will be automatically added to your calendar, and you'll receive email and SMS reminders 
          before the appointment. You can manage all your scheduled showings in the "My Showings" section.
        </p>
      </div>
    </div>
  </section>

  <!-- For Sellers Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">For Sellers</span>
        <h2 class="about-heading">Listing & Selling Your Property</h2>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #00BCD4;">
          <strong style="font-size: 18px; color: #2c3e50;">✅ Step 1: Verify Your Account</strong><br><br>
          Before listing your property, complete email and phone verification. Click on your profile icon, 
          navigate to account settings, and follow the verification process. Verified accounts build trust 
          with potential buyers and ensure smooth transactions. This also gives you access to premium seller 
          features like showing management and detailed analytics.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #4CAF50;">
          <strong style="font-size: 18px; color: #2c3e50;">🏠 Step 2: Create Your Listing (4-Step Process)</strong><br><br>
          
          Click your profile icon and select "Create Listing" to begin the listing process:<br><br>
          
          <span style="display: inline-block; background: #E8F5E9; padding: 10px 15px; border-radius: 6px; margin: 10px 0;">
            <strong>📍 Step 1 - Basic Information:</strong> Enter property address, price, bedrooms, bathrooms, 
            square footage, and property type. Use the address autocomplete feature for accuracy.
          </span><br>
          
          <span style="display: inline-block; background: #E3F2FD; padding: 10px 15px; border-radius: 6px; margin: 10px 0;">
            <strong>🏗️ Step 2 - Property Details:</strong> Add features, amenities, parking information, 
            year built, and highlight unique selling points that make your property stand out.
          </span><br>
          
          <span style="display: inline-block; background: #FFF3E0; padding: 10px 15px; border-radius: 6px; margin: 10px 0;">
            <strong>📸 Step 3 - Upload Photos:</strong> Add up to 15 high-quality photos. The first image 
            becomes your featured photo, so choose your best shot! Drag and drop to reorder images.
          </span><br>
          
          <span style="display: inline-block; background: #F3E5F5; padding: 10px 15px; border-radius: 6px; margin: 10px 0;">
            <strong>📝 Step 4 - Property Description:</strong> Write a compelling description highlighting 
            location benefits, recent upgrades, neighborhood features, and what makes your property special.
          </span>
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #2196F3;">
          <strong style="font-size: 18px; color: #2c3e50;">🔍 Step 3: Listing Review & Approval</strong><br><br>
          After submission, our admin team reviews your listing to ensure quality and accuracy. This typically 
          takes less than 24 hours. You'll receive an email notification once approved, and your property will 
          immediately appear in search results. If any issues are found, we'll contact you with specific feedback.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #FF9800;">
          <strong style="font-size: 18px; color: #2c3e50;">⏰ Step 4: Set Your Availability</strong><br><br>
          Navigate to "My Listings" and click "Manage Availability" to set times when buyers can visit your property. 
          Configure different time slots for each day of the week. You can block out specific dates or set recurring 
          availability patterns. This helps buyers book showings at times that work for both parties.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #9C27B0;">
          <strong style="font-size: 18px; color: #2c3e50;">💬 Step 5: Respond to Inquiries</strong><br><br>
          When buyers message you, you'll receive instant notifications via email and SMS. Access all conversations 
          in the "Messages" menu. Quick responses (within 24 hours) show professionalism and keep buyers engaged. 
          Answer questions honestly and provide additional photos or information when requested.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #F44336;">
          <strong style="font-size: 18px; color: #2c3e50;">📅 Step 6: Manage Showings</strong><br><br>
          When buyers request showings, they're automatically confirmed based on your availability. View all 
          scheduled showings in the conversation's "My Showings" tab. You can modify or cancel showings if needed, 
          and buyers will be notified automatically. Prepare your property before each showing for the best impression.
        </p>
      </div>
    </div>
  </section>

  <!-- Messaging System Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Communication Tools</span>
        <h2 class="about-heading">Messaging & Showing Management</h2>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #4CAF50;">
          <strong style="font-size: 18px; color: #2c3e50;">💬 Secure Messaging</strong><br><br>
          Start conversations from any property details page or through the "Messages" menu. Send text messages, 
          share photos, videos, and documents safely through our encrypted messaging system. All communication 
          stays within the platform, protecting your privacy. Message history is saved so you can reference 
          previous discussions at any time. Rich media support allows you to share floor plans, inspection 
          reports, or any relevant documents.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #2196F3;">
          <strong style="font-size: 18px; color: #2c3e50;">📅 Scheduling Showings</strong><br><br>
          Click "Schedule Showing" in any conversation to book a property visit. Choose from the seller's available 
          time slots or request a custom time. Once confirmed, the showing is automatically added to both calendars. 
          You'll receive email and SMS reminders 24 hours and 1 hour before the appointment. The system also generates 
          a calendar invite (.ics file) that you can add to Google Calendar, Outlook, or Apple Calendar.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #FF9800;">
          <strong style="font-size: 18px; color: #2c3e50;">✏️ Modifying & Canceling Appointments</strong><br><br>
          View all your scheduled showings in the "My Showings" tab within each conversation. Need to reschedule? 
          Click on any showing to modify the date and time. If you need to cancel, simply click the cancel button. 
          The other party will be notified immediately of any changes. We recommend providing at least 24 hours 
          notice when rescheduling to maintain good communication.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #9C27B0;">
          <strong style="font-size: 18px; color: #2c3e50;">🔔 Notification Management</strong><br><br>
          Stay updated with real-time notifications for new messages, showing confirmations, schedule changes, 
          and more. The badge number next to "Messages" in the top menu shows your total unread notifications. 
          Customize your notification preferences in account settings to receive updates via email, SMS, or both. 
          You can also set quiet hours to avoid notifications during specific times.
        </p>
      </div>
    </div>
  </section>

  <!-- Account Management Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Account Settings</span>
        <h2 class="about-heading">Managing Your Account & Security</h2>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #4CAF50;">
          <strong style="font-size: 18px; color: #2c3e50;">✅ Account Verification</strong><br><br>
          All users must verify their email address and phone number to access full platform features. After registration, 
          click the link sent to your email and enter the 6-digit code sent via SMS. Verification is mandatory for security 
          and helps maintain a trustworthy community. Verified accounts get priority support and access to premium features. 
          The entire process takes less than 5 minutes.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #2196F3;">
          <strong style="font-size: 18px; color: #2c3e50;">🔐 Password Management</strong><br><br>
          Forgot your password? Click "Forgot Password" on the login page to receive a reset link via email. 
          For security, we recommend using a strong password with at least 8 characters, including uppercase, 
          lowercase, numbers, and special characters. Change your password regularly and never share it with anyone. 
          Enable two-factor authentication in account settings for an extra layer of security.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #FF9800;">
          <strong style="font-size: 18px; color: #2c3e50;">🔔 Notification Preferences</strong><br><br>
          Customize which notifications you receive and how you receive them. Navigate to account settings to choose 
          between email, SMS, or both for different types of notifications including new messages, showing confirmations, 
          listing approvals, and platform updates. Set quiet hours to avoid notifications during sleep or work hours. 
          You can adjust these settings at any time without affecting your account.
        </p>
        
        <p class="about-text" style="margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #F44336;">
          <strong style="font-size: 18px; color: #2c3e50;">🗑️ Account Deletion</strong><br><br>
          If you wish to delete your account, contact our support team at support@listleap.com. Please note that 
          account deletion is permanent and cannot be undone. All your data including listings, messages, and profile 
          information will be permanently deleted. Some information may be retained for legal compliance purposes. 
          We'll confirm your identity before processing any deletion request to protect your account security.
        </p>
      </div>
    </div>
  </section>
  
  <!-- Troubleshooting Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Troubleshooting</span>
        <h2 class="about-heading">Common Issues & Solutions</h2>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #fff3cd; border-radius: 8px; border-left: 4px solid #ffc107;">
          <strong style="font-size: 17px; color: #856404;">🚫 Can't Login</strong><br><br>
          Double-check that you're entering the correct email address and password. If your account isn't verified yet, 
          complete the email and phone verification first. Forgot your password? Click "Forgot Password" on the login 
          page to receive a reset link. Make sure cookies are enabled in your browser and try clearing your cache if 
          the problem persists.
        </p>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #d1ecf1; border-radius: 8px; border-left: 4px solid #17a2b8;">
          <strong style="font-size: 17px; color: #0c5460;">📧 Not Receiving Emails</strong><br><br>
          Check your spam or junk folder for emails from @listleap.com. Add our email address to your safe senders 
          list to ensure future emails reach your inbox. If you're using a work email, check with your IT department 
          as they may have strict spam filters. Wait a few minutes as email delivery can sometimes be delayed during 
          high traffic periods.
        </p>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #f8d7da; border-radius: 8px; border-left: 4px solid #dc3545;">
          <strong style="font-size: 17px; color: #721c24;">📸 Image Upload Problems</strong><br><br>
          Ensure each image is under 10MB in size. Supported formats are JPG, PNG, and WEBP. If your file is too large, 
          use an image compression tool or resize the image. Make sure you're using a stable internet connection during 
          upload. Try uploading one image at a time if you're experiencing issues with multiple uploads.
        </p>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #d4edda; border-radius: 8px; border-left: 4px solid #28a745;">
          <strong style="font-size: 17px; color: #155724;">💬 Messages Not Sending</strong><br><br>
          Verify your internet connection is stable. Try refreshing the page and sending the message again. Clear your 
          browser cache and cookies, then reload the page. If the problem continues, try using a different browser 
          (Chrome, Firefox, or Safari recommended). Check that JavaScript is enabled in your browser settings.
        </p>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #e2e3e5; border-radius: 8px; border-left: 4px solid #6c757d;">
          <strong style="font-size: 17px; color: #383d41;">🔍 Search Not Working</strong><br><br>
          Review your search filters - you may have set criteria that are too restrictive. Try broadening your search 
          parameters. Clear your browser cache and refresh the page. If searching by location, make sure you're typing 
          the city or neighborhood name correctly. Try using the map view as an alternative way to browse properties.
        </p>
        
        <p class="about-text" style="margin-bottom: 25px; padding: 20px; background: #cfe2ff; border-radius: 8px; border-left: 4px solid #0d6efd;">
          <strong style="font-size: 17px; color: #084298;">⏱️ Slow Page Loading</strong><br><br>
          Test your internet connection speed. Clear your browser cache, cookies, and browsing history. Close unnecessary 
          browser tabs and applications to free up system resources. Disable browser extensions that might interfere with 
          the site. Use the latest version of modern browsers like Chrome, Firefox, Edge, or Safari for optimal performance. 
          If issues persist, try accessing the site during off-peak hours.
        </p>
      </div>
    </div>
  </section>

  <!-- Contact Support Section -->
  <section class="about-cta">
    <div class="container">
      <div class="about-cta-content">
        <h2 class="about-cta-title">Need Additional Help?</h2>
        <p class="about-cta-text">Our support team is available 24/7 to assist you. Don't hesitate to reach out with any questions or concerns.</p>
        <div class="about-cta-actions">
          <a href="mailto:support@listleap.com" class="btn btn--primary btn--large">Contact Support</a>
          <a href="../user/view_lists.php" class="btn btn--outline btn--large">Browse Listings</a>
        </div>
      </div>
    </div>
  </section>

  <!-- Footer -->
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
      <span>© 2025 ListLeap. All rights reserved.</span>
    </div>
  </footer>

  <script src="../js/index.js"></script>
</body>
</html>

