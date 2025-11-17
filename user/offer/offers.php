<?php
session_start();
require_once '../../config/env_loader.php';

// Prevent caching
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// 로그인 확인
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header('Location: ../login.php');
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

// Get received offers (as seller)
$received_offers = [];
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT 
            o.*,
            p.title as property_title,
            p.address as property_address,
            p.price as listing_price,
            p.main_image,
            buyer.user_name as buyer_username,
            buyer.first_name as buyer_first_name,
            buyer.middle_name as buyer_middle_name,
            buyer.last_name as buyer_last_name,
            buyer.email as buyer_email,
            buyer.phone as buyer_phone,
            buyer.profile_image as buyer_profile_image,
            seller.user_name as seller_username,
            seller.first_name as seller_first_name,
            seller.middle_name as seller_middle_name,
            seller.last_name as seller_last_name,
            seller.email as seller_email,
            seller.phone as seller_phone,
            seller.profile_image as seller_profile_image
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        JOIN user buyer ON o.buyer_id = buyer.user_id
        JOIN user seller ON o.seller_id = seller.user_id
        WHERE p.user_id = ?
        AND o.buyer_signature IS NOT NULL
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $received_offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format buyer and seller full names
    foreach ($received_offers as &$offer) {
        // Format buyer name
        $buyer_name_parts = array_filter([
            $offer['buyer_first_name'],
            $offer['buyer_middle_name'],
            $offer['buyer_last_name']
        ]);
        $offer['buyer_name'] = !empty($buyer_name_parts) 
            ? implode(' ', $buyer_name_parts) 
            : $offer['buyer_username'];
        
        // Format seller name
        $seller_name_parts = array_filter([
            $offer['seller_first_name'],
            $offer['seller_middle_name'],
            $offer['seller_last_name']
        ]);
        $offer['seller_name'] = !empty($seller_name_parts) 
            ? implode(' ', $seller_name_parts) 
            : $offer['seller_username'];
    }
    unset($offer);
} catch (Exception $e) {
    error_log("Error fetching received offers: " . $e->getMessage());
}

// Get sent offers (as buyer)
$sent_offers = [];
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT 
            o.*,
            p.title as property_title,
            p.address as property_address,
            p.price as listing_price,
            p.main_image,
            p.user_id as seller_id,
            buyer.user_name as buyer_username,
            buyer.first_name as buyer_first_name,
            buyer.middle_name as buyer_middle_name,
            buyer.last_name as buyer_last_name,
            buyer.email as buyer_email,
            buyer.phone as buyer_phone,
            buyer.profile_image as buyer_profile_image,
            seller.user_name as seller_username,
            seller.first_name as seller_first_name,
            seller.middle_name as seller_middle_name,
            seller.last_name as seller_last_name,
            seller.email as seller_email,
            seller.phone as seller_phone,
            seller.profile_image as seller_profile_image
        FROM offers o
        JOIN post p ON o.post_id = p.post_id
        JOIN user buyer ON o.buyer_id = buyer.user_id
        JOIN user seller ON o.seller_id = seller.user_id
        WHERE o.buyer_id = ?
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $sent_offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format buyer and seller full names
    foreach ($sent_offers as &$offer) {
        // Format buyer name
        $buyer_name_parts = array_filter([
            $offer['buyer_first_name'],
            $offer['buyer_middle_name'],
            $offer['buyer_last_name']
        ]);
        $offer['buyer_name'] = !empty($buyer_name_parts) 
            ? implode(' ', $buyer_name_parts) 
            : $offer['buyer_username'];
        
        // Format seller name
        $seller_name_parts = array_filter([
            $offer['seller_first_name'],
            $offer['seller_middle_name'],
            $offer['seller_last_name']
        ]);
        $offer['seller_name'] = !empty($seller_name_parts) 
            ? implode(' ', $seller_name_parts) 
            : $offer['seller_username'];
    }
    unset($offer);
} catch (Exception $e) {
    error_log("Error fetching sent offers: " . $e->getMessage());
}

// Get unread message count
$unread_count = 0;
try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread_count
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.conversation_id
        WHERE (c.buyer_id = ? OR c.seller_id = ?) 
        AND m.sender_id != ? 
        AND m.is_read = 0
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $unread_count = $stmt->fetch()['unread_count'];
} catch (PDOException $e) {
    // Silently handle error
}

// Helper function for status badge
function getStatusBadge($status) {
    if (empty($status)) {
        return '<span class="status-badge status-pending">Pending</span>';
    }
    
    $badges = [
        'pending' => '<span class="status-badge status-pending">Pending</span>',
        'submitted' => '<span class="status-badge status-pending">Submitted</span>',
        'accepted' => '<span class="status-badge status-accepted">Accepted</span>',
        'rejected' => '<span class="status-badge status-rejected">Rejected</span>',
        'countered' => '<span class="status-badge status-countered">Countered</span>'
    ];
    return $badges[$status] ?? '<span class="status-badge">' . htmlspecialchars((string)$status) . '</span>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Offers - ListLeap</title>
    <link rel="stylesheet" href="../../css/index.css">
    <link rel="stylesheet" href="../css/post_new.css">
    <style>
        .offers-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }

        .offers-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .offers-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .offers-header p {
            color: #6b7280;
            font-size: 1.1rem;
        }

        .tabs-container {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-bottom: 2rem;
            border-bottom: 2px solid #e5e7eb;
        }

        .tab-button {
            padding: 1rem 2rem;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            color: #6b7280;
            transition: all 0.2s;
            position: relative;
            bottom: -2px;
        }

        .tab-button:hover {
            color: #1414B8;
        }

        .tab-button.active {
            color: #1414B8;
            border-bottom-color: #1414B8;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .offers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
        }

        .offer-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            transition: transform 0.2s, box-shadow 0.2s;
            cursor: pointer;
        }

        .offer-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.15);
        }

        /* Offer Detail Modal */
        .offer-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 10000;
            overflow-y: auto;
            padding: 20px;
        }

        .offer-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .offer-modal-content {
            background: white;
            border-radius: 16px;
            max-width: 900px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: slideUp 0.3s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            padding: 24px 32px;
            border-bottom: 1px solid #E5E7EB;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: white;
            z-index: 10;
            border-radius: 16px 16px 0 0;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #111827;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 2rem;
            cursor: pointer;
            color: #6B7280;
            line-height: 1;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: all 0.2s;
        }

        .modal-close:hover {
            background: #F3F4F6;
            color: #111827;
        }

        .modal-body {
            padding: 32px;
        }

        .modal-property-info {
            display: flex;
            gap: 20px;
            margin-bottom: 32px;
            padding-bottom: 32px;
            border-bottom: 2px solid #E5E7EB;
        }

        .modal-property-image {
            width: 200px;
            height: 150px;
            object-fit: cover;
            border-radius: 12px;
            flex-shrink: 0;
        }

        .modal-property-details h3 {
            font-size: 1.25rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 8px;
        }

        .modal-property-details .address {
            color: #6B7280;
            margin-bottom: 16px;
        }

        .modal-financial-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 32px;
        }

        .modal-financial-item {
            background: #F9FAFB;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #E5E7EB;
        }

        .modal-financial-item .label {
            font-size: 0.875rem;
            color: #6B7280;
            margin-bottom: 8px;
            text-transform: uppercase;
            font-weight: 500;
            letter-spacing: 0.5px;
        }

        .modal-financial-item .value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2563EB;
        }

        .modal-financial-item.highlight {
            background: linear-gradient(135deg, #2563EB 0%, #3B82F6 100%);
            border: none;
        }

        .modal-financial-item.highlight .label {
            color: rgba(255, 255, 255, 0.9);
        }

        .modal-financial-item.highlight .value {
            color: white;
        }

        .modal-section {
            margin-bottom: 24px;
        }

        .modal-section h4 {
            font-size: 1.125rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }

        .modal-info-item {
            display: flex;
            justify-content: space-between;
            padding: 12px;
            background: #F9FAFB;
            border-radius: 8px;
        }

        .modal-info-item .label {
            font-weight: 500;
            color: #6B7280;
        }

        .modal-info-item .value {
            font-weight: 600;
            color: #111827;
        }

        .modal-conditions {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 12px;
        }

        .modal-condition-badge {
            padding: 10px 16px;
            background: #EFF6FF;
            color: #2563EB;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 500;
            border: 1px solid #2563EB;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-parties {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 32px;
        }

        .modal-party-card {
            padding: 20px;
            background: #F9FAFB;
            border-radius: 12px;
            border-left: 4px solid #2563EB;
        }

        .modal-party-card.seller {
            border-left-color: #10B981;
        }

        .modal-party-card .role {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 600;
            color: #2563EB;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }

        .modal-party-card.seller .role {
            color: #10B981;
        }

        .modal-party-card .name {
            font-size: 1.125rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 4px;
        }

        .modal-party-card .info {
            font-size: 0.875rem;
            color: #6B7280;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            padding: 24px 32px;
            border-top: 1px solid #E5E7EB;
            background: #F9FAFB;
            border-radius: 0 0 16px 16px;
            position: sticky;
            bottom: 0;
        }

        .btn-full-document {
            flex: 1;
            padding: 14px 24px;
            background: #2563EB;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-full-document:hover {
            background: #1D4ED8;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        .btn-close-modal {
            padding: 14px 24px;
            background: white;
            color: #374151;
            border: 1px solid #D1D5DB;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-close-modal:hover {
            background: #F3F4F6;
        }

        .btn-withdraw-offer {
            padding: 14px 24px;
            background: #DC2626;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .btn-withdraw-offer:hover {
            background: #B91C1C;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .btn-accept-offer {
            padding: 14px 24px;
            background: #10B981;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-accept-offer:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-decline-offer {
            padding: 14px 24px;
            background: #EF4444;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-decline-offer:hover {
            background: #DC2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .btn-counter-offer {
            padding: 14px 24px;
            background: #F59E0B;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-counter-offer:hover {
            background: #D97706;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        /* Signature Modal Styles */
        #signatureModal {
            display: none;
            position: fixed;
            z-index: 10000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            overflow: auto;
        }

        #signatureModal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .signature-modal-content {
            background-color: #fff;
            margin: auto;
            padding: 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        }

        .signature-modal-header {
            margin-bottom: 24px;
        }

        .signature-modal-header h2 {
            margin: 0 0 8px 0;
            font-size: 24px;
            font-weight: 600;
            color: #111827;
        }

        .signature-modal-header p {
            margin: 0;
            color: #6B7280;
            font-size: 14px;
        }

        .signature-area {
            margin-bottom: 20px;
        }

        .signature-area label {
            display: block;
            margin-bottom: 12px;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
        }

        #sellerSignatureCanvas {
            width: 100%;
            max-width: 100%;
            height: 200px;
            border: 2px solid #E5E7EB;
            border-radius: 8px;
            cursor: crosshair;
            background: #FFFFFF;
            touch-action: none;
        }

        .signature-actions {
            display: flex;
            gap: 12px;
            margin-top: 12px;
        }

        .btn-clear-signature {
            padding: 10px 20px;
            background: #F3F4F6;
            color: #374151;
            border: 1px solid #D1D5DB;
            border-radius: 6px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-clear-signature:hover {
            background: #E5E7EB;
        }

        .signature-modal-footer {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid #E5E7EB;
        }

        .btn-cancel-signature {
            padding: 12px 24px;
            background: #F3F4F6;
            color: #374151;
            border: 1px solid #D1D5DB;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-cancel-signature:hover {
            background: #E5E7EB;
        }

        .btn-submit-signature {
            padding: 12px 24px;
            background: #10B981;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-submit-signature:hover {
            background: #059669;
        }

        .btn-submit-signature:disabled {
            background: #9CA3AF;
            cursor: not-allowed;
        }

        /* Counter Offer Modal Styles */
        .counter-offer-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 10001;
            overflow-y: auto;
            padding: 20px;
        }

        .counter-offer-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .counter-offer-content {
            background: white;
            border-radius: 16px;
            max-width: 1200px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: slideUp 0.3s ease-out;
            display: flex;
            flex-direction: column;
        }

        .counter-offer-header {
            padding: 24px 32px;
            border-bottom: 1px solid #E5E7EB;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: white;
            z-index: 10;
            border-radius: 16px 16px 0 0;
        }

        .counter-offer-body {
            display: flex;
            flex: 1;
            overflow: hidden;
        }

        .counter-offer-form {
            flex: 1;
            padding: 32px;
            overflow-y: auto;
            border-right: 1px solid #E5E7EB;
        }

        .counter-offer-preview {
            width: 400px;
            padding: 32px;
            background: #F9FAFB;
            overflow-y: auto;
            border-left: 1px solid #E5E7EB;
        }

        .counter-offer-section {
            margin-bottom: 24px;
            padding: 20px;
            background: white;
            border-radius: 12px;
            border: 1px solid #E5E7EB;
        }

        .counter-offer-section h3 {
            font-size: 1.125rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-weight: 500;
            color: #374151;
            margin-bottom: 8px;
            font-size: 0.875rem;
        }

        .toggle-switch {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .toggle-switch input[type="checkbox"] {
            width: 48px;
            height: 24px;
            appearance: none;
            background: #D1D5DB;
            border-radius: 12px;
            position: relative;
            cursor: pointer;
            transition: background 0.2s;
        }

        .toggle-switch input[type="checkbox"]:checked {
            background: #10B981;
        }

        .toggle-switch input[type="checkbox"]::before {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: white;
            top: 2px;
            left: 2px;
            transition: transform 0.2s;
        }

        .toggle-switch input[type="checkbox"]:checked::before {
            transform: translateX(24px);
        }

        .date-input-group {
            display: flex;
            gap: 8px;
            align-items: center;
            margin-top: 8px;
        }

        .date-input-group input {
            flex: 1;
            padding: 10px 12px;
            border: 1px solid #D1D5DB;
            border-radius: 8px;
            font-size: 0.875rem;
        }

        .quick-date-buttons {
            display: flex;
            gap: 6px;
        }

        .quick-date-btn {
            padding: 6px 12px;
            background: #F3F4F6;
            border: 1px solid #D1D5DB;
            border-radius: 6px;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .quick-date-btn:hover {
            background: #E5E7EB;
        }

        .slider-group {
            margin-top: 12px;
        }

        .slider-container {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .slider {
            flex: 1;
            height: 6px;
            border-radius: 3px;
            background: #E5E7EB;
            outline: none;
            -webkit-appearance: none;
        }

        .slider::-webkit-slider-thumb {
            -webkit-appearance: none;
            appearance: none;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #F59E0B;
            cursor: pointer;
        }

        .slider::-moz-range-thumb {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #F59E0B;
            cursor: pointer;
            border: none;
        }

        .slider-value {
            min-width: 60px;
            text-align: right;
            font-weight: 600;
            color: #111827;
        }

        .diff-preview {
            background: white;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
            border: 1px solid #E5E7EB;
        }

        .diff-item {
            padding: 12px;
            margin-bottom: 8px;
            border-radius: 6px;
            font-size: 0.875rem;
        }

        .diff-item.added {
            background: #D1FAE5;
            border-left: 3px solid #10B981;
        }

        .diff-item.modified {
            background: #FEF3C7;
            border-left: 3px solid #F59E0B;
        }

        .diff-item.removed {
            background: #FEE2E2;
            border-left: 3px solid #EF4444;
        }

        .diff-label {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .diff-old {
            color: #6B7280;
            text-decoration: line-through;
        }

        .diff-new {
            color: #111827;
            font-weight: 500;
        }

        .contract-preview {
            background: white;
            border-radius: 8px;
            padding: 16px;
            border: 1px solid #E5E7EB;
            font-size: 0.875rem;
            line-height: 1.6;
            color: #374151;
        }

        .contract-preview h4 {
            font-weight: 600;
            color: #111827;
            margin-bottom: 12px;
        }

        .contract-clause {
            margin-bottom: 12px;
            padding: 10px;
            background: #F9FAFB;
            border-left: 3px solid #2563EB;
            border-radius: 4px;
        }

        @media (max-width: 768px) {
            .counter-offer-body {
                flex-direction: column;
            }

            .counter-offer-form {
                border-right: none;
                border-bottom: 1px solid #E5E7EB;
            }

            .counter-offer-preview {
                width: 100%;
                border-left: none;
            }
        }

        @media (max-width: 768px) {
            .modal-property-info {
                flex-direction: column;
            }

            .modal-property-image {
                width: 100%;
                height: 200px;
            }

            .modal-financial-grid {
                grid-template-columns: 1fr;
            }

            .modal-info-grid {
                grid-template-columns: 1fr;
            }

            .modal-parties {
                grid-template-columns: 1fr;
            }

            .modal-actions {
                flex-direction: column;
            }

            .btn-full-document,
            .btn-withdraw-offer,
            .btn-close-modal,
            .btn-accept-offer,
            .btn-decline-offer,
            .btn-counter-offer {
                width: 100%;
            }
        }

        .offer-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }

        .offer-content {
            padding: 1.5rem;
        }

        .offer-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .offer-address {
            color: #6b7280;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .offer-details {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .offer-detail-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
        }

        .offer-detail-label {
            color: #6b7280;
        }

        .offer-detail-value {
            font-weight: 600;
            color: #111827;
        }

        .offer-amount {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1414B8;
            margin-bottom: 1rem;
        }

        .offer-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #e5e7eb;
        }

        .offer-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        .offer-avatar-placeholder {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #667eea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .offer-user-info {
            flex: 1;
        }

        .offer-user-name {
            font-weight: 600;
            color: #111827;
            font-size: 0.9rem;
        }

        .offer-date {
            color: #6b7280;
            font-size: 0.8rem;
        }

        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-accepted {
            background: #d1fae5;
            color: #065f46;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-withdrawn {
            background: #e5e7eb;
            color: #374151;
        }

        .status-countered {
            background: #dbeafe;
            color: #1e40af;
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
        }

        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: #6b7280;
            margin-bottom: 1.5rem;
        }

        .btn-primary {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: #1414B8;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: background 0.2s;
        }

        .btn-primary:hover {
            background: #1010a0;
        }

        .offer-conditions {
            margin-top: 0.5rem;
            font-size: 0.85rem;
            color: #6b7280;
            line-height: 1.5;
        }

        @media (max-width: 768px) {
            .offers-grid {
                grid-template-columns: 1fr;
            }

            .tabs-container {
                gap: 0.5rem;
            }

            .tab-button {
                padding: 0.75rem 1rem;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="topbar">
        <div class="container topbar__row">
            <a class="brand" href="/">
                <img src="../../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59" decoding="async" fetchpriority="high" />
            </a>
            <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>

            <nav class="navlinks">
                <a href="/company/how_it_works.php">How it works</a>
                <a href="../view_lists.php">Browse listings</a>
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
                        <a href="../../seller_panel/listing/intro.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 21h6l12-12a3 3 0 0 0-6-6L3 15v6z"/>
                            </svg>
                            Create Listing
                        </a>
                        <a href="../message/message.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                            </svg>
                            Messages
                            <?php if ($unread_count > 0): ?>
                                <span class="message-badge"><?= $unread_count ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="../wish_lists.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                            Wishlist
                        </a>
                        <a href="../../seller_panel/my_lists.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-4M9 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M9 11h6"/>
                            </svg>
                            My Listings
                        </a>
                        <div class="user-menu-divider"></div>
                        <a href="../profile/profile.php" class="user-menu-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            My Profile
                        </a>
                        <a href="offers.php" class="user-menu-item" style="background: #f3f4f6;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
                            </svg>
                            Offers
                        </a>
                        <a href="../logout.php" class="user-menu-item logout">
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

    <!-- Mobile Menu -->
    <div class="mobile-menu" id="mobileMenu">
        <div class="mobile-menu-content">
            <button class="mobile-menu-close" id="mobileMenuClose">×</button>
            
            <div class="mobile-menu-header">
                <a class="mobile-menu-logo" href="/">
                    <img src="../../logo/Transparent (1).png" alt="ListLeap" width="202" height="59" />
                </a>
            </div>
            
            <nav class="mobile-menu-links">
                <a href="/company/how_it_works.php" class="mobile-menu-link">How it works</a>
                <a href="../view_lists.php" class="mobile-menu-link">Browse listings</a>
                <a href="../../index.php#pricing" class="mobile-menu-link">Pricing</a>
            </nav>
            
            <div class="mobile-menu-actions">
                <?php if ($user_type === 'admin'): ?>
                    <a href="../../admin/admin_panel.php" class="btn btn--outline">Admin Panel</a>
                <?php else: ?>
                    <a href="../../seller_panel/listing/intro.php" class="btn btn--outline">Create Listing</a>
                    <a href="../message/message.php" class="btn btn--outline">
                        Messages
                        <?php if ($unread_count > 0): ?>
                            <span class="message-badge"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="../wish_lists.php" class="btn btn--outline">Wishlist</a>
                    <a href="../../seller_panel/my_lists.php" class="btn btn--outline">My Listings</a>
                    <a href="../profile/profile.php" class="btn btn--outline">My Profile</a>
                    <a href="offers.php" class="btn btn--primary">Offers</a>
                <?php endif; ?>
                <a href="../logout.php" class="btn btn--primary">Logout</a>
            </div>
        </div>
    </div>

    <main class="offers-container">
        <div class="offers-header">
            <h1>My Offers</h1>
            <p>Track all your offers in one place</p>
        </div>

        <div class="tabs-container">
            <button class="tab-button active" data-tab="received">
                Received Offers (<?= count($received_offers) ?>)
            </button>
            <button class="tab-button" data-tab="sent">
                Sent Offers (<?= count($sent_offers) ?>)
            </button>
        </div>

        <!-- Received Offers Tab -->
        <div class="tab-content active" id="received-tab">
            <?php if (empty($received_offers)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <h3>No Received Offers</h3>
                    <p>You haven't received any offers on your listings yet.</p>
                    <a href="../../seller_panel/listing/intro.php" class="btn-primary">Create Your First Listing</a>
                </div>
            <?php else: ?>
                <div class="offers-grid">
                    <?php foreach ($received_offers as $offer): ?>
                        <?php
                        // Image path resolution
                        $display_image = '/img/placeholder-property.jpg';
                        if (!empty($offer['main_image'])) {
                            if (str_starts_with($offer['main_image'], 'http')) {
                                $display_image = $offer['main_image'];
                            } elseif (str_starts_with($offer['main_image'], 'seller_panel/')) {
                                $display_image = '/' . $offer['main_image'];
                            } elseif (str_starts_with($offer['main_image'], 'listing/file_upload/')) {
                                $display_image = '/seller_panel/' . $offer['main_image'];
                            } else {
                                $display_image = '/' . ltrim($offer['main_image'], './');
                            }
                        }
                        $image_path = htmlspecialchars($display_image);
                        ?>
                        <div class="offer-card" onclick="showOfferDetails(<?= htmlspecialchars(json_encode($offer)) ?>)">
                            <img src="<?= $image_path ?>" alt="Property" class="offer-image" onerror="this.src='/img/placeholder-property.jpg'">
                            <div class="offer-content">
                                <h3 class="offer-title"><?= htmlspecialchars($offer['property_title']) ?></h3>
                                <p class="offer-address"><?= htmlspecialchars($offer['property_address']) ?></p>
                                
                                <div class="offer-amount">
                                    C$<?= number_format($offer['offer_amount']) ?>
                                </div>
                                
                                <?= getStatusBadge($offer['offer_status'] ?? 'pending') ?>
                                
                                <div class="offer-details">
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Listing Price:</span>
                                        <span class="offer-detail-value">C$<?= number_format($offer['listing_price']) ?></span>
                                    </div>
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Deposit:</span>
                                        <span class="offer-detail-value">C$<?= number_format($offer['deposit_amount'] ?? 0) ?></span>
                                    </div>
                                    <?php if (!empty($offer['possession_date'])): ?>
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Possession:</span>
                                        <span class="offer-detail-value"><?= date('M d, Y', strtotime($offer['possession_date'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($offer['conditions'])): ?>
                                <div class="offer-conditions">
                                    <strong>Conditions:</strong> <?= htmlspecialchars($offer['conditions']) ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="offer-meta">
                                    <?php if (!empty($offer['buyer_profile_image'])): ?>
                                        <img src="<?= htmlspecialchars($offer['buyer_profile_image']) ?>" alt="Buyer" class="offer-avatar">
                                    <?php else: ?>
                                        <div class="offer-avatar-placeholder">
                                            <?= strtoupper(substr($offer['buyer_name'], 0, 1)) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="offer-user-info">
                                        <div class="offer-user-name"><?= htmlspecialchars($offer['buyer_name']) ?></div>
                                        <div class="offer-date"><?= date('M d, Y', strtotime($offer['created_at'])) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sent Offers Tab -->
        <div class="tab-content" id="sent-tab">
            <?php if (empty($sent_offers)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📤</div>
                    <h3>No Sent Offers</h3>
                    <p>You haven't made any offers yet.</p>
                    <a href="../view_lists.php" class="btn-primary">Browse Listings</a>
                </div>
            <?php else: ?>
                <div class="offers-grid">
                    <?php foreach ($sent_offers as $offer): ?>
                        <?php
                        // Image path resolution
                        $display_image = '/img/placeholder-property.jpg';
                        if (!empty($offer['main_image'])) {
                            if (str_starts_with($offer['main_image'], 'http')) {
                                $display_image = $offer['main_image'];
                            } elseif (str_starts_with($offer['main_image'], 'seller_panel/')) {
                                $display_image = '/' . $offer['main_image'];
                            } elseif (str_starts_with($offer['main_image'], 'listing/file_upload/')) {
                                $display_image = '/seller_panel/' . $offer['main_image'];
                            } else {
                                $display_image = '/' . ltrim($offer['main_image'], './');
                            }
                        }
                        $image_path = htmlspecialchars($display_image);
                        ?>
                        <div class="offer-card" onclick="showOfferDetails(<?= htmlspecialchars(json_encode($offer)) ?>)">
                            <img src="<?= $image_path ?>" alt="Property" class="offer-image" onerror="this.src='/img/placeholder-property.jpg'">
                            <div class="offer-content">
                                <h3 class="offer-title"><?= htmlspecialchars($offer['property_title']) ?></h3>
                                <p class="offer-address"><?= htmlspecialchars($offer['property_address']) ?></p>
                                
                                <div class="offer-amount">
                                    C$<?= number_format($offer['offer_amount']) ?>
                                </div>
                                
                                <?= getStatusBadge($offer['offer_status'] ?? 'pending') ?>
                                
                                <div class="offer-details">
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Listing Price:</span>
                                        <span class="offer-detail-value">C$<?= number_format($offer['listing_price']) ?></span>
                                    </div>
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Deposit:</span>
                                        <span class="offer-detail-value">C$<?= number_format($offer['deposit_amount'] ?? 0) ?></span>
                                    </div>
                                    <?php if (!empty($offer['possession_date'])): ?>
                                    <div class="offer-detail-row">
                                        <span class="offer-detail-label">Possession:</span>
                                        <span class="offer-detail-value"><?= date('M d, Y', strtotime($offer['possession_date'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($offer['conditions'])): ?>
                                <div class="offer-conditions">
                                    <strong>Conditions:</strong> <?= htmlspecialchars($offer['conditions']) ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="offer-meta">
                                    <?php if (!empty($offer['seller_profile_image'])): ?>
                                        <img src="<?= htmlspecialchars($offer['seller_profile_image']) ?>" alt="Seller" class="offer-avatar">
                                    <?php else: ?>
                                        <div class="offer-avatar-placeholder">
                                            <?= strtoupper(substr($offer['seller_name'], 0, 1)) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="offer-user-info">
                                        <div class="offer-user-name">To: <?= htmlspecialchars($offer['seller_name']) ?></div>
                                        <div class="offer-date"><?= date('M d, Y', strtotime($offer['created_at'])) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Offer Detail Modal -->
    <div class="offer-modal" id="offerModal">
        <div class="offer-modal-content">
            <div class="modal-header">
                <h2>📋 Offer Summary</h2>
                <button class="modal-close" onclick="closeOfferModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Content will be dynamically loaded -->
            </div>
            <div class="modal-actions">
                <button class="btn-full-document" id="viewFullDocBtn">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                    View Full Legal Document
                </button>
                <button class="btn-close-modal" onclick="closeOfferModal()">Close</button>
            </div>
        </div>
    </div>

    <!-- Counter Offer Modal -->
    <div class="counter-offer-modal" id="counterOfferModal">
        <div class="counter-offer-content">
            <div class="counter-offer-header">
                <h2>💬 Counter Offer</h2>
                <button class="modal-close" onclick="closeCounterOfferModal()">&times;</button>
            </div>
            <div class="counter-offer-body">
                <div class="counter-offer-form">
                    <!-- Financing Condition Toggle -->
                    <div class="counter-offer-section">
                        <h3>💰 Financing Condition</h3>
                        <div class="toggle-switch">
                            <input type="checkbox" id="financingToggle" checked>
                            <label for="financingToggle">Keep Financing Condition</label>
                        </div>
                        <div id="financingSection">
                            <!-- Condition Deadline -->
                            <div class="form-group">
                                <label>Condition Deadline (Approval Date)</label>
                                <div class="date-input-group">
                                    <input type="date" id="conditionDeadline" required>
                                    <div class="quick-date-buttons">
                                        <button type="button" class="quick-date-btn" onclick="adjustDate(-2)">-2d</button>
                                        <button type="button" class="quick-date-btn" onclick="adjustDate(2)">+2d</button>
                                        <button type="button" class="quick-date-btn" onclick="adjustDate(7)">+7d</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Max Financing % -->
                            <div class="form-group">
                                <label>Maximum Financing Percentage</label>
                                <div class="slider-group">
                                    <div class="slider-container">
                                        <input type="range" id="maxFinancingSlider" min="0" max="100" value="100" class="slider">
                                        <span class="slider-value" id="maxFinancingValue">100%</span>
                                    </div>
                                    <small style="color: #6B7280; margin-top: 4px; display: block;">
                                        Minimum down payment: <span id="minDownPayment">0%</span>
                                    </small>
                                </div>
                            </div>

                            <!-- Pre-approval Checkbox -->
                            <div class="form-group">
                                <label style="display: flex; align-items: center; gap: 8px;">
                                    <input type="checkbox" id="requirePreApproval">
                                    Require Pre-approval Letter within 48 hours of acceptance
                                </label>
                            </div>

                            <!-- Appraisal Clause Checkbox -->
                            <div class="form-group">
                                <label style="display: flex; align-items: center; gap: 8px;">
                                    <input type="checkbox" id="appraisalClause">
                                    No price reduction if appraisal is lower (Buyer covers shortfall)
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Deposit Section -->
                    <div class="counter-offer-section">
                        <h3>💵 Deposit Terms</h3>
                        <div class="form-group">
                            <label>Deposit Amount (CAD)</label>
                            <input type="number" id="depositAmount" min="0" step="1000" placeholder="Enter deposit amount">
                        </div>
                        <div class="form-group">
                            <label>Deposit Due Date</label>
                            <input type="date" id="depositDueDate">
                        </div>
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px;">
                                <input type="checkbox" id="depositNonRefundable">
                                Deposit becomes non-refundable after condition removal
                            </label>
                        </div>
                    </div>

                    <!-- Seller Comment -->
                    <div class="counter-offer-section">
                        <h3>💬 Seller Comments</h3>
                        <div class="form-group">
                            <label>Additional Notes (Optional)</label>
                            <textarea id="sellerComment" rows="4" style="width: 100%; padding: 10px; border: 1px solid #D1D5DB; border-radius: 8px; font-size: 0.875rem;" placeholder="e.g., Appraisal reflects market value, timeline pressure requires deadline adjustment..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Preview Panel -->
                <div class="counter-offer-preview">
                    <h3 style="font-size: 1rem; font-weight: 600; margin-bottom: 16px;">📋 Changes Summary</h3>
                    <div id="diffPreview" class="diff-preview">
                        <p style="color: #6B7280; font-size: 0.875rem;">Make changes to see the diff...</p>
                    </div>

                    <h3 style="font-size: 1rem; font-weight: 600; margin-bottom: 16px; margin-top: 24px;">📄 Contract Clauses</h3>
                    <div id="contractPreview" class="contract-preview">
                        <p style="color: #6B7280; font-size: 0.875rem;">Contract clauses will appear here...</p>
                    </div>
                </div>
            </div>
            <div class="modal-actions">
                <button class="btn-counter-offer" onclick="submitCounterOffer()">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                    </svg>
                    Send Counter Offer
                </button>
                <button class="btn-close-modal" onclick="closeCounterOfferModal()">Cancel</button>
            </div>
        </div>
    </div>

    <script src="../../js/index.js" defer></script>
    <script>
        // Tab switching functionality
        document.querySelectorAll('.tab-button').forEach(button => {
            button.addEventListener('click', function() {
                const tabName = this.getAttribute('data-tab');
                
                // Remove active class from all tabs and contents
                document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                
                // Add active class to clicked tab and corresponding content
                this.classList.add('active');
                document.getElementById(tabName + '-tab').classList.add('active');
            });
        });

        // Offer Modal Functions
        function showOfferDetails(offer) {
            const modal = document.getElementById('offerModal');
            const modalBody = document.getElementById('modalBody');
            const viewFullDocBtn = document.getElementById('viewFullDocBtn');
            
            // Parse conditions if it's a string
            let conditions = {};
            try {
                conditions = typeof offer.conditions === 'string' ? JSON.parse(offer.conditions) : (offer.conditions || {});
            } catch(e) {
                conditions = {};
            }

            // Parse financing if it's a string
            let financing = {};
            try {
                financing = typeof offer.financing === 'string' ? JSON.parse(offer.financing) : (offer.financing || {});
            } catch(e) {
                financing = {};
            }

            // Get image path
            let imagePath = '/img/placeholder-property.jpg';
            if (offer.main_image) {
                if (offer.main_image.startsWith('http')) {
                    imagePath = offer.main_image;
                } else if (offer.main_image.startsWith('seller_panel/')) {
                    imagePath = '/' + offer.main_image;
                } else if (offer.main_image.startsWith('listing/file_upload/')) {
                    imagePath = '/seller_panel/' + offer.main_image;
                } else {
                    imagePath = '/' + offer.main_image.replace(/^\.\//, '');
                }
            }

            // Build modal content
            let html = `
                <div class="modal-property-info">
                    <img src="${imagePath}" alt="Property" class="modal-property-image" onerror="this.src='/img/placeholder-property.jpg'">
                    <div class="modal-property-details">
                        <h3>${offer.property_title || 'Property'}</h3>
                        <div class="address">${offer.property_address || ''}</div>
                        ${getStatusBadgeHTML(offer.offer_status || 'pending')}
                    </div>
                </div>

                <div class="modal-financial-grid">
                    <div class="modal-financial-item highlight">
                        <div class="label">Offer Price</div>
                        <div class="value">C$${Number(offer.offer_amount || 0).toLocaleString()}</div>
                    </div>
                    <div class="modal-financial-item">
                        <div class="label">Deposit</div>
                        <div class="value">C$${Number(offer.deposit || offer.deposit_amount || 0).toLocaleString()}</div>
                    </div>
                    <div class="modal-financial-item">
                        <div class="label">Listing Price</div>
                        <div class="value">C$${Number(offer.listing_price || 0).toLocaleString()}</div>
                    </div>
                </div>

                <div class="modal-parties">
                    <div class="modal-party-card">
                        <div class="role">Buyer</div>
                        <div class="name">${offer.buyer_name || 'Unknown'}</div>
                        ${offer.buyer_email ? `<div class="info">${offer.buyer_email}</div>` : ''}
                    </div>
                    <div class="modal-party-card seller">
                        <div class="role">Seller</div>
                        <div class="name">${offer.seller_name || 'Unknown'}</div>
                        ${offer.seller_email ? `<div class="info">${offer.seller_email}</div>` : ''}
                    </div>
                </div>
            `;

            // Add dates section
            html += `
                <div class="modal-section">
                    <h4>📅 Important Dates</h4>
                    <div class="modal-info-grid">
                        <div class="modal-info-item">
                            <span class="label">Created:</span>
                            <span class="value">${formatDate(offer.created_at)}</span>
                        </div>
                        ${offer.expires_at ? `
                        <div class="modal-info-item">
                            <span class="label">Expires:</span>
                            <span class="value">${formatDate(offer.expires_at)}</span>
                        </div>` : ''}
                        ${offer.closing_date ? `
                        <div class="modal-info-item">
                            <span class="label">Closing Date:</span>
                            <span class="value">${formatDate(offer.closing_date)}</span>
                        </div>` : ''}
                        ${offer.possession_date ? `
                        <div class="modal-info-item">
                            <span class="label">Possession:</span>
                            <span class="value">${offer.possession_date}</span>
                        </div>` : ''}
                    </div>
                </div>
            `;

            // Add conditions if any
            const activeConditions = Object.keys(conditions).filter(key => conditions[key]);
            if (activeConditions.length > 0) {
                html += `
                    <div class="modal-section">
                        <h4>✓ Conditions</h4>
                        <div class="modal-conditions">
                `;
                
                if (conditions.inspection) {
                    html += `<div class="modal-condition-badge">🏠 Home Inspection (${conditions.inspectionDays || 5} days)</div>`;
                }
                if (conditions.financing) {
                    html += `<div class="modal-condition-badge">💰 Financing Approval (${conditions.financingDays || 7} days)</div>`;
                }
                if (conditions.condo) {
                    html += `<div class="modal-condition-badge">🏢 Condo Review (${conditions.condoDays || 5} days)</div>`;
                }
                if (conditions.appraisal) {
                    html += `<div class="modal-condition-badge">📊 Property Appraisal</div>`;
                }
                if (conditions.title) {
                    html += `<div class="modal-condition-badge">📜 Clear Title</div>`;
                }
                if (conditions.sellerDisclosure) {
                    html += `<div class="modal-condition-badge">📋 Seller Disclosure</div>`;
                }
                if (conditions.propertyReport) {
                    html += `<div class="modal-condition-badge">🗺️ Property Report</div>`;
                }
                
                html += `
                        </div>
                    </div>
                `;
            }

            // Add financing details if any
            if (Object.keys(financing).length > 0) {
                html += `
                    <div class="modal-section">
                        <h4>💳 Financing Details</h4>
                        <div class="modal-info-grid">
                            ${financing.amount ? `
                            <div class="modal-info-item">
                                <span class="label">Loan Amount:</span>
                                <span class="value">C$${Number(financing.amount).toLocaleString()}</span>
                            </div>` : ''}
                            ${financing.term ? `
                            <div class="modal-info-item">
                                <span class="label">Term:</span>
                                <span class="value">${financing.term} months</span>
                            </div>` : ''}
                            ${financing.amortization ? `
                            <div class="modal-info-item">
                                <span class="label">Amortization:</span>
                                <span class="value">${financing.amortization} years</span>
                            </div>` : ''}
                            ${financing.maxRate ? `
                            <div class="modal-info-item">
                                <span class="label">Max Rate:</span>
                                <span class="value">${financing.maxRate}%</span>
                            </div>` : ''}
                        </div>
                    </div>
                `;
            }

            // Add additional details
            if (offer.chattels || offer.repairs) {
                html += `<div class="modal-section"><h4>📝 Additional Details</h4>`;
                
                if (offer.chattels) {
                    html += `
                        <div style="margin-bottom: 16px;">
                            <strong>Included Items:</strong>
                            <div style="margin-top: 8px; padding: 12px; background: #F9FAFB; border-radius: 8px;">
                                ${offer.chattels.replace(/\n/g, '<br>')}
                            </div>
                        </div>
                    `;
                }
                
                if (offer.repairs) {
                    html += `
                        <div>
                            <strong>Requested Repairs:</strong>
                            <div style="margin-top: 8px; padding: 12px; background: #FEF3C7; border-radius: 8px; border-left: 3px solid #F59E0B;">
                                ${offer.repairs.replace(/\n/g, '<br>')}
                            </div>
                        </div>
                    `;
                }
                
                html += `</div>`;
            }

            modalBody.innerHTML = html;
            
            // Set up full document button
            viewFullDocBtn.onclick = function() {
                window.location.href = `offer_file.php?offer_id=${offer.offer_id}`;
            };
            
            // Add withdraw button if user is the buyer and offer is pending or submitted
            const currentUserId = <?= $user_id ?>;
            const modalActionsDiv = document.querySelector('.modal-actions');
            
            // Remove any existing action buttons first
            const existingWithdrawBtn = document.getElementById('withdrawOfferBtn');
            if (existingWithdrawBtn) {
                existingWithdrawBtn.remove();
            }
            const existingAcceptBtn = document.getElementById('acceptOfferBtn');
            if (existingAcceptBtn) {
                existingAcceptBtn.remove();
            }
            const existingDeclineBtn = document.getElementById('declineOfferBtn');
            if (existingDeclineBtn) {
                existingDeclineBtn.remove();
            }
            const existingCounterBtn = document.getElementById('counterOfferBtn');
            if (existingCounterBtn) {
                existingCounterBtn.remove();
            }
            
            // Get buyer_id, seller_id and status from offer object
            const offerId = offer.offer_id || offer.id;
            const buyerId = parseInt(offer.buyer_id);
            const sellerId = parseInt(offer.seller_id);
            const offerStatus = offer.offer_status || offer.status;
            
            // Debug log
            console.log('Current User ID:', currentUserId);
            console.log('Buyer ID:', buyerId);
            console.log('Seller ID:', sellerId);
            console.log('Offer Status:', offerStatus);
            
            // Check if user is seller and offer can be responded to
            if (sellerId === currentUserId && 
                (offerStatus === 'pending' || offerStatus === 'submitted')) {
                
                // Create Accept button
                const acceptBtn = document.createElement('button');
                acceptBtn.id = 'acceptOfferBtn';
                acceptBtn.className = 'btn-accept-offer';
                acceptBtn.innerHTML = `
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 6L9 17l-5-5"/>
                    </svg>
                    Accept
                `;
                acceptBtn.onclick = function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    acceptOffer(offerId);
                };
                
                // Create Decline button
                const declineBtn = document.createElement('button');
                declineBtn.id = 'declineOfferBtn';
                declineBtn.className = 'btn-decline-offer';
                declineBtn.innerHTML = `
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="15" y1="9" x2="9" y2="15"/>
                        <line x1="9" y1="9" x2="15" y2="15"/>
                    </svg>
                    Decline
                `;
                declineBtn.onclick = function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    declineOffer(offerId);
                };
                
                // Create Counter Offer button
                const counterBtn = document.createElement('button');
                counterBtn.id = 'counterOfferBtn';
                counterBtn.className = 'btn-counter-offer';
                counterBtn.innerHTML = `
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                    </svg>
                    Counter Offer
                `;
                counterBtn.onclick = function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    counterOffer(offerId, offer);
                };
                
                // Insert buttons after the View Full Document button, before the close button
                const viewFullDocBtn = modalActionsDiv.querySelector('.btn-full-document');
                const closeBtn = modalActionsDiv.querySelector('.btn-close-modal');
                
                if (closeBtn) {
                    // Insert in order: Counter Offer, Decline, Accept (before Close button)
                    modalActionsDiv.insertBefore(counterBtn, closeBtn);
                    modalActionsDiv.insertBefore(declineBtn, closeBtn);
                    modalActionsDiv.insertBefore(acceptBtn, closeBtn);
                } else {
                    // If no close button, append after View Full Document button
                    if (viewFullDocBtn) {
                        viewFullDocBtn.insertAdjacentElement('afterend', counterBtn);
                        counterBtn.insertAdjacentElement('afterend', declineBtn);
                        declineBtn.insertAdjacentElement('afterend', acceptBtn);
                    } else {
                        modalActionsDiv.appendChild(counterBtn);
                        modalActionsDiv.appendChild(declineBtn);
                        modalActionsDiv.appendChild(acceptBtn);
                    }
                }
            }
            
            // Check if user is buyer and offer can be withdrawn
            if (buyerId === currentUserId && 
                (offerStatus === 'pending' || offerStatus === 'submitted')) {
                
                const withdrawBtn = document.createElement('button');
                withdrawBtn.id = 'withdrawOfferBtn';
                withdrawBtn.className = 'btn-withdraw-offer';
                withdrawBtn.innerHTML = `
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="15" y1="9" x2="9" y2="15"/>
                        <line x1="9" y1="9" x2="15" y2="15"/>
                    </svg>
                    Withdraw Offer
                `;
                withdrawBtn.onclick = function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    withdrawOffer(offerId);
                };
                
                // Insert before the close button
                const closeBtn = modalActionsDiv.querySelector('.btn-close-modal');
                if (closeBtn) {
                    modalActionsDiv.insertBefore(withdrawBtn, closeBtn);
                } else {
                    modalActionsDiv.appendChild(withdrawBtn);
                }
            }
            
            // Show modal
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeOfferModal() {
            const modal = document.getElementById('offerModal');
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }

        async function withdrawOffer(offerId) {
            if (!confirm('Are you sure you want to withdraw this offer?\n\nThe seller will be notified and this action cannot be undone.')) {
                return;
            }

            try {
                const response = await fetch('offers_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'withdraw',
                        offer_id: offerId
                    })
                });

                const data = await response.json();
                
                console.log('Withdraw response:', data);

                if (data.success) {
                    alert('Your offer has been successfully withdrawn.');
                    closeOfferModal();
                    // Force reload page to update offer list (bypass cache)
                    window.location.href = window.location.href.split('?')[0] + '?t=' + new Date().getTime();
                } else {
                    alert('Failed to withdraw offer: ' + (data.error || 'An unknown error occurred.'));
                }
            } catch (error) {
                console.error('Error withdrawing offer:', error);
                alert('An error occurred while withdrawing the offer. Please try again.');
            }
        }

        async function acceptOffer(offerId) {
            if (!confirm('Are you sure you want to accept this offer?\n\nYou will need to provide your signature to complete the acceptance.')) {
                return;
            }

            // Open signature modal
            openSignatureModal(offerId);
        }

        async function declineOffer(offerId) {
            const message = prompt('Please provide a reason for declining this offer (optional):');
            
            if (message === null) {
                return; // User cancelled
            }

            if (!confirm('Are you sure you want to decline this offer?\n\nThis action cannot be undone.')) {
                return;
            }

            try {
                const response = await fetch('seller_action_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'decline',
                        offer_id: offerId,
                        message: message || ''
                    })
                });

                const data = await response.json();
                
                console.log('Decline response:', data);

                if (data.success) {
                    alert('Offer declined successfully.');
                    closeOfferModal();
                    // Force reload page to update offer list (bypass cache)
                    window.location.href = window.location.href.split('?')[0] + '?t=' + new Date().getTime();
                } else {
                    alert('Failed to decline offer: ' + (data.message || 'An unknown error occurred.'));
                }
            } catch (error) {
                console.error('Error declining offer:', error);
                alert('An error occurred while declining the offer. Please try again.');
            }
        }

        let currentOfferData = null;

        function openCounterOfferModal(offerId, offer) {
            currentOfferData = {
                offerId: offerId,
                originalOffer: offer
            };

            // Parse financing data
            let financing = {};
            try {
                financing = typeof offer.financing === 'string' ? JSON.parse(offer.financing) : (offer.financing || {});
            } catch(e) {
                financing = {};
            }

            // Set initial values
            const financingToggle = document.getElementById('financingToggle');
            const financingSection = document.getElementById('financingSection');
            
            // Check if financing condition exists
            const hasFinancing = financing.amount || financing.percentage || financing.term || financing.deadline;
            financingToggle.checked = hasFinancing;
            financingSection.style.display = hasFinancing ? 'block' : 'none';

            // Set deadline
            if (financing.deadline) {
                document.getElementById('conditionDeadline').value = financing.deadline;
            } else {
                // Default: 7 business days from now
                const deadline = new Date();
                deadline.setDate(deadline.getDate() + 7);
                document.getElementById('conditionDeadline').value = deadline.toISOString().split('T')[0];
            }

            // Set max financing %
            const maxFinancing = financing.maxPercentage || 100;
            document.getElementById('maxFinancingSlider').value = maxFinancing;
            document.getElementById('maxFinancingValue').textContent = maxFinancing + '%';
            document.getElementById('minDownPayment').textContent = (100 - maxFinancing) + '%';

            // Set pre-approval and appraisal checkboxes
            document.getElementById('requirePreApproval').checked = financing.requirePreApproval || false;
            document.getElementById('appraisalClause').checked = financing.appraisalClause || false;

            // Set deposit
            if (offer.deposit_amount || offer.deposit_amount_1) {
                document.getElementById('depositAmount').value = offer.deposit_amount || offer.deposit_amount_1;
            }
            if (offer.deposit_date_1) {
                document.getElementById('depositDueDate').value = offer.deposit_date_1;
            }

            // Clear seller comment
            document.getElementById('sellerComment').value = '';

            // Remove existing listeners to prevent duplicates
            const financingToggleClone = financingToggle.cloneNode(true);
            financingToggle.parentNode.replaceChild(financingToggleClone, financingToggle);
            
            const sliderClone = document.getElementById('maxFinancingSlider').cloneNode(true);
            const sliderParent = document.getElementById('maxFinancingSlider').parentNode;
            sliderParent.replaceChild(sliderClone, document.getElementById('maxFinancingSlider'));

            // Add event listeners
            financingToggleClone.addEventListener('change', function() {
                financingSection.style.display = this.checked ? 'block' : 'none';
                updatePreview();
            });

            sliderClone.addEventListener('input', function() {
                const value = this.value;
                document.getElementById('maxFinancingValue').textContent = value + '%';
                document.getElementById('minDownPayment').textContent = (100 - value) + '%';
                updatePreview();
            });

            // Add listeners to all inputs
            ['conditionDeadline', 'requirePreApproval', 'appraisalClause', 'depositAmount', 'depositDueDate', 'depositNonRefundable', 'sellerComment'].forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    // Remove existing listeners
                    const elClone = el.cloneNode(true);
                    el.parentNode.replaceChild(elClone, el);
                    
                    // Add new listeners
                    elClone.addEventListener('change', updatePreview);
                    if (elClone.tagName === 'INPUT' || elClone.tagName === 'TEXTAREA') {
                        elClone.addEventListener('input', updatePreview);
                    }
                }
            });

            updatePreview();
            document.getElementById('counterOfferModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeCounterOfferModal() {
            document.getElementById('counterOfferModal').classList.remove('active');
            document.body.style.overflow = '';
            currentOfferData = null;
        }

        function adjustDate(days) {
            const dateInput = document.getElementById('conditionDeadline');
            if (!dateInput.value) {
                dateInput.value = new Date().toISOString().split('T')[0];
            }
            const date = new Date(dateInput.value);
            date.setDate(date.getDate() + days);
            dateInput.value = date.toISOString().split('T')[0];
            updatePreview();
        }

        function updatePreview() {
            if (!currentOfferData) return;

            const diffPreview = document.getElementById('diffPreview');
            const contractPreview = document.getElementById('contractPreview');
            const offer = currentOfferData.originalOffer;

            let diffHTML = '';
            let contractHTML = '';

            // Financing Condition Changes
            const financingToggle = document.getElementById('financingToggle');
            const hasFinancing = financingToggle.checked;

            if (!hasFinancing) {
                diffHTML += '<div class="diff-item removed"><div class="diff-label">Financing Condition</div><div class="diff-old">Removed - Unconditional offer</div></div>';
                contractHTML += '<div class="contract-clause"><strong>Financing Condition:</strong> This offer is unconditional - no financing condition applies.</div>';
            } else {
                // Deadline
                const deadline = document.getElementById('conditionDeadline').value;
                if (deadline) {
                    const deadlineDate = new Date(deadline);
                    const formattedDate = deadlineDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
                    
                    let financingDeadline = '';
                    try {
                        const fin = typeof offer.financing === 'string' ? JSON.parse(offer.financing) : (offer.financing || {});
                        financingDeadline = fin.deadline || '';
                    } catch(e) {}

                    if (financingDeadline !== deadline) {
                        diffHTML += `<div class="diff-item modified"><div class="diff-label">Condition Deadline</div><div class="diff-old">${financingDeadline || 'Not set'}</div><div class="diff-new">${formattedDate}</div></div>`;
                    }
                    
                    contractHTML += `<div class="contract-clause"><strong>Financing Approval Deadline:</strong> This offer is conditional upon the Buyer obtaining satisfactory mortgage approval on or before ${formattedDate}.</div>`;
                }

                // Max Financing %
                const maxFinancing = document.getElementById('maxFinancingSlider').value;
                const minDownPayment = 100 - maxFinancing;
                
                try {
                    const fin = typeof offer.financing === 'string' ? JSON.parse(offer.financing) : (offer.financing || {});
                    const oldMaxFinancing = fin.maxPercentage || 100;
                    if (oldMaxFinancing != maxFinancing) {
                        diffHTML += `<div class="diff-item modified"><div class="diff-label">Maximum Financing</div><div class="diff-old">${oldMaxFinancing}%</div><div class="diff-new">${maxFinancing}% (Minimum ${minDownPayment}% down payment)</div></div>`;
                    }
                } catch(e) {}

                contractHTML += `<div class="contract-clause"><strong>Maximum Financing:</strong> Maximum financing shall not exceed ${maxFinancing}% of the Purchase Price (minimum ${minDownPayment}% down payment).</div>`;

                // Pre-approval
                if (document.getElementById('requirePreApproval').checked) {
                    diffHTML += '<div class="diff-item added"><div class="diff-label">Pre-approval Requirement</div><div class="diff-new">Required within 48 hours</div></div>';
                    contractHTML += '<div class="contract-clause"><strong>Pre-approval Letter:</strong> The Buyer shall provide a written mortgage pre-approval from a recognized lender within 48 hours of acceptance.</div>';
                }

                // Appraisal Clause
                if (document.getElementById('appraisalClause').checked) {
                    diffHTML += '<div class="diff-item added"><div class="diff-label">Appraisal Clause</div><div class="diff-new">No price reduction if appraisal is lower</div></div>';
                    contractHTML += '<div class="contract-clause"><strong>Appraisal:</strong> No purchase price reduction shall be required in the event the lender\'s appraisal is less than the Purchase Price; the Buyer shall be responsible to satisfy any shortfall.</div>';
                }
            }

            // Deposit Changes
            const depositAmount = document.getElementById('depositAmount').value;
            const depositDueDate = document.getElementById('depositDueDate').value;
            const depositNonRefundable = document.getElementById('depositNonRefundable').checked;

            if (depositAmount) {
                const oldDeposit = offer.deposit_amount || offer.deposit_amount_1 || 0;
                if (oldDeposit != depositAmount) {
                    diffHTML += `<div class="diff-item modified"><div class="diff-label">Deposit Amount</div><div class="diff-old">C$${Number(oldDeposit).toLocaleString()}</div><div class="diff-new">C$${Number(depositAmount).toLocaleString()}</div></div>`;
                }
            }

            if (depositDueDate) {
                const depositDate = new Date(depositDueDate);
                const formattedDepositDate = depositDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
                contractHTML += `<div class="contract-clause"><strong>Deposit:</strong> Deposit of C$${Number(depositAmount || 0).toLocaleString()} to be delivered to the trust account within ${formattedDepositDate}${depositNonRefundable ? '; deposit shall become non-refundable upon condition removal' : ''}.</div>`;
            }

            // Seller Comment
            const comment = document.getElementById('sellerComment').value;
            if (comment) {
                diffHTML += `<div class="diff-item added"><div class="diff-label">Seller Note</div><div class="diff-new">${comment}</div></div>`;
            }

            if (!diffHTML) {
                diffHTML = '<p style="color: #6B7280; font-size: 0.875rem;">No changes made yet...</p>';
            }

            if (!contractHTML) {
                contractHTML = '<p style="color: #6B7280; font-size: 0.875rem;">Contract clauses will appear here...</p>';
            }

            diffPreview.innerHTML = diffHTML;
            contractPreview.innerHTML = contractHTML;
        }

        async function submitCounterOffer() {
            if (!currentOfferData) return;

            const financingToggle = document.getElementById('financingToggle');
            const hasFinancing = financingToggle.checked;

            // Collect counter offer data
            const counterOfferData = {
                offer_id: currentOfferData.offerId,
                financing_condition: hasFinancing,
                condition_deadline: hasFinancing ? document.getElementById('conditionDeadline').value : null,
                max_financing_percentage: hasFinancing ? parseInt(document.getElementById('maxFinancingSlider').value) : null,
                require_pre_approval: hasFinancing ? document.getElementById('requirePreApproval').checked : false,
                appraisal_clause: hasFinancing ? document.getElementById('appraisalClause').checked : false,
                deposit_amount: document.getElementById('depositAmount').value || null,
                deposit_due_date: document.getElementById('depositDueDate').value || null,
                deposit_non_refundable: document.getElementById('depositNonRefundable').checked,
                seller_comment: document.getElementById('sellerComment').value || ''
            };

            // Validation
            if (hasFinancing && !counterOfferData.condition_deadline) {
                alert('Please set a condition deadline when financing condition is enabled.');
                return;
            }

            try {
                const response = await fetch('counter_offer_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(counterOfferData)
                });

                const data = await response.json();
                
                console.log('Counter offer response:', data);

                if (data.success) {
                    alert('Counter offer sent successfully!');
                    closeCounterOfferModal();
                    closeOfferModal();
                    // Force reload page to update offer list (bypass cache)
                    window.location.href = window.location.href.split('?')[0] + '?t=' + new Date().getTime();
                } else {
                    alert('Failed to send counter offer: ' + (data.message || 'An unknown error occurred.'));
                }
            } catch (error) {
                console.error('Error sending counter offer:', error);
                alert('An error occurred while sending the counter offer. Please try again.');
            }
        }

        async function counterOffer(offerId, offer) {
            // Close the offer detail modal first
            closeOfferModal();
            
            // Use the offer object passed from showOfferDetails
            if (offer && offer.offer_id) {
                openCounterOfferModal(offerId, offer);
            } else {
                // Fallback: fetch full offer data if not available
                try {
                    const response = await fetch(`get_offer_details_api.php?offer_id=${offerId}`);
                    const data = await response.json();
                    
                    if (data.success && data.offer) {
                        openCounterOfferModal(offerId, data.offer);
                    } else {
                        alert('Failed to load offer details. Please try again.');
                    }
                } catch (error) {
                    console.error('Error loading offer details:', error);
                    alert('An error occurred while loading offer details.');
                }
            }
        }

        function getStatusBadgeHTML(status) {
            const badges = {
                'pending': '<span class="status-badge status-pending">Pending</span>',
                'submitted': '<span class="status-badge status-pending">Submitted</span>',
                'accepted': '<span class="status-badge status-accepted">Accepted</span>',
                'rejected': '<span class="status-badge status-rejected">Rejected</span>',
                'countered': '<span class="status-badge status-countered">Countered</span>'
            };
            return badges[status] || `<span class="status-badge">${status}</span>`;
        }

        function formatDate(dateString) {
            if (!dateString) return '';
            const date = new Date(dateString);
            return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
        }

        // Close modal when clicking outside
        document.getElementById('offerModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeOfferModal();
            }
        });

        // Close modal with ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeOfferModal();
            }
        });
    </script>

    <!-- Signature Modal -->
    <div id="signatureModal" class="modal">
        <div class="signature-modal-content">
            <div class="signature-modal-header">
                <h2>Sign to Accept Offer</h2>
                <p>Please sign below to accept this offer. You can use your mouse or touch screen.</p>
            </div>
            
            <div class="signature-area">
                <label>Your Signature *</label>
                <canvas id="sellerSignatureCanvas"></canvas>
                <div class="signature-actions">
                    <button type="button" class="btn-clear-signature" onclick="clearSellerSignature()">Clear Signature</button>
                </div>
            </div>
            
            <div class="signature-modal-footer">
                <button type="button" class="btn-cancel-signature" onclick="closeSignatureModal()">Cancel</button>
                <button type="button" class="btn-submit-signature" id="submitSignatureBtn" onclick="submitSignature()">Accept Offer</button>
            </div>
        </div>
    </div>

    <script>
        let currentOfferIdForSignature = null;
        let sellerSignaturePad = null;

        // Initialize seller signature pad
        function initializeSellerSignaturePad() {
            const canvas = document.getElementById('sellerSignatureCanvas');
            if (!canvas) {
                console.warn('Seller signature canvas not found');
                return;
            }

            const ctx = canvas.getContext('2d');
            let isDrawing = false;
            let lastX = 0;
            let lastY = 0;

            // Set canvas size (reset on each initialization)
            const rect = canvas.getBoundingClientRect();
            canvas.width = rect.width * 2; // For retina displays
            canvas.height = 200 * 2;
            canvas.style.width = rect.width + 'px';
            canvas.style.height = '200px';

            // Set drawing context
            ctx.scale(2, 2); // Scale for retina
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, canvas.width / 2, canvas.height / 2);
            ctx.strokeStyle = '#0F172A';
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';

            // Mouse events
            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseout', stopDrawing);
            canvas.addEventListener('mouseleave', stopDrawing);

            // Touch events (mobile)
            canvas.addEventListener('touchstart', function(e) {
                e.preventDefault();
                const touch = e.touches[0];
                const rect = canvas.getBoundingClientRect();
                const mouseEvent = new MouseEvent('mousedown', {
                    clientX: touch.clientX,
                    clientY: touch.clientY
                });
                canvas.dispatchEvent(mouseEvent);
            }, { passive: false });

            canvas.addEventListener('touchmove', function(e) {
                e.preventDefault();
                const touch = e.touches[0];
                const mouseEvent = new MouseEvent('mousemove', {
                    clientX: touch.clientX,
                    clientY: touch.clientY
                });
                canvas.dispatchEvent(mouseEvent);
            }, { passive: false });

            canvas.addEventListener('touchend', function(e) {
                e.preventDefault();
                const mouseEvent = new MouseEvent('mouseup', {});
                canvas.dispatchEvent(mouseEvent);
            }, { passive: false });

            function startDrawing(e) {
                isDrawing = true;
                const rect = canvas.getBoundingClientRect();
                const scaleX = (canvas.width / 2) / rect.width;
                const scaleY = (canvas.height / 2) / rect.height;
                lastX = (e.clientX - rect.left) * scaleX;
                lastY = (e.clientY - rect.top) * scaleY;
                
                // Draw a dot on click
                ctx.beginPath();
                ctx.arc(lastX, lastY, ctx.lineWidth / 2, 0, Math.PI * 2);
                ctx.fill();
            }

            function draw(e) {
                if (!isDrawing) return;

                const rect = canvas.getBoundingClientRect();
                const scaleX = (canvas.width / 2) / rect.width;
                const scaleY = (canvas.height / 2) / rect.height;
                const currentX = (e.clientX - rect.left) * scaleX;
                const currentY = (e.clientY - rect.top) * scaleY;

                ctx.beginPath();
                ctx.moveTo(lastX, lastY);
                ctx.lineTo(currentX, currentY);
                ctx.stroke();

                lastX = currentX;
                lastY = currentY;
            }

            function stopDrawing() {
                if (isDrawing) {
                    isDrawing = false;
                    updateSubmitButton();
                }
            }

            sellerSignaturePad = { canvas, ctx };
        }

        function clearSellerSignature() {
            const canvas = document.getElementById('sellerSignatureCanvas');
            if (!canvas) return;

            const ctx = canvas.getContext('2d');
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, canvas.width / 2, canvas.height / 2);
            ctx.strokeStyle = '#0F172A';
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            
            updateSubmitButton();
        }

        function updateSubmitButton() {
            const canvas = document.getElementById('sellerSignatureCanvas');
            const submitBtn = document.getElementById('submitSignatureBtn');
            
            if (!canvas || !submitBtn) return;

            // Check if canvas has any drawing (not just white background)
            const ctx = canvas.getContext('2d');
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const data = imageData.data;
            let hasDrawing = false;

            // Check if there are any non-white pixels
            for (let i = 0; i < data.length; i += 4) {
                const r = data[i];
                const g = data[i + 1];
                const b = data[i + 2];
                // If pixel is not white (or very close to white)
                if (r < 250 || g < 250 || b < 250) {
                    hasDrawing = true;
                    break;
                }
            }

            submitBtn.disabled = !hasDrawing;
        }

        function openSignatureModal(offerId) {
            currentOfferIdForSignature = offerId;
            const modal = document.getElementById('signatureModal');
            const submitBtn = document.getElementById('submitSignatureBtn');
            
            if (modal) {
                modal.classList.add('active');
                // Disable submit button initially
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Accept Offer';
                }
                // Initialize signature pad when modal opens
                setTimeout(() => {
                    initializeSellerSignaturePad();
                }, 100);
            }
        }

        function closeSignatureModal() {
            const modal = document.getElementById('signatureModal');
            if (modal) {
                modal.classList.remove('active');
                clearSellerSignature();
                currentOfferIdForSignature = null;
            }
        }

        async function submitSignature() {
            if (!currentOfferIdForSignature) {
                alert('Error: Offer ID not found');
                return;
            }

            const canvas = document.getElementById('sellerSignatureCanvas');
            if (!canvas) {
                alert('Error: Signature canvas not found');
                return;
            }

            // Check if signature exists
            const ctx = canvas.getContext('2d');
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const data = imageData.data;
            let hasDrawing = false;

            for (let i = 0; i < data.length; i += 4) {
                const r = data[i];
                const g = data[i + 1];
                const b = data[i + 2];
                if (r < 250 || g < 250 || b < 250) {
                    hasDrawing = true;
                    break;
                }
            }

            if (!hasDrawing) {
                alert('Please provide your signature before accepting the offer.');
                return;
            }

            try {
                // Get signature as base64
                const signatureData = canvas.toDataURL('image/png');

                // Disable submit button
                const submitBtn = document.getElementById('submitSignatureBtn');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Accepting...';
                }

                const response = await fetch('seller_action_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'accept',
                        offer_id: currentOfferIdForSignature,
                        signature: signatureData
                    })
                });

                const data = await response.json();
                
                console.log('Accept response:', data);

                if (data.success) {
                    alert('Offer accepted successfully!');
                    closeSignatureModal();
                    closeOfferModal();
                    // Force reload page to update offer list
                    window.location.href = window.location.href.split('?')[0] + '?t=' + new Date().getTime();
                } else {
                    alert('Failed to accept offer: ' + (data.message || 'An unknown error occurred.'));
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Accept Offer';
                    }
                }
            } catch (error) {
                console.error('Error accepting offer:', error);
                alert('An error occurred while accepting the offer. Please try again.');
                const submitBtn = document.getElementById('submitSignatureBtn');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Accept Offer';
                }
            }
        }

        // Close modal when clicking outside
        document.getElementById('signatureModal')?.addEventListener('click', function(e) {
            if (e.target.id === 'signatureModal') {
                closeSignatureModal();
            }
        });

        // Close signature modal with ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const signatureModal = document.getElementById('signatureModal');
                if (signatureModal && signatureModal.classList.contains('active')) {
                    closeSignatureModal();
                }
            }
        });
    </script>
</body>
</html>

