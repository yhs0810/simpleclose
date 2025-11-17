<?php
/**
 * Lawyer Panel - 변호사 전용 대시보드
 */

require_once 'env_lawyer.php';
require_once 'lawyer_auth.php';

// 변호사 인증 필수
requireLawyerAuth();

// 변호사 사용자 정보 가져오기
$user_info = getLawyerUserInfo();

$err = '';
$success = '';
$transactions = [];
$current_page = $_GET['tab'] ?? 'transactions';

// Load transactions (offers that are accepted)
try {
    $pdo = getDBConnection();
    
    // 담당 거래(오퍼 수락된 건) 자동 표시
    $stmt = $pdo->prepare("
        SELECT o.*, 
               p.title as post_title, 
               p.address, 
               p.price as asking_price,
               u.user_name as buyer_name, 
               u.email as buyer_email,
               seller.user_name as seller_name, 
               seller.email as seller_email
        FROM offers o
        LEFT JOIN post p ON o.post_id = p.post_id
        LEFT JOIN user u ON o.buyer_id = u.user_id
        LEFT JOIN user seller ON p.user_id = seller.user_id
        WHERE o.lawyer_id = :lawyer_id
        AND o.offer_status = 'accepted'
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([':lawyer_id' => $user_info['lawyer_id']]);
    $transactions = $stmt->fetchAll();
    
    // Get lawyer info
    $stmt = $pdo->prepare("SELECT * FROM lawyer WHERE lawyer_id = :lawyer_id");
    $stmt->execute([':lawyer_id' => $user_info['lawyer_id']]);
    $lawyer_info = $stmt->fetch();
    
} catch (Exception $e) {
    $err = 'Database error: ' . $e->getMessage();
    $transactions = [];
    $lawyer_info = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lawyer Panel - Listleap</title>
    <link rel="stylesheet" href="../css/index.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/lawyer_panel.css">
</head>
<body>
  <!-- Header Section -->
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
            <span class="user-name"><?= htmlspecialchars($user_info['full_name'] ?: $user_info['username']) ?></span>
            <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
              <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
          <div class="user-menu">
            <a href="lawyer_panel.php" class="user-menu-item">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1 1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
              </svg>
              Lawyer Panel
            </a>
            <div class="user-menu-divider"></div>
            <a href="../user/logout.php" class="user-menu-item logout">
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
  
  <!-- Lawyer Main Content -->
  <main class="lawyer-main">
    <div class="lawyer-container">
      <!-- Lawyer Header -->
      <div class="lawyer-header">
        <h1>Lawyer Dashboard</h1>
        <p>Manage your transactions and documents</p>
      </div>
      
      <div class="lawyer-content">
    
    <?php if ($err): ?>
        <div class="error">❌ <?= htmlspecialchars($err) ?></div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="success">✅ <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <!-- Lawyer Info Card -->
    <div class="lawyer-info-card">
        <h3>📋 Lawyer Information</h3>
        <div class="info-grid">
            <div class="info-item">
                <span class="info-label">Full Name:</span>
                <span class="info-value"><?= htmlspecialchars($lawyer_info['full_name'] ?? 'N/A') ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Law Firm:</span>
                <span class="info-value"><?= htmlspecialchars($lawyer_info['law_firm_name'] ?? 'N/A') ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Province:</span>
                <span class="info-value"><?= htmlspecialchars($lawyer_info['province'] ?? 'N/A') ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">License Number:</span>
                <span class="info-value"><?= htmlspecialchars($lawyer_info['license_number'] ?? 'N/A') ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Status:</span>
                <span class="info-value status-badge status-<?= strtolower($lawyer_info['status'] ?? 'active') ?>">
                    <?= ucfirst($lawyer_info['status'] ?? 'active') ?>
                </span>
            </div>
        </div>
    </div>
    
    <div class="tabs">
        <span class="tab <?= $current_page === 'transactions' ? 'active' : '' ?>">
            <a href="?tab=transactions" style="text-decoration: none; color: inherit;">
                📋 거래 목록 (<?= count($transactions) ?>)
            </a>
        </span>
        <span class="tab <?= $current_page === 'documents' ? 'active' : '' ?>">
            <a href="?tab=documents" style="text-decoration: none; color: inherit;">
                📄 문서 관리
            </a>
        </span>
        <span class="tab <?= $current_page === 'trust' ? 'active' : '' ?>">
            <a href="?tab=trust" style="text-decoration: none; color: inherit;">
                💰 Trust Ledger
            </a>
        </span>
        <span class="tab <?= $current_page === 'closing' ? 'active' : '' ?>">
            <a href="?tab=closing" style="text-decoration: none; color: inherit;">
                📅 Closing 일정
            </a>
        </span>
    </div>
    
    <?php if ($current_page === 'transactions'): ?>
        <h2>📋 거래 목록 보기</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">담당 거래(오퍼 수락된 건) 자동 표시</p>
        <?php if (empty($transactions)): ?>
            <p>✅ 현재 담당 중인 거래가 없습니다.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Property</th>
                        <th>Buyer</th>
                        <th>Seller</th>
                        <th>Asking Price</th>
                        <th>Offer Amount</th>
                        <th>Closing Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td><?= $transaction['offer_id'] ?></td>
                            <td>
                                <a href="../user/post.php?post_id=<?= $transaction['post_id'] ?>" target="_blank" style="color: #3b82f6; text-decoration: none;">
                                    <?= htmlspecialchars($transaction['post_title']) ?>
                                </a>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($transaction['address']) ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($transaction['buyer_name']) ?>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($transaction['buyer_email']) ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($transaction['seller_name']) ?>
                                <br>
                                <small style="color: #6b7280;"><?= htmlspecialchars($transaction['seller_email']) ?></small>
                            </td>
                            <td style="font-weight: 600;">$<?= number_format($transaction['asking_price']) ?></td>
                            <td style="font-weight: 600; color: #10b981;">$<?= number_format($transaction['offer_amount']) ?></td>
                            <td>
                                <?php if ($transaction['closing_date']): ?>
                                    <?= date('M j, Y', strtotime($transaction['closing_date'])) ?>
                                <?php else: ?>
                                    <span style="color: #9ca3af;">Not set</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?tab=documents&offer_id=<?= $transaction['offer_id'] ?>" class="btn-action btn-view">
                                        📄 Documents
                                    </a>
                                    <a href="?tab=trust&offer_id=<?= $transaction['offer_id'] ?>" class="btn-action btn-messages">
                                        💰 Trust
                                    </a>
                                    <a href="?tab=closing&offer_id=<?= $transaction['offer_id'] ?>" class="btn-action btn-posts">
                                        📅 Closing
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
    <?php elseif ($current_page === 'documents'): ?>
        <h2>📄 문서 열람 / 다운로드</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">RPC, Schedule, Dower Form, RPR 등</p>
        
        <?php
        $offer_id = $_GET['offer_id'] ?? null;
        $post_id = null;
        $legal_docs = [];
        $docs_by_type = [];
        $is_condo = false;
        $closing_status = null;
        
        if ($offer_id) {
            try {
                // Get offer and post info
                $stmt = $pdo->prepare("
                    SELECT o.*, p.post_id, p.property_type, p.closing_status
                    FROM offers o
                    LEFT JOIN post p ON o.post_id = p.post_id
                    WHERE o.offer_id = ? AND o.lawyer_id = ?
                ");
                $stmt->execute([$offer_id, $user_info['lawyer_id']]);
                $offer = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($offer) {
                    $post_id = $offer['post_id'];
                    $is_condo = isset($offer['property_type']) && strpos(strtolower($offer['property_type']), 'condo') !== false;
                    $closing_status = $offer['closing_status'] ?? null;
                    
                    // Get legal documents
                    $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? ORDER BY COALESCE(created_at, upload_date) DESC");
                    $stmt->execute([$post_id]);
                    $legal_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Group documents by type
                    foreach ($legal_docs as $doc) {
                        $docs_by_type[$doc['document_type']][] = $doc;
                    }
                }
            } catch (Exception $e) {
                error_log("Error fetching documents: " . $e->getMessage());
            }
        }
        ?>
        
        <?php if ($offer_id && $post_id): ?>
            <div style="margin-bottom: 24px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                <h3 style="margin: 0 0 12px 0; font-size: 18px; color: #1f2937;">Offer #<?= $offer_id ?></h3>
                <p style="margin: 0; color: #6b7280;">Post ID: <?= $post_id ?></p>
                <?php if ($closing_status): ?>
                    <p style="margin: 8px 0 0 0;">
                        <strong>Status:</strong> 
                        <span style="padding: 4px 8px; background: <?= $closing_status === 'ready_to_close' ? '#dcfce7' : '#fef3c7' ?>; color: <?= $closing_status === 'ready_to_close' ? '#166534' : '#92400e' ?>; border-radius: 4px; font-size: 12px; font-weight: 600;">
                            <?= ucfirst(str_replace('_', ' ', $closing_status)) ?>
                        </span>
                    </p>
                <?php endif; ?>
            </div>
            
            <?php if ($is_condo): ?>
                <!-- Condo Documents Section -->
                <div style="margin-bottom: 32px; padding: 20px; background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb;">
                    <h3 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 600; color: #1f2937;">🏢 Condo Documents</h3>
                    
                    <?php
                    // Check which documents are uploaded
                    $condo_doc_status = [
                        'land_title' => isset($docs_by_type['condo_land_title']) && !empty($docs_by_type['condo_land_title']),
                        'plan' => isset($docs_by_type['condo_plan']) && !empty($docs_by_type['condo_plan']),
                        'estoppel' => isset($docs_by_type['condo_estoppel']) && !empty($docs_by_type['condo_estoppel']),
                        'bylaws' => isset($docs_by_type['condo_bylaws']) && !empty($docs_by_type['condo_bylaws']),
                        'financial' => isset($docs_by_type['condo_financial']) && !empty($docs_by_type['condo_financial']),
                        'reserve_fund' => isset($docs_by_type['condo_reserve_fund']) && !empty($docs_by_type['condo_reserve_fund']),
                        'insurance' => isset($docs_by_type['condo_insurance']) && !empty($docs_by_type['condo_insurance']),
                        'management_agreement' => isset($docs_by_type['condo_management_agreement']) && !empty($docs_by_type['condo_management_agreement']),
                        'parking_storage' => isset($docs_by_type['condo_parking_storage']) && !empty($docs_by_type['condo_parking_storage'])
                    ];
                    
                    $required_docs = ['estoppel', 'bylaws', 'financial', 'reserve_fund', 'insurance'];
                    $all_required_uploaded = true;
                    foreach ($required_docs as $doc_key) {
                        if (!$condo_doc_status[$doc_key]) {
                            $all_required_uploaded = false;
                            break;
                        }
                    }
                    ?>
                    
                    <!-- Document Status -->
                    <div style="margin-bottom: 24px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                            <span style="font-weight: 600; color: #1f2937;">Document Upload Status</span>
                            <?php if ($all_required_uploaded): ?>
                                <span style="padding: 4px 12px; background: #dcfce7; color: #166534; border-radius: 4px; font-size: 12px; font-weight: 600;">
                                    ✓ Ready to Close
                                </span>
                            <?php else: ?>
                                <span style="padding: 4px 12px; background: #fef3c7; color: #92400e; border-radius: 4px; font-size: 12px; font-weight: 600;">
                                    ⚠ Pending Documents
                                </span>
                            <?php endif; ?>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px;">
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['land_title'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['land_title'] ? '✓' : '⬜' ?> Land Title
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['plan'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['plan'] ? '✓' : '⬜' ?> Condominium Plan
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['estoppel'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['estoppel'] ? '✓' : '⬜' ?> Estoppel Certificate
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['bylaws'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['bylaws'] ? '✓' : '⬜' ?> Bylaws
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['financial'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['financial'] ? '✓' : '⬜' ?> Financial Statements
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['reserve_fund'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['reserve_fund'] ? '✓' : '⬜' ?> Reserve Fund Study
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['insurance'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['insurance'] ? '✓' : '⬜' ?> Insurance Certificate
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['management_agreement'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['management_agreement'] ? '✓' : '⬜' ?> Management Agreement (Optional)
                                </span>
                            </div>
                            <div style="padding: 8px;">
                                <span style="color: <?= $condo_doc_status['parking_storage'] ? '#166534' : '#6b7280' ?>;">
                                    <?= $condo_doc_status['parking_storage'] ? '✓' : '⬜' ?> Parking / Storage Proof (Optional)
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Document List -->
                    <div style="margin-top: 24px;">
                        <h4 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Available Documents</h4>
                        <div style="display: grid; gap: 12px;">
                            <?php
                            $condo_doc_types = [
                                'condo_land_title' => 'Land Title',
                                'condo_plan' => 'Condominium Plan',
                                'condo_estoppel' => 'Estoppel Certificate',
                                'condo_bylaws' => 'Bylaws',
                                'condo_financial' => 'Financial Statements',
                                'condo_reserve_fund' => 'Reserve Fund Study',
                                'condo_insurance' => 'Insurance Certificate',
                                'condo_management_agreement' => 'Management Agreement',
                                'condo_parking_storage' => 'Parking / Storage Proof'
                            ];
                            
                            foreach ($condo_doc_types as $doc_type => $doc_label):
                                if (isset($docs_by_type[$doc_type]) && !empty($docs_by_type[$doc_type])):
                                    foreach ($docs_by_type[$doc_type] as $doc):
                            ?>
                                <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                        </svg>
                                        <div>
                                            <div style="font-weight: 600; color: #1f2937;"><?= htmlspecialchars($doc_label) ?></div>
                                            <div style="font-size: 12px; color: #6b7280;"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></div>
                                        </div>
                                    </div>
                                    <a href="/seller_panel/legal_papers/view_legal_papers.php?post_id=<?= $post_id ?>&type=condo&doc_id=<?= $doc['id'] ?>" 
                                       target="_blank" 
                                       style="padding: 6px 12px; background: #3b82f6; color: white; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: 500;">
                                        View
                                    </a>
                                </div>
                            <?php
                                    endforeach;
                                endif;
                            endforeach;
                            ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- All Other Documents -->
            <div style="margin-top: 32px; padding: 20px; background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb;">
                <h3 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 600; color: #1f2937;">All Legal Documents</h3>
                <?php if (empty($legal_docs)): ?>
                    <p style="color: #6b7280;">No documents uploaded yet.</p>
                <?php else: ?>
                    <div style="display: grid; gap: 12px;">
                        <?php foreach ($legal_docs as $doc): ?>
                            <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                        <polyline points="14 2 14 8 20 8"/>
                                    </svg>
                                    <div>
                                        <div style="font-weight: 600; color: #1f2937;"><?= htmlspecialchars($doc['document_type']) ?></div>
                                        <div style="font-size: 12px; color: #6b7280;"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></div>
                                    </div>
                                </div>
                                <a href="/seller_panel/legal_papers/view_legal_papers.php?post_id=<?= $post_id ?>&doc_id=<?= $doc['id'] ?>" 
                                   target="_blank" 
                                   style="padding: 6px 12px; background: #3b82f6; color: white; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: 500;">
                                    View
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p style="color: #6b7280;">Please select a transaction from the Transactions tab to view documents.</p>
        <?php endif; ?>
        
    <?php elseif ($current_page === 'trust'): ?>
        <h2>💰 Trust Ledger 관리</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">디파짓 입금 확인 / 잔금 송금 내역 업로드</p>
        <p>Trust Ledger 관리 기능은 곧 구현됩니다.</p>
        
    <?php elseif ($current_page === 'closing'): ?>
        <h2>📅 Closing 일정 업데이트</h2>
        <p style="color: #6b7280; margin-bottom: 20px;">클로징일 / 완료 상태 변경</p>
        <p>Closing 일정 관리 기능은 곧 구현됩니다.</p>
        
    <?php endif; ?>
    
    
        </div>
      </div>
    </div>
  </main>
  
  <!-- Footer Section -->
  <footer class="footer-light">
    <div class="container foot__top">
      <div class="foot__brand">
        <a class="brand" href="../index.php">
          <img
            src="../logo/Transparent (1).png"
            alt="ListLeap"
            class="brand__logo"
            width="195"
            height="52"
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
          <a href="../company/about.php">About</a>
          <a href="../company/trust_safety.php">Trust &amp; Safety</a>
          <a href="../company/Help_center.php">Help Center</a>
        </div>
        <div class="foot__col">
          <h4>Legal</h4>
          <a href="../company/Privacy_Policy.php">Privacy Policy</a>
          <a href="../company/Terms_of_Service.php">Terms of Service</a>
        </div>
      </div>
    </div>
    <div class="container foot__bottom">
      <span>© 2025 ListLeap. All rights reserved.</span>
    </div>
  </footer>
  
  <script src="../js/index.js" defer></script>
  <script src="js/lawyer_panel.js" defer></script>
</body>
</html>

