<?php
/**
 * Title Insurance PDF 뷰어 페이지
 * 업로드된 Title Insurance PDF를 볼 수 있는 페이지
 */

session_start();
require_once '../../config/env_loader.php';

// 로그인 확인
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header('Location: ../../user/login.php');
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

// Post ID와 문서 타입 가져오기
$post_id = filter_input(INPUT_GET, 'post_id', FILTER_VALIDATE_INT);
$doc_type = $_GET['type'] ?? 'rpr'; // 'rpr', 'condo', 'defect', 'dower'

if (!$post_id) {
    die('Invalid post ID');
}

// 문서 타입 검증 및 매핑
if (!in_array($doc_type, ['rpr', 'condo', 'defect', 'dower'])) {
    $doc_type = 'rpr';
}

$document_type_map = [
    'rpr' => 'rpr_title_insurance',
    'condo' => 'condo_package',
    'defect' => 'material_defect_disclosure',
    'dower' => 'dower_consent'
];

$document_type_db = $document_type_map[$doc_type];

try {
    $pdo = getDBConnection();
    
    // 게시물 정보 가져오기
    $stmt = $pdo->prepare('SELECT p.*, p.listing_status, p.title, p.address FROM post p WHERE p.post_id = ?');
    $stmt->execute([$post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        die('게시물을 찾을 수 없습니다.');
    }
    
    // 소유자 확인 (관리자는 모든 게시물 볼 수 있음)
    if ((int)$post['user_id'] !== $user_id && $user_type !== 'admin') {
        die('권한이 없습니다.');
    }
    
    // Legal Papers 정보 가져오기 (문서 타입별로 필터링, 중복 제거)
    $stmt = $pdo->prepare(
        'SELECT lp.*, u.user_name as uploaded_by_name
         FROM legal_papers lp
         LEFT JOIN user u ON lp.user_id = u.user_id
         WHERE lp.post_id = ? AND lp.document_type = ?
         GROUP BY lp.id
         ORDER BY lp.upload_date DESC'
    );
    $stmt->execute([$post_id, $document_type_db]);
    $insurances = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    die('데이터베이스 오류: ' . htmlspecialchars($e->getMessage()));
}

?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $page_titles = [
        'rpr' => 'RPR 또는 Title Insurance',
        'condo' => '콘도 문서 패키지',
        'defect' => 'Material Latent Defect Disclosure',
        'dower' => 'Dower 동의서'
    ];
    ?>
    <title><?= $page_titles[$doc_type] ?> - <?= htmlspecialchars($post['title']) ?></title>
    <link rel="stylesheet" href="../../css/index.css">
    <link rel="stylesheet" href="css/legal_papers.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
  <!-- Header -->
  <header class="topbar">
    <div class="container topbar__row">
      <a class="brand" href="../../index.php">
        <img
          src="../../logo/Transparent (1).png"
          alt="ListLeap"
          class="brand__logo"
          width="202"
          height="59"
        />
      </a>

      <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="navlinks">
        <a href="/company/how_it_works.php">How it works</a>
        <a href="../../user/view_lists.php">Browse listings</a>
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
            <a href="../my_lists.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
              </svg>
              My Listings
            </a>
            <a href="../../user/logout.php" class="user-menu-item logout">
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

  <main class="legal-papers-main">
    <div class="container">
      <!-- Breadcrumb -->
      <div class="breadcrumb">
        <a href="../my_lists.php">My Listings</a>
        <span>/</span>
        <a href="../../user/post.php?post_id=<?= $post_id ?>"><?= htmlspecialchars($post['title']) ?></a>
        <span>/</span>
        <span><?= $page_titles[$doc_type] ?></span>
      </div>

      <!-- Header Section -->
      <div class="page-header">
        <div>
          <?php if ($doc_type === 'condo'): ?>
            <h1><i class="fas fa-building"></i> 콘도 문서 패키지 (Estoppel 포함)</h1>
          <?php elseif ($doc_type === 'defect'): ?>
            <h1><i class="fas fa-exclamation-triangle"></i> Material Latent Defect Disclosure</h1>
          <?php elseif ($doc_type === 'dower'): ?>
            <h1><i class="fas fa-users"></i> Dower 동의서 (해당 시)</h1>
          <?php else: ?>
            <h1><i class="fas fa-file-shield"></i> RPR 또는 Title Insurance</h1>
          <?php endif; ?>
          <p class="property-info">
            <strong><?= htmlspecialchars($post['title']) ?></strong><br>
            <span class="address"><?= htmlspecialchars($post['address']) ?></span>
          </p>
        </div>
        <a href="../my_lists.php" class="btn-back">
          <i class="fas fa-arrow-left"></i> Back to Listings
        </a>
      </div>

      <!-- Info Alert -->
      <?php if ($doc_type === 'condo'): ?>
      <div class="info-alert" style="background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border-left-color: #f59e0b;">
        <i class="fas fa-info-circle" style="color: #f59e0b;"></i>
        <div>
          <strong style="color: #92400e;">콘도 문서 패키지란?</strong>
          <p style="color: #78350f;">콘도 매물의 경우 법적으로 필요한 Estoppel Certificate와 기타 콘도 관련 문서를 업로드하세요.</p>
        </div>
      </div>
      <?php elseif ($doc_type === 'defect'): ?>
      <div class="info-alert" style="background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%); border-left-color: #dc2626;">
        <i class="fas fa-info-circle" style="color: #dc2626;"></i>
        <div>
          <strong style="color: #7f1d1d;">Material Latent Defect Disclosure란?</strong>
          <p style="color: #991b1b;">부동산의 중대한 잠재적 결함에 대한 공개 의무 문서입니다. RECA 규정에 따라 법적으로 필수입니다.</p>
        </div>
      </div>
      <?php elseif ($doc_type === 'dower'): ?>
      <div class="info-alert" style="background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); border-left-color: #6366f1;">
        <i class="fas fa-info-circle" style="color: #6366f1;"></i>
        <div>
          <strong style="color: #312e81;">Dower 동의서란?</strong>
          <p style="color: #4338ca;">배우자가 있는 경우 부동산 매매에 대한 배우자의 법적 동의가 필요합니다. 해당 시 반드시 업로드하세요.</p>
        </div>
      </div>
      <?php else: ?>
      <div class="info-alert">
        <i class="fas fa-info-circle"></i>
        <div>
          <strong>RPR 또는 Title Insurance란?</strong>
          <p>RPR + 시청 컴플라이언스를 Title Insurance로 대체할 수 있는 문서입니다. Under Review 상태의 매물에 대해 RPR 또는 Title Insurance PDF를 업로드하세요.</p>
        </div>
      </div>
      <?php endif; ?>

      <!-- Upload Section -->
      <?php if ($post['listing_status'] === 'under_review'): ?>
      <div class="upload-section">
        <?php
        $upload_titles = [
            'rpr' => 'RPR 또는 Title Insurance 업로드',
            'condo' => '콘도 문서 패키지 업로드',
            'defect' => 'Material Defect Disclosure 업로드',
            'dower' => 'Dower 동의서 업로드'
        ];
        ?>
        <h2><i class="fas fa-cloud-upload-alt"></i> <?= $upload_titles[$doc_type] ?></h2>
        <form id="uploadForm" enctype="multipart/form-data">
          <input type="hidden" name="post_id" value="<?= $post_id ?>">
          <input type="hidden" name="document_type" value="<?= htmlspecialchars($document_type_db) ?>">
          <div class="upload-area" id="uploadArea">
            <i class="fas fa-file-pdf"></i>
            <p class="upload-title">클릭하거나 PDF 파일을 드래그하세요</p>
            <p class="upload-subtitle">최대 10MB까지 업로드 가능</p>
            <input type="file" id="fileInput" name="title_insurance_file" accept=".pdf" style="display: none;">
            <button type="button" class="btn-select" onclick="document.getElementById('fileInput').click();">
              <i class="fas fa-folder-open"></i> 파일 선택
            </button>
          </div>
          <div id="selectedFile" class="selected-file" style="display: none;">
            <i class="fas fa-file-pdf"></i>
            <span id="fileName"></span>
            <button type="button" onclick="clearFileSelection()"><i class="fas fa-times"></i></button>
          </div>
          <button type="submit" class="btn-upload" id="uploadBtn" disabled>
            <i class="fas fa-upload"></i> 업로드
          </button>
        </form>
      </div>
      <?php endif; ?>

      <!-- Uploaded Files Section -->
      <div class="files-section">
        <h2><i class="fas fa-file-archive"></i> 업로드된 파일</h2>
        
        <?php if (empty($insurances)): ?>
          <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p>업로드된 <?= $page_titles[$doc_type] ?>가 없습니다.</p>
          </div>
        <?php else: ?>
          <div class="files-list">
            <?php foreach ($insurances as $insurance): ?>
              <div class="file-item">
                <div class="file-icon">
                  <i class="fas fa-file-pdf"></i>
                </div>
                <div class="file-info">
                  <h3><?= htmlspecialchars($insurance['original_filename']) ?></h3>
                  <div class="file-meta">
                    <span><i class="far fa-calendar"></i> <?= date('Y-m-d H:i', strtotime($insurance['upload_date'])) ?></span>
                    <span><i class="fas fa-hdd"></i> <?= number_format($insurance['file_size'] / 1024, 2) ?> KB</span>
                    <span><i class="fas fa-user"></i> <?= htmlspecialchars($insurance['uploaded_by_name']) ?></span>
                  </div>
                  <?php if (!empty($insurance['notes'])): ?>
                    <div class="file-notes">
                      <i class="fas fa-sticky-note"></i> 
                      <span><?= nl2br(htmlspecialchars($insurance['notes'])) ?></span>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="file-status">
                  <?php
                    $statusClass = '';
                    $statusText = '';
                    $statusIcon = '';
                    
                    switch ($insurance['status']) {
                      case 'uploaded':
                        $statusClass = 'status-uploaded';
                        $statusText = '업로드됨';
                        $statusIcon = 'fa-clock';
                        break;
                      case 'verified':
                        $statusClass = 'status-verified';
                        $statusText = '확인됨';
                        $statusIcon = 'fa-check-circle';
                        break;
                      case 'rejected':
                        $statusClass = 'status-rejected';
                        $statusText = '거부됨';
                        $statusIcon = 'fa-times-circle';
                        break;
                    }
                  ?>
                  <span class="status-badge <?= $statusClass ?>">
                    <i class="fas <?= $statusIcon ?>"></i> <?= $statusText ?>
                  </span>
                </div>
                <div class="file-actions">
                  <a href="../../<?= htmlspecialchars($insurance['file_path']) ?>" target="_blank" class="btn-view">
                    <i class="fas fa-eye"></i> 보기
                  </a>
                  <a href="../../<?= htmlspecialchars($insurance['file_path']) ?>" download class="btn-download">
                    <i class="fas fa-download"></i> 다운로드
                  </a>
                  <button type="button" class="btn-delete" onclick="deleteFile(<?= (int)$insurance['id'] ?>, '<?= htmlspecialchars($insurance['original_filename'], ENT_QUOTES) ?>')">
                    <i class="fas fa-trash"></i> 삭제
                  </button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <script src="../../js/index.js"></script>
  <script src="js/legal_papers.js?v=<?= time() ?>"></script>
</body>
</html>

