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
            error_log("Showing requests query failed in about.php: " . $e->getMessage());
        }
        
        // Total count
        $unread_count = $unread_messages + $seller_notifications + $buyer_notifications;
    } catch (PDOException $e) {
        // Silently handle error, unread_count remains 0
        error_log("Database error in about.php: " . $e->getMessage());
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>About Us — ListLeap</title>
  <meta name="description" content="Learn about ListLeap's mission to revolutionize real estate transactions through innovative technology." />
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
        <h1 class="about-hero-title">Revolutionizing Real Estate, One Transaction at a Time</h1>
        <p class="about-hero-subtitle">ListLeap is on a mission to make buying and selling homes as simple, transparent, and efficient as possible.</p>
      </div>
    </div>
  </section>

  <!-- Mission Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-grid">
        <div class="about-content">
          <span class="about-label">Our Mission</span>
          <h2 class="about-heading">Empowering Everyone to Leap into Homeownership</h2>
          <p class="about-text">
            We believe that buying or selling a home shouldn't be complicated, expensive, or stressful. 
            That's why we've built a platform that puts control back in your hands—combining powerful 
            tools, transparent pricing, and seamless communication all in one place.
          </p>
          <p class="about-text">
            Whether you're a first-time homebuyer or an experienced seller, ListLeap helps you navigate 
            the real estate journey with confidence and ease.
          </p>
        </div>
        <div class="about-visual">
          <div class="about-card">
            <div class="about-card-icon">🏠</div>
            <h3>Simplified Process</h3>
            <p>Create listings, manage showings, and communicate with buyers—all in one platform.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">💬</div>
            <h3>Direct Communication</h3>
            <p>Chat directly with sellers or buyers, schedule viewings, and negotiate offers seamlessly.</p>
          </div>
          <div class="about-card">
            <div class="about-card-icon">🔒</div>
            <h3>Secure & Transparent</h3>
            <p>Every transaction is protected with verified identities and secure payment processing.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Values Section -->
  <section class="about-section about-section--alt">
    <div class="container">
      <div class="about-center">
        <span class="about-label">Our Values</span>
        <h2 class="about-heading">What Drives Us</h2>
      </div>
      
      <div class="values-grid">
        <div class="value-item">
          <div class="value-icon">🎯</div>
          <h3 class="value-title">Transparency</h3>
          <p class="value-text">No hidden fees, no surprises. Just honest, straightforward service.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">⚡</div>
          <h3 class="value-title">Innovation</h3>
          <p class="value-text">We're constantly improving our platform with cutting-edge technology.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">🤝</div>
          <h3 class="value-title">Trust</h3>
          <p class="value-text">Building lasting relationships through verified users and secure transactions.</p>
        </div>
        
        <div class="value-item">
          <div class="value-icon">🚀</div>
          <h3 class="value-title">Efficiency</h3>
          <p class="value-text">Save time and money with streamlined processes and smart automation.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Team Section -->
  <section class="about-section">
    <div class="container">
      <div class="about-center">
        <span class="about-label">Our Team</span>
        <h2 class="about-heading">Built by Real Estate Enthusiasts</h2>
        <p class="about-text-center">
          Our diverse team combines expertise in real estate, technology, and user experience 
          to create a platform that truly serves the needs of modern homebuyers and sellers.
        </p>
      </div>
      
      <div class="team-grid">
        <div class="team-member">
          <div class="team-avatar">👨‍💼</div>
          <h3 class="team-name">Product Team</h3>
          <p class="team-role">Building intuitive experiences</p>
          <p class="team-bio">Designing every feature with user needs at the forefront.</p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">👩‍💻</div>
          <h3 class="team-name">Engineering Team</h3>
          <p class="team-role">Powering the platform</p>
          <p class="team-bio">Creating robust, scalable technology that just works.</p>
        </div>
        
        <div class="team-member">
          <div class="team-avatar">🏡</div>
          <h3 class="team-name">Real Estate Experts</h3>
          <p class="team-role">Industry knowledge</p>
          <p class="team-bio">Bringing decades of real estate experience to guide our vision.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA Section -->
  <section class="about-cta">
    <div class="container">
      <div class="about-cta-content">
        <h2 class="about-cta-title">Ready to Make Your Next Move?</h2>
        <p class="about-cta-text">Join thousands of satisfied users who've simplified their real estate journey with ListLeap.</p>
        <div class="about-cta-actions">
          <?php if (empty($username)): ?>
          <a href="../user/register.php" class="btn btn--primary btn--large">Get Started Free</a>
          <a href="../user/view_lists.php" class="btn btn--outline btn--large">Browse Listings</a>
          <?php else: ?>
          <a href="../seller_panel/listing/intro.php" class="btn btn--primary btn--large">Create a Listing</a>
          <a href="../user/view_lists.php" class="btn btn--outline btn--large">Browse Properties</a>
          <?php endif; ?>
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

