<?php
/**
 * Admin View All Legal Documents & Photos
 * 모든 문서와 사진을 보여주는 관리자 페이지
 */

require_once 'env_admin.php';
require_once 'admin_auth.php';

// 어드민 인증 필수
requireAdminAuth();

// 어드민 사용자 정보 가져오기
$user_info = getAdminUserInfo();

$err = '';
$success = '';
$post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
$post_info = null;
$images = [];
$legal_docs = [];
$docs_by_type = [];
$included_items = [];
$excluded_items = [];
$item_attachments = [];

if ($post_id <= 0) {
    $err = 'Invalid post ID.';
} else {
    try {
        $pdo = getDBConnection();
        
        // Get post information
        $stmt = $pdo->prepare("
            SELECT p.*, u.user_name, u.email 
            FROM post p 
            LEFT JOIN user u ON p.user_id = u.user_id 
            WHERE p.post_id = ?
        ");
        $stmt->execute([$post_id]);
        $post_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$post_info) {
            $err = 'Post not found.';
        } else {
            // Get all images
            $stmt = $pdo->prepare("
                SELECT * FROM post_images 
                WHERE post_id = ? 
                ORDER BY image_order ASC
            ");
            $stmt->execute([$post_id]);
            $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get all legal documents
            try {
                $stmt = $pdo->prepare("
                    SELECT * FROM legal_papers 
                    WHERE post_id = ? 
                    ORDER BY document_type ASC, upload_date DESC
                ");
                $stmt->execute([$post_id]);
                $legal_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Group documents by type
                $docs_by_type = [];
                foreach ($legal_docs as $doc) {
                    $doc_type = $doc['document_type'] ?? 'other';
                    if (!isset($docs_by_type[$doc_type])) {
                        $docs_by_type[$doc_type] = [];
                    }
                    $docs_by_type[$doc_type][] = $doc;
                }
                
                // Get included/unattached goods and excluded/attached goods
                $included_items = [];
                $excluded_items = [];
                try {
                    if (!empty($post_info['unattached_goods'])) {
                        $decoded = json_decode($post_info['unattached_goods'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            $included_items = $decoded;
                        }
                    }
                    if (!empty($post_info['attached_goods_exceptions'])) {
                        $decoded = json_decode($post_info['attached_goods_exceptions'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            $excluded_items = $decoded;
                        }
                    }
                } catch (Exception $e) {
                    error_log("Error parsing goods JSON: " . $e->getMessage());
                }
                
                // Group item attachments by item_id and item_type
                // Store all attachments with multiple possible keys for flexible matching
                $item_attachments = [];
                $energy_attachments = [];
                $defect_attachments = [];
                
                foreach ($legal_docs as $doc) {
                    // Item attachments (Included/Excluded goods)
                    if (in_array($doc['document_type'], ['item_attachment_photo', 'item_attachment_receipt'])) {
                        $notes = json_decode($doc['notes'] ?? '{}', true);
                        if (isset($notes['item_id']) && isset($notes['item_type'])) {
                            $item_id_from_notes = $notes['item_id'];
                            $item_type_from_notes = $notes['item_type']; // 'included' or 'excluded'
                            
                            // Generate all possible keys for flexible matching
                            $possible_keys = [];
                            
                            // Strategy 1: Direct match: item_type_item_id
                            $possible_keys[] = $item_type_from_notes . '_' . $item_id_from_notes;
                            
                            // Strategy 2: If item_id contains 'unattached_' or 'attached_' prefix
                            if (strpos($item_id_from_notes, 'unattached_') === 0) {
                                $possible_keys[] = 'included_' . $item_id_from_notes;
                                // Extract numeric parts
                                if (preg_match_all('/(\d+)/', $item_id_from_notes, $matches)) {
                                    foreach ($matches[1] as $num) {
                                        $possible_keys[] = 'included_' . $num;
                                        $possible_keys[] = 'included_unattached_' . $num;
                                    }
                                }
                            } elseif (strpos($item_id_from_notes, 'attached_') === 0) {
                                $possible_keys[] = 'excluded_' . $item_id_from_notes;
                                // Extract numeric parts
                                if (preg_match_all('/(\d+)/', $item_id_from_notes, $matches)) {
                                    foreach ($matches[1] as $num) {
                                        $possible_keys[] = 'excluded_' . $num;
                                        $possible_keys[] = 'excluded_attached_' . $num;
                                    }
                                }
                            }
                            
                            // Strategy 3: Extract all numeric parts from item_id
                            if (preg_match_all('/(\d+)/', $item_id_from_notes, $matches)) {
                                foreach ($matches[1] as $num) {
                                    $possible_keys[] = $item_type_from_notes . '_' . $num;
                                }
                            }
                            
                            // Store attachment under all possible keys for maximum matching flexibility
                            foreach (array_unique($possible_keys) as $key) {
                                if (!isset($item_attachments[$key])) {
                                    $item_attachments[$key] = ['photos' => [], 'receipts' => []];
                                }
                                if ($doc['document_type'] === 'item_attachment_photo') {
                                    $item_attachments[$key]['photos'][] = $doc;
                                } else {
                                    $item_attachments[$key]['receipts'][] = $doc;
                                }
                            }
                        }
                    }
                    
                    // Energy equipment attachments
                    if ($doc['document_type'] === 'energy_equipment_photo') {
                        $notes = json_decode($doc['notes'] ?? '{}', true);
                        if (isset($notes['equipment_index'])) {
                            $eq_index = $notes['equipment_index'];
                            if (!isset($energy_attachments[$eq_index])) {
                                $energy_attachments[$eq_index] = [];
                            }
                            $energy_attachments[$eq_index][] = $doc;
                        }
                    }
                    
                    // Material defect attachments
                    if ($doc['document_type'] === 'material_defect_photo') {
                        $notes = json_decode($doc['notes'] ?? '{}', true);
                        if (isset($notes['category_key']) && isset($notes['issue_index'])) {
                            $defect_key = $notes['category_key'] . '_' . $notes['issue_index'];
                            if (!isset($defect_attachments[$defect_key])) {
                                $defect_attachments[$defect_key] = [];
                            }
                            $defect_attachments[$defect_key][] = $doc;
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("Error fetching legal documents: " . $e->getMessage());
                $legal_docs = [];
                $docs_by_type = [];
                $included_items = [];
                $excluded_items = [];
                $item_attachments = [];
                $energy_attachments = [];
                $defect_attachments = [];
            }
        }
    } catch (Exception $e) {
        $err = 'Database error: ' . $e->getMessage();
    }
}

// Document type labels
$doc_type_labels = [
    'rpr_title_insurance' => 'RPR / Title Insurance',
    'city_compliance' => 'Municipal Compliance',
    'condo_package' => 'Estoppel/Status Documents',
    'dower_consent' => 'Dower Consent',
    'land_title' => 'Land Title',
    'vacant_notice' => 'Vacant Notice',
    'lease_documents' => 'Lease Documents',
    'rent_ledger' => 'Rent Ledger',
    'material_defect_disclosure' => 'Material Defect Disclosure',
    'energy_equipment_photo' => 'Energy Equipment Photo',
    'material_defect_photo' => 'Material Defect Photo'
];

/**
 * Generate summary text for goods items
 */
function generateGoodsSummary($items, $item_type) {
    if (empty($items) || !is_array($items)) {
        return 'NA';
    }
    
    $summary_lines = [];
    foreach ($items as $index => $item) {
        $item_name = is_string($item) ? $item : ($item['name'] ?? $item['item_name'] ?? 'Item ' . ($index + 1));
        $brand = is_array($item) ? ($item['brand'] ?? $item['brand_model'] ?? '') : '';
        $location = is_array($item) ? ($item['location'] ?? $item['quantity_location'] ?? '') : '';
        $condition = is_array($item) ? ($item['condition'] ?? '') : '';
        $notes = is_array($item) ? ($item['notes'] ?? '') : '';
        $as_is = is_array($item) && isset($item['as_is']) && $item['as_is'] ? 'As-is, no value consideration' : '';
        
        $line = $item_name;
        if ($brand) $line .= ' (' . $brand . ')';
        if ($location) $line .= ' - ' . $location;
        if ($condition) $line .= ' - Condition: ' . $condition;
        if ($notes) $line .= ' - Notes: ' . $notes;
        if ($as_is) $line .= ' - ' . $as_is;
        
        $summary_lines[] = ($index + 1) . '. ' . $line;
    }
    
    return implode("\n", $summary_lines);
}

/**
 * Format item details for display
 */
function formatItemDetail($value, $label) {
    if (empty($value) || $value === '' || $value === null) {
        return '<span class="goods-detail-value na">NA</span>';
    }
    return '<span class="goods-detail-value">' . htmlspecialchars($value) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View All Documents & Photos - Admin Panel</title>
    <link rel="stylesheet" href="../css/index.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Admin Panel Specific Styles - Minimal Black & White Design */
        .admin-main {
            min-height: 100vh;
            background: #ffffff;
            padding: 2rem 0;
        }
        
        .admin-container {
            max-width: 1600px;
            margin: 0 auto;
            background: white;
            border: 1px solid #000000;
            overflow: hidden;
        }
        
        .admin-header {
            background: #000000;
            color: white;
            padding: 2.5rem;
            text-align: center;
            border-bottom: 2px solid #000000;
        }
        
        .admin-header h1 {
            margin: 0 0 8px 0;
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }
        
        .admin-header p {
            margin: 0;
            font-size: 14px;
            color: #cccccc;
            font-weight: 400;
        }
        
        .admin-content {
            padding: 3rem;
        }
        
        .success {
            color: #000000;
            padding: 12px 16px;
            background: #ffffff;
            border: 1px solid #000000;
            margin: 10px 0;
            font-size: 14px;
        }
        
        .error {
            color: #000000;
            padding: 12px 16px;
            background: #ffffff;
            border: 1px solid #000000;
            margin: 10px 0;
            font-size: 14px;
        }
        
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: #ffffff;
            color: #000000;
            text-decoration: none;
            border: 1px solid #000000;
            margin-bottom: 32px;
            font-weight: 500;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .back-button:hover {
            background: #000000;
            color: #ffffff;
        }
        
        .post-info-card {
            background: #ffffff;
            padding: 32px;
            margin-bottom: 48px;
            border: 1px solid #000000;
        }
        
        .post-info-card h3 {
            margin: 0 0 24px 0;
            color: #000000;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: -0.3px;
            text-transform: uppercase;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        
        .info-label {
            font-size: 11px;
            color: #000000;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .info-value {
            font-size: 16px;
            color: #000000;
            font-weight: 400;
        }
        
        .section-title {
            font-size: 20px;
            font-weight: 700;
            color: #000000;
            margin: 48px 0 32px 0;
            padding-bottom: 16px;
            border-bottom: 2px solid #000000;
            letter-spacing: -0.3px;
            text-transform: uppercase;
        }
        
        .section-title:first-of-type {
            margin-top: 0;
        }
        
        /* Images Grid */
        .images-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 48px;
        }
        
        .image-card {
            background: white;
            border: 1px solid #000000;
            overflow: hidden;
            transition: all 0.2s ease;
        }
        
        .image-card:hover {
            border-color: #000000;
        }
        
        .image-wrapper {
            position: relative;
            width: 100%;
            padding-top: 75%;
            background: #ffffff;
            overflow: hidden;
            border-bottom: 1px solid #000000;
        }
        
        .image-wrapper img {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            cursor: pointer;
        }
        
        .image-info {
            padding: 16px;
        }
        
        .image-order {
            font-size: 11px;
            color: #000000;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        /* Documents List */
        .documents-list {
            display: flex;
            flex-direction: column;
            gap: 0;
            margin-bottom: 0;
        }
        
        .document-card {
            background: white;
            border-left: 1px solid #000000;
            border-right: 1px solid #000000;
            border-top: 1px solid #000000;
            border-bottom: none;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            gap: 24px;
            transition: all 0.2s ease;
        }
        
        .document-card:last-child {
            border-bottom: 1px solid #000000;
        }
        
        .document-card:not(:first-child) {
            border-top: none;
        }
        
        .document-card:hover {
            background: #f9f9f9;
        }
        
        .document-icon {
            width: 48px;
            height: 48px;
            background: #ffffff;
            border: 1px solid #000000;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .document-icon svg {
            width: 24px;
            height: 24px;
            color: #000000;
            stroke-width: 1.5;
        }
        
        .document-info {
            flex: 1;
            min-width: 0;
        }
        
        .document-type {
            font-size: 15px;
            font-weight: 500;
            color: #000000;
            margin-bottom: 8px;
            letter-spacing: -0.2px;
        }
        
        .document-details {
            font-size: 12px;
            color: #666666;
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .document-detail-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .document-detail-item svg {
            width: 14px;
            height: 14px;
            color: #666666;
        }
        
        .document-actions {
            display: flex;
            gap: 12px;
            flex-shrink: 0;
        }
        
        .btn-view-file {
            padding: 10px 20px;
            background: #000000;
            color: white;
            border: 1px solid #000000;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            font-size: 13px;
        }
        
        .btn-view-file:hover {
            background: #ffffff;
            color: #000000;
        }
        
        .btn-view-file svg {
            width: 14px;
            height: 14px;
        }
        
        .empty-state {
            text-align: center;
            padding: 80px 20px;
            background: #ffffff;
            border: 1px solid #000000;
        }
        
        .empty-state svg {
            width: 48px;
            height: 48px;
            color: #000000;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        .empty-state h3 {
            color: #000000;
            margin-bottom: 8px;
            font-size: 16px;
            font-weight: 500;
        }
        
        .empty-state p {
            color: #666666;
            font-size: 13px;
        }
        
        /* Document Group Styles */
        .document-group {
            margin-bottom: 48px;
            background: white;
            border: 1px solid #000000;
            overflow: hidden;
        }
        
        .document-group-header {
            background: #000000;
            color: white;
            padding: 24px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #000000;
        }
        
        .document-group-title {
            font-size: 16px;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            letter-spacing: -0.2px;
            text-transform: uppercase;
        }
        
        .document-group-count {
            background: #ffffff;
            color: #000000;
            padding: 4px 12px;
            border: 1px solid #ffffff;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        
        .document-group-content {
            padding: 0;
        }
        
        .document-group-content > .document-subsection:first-child {
            border-top: none;
        }
        
        .document-group-content > .summary-text {
            border: 1px solid #000000;
            border-top: none;
            padding: 24px 32px;
        }
        
        .document-group-content > .document-subsection:last-child + .summary-text {
            border-top: 1px solid #000000;
        }
        
        .document-group-empty {
            text-align: center;
            padding: 60px 20px;
            color: #666666;
            font-size: 14px;
        }
        
        .document-subsection {
            margin-bottom: 0;
        }
        
        .document-subsection:not(:last-child) {
            border-bottom: 1px solid #000000;
        }
        
        .document-subsection-title {
            font-size: 12px;
            font-weight: 600;
            color: #000000;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
            padding: 20px 32px;
            background: #f9f9f9;
            border-bottom: none;
        }
        
        .document-subsection:first-child .document-subsection-title {
            border-top: none;
        }
        
        .document-subsection:not(:first-child) .document-subsection-title {
            border-top: 1px solid #000000;
        }
        
        /* Goods Summary Styles */
        .goods-summary-section {
            margin-bottom: 32px;
        }
        
        .goods-item-card {
            background: white;
            border-left: 1px solid #000000;
            border-right: 1px solid #000000;
            border-top: 1px solid #000000;
            border-bottom: none;
            padding: 24px 32px;
            margin-bottom: 0;
        }
        
        .goods-item-card:last-child {
            border-bottom: 1px solid #000000;
        }
        
        .goods-items-container {
            border-top: 1px solid #000000;
        }
        
        .goods-items-container .goods-item-card:first-child {
            border-top: none;
        }
        
        .goods-item-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #000000;
        }
        
        .goods-item-name {
            font-size: 16px;
            font-weight: 600;
            color: #000000;
            letter-spacing: -0.2px;
        }
        
        .goods-item-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        
        .goods-detail-item {
            font-size: 13px;
            color: #000000;
        }
        
        .goods-detail-label {
            font-weight: 600;
            color: #000000;
            margin-right: 8px;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.5px;
        }
        
        .goods-detail-value {
            color: #000000;
            font-weight: 400;
        }
        
        .goods-detail-value.na {
            color: #999999;
            font-style: italic;
        }
        
        .goods-attachments {
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid #000000;
        }
        
        .goods-attachments-title {
            font-size: 12px;
            font-weight: 600;
            color: #000000;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .goods-attachments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 16px;
        }
        
        .goods-attachment-item {
            background: #ffffff;
            border: 1px solid #000000;
            padding: 16px;
            text-align: center;
            transition: all 0.2s;
        }
        
        .goods-attachment-item:hover {
            background: #f9f9f9;
        }
        
        .goods-attachment-item a {
            color: #000000;
            text-decoration: none;
            display: block;
        }
        
        .goods-attachment-image {
            width: 100%;
            height: 120px;
            object-fit: cover;
            margin-bottom: 12px;
            cursor: pointer;
            border: 1px solid #000000;
        }
        
        .goods-attachment-name {
            font-size: 11px;
            color: #000000;
            word-break: break-word;
            font-weight: 400;
        }
        
        .summary-text {
            background: #ffffff;
            padding: 24px 32px;
            border-left: 1px solid #000000;
            border-right: 1px solid #000000;
            border-bottom: none;
            border-top: none;
            font-size: 13px;
            line-height: 1.8;
            color: #000000;
            white-space: pre-wrap;
            margin-bottom: 0;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        .document-group-content > .summary-text:first-child {
            border-top: 1px solid #000000;
        }
        
        .document-group-content > .summary-text:last-child {
            border-bottom: 1px solid #000000;
        }
        
        .summary-text + .goods-items-container {
            border-top: none;
        }
        
        /* Image Modal */
        .image-modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.95);
            cursor: pointer;
        }
        
        .image-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .image-modal-content {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            border: 2px solid #ffffff;
        }
        
        .image-modal-close {
            position: absolute;
            top: 24px;
            right: 32px;
            color: white;
            font-size: 36px;
            font-weight: 300;
            cursor: pointer;
            z-index: 2001;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid white;
            background: rgba(0, 0, 0, 0.5);
        }
        
        .image-modal-close:hover {
            background: rgba(0, 0, 0, 0.8);
        }
        
        @media (max-width: 768px) {
            .images-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
                gap: 12px;
            }
            
            .document-card {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .document-actions {
                width: 100%;
                justify-content: flex-start;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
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
            <span class="user-name"><?= htmlspecialchars($user_info['username']) ?></span>
            <svg class="dropdown-arrow" width="12" height="12" viewBox="0 0 12 12" fill="none">
              <path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
          <div class="user-menu">
            <a href="admin_panel.php" class="user-menu-item">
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
          </div>
        </div>
      </div>
    </div>
  </header>
  
  <!-- Admin Main Content -->
  <main class="admin-main">
    <div class="admin-container">
      <!-- Admin Header -->
      <div class="admin-header">
        <h1>View All Documents & Photos</h1>
        <p>Listing ID: #<?= $post_id ?></p>
      </div>
      
      <div class="admin-content">
        <a href="admin_panel.php?tab=posts" class="back-button">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M19 12H5M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          Back to All Posts
        </a>
        
        <?php if ($err): ?>
            <div class="error"><?= htmlspecialchars($err) ?></div>
        <?php elseif ($post_info): ?>
            <!-- Post Information -->
            <div class="post-info-card">
                <h3>Property Information</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Title</span>
                        <span class="info-value"><?= htmlspecialchars($post_info['title']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Price</span>
                        <span class="info-value">CA$<?= number_format($post_info['price']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Address</span>
                        <span class="info-value"><?= htmlspecialchars($post_info['address']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Seller</span>
                        <span class="info-value"><?= htmlspecialchars($post_info['user_name']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Seller Email</span>
                        <span class="info-value"><?= htmlspecialchars($post_info['email']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Status</span>
                        <span class="info-value"><?= ucfirst($post_info['status'] ?? 'draft') ?></span>
                    </div>
                    <?php if (!empty($post_info['property_legal_plan']) || !empty($post_info['property_legal_block']) || !empty($post_info['property_legal_lot'])): ?>
                    <div class="info-item" style="grid-column: 1 / -1;">
                        <span class="info-label">Legal Description</span>
                        <span class="info-value">
                            <?php 
                            $legal_parts = [];
                            if (!empty($post_info['property_legal_plan'])) $legal_parts[] = 'Plan: ' . htmlspecialchars($post_info['property_legal_plan']);
                            if (!empty($post_info['property_legal_block'])) $legal_parts[] = 'Block: ' . htmlspecialchars($post_info['property_legal_block']);
                            if (!empty($post_info['property_legal_lot'])) $legal_parts[] = 'Lot: ' . htmlspecialchars($post_info['property_legal_lot']);
                            echo implode(' | ', $legal_parts);
                            ?>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Photos Section -->
            <h2 class="section-title">Photos (<?= count($images) ?>)</h2>
            <?php if (empty($images)): ?>
                <div class="empty-state">
                    <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                        <circle cx="8.5" cy="8.5" r="1.5"/>
                        <polyline points="21 15 16 10 5 21"/>
                    </svg>
                    <h3>No Photos Uploaded</h3>
                    <p>This listing doesn't have any photos yet.</p>
                </div>
            <?php else: ?>
                <div class="images-grid">
                    <?php foreach ($images as $index => $image): 
                        // Resolve image path - ensure it starts with /
                        $image_path = $image['image_path'];
                        if (!empty($image_path) && !str_starts_with($image_path, 'http') && !str_starts_with($image_path, '/')) {
                            $image_path = '/' . ltrim($image_path, './');
                        }
                        $full_image_path = $image_path;
                    ?>
                        <div class="image-card">
                            <div class="image-wrapper" onclick="openImageModal('<?= htmlspecialchars($image['image_path']) ?>')">
                                <img src="<?= htmlspecialchars($full_image_path) ?>" 
                                     alt="Property photo <?= $image['image_order'] ?>"
                                     loading="lazy"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'100\' height=\'100\'%3E%3Crect fill=\'%23f3f4f6\' width=\'100\' height=\'100\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' text-anchor=\'middle\' dy=\'.3em\' fill=\'%239ca3af\' font-size=\'14\'%3EImage not found%3C/text%3E%3C/svg%3E'">
                            </div>
                            <div class="image-info">
                                <div class="image-order">Order: <?= $image['image_order'] ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Legal Documents Section -->
            <h2 class="section-title">Legal Documents (<?= count($legal_docs) ?>)</h2>
            <?php if (empty($legal_docs)): ?>
                <div class="empty-state">
                    <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                        <polyline points="10 9 9 9 8 9"/>
                    </svg>
                    <h3>No Legal Documents Uploaded</h3>
                    <p>This listing doesn't have any legal documents yet.</p>
                </div>
            <?php else: ?>
                <?php
                // Define document group order and structure
                // RPR and Municipal Compliance should be grouped together
                $document_groups = [
                    'rpr_title_insurance' => [
                        'title' => 'RPR / Title Insurance',
                        'icon' => '',
                        'subsections' => [
                            'rpr_title_insurance' => 'RPR PDF File',
                            'city_compliance' => 'Municipal Compliance PDF File'
                        ]
                    ],
                    'condo_package' => [
                        'title' => 'Estoppel/Status Documents',
                        'icon' => '',
                        'subsections' => [
                            'condo_package' => 'Condo Package Documents'
                        ]
                    ],
                    'dower_consent' => [
                        'title' => 'Dower Consent',
                        'icon' => '',
                        'subsections' => [
                            'dower_consent' => 'Dower Consent Documents'
                        ]
                    ],
                    'land_title' => [
                        'title' => 'Land Title',
                        'icon' => '',
                        'subsections' => [
                            'land_title' => 'Land Title Documents'
                        ]
                    ],
                    'material_defect_disclosure' => [
                        'title' => 'Material Defect Disclosure',
                        'icon' => '',
                        'subsections' => [
                            'material_defect_disclosure' => 'Material Defect Disclosure Documents'
                        ]
                    ],
                    'financing_schedule' => [
                        'title' => 'Financing Schedule',
                        'icon' => '',
                        'subsections' => [
                            'financing_schedule' => 'Financing Schedule PDF'
                        ]
                    ]
                ];
                
                // Show grouped documents
                foreach ($document_groups as $group_key => $group_info):
                    // Check if this group has any documents
                    $has_docs = false;
                    foreach ($group_info['subsections'] as $doc_type => $subsection_title) {
                        if (isset($docs_by_type[$doc_type]) && !empty($docs_by_type[$doc_type])) {
                            $has_docs = true;
                            break;
                        }
                    }
                    
                    if (!$has_docs) continue;
                    
                    // Count total documents in this group
                    $group_count = 0;
                    foreach ($group_info['subsections'] as $doc_type => $subsection_title) {
                        if (isset($docs_by_type[$doc_type])) {
                            $group_count += count($docs_by_type[$doc_type]);
                        }
                    }
                ?>
                    <div class="document-group">
                        <div class="document-group-header">
                            <h3 class="document-group-title">
                                <span><?= htmlspecialchars($group_info['title']) ?></span>
                            </h3>
                            <span class="document-group-count"><?= $group_count ?> file<?= $group_count !== 1 ? 's' : '' ?></span>
                        </div>
                        <div class="document-group-content">
                            <?php foreach ($group_info['subsections'] as $doc_type => $subsection_title): ?>
                                <?php if (isset($docs_by_type[$doc_type]) && !empty($docs_by_type[$doc_type])): ?>
                                    <div class="document-subsection">
                                        <div class="document-subsection-title"><?= htmlspecialchars($subsection_title) ?></div>
                <div class="documents-list">
                                            <?php foreach ($docs_by_type[$doc_type] as $doc): ?>
                        <div class="document-card">
                            <div class="document-icon">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="16" y1="13" x2="8" y2="13"/>
                                    <line x1="16" y1="17" x2="8" y2="17"/>
                                    <polyline points="10 9 9 9 8 9"/>
                                </svg>
                            </div>
                            <div class="document-info">
                                <div class="document-type">
                                                            <?= htmlspecialchars($doc['original_filename']) ?>
                                </div>
                                <div class="document-details">
                                    <div class="document-detail-item">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="12" cy="12" r="10"/>
                                            <polyline points="12 6 12 12 16 14"/>
                                        </svg>
                                        <span><?= date('M j, Y H:i', strtotime($doc['upload_date'])) ?></span>
                                    </div>
                                    <div class="document-detail-item">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                        </svg>
                                        <span><?= number_format($doc['file_size'] / 1024, 1) ?> KB</span>
                                    </div>
                                    <?php if (isset($doc['status'])): ?>
                                        <div class="document-detail-item">
                                                                    <span style="padding: 4px 8px; background: #ffffff; color: #000000; border: 1px solid #000000; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
                                                <?= ucfirst($doc['status']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="document-actions">
                                <a href="../<?= htmlspecialchars($doc['file_path']) ?>" 
                                   class="btn-view-file" 
                                   target="_blank">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    View PDF
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                                        </div>
                </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <!-- Included Unattached Goods Section -->
            <?php if (!empty($included_items) || !empty($excluded_items)): ?>
                <h2 class="section-title">Included & Excluded Goods</h2>
                
                <!-- Included Unattached Goods -->
                <div class="document-group">
                    <div class="document-group-header">
                        <h3 class="document-group-title">
                            <span>Included Unattached Goods</span>
                        </h3>
                        <span class="document-group-count"><?= count($included_items) ?> item<?= count($included_items) !== 1 ? 's' : '' ?></span>
                    </div>
                    <div class="document-group-content">
                        <?php
                        // Check if PDF exists for included goods
                        $included_pdf = null;
                        foreach ($legal_docs as $doc) {
                            if ($doc['document_type'] === 'goods_summary_included') {
                                $included_pdf = $doc;
                                break;
                            }
                        }
                        
                        // Debug: Check all document types for debugging
                        if (!$included_pdf && !empty($included_items)) {
                            error_log("PDF not found for included goods. Available document types: " . implode(', ', array_unique(array_column($legal_docs, 'document_type'))));
                        }
                        ?>
                        <?php if ($included_pdf): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="documents-list">
                                    <div class="document-card">
                                        <div class="document-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                        </div>
                                        <div class="document-info">
                                            <div class="document-type"><?= htmlspecialchars($included_pdf['original_filename']) ?></div>
                                            <div class="document-details">
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <polyline points="12 6 12 12 16 14"/>
                                                    </svg>
                                                    <span><?= date('M j, Y H:i', strtotime($included_pdf['upload_date'])) ?></span>
                                                </div>
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                                    </svg>
                                                    <span><?= number_format($included_pdf['file_size'] / 1024, 1) ?> KB</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="../<?= htmlspecialchars($included_pdf['file_path']) ?>" 
                                               class="btn-view-file" 
                                               target="_blank">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View PDF
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif (!empty($included_items)): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="document-group-empty">
                                    PDF가 아직 생성되지 않았습니다. step4에서 저장하면 자동으로 생성됩니다.
                                </div>
                            </div>
        <?php endif; ?>
                        
                        <?php if (empty($included_items)): ?>
                            <div class="summary-text">NA</div>
                        <?php else: ?>
                            <div class="summary-text"><?= htmlspecialchars(generateGoodsSummary($included_items, 'included')) ?></div>
                            
                            <!-- Items List with Attachments -->
                            <div class="goods-items-container">
                            <?php foreach ($included_items as $index => $item): ?>
                                <?php
                                $item_name = is_string($item) ? $item : ($item['name'] ?? $item['item_name'] ?? 'Item ' . ($index + 1));
                                
                                // Try multiple strategies to find item_id
                                $item_id = null;
                                if (is_array($item)) {
                                    // Strategy 1: Direct id or item_id field
                                    $item_id = $item['id'] ?? $item['item_id'] ?? null;
                                    
                                    // Strategy 2: If item_id contains 'unattached_' prefix, use it directly
                                    if ($item_id && (strpos($item_id, 'unattached_') === 0 || strpos($item_id, 'attached_') === 0)) {
                                        // Keep full item_id
                                    } else {
                                        // Strategy 3: Try to extract from item_id if it's in format 'unattached_X_Y'
                                        if ($item_id && preg_match('/(\d+)/', $item_id, $matches)) {
                                            $item_id = $matches[1]; // Extract numeric part
                                        } else {
                                            // Strategy 4: Use index as fallback
                                            $item_id = $index;
                                        }
                                    }
                                } else {
                                    $item_id = $index;
                                }
                                
                                // Try multiple keys to find attachments
                                $attachments = ['photos' => [], 'receipts' => []];
                                
                                // Build comprehensive list of possible keys
                                $possible_keys = [];
                                
                                // Strategy 1: Direct item_id matches
                                $possible_keys[] = 'included_' . $item_id;
                                $possible_keys[] = 'included_unattached_' . $item_id;
                                
                                // Strategy 2: If item has item_id field (full format like 'unattached_1_1234567890')
                                if (is_array($item)) {
                                    $full_item_id = $item['item_id'] ?? $item['id'] ?? null;
                                    if ($full_item_id) {
                                        $possible_keys[] = 'included_' . $full_item_id;
                                        if (strpos($full_item_id, 'unattached_') === 0) {
                                            $possible_keys[] = 'included_' . $full_item_id;
                                            // Extract numeric parts from full_item_id
                                            if (preg_match_all('/(\d+)/', $full_item_id, $matches)) {
                                                foreach ($matches[1] as $num) {
                                                    $possible_keys[] = 'included_' . $num;
                                                    $possible_keys[] = 'included_unattached_' . $num;
                                                }
                                            }
                                        }
                                    }
                                }
                                
                                // Strategy 3: Index-based matches
                                $possible_keys[] = 'included_' . $index;
                                $possible_keys[] = 'included_unattached_' . $index;
                                
                                // Strategy 4: Extract numeric parts from current item_id
                                if (preg_match_all('/(\d+)/', (string)$item_id, $matches)) {
                                    foreach ($matches[1] as $num) {
                                        $possible_keys[] = 'included_' . $num;
                                        $possible_keys[] = 'included_unattached_' . $num;
                                    }
                                }
                                
                                // Search through all possible keys
                                foreach (array_unique($possible_keys) as $key) {
                                    if (isset($item_attachments[$key]) && 
                                        (!empty($item_attachments[$key]['photos']) || !empty($item_attachments[$key]['receipts']))) {
                                        // Merge attachments (in case multiple keys match)
                                        $attachments['photos'] = array_merge($attachments['photos'], $item_attachments[$key]['photos']);
                                        $attachments['receipts'] = array_merge($attachments['receipts'], $item_attachments[$key]['receipts']);
                                    }
                                }
                                
                                // Remove duplicates using legal_papers id (primary key) for accurate detection
                                // This ensures deleted files (which no longer exist in DB) are not shown
                                $seen_photo_ids = [];
                                $unique_photos = [];
                                foreach ($attachments['photos'] as $photo) {
                                    $photo_id = $photo['id'] ?? null;
                                    if ($photo_id && !in_array($photo_id, $seen_photo_ids)) {
                                        $seen_photo_ids[] = $photo_id;
                                        $unique_photos[] = $photo;
                                    } elseif (!$photo_id) {
                                        // Fallback: use file_path if id is not available (shouldn't happen normally)
                                        $file_path = $photo['file_path'] ?? '';
                                        if ($file_path && !isset($seen_photo_ids['path_' . $file_path])) {
                                            $seen_photo_ids['path_' . $file_path] = true;
                                            $unique_photos[] = $photo;
                                        }
                                    }
                                }
                                $attachments['photos'] = $unique_photos;
                                
                                $seen_receipt_ids = [];
                                $unique_receipts = [];
                                foreach ($attachments['receipts'] as $receipt) {
                                    $receipt_id = $receipt['id'] ?? null;
                                    if ($receipt_id && !in_array($receipt_id, $seen_receipt_ids)) {
                                        $seen_receipt_ids[] = $receipt_id;
                                        $unique_receipts[] = $receipt;
                                    } elseif (!$receipt_id) {
                                        // Fallback: use file_path if id is not available (shouldn't happen normally)
                                        $file_path = $receipt['file_path'] ?? '';
                                        if ($file_path && !isset($seen_receipt_ids['path_' . $file_path])) {
                                            $seen_receipt_ids['path_' . $file_path] = true;
                                            $unique_receipts[] = $receipt;
                                        }
                                    }
                                }
                                $attachments['receipts'] = $unique_receipts;
                                
                                // Fallback: If still no attachments found, try sequential matching
                                // (match first item with first attachment, second with second, etc.)
                                if (empty($attachments['photos']) && empty($attachments['receipts']) && !empty($item_attachments)) {
                                    // Collect all 'included_' attachments in order
                                    $all_included_attachments = [];
                                    foreach ($item_attachments as $key => $att_data) {
                                        if (strpos($key, 'included_') === 0 && 
                                            (!empty($att_data['photos']) || !empty($att_data['receipts']))) {
                                            $all_included_attachments[] = $att_data;
                                        }
                                    }
                                    
                                    // Match by index position (first item = first attachment set)
                                    if (isset($all_included_attachments[$index])) {
                                        $attachments = $all_included_attachments[$index];
                                    } else {
                                        // Last resort: try to match by partial string matching
                                        foreach ($item_attachments as $key => $att_data) {
                                            if (strpos($key, 'included_') === 0 && 
                                                (!empty($att_data['photos']) || !empty($att_data['receipts']))) {
                                                $key_item_id_part = str_replace('included_', '', $key);
                                                if ((strpos((string)$item_id, $key_item_id_part) !== false) ||
                                                    (is_array($item) && isset($item['item_id']) && strpos($item['item_id'], $key_item_id_part) !== false) ||
                                                    (strpos((string)$index, $key_item_id_part) !== false)) {
                                                    $attachments['photos'] = array_merge($attachments['photos'], $att_data['photos']);
                                                    $attachments['receipts'] = array_merge($attachments['receipts'], $att_data['receipts']);
                                                    break;
                                                }
                                            }
                                        }
                                    }
                                }
                                ?>
                                <div class="goods-item-card">
                                    <div class="goods-item-header">
                                        <div class="goods-item-name"><?= htmlspecialchars($item_name) ?></div>
                                    </div>
                                    <div class="goods-item-details">
                                        <?php if (is_array($item)): ?>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Brand/Model:</span>
                                                <?= formatItemDetail($item['brand'] ?? $item['brand_model'] ?? '', 'Brand/Model') ?>
                                            </div>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Location:</span>
                                                <?= formatItemDetail($item['location'] ?? $item['quantity_location'] ?? '', 'Location') ?>
                                            </div>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Condition:</span>
                                                <?= formatItemDetail($item['condition'] ?? '', 'Condition') ?>
                                            </div>
                                            <?php if (!empty($item['notes'])): ?>
                                                <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                    <span class="goods-detail-label">Notes:</span>
                                                    <span class="goods-detail-value"><?= htmlspecialchars($item['notes']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php 
                                    // Filter out attachments that don't actually exist on the server
                                    $valid_photos = [];
                                    foreach ($attachments['photos'] ?? [] as $photo) {
                                        $photo_path = $photo['file_path'] ?? '';
                                        if (!empty($photo_path) && !empty($photo['id'])) {
                                            // Build absolute file path to check if file exists
                                            $absolute_path = '';
                                            if (substr($photo_path, 0, 4) === 'http') {
                                                // External URL, assume it exists
                                                $valid_photos[] = $photo;
                                                continue;
                                            } else {
                                                // Relative path - check if file exists
                                                $relative_path = ltrim($photo_path, './');
                                                if (substr($relative_path, 0, 1) === '/') {
                                                    $absolute_path = __DIR__ . '/..' . $relative_path;
                                                } else {
                                                    $absolute_path = __DIR__ . '/../' . $relative_path;
                                                }
                                                
                                                // Check if file actually exists
                                                if (file_exists($absolute_path)) {
                                                    $valid_photos[] = $photo;
                                                }
                                            }
                                        }
                                    }
                                    
                                    $valid_receipts = [];
                                    foreach ($attachments['receipts'] ?? [] as $receipt) {
                                        $receipt_path = $receipt['file_path'] ?? '';
                                        if (!empty($receipt_path) && !empty($receipt['id'])) {
                                            // Build absolute file path to check if file exists
                                            $absolute_path = '';
                                            if (substr($receipt_path, 0, 4) === 'http') {
                                                // External URL, assume it exists
                                                $valid_receipts[] = $receipt;
                                                continue;
                                            } else {
                                                // Relative path - check if file exists
                                                $relative_path = ltrim($receipt_path, './');
                                                if (substr($relative_path, 0, 1) === '/') {
                                                    $absolute_path = __DIR__ . '/..' . $relative_path;
                                                } else {
                                                    $absolute_path = __DIR__ . '/../' . $relative_path;
                                                }
                                                
                                                // Check if file actually exists
                                                if (file_exists($absolute_path)) {
                                                    $valid_receipts[] = $receipt;
                                                }
                                            }
                                        }
                                    }
                                    ?>
                                    <?php if (!empty($valid_photos) || !empty($valid_receipts)): ?>
                                        <div class="goods-attachments">
                                            <?php if (!empty($valid_photos)): ?>
                                                <div class="goods-attachments-title">📷 Photos</div>
                                                <div class="goods-attachments-grid">
                                                    <?php foreach ($valid_photos as $photo): ?>
                                                        <?php
                                                        // Ensure file path is correct
                                                        $photo_path = $photo['file_path'];
                                                        if (!empty($photo_path)) {
                                                            // Check if path starts with http or /
                                                            $starts_with_http = (substr($photo_path, 0, 4) === 'http');
                                                            $starts_with_slash = (substr($photo_path, 0, 1) === '/');
                                                            
                                                            if (!$starts_with_http && !$starts_with_slash) {
                                                                $photo_path = '../' . ltrim($photo_path, './');
                                                            } elseif ($starts_with_slash) {
                                                                $photo_path = '..' . $photo_path;
                                                            } elseif (!$starts_with_http) {
                                                                $photo_path = '../' . $photo_path;
                                                            }
                                                        }
                                                        ?>
                                                        <div class="goods-attachment-item">
                                                            <img src="<?= htmlspecialchars($photo_path) ?>" 
                                                                 alt="<?= htmlspecialchars($photo['original_filename']) ?>"
                                                                 class="goods-attachment-image"
                                                                 onclick="openImageModal('<?= htmlspecialchars($photo_path) ?>')"
                                                                 onerror="this.style.display='none'; this.nextElementSibling.textContent='Image not found';">
                                                            <div class="goods-attachment-name"><?= htmlspecialchars($photo['original_filename']) ?></div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($valid_receipts)): ?>
                                                <div class="goods-attachments-title" style="margin-top: 16px;">🧾 Receipts/Warranty</div>
                                                <div class="goods-attachments-grid">
                                                    <?php foreach ($valid_receipts as $receipt): ?>
                                                        <div class="goods-attachment-item">
                                                            <a href="../<?= htmlspecialchars($receipt['file_path']) ?>" target="_blank">
                                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #000000; margin-bottom: 12px;">
                                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                                    <polyline points="14 2 14 8 20 8"/>
                                                                </svg>
                                                                <div class="goods-attachment-name"><?= htmlspecialchars($receipt['original_filename']) ?></div>
                                                            </a>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Excluded Attached Goods -->
                <div class="document-group">
                    <div class="document-group-header">
                        <h3 class="document-group-title">
                            <span>Excluded Attached Goods</span>
                        </h3>
                        <span class="document-group-count"><?= count($excluded_items) ?> item<?= count($excluded_items) !== 1 ? 's' : '' ?></span>
                    </div>
                    <div class="document-group-content">
                        <?php
                        // Check if PDF exists for excluded goods
                        $excluded_pdf = null;
                        foreach ($legal_docs as $doc) {
                            if ($doc['document_type'] === 'goods_summary_excluded') {
                                $excluded_pdf = $doc;
                                break;
                            }
                        }
                        
                        // Debug: Check all document types for debugging
                        if (!$excluded_pdf && !empty($excluded_items)) {
                            error_log("PDF not found for excluded goods. Available document types: " . implode(', ', array_unique(array_column($legal_docs, 'document_type'))));
                        }
                        ?>
                        <?php if ($excluded_pdf): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="documents-list">
                                    <div class="document-card">
                                        <div class="document-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                        </div>
                                        <div class="document-info">
                                            <div class="document-type"><?= htmlspecialchars($excluded_pdf['original_filename']) ?></div>
                                            <div class="document-details">
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <polyline points="12 6 12 12 16 14"/>
                                                    </svg>
                                                    <span><?= date('M j, Y H:i', strtotime($excluded_pdf['upload_date'])) ?></span>
                                                </div>
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                                    </svg>
                                                    <span><?= number_format($excluded_pdf['file_size'] / 1024, 1) ?> KB</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="../<?= htmlspecialchars($excluded_pdf['file_path']) ?>" 
                                               class="btn-view-file" 
                                               target="_blank">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View PDF
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif (!empty($excluded_items)): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="document-group-empty">
                                    PDF가 아직 생성되지 않았습니다. step4에서 저장하면 자동으로 생성됩니다.
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (empty($excluded_items)): ?>
                            <div class="summary-text">NA</div>
                        <?php else: ?>
                            <div class="summary-text"><?= htmlspecialchars(generateGoodsSummary($excluded_items, 'excluded')) ?></div>
                            
                            <!-- Items List with Attachments -->
                            <div class="goods-items-container">
                            <?php foreach ($excluded_items as $index => $item): ?>
                                <?php
                                $item_name = is_string($item) ? $item : ($item['name'] ?? $item['item_name'] ?? 'Item ' . ($index + 1));
                                
                                // Try multiple strategies to find item_id
                                $item_id = null;
                                if (is_array($item)) {
                                    // Strategy 1: Direct id or item_id field
                                    $item_id = $item['id'] ?? $item['item_id'] ?? null;
                                    
                                    // Strategy 2: If item_id contains 'attached_' prefix, use it directly
                                    if ($item_id && (strpos($item_id, 'unattached_') === 0 || strpos($item_id, 'attached_') === 0)) {
                                        // Keep full item_id
                                    } else {
                                        // Strategy 3: Try to extract from item_id if it's in format 'attached_X_Y'
                                        if ($item_id && preg_match('/(\d+)/', $item_id, $matches)) {
                                            $item_id = $matches[1]; // Extract numeric part
                                        } else {
                                            // Strategy 4: Use index as fallback
                                            $item_id = $index;
                                        }
                                    }
                                } else {
                                    $item_id = $index;
                                }
                                
                                // Try multiple keys to find attachments
                                $attachments = ['photos' => [], 'receipts' => []];
                                
                                // Build comprehensive list of possible keys
                                $possible_keys = [];
                                
                                // Strategy 1: Direct item_id matches
                                $possible_keys[] = 'excluded_' . $item_id;
                                $possible_keys[] = 'excluded_attached_' . $item_id;
                                
                                // Strategy 2: If item has item_id field (full format like 'attached_1_1234567890')
                                if (is_array($item)) {
                                    $full_item_id = $item['item_id'] ?? $item['id'] ?? null;
                                    if ($full_item_id) {
                                        $possible_keys[] = 'excluded_' . $full_item_id;
                                        if (strpos($full_item_id, 'attached_') === 0) {
                                            $possible_keys[] = 'excluded_' . $full_item_id;
                                            // Extract numeric parts from full_item_id
                                            if (preg_match_all('/(\d+)/', $full_item_id, $matches)) {
                                                foreach ($matches[1] as $num) {
                                                    $possible_keys[] = 'excluded_' . $num;
                                                    $possible_keys[] = 'excluded_attached_' . $num;
                                                }
                                            }
                                        }
                                    }
                                }
                                
                                // Strategy 3: Index-based matches
                                $possible_keys[] = 'excluded_' . $index;
                                $possible_keys[] = 'excluded_attached_' . $index;
                                
                                // Strategy 4: Extract numeric parts from current item_id
                                if (preg_match_all('/(\d+)/', (string)$item_id, $matches)) {
                                    foreach ($matches[1] as $num) {
                                        $possible_keys[] = 'excluded_' . $num;
                                        $possible_keys[] = 'excluded_attached_' . $num;
                                    }
                                }
                                
                                // Search through all possible keys
                                foreach (array_unique($possible_keys) as $key) {
                                    if (isset($item_attachments[$key]) && 
                                        (!empty($item_attachments[$key]['photos']) || !empty($item_attachments[$key]['receipts']))) {
                                        // Merge attachments (in case multiple keys match)
                                        $attachments['photos'] = array_merge($attachments['photos'], $item_attachments[$key]['photos']);
                                        $attachments['receipts'] = array_merge($attachments['receipts'], $item_attachments[$key]['receipts']);
                                    }
                                }
                                
                                // Remove duplicates using legal_papers id (primary key) for accurate detection
                                // This ensures deleted files (which no longer exist in DB) are not shown
                                $seen_photo_ids = [];
                                $unique_photos = [];
                                foreach ($attachments['photos'] as $photo) {
                                    $photo_id = $photo['id'] ?? null;
                                    if ($photo_id && !in_array($photo_id, $seen_photo_ids)) {
                                        $seen_photo_ids[] = $photo_id;
                                        $unique_photos[] = $photo;
                                    } elseif (!$photo_id) {
                                        // Fallback: use file_path if id is not available (shouldn't happen normally)
                                        $file_path = $photo['file_path'] ?? '';
                                        if ($file_path && !isset($seen_photo_ids['path_' . $file_path])) {
                                            $seen_photo_ids['path_' . $file_path] = true;
                                            $unique_photos[] = $photo;
                                        }
                                    }
                                }
                                $attachments['photos'] = $unique_photos;
                                
                                $seen_receipt_ids = [];
                                $unique_receipts = [];
                                foreach ($attachments['receipts'] as $receipt) {
                                    $receipt_id = $receipt['id'] ?? null;
                                    if ($receipt_id && !in_array($receipt_id, $seen_receipt_ids)) {
                                        $seen_receipt_ids[] = $receipt_id;
                                        $unique_receipts[] = $receipt;
                                    } elseif (!$receipt_id) {
                                        // Fallback: use file_path if id is not available (shouldn't happen normally)
                                        $file_path = $receipt['file_path'] ?? '';
                                        if ($file_path && !isset($seen_receipt_ids['path_' . $file_path])) {
                                            $seen_receipt_ids['path_' . $file_path] = true;
                                            $unique_receipts[] = $receipt;
                                        }
                                    }
                                }
                                $attachments['receipts'] = $unique_receipts;
                                
                                // Fallback: If still no attachments found, try sequential matching
                                // (match first item with first attachment, second with second, etc.)
                                if (empty($attachments['photos']) && empty($attachments['receipts']) && !empty($item_attachments)) {
                                    // Collect all 'excluded_' attachments in order
                                    $all_excluded_attachments = [];
                                    foreach ($item_attachments as $key => $att_data) {
                                        if (strpos($key, 'excluded_') === 0 && 
                                            (!empty($att_data['photos']) || !empty($att_data['receipts']))) {
                                            $all_excluded_attachments[] = $att_data;
                                        }
                                    }
                                    
                                    // Match by index position (first item = first attachment set)
                                    if (isset($all_excluded_attachments[$index])) {
                                        $attachments = $all_excluded_attachments[$index];
                                    } else {
                                        // Last resort: try to match by partial string matching
                                        foreach ($item_attachments as $key => $att_data) {
                                            if (strpos($key, 'excluded_') === 0 && 
                                                (!empty($att_data['photos']) || !empty($att_data['receipts']))) {
                                                $key_item_id_part = str_replace('excluded_', '', $key);
                                                if ((strpos((string)$item_id, $key_item_id_part) !== false) ||
                                                    (is_array($item) && isset($item['item_id']) && strpos($item['item_id'], $key_item_id_part) !== false) ||
                                                    (strpos((string)$index, $key_item_id_part) !== false)) {
                                                    $attachments['photos'] = array_merge($attachments['photos'], $att_data['photos']);
                                                    $attachments['receipts'] = array_merge($attachments['receipts'], $att_data['receipts']);
                                                    break;
                                                }
                                            }
                                        }
                                    }
                                }
                                ?>
                                <div class="goods-item-card">
                                    <div class="goods-item-header">
                                        <div class="goods-item-name"><?= htmlspecialchars($item_name) ?></div>
                                    </div>
                                    <div class="goods-item-details">
                                        <?php if (is_array($item)): ?>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Brand/Model:</span>
                                                <?= formatItemDetail($item['brand'] ?? $item['brand_model'] ?? '', 'Brand/Model') ?>
                                            </div>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Location:</span>
                                                <?= formatItemDetail($item['location'] ?? $item['quantity_location'] ?? '', 'Location') ?>
                                            </div>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Condition:</span>
                                                <?= formatItemDetail($item['condition'] ?? '', 'Condition') ?>
                                            </div>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Restore Option:</span>
                                                <?= formatItemDetail($item['restore_option'] ?? '', 'Restore Option') ?>
                                            </div>
                                            <?php if (!empty($item['notes'])): ?>
                                                <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                    <span class="goods-detail-label">Notes:</span>
                                                    <span class="goods-detail-value"><?= htmlspecialchars($item['notes']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php 
                                    // Filter out attachments that don't actually exist on the server
                                    $valid_photos = [];
                                    foreach ($attachments['photos'] ?? [] as $photo) {
                                        $photo_path = $photo['file_path'] ?? '';
                                        if (!empty($photo_path) && !empty($photo['id'])) {
                                            // Build absolute file path to check if file exists
                                            $absolute_path = '';
                                            if (substr($photo_path, 0, 4) === 'http') {
                                                // External URL, assume it exists
                                                $valid_photos[] = $photo;
                                                continue;
                                            } else {
                                                // Relative path - check if file exists
                                                $relative_path = ltrim($photo_path, './');
                                                if (substr($relative_path, 0, 1) === '/') {
                                                    $absolute_path = __DIR__ . '/..' . $relative_path;
                                                } else {
                                                    $absolute_path = __DIR__ . '/../' . $relative_path;
                                                }
                                                
                                                // Check if file actually exists
                                                if (file_exists($absolute_path)) {
                                                    $valid_photos[] = $photo;
                                                }
                                            }
                                        }
                                    }
                                    
                                    $valid_receipts = [];
                                    foreach ($attachments['receipts'] ?? [] as $receipt) {
                                        $receipt_path = $receipt['file_path'] ?? '';
                                        if (!empty($receipt_path) && !empty($receipt['id'])) {
                                            // Build absolute file path to check if file exists
                                            $absolute_path = '';
                                            if (substr($receipt_path, 0, 4) === 'http') {
                                                // External URL, assume it exists
                                                $valid_receipts[] = $receipt;
                                                continue;
                                            } else {
                                                // Relative path - check if file exists
                                                $relative_path = ltrim($receipt_path, './');
                                                if (substr($relative_path, 0, 1) === '/') {
                                                    $absolute_path = __DIR__ . '/..' . $relative_path;
                                                } else {
                                                    $absolute_path = __DIR__ . '/../' . $relative_path;
                                                }
                                                
                                                // Check if file actually exists
                                                if (file_exists($absolute_path)) {
                                                    $valid_receipts[] = $receipt;
                                                }
                                            }
                                        }
                                    }
                                    ?>
                                    <?php if (!empty($valid_photos) || !empty($valid_receipts)): ?>
                                        <div class="goods-attachments">
                                            <?php if (!empty($valid_photos)): ?>
                                                <div class="goods-attachments-title">📷 Photos</div>
                                                <div class="goods-attachments-grid">
                                                    <?php foreach ($valid_photos as $photo): ?>
                                                        <?php
                                                        // Ensure file path is correct
                                                        $photo_path = $photo['file_path'];
                                                        if (!empty($photo_path)) {
                                                            // Check if path starts with http or /
                                                            $starts_with_http = (substr($photo_path, 0, 4) === 'http');
                                                            $starts_with_slash = (substr($photo_path, 0, 1) === '/');
                                                            
                                                            if (!$starts_with_http && !$starts_with_slash) {
                                                                $photo_path = '../' . ltrim($photo_path, './');
                                                            } elseif ($starts_with_slash) {
                                                                $photo_path = '..' . $photo_path;
                                                            } elseif (!$starts_with_http) {
                                                                $photo_path = '../' . $photo_path;
                                                            }
                                                        }
                                                        ?>
                                                        <div class="goods-attachment-item">
                                                            <img src="<?= htmlspecialchars($photo_path) ?>" 
                                                                 alt="<?= htmlspecialchars($photo['original_filename']) ?>"
                                                                 class="goods-attachment-image"
                                                                 onclick="openImageModal('<?= htmlspecialchars($photo_path) ?>')"
                                                                 onerror="this.style.display='none'; this.nextElementSibling.textContent='Image not found';">
                                                            <div class="goods-attachment-name"><?= htmlspecialchars($photo['original_filename']) ?></div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($valid_receipts)): ?>
                                                <div class="goods-attachments-title" style="margin-top: 16px;">🧾 Receipts/Warranty</div>
                                                <div class="goods-attachments-grid">
                                                    <?php foreach ($valid_receipts as $receipt): ?>
                                                        <div class="goods-attachment-item">
                                                            <a href="../<?= htmlspecialchars($receipt['file_path']) ?>" target="_blank">
                                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #000000; margin-bottom: 12px;">
                                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                                    <polyline points="14 2 14 8 20 8"/>
                                                                </svg>
                                                                <div class="goods-attachment-name"><?= htmlspecialchars($receipt['original_filename']) ?></div>
                                                            </a>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Tenancy Information Section -->
            <?php
            $tenancy_data = null;
            if (!empty($post_info['tenancy_info'])) {
                $decoded = json_decode($post_info['tenancy_info'], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $tenancy_data = $decoded;
                }
            }
            
            // Check if there's any tenancy information
            $has_tenancy_info = !empty($tenancy_data) && 
                                isset($tenancy_data['status']) && 
                                $tenancy_data['status'] === 'tenant';
            ?>
            
            <?php if ($has_tenancy_info): ?>
                <h2 class="section-title">Tenancy Information</h2>
                
                <div class="document-group">
                    <div class="document-group-header">
                        <h3 class="document-group-title">
                            <span>Tenancy Details</span>
                        </h3>
                    </div>
                    <div class="document-group-content">
                        <?php
                        // Check if PDF summary exists for tenancy
                        $tenancy_pdf = null;
                        foreach ($legal_docs as $doc) {
                            if ($doc['document_type'] === 'tenancy_summary') {
                                $tenancy_pdf = $doc;
                                break;
                            }
                        }
                        ?>
                        
                        <?php if ($tenancy_pdf): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="documents-list">
                                    <div class="document-card">
                                        <div class="document-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                        </div>
                                        <div class="document-info">
                                            <div class="document-type"><?= htmlspecialchars($tenancy_pdf['original_filename']) ?></div>
                                            <div class="document-details">
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <polyline points="12 6 12 12 16 14"/>
                                                    </svg>
                                                    <span><?= date('M j, Y H:i', strtotime($tenancy_pdf['upload_date'])) ?></span>
                                                </div>
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                                    </svg>
                                                    <span><?= number_format($tenancy_pdf['file_size'] / 1024, 1) ?> KB</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="../<?= htmlspecialchars($tenancy_pdf['file_path']) ?>" 
                                               class="btn-view-file" 
                                               target="_blank">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View PDF
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Detailed Tenancy Information -->
                        <?php
                        // Extract handover type and lease data for use in the detailed cards
                        $handover_type = $tenancy_data['handover'] ?? 'N/A';
                        $lease_data = $tenancy_data['lease'] ?? [];
                        ?>
                        <div class="goods-items-container">
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name">Lease Information</div>
                                </div>
                                <div class="goods-item-details">
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Lease Type:</span>
                                        <?= formatItemDetail($lease_data['type'] ?? '', 'Lease Type') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Tenant Count:</span>
                                        <?= formatItemDetail($lease_data['tenant_count'] ?? '', 'Tenant Count') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Monthly Rent:</span>
                                        <?= !empty($lease_data['rent_amount']) ? '<span class="goods-detail-value">CA$' . number_format($lease_data['rent_amount'], 2) . '</span>' : '<span class="goods-detail-value na">NA</span>' ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Payment Frequency:</span>
                                        <?= formatItemDetail($lease_data['frequency'] ?? '', 'Frequency') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Security Deposit:</span>
                                        <?= !empty($lease_data['deposit']) ? '<span class="goods-detail-value">CA$' . number_format($lease_data['deposit'], 2) . '</span>' : '<span class="goods-detail-value na">NA</span>' ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Deposit Held By:</span>
                                        <?= formatItemDetail($lease_data['deposit_held_by'] ?? '', 'Deposit Holder') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Lease Start:</span>
                                        <?= !empty($lease_data['start']) ? '<span class="goods-detail-value">' . date('M j, Y', strtotime($lease_data['start'])) . '</span>' : '<span class="goods-detail-value na">NA</span>' ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Lease End:</span>
                                        <?= !empty($lease_data['end']) ? '<span class="goods-detail-value">' . date('M j, Y', strtotime($lease_data['end'])) . '</span>' : '<span class="goods-detail-value na">Month-to-month</span>' ?>
                                    </div>
                                    <?php if (!empty($lease_data['includes'])): ?>
                                    <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                        <span class="goods-detail-label">Utilities Included:</span>
                                        <span class="goods-detail-value"><?= htmlspecialchars(implode(', ', $lease_data['includes'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Parking:</span>
                                        <?= formatItemDetail(is_array($lease_data['parking'] ?? null) ? ($lease_data['parking']['stall'] ?? '') : ($lease_data['parking'] ?? ''), 'Parking') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Storage:</span>
                                        <?= formatItemDetail(is_array($lease_data['storage'] ?? null) ? ($lease_data['storage']['locker'] ?? '') : ($lease_data['storage'] ?? ''), 'Storage') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Pets Policy:</span>
                                        <?= formatItemDetail($lease_data['pets'] ?? '', 'Pets') ?>
                                    </div>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Smoking Policy:</span>
                                        <?= formatItemDetail($lease_data['smoking'] ?? '', 'Smoking') ?>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if ($handover_type === 'vacant_on_closing'): ?>
                            <?php $vacant_notice = $tenancy_data['vacant_notice'] ?? []; ?>
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name">Notice to Terminate Tenancy</div>
                                </div>
                                <div class="goods-item-details">
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Notice Served:</span>
                                        <span class="goods-detail-value"><?= ($vacant_notice['served'] ?? false) ? 'Yes' : 'No' ?></span>
                                    </div>
                                    <?php if ($vacant_notice['served'] ?? false): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Served On:</span>
                                        <?= !empty($vacant_notice['served_on']) ? '<span class="goods-detail-value">' . date('M j, Y', strtotime($vacant_notice['served_on'])) . '</span>' : '<span class="goods-detail-value na">NA</span>' ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (isset($docs_by_type['vacant_notice']) && !empty($docs_by_type['vacant_notice'])): ?>
                                <div class="goods-attachments">
                                    <div class="goods-attachments-title">📄 Notice Documents</div>
                                    <div class="goods-attachments-grid">
                                        <?php foreach ($docs_by_type['vacant_notice'] as $doc): ?>
                                        <div class="goods-attachment-item">
                                            <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank">
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #000000; margin-bottom: 12px;">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <div class="goods-attachment-name"><?= htmlspecialchars($doc['original_filename']) ?></div>
                                            </a>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Lease Documents -->
                            <?php if (isset($docs_by_type['lease_documents']) && !empty($docs_by_type['lease_documents'])): ?>
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name">Lease Agreement Documents</div>
                                </div>
                                <div class="goods-attachments">
                                    <div class="goods-attachments-title">📄 Lease Documents</div>
                                    <div class="goods-attachments-grid">
                                        <?php foreach ($docs_by_type['lease_documents'] as $doc): ?>
                                        <div class="goods-attachment-item">
                                            <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank">
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #000000; margin-bottom: 12px;">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <div class="goods-attachment-name"><?= htmlspecialchars($doc['original_filename']) ?></div>
                                            </a>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Rent Ledger -->
                            <?php if (isset($docs_by_type['rent_ledger']) && !empty($docs_by_type['rent_ledger'])): ?>
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name">Rent Ledger (Recent 12 Months)</div>
                                </div>
                                <div class="goods-attachments">
                                    <div class="goods-attachments-title">📄 Rent Ledger Documents</div>
                                    <div class="goods-attachments-grid">
                                        <?php foreach ($docs_by_type['rent_ledger'] as $doc): ?>
                                        <div class="goods-attachment-item">
                                            <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank">
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #000000; margin-bottom: 12px;">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <div class="goods-attachment-name"><?= htmlspecialchars($doc['original_filename']) ?></div>
                                            </a>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($tenancy_data['disputes'])): ?>
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name">Outstanding Issues / Disputes</div>
                                </div>
                                <div class="goods-item-details">
                                    <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                        <span class="goods-detail-value"><?= nl2br(htmlspecialchars($tenancy_data['disputes'])) ?></span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Energy & Equipment Section -->
            <?php
            $energy_data = null;
            if (!empty($post_info['energy_equipment'])) {
                $decoded = json_decode($post_info['energy_equipment'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $energy_data = $decoded;
                }
            }
            ?>
            
            <?php if (!empty($energy_data)): ?>
                <h2 class="section-title">Energy & Equipment</h2>
                
                <div class="document-group">
                    <div class="document-group-header">
                        <h3 class="document-group-title">
                            <span>Energy Equipment Details</span>
                        </h3>
                        <span class="document-group-count"><?= count($energy_data) ?> item<?= count($energy_data) !== 1 ? 's' : '' ?></span>
                    </div>
                    <div class="document-group-content">
                        <?php
                        // Check if PDF summary exists for energy equipment
                        $energy_pdf = null;
                        foreach ($legal_docs as $doc) {
                            if ($doc['document_type'] === 'energy_equipment_summary') {
                                $energy_pdf = $doc;
                                break;
                            }
                        }
                        ?>
                        
                        <?php if ($energy_pdf): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="documents-list">
                                    <div class="document-card">
                                        <div class="document-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                        </div>
                                        <div class="document-info">
                                            <div class="document-type"><?= htmlspecialchars($energy_pdf['original_filename']) ?></div>
                                            <div class="document-details">
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <polyline points="12 6 12 12 16 14"/>
                                                    </svg>
                                                    <span><?= date('M j, Y H:i', strtotime($energy_pdf['upload_date'])) ?></span>
                                                </div>
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                                    </svg>
                                                    <span><?= number_format($energy_pdf['file_size'] / 1024, 1) ?> KB</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="../<?= htmlspecialchars($energy_pdf['file_path']) ?>" 
                                               class="btn-view-file" 
                                               target="_blank">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View PDF
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif (!empty($energy_data)): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="document-group-empty">
                                    PDF가 아직 생성되지 않았습니다. step4에서 저장하면 자동으로 생성됩니다.
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Detailed Equipment Information -->
                        <?php
                        $equipment_types = [
                            'solar' => 'Solar PV',
                            'heat_pump' => 'Heat Pump',
                            'battery' => 'Battery Storage',
                            'ev_charger' => 'EV Charger',
                            'other' => 'Other Equipment'
                        ];
                        
                        $ownership_types = [
                            'owned' => 'Fully Owned (Free & Clear)',
                            'personal_loan' => 'Personal Loan (Non-transferable)',
                            'property_tax_program' => 'Property Tax/Utility Program (Transferable)',
                            'lease_service' => 'Lease/Service Contract (PPA/Rental)',
                            'paid_off' => 'Recently Paid Off (Discharged)'
                        ];
                        ?>
                        <div class="goods-items-container">
                        <?php foreach ($energy_data as $index => $equipment): ?>
                            <?php
                            $type = $equipment['type'] ?? '';
                            $type_label = '';
                            if ($type === 'other' && !empty($equipment['other_type'])) {
                                $type_label = htmlspecialchars($equipment['other_type']);
                            } elseif (isset($equipment_types[$type])) {
                                $type_label = $equipment_types[$type];
                            } else {
                                $type_label = 'Equipment ' . ($index + 1);
                            }
                            ?>
                            <div class="goods-item-card">
                                <div class="goods-item-header">
                                    <div class="goods-item-name"><?= $type_label ?></div>
                                </div>
                                <div class="goods-item-details">
                                    <?php if (!empty($equipment['installed_year'])): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Installed Year:</span>
                                        <?= formatItemDetail($equipment['installed_year'], 'Installed Year') ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($equipment['installer'])): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Installer/Contractor:</span>
                                        <?= formatItemDetail($equipment['installer'], 'Installer') ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($equipment['model_capacity'])): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Model/Capacity:</span>
                                        <?= formatItemDetail($equipment['model_capacity'], 'Model/Capacity') ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($equipment['warranty_expiry'])): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Warranty Expiry:</span>
                                        <span class="goods-detail-value"><?= date('M j, Y', strtotime($equipment['warranty_expiry'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($equipment['panel_upgrade']) && $equipment['panel_upgrade']): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Panel Upgrade:</span>
                                        <span class="goods-detail-value">Yes<?= !empty($equipment['panel_amps']) ? ' (' . htmlspecialchars($equipment['panel_amps']) . ' Amps)' : '' ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($equipment['monitoring']) && $equipment['monitoring']): ?>
                                    <div class="goods-detail-item">
                                        <span class="goods-detail-label">Remote Monitoring:</span>
                                        <span class="goods-detail-value">Yes<?= !empty($equipment['monitoring_guide_url']) ? ' (Guide available)' : '' ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($equipment['ownership'])): ?>
                                    <div class="goods-detail-item" style="grid-column: 1 / -1; border-top: 1px solid #e5e7eb; padding-top: 16px; margin-top: 16px;">
                                        <span class="goods-detail-label">Ownership Status:</span>
                                        <span class="goods-detail-value"><?= $ownership_types[$equipment['ownership']] ?? htmlspecialchars($equipment['ownership']) ?></span>
                                    </div>
                                    <?php if ($equipment['ownership'] === 'personal_loan'): ?>
                                        <?php if (!empty($equipment['loan_lender'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Lender:</span>
                                            <?= formatItemDetail($equipment['loan_lender'], 'Lender') ?>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($equipment['loan_balance'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Estimated Balance:</span>
                                            <span class="goods-detail-value">CA$<?= number_format($equipment['loan_balance'], 2) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    <?php elseif ($equipment['ownership'] === 'property_tax_program'): ?>
                                        <?php if (!empty($equipment['program_name'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Program Name:</span>
                                            <?= formatItemDetail($equipment['program_name'], 'Program') ?>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($equipment['program_balance'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Outstanding Balance:</span>
                                            <span class="goods-detail-value">CA$<?= number_format($equipment['program_balance'], 2) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    <?php elseif ($equipment['ownership'] === 'lease_service'): ?>
                                        <?php if (!empty($equipment['lease_provider'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Provider:</span>
                                            <?= formatItemDetail($equipment['lease_provider'], 'Provider') ?>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($equipment['lease_monthly_fee'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Monthly Fee:</span>
                                            <span class="goods-detail-value">CA$<?= number_format($equipment['lease_monthly_fee'], 2) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($equipment['lease_term_end'])): ?>
                                        <div class="goods-detail-item">
                                            <span class="goods-detail-label">Term End Date:</span>
                                            <span class="goods-detail-value"><?= date('M j, Y', strtotime($equipment['lease_term_end'])) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($equipment['notes'])): ?>
                                    <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                        <span class="goods-detail-label">Notes:</span>
                                        <span class="goods-detail-value"><?= nl2br(htmlspecialchars($equipment['notes'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (isset($energy_attachments[$index]) && !empty($energy_attachments[$index])): ?>
                                    <div class="goods-attachments">
                                        <div class="goods-attachments-title">📷 Photos</div>
                                        <div class="goods-attachments-grid">
                                            <?php foreach ($energy_attachments[$index] as $photo): ?>
                                                <?php
                                                // Ensure file path is correct
                                                $photo_path = $photo['file_path'];
                                                if (!empty($photo_path)) {
                                                    // Check if path starts with http or /
                                                    $starts_with_http = (substr($photo_path, 0, 4) === 'http');
                                                    $starts_with_slash = (substr($photo_path, 0, 1) === '/');
                                                    
                                                    if (!$starts_with_http && !$starts_with_slash) {
                                                        $photo_path = '../' . ltrim($photo_path, './');
                                                    } elseif ($starts_with_slash) {
                                                        $photo_path = '..' . $photo_path;
                                                    } elseif (!$starts_with_http) {
                                                        $photo_path = '../' . $photo_path;
                                                    }
                                                }
                                                ?>
                                                <div class="goods-attachment-item">
                                                    <img src="<?= htmlspecialchars($photo_path) ?>" 
                                                         alt="<?= htmlspecialchars($photo['original_filename']) ?>"
                                                         class="goods-attachment-image"
                                                         onclick="openImageModal('<?= htmlspecialchars($photo_path) ?>')"
                                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'150\' height=\'120\'%3E%3Crect fill=\'%23f3f4f6\' width=\'150\' height=\'120\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' text-anchor=\'middle\' dy=\'.3em\' fill=\'%239ca3af\' font-size=\'12\'%3EImage not found%3C/text%3E%3C/svg%3E'">
                                                    <div class="goods-attachment-name"><?= htmlspecialchars($photo['original_filename']) ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Material Latent Defect Disclosure Section -->
            <?php
            $defect_data = null;
            if (!empty($post_info['material_latent_defects'])) {
                $decoded = json_decode($post_info['material_latent_defects'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $defect_data = $decoded;
                }
            }
            
            $has_issues = !empty($defect_data) && 
                         isset($defect_data['has_issues']) && 
                         $defect_data['has_issues'];
            ?>
            
            <?php if (!empty($defect_data)): ?>
                <h2 class="section-title">Material Latent Defect Disclosure</h2>
                
                <div class="document-group">
                    <div class="document-group-header">
                        <h3 class="document-group-title">
                            <span><?= $has_issues ? 'Disclosed Material Defects' : 'No Known Material Defects' ?></span>
                        </h3>
                    </div>
                    <div class="document-group-content">
                        <?php
                        // Check if PDF summary exists for material defects
                        $defect_pdf = null;
                        foreach ($legal_docs as $doc) {
                            if ($doc['document_type'] === 'material_defect_summary') {
                                $defect_pdf = $doc;
                                break;
                            }
                        }
                        ?>
                        
                        <?php if ($defect_pdf): ?>
                            <div class="document-subsection">
                                <div class="document-subsection-title">PDF Summary Document</div>
                                <div class="documents-list">
                                    <div class="document-card">
                                        <div class="document-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                        </div>
                                        <div class="document-info">
                                            <div class="document-type"><?= htmlspecialchars($defect_pdf['original_filename']) ?></div>
                                            <div class="document-details">
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <polyline points="12 6 12 12 16 14"/>
                                                    </svg>
                                                    <span><?= date('M j, Y H:i', strtotime($defect_pdf['upload_date'])) ?></span>
                                                </div>
                                                <div class="document-detail-item">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                                    </svg>
                                                    <span><?= number_format($defect_pdf['file_size'] / 1024, 1) ?> KB</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="../<?= htmlspecialchars($defect_pdf['file_path']) ?>" 
                                               class="btn-view-file" 
                                               target="_blank">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View PDF
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!$has_issues): ?>
                            <div class="document-group-empty" style="padding: 40px 20px;">
                                <div style="text-align: center; color: #059669; font-size: 48px; margin-bottom: 16px;">✓</div>
                                <div style="text-align: center; font-weight: 600; font-size: 15px; color: #000; margin-bottom: 8px;">No Known Material Defects</div>
                                <div style="text-align: center; font-size: 13px; color: #666;">The seller has disclosed no known material latent defects at this time.</div>
                            </div>
                        <?php else: ?>
                            <!-- Detailed Defect Information -->
                            <?php
                            $category_labels = [
                                'structural' => 'Structure/Exterior',
                                'moisture' => 'Moisture/Mold',
                                'electrical' => 'Electrical/Gas/Plumbing',
                                'hazardous' => 'Hazardous Materials',
                                'pest' => 'Pest/Animals',
                                'illegal' => 'Illegal/Unpermitted',
                                'legal' => 'Legal/Rights',
                                'condo' => 'Condo/Strata',
                                'other' => 'Other Material Facts'
                            ];
                            
                            $status_labels = [
                                'unresolved' => 'Unresolved',
                                'monitoring' => 'Under Monitoring',
                                'resolved' => 'Resolved'
                            ];
                            
                            $categories = $defect_data['categories'] ?? [];
                            ?>
                            <div class="goods-items-container">
                            <?php foreach ($categories as $category_key => $issues): ?>
                                <?php if (empty($issues) || !is_array($issues)) continue; ?>
                                <?php foreach ($issues as $issue_index => $issue): ?>
                                    <div class="goods-item-card">
                                        <div class="goods-item-header">
                                            <div class="goods-item-name"><?= $category_labels[$category_key] ?? ucfirst(str_replace('_', ' ', $category_key)) ?> - Issue <?= $issue_index + 1 ?></div>
                                        </div>
                                        <div class="goods-item-details">
                                            <?php if (!empty($issue['type'])): ?>
                                                <?php 
                                                $issue_type = $issue['type'];
                                                if ($issue_type === 'custom' && !empty($issue['custom'])) {
                                                    $issue_type = $issue['custom'];
                                                }
                                                ?>
                                                <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                    <span class="goods-detail-label">Issue Type:</span>
                                                    <span class="goods-detail-value"><?= htmlspecialchars($issue_type) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['location'])): ?>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Location:</span>
                                                <?= formatItemDetail($issue['location'], 'Location') ?>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['status'])): ?>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Current Status:</span>
                                                <span class="goods-detail-value" style="padding: 4px 12px; background: <?= $issue['status'] === 'resolved' ? '#d1fae5' : ($issue['status'] === 'monitoring' ? '#fef3c7' : '#fee2e2') ?>; border: 1px solid #000; font-weight: 600; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px;">
                                                    <?= $status_labels[$issue['status']] ?? ucfirst($issue['status']) ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['discovered_date'])): ?>
                                            <div class="goods-detail-item">
                                                <span class="goods-detail-label">Discovery Date:</span>
                                                <span class="goods-detail-value"><?= date('M j, Y', strtotime($issue['discovered_date'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['remedy_history'])): ?>
                                            <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                <span class="goods-detail-label">Remedy History:</span>
                                                <span class="goods-detail-value"><?= nl2br(htmlspecialchars($issue['remedy_history'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['buyer_note'])): ?>
                                            <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                <span class="goods-detail-label">Additional Notes:</span>
                                                <span class="goods-detail-value"><?= nl2br(htmlspecialchars($issue['buyer_note'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($issue['files']) && is_array($issue['files'])): ?>
                                            <div class="goods-detail-item" style="grid-column: 1 / -1;">
                                                <span class="goods-detail-label">Attachments:</span>
                                                <span class="goods-detail-value"><?= count($issue['files']) ?> file(s) attached</span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php 
                                        $defect_key = $category_key . '_' . $issue_index;
                                        if (isset($defect_attachments[$defect_key]) && !empty($defect_attachments[$defect_key])): 
                                        ?>
                                            <div class="goods-attachments">
                                                <div class="goods-attachments-title">📷 Photos</div>
                                                <div class="goods-attachments-grid">
                                                    <?php foreach ($defect_attachments[$defect_key] as $photo): ?>
                                                        <?php
                                                        // Ensure file path is correct
                                                        $photo_path = $photo['file_path'];
                                                        if (!empty($photo_path)) {
                                                            // Check if path starts with http or /
                                                            $starts_with_http = (substr($photo_path, 0, 4) === 'http');
                                                            $starts_with_slash = (substr($photo_path, 0, 1) === '/');
                                                            
                                                            if (!$starts_with_http && !$starts_with_slash) {
                                                                $photo_path = '../' . ltrim($photo_path, './');
                                                            } elseif ($starts_with_slash) {
                                                                $photo_path = '..' . $photo_path;
                                                            } elseif (!$starts_with_http) {
                                                                $photo_path = '../' . $photo_path;
                                                            }
                                                        }
                                                        ?>
                                                        <div class="goods-attachment-item">
                                                            <img src="<?= htmlspecialchars($photo_path) ?>" 
                                                                 alt="<?= htmlspecialchars($photo['original_filename']) ?>"
                                                                 class="goods-attachment-image"
                                                                 onclick="openImageModal('<?= htmlspecialchars($photo_path) ?>')"
                                                                 onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'150\' height=\'120\'%3E%3Crect fill=\'%23f3f4f6\' width=\'150\' height=\'120\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' text-anchor=\'middle\' dy=\'.3em\' fill=\'%239ca3af\' font-size=\'12\'%3EImage not found%3C/text%3E%3C/svg%3E'">
                                                            <div class="goods-attachment-name"><?= htmlspecialchars($photo['original_filename']) ?></div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            
        <?php endif; ?>
      </div>
    </div>
  </main>
  
  <!-- Image Modal -->
  <div id="imageModal" class="image-modal" onclick="closeImageModal()">
    <span class="image-modal-close" onclick="closeImageModal()">&times;</span>
    <img id="modalImage" class="image-modal-content" src="" alt="Full size image">
  </div>
  
  <!-- Footer Section -->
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
  
  <script>
    // Image Modal Functionality
    function openImageModal(imagePath) {
        const modal = document.getElementById('imageModal');
        const modalImage = document.getElementById('modalImage');
        // Ensure path starts with / if not already absolute
        if (imagePath && !imagePath.startsWith('http') && !imagePath.startsWith('/')) {
            imagePath = '/' + imagePath;
        }
        modalImage.src = imagePath || '';
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    
    function closeImageModal() {
        const modal = document.getElementById('imageModal');
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
    
    // Close modal with Escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeImageModal();
        }
    });
    
    // Prevent modal close when clicking on image
    document.getElementById('modalImage')?.addEventListener('click', function(e) {
        e.stopPropagation();
    });
    
    // Real-time file change detection
    // Check for file uploads/deletions every 5 seconds and refresh if changes detected
    let fileCheckInterval;
    let lastFileState = {
        timestamp: null,
        fileCount: 0,
        itemAttachmentCount: 0
    };
    const CHECK_INTERVAL = 5000; // 5 seconds
    const POST_ID = <?= $post_id ?>;
    
    // Get initial file state
    async function getFileState() {
        try {
            const response = await fetch(`api/check_legal_docs_changes.php?post_id=${POST_ID}&t=${Date.now()}`);
            const data = await response.json();
            
            if (data.success) {
                return {
                    timestamp: data.last_update,
                    fileCount: data.file_count,
                    itemAttachmentCount: data.item_attachment_count
                };
            }
        } catch (error) {
            console.error('Error checking file state:', error);
        }
        return null;
    }
    
    // Initialize file state on page load
    getFileState().then(state => {
        if (state) {
            lastFileState = state;
        }
    });
    
    function startFileChangeDetection() {
        if (fileCheckInterval) return; // Already running
        
        fileCheckInterval = setInterval(async () => {
            // Only check if page is visible (user is viewing the page)
            if (document.hidden) return;
            
            const currentState = await getFileState();
            
            if (!currentState) return;
            
            // Check if files have changed
            const hasChanged = 
                currentState.timestamp !== lastFileState.timestamp ||
                currentState.fileCount !== lastFileState.fileCount ||
                currentState.itemAttachmentCount !== lastFileState.itemAttachmentCount;
            
            if (hasChanged) {
                console.log('File changes detected, refreshing page...', {
                    old: lastFileState,
                    new: currentState
                });
                
                // Update state before refresh
                lastFileState = currentState;
                
                // Refresh page to show changes
                location.reload();
            }
        }, CHECK_INTERVAL);
    }
    
    // Start file change detection when page is visible
    if (!document.hidden) {
        startFileChangeDetection();
    }
    
    // Resume detection when page becomes visible
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            startFileChangeDetection();
            // Also refresh state when page becomes visible
            getFileState().then(state => {
                if (state) {
                    lastFileState = state;
                }
            });
        } else {
            // Pause detection when page is hidden
            if (fileCheckInterval) {
                clearInterval(fileCheckInterval);
                fileCheckInterval = null;
            }
        }
    });
    
    // Auto-refresh functionality to sync with step4.php changes
    // Automatically refresh the page every 30 seconds to show latest documents
    // This ensures changes from step4.php (upload/delete) are reflected automatically
    let autoRefreshInterval;
    let lastActivity = Date.now();
    const REFRESH_INTERVAL = 30000; // 30 seconds
    const INACTIVITY_THRESHOLD = 120000; // 2 minutes
    
    function startAutoRefresh() {
        if (autoRefreshInterval) return; // Already running
        
        autoRefreshInterval = setInterval(() => {
            const timeSinceActivity = Date.now() - lastActivity;
            
            // Only refresh if user has been inactive for more than threshold
            // This prevents refreshing while user is actively viewing/interacting
            if (timeSinceActivity > INACTIVITY_THRESHOLD) {
                console.log('Auto-refreshing page to sync with step4.php changes...');
                location.reload();
            }
        }, REFRESH_INTERVAL);
    }
    
    function updateActivity() {
        lastActivity = Date.now();
    }
    
    // Track user activity
    ['mousemove', 'keypress', 'click', 'scroll'].forEach(eventType => {
        document.addEventListener(eventType, updateActivity, { passive: true });
    });
    
    // Start auto-refresh when page is loaded
    // Page will auto-refresh every 30 seconds if user is inactive for 2+ minutes
    startAutoRefresh();
    
    // Also provide manual refresh button indicator
    console.log('Real-time file change detection enabled: Checking every 5 seconds');
    console.log('Auto-refresh enabled: Page will refresh every 30 seconds when inactive for 2+ minutes');
  </script>
  
  <!-- Include index.js for dropdown functionality -->
  <script src="../js/index.js" defer></script>
</body>
</html>

