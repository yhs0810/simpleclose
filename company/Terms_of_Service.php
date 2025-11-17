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
            error_log("Showing requests query failed in Terms_of_Service.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
        error_log("Database error in Terms_of_Service.php: " . $e->getMessage());
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Terms of Service — ListLeap</title>
  <meta name="description" content="Read the terms and conditions for using the ListLeap real estate marketplace platform." />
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
        <h1 class="about-hero-title">Terms of Service</h1>
        <p class="about-hero-subtitle">Please read these terms carefully before using ListLeap's real estate marketplace platform.</p>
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
        <span class="about-label">Agreement to Terms</span>
        <h2 class="about-heading">Welcome to ListLeap</h2>
        <p class="about-text">
          These Terms of Service ("Terms") constitute a legally binding agreement between you and ListLeap 
          ("Company", "we", "us", or "our") concerning your access to and use of the ListLeap platform, 
          including our website, mobile applications, and related services (collectively, the "Platform").
        </p>
        <p class="about-text">
          By accessing or using the Platform, you agree to be bound by these Terms and our Privacy Policy. 
          If you do not agree to these Terms, you may not access or use the Platform. We reserve the right 
          to modify these Terms at any time, and your continued use of the Platform constitutes acceptance 
          of any changes.
        </p>
      </div>
    </div>
  </section>

  <!-- Eligibility Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-center">
        <span class="about-label">User Eligibility</span>
        <h2 class="about-heading">Who Can Use ListLeap?</h2>
      </div>
      
      <div class="values-grid">
        <div class="value-item">
          <div class="value-icon">🎂</div>
          <h3 class="value-title">Age Requirement</h3>
          <p class="value-text">You must be at least 18 years old to use our Platform and enter into legally binding contracts.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">✅</div>
          <h3 class="value-title">Account Verification</h3>
          <p class="value-text">You must provide accurate information and verify your email address and phone number.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">⚖️</div>
          <h3 class="value-title">Legal Capacity</h3>
          <p class="value-text">You must have the legal capacity to enter into binding agreements in your jurisdiction.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">🚫</div>
          <h3 class="value-title">No Prior Violations</h3>
          <p class="value-text">You must not have been previously banned or suspended from using our Platform.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Account Responsibilities Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-grid">
        <div class="about-content">
          <span class="about-label">Account & Security</span>
          <h2 class="about-heading">Your Account Responsibilities</h2>
          <p class="about-text">
            <strong>Account Creation:</strong><br>
            You must create an account to access certain features of the Platform. You agree to provide accurate, 
            current, and complete information during registration and to update such information to keep it accurate.
          </p>
          <p class="about-text">
            <strong>Account Security:</strong><br>
            You are responsible for maintaining the confidentiality of your account credentials and for all activities 
            that occur under your account. You must immediately notify us of any unauthorized use of your account.
          </p>
          <p class="about-text">
            <strong>One Account Per User:</strong><br>
            You may only create one account. Multiple accounts created by the same person may be suspended or 
            terminated without notice.
          </p>
        </div>
        <div class="about-visual">
          <div class="about-card">
            <div class="about-card-icon">🔑</div>
            <h3>Secure Credentials</h3>
            <p>Keep your password safe and never share it with anyone.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">📧</div>
            <h3>Valid Email</h3>
            <p>Maintain a valid email address for important communications.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">🔔</div>
            <h3>Stay Informed</h3>
            <p>Monitor your account for any suspicious or unauthorized activity.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- User Conduct Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">User Conduct</span>
        <h2 class="about-heading">Acceptable Use Policy</h2>
        <p class="about-text">
          You agree to use the Platform only for lawful purposes and in accordance with these Terms. 
          You agree NOT to:
        </p>
        <p class="about-text">
          • Post false, misleading, or fraudulent property listings or information<br>
          • Harass, threaten, or intimidate other users<br>
          • Impersonate any person or entity or misrepresent your affiliation<br>
          • Violate any applicable laws, regulations, or third-party rights<br>
          • Attempt to gain unauthorized access to the Platform or other users' accounts<br>
          • Upload viruses, malware, or any malicious code<br>
          • Scrape, collect, or harvest user data without permission<br>
          • Use the Platform for commercial solicitation without authorization<br>
          • Interfere with or disrupt the Platform's operation or servers<br>
          • Create multiple accounts or use automated systems (bots) to access the Platform
        </p>
      </div>
    </div>
  </section>

  <!-- Listings & Transactions Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-grid">
        <div class="about-content">
          <span class="about-label">Property Listings</span>
          <h2 class="about-heading">Listing & Transaction Terms</h2>
          <p class="about-text">
            <strong>Seller Responsibilities:</strong><br>
            Sellers must provide accurate, truthful, and complete information about properties listed on the Platform. 
            You represent that you have the legal right to list and sell any property you post. You are responsible 
            for the accuracy of all listing details, photos, and descriptions.
          </p>
          <p class="about-text">
            <strong>Buyer Due Diligence:</strong><br>
            Buyers are responsible for conducting their own due diligence, including property inspections, title 
            searches, and verification of all information before completing any transaction. ListLeap does not 
            guarantee the accuracy of listing information.
          </p>
          <p class="about-text">
            <strong>Platform Role:</strong><br>
            ListLeap is a marketplace platform that connects buyers and sellers. We are not a party to any transactions 
            between users and do not provide real estate, legal, financial, or tax advice.
          </p>
        </div>
        <div class="about-visual">
          <div class="about-card">
            <div class="about-card-icon">📝</div>
            <h3>Accurate Information</h3>
            <p>Ensure all listing details are truthful and up-to-date.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">🔍</div>
            <h3>Verify Properties</h3>
            <p>Always inspect properties and verify information before purchasing.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">⚖️</div>
            <h3>Legal Compliance</h3>
            <p>Follow all applicable laws and regulations in your jurisdiction.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Intellectual Property Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Intellectual Property</span>
        <h2 class="about-heading">Ownership & Content Rights</h2>
        <p class="about-text">
          <strong>Platform Ownership:</strong><br>
          The Platform and its entire contents, features, and functionality (including but not limited to all 
          information, software, text, displays, images, video, and audio, and the design, selection, and arrangement 
          thereof) are owned by ListLeap and are protected by copyright, trademark, and other intellectual property laws.
        </p>
        <p class="about-text">
          <strong>User Content License:</strong><br>
          By posting content on the Platform (including property listings, photos, messages), you grant ListLeap 
          a worldwide, non-exclusive, royalty-free license to use, reproduce, modify, adapt, publish, and display 
          such content for the purpose of operating and promoting the Platform.
        </p>
        <p class="about-text">
          <strong>Content Responsibility:</strong><br>
          You retain ownership of your content but represent that you have all necessary rights to grant the above 
          license. You are solely responsible for your content and any consequences of posting it on the Platform.
        </p>
      </div>
    </div>
  </section>

  <!-- Disclaimer Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-center">
        <span class="about-label">Disclaimers & Limitations</span>
        <h2 class="about-heading">Important Legal Information</h2>
      </div>
      
      <div class="team-grid">
        <div class="team-member">
          <div class="team-avatar">⚠️</div>
          <h3 class="team-name">No Warranties</h3>
          <p class="team-role">As-is service</p>
          <p class="team-bio">
            The Platform is provided "AS IS" and "AS AVAILABLE" without warranties of any kind, either express 
            or implied. We do not warrant that the Platform will be uninterrupted, secure, or error-free.
          </p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">🚫</div>
          <h3 class="team-name">Limitation of Liability</h3>
          <p class="team-role">Limited responsibility</p>
          <p class="team-bio">
            To the fullest extent permitted by law, ListLeap shall not be liable for any indirect, incidental, 
            special, consequential, or punitive damages arising from your use of the Platform.
          </p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">🤝</div>
          <h3 class="team-name">User Transactions</h3>
          <p class="team-role">Independent agreements</p>
          <p class="team-bio">
            We are not responsible for disputes between users. Any transactions between buyers and sellers 
            are independent agreements that we do not control or guarantee.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- Termination Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Account Termination</span>
        <h2 class="about-heading">Suspension & Termination</h2>
        <p class="about-text">
          <strong>Our Rights:</strong><br>
          We reserve the right to suspend or terminate your account and access to the Platform at any time, 
          with or without notice, for any reason, including but not limited to violation of these Terms, 
          fraudulent activity, or conduct that we deem harmful to other users or the Platform.
        </p>
        <p class="about-text">
          <strong>Your Rights:</strong><br>
          You may terminate your account at any time by contacting our support team. Upon termination, your 
          right to access and use the Platform will immediately cease.
        </p>
        <p class="about-text">
          <strong>Effect of Termination:</strong><br>
          Upon termination, we may delete your account and content. Some provisions of these Terms (including 
          disclaimers, limitations of liability, and dispute resolution) will survive termination.
        </p>
      </div>
    </div>
  </section>

  <!-- Governing Law Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-content">
        <span class="about-label">Legal Framework</span>
        <h2 class="about-heading">Governing Law & Dispute Resolution</h2>
        <p class="about-text">
          <strong>Governing Law:</strong><br>
          These Terms shall be governed by and construed in accordance with the laws of the jurisdiction where 
          ListLeap is registered, without regard to its conflict of law provisions.
        </p>
        <p class="about-text">
          <strong>Dispute Resolution:</strong><br>
          Any disputes arising out of or relating to these Terms or the Platform shall first be attempted to 
          be resolved through good-faith negotiations. If negotiations fail, disputes may be resolved through 
          binding arbitration or in the courts of appropriate jurisdiction.
        </p>
        <p class="about-text">
          <strong>Class Action Waiver:</strong><br>
          You agree that any dispute resolution proceedings will be conducted only on an individual basis and 
          not in a class, consolidated, or representative action.
        </p>
      </div>
    </div>
  </section>

  <!-- Contact Section -->
  <section class="about-cta">
    <div class="container">
      <div class="about-cta-content">
        <h2 class="about-cta-title">Questions About Our Terms?</h2>
        <p class="about-cta-text">If you have any questions about these Terms of Service, please contact our legal team.</p>
        <div class="about-cta-actions">
          <a href="mailto:legal@listleap.com" class="btn btn--primary btn--large">Contact Legal Team</a>
          <a href="Privacy_Policy.php" class="btn btn--outline btn--large">Privacy Policy</a>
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

