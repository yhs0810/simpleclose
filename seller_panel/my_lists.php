<?php
session_start();
require_once '../config/env_loader.php';

// 로그인 확인
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header('Location: ../user/login.php');
    exit();
}

$username  = $_SESSION['username'];
$user_type = $_SESSION['user_type'] ?? 'user';
$user_id   = (int)$_SESSION['user_id'];

// 변호사인 경우 풀네임 가져오기
$display_name = $username; // 기본값은 username
if ($user_type === 'lawyer' && $user_id) {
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
try {
    $pdo_temp = getDBConnection();
    $stmt = $pdo_temp->prepare("SELECT profile_image FROM user WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $profile_image = $stmt->fetchColumn();
} catch (Exception $e) {
    // Ignore error
}

// 삭제 처리 (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    header('Content-Type: application/json');
    $resp = ['success' => false, 'message' => ''];

    $post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    if (!$post_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid post id']);
        exit;
    }

    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();

        // 소유자 확인
        $stmt = $pdo->prepare('SELECT user_id FROM post WHERE post_id = ?');
        $stmt->execute([$post_id]);
        $owner = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$owner || (int)$owner['user_id'] !== $user_id) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }

        // 이미지 경로 미리 조회 (파일 삭제용)
        $stmt = $pdo->prepare('SELECT image_path FROM post_images WHERE post_id = ?');
        $stmt->execute([$post_id]);
        $img_paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // 게시물 삭제 (이미지는 FK CASCADE)
        $stmt = $pdo->prepare('DELETE FROM post WHERE post_id = ? AND user_id = ?');
        $stmt->execute([$post_id, $user_id]);
        if ($stmt->rowCount() < 1) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Delete failed']);
            exit;
        }

        $pdo->commit();

        // 파일 삭제 시도 (베스트 에포트)
        foreach ($img_paths as $p) {
            if (empty($p)) { continue; }
            $p = ltrim($p, '/');
            if (str_starts_with($p, 'seller_panel/')) {
                $p = substr($p, strlen('seller_panel/'));
            }
            // 현재 스크립트 위치 기준(seller_panel/)
            $candidates = [
                $p,
                '../' . $p,
            ];
            foreach ($candidates as $cand) {
                if (@file_exists($cand)) {
                    @unlink($cand);
                    break;
                }
            }
        }

        echo json_encode(['success' => true]);
        exit;
    } catch (Exception $e) {
        if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); }
        echo json_encode(['success' => false, 'message' => 'Server error']);
        exit;
    }
}

// 이미지 경로 보정 (seller_panel 기준)
function resolveImagePathLocal($image) {
    if (empty($image)) {
        return '';
    }

    if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
        return $image;
    }

    // DB에 저장된 경로가 다양한 경우를 대비
    if (str_starts_with($image, 'seller_panel/')) {
        // 현재 페이지가 seller_panel/ 하위이므로 중복을 제거
        return substr($image, strlen('seller_panel/'));
    }
    if (str_starts_with($image, 'listing/file_upload/')) {
        // seller_panel/listing/file_upload/ 로 상대경로가 맞음
        return $image;
    }

    return ltrim($image, './');
}

// 사용자 게시물 조회
$posts = [];
try {
    $pdo = getDBConnection();

    $stmt = $pdo->prepare(
        "SELECT 
            p.*,
            p.listing_status,
            p.current_step,
            p.rejection_reason,
            p.reviewed_at,
            COALESCE(
              NULLIF(TRIM(p.main_image), ''),
              (
                SELECT pi.image_path 
                FROM post_images pi 
                WHERE pi.post_id = p.post_id 
                ORDER BY pi.image_order ASC 
                LIMIT 1
              )
            ) AS display_image
         FROM post p
         WHERE p.user_id = :uid
         ORDER BY p.updated_at DESC, p.created_at DESC, p.post_id DESC"
    );
    $stmt->execute([':uid' => $user_id]);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $posts = [];
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Listings - Listleap</title>
    <link rel="stylesheet" href="../css/index.css">
    <link rel="stylesheet" href="css/my_lists.css?v=<?= time() ?>">
</head>
<body>
  <!-- Header (edit_post.php 와 동일 스타일) -->
  <header class="topbar">
    <div class="container topbar__row">
      <a class="brand" href="../index.php">
        <img
          src="../logo/Transparent (1).png"
          alt="ListLeap"
          class="brand__logo"
          width="202"
          height="59"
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
              <a href="listing/intro.php" class="user-menu-item">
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
              </a>
              <a href="../user/wish_lists.php" class="user-menu-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
                Wishlist
              </a>
              <a href="my_lists.php" class="user-menu-item">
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
              <a href="../user/offer/offers.php" class="user-menu-item">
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
        <a href="../user/view_lists.php" class="mobile-menu-link">Browse listings</a>
        <a href="../index.php#pricing" class="mobile-menu-link">Pricing</a>
      </nav>
      
      <div class="mobile-menu-actions">
        <div class="user-info">
          <p>Welcome, <?= htmlspecialchars($display_name) ?></p>
        </div>
        <?php if ($user_type === 'admin'): ?>
          <a href="../admin/admin_panel.php" class="btn btn--outline">Admin Panel</a>
          <a href="../user/logout.php" class="btn btn--primary">Logout</a>
        <?php else: ?>
          <a href="listing/intro.php" class="btn btn--outline">Create Listing</a>
          <a href="../user/message/message.php" class="btn btn--outline">Messages</a>
          <a href="../user/wish_lists.php" class="btn btn--outline">Wishlist</a>
          <a href="my_lists.php" class="btn btn--outline">My Listings</a>
          <a href="../user/profile/profile.php" class="btn btn--outline">My Profile</a>
          <a href="../user/offer/offers.php" class="btn btn--outline">Offers</a>
          <a href="../user/logout.php" class="btn btn--primary">Logout</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <main class="my-lists-main">
    <div class="my-lists-container">
      <?php
      // Success messages
      if (isset($_GET['success'])):
        if ($_GET['success'] === 'updated_review'):
      ?>
        <div class="alert alert-success" style="margin-bottom: 20px; padding: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; color: #155724;">
          <strong>✓ Listing updated successfully!</strong><br>
          Your listing has been submitted for review. It will be published once approved by our admin team.
        </div>
      <?php
        elseif ($_GET['success'] === 'updated'):
      ?>
        <div class="alert alert-success" style="margin-bottom: 20px; padding: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; color: #155724;">
          <strong>✓ Listing updated successfully!</strong>
        </div>
      <?php
        endif;
      endif;
      ?>
      
      <div class="my-lists-header">
        <h2>My Listings</h2>
        <div class="header-actions">
          <button onclick="openGlobalSchedule()" class="btn-secondary">
            <i class="far fa-calendar"></i> Adjust Schedule
          </button>
          <a href="listing/intro.php" class="btn-primary">+ Create Listing</a>
        </div>
      </div>

      <?php if (empty($posts)): ?>
        <div class="empty-state">
          <div class="empty-icon">🏠</div>
          <h3>No listings yet</h3>
          <p>Start your first listing to showcase your property.</p>
          <a href="listing/intro.php" class="btn-primary">Create Listing</a>
        </div>
      <?php else: ?>
        <div class="my-lists-grid">
          <?php foreach ($posts as $post): ?>
            <?php
              $img = resolveImagePathLocal($post['display_image'] ?? '');
              $listingStatus = $post['listing_status'] ?? 'draft';
              $currentStep = $post['current_step'] ?? 1;
              
              // Status display mapping
              $statusLabels = [
                'draft' => 'Draft',
                'under_review' => 'Under Review',
                'active' => 'Active',
                'rejected' => 'Rejected',
                'sold' => 'Sold',
                'cancelled' => 'Cancelled'
              ];
              $statusLabel = $statusLabels[$listingStatus] ?? ucfirst($listingStatus);
              
              // Determine edit URL based on status and current step
              // Always redirect to step pages for editing (not edit_post.php)
              // Always start from step1 when editing (to review all information from the beginning)
              $editUrl = 'listing/step1.php?draft_id=' . (int)$post['post_id'];
            ?>
            <div class="listing-card <?= $listingStatus === 'rejected' ? 'rejected-post' : '' ?>" data-view-href="../user/post.php?post_id=<?= (int)$post['post_id'] ?>">
              <div class="listing-thumb">
                <?php if (!empty($img)): ?>
                  <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($post['title']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                  <div class="placeholder" style="display:none"><span>No Image</span></div>
                <?php else: ?>
                  <div class="placeholder"><span>No Image</span></div>
                <?php endif; ?>
                <div class="badge status-<?= htmlspecialchars(str_replace('_', '-', strtolower($listingStatus))) ?>"><?= htmlspecialchars($statusLabel) ?></div>
              </div>
              <div class="listing-content">
                <div class="listing-title"><?= htmlspecialchars($post['title']) ?></div>
                
                <?php if ($listingStatus === 'rejected' && !empty($post['rejection_reason'])): ?>
                  <div class="rejection-notice">
                    <strong style="color: #dc2626;">❌ Rejection Reason:</strong>
                    <p style="margin: 8px 0 0; color: #6b7280; font-size: 14px; line-height: 1.5;"><?= htmlspecialchars($post['rejection_reason']) ?></p>
                    <?php if (!empty($post['reviewed_at'])): ?>
                      <small style="color: #9ca3af; font-size: 12px;">Reviewed: <?= date('M j, Y H:i', strtotime($post['reviewed_at'])) ?></small>
                    <?php endif; ?>
                    <div style="background: #fef3c7; border-left: 3px solid #f59e0b; padding: 10px; margin-top: 12px; border-radius: 4px;">
                      <p style="margin: 0; color: #92400e; font-size: 13px; font-weight: 600;">
                        ⚠️ Please edit your listing to address the issues above before resubmitting for review.
                      </p>
                    </div>
                  </div>
                <?php elseif ($listingStatus === 'under_review'): ?>
                  <div class="review-notice" style="background: #fef3c7; padding: 12px; border-radius: 8px; margin: 8px 0; border: 1px solid #fbbf24;">
                    <strong style="color: #92400e;">⏳ Under Review</strong>
                    <p style="margin: 4px 0 0; color: #78350f; font-size: 13px;">Your listing is being reviewed by our admin team. You'll be notified once it's approved.</p>
                  </div>
                <?php endif; ?>
                
                <div class="listing-meta">
                  <span class="price">$<?= number_format((float)$post['price']) ?></span>
                  <span class="meta-item">
                    <img src="../icon/bedroom.jpg" alt="bed" class="meta-icon"> <?= (int)$post['bedrooms'] ?> bds
                  </span>
                  <span class="meta-item">
                    <img src="../icon/bathroom.jpg" alt="bath" class="meta-icon"> <?= (int)$post['bathrooms'] ?> ba
                  </span>
                  <span class="meta-item"><?= number_format((float)$post['area']) ?> sqft</span>
                  <span><?= ucfirst(htmlspecialchars($post['property_type'] ?? 'House')) ?></span>
                </div>
                <div class="listing-address"><?= htmlspecialchars($post['address']) ?></div>
                <div class="listing-actions">
                  <a class="btn-secondary btn-view" href="../user/post.php?post_id=<?= (int)$post['post_id'] ?>">View</a>
                  <?php if ($listingStatus !== 'under_review'): ?>
                    <a class="btn-primary btn-edit <?= $listingStatus === 'rejected' ? 'btn-edit-highlight' : '' ?><?= $listingStatus === 'draft' ? ' btn-continue' : '' ?>" href="<?= htmlspecialchars($editUrl) ?>">
                      <?php if ($listingStatus === 'draft'): ?>
                        ▶️ Continue (Step <?= $currentStep ?>)
                      <?php elseif ($listingStatus === 'rejected'): ?>
                        ✏️ Edit First
                      <?php else: ?>
                        Edit
                      <?php endif; ?>
                    </a>
                  <?php endif; ?>
                  <?php if ($listingStatus === 'rejected'): ?>
                    <button type="button" class="btn-resubmit" data-post-id="<?= (int)$post['post_id'] ?>">
                      🔄 Resubmit
                    </button>
                  <?php endif; ?>
                  <button type="button" class="btn-danger btn-delete" data-post-id="<?= (int)$post['post_id'] ?>">Delete</button>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <script src="../js/index.js" defer></script>
  <script src="js/my_lists.js"></script>

  <!-- Link to message_room CSS for schedule functionality -->
  <link rel="stylesheet" href="../user/message/css/message_room.css">

  <script>
    // Global variables for availability system
    window.availabilityRules = [];
    window.scheduleType = 'weekday';
    window.postId = 0; // Use 0 for global schedule
    window.editingRuleId = null;
    
    // Helper function to format time
    function formatTime(time24) {
      const [hours, minutes] = time24.split(':');
      const hour = parseInt(hours);
      const ampm = hour >= 12 ? 'PM' : 'AM';
      const hour12 = hour % 12 || 12;
      return `${hour12}:${minutes} ${ampm}`;
    }
    
    // Set schedule type (weekday or specific)
    function setScheduleType(type) {
      window.scheduleType = type;
      
      document.querySelectorAll('.toggle-btn').forEach(btn => {
        btn.classList.remove('active');
        if (btn.dataset.type === type) {
          btn.classList.add('active');
        }
      });
      
      if (type === 'weekday') {
        document.getElementById('weekdaySelection').style.display = 'block';
        document.getElementById('specificDateSelection').style.display = 'none';
      } else {
        document.getElementById('weekdaySelection').style.display = 'none';
        document.getElementById('specificDateSelection').style.display = 'block';
      }
    }
    
    // Add availability rule
    function addAvailability() {
      const startDate = document.getElementById('slotStartDate').value;
      const endDate = document.getElementById('slotEndDate').value;
      const startTime = document.getElementById('slotStartTime').value;
      const endTime = document.getElementById('slotEndTime').value;
      
      if (!startDate || !endDate) {
        alert('Please select start and end dates.');
        return;
      }
      
      if (startDate > endDate) {
        alert('End date must be after start date.');
        return;
      }
      
      if (!startTime || !endTime) {
        alert('Please enter start and end times.');
        return;
      }
      
      if (startTime >= endTime) {
        alert('End time must be after start time.');
        return;
      }
      
      const rule = {
        id: Date.now(),
        type: window.scheduleType,
        startDate: startDate,
        endDate: endDate,
        startTime: startTime,
        endTime: endTime
      };
      
      if (window.scheduleType === 'weekday') {
        const weekdayCheckboxes = document.querySelectorAll('.weekday-checkbox input:checked');
        if (weekdayCheckboxes.length === 0) {
          alert('Please select at least one day of the week.');
          return;
        }
        rule.weekdays = Array.from(weekdayCheckboxes).map(cb => parseInt(cb.value));
      } else {
        const specificDate = document.getElementById('specificDate').value;
        if (!specificDate) {
          alert('Please select a specific date.');
          return;
        }
        rule.specificDate = specificDate;
      }
      
      window.availabilityRules.push(rule);
      renderAvailability();
      alert('✅ Time slot added successfully!');
    }
    
    // Render availability list
    function renderAvailability() {
      const listContainer = document.getElementById('availabilityList');
      
      if (window.availabilityRules.length === 0) {
        listContainer.innerHTML = '<div class="empty-state-small"><p>No time slots configured yet</p></div>';
        return;
      }
      
      const weekdayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
      
      let html = '';
      window.availabilityRules.forEach(rule => {
        let typeLabel = '';
        let typeIcon = '';
        let dayInfo = '';
        
        if (rule.type === 'weekday') {
          const days = rule.weekdays.map(d => weekdayNames[d]);
          typeLabel = 'Weekly';
          typeIcon = '<i class="fas fa-calendar-week"></i>';
          dayInfo = days.map(day => `<span class="day-badge">${day}</span>`).join('');
        } else {
          const dateObj = new Date(rule.specificDate);
          typeLabel = 'Specific Date';
          typeIcon = '<i class="fas fa-calendar-day"></i>';
          dayInfo = `<span class="date-badge">${dateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', weekday: 'short' })}</span>`;
        }
        
        const slotsCount = calculateSlotsCount(rule);
        
        html += `
          <div class="availability-rule-item" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; border-radius: 12px; padding: 16px 20px; margin-bottom: 12px; box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3); position: relative; overflow: hidden;">
            <div style="position: absolute; top: 0; right: 0; width: 100px; height: 100px; background: rgba(255,255,255,0.1); border-radius: 50%; transform: translate(30%, -30%);"></div>
            <div style="position: relative; z-index: 1; display: flex; justify-content: space-between; align-items: flex-start;">
              <div style="flex: 1;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                  <span style="color: white; font-size: 18px;">${typeIcon}</span>
                  <span style="color: white; font-weight: 700; font-size: 16px;">${typeLabel}</span>
                  <span style="background: rgba(255,255,255,0.25); color: white; font-size: 11px; font-weight: 600; padding: 3px 8px; border-radius: 12px;">${slotsCount} slots</span>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px;">
                  ${dayInfo}
                </div>
                <div style="display: flex; flex-direction: column; gap: 6px; color: rgba(255,255,255,0.95); font-size: 13px;">
                  <div style="display: flex; align-items: center; gap: 8px;">
                    <i class="far fa-calendar" style="width: 16px;"></i>
                    <span>${new Date(rule.startDate).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })} - ${new Date(rule.endDate).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}</span>
                  </div>
                  <div style="display: flex; align-items: center; gap: 8px;">
                    <i class="far fa-clock" style="width: 16px;"></i>
                    <span>${formatTime(rule.startTime)} - ${formatTime(rule.endTime)}</span>
                  </div>
                </div>
              </div>
              <button class="btn-remove" onclick="removeAvailability(${rule.id})" style="background: rgba(255,255,255,0.2); color: white; border: 2px solid rgba(255,255,255,0.3); border-radius: 8px; padding: 8px 12px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s; backdrop-filter: blur(10px);" onmouseover="this.style.background='rgba(239,68,68,0.9)'; this.style.borderColor='rgba(239,68,68,0.9)';" onmouseout="this.style.background='rgba(255,255,255,0.2)'; this.style.borderColor='rgba(255,255,255,0.3)';">
                <i class="fas fa-times"></i> Remove
              </button>
            </div>
          </div>
          <style>
            .day-badge {
              display: inline-block;
              background: rgba(255,255,255,0.25);
              color: white;
              font-size: 12px;
              font-weight: 600;
              padding: 4px 10px;
              border-radius: 6px;
              backdrop-filter: blur(10px);
            }
            .date-badge {
              display: inline-block;
              background: rgba(255,255,255,0.25);
              color: white;
              font-size: 13px;
              font-weight: 600;
              padding: 4px 12px;
              border-radius: 6px;
              backdrop-filter: blur(10px);
            }
          </style>
        `;
      });
      
      listContainer.innerHTML = html;
    }
    
    // Calculate number of 30-minute slots
    function calculateSlotsCount(rule) {
      const [startHours, startMins] = rule.startTime.split(':').map(Number);
      const [endHours, endMins] = rule.endTime.split(':').map(Number);
      const startMinutes = startHours * 60 + startMins;
      const endMinutes = endHours * 60 + endMins;
      const durationMinutes = endMinutes - startMinutes;
      return Math.floor(durationMinutes / 30);
    }
    
    // Remove availability rule
    function removeAvailability(ruleId) {
      if (!confirm('Are you sure you want to remove this time slot?')) {
        return;
      }
      
      window.availabilityRules = window.availabilityRules.filter(r => r.id !== ruleId);
      renderAvailability();
    }
    
    // Override saveAvailabilityRules for global schedule
    window.originalSaveAvailabilityRules = window.saveAvailabilityRules;
    
    async function saveAvailabilityRulesGlobal() {
      if (typeof window.availabilityRules === 'undefined' || window.availabilityRules.length === 0) {
        alert('Please add at least one time slot before saving.');
        return false;
      }
      
      // Get all user's active posts
      const payload = {
        action: 'save_global',
        rules: window.availabilityRules
      };
      
      try {
        console.log('💾 Saving global availability rules...');
        console.log('📤 Request payload:', JSON.stringify(payload, null, 2));
        
        const response = await fetch('../user/message/availability_api.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json'
          },
          body: JSON.stringify(payload)
        });
        
        console.log('📥 Response status:', response.status, response.statusText);
        
        const responseText = await response.text();
        console.log('📥 Response text:', responseText);
        
        let data;
        try {
          data = JSON.parse(responseText);
        } catch (e) {
          console.error('❌ Failed to parse JSON response:', e);
          console.error('Response was:', responseText);
          alert('Failed to parse server response.');
          return false;
        }
        
        console.log('📥 Parsed response:', data);
        
        if (data.success) {
          console.log('✅ Saved global availability rules');
          return true;
        } else {
          console.error('❌ Failed to save:', data.error);
          alert('Failed to save schedule: ' + data.error);
          return false;
        }
      } catch (e) {
        console.error('❌ Exception:', e);
        alert('Network error occurred.');
        return false;
      }
    }
    
    // Save availability (called by "Save & Apply" button)
    async function saveAvailability() {
      if (window.availabilityRules.length === 0) {
        alert('Please add at least one time slot before saving.');
        return;
      }
      
      const saveBtn = event.target;
      saveBtn.disabled = true;
      saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
      
      const success = await saveAvailabilityRulesGlobal();
      
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="fas fa-save"></i> Save & Apply';
      
      if (success) {
        alert(`✅ Saved successfully!\nApplied to all active listings.`);
        closeGlobalSchedule();
      }
    }
  </script>

  <!-- Global Schedule Modal -->
  <div class="schedule-modal" id="globalScheduleModal" style="display: none;">
    <div class="schedule-modal-overlay" onclick="closeGlobalSchedule()"></div>
    <div class="schedule-modal-content">
      <div class="schedule-modal-header">
        <h3>Manage Global Showing Availability</h3>
        <button class="schedule-modal-close" onclick="closeGlobalSchedule()">×</button>
      </div>
      <div class="schedule-modal-body" id="scheduleModalBody">
        <p style="text-align: center; color: #6b7280;">Loading...</p>
      </div>
    </div>
  </div>

  <script>
    async function openGlobalSchedule() {
      const modal = document.getElementById('globalScheduleModal');
      const body = document.getElementById('scheduleModalBody');
      
      // Inject the schedule form content
      body.innerHTML = `
        <p class="schedule-description">Set date ranges and times for buyers to book 30-minute showing slots.</p>
        
        <div class="add-slot-form">
          <div class="form-section">
            <h5 class="form-section-title"><i class="far fa-calendar-alt"></i> Date Range</h5>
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
          
          <div class="form-section">
            <h5 class="form-section-title"><i class="far fa-clock"></i> Schedule Type</h5>
            <div class="schedule-type-toggle">
              <button type="button" class="toggle-btn active" data-type="weekday" onclick="setScheduleType('weekday')">By Weekday</button>
              <button type="button" class="toggle-btn" data-type="specific" onclick="setScheduleType('specific')">Specific Date</button>
            </div>
          </div>
          
          <div id="weekdaySelection" class="form-section">
            <h5 class="form-section-title">Select Days</h5>
            <div class="weekday-selector">
              <label class="weekday-checkbox"><input type="checkbox" value="1"><span>Mon</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="2"><span>Tue</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="3"><span>Wed</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="4"><span>Thu</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="5"><span>Fri</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="6"><span>Sat</span></label>
              <label class="weekday-checkbox"><input type="checkbox" value="0"><span>Sun</span></label>
            </div>
          </div>
          
          <div id="specificDateSelection" class="form-section" style="display: none;">
            <h5 class="form-section-title">Select Specific Date</h5>
            <div class="form-row">
              <div class="form-group">
                <input type="date" id="specificDate" class="form-input" placeholder="Select date">
              </div>
            </div>
          </div>
          
          <div class="form-section">
            <h5 class="form-section-title"><i class="far fa-clock"></i> Time Range</h5>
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
            <p class="form-hint"><i class="fas fa-info-circle"></i> Buyers can book 30-minute slots within this time range.</p>
          </div>
          
          <button class="btn secondary btn-add" onclick="addAvailability()"><i class="fas fa-plus"></i> Add Time Slot</button>
        </div>
        
        <div class="available-slots-section">
          <h4 style="font-size: 18px; font-weight: 700; color: #1f2937; margin-bottom: 16px;">
            <i class="fas fa-list-check" style="color: #3b82f6; margin-right: 8px;"></i>
            Configured Availability
          </h4>
          <div id="availabilityList" class="available-slots-list">
            <div class="empty-state-small"><p>No time slots configured yet</p></div>
          </div>
        </div>
        
        <button class="btn primary" onclick="saveGlobalAvailability()"><i class="fas fa-save"></i> Save & Apply</button>
      `;
      
      modal.style.display = 'flex';
      document.body.style.overflow = 'hidden';
      
      // Initialize date inputs
      const today = new Date();
      const sixMonthsLater = new Date();
      sixMonthsLater.setMonth(sixMonthsLater.getMonth() + 6);
      
      const todayStr = today.toISOString().split('T')[0];
      const maxDateStr = sixMonthsLater.toISOString().split('T')[0];
      
      document.getElementById('slotStartDate').min = todayStr;
      document.getElementById('slotStartDate').max = maxDateStr;
      document.getElementById('slotStartDate').value = todayStr;
      
      document.getElementById('slotEndDate').min = todayStr;
      document.getElementById('slotEndDate').max = maxDateStr;
      document.getElementById('slotEndDate').value = todayStr;
      
      document.getElementById('specificDate').min = todayStr;
      document.getElementById('specificDate').max = maxDateStr;
      document.getElementById('specificDate').value = todayStr;
      
      // Load saved global availability rules
      await loadGlobalAvailability();
      
      // Render loaded rules
      renderAvailability();
      
      // Setup date range checking
      setupDateRangeCheck();
    }
    
    // Load global availability from server
    async function loadGlobalAvailability() {
      try {
        console.log('📥 Loading global availability...');
        
        const response = await fetch('../user/message/availability_api.php?action=load_global');
        const responseText = await response.text();
        console.log('📥 Response:', responseText);
        
        let data;
        try {
          data = JSON.parse(responseText);
        } catch (e) {
          console.error('❌ Failed to parse JSON:', e);
          window.availabilityRules = [];
          return;
        }
        
        if (data.success) {
          window.availabilityRules = data.rules || [];
          console.log(`✅ Loaded ${window.availabilityRules.length} global availability rules`);
        } else {
          console.error('❌ Failed to load:', data.error);
          window.availabilityRules = [];
        }
      } catch (e) {
        console.error('❌ Exception loading global availability:', e);
        window.availabilityRules = [];
      }
    }
    
    function closeGlobalSchedule() {
      document.getElementById('globalScheduleModal').style.display = 'none';
      document.body.style.overflow = '';
    }
    
    async function saveGlobalAvailability() {
      await saveAvailability();
    }
    
    function setupDateRangeCheck() {
      const startInput = document.getElementById('slotStartDate');
      const endInput = document.getElementById('slotEndDate');
      
      if (startInput && endInput) {
        const handler = function() {
          endInput.min = startInput.value;
          if (endInput.value < startInput.value) {
            endInput.value = startInput.value;
          }
          if (typeof checkDateRange === 'function') {
            checkDateRange();
          }
        };
        
        startInput.addEventListener('change', handler);
        endInput.addEventListener('change', function() {
          if (typeof checkDateRange === 'function') {
            checkDateRange();
          }
        });
      }
    }
  </script>

</body>
</html>


