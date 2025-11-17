<?php
session_start();
require_once '../config/env_loader.php';

// 사용자 인증 확인
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// AJAX 요청 처리 - 메인 이미지 설정
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_main_image') {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    $post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    $image_id = filter_input(INPUT_POST, 'image_id', FILTER_VALIDATE_INT);

    if (!$post_id || !$image_id) {
        $response['message'] = 'Invalid post or image ID.';
        echo json_encode($response);
        exit();
    }

    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();

        // 사용자가 해당 게시물의 소유자인지 확인
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $post_owner = $stmt->fetch();

        if (!$post_owner || $post_owner['user_id'] != $_SESSION['user_id']) {
            $response['message'] = 'Unauthorized action.';
            echo json_encode($response);
            exit();
        }

        // 해당 이미지의 경로 가져오기
        $stmt = $pdo->prepare("SELECT image_path FROM post_images WHERE image_id = ? AND post_id = ?");
        $stmt->execute([$image_id, $post_id]);
        $image_path = $stmt->fetchColumn();

        if (!$image_path) {
            $response['message'] = 'Image not found for this post.';
            echo json_encode($response);
            exit();
        }

        // 메인 이미지 업데이트
        $stmt = $pdo->prepare("UPDATE post SET main_image = ? WHERE post_id = ?");
        $stmt->execute([$image_path, $post_id]);

        $pdo->commit();
        $response['success'] = true;
        $response['new_main_image_path'] = $image_path;
        $response['message'] = 'Main image updated successfully.';

    } catch (Exception $e) {
        $pdo->rollBack();
        $response['message'] = 'Database error: ' . $e->getMessage();
    }

    echo json_encode($response);
    exit();
}

$username = $_SESSION['username'];
$user_type = $_SESSION['user_type'] ?? 'user';
$user_id = (int)$_SESSION['user_id'];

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

// 이미지 경로 보정 (seller_panel 기준)
function resolveImagePathLocal($image) {
    if (empty($image)) {
        return '';
    }

    if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
        return $image;
    }

    // '/seller_panel/...' or 'seller_panel/...'
    $image = ltrim($image, '/');
    if (str_starts_with($image, 'seller_panel/')) {
        $image = substr($image, strlen('seller_panel/'));
    }

    // 최종적으로 seller_panel 기준 상대 경로가 되도록
    // listing/file_upload/... 형태는 그대로 사용
    if (str_starts_with($image, 'listing/file_upload/')) {
        return $image;
    }

    return $image;
}

// Post ID 확인
$post_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($post_id <= 0) {
    header("Location: my_lists.php");
    exit();
}

try {
    $pdo = getDBConnection();
    
    // 게시물 정보 가져오기 (소유자 확인)
    $stmt = $pdo->prepare("
        SELECT p.*, u.user_name 
        FROM post p 
        JOIN user u ON p.user_id = u.user_id 
        WHERE p.post_id = ? AND p.user_id = ?
    ");
    $stmt->execute([$post_id, $_SESSION['user_id']]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        header("Location: my_lists.php");
        exit();
    }
    
    // 기존 이미지들 가져오기
    $stmt = $pdo->prepare("SELECT * FROM post_images WHERE post_id = ? ORDER BY image_id");
    $stmt->execute([$post_id]);
    $existing_images = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    die("Database connection failed. Please contact administrator.");
}

// POST 요청 처리 (업데이트)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $price = (int)$_POST['price'];
        $bedrooms = (int)$_POST['bedrooms'];
        $bathrooms = (int)$_POST['bathrooms'];
        $area = (int)$_POST['area'];
        $address = trim($_POST['address']);
        $property_type = trim($_POST['property_type']);
        $latitude = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : null;
        $longitude = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : null;
        
        // 삭제할 이미지 ID들 처리
        $images_to_delete = [];
        if (isset($_POST['delete_images']) && is_array($_POST['delete_images'])) {
            $images_to_delete = array_map('intval', $_POST['delete_images']);
        }
        
        // 유효성 검사
        if (empty($title) || empty($description) || $price <= 0 || $bedrooms < 0 || $bathrooms < 0 || $area <= 0 || empty($address) || empty($property_type)) {
            $error_message = "모든 필드를 올바르게 입력해주세요.";
        } else {
            // Handle multiple image uploads (same as seller_dash_board.php)
            $new_images = [];
            $upload_dir = 'listing/file_upload/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            if (isset($_FILES['property_images']) && !empty($_FILES['property_images']['name'][0])) {
                $max_size = 100 * 1024 * 1024; // 100MB in bytes
                $max_files = 10; // Maximum 10 images
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                
                $file_count = count($_FILES['property_images']['name']);
                if ($file_count > $max_files) {
                    $error_message = "Too many images. Maximum {$max_files} images allowed.";
                } else {
                    for ($i = 0; $i < $file_count; $i++) {
                        if ($_FILES['property_images']['error'][$i] === UPLOAD_ERR_OK) {
                            // Check file size
                            if ($_FILES['property_images']['size'][$i] > $max_size) {
                                $error_message = "Image file " . ($i + 1) . " is too large. Maximum size is 100MB.";
                                break;
                            }
                            
                            // Check file extension
                            $file_extension = strtolower(pathinfo($_FILES['property_images']['name'][$i], PATHINFO_EXTENSION));
                            if (!in_array($file_extension, $allowed_extensions)) {
                                $error_message = "Invalid image format for file " . ($i + 1) . ". Please upload JPG, PNG, GIF, or WEBP files.";
                                break;
                            }
                            
                            // Check if filename contains 'icon' (prevent icon files from being uploaded)
                            $original_filename = strtolower($_FILES['property_images']['name'][$i]);
                            if (strpos($original_filename, 'icon') !== false) {
                                $error_message = "Cannot upload icon files as property images. File: " . $_FILES['property_images']['name'][$i];
                                break;
                            }
                            
                            // Generate unique filename with more randomness
                            $filename = uniqid() . '_' . time() . '_' . $i . '_' . bin2hex(random_bytes(4)) . '.' . $file_extension;
                            $upload_path = $upload_dir . $filename;
                            
                            // Move uploaded file
                            if (move_uploaded_file($_FILES['property_images']['tmp_name'][$i], $upload_path)) {
                                $new_images[] = $upload_path;
                            } else {
                                $error_message = "Failed to upload image " . ($i + 1) . ".";
                                break;
                            }
                        } elseif ($_FILES['property_images']['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                            $upload_errors = [
                                UPLOAD_ERR_INI_SIZE => "Image file " . ($i + 1) . " is too large. Maximum size is 100MB.",
                                UPLOAD_ERR_FORM_SIZE => "Image file " . ($i + 1) . " is too large. Maximum size is 100MB.",
                                UPLOAD_ERR_PARTIAL => "Image upload " . ($i + 1) . " was incomplete.",
                                UPLOAD_ERR_NO_TMP_DIR => "Temporary directory is missing.",
                                UPLOAD_ERR_CANT_WRITE => "Failed to write image file " . ($i + 1) . ".",
                                UPLOAD_ERR_EXTENSION => "Image upload " . ($i + 1) . " was stopped by extension."
                            ];
                            $error_message = $upload_errors[$_FILES['property_images']['error'][$i]] ?? "Image upload error for file " . ($i + 1) . ": " . $_FILES['property_images']['error'][$i];
                            break;
                        }
                    }
                }
            }
            
            if (!isset($error_message)) {
                // 트랜잭션 시작
                $pdo->beginTransaction();
                
                try {
                    // 이미지 수 검증: 최소 5장 필요
                    // 현재 이미지 수 계산
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM post_images WHERE post_id = ?");
                    $stmt->execute([$post_id]);
                    $current_image_count = $stmt->fetchColumn();
                    
                    // 삭제할 이미지 수
                    $delete_count = !empty($images_to_delete) ? count($images_to_delete) : 0;
                    
                    // 새로 추가할 이미지 수
                    $new_image_count = !empty($new_images) ? count($new_images) : 0;
                    
                    // 최종 이미지 수 계산
                    $final_image_count = $current_image_count - $delete_count + $new_image_count;
                    
                    if ($final_image_count < 5) {
                        $pdo->rollBack();
                        $error_message = "A minimum of 5 images is required. Current: $current_image_count, Deleting: $delete_count, Adding: $new_image_count. Final count would be: $final_image_count";
                        throw new Exception($error_message);
                    }
                    
                    // 게시물 정보 업데이트 (main_image는 기존 것 유지)
                    $main_image = $post['main_image']; // 기존 main_image 유지
                    
                    // 게시물 수정 시 다시 리뷰 상태로 변경 (어드민 승인 필요)
                    $stmt = $pdo->prepare("
                        UPDATE post 
                        SET title = ?, description = ?, price = ?, bedrooms = ?, bathrooms = ?, 
                            area = ?, address = ?, property_type = ?, latitude = ?, longitude = ?, 
                            listing_status = 'under_review', updated_at = NOW()
                        WHERE post_id = ?
                    ");
                    $stmt->execute([
                        $title, $description, $price, $bedrooms, $bathrooms, 
                        $area, $address, $property_type, $latitude, $longitude, $post_id
                    ]);
                    
                    // 삭제할 이미지들 처리
                    if (!empty($images_to_delete)) {
                        // 삭제할 이미지들의 경로 가져오기
                        $placeholders = str_repeat('?,', count($images_to_delete) - 1) . '?';
                        $stmt = $pdo->prepare("SELECT image_path FROM post_images WHERE image_id IN ($placeholders)");
                        $stmt->execute($images_to_delete);
                        $images_to_delete_paths = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        
                        // 파일 시스템에서 삭제
                        foreach ($images_to_delete_paths as $image_path) {
                            if (file_exists($image_path)) {
                                unlink($image_path);
                            }
                        }
                        
                        // 데이터베이스에서 삭제
                        $stmt = $pdo->prepare("DELETE FROM post_images WHERE image_id IN ($placeholders)");
                        $stmt->execute($images_to_delete);
                    }
                    
                    // 새 이미지가 있으면 추가 (기존 이미지는 유지)
                    $new_main_image_path = null;
                    if (!empty($new_images)) {
                        // 기존 이미지들의 최대 order 값 찾기
                        $stmt = $pdo->prepare("SELECT MAX(image_order) as max_order FROM post_images WHERE post_id = ?");
                        $stmt->execute([$post_id]);
                        $result = $stmt->fetch();
                        $next_order = ($result['max_order'] ?? -1) + 1;
                        
                        // 새 이미지들 추가 및 메인 이미지 찾기
                        $stmt = $pdo->prepare("INSERT INTO post_images (post_id, image_path, image_order) VALUES (:post_id, :image_path, :image_order)");
                        $new_main_image_name = $_POST['new_main_image'] ?? null;
                        
                        for ($i = 0; $i < count($new_images); $i++) {
                            $stmt->execute([
                                ':post_id' => $post_id,
                                ':image_path' => $new_images[$i],
                                ':image_order' => $next_order + $i
                            ]);
                            
                            // 이 이미지가 새 메인 이미지로 선택되었는지 확인
                            if ($new_main_image_name) {
                                $uploaded_file_name = $_FILES['property_images']['name'][$i] ?? '';
                                if ($uploaded_file_name === $new_main_image_name) {
                                    $new_main_image_path = $new_images[$i];
                                }
                            }
                        }
                        
                        // 새 이미지가 메인으로 선택되었으면 업데이트
                        if ($new_main_image_path) {
                            $stmt = $pdo->prepare("UPDATE post SET main_image = ? WHERE post_id = ?");
                            $stmt->execute([$new_main_image_path, $post_id]);
                        }
                    }
                    
                    $pdo->commit();
                    header("Location: my_lists.php?success=updated_review");
                    exit();
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    throw $e;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Update error: " . $e->getMessage());
        $error_message = "게시물 업데이트 중 오류가 발생했습니다.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Post - Listleap</title>
    <link rel="stylesheet" href="../css/index.css">
    <link rel="stylesheet" href="css/seller_dashboard.css">
    <link rel="stylesheet" href="css/edit_post.css">
</head>
<body>
  <!-- Header (match index.php) -->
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
    
    <!-- Edit Post Content -->
    <main class="edit-post-main">
        <div class="edit-post-container">
            <div class="edit-post-header">
                <h2>Edit Property Post</h2>
                <p>Update your property listing information</p>
            </div>
            
            <?php if (isset($error_message)): ?>
                <div class="error-message">
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>
            
            <form class="edit-post-form" method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="title">Property Title</label>
                    <input type="text" id="title" name="title" value="<?= htmlspecialchars($post['title']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="4" required><?= htmlspecialchars($post['description']) ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price ($)</label>
                        <input type="number" id="price" name="price" value="<?= $post['price'] ?>" min="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="bedrooms">Bedrooms</label>
                        <input type="number" id="bedrooms" name="bedrooms" value="<?= $post['bedrooms'] ?>" min="0" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="bathrooms">Bathrooms</label>
                        <input type="number" id="bathrooms" name="bathrooms" value="<?= $post['bathrooms'] ?>" min="0" step="0.5" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="area">Area (sq ft)</label>
                        <input type="number" id="area" name="area" value="<?= $post['area'] ?>" min="0" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="address">Address *</label>
                    <div class="address-autocomplete-wrapper">
                        <input 
                            type="text" 
                            id="address" 
                            name="address" 
                            class="form-input"
                            placeholder="Enter full address (e.g., 123 Main St, Calgary, AB)" 
                            value="<?= htmlspecialchars($post['address']) ?>" 
                            required
                            autocomplete="off">
                        <div id="addressSuggestions" class="address-suggestions"></div>
                    </div>
                    <input type="hidden" id="latitude" name="latitude" value="<?= htmlspecialchars($post['latitude'] ?? '') ?>">
                    <input type="hidden" id="longitude" name="longitude" value="<?= htmlspecialchars($post['longitude'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label for="property_type">Property Type</label>
                    <select id="property_type" name="property_type" required>
                        <option value="">Select Property Type</option>
                        <option value="house" <?= $post['property_type'] === 'house' ? 'selected' : '' ?>>House</option>
                        <option value="apartment" <?= $post['property_type'] === 'apartment' ? 'selected' : '' ?>>Apartment</option>
                        <option value="condo" <?= $post['property_type'] === 'condo' ? 'selected' : '' ?>>Condo</option>
                        <option value="townhouse" <?= $post['property_type'] === 'townhouse' ? 'selected' : '' ?>>Townhouse</option>
                        <option value="other" <?= $post['property_type'] === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="property_images">Property Images</label>
                    <input type="file" id="property_images" name="property_images[]" accept="image/*" multiple>
                    <small>Upload new images to replace existing ones (optional, max 100MB each, up to 10 images)</small>
                    
                    <!-- Current Images Display -->
                    <?php if (!empty($existing_images)): ?>
                        <div class="current-images">
                            <h4>Current Images:</h4>
                            <div class="current-images-grid">
                                <?php foreach ($existing_images as $img): ?>
                                    <div class="current-image-item" data-image-id="<?= $img['image_id'] ?>" data-post-id="<?= $post_id ?>">
                                        <div class="image-container">
                                            <?php $resolvedPath = resolveImagePathLocal($img['image_path']); ?>
                                            <img src="<?= htmlspecialchars($resolvedPath) ?>" alt="Current image" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <div class="placeholder" style="display:none"><span>No Image</span></div>
                                            <?php if (basename($img['image_path']) === basename((string)$post['main_image'])): ?>
                                                <div class="main-image-badge">Main Image</div>
                                            <?php else: ?>
                                                <button type="button" class="set-main-image-btn" onclick="setMainImage(<?= $img['image_id'] ?>, <?= $post_id ?>)">Set as Main</button>
                                            <?php endif; ?>
                                        </div>
                                        <div class="current-image-info">
                                            <span><?= basename($img['image_path']) ?></span>
                                            <button type="button" class="delete-image-btn" onclick="deleteImage(<?= $img['image_id'] ?>)">Delete</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- New Image Preview Container -->
                    <div id="image-preview-container" class="image-preview-container" style="display: none;">
                        <h4>New Images Preview:</h4>
                        <div id="image-preview-grid" class="image-preview-grid"></div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn-primary">Update Post</button>
                    <a href="my_lists.php" class="btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </main>
    
    <script src="../js/index.js" defer></script>
    <!-- Map API Keys -->
    <script>
        // MapTiler API Key for map tiles (Google Maps style)
        window.MAPTILER_API_KEY = '<?= htmlspecialchars(env('MAPTILER_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
        // Mapbox API Key for address geocoding
        window.MAPBOX_API_KEY = '<?= htmlspecialchars(env('MAPBOX_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
    </script>
    
    <script src="js/edit_post.js"></script>
</body>
</html>


