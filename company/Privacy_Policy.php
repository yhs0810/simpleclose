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
            error_log("Showing requests query failed in Privacy_Policy.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
        error_log("Database error in Privacy_Policy.php: " . $e->getMessage());
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Privacy Policy — ListLeap</title>
  <meta name="description" content="Learn how ListLeap collects, uses, and protects your personal information." />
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
        <h1 class="about-hero-title">Privacy Policy</h1>
        <p class="about-hero-subtitle">Your privacy matters. Learn how we collect, use, and protect your personal information.</p>
        <p class="about-text-center" style="margin-top: 20px; font-size: 14px; color: #000; font-weight: 600;">
          Last Updated: October 21, 2025
        </p>
      </div>
    </div>
  </section>

  <!-- Introduction Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Introduction</span>
        <h2 class="about-heading">Our Commitment to Your Privacy</h2>
        <p class="about-text">
          At ListLeap, we take your privacy seriously. This Privacy Policy explains how we collect, use, disclose, 
          and safeguard your information when you use our real estate marketplace platform. Please read this policy 
          carefully to understand our views and practices regarding your personal data.
        </p>
        <p class="about-text">
          By using ListLeap, you agree to the collection and use of information in accordance with this policy. 
          If you do not agree with our policies and practices, please do not use our platform.
        </p>
      </div>
    </div>
  </section>

  <!-- Information Collection Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-center">
        <span class="about-label">Information We Collect</span>
        <h2 class="about-heading">What Information Do We Gather?</h2>
      </div>
      
      <div class="values-grid">
        <div class="value-item">
          <div class="value-icon">👤</div>
          <h3 class="value-title">Personal Information</h3>
          <p class="value-text">Name, email address, phone number, and account credentials when you register or create listings.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">🏠</div>
          <h3 class="value-title">Property Information</h3>
          <p class="value-text">Property details, photos, addresses, and descriptions you provide in your listings.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">💬</div>
          <h3 class="value-title">Communication Data</h3>
          <p class="value-text">Messages, showing requests, and other communications between buyers and sellers.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">📊</div>
          <h3 class="value-title">Usage Information</h3>
          <p class="value-text">How you interact with our platform, including pages visited, searches performed, and features used.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">🌐</div>
          <h3 class="value-title">Technical Data</h3>
          <p class="value-text">IP address, browser type, device information, and cookies for platform functionality.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">📍</div>
          <h3 class="value-title">Location Data</h3>
          <p class="value-text">General location information to show relevant properties and improve search results.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- How We Use Information Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-grid">
        <div class="about-content">
          <span class="about-label">How We Use Your Information</span>
          <h2 class="about-heading">Purpose of Data Collection</h2>
          <p class="about-text">
            We use the information we collect for the following purposes:
          </p>
          <p class="about-text">
            <strong>• Platform Operations:</strong> To create and manage your account, process listings, facilitate 
            communications between users, and provide core platform functionality.<br><br>
            
            <strong>• Security & Verification:</strong> To verify user identities, prevent fraud, ensure platform 
            security, and maintain trust within our community.<br><br>
            
            <strong>• Communication:</strong> To send you important notifications about your account, transactions, 
            showing requests, and platform updates.<br><br>
            
            <strong>• Improvement:</strong> To analyze platform usage, improve our services, develop new features, 
            and enhance user experience.<br><br>
            
            <strong>• Legal Compliance:</strong> To comply with legal obligations, resolve disputes, and enforce 
            our terms of service.
          </p>
        </div>
        <div class="about-visual">
          <div class="about-card">
            <div class="about-card-icon">✅</div>
            <h3>Transparent Usage</h3>
            <p>We only use your data for specified, legitimate purposes related to our service.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">🔒</div>
            <h3>Minimal Collection</h3>
            <p>We collect only what's necessary to provide you with the best experience.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">⏱️</div>
            <h3>Limited Retention</h3>
            <p>We keep your data only as long as needed for legitimate purposes.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Data Sharing Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Data Sharing & Disclosure</span>
        <h2 class="about-heading">When Do We Share Your Information?</h2>
        <p class="about-text">
          We do not sell your personal information to third parties. We may share your information only in the 
          following limited circumstances:
        </p>
        <p class="about-text">
          <strong>• With Other Users:</strong> When you create a listing or message another user, certain information 
          (name, contact details) is shared to facilitate transactions.<br><br>
          
          <strong>• Service Providers:</strong> We may share data with trusted third-party service providers who help 
          us operate the platform (e.g., email services, payment processors, hosting providers).<br><br>
          
          <strong>• Legal Requirements:</strong> We may disclose information if required by law, court order, or 
          government regulation.<br><br>
          
          <strong>• Business Transfers:</strong> In the event of a merger, acquisition, or sale of assets, your 
          information may be transferred to the new entity.<br><br>
          
          <strong>• With Your Consent:</strong> We may share information for any other purpose with your explicit consent.
        </p>
      </div>
    </div>
  </section>

  <!-- Data Security Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-grid">
        <div class="about-content">
          <span class="about-label">Data Security</span>
          <h2 class="about-heading">How We Protect Your Information</h2>
          <p class="about-text">
            We implement industry-standard security measures to protect your personal information from unauthorized 
            access, alteration, disclosure, or destruction. Our security practices include:
          </p>
          <p class="about-text">
            • Encryption of sensitive data in transit and at rest<br>
            • Secure authentication and password hashing<br>
            • Regular security audits and monitoring<br>
            • Access controls and employee training<br>
            • Secure data centers and infrastructure
          </p>
          <p class="about-text">
            However, no method of transmission over the internet or electronic storage is 100% secure. While we 
            strive to protect your information, we cannot guarantee absolute security.
          </p>
        </div>
        <div class="about-visual">
          <div class="about-card">
            <div class="about-card-icon">🔐</div>
            <h3>Encryption</h3>
            <p>All sensitive data is encrypted using industry-standard protocols.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">🛡️</div>
            <h3>Secure Storage</h3>
            <p>Your data is stored on secure servers with multiple layers of protection.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">👁️</div>
            <h3>Continuous Monitoring</h3>
            <p>We actively monitor for security threats and suspicious activities.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Your Rights Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-center">
        <span class="about-label">Your Privacy Rights</span>
        <h2 class="about-heading">What Are Your Rights?</h2>
      </div>
      
      <div class="team-grid">
        <div class="team-member">
          <div class="team-avatar">👁️</div>
          <h3 class="team-name">Access & Review</h3>
          <p class="team-role">View your data</p>
          <p class="team-bio">
            You have the right to access and review the personal information we hold about you. 
            You can view most of your data through your account settings.
          </p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">✏️</div>
          <h3 class="team-name">Correction & Update</h3>
          <p class="team-role">Modify your information</p>
          <p class="team-bio">
            You can update or correct your personal information at any time through your account 
            settings or by contacting our support team.
          </p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">🗑️</div>
          <h3 class="team-name">Deletion</h3>
          <p class="team-role">Remove your data</p>
          <p class="team-bio">
            You can request deletion of your personal information, subject to legal retention 
            requirements and legitimate business needs.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- Cookies Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Cookies & Tracking</span>
        <h2 class="about-heading">How We Use Cookies</h2>
        <p class="about-text">
          We use cookies and similar tracking technologies to enhance your experience on our platform. Cookies are 
          small text files stored on your device that help us:
        </p>
        <p class="about-text">
          • Keep you logged in to your account<br>
          • Remember your preferences and settings<br>
          • Analyze platform usage and performance<br>
          • Provide personalized content and recommendations<br>
          • Ensure platform security
        </p>
        <p class="about-text">
          You can control cookie settings through your browser preferences. However, disabling cookies may affect 
          your ability to use certain features of the platform.
        </p>
      </div>
    </div>
  </section>

  <!-- Updates Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Policy Updates</span>
        <h2 class="about-heading">Changes to This Privacy Policy</h2>
        <p class="about-text">
          We may update this Privacy Policy from time to time to reflect changes in our practices, technology, 
          legal requirements, or other factors. We will notify you of any material changes by:
        </p>
        <p class="about-text">
          • Posting the updated policy on this page with a new "Last Updated" date<br>
          • Sending you an email notification (for significant changes)<br>
          • Displaying a prominent notice on our platform
        </p>
        <p class="about-text">
          We encourage you to review this Privacy Policy periodically to stay informed about how we protect your 
          information. Your continued use of the platform after changes indicates your acceptance of the updated policy.
        </p>
      </div>
    </div>
  </section>

  <!-- Contact Section -->
  <section class="about-cta">
    <div class="container">
      <div class="about-cta-content">
        <h2 class="about-cta-title">Questions About Privacy?</h2>
        <p class="about-cta-text">If you have questions about this Privacy Policy or how we handle your data, please contact us.</p>
        <div class="about-cta-actions">
          <a href="mailto:privacy@listleap.com" class="btn btn--primary btn--large">Contact Privacy Team</a>
          <a href="trust_safety.php" class="btn btn--outline btn--large">Trust & Safety</a>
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

