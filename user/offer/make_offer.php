<?php
/**
 * Make an Offer Page - RESIDENTIAL PURCHASE CONTRACT
 * Comprehensive 7-step offer system for Alberta Residential Purchase Contract
 */

require_once '../../session/session_helper.php';
require_once '../../config/env_loader.php';

// Get user info
$user_info = getSafeUserInfo();
$username = $user_info['username'];
$user_type = $user_info['user_type'];
$user_id = $user_info['user_id'];

// Check if user is logged in
if (!$user_id) {
    header('Location: ../login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Get post_id
$post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;

if ($post_id <= 0) {
    header('Location: ../view_lists.php');
    exit;
}

// Get post details
try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT p.*, u.user_name as seller_name, u.user_id as seller_id, u.email as seller_email
        FROM post p
        JOIN user u ON p.user_id = u.user_id
        WHERE p.post_id = ?
    ");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();
    
    if (!$post) {
        header('Location: ../view_lists.php');
        exit;
    }
    
    // Check if user is the owner (can't make offer on own property)
    if ($post['seller_id'] == $user_id) {
        header('Location: ../post.php?post_id=' . $post_id);
        exit;
    }
    
    // Check for existing offers - First check for fully submitted offers
    // This includes: submitted, accepted, rejected, countered, withdrawn, and pending with signature
    $stmt_check_submitted = $pdo->prepare("
        SELECT offer_id, offer_status, buyer_signature
        FROM offers 
        WHERE post_id = ? AND buyer_id = ? 
        AND (
            offer_status IN ('submitted', 'accepted', 'rejected', 'countered', 'withdrawn')
            OR (offer_status = 'pending' AND buyer_signature IS NOT NULL)
        )
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt_check_submitted->execute([$post_id, $user_id]);
    $submitted_offer = $stmt_check_submitted->fetch();
    
    // If there's a fully submitted offer, prepare JavaScript alert and redirect
    $block_access = false;
    $block_message = '';
    if ($submitted_offer) {
        $status_map = [
            'submitted' => 'submitted',
            'accepted' => 'accepted',
            'rejected' => 'rejected',
            'countered' => 'countered',
            'withdrawn' => 'withdrawn',
            'pending' => 'pending'
        ];
        $status_text = $status_map[$submitted_offer['offer_status']] ?? 'processed';
        $block_access = true;
        $block_message = "You have already submitted an offer for this property. The offer status is: " . ucfirst($status_text) . ".";
    }
    
    // Check for existing draft offer
    $stmt_check_draft = $pdo->prepare("
        SELECT offer_id, offer_status, form_step_completed, form_data_json, buyer_lawyer_id, condition_financing_lender
        FROM offers 
        WHERE post_id = ? AND buyer_id = ? 
        AND offer_status = 'draft'
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt_check_draft->execute([$post_id, $user_id]);
    $existing_offer = $stmt_check_draft->fetch();
    
    $draft_data = [];
    $offer_id = null;
    
    if ($existing_offer) {
        $offer_id = $existing_offer['offer_id'];
        if ($existing_offer['form_data_json']) {
            $draft_data = json_decode($existing_offer['form_data_json'], true) ?: [];
        }
        // buyer_lawyer_id가 DB에 있으면 draft_data에 추가
        if (isset($existing_offer['buyer_lawyer_id']) && $existing_offer['buyer_lawyer_id']) {
            $draft_data['buyer_lawyer_id'] = $existing_offer['buyer_lawyer_id'];
        }
        // condition_financing_lender가 DB에 있으면 draft_data에 추가
        if (isset($existing_offer['condition_financing_lender']) && !empty($existing_offer['condition_financing_lender'])) {
            $draft_data['condition_financing_lender'] = $existing_offer['condition_financing_lender'];
        }
    }
    
    // Get active lawyers for dropdown
    $lawyers = [];
    try {
        $stmt = $pdo->prepare("SELECT lawyer_id, full_name, law_firm_name, email, province, trust_account_name, trust_bank_name, trust_account_number FROM lawyer WHERE status = 'active' ORDER BY full_name ASC");
        $stmt->execute();
        $lawyers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Lawyer list error: " . $e->getMessage());
    }
    
    // Auto-set dower_rights_apply based on seller's marital status
    // If seller is married → dower rights apply (yes)
    // If seller is single or divorced → dower rights don't apply (no)
    $seller_marital_status = $post['marital_status'] ?? '';
    $dower_rights_locked = false;
    $dower_rights_value = 'no';
    
    if ($seller_marital_status === 'married') {
        $dower_rights_value = 'yes';
        $dower_rights_locked = true;
    } elseif ($seller_marital_status === 'single' || $seller_marital_status === 'divorced') {
        $dower_rights_value = 'no';
        $dower_rights_locked = true;
    }
    
    // If dower_rights_apply is not set in draft_data, use the auto-determined value
    if (!isset($draft_data['dower_rights_apply'])) {
        $draft_data['dower_rights_apply'] = $dower_rights_value;
    }
    
    // Auto-set GST based on seller's builder status
    // If seller is a registered builder → GST = 'no' (GST Separate)
    $seller_is_builder = isset($post['seller_is_builder']) && $post['seller_is_builder'] == 1;
    $gst_locked = false;
    $gst_value = 'yes'; // Default
    
    if ($seller_is_builder) {
        $gst_value = 'no';
        $gst_locked = true;
    }
    
    // If gst_included is not set in draft_data, use the auto-determined value
    if (!isset($draft_data['gst_included'])) {
        $draft_data['gst_included'] = $gst_value;
    }
    
    // Parse tenancy info to check handover type
    $tenancy_info = null;
    $tenancy_handover = null;
    $tenancy_vacant_summary = null;
    $tenancy_lease_data = null;
    $show_tenancy_info = false;
    
    if (!empty($post['tenancy_info'])) {
        $tenancy_info = json_decode($post['tenancy_info'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($tenancy_info)) {
            // Check if property has tenants
            if (isset($tenancy_info['status']) && $tenancy_info['status'] === 'tenant') {
                $tenancy_handover = $tenancy_info['handover'] ?? null;
                $show_tenancy_info = true;
                
                // If vacant_on_closing, get the summary
                if ($tenancy_handover === 'vacant_on_closing') {
                    $tenancy_vacant_summary = $tenancy_info['vacant_summary'] ?? null;
                }
                
                // If assume_on_closing, get the lease data
                if ($tenancy_handover === 'assume_on_closing') {
                    $tenancy_lease_data = $tenancy_info['lease'] ?? null;
                }
            }
        }
    }
    
    // Auto-set buyer marital status based on seller's marital status
    // If seller is divorced → buyer marital status = 'divorced' (locked)
    if ($seller_marital_status === 'divorced') {
        if (!isset($draft_data['buyer_marital_status'])) {
            $draft_data['buyer_marital_status'] = 'divorced';
        }
    }
    
    // Get property type from post
    $property_type = $post['property_type'] ?? '';
    
    // Parse detached_data if exists
    $detached_data_parsed = null;
    if (!empty($post['detached_data'])) {
        $detached_data_raw = $post['detached_data'];
        if (is_string($detached_data_raw)) {
            $detached_data_parsed = json_decode($detached_data_raw, true);
        } else if (is_array($detached_data_raw)) {
            $detached_data_parsed = $detached_data_raw;
        }
    }
    
    // Extract services, exterior, roof, heating from detached_data
    $detached_services = [];
    $detached_service_other = '';
    $exterior_materials = [];
    $exterior_other = '';
    $roof_materials = [];
    $roof_other = '';
    $heating_systems = [];
    $heating_other = '';
    if ($detached_data_parsed && is_array($detached_data_parsed)) {
        $detached_services = $detached_data_parsed['services'] ?? [];
        $detached_service_other = $detached_data_parsed['service_other'] ?? '';
        $exterior_materials = $detached_data_parsed['exterior'] ?? [];
        $exterior_other = $detached_data_parsed['exterior_other'] ?? '';
        $roof_materials = $detached_data_parsed['roof'] ?? [];
        $roof_other = $detached_data_parsed['roof_other'] ?? '';
        $heating_systems = $detached_data_parsed['heating'] ?? [];
        $heating_other = $detached_data_parsed['heating_other'] ?? '';
    }
    
    // Fallback: Parse exterior from post if not in detached_data (for backward compatibility)
    if (empty($exterior_materials) && !empty($post['exterior'])) {
        if (is_string($post['exterior'])) {
            $exterior_decoded = json_decode($post['exterior'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($exterior_decoded)) {
                $exterior_materials = $exterior_decoded;
            } else {
                // Try comma-separated string
                $exterior_materials = array_map('trim', explode(',', $post['exterior']));
            }
        } else if (is_array($post['exterior'])) {
            $exterior_materials = $post['exterior'];
        }
    }
    
    // Fallback: Get exterior_other if not in detached_data
    if (empty($exterior_other) && !empty($post['exterior_other'])) {
        $exterior_other = $post['exterior_other'];
    }
    
    // Fallback: Parse roof from post if not in detached_data (for backward compatibility)
    if (empty($roof_materials) && !empty($post['roof'])) {
        if (is_string($post['roof'])) {
            $roof_decoded = json_decode($post['roof'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($roof_decoded)) {
                $roof_materials = $roof_decoded;
            }
        } else if (is_array($post['roof'])) {
            $roof_materials = $post['roof'];
        }
    }
    if (empty($roof_other) && !empty($post['roof_other'])) {
        $roof_other = $post['roof_other'];
    }
    
    // Fallback: Parse heating from post if not in detached_data (for backward compatibility)
    if (empty($heating_systems) && !empty($post['heating'])) {
        if (is_string($post['heating'])) {
            $heating_decoded = json_decode($post['heating'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($heating_decoded)) {
                $heating_systems = $heating_decoded;
            }
        } else if (is_array($post['heating'])) {
            $heating_systems = $post['heating'];
        }
    }
    if (empty($heating_other) && !empty($post['heating_other'])) {
        $heating_other = $post['heating_other'];
    }
    
    // Parse cooling from detached_data first, then fallback to post
    $cooling_systems = [];
    $cooling_other = '';
    if ($detached_data_parsed && is_array($detached_data_parsed)) {
        $cooling_systems = $detached_data_parsed['cooling'] ?? [];
        $cooling_other = $detached_data_parsed['cooling_other'] ?? '';
    }
    
    // Fallback: Parse cooling from post (can be JSON array)
    if (empty($cooling_systems) && !empty($post['cooling'])) {
        if (is_string($post['cooling'])) {
            $cooling_decoded = json_decode($post['cooling'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($cooling_decoded)) {
                $cooling_systems = $cooling_decoded;
            }
        } else if (is_array($post['cooling'])) {
            $cooling_systems = $post['cooling'];
        }
    }
    if (empty($cooling_other) && !empty($post['cooling_other'])) {
        $cooling_other = $post['cooling_other'];
    }
    
    // Get basement_type and parking_type
    $basement_type = $post['basement_type'] ?? '';
    $parking_type = $post['parking_type'] ?? '';
    
    // Basement type labels
    $basement_labels = [
        'none' => 'None',
        'unfinished' => 'Unfinished',
        'finished' => 'Finished',
        'suite' => 'Suite'
    ];
    
    // Parking type labels
    $parking_labels = [
        'none' => 'None',
        'street' => 'Street Parking',
        'driveway' => 'Driveway',
        'garage' => 'Garage',
        'carport' => 'Carport'
    ];
    
    // Exterior material labels
    $exterior_labels = [
        'vinyl' => 'Vinyl',
        'stucco' => 'Stucco',
        'brick' => 'Brick',
        'wood' => 'Wood',
        'metal' => 'Metal'
    ];
    
    // Roof material labels
    $roof_labels = [
        'asphalt_shingles' => 'Asphalt Shingles',
        'metal' => 'Metal',
        'tile' => 'Tile',
        'flat_membrane' => 'Flat / Membrane'
    ];
    
    // Heating system labels
    $heating_labels = [
        'forced_air_gas' => 'Forced Air (Gas)',
        'electric_baseboard' => 'Electric Baseboard',
        'in_floor_heating' => 'In-floor Heating',
        'hot_water_boiler' => 'Hot Water Boiler'
    ];
    
    // Cooling system labels
    $cooling_labels = [
        'central_ac' => 'Central AC',
        'window_ac' => 'Window AC',
        'heat_pump' => 'Heat Pump',
        'evaporative_cooler' => 'Evaporative Cooler',
        'none' => 'None'
    ];
    
    // Parse seller's goods data from JSON to array
    $unattached_goods_items = [];
    $attached_goods_exceptions_items = [];
    
    // Parse unattached goods (Included Items)
    if (!empty($post['unattached_goods'])) {
        $unattached_data = json_decode($post['unattached_goods'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($unattached_data)) {
            foreach ($unattached_data as $item) {
                if (isset($item['name']) && !empty($item['name'])) {
                    $parsedItem = [
                        'name' => $item['name'],
                        'brand' => isset($item['brand']) ? $item['brand'] : '',
                        'model' => isset($item['model']) ? $item['model'] : '',
                        'location' => isset($item['location']) ? $item['location'] : '',
                        'notes' => [],
                        'as_is' => isset($item['as_is']) && $item['as_is'] === true
                    ];
                    
                    // 소유권 정보
                    if (isset($item['ownership']) && ($item['ownership'] === 'rental' || $item['ownership'] === 'lease')) {
                        $rentalInfo = 'Rental';
                        if (isset($item['rental_provider']) && !empty($item['rental_provider'])) {
                            $rentalInfo .= ' from ' . $item['rental_provider'];
                        }
                        if (isset($item['rental_assumption']) && $item['rental_assumption'] === 'yes') {
                            $rentalInfo .= ' - Buyer to Assume';
                        } elseif (isset($item['rental_assumption']) && $item['rental_assumption'] === 'no') {
                            $rentalInfo .= ' - To be Removed';
                        }
                        $parsedItem['notes'][] = $rentalInfo;
                    }
                    
                    // TV 관련 정보
                    if (isset($item['tv_option'])) {
                        if ($item['tv_option'] === 'wall_tv') {
                            $tvInfo = 'TV Wall Mount/Bracket';
                            if (isset($item['tv_restore_wall']) && $item['tv_restore_wall'] === false) {
                                $tvInfo .= ' - Wall not to be restored';
                            }
                            $parsedItem['notes'][] = $tvInfo;
                        } elseif ($item['tv_option'] === 'wall_no_tv') {
                            $parsedItem['notes'][] = 'TV Bracket Only (No TV)';
                        }
                    }
                    
                    // 기타 비고
                    if (isset($item['notes']) && !empty($item['notes'])) {
                        $parsedItem['notes'][] = $item['notes'];
                    }
                    
                    $unattached_goods_items[] = $parsedItem;
                }
            }
        }
    }
    
    // Parse attached goods exceptions (Excluded Items)
    if (!empty($post['attached_goods_exceptions'])) {
        $attached_data = json_decode($post['attached_goods_exceptions'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($attached_data)) {
            foreach ($attached_data as $item) {
                // Attached goods uses 'name' not 'item_name'
                $itemName = isset($item['name']) ? $item['name'] : (isset($item['item_name']) ? $item['item_name'] : '');
                
                if (!empty($itemName)) {
                    $parsedItem = [
                        'name' => $itemName,
                        'brand' => isset($item['brand']) ? $item['brand'] : '',
                        'model' => isset($item['model']) ? $item['model'] : '',
                        'location' => isset($item['location']) ? $item['location'] : '',
                        'notes' => [],
                        'as_is' => isset($item['as_is']) && $item['as_is'] === true
                    ];
                    
                    // 소유권 정보
                    if (isset($item['ownership']) && ($item['ownership'] === 'rental' || $item['ownership'] === 'lease')) {
                        $rentalInfo = 'Rental';
                        if (isset($item['rental_provider']) && !empty($item['rental_provider'])) {
                            $rentalInfo .= ' from ' . $item['rental_provider'];
                        }
                        if (isset($item['rental_assumption']) && $item['rental_assumption'] === 'yes') {
                            $rentalInfo .= ' - Buyer to Assume';
                        } elseif (isset($item['rental_assumption']) && $item['rental_assumption'] === 'no') {
                            $rentalInfo .= ' - To be Removed';
                        }
                        $parsedItem['notes'][] = $rentalInfo;
                    }
                    
                    // TV 브래킷/월 복구 정보
                    if (isset($item['tv_option'])) {
                        if ($item['tv_option'] === 'wall_tv') {
                            $tvInfo = 'TV Wall Mount/Bracket to be Removed';
                            if (isset($item['tv_restore_wall'])) {
                                if ($item['tv_restore_wall'] === true) {
                                    $tvInfo .= ' - Wall to be Restored';
                                } else {
                                    $tvInfo .= ' - Wall not to be Restored';
                                }
                            }
                            $parsedItem['notes'][] = $tvInfo;
                        } elseif ($item['tv_option'] === 'wall_no_tv') {
                            $parsedItem['notes'][] = 'Wall Bracket to be Removed';
                        }
                    }
                    
                    // 복구 옵션
                    if (isset($item['restore_option'])) {
                        $restoreMap = [
                            'patch_paint' => 'Seller to Patch & Paint',
                            'patch_only' => 'Seller to Patch Only',
                            'buyer_restore' => 'Buyer to Restore',
                            'leave_as_is' => 'Leave As-Is'
                        ];
                        if (isset($restoreMap[$item['restore_option']])) {
                            $parsedItem['notes'][] = $restoreMap[$item['restore_option']];
                        }
                    }
                    
                    // 기타 비고
                    if (isset($item['notes']) && !empty($item['notes'])) {
                        $parsedItem['notes'][] = $item['notes'];
                    }
                    
                    $attached_goods_exceptions_items[] = $parsedItem;
                }
            }
        }
    }
    
    // Get Land Title documents from legal_papers
    $land_title_docs = [];
    try {
        $stmt = $pdo->prepare("
            SELECT id, file_path, original_filename, file_size, upload_date
            FROM legal_papers 
            WHERE post_id = ? AND document_type = 'land_title'
            ORDER BY upload_date DESC
        ");
        $stmt->execute([$post_id]);
        $land_title_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching land title documents: " . $e->getMessage());
    }
    
    // Get RPR documents from legal_papers
    $rpr_docs = [];
    try {
        $stmt = $pdo->prepare("
            SELECT id, file_path, original_filename, file_size, upload_date
            FROM legal_papers 
            WHERE post_id = ? AND document_type = 'rpr_title_insurance'
            ORDER BY upload_date DESC
        ");
        $stmt->execute([$post_id]);
        $rpr_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching RPR documents: " . $e->getMessage());
    }
    
} catch (PDOException $e) {
    error_log("Database error in make_offer.php: " . $e->getMessage());
    die('Database error');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>ListLeap • Residential Purchase Contract</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <link rel="stylesheet" href="css/make_offer.css">
</head>
<body>
  <div class="page-wrapper">
    <!-- Header -->
    <header class="header">
      <div class="container">
        <div class="header-content">
          <a href="../view_lists.php" class="logo">
            <img src="../../logo/Transparent (1).png" alt="ListLeap" width="202" height="59" />
          </a>
          <div class="header-title">
            <h1>Residential Purchase Contract</h1>
            <p>Alberta Residential Purchase Agreement</p>
          </div>
          <div class="header-actions">
            <button type="button" class="btn-secondary" onclick="saveDraft()">
              Save Draft
            </button>
            <a href="../post.php?post_id=<?= $post_id ?>" class="btn-text">Cancel</a>
          </div>
        </div>
      </div>
    </header>

    <!-- Progress Bar -->
    <div class="progress-section">
      <div class="container">
        <div class="progress-bar-wrapper">
          <div class="progress-steps">
            <div class="progress-step active" data-step="1">
              <div class="step-circle">1</div>
              <div class="step-label">Property Info</div>
            </div>
            <div class="progress-step" data-step="2">
              <div class="step-circle">2</div>
              <div class="step-label">Price & Deposits</div>
            </div>
            <div class="progress-step" data-step="3">
              <div class="step-circle">3</div>
              <div class="step-label">Conditions</div>
            </div>
            <div class="progress-step" data-step="4">
              <div class="step-circle">4</div>
              <div class="step-label">Property Details</div>
            </div>
            <div class="progress-step" data-step="5">
              <div class="step-circle">5</div>
              <div class="step-label">Additional Terms</div>
            </div>
            <div class="progress-step" data-step="6">
              <div class="step-circle">6</div>
              <div class="step-label">Buyer Info</div>
            </div>
            <div class="progress-step" data-step="7">
              <div class="step-circle">7</div>
              <div class="step-label">Final Review</div>
            </div>
          </div>
          <div class="progress-line">
            <div class="progress-line-fill" style="width: 0%"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <main class="main-content">
      <div class="container">
        <div class="content-wrapper">
          <!-- Left: Form Steps -->
          <div class="form-section">
            <form id="offerForm" method="post" action="offers_api.php?action=create_full" novalidate>
              
              <!-- Hidden Fields -->
              <input type="hidden" name="post_id" value="<?= $post_id ?>">
              <input type="hidden" name="seller_id" value="<?= $post['seller_id'] ?>">
              <input type="hidden" name="buyer_id" value="<?= $user_id ?>">
              <input type="hidden" name="offer_id" value="<?= $offer_id ?>">
              <input type="hidden" name="current_step" id="currentStep" value="1">

              <!-- STEP 1: Property Information -->
              <div class="step-content active" data-step="1">
                <div class="step-header">
                  <h2>Step 1: The Property</h2>
                  <p>Verify property information and enter additional details</p>
                </div>

                <div class="form-section-box">
                  <h3>1.1 Property Location</h3>
                  <p class="section-desc">Enter the complete property address in separate fields below.</p>
                  
                  <!-- House Number and Street Name Row -->
                  <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                      <label>House Number *</label>
                      <input type="text" name="house_number" id="house_number_offer"
                             value="<?= htmlspecialchars($draft_data['house_number'] ?? $post['house_number'] ?? '') ?>" 
                             placeholder="House Number" readonly required style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                    <div class="form-group" style="flex: 2;">
                      <label>Street Name *</label>
                      <input type="text" name="street_name" id="street_name_offer"
                             value="<?= htmlspecialchars($draft_data['street_name'] ?? $post['street_name'] ?? '') ?>"
                             placeholder="Street Name" readonly required style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                  </div>
                  
                  <!-- Street Type -->
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Street Type *</label>
                      <input type="text" name="street_type" id="street_type_offer"
                             value="<?= htmlspecialchars($draft_data['street_type'] ?? $post['street_type'] ?? '') ?>" 
                             placeholder="Street Type" readonly required style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                  </div>
                  
                  <!-- City and Province Row -->
                  <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                      <label>City *</label>
                      <input type="text" name="city" id="city_offer"
                             value="<?= htmlspecialchars($draft_data['city'] ?? $post['city'] ?? '') ?>" 
                             placeholder="City (e.g., Calgary)" readonly required style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                    <div class="form-group" style="flex: 1;">
                      <label>Province *</label>
                      <select name="state" id="state_offer" required disabled style="background-color: #f5f5f5; cursor: not-allowed;">
                        <option value="">Province</option>
                        <option value="AB" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'AB') ? 'selected' : '' ?>>AB - Alberta</option>
                        <option value="BC" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'BC') ? 'selected' : '' ?>>BC - British Columbia</option>
                        <option value="MB" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'MB') ? 'selected' : '' ?>>MB - Manitoba</option>
                        <option value="NB" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'NB') ? 'selected' : '' ?>>NB - New Brunswick</option>
                        <option value="NL" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'NL') ? 'selected' : '' ?>>NL - Newfoundland and Labrador</option>
                        <option value="NS" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'NS') ? 'selected' : '' ?>>NS - Nova Scotia</option>
                        <option value="NT" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'NT') ? 'selected' : '' ?>>NT - Northwest Territories</option>
                        <option value="NU" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'NU') ? 'selected' : '' ?>>NU - Nunavut</option>
                        <option value="ON" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'ON') ? 'selected' : '' ?>>ON - Ontario</option>
                        <option value="PE" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'PE') ? 'selected' : '' ?>>PE - Prince Edward Island</option>
                        <option value="QC" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'QC') ? 'selected' : '' ?>>QC - Quebec</option>
                        <option value="SK" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'SK') ? 'selected' : '' ?>>SK - Saskatchewan</option>
                        <option value="YT" <?= (($draft_data['state'] ?? $post['state'] ?? '') === 'YT') ? 'selected' : '' ?>>YT - Yukon</option>
                      </select>
                      <input type="hidden" name="state" value="<?= htmlspecialchars($draft_data['state'] ?? $post['state'] ?? '') ?>">
                    </div>
                  </div>
                  
                  <!-- Postal Code -->
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Postal Code *</label>
                      <input type="text" name="postal_code" id="postal_code_offer"
                             value="<?= htmlspecialchars($draft_data['postal_code'] ?? $post['postal_code'] ?? '') ?>" 
                             pattern="[A-Za-z]\d[A-Za-z] ?\d[A-Za-z]\d"
                             maxlength="7"
                             style="text-transform: uppercase; background-color: #f5f5f5; cursor: not-allowed;"
                             title="Enter Canadian postal code format: A1A 1A1"
                             placeholder="Postal Code (e.g., T2P 1J9)" readonly required>
                      <span class="form-hint">Format: A1A 1A1 (e.g., T2P 1J9, V6B 1A1)</span>
                    </div>
                  </div>
                  
                  <!-- Full Address Preview -->
                  <div style="padding: 12px; background: #f8f9fa; border-radius: 8px; margin-top: 12px;">
                    <small style="color: #666; display: block; margin-bottom: 4px;">Full Address Preview:</small>
                    <div id="addressPreviewOffer" style="color: #333; font-weight: 500;">
                      <?php 
                      if (!empty($post['address'])) {
                        echo htmlspecialchars($post['address']);
                      } else {
                        echo 'Enter address details above to see preview';
                      }
                      ?>
                    </div>
                    <div id="geocodeStatusOffer" style="margin-top: 8px; font-size: 12px; color: #666;"></div>
                  </div>
                  
                  <!-- Map Display -->
                  <div id="mapContainerOffer" style="margin-top: 16px; display: <?= !empty($post['latitude']) && !empty($post['longitude']) ? 'block' : 'none' ?>;">
                    <small style="color: #666; display: block; margin-bottom: 8px;">📍 Location on Map:</small>
                    <div id="mapOffer" style="width: 100%; height: 300px; border-radius: 8px; border: 1px solid #ddd;"></div>
                  </div>
                  
                  <!-- Hidden Fields -->
                  <input type="hidden" name="property_municipal_address" id="property_municipal_address" value="<?= htmlspecialchars($post['address'] ?? '') ?>">
                  <input type="hidden" name="property_municipality" id="property_municipality" value="<?= htmlspecialchars($post['city'] ?? '') ?>">
                  <input type="hidden" name="property_postal_code" id="property_postal_code_hidden" value="<?= htmlspecialchars($post['postal_code'] ?? '') ?>">
                  <input type="hidden" name="latitude" id="latitude_offer" value="<?= htmlspecialchars($post['latitude'] ?? '') ?>">
                  <input type="hidden" name="longitude" id="longitude_offer" value="<?= htmlspecialchars($post['longitude'] ?? '') ?>">
                </div>

                <div class="form-section-box">
                  <h3>Legal Description</h3>
                  <p class="section-desc">Enter the legal description of the property. You can find this on the land title document.</p>
                  
                  <div class="form-row">
                    <div class="form-group">
                      <label>Plan Number</label>
                      <input type="text" name="property_legal_plan" 
                             value="<?= htmlspecialchars($draft_data['property_legal_plan'] ?? $post['property_legal_plan'] ?? '') ?>"
                             readonly style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                    <div class="form-group">
                      <label>Block Number</label>
                      <input type="text" name="property_legal_block" 
                             value="<?= htmlspecialchars($draft_data['property_legal_block'] ?? $post['property_legal_block'] ?? '') ?>"
                             readonly style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                    <div class="form-group">
                      <label>Lot Number</label>
                      <input type="text" name="property_legal_lot" 
                             value="<?= htmlspecialchars($draft_data['property_legal_lot'] ?? $post['property_legal_lot'] ?? '') ?>"
                             readonly style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>1.1(b) Unattached Goods</h3>
                  <p class="section-desc">The following unattached goods are included with the property (as listed by seller)</p>
                  
                  <?php if (empty($unattached_goods_items)): ?>
                    <div style="padding: 1.5rem; text-align: center; background: #FAFAFA; border: 1px dashed #D1D5DB; border-radius: 4px; color: #6B7280; font-style: italic;">
                      None specified
                    </div>
                  <?php else: ?>
                    <div style="border: 1px solid #D1D5DB; border-radius: 4px; overflow: hidden; margin-top: 1rem; background: white;">
                      <table style="width: 100%; border-collapse: collapse; font-size: 0.9375rem;">
                        <thead>
                          <tr style="background: #F9FAFB;">
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 25%; border: 1px solid #D1D5DB;">Item</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 20%; border: 1px solid #D1D5DB;">Brand/Model</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 15%; border: 1px solid #D1D5DB;">Location</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 35%; border: 1px solid #D1D5DB;">Notes</th>
                            <th style="padding: 0.875rem 1rem; text-align: center; font-weight: 600; color: #374151; width: 5%; border: 1px solid #D1D5DB;">Condition</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($unattached_goods_items as $index => $item): ?>
                            <tr style="background: white;">
                              <td style="padding: 1rem; color: #1F2937; font-weight: 500; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars($item['name']) ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars(trim($item['brand'] . ' ' . $item['model'])) ?: '—' ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars($item['location']) ?: '—' ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?php if (!empty($item['notes'])): ?>
                                  <ul style="margin: 0; padding-left: 1.25rem; list-style-type: disc;">
                                    <?php foreach ($item['notes'] as $note): ?>
                                      <li style="margin-bottom: 0.25rem; line-height: 1.5;"><?= htmlspecialchars($note) ?></li>
                                    <?php endforeach; ?>
                                  </ul>
                                <?php else: ?>
                                  —
                                <?php endif; ?>
                              </td>
                              <td style="padding: 1rem; text-align: center; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?php if ($item['as_is']): ?>
                                  <span style="font-size: 0.75rem; font-weight: 600; color: #92400E; background: #FEF3C7; padding: 0.25rem 0.5rem; border-radius: 3px; white-space: nowrap; display: inline-block;">AS-IS</span>
                                <?php else: ?>
                                  —
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                    <input type="hidden" name="unattached_goods" value="<?= htmlspecialchars(json_encode($unattached_goods_items)) ?>">
                  <?php endif; ?>
                </div>

                <div class="form-section-box">
                  <h3>1.1(c) Attached Goods Exceptions</h3>
                  <p class="section-desc">The following attached goods are excluded from the sale (as listed by seller)</p>
                  
                  <?php if (empty($attached_goods_exceptions_items)): ?>
                    <div style="padding: 1.5rem; text-align: center; background: #FAFAFA; border: 1px dashed #D1D5DB; border-radius: 4px; color: #6B7280; font-style: italic;">
                      None specified
                    </div>
                  <?php else: ?>
                    <div style="border: 1px solid #D1D5DB; border-radius: 4px; overflow: hidden; margin-top: 1rem; background: white;">
                      <table style="width: 100%; border-collapse: collapse; font-size: 0.9375rem;">
                        <thead>
                          <tr style="background: #F9FAFB;">
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 25%; border: 1px solid #D1D5DB;">Item (Excluded)</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 20%; border: 1px solid #D1D5DB;">Brand/Model</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 15%; border: 1px solid #D1D5DB;">Location</th>
                            <th style="padding: 0.875rem 1rem; text-align: left; font-weight: 600; color: #374151; width: 35%; border: 1px solid #D1D5DB;">Notes</th>
                            <th style="padding: 0.875rem 1rem; text-align: center; font-weight: 600; color: #374151; width: 5%; border: 1px solid #D1D5DB;">Condition</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($attached_goods_exceptions_items as $index => $item): ?>
                            <tr style="background: white;">
                              <td style="padding: 1rem; color: #1F2937; font-weight: 500; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars($item['name']) ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars(trim($item['brand'] . ' ' . $item['model'])) ?: '—' ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?= htmlspecialchars($item['location']) ?: '—' ?>
                              </td>
                              <td style="padding: 1rem; color: #4B5563; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?php if (!empty($item['notes'])): ?>
                                  <ul style="margin: 0; padding-left: 1.25rem; list-style-type: disc;">
                                    <?php foreach ($item['notes'] as $note): ?>
                                      <li style="margin-bottom: 0.25rem; line-height: 1.5;"><?= htmlspecialchars($note) ?></li>
                                    <?php endforeach; ?>
                                  </ul>
                                <?php else: ?>
                                  —
                                <?php endif; ?>
                              </td>
                              <td style="padding: 1rem; text-align: center; vertical-align: top; border: 1px solid #D1D5DB;">
                                <?php if ($item['as_is']): ?>
                                  <span style="font-size: 0.75rem; font-weight: 600; color: #92400E; background: #FEF3C7; padding: 0.25rem 0.5rem; border-radius: 3px; white-space: nowrap; display: inline-block;">AS-IS</span>
                                <?php else: ?>
                                  —
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                    <input type="hidden" name="attached_goods_exceptions" value="<?= htmlspecialchars(json_encode($attached_goods_exceptions_items)) ?>">
                  <?php endif; ?>
                </div>

                <!-- Detached / Single Family Details Section -->
                <?php if ($property_type === 'detached_single_family' || $property_type === 'house' || $property_type === 'single_family'): ?>
                <div class="form-section-box">
                  <h3>Detached / Single Family Details</h3>
                  <p class="section-desc">Please provide information about your detached or single family home.</p>
                  
                  <!-- Interior Area & Lot Size -->
                  <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 24px;">
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Interior Area (sqft)</label>
                      <input type="text" 
                             value="<?= htmlspecialchars($post['area'] ?? '') ?>" 
                             readonly 
                             style="width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px;">
                    </div>
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Lot Size (sqft)</label>
                      <input type="text" 
                             value="<?= htmlspecialchars($post['lot_size'] ?? '') ?>" 
                             readonly 
                             style="width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px;">
                    </div>
                  </div>
                  
                  <!-- Bedrooms & Bathrooms -->
                  <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Bedrooms</label>
                      <div style="display: flex; align-items: center; gap: 8px;">
                        <input type="text" 
                               value="<?= htmlspecialchars($post['bedrooms'] ?? '') ?>" 
                               readonly 
                               style="flex: 1; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px; text-align: center;">
                      </div>
                    </div>
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Bathrooms</label>
                      <div style="display: flex; align-items: center; gap: 8px;">
                        <input type="text" 
                               value="<?= htmlspecialchars($post['bathrooms'] ?? '') ?>" 
                               readonly 
                               style="flex: 1; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px; text-align: center;">
                      </div>
                    </div>
                  </div>
                  
                  <!-- Exterior -->
                  <div style="margin-top: 24px;">
                    <label class="form-label" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; display: block;">Exterior *</label>
                    <p style="margin-bottom: 12px; font-size: 13px; color: #6b7280;">
                      Exterior finishing material of the home. Examples: Vinyl siding, Stucco, Brick, Wood, Metal, etc.
                    </p>
                    <?php if (!empty($exterior_materials)): ?>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px;">
                      <?php 
                      // Display standard labels that are selected
                      foreach ($exterior_labels as $key => $label): 
                        if (in_array($key, $exterior_materials)):
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($label) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      // Display custom items that are not in the labels array
                      foreach ($exterior_materials as $material):
                        if (!isset($exterior_labels[$material])):
                          $materialLabel = ucwords(str_replace('_', ' ', $material));
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($materialLabel) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      ?>
                    </div>
                    <?php else: ?>
                    <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: #374151; text-align: center;">
                      <span>None</span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($exterior_other)): ?>
                    <div style="margin-top: 12px; padding: 10px 12px; background: #f9fafb; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151;">
                      <strong>Other:</strong> <?= htmlspecialchars($exterior_other) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                  
                  <!-- Roof -->
                  <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                    <label class="form-label" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; display: block;">Roof *</label>
                    <p style="margin-bottom: 12px; font-size: 13px; color: #6b7280;">
                      Roofing material used (for condition assessment)
                    </p>
                    <?php if (!empty($roof_materials)): ?>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px;">
                      <?php 
                      // First, display standard labels that are selected
                      foreach ($roof_labels as $key => $label): 
                        if (in_array($key, $roof_materials)):
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($label) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      // Then, display custom items that are not in the labels array
                      foreach ($roof_materials as $material):
                        if (!isset($roof_labels[$material])):
                          $materialLabel = ucwords(str_replace('_', ' ', $material));
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($materialLabel) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      ?>
                    </div>
                    <?php else: ?>
                    <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: #374151; text-align: center;">
                      <span>None</span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($roof_other)): ?>
                    <div style="margin-top: 12px; padding: 10px 12px; background: #f9fafb; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151;">
                      <strong>Other:</strong> <?= htmlspecialchars($roof_other) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                  
                  <!-- Heating -->
                  <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                    <label class="form-label" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; display: block;">Heating *</label>
                    <p style="margin-bottom: 12px; font-size: 13px; color: #6b7280;">
                      Type of heating system (especially important in Alberta/BC)
                    </p>
                    <?php if (!empty($heating_systems)): ?>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px;">
                      <?php 
                      // First, display standard labels that are selected
                      foreach ($heating_labels as $key => $label): 
                        if (in_array($key, $heating_systems)):
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($label) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      // Then, display custom items that are not in the labels array
                      foreach ($heating_systems as $system):
                        if (!isset($heating_labels[$system])):
                          $systemLabel = ucwords(str_replace('_', ' ', $system));
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($systemLabel) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      ?>
                    </div>
                    <?php else: ?>
                    <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: #374151; text-align: center;">
                      <span>None</span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($heating_other)): ?>
                    <div style="margin-top: 12px; padding: 10px 12px; background: #f9fafb; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151;">
                      <strong>Other:</strong> <?= htmlspecialchars($heating_other) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                  
                  <!-- Cooling -->
                  <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                    <label class="form-label" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; display: block;">Cooling</label>
                    <p style="margin-bottom: 12px; font-size: 13px; color: #6b7280;">
                      Type of cooling/air conditioning system
                    </p>
                    <?php if (!empty($cooling_systems)): ?>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px;">
                      <?php 
                      // First, display standard labels that are selected
                      foreach ($cooling_labels as $key => $label): 
                        if (in_array($key, $cooling_systems)):
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($label) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      // Then, display custom items that are not in the labels array
                      foreach ($cooling_systems as $system):
                        if (!isset($cooling_labels[$system])):
                          $systemLabel = ucwords(str_replace('_', ' ', $system));
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($systemLabel) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      ?>
                    </div>
                    <?php else: ?>
                    <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: #374151; text-align: center;">
                      <span>None</span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($cooling_other)): ?>
                    <div style="margin-top: 12px; padding: 10px 12px; background: #f9fafb; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151;">
                      <strong>Other:</strong> <?= htmlspecialchars($cooling_other) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                  
                  <!-- Basement & Parking -->
                  <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Basement</label>
                      <input type="text" 
                             value="<?= htmlspecialchars($basement_labels[$basement_type] ?? $basement_type) ?>" 
                             readonly 
                             style="width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px;">
                    </div>
                    <div>
                      <label class="form-label" style="font-size: 14px; font-weight: 600; margin-bottom: 8px; display: block;">Parking</label>
                      <input type="text" 
                             value="<?= htmlspecialchars($parking_labels[$parking_type] ?? $parking_type) ?>" 
                             readonly 
                             style="width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: #f5f5f5; cursor: not-allowed; font-size: 14px;">
                    </div>
                  </div>
                  
                  <!-- Services Section -->
                  <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                    <label class="form-label" style="font-size: 16px; font-weight: 600; margin-bottom: 12px; display: block;">Services (Check all that apply)</label>
                    <?php if (!empty($detached_services)): ?>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px;">
                      <?php 
                      // Standard service labels
                      $service_labels = [
                        'water' => 'Water',
                        'sewer' => 'Sewer',
                        'electricity' => 'Electricity',
                        'gas' => 'Gas',
                        'internet' => 'Internet'
                      ];
                      
                      // Display standard services that are selected
                      foreach ($service_labels as $key => $label): 
                        if (in_array($key, $detached_services)):
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($label) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      
                      // Display custom services that are not in the labels array
                      foreach ($detached_services as $service):
                        if (!isset($service_labels[$service])):
                          $serviceLabel = ucwords(str_replace('_', ' ', $service));
                      ?>
                      <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #1e5aff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: white; text-align: center;">
                        <span><?= htmlspecialchars($serviceLabel) ?></span>
                      </div>
                      <?php 
                        endif;
                      endforeach; 
                      ?>
                    </div>
                    <?php else: ?>
                    <div style="display: inline-flex; align-items: center; justify-content: center; padding: 10px 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 500; color: #374151; text-align: center;">
                      <span>None</span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($detached_service_other)): ?>
                    <div style="margin-top: 12px; padding: 10px 12px; background: #f9fafb; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151;">
                      <strong>Other:</strong> <?= htmlspecialchars($detached_service_other) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                </div>
                <?php endif; ?>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 2: Purchase Price & Deposits -->
              <div class="step-content" data-step="2">
                <div class="step-header">
                  <h2>Step 2: Purchase Price and Deposits</h2>
                  <p>Enter purchase price, completion date, and deposit information</p>
                </div>

                <div class="form-section-box highlight">
                  <h3>2. Purchase Price</h3>
                  
                  <div class="property-info-card">
                    <div class="info-row">
                      <span class="info-label">Listing Price:</span>
                      <span class="info-value">$<?= number_format($post['price'], 2) ?></span>
                    </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group">
                      <label>Your Offer Amount *</label>
                      <div class="input-with-prefix">
                        <span class="prefix">$</span>
                        <input type="text" name="purchase_price" id="purchasePrice" 
                               value="<?= !empty($draft_data['purchase_price']) ? number_format($draft_data['purchase_price'], 0, '.', ',') : '' ?>" 
                               pattern="[0-9,]+" required>
                        <input type="hidden" id="purchasePriceRaw" name="purchase_price_raw">
                      </div>
                    </div>
                    <div class="form-group">
                      <label>GST Included? *</label>
                      <?php if ($gst_locked): ?>
                        <select name="gst_included" required disabled
                                style="background-color: #f3f4f6; cursor: not-allowed;">
                          <option value="yes" <?= $gst_value == 'yes' ? 'selected' : '' ?>>Yes - GST Included</option>
                          <option value="no" <?= $gst_value == 'no' ? 'selected' : '' ?>>No - GST Separate</option>
                        </select>
                        <input type="hidden" name="gst_included" value="<?= htmlspecialchars($gst_value) ?>">
                        <span class="form-hint" style="color: #6b7280; font-style: italic;">
                          ✓ Automatically set to "No" because the seller is a registered builder
                        </span>
                      <?php else: ?>
                      <select name="gst_included" required>
                        <option value="yes" <?= ($draft_data['gst_included'] ?? 'yes') == 'yes' ? 'selected' : '' ?>>Yes - GST Included</option>
                        <option value="no" <?= ($draft_data['gst_included'] ?? '') == 'no' ? 'selected' : '' ?>>No - GST Separate</option>
                      </select>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>2.3 Completion Day</h3>
                  <p class="section-desc">Contract completion and ownership transfer date (12:00 noon)</p>
                  
                  <div class="form-row">
                    <div class="form-group">
                      <label>Completion Date *</label>
                      <input type="date" name="completion_date" 
                             value="<?= $draft_data['completion_date'] ?? '' ?>" 
                             min="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                      <span class="form-hint">Minimum 7 days from today</span>
                    </div>
                    <div class="form-group">
                      <label>Completion Time</label>
                      <input type="time" name="completion_time" 
                             value="<?= $draft_data['completion_time'] ?? '12:00' ?>" readonly>
                      <span class="form-hint">12:00 noon (standard)</span>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>4. Deposits</h3>
                  
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Trustee *</label>
                      <input type="text" name="trustee_name" 
                             value="seller's lawyer trust account" 
                             readonly required>
                      <span class="form-hint">Trustee who will hold the deposit</span>
                    </div>
                  </div>

                  <h4>First Deposit</h4>
                  <div class="deposit-input-section">
                    <div class="form-group full">
                      <label>Amount (CAD) *</label>
                      <div class="input-with-prefix">
                        <span class="prefix">$</span>
                        <input type="text" name="deposit_amount_1" id="depositAmount1"
                               value="<?= !empty($draft_data['deposit_amount_1']) ? number_format($draft_data['deposit_amount_1'], 0, '.', ',') : '' ?>" 
                               pattern="[0-9,]+" required>
                        <input type="hidden" id="depositAmount1Raw" name="deposit_amount_1_raw">
                      </div>
                      <div class="percentage-buttons">
                        <span class="percentage-label">Percentage:</span>
                        <button type="button" class="percentage-btn" data-percentage="5" data-target="depositAmount1">5%</button>
                        <button type="button" class="percentage-btn" data-percentage="7" data-target="depositAmount1">7%</button>
                        <button type="button" class="percentage-btn" data-percentage="10" data-target="depositAmount1">10%</button>
                        <button type="button" class="percentage-btn" data-percentage="12" data-target="depositAmount1">12%</button>
                        <button type="button" class="percentage-btn" data-percentage="15" data-target="depositAmount1">15%</button>
                      </div>
                      <span class="form-hint">Example: Selecting "10%" auto-fills → Amount = Offer Price × 0.10</span>
                    </div>
                  </div>
                  <div class="form-row">
                    <div class="form-group">
                      <label>Payment Method *</label>
                      <select name="deposit_method_1" required>
                        <option value="">Select...</option>
                        <option value="certified_cheque" <?= ($draft_data['deposit_method_1'] ?? '') == 'certified_cheque' ? 'selected' : '' ?>>Certified Cheque</option>
                        <option value="bank_draft" <?= ($draft_data['deposit_method_1'] ?? '') == 'bank_draft' ? 'selected' : '' ?>>Bank Draft</option>
                        <option value="wire_transfer" <?= ($draft_data['deposit_method_1'] ?? '') == 'wire_transfer' ? 'selected' : '' ?>>Wire Transfer</option>
                        <option value="other" <?= ($draft_data['deposit_method_1'] ?? '') == 'other' ? 'selected' : '' ?>>Other</option>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>Due Date *</label>
                      <input type="date" name="deposit_date_1" 
                             value="<?= $draft_data['deposit_date_1'] ?? date('Y-m-d', strtotime('+3 days')) ?>" 
                             min="<?= date('Y-m-d') ?>" required>
                    </div>
                  </div>

                  <h4>Second Deposit - Optional</h4>
                  <div class="deposit-input-section">
                    <div class="form-group full">
                      <label>Amount (CAD)</label>
                      <div class="input-with-prefix">
                        <span class="prefix">$</span>
                        <input type="text" name="deposit_amount_2" id="depositAmount2"
                               value="<?= !empty($draft_data['deposit_amount_2']) ? number_format($draft_data['deposit_amount_2'], 0, '.', ',') : '' ?>" 
                               pattern="[0-9,]+">
                        <input type="hidden" id="depositAmount2Raw" name="deposit_amount_2_raw">
                      </div>
                      <div class="percentage-buttons">
                        <span class="percentage-label">Percentage:</span>
                        <button type="button" class="percentage-btn" data-percentage="5" data-target="depositAmount2">5%</button>
                        <button type="button" class="percentage-btn" data-percentage="7" data-target="depositAmount2">7%</button>
                        <button type="button" class="percentage-btn" data-percentage="10" data-target="depositAmount2">10%</button>
                        <button type="button" class="percentage-btn" data-percentage="12" data-target="depositAmount2">12%</button>
                        <button type="button" class="percentage-btn" data-percentage="15" data-target="depositAmount2">15%</button>
                      </div>
                      <span class="form-hint">Example: Selecting "10%" auto-fills → Amount = Offer Price × 0.10</span>
                    </div>
                  </div>
                  <div class="form-row">
                    <div class="form-group">
                      <label>Payment Method</label>
                      <select name="deposit_method_2">
                        <option value="">Select...</option>
                        <option value="certified_cheque" <?= ($draft_data['deposit_method_2'] ?? '') == 'certified_cheque' ? 'selected' : '' ?>>Certified Cheque</option>
                        <option value="bank_draft" <?= ($draft_data['deposit_method_2'] ?? '') == 'bank_draft' ? 'selected' : '' ?>>Bank Draft</option>
                        <option value="wire_transfer" <?= ($draft_data['deposit_method_2'] ?? '') == 'wire_transfer' ? 'selected' : '' ?>>Wire Transfer</option>
                        <option value="other" <?= ($draft_data['deposit_method_2'] ?? '') == 'other' ? 'selected' : '' ?>>Other</option>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>Due Date</label>
                      <input type="date" name="deposit_date_2" 
                             value="<?= $draft_data['deposit_date_2'] ?? '' ?>" 
                             min="<?= date('Y-m-d') ?>">
                    </div>
                  </div>
                </div>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 3: Conditions -->
              <div class="step-content" data-step="3">
                <div class="step-header">
                  <h2>Step 3: Conditions</h2>
                  <p>Set conditional clauses for the offer</p>
                </div>

                <div class="info-box">
                  <p><strong>What are conditions?</strong> Conditions are clauses that must be met for the contract to be valid. If conditions are not met, the contract can be voided.</p>
                </div>

                <div class="form-section-box">
                  <h3>8.2 Buyer's Conditions</h3>

                  <!-- Financing Condition -->
                  <div class="condition-group">
                    <div class="condition-header">
                      <label class="checkbox-label">
                        <input type="checkbox" name="condition_financing" value="yes" 
                               <?= ($draft_data['condition_financing'] ?? '') == 'yes' ? 'checked' : '' ?>
                               onchange="toggleConditionDetails('financing', this.checked)">
                        <span>Financing Condition</span>
                      </label>
                      <p class="condition-desc">Subject to obtaining mortgage approval</p>
      </div>
                    <div class="condition-details" id="financing-details" style="display: <?= ($draft_data['condition_financing'] ?? '') == 'yes' ? 'block' : 'none' ?>">
                      <div class="form-row">
                        <div class="form-group">
                          <label>Maximum Financing Percentage *</label>
                          <div class="input-with-suffix">
                            <input type="number" name="condition_financing_percent" 
                                   value="<?= $draft_data['condition_financing_percent'] ?? '80' ?>" 
                                   min="0" max="100" step="5">
                            <span class="suffix">%</span>
        </div>
                          <span class="form-hint">Percentage of purchase price to finance</span>
        </div>
                        <div class="form-group">
                          <label>Condition Deadline *</label>
                          <input type="datetime-local" name="condition_financing_date" 
                                 value="<?= $draft_data['condition_financing_date'] ?? '' ?>">
                          <span class="form-hint">Typically 7 days</span>
      </div>
      </div>
                      <div class="form-row">
                        <div class="form-group full">
                          <label>Mortgage Lender / Institution</label>
                          <input type="text" name="condition_financing_lender" 
                                 id="condition_financing_lender"
                                 value="<?= htmlspecialchars($draft_data['condition_financing_lender'] ?? '') ?>"
                                 placeholder="e.g., TD Canada Trust, RBC Royal Bank, Scotiabank, etc.">
                          <span class="form-hint">Name of the financial institution providing the mortgage</span>
      </div>
      </div>
                    </div>
                  </div>

                  <!-- Property Inspection Condition -->
                  <div class="condition-group">
                    <div class="condition-header">
                      <label class="checkbox-label">
                        <input type="checkbox" name="condition_inspection" value="yes" 
                               <?= ($draft_data['condition_inspection'] ?? 'yes') == 'yes' ? 'checked' : '' ?>
                               onchange="toggleConditionDetails('inspection', this.checked)">
                        <span>Property Inspection</span>
                      </label>
                      <p class="condition-desc">Subject to satisfactory professional inspection</p>
        </div>
                    <div class="condition-details" id="inspection-details" style="display: <?= ($draft_data['condition_inspection'] ?? 'yes') == 'yes' ? 'block' : 'none' ?>">
                      <div class="form-row">
                        <div class="form-group">
                          <label>Condition Deadline *</label>
                          <input type="datetime-local" name="condition_inspection_date" 
                                 value="<?= $draft_data['condition_inspection_date'] ?? '' ?>">
                          <span class="form-hint">Typically 5-7 days</span>
            </div>
          </div>
          </div>
        </div>

                  <!-- Sale of Buyer's Property -->
                  <div class="condition-group">
                    <div class="condition-header">
                      <label class="checkbox-label">
                        <input type="checkbox" name="condition_sale_buyer_property" value="yes" 
                               <?= ($draft_data['condition_sale_buyer_property'] ?? '') == 'yes' ? 'checked' : '' ?>
                               onchange="toggleConditionDetails('sale', this.checked)">
                        <span>Sale of Buyer's Property</span>
                      </label>
                      <p class="condition-desc">Subject to selling buyer's current property</p>
      </div>
                    <div class="condition-details" id="sale-details" style="display: <?= ($draft_data['condition_sale_buyer_property'] ?? '') == 'yes' ? 'block' : 'none' ?>">
                      <div class="form-row">
                        <div class="form-group full">
                          <label>Property Address to be Sold *</label>
                          <input type="text" name="buyer_property_address"
                                 value="<?= htmlspecialchars($draft_data['buyer_property_address'] ?? '') ?>"
                                 placeholder="Enter the address of the property you need to sell"
                                 data-required>
                          <span class="form-hint">Address of your current property that needs to be sold</span>
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group">
                          <label>Sale Deadline (Date) *</label>
                          <input type="datetime-local" name="condition_sale_date"
                                 value="<?= $draft_data['condition_sale_date'] ?? '' ?>"
                                 data-required>
                          <span class="form-hint">Typically 30-60 days</span>
                        </div>
                        <div class="form-group">
                          <label>Condition Removal Date (optional)</label>
                          <input type="datetime-local" name="condition_removal_date"
                                 value="<?= $draft_data['condition_removal_date'] ?? '' ?>">
                          <span class="form-hint">Date when condition can be removed (defaults to Sale Deadline)</span>
                        </div>
                      </div>

                      <!-- Hidden field for automatic attachment -->
                      <input type="hidden" name="attachment_sale_buyer_property" id="attachment_sale_buyer_property" value="no">
    </div>
  </div>

                  <!-- Additional Conditions -->
                  <div class="condition-group">
                    <div class="condition-header">
                      <label class="checkbox-label">
                        <input type="checkbox" name="has_additional_conditions" value="yes" 
                               onchange="toggleConditionDetails('additional', this.checked)">
                        <span>Additional Conditions</span>
                      </label>
                      <p class="condition-desc">Add other conditions as needed</p>
                    </div>
                    <div class="condition-details" id="additional-details" style="display: none">
                      <div class="form-row">
                        <div class="form-group full">
                          <label>Additional Conditions</label>
                          <textarea name="condition_additional" rows="3" 
                                    placeholder="e.g., Condo document review, environmental assessment, etc."><?= htmlspecialchars($draft_data['condition_additional'] ?? '') ?></textarea>
                        </div>
                      </div>
                      <div class="form-row">
                        <div class="form-group">
                          <label>Condition Deadline</label>
                          <input type="datetime-local" name="condition_additional_date" 
                                 value="<?= $draft_data['condition_additional_date'] ?? '' ?>">
                        </div>
                      </div>
                    </div>
                  </div>
  </div>

                <div class="form-section-box">
                  <h3>8.3 Seller's Conditions</h3>
                  <p class="section-desc">Conditions set by the seller (read-only)</p>
                  
                  <?php if (!empty($post['seller_conditions_text'])): ?>
                  <div style="background: white; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.5rem; margin-top: 1rem;">
                    <div class="form-row">
                      <div class="form-group full">
                        <label style="font-weight: 600; color: #374151; margin-bottom: 8px;">Condition Description</label>
                        <div style="padding: 12px 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; font-size: 14px; color: #374151; line-height: 1.6; white-space: pre-wrap; min-height: 80px;">
                          <?= htmlspecialchars($post['seller_conditions_text']) ?>
                        </div>
                      </div>
                    </div>
                    
                    <?php if (!empty($post['seller_conditions_deadline'])): ?>
                    <div class="form-row" style="margin-top: 1rem;">
                      <div class="form-group">
                        <label style="font-weight: 600; color: #374151; margin-bottom: 8px;">Condition Deadline</label>
                        <div style="padding: 12px 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; font-size: 14px; color: #374151;">
                          <?= htmlspecialchars(date('F j, Y g:i A', strtotime($post['seller_conditions_deadline']))) ?>
                        </div>
                      </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Acknowledgment Checkbox -->
                    <div class="form-row" style="margin-top: 1.5rem;">
                      <div class="form-group full">
                        <label class="checkbox-label" style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer;">
                          <input type="checkbox" id="acknowledge_seller_conditions" name="acknowledge_seller_conditions" value="yes" style="margin-top: 4px; width: 18px; height: 18px; cursor: pointer;">
                          <span style="flex: 1; font-size: 14px; line-height: 1.5; color: #374151;">
                            I acknowledge that I have read and understood the seller's conditions listed above.
                          </span>
                        </label>
                      </div>
                    </div>
                  </div>
                  
                  <?php else: ?>
                  <div style="background: white; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.5rem; margin-top: 1rem;">
                    <div style="padding: 1.5rem; text-align: center; background: #FAFAFA; border: 1px dashed #D1D5DB; border-radius: 4px; color: #6B7280; font-style: italic;">
                      No seller conditions specified
                    </div>
                  </div>
                  <?php endif; ?>
                </div>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 4: Property Items (already covered in Step 1, but additional details) -->
              <div class="step-content" data-step="4">
                <div class="step-header">
                  <h2>Step 4: Additional Property Details</h2>
                  <p>Enter additional property-related information</p>
                </div>

                <div class="form-section-box">
                  <h3>5. Land Title</h3>
                  
                  <?php if (!empty($land_title_docs)): ?>
                  <p class="section-desc">Seller has provided a copy of the Land Title.</p>
                  
                  <div class="form-row" style="margin-top: 20px;">
                    <div class="form-group full">
                      <label style="margin-bottom: 12px; font-weight: 600; color: #374151;">Uploaded Documents</label>
                      <div class="document-badges-container" style="display: flex; flex-wrap: wrap; gap: 12px;">
                        <?php foreach ($land_title_docs as $doc): ?>
                          <?php
                          // Build file path
                          $file_path = $doc['file_path'];
                          if (!empty($file_path) && !str_starts_with($file_path, 'http') && !str_starts_with($file_path, '/')) {
                              $file_path = '../../' . ltrim($file_path, './');
                          } elseif (str_starts_with($file_path, '/')) {
                              $file_path = '../..' . $file_path;
                          }
                          ?>
                          <div class="document-badge" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; background: #f0f9ff; border: 1px solid #bfdbfe; border-radius: 8px; font-size: 14px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #1e40af; flex-shrink: 0;">
                              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                              <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span style="color: #1e40af; font-weight: 500; flex: 1; min-width: 0;"><?= htmlspecialchars($doc['original_filename']) ?></span>
                            <a href="<?= htmlspecialchars($file_path) ?>" 
                               target="_blank" 
                               style="display: inline-flex; align-items: center; gap: 4px; padding: 4px 8px; background: #1e40af; color: white; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: 500; transition: background 0.2s;"
                               onmouseover="this.style.background='#1e3a8a';"
                               onmouseout="this.style.background='#1e40af';">
                              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                <circle cx="12" cy="12" r="3"/>
                              </svg>
                              View
                            </a>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>
                  
                  <!-- Standard Encumbrances Checkbox -->
                  <div class="form-row" style="margin-top: 24px;">
                    <div class="form-group full">
                      <label style="display: flex; align-items: center; gap: 12px; cursor: pointer; font-size: 14px; color: #374151; font-weight: 500;">
                        <input type="checkbox" 
                               name="acknowledge_standard_encumbrances" 
                               id="acknowledge_standard_encumbrances"
                               value="1"
                               <?= isset($draft_data['acknowledge_standard_encumbrances']) && $draft_data['acknowledge_standard_encumbrances'] == '1' ? 'checked' : '' ?>
                               style="width: 20px; height: 20px; cursor: pointer; accent-color: #1e40af;">
                        <span>I acknowledge and agree to assume standard encumbrances.</span>
                      </label>
                    </div>
                  </div>
                  
                  <?php else: ?>
                  <!-- No Land Title documents uploaded -->
                  <p class="section-desc">Land Title documents will be provided by the seller.</p>
                  <div class="form-row" style="margin-top: 20px;">
                    <div class="form-group full">
                      <div style="padding: 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; color: #6b7280; font-size: 14px;">
                        <strong>Note:</strong> No Land Title document has been uploaded yet. The seller will provide this document later.
                      </div>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>


                <div class="form-section-box">
                  <h3>7. Dower Rights</h3>
                  <p class="section-desc">Does the seller's spouse have dower rights to the property?</p>
                  
                  <div class="form-row">
                    <div class="form-group">
                      <label>Dower Rights Apply? *</label>
                      <?php if ($dower_rights_locked): ?>
                        <select name="dower_rights_apply" id="dowerRightsApply" 
                                onchange="toggleDowerDetails(this.value)" required disabled
                                style="background-color: #f3f4f6; cursor: not-allowed;">
                          <option value="no" <?= $dower_rights_value == 'no' ? 'selected' : '' ?>>No - Not Applicable</option>
                          <option value="yes" <?= $dower_rights_value == 'yes' ? 'selected' : '' ?>>Yes - Applicable</option>
                        </select>
                        <input type="hidden" name="dower_rights_apply" value="<?= htmlspecialchars($dower_rights_value) ?>">
                        <span class="form-hint" style="color: #6b7280; font-style: italic;">
                          <?php if ($seller_marital_status === 'married'): ?>
                            ✓ Automatically set to "Yes" based on seller's marital status (Married)
                          <?php else: ?>
                            ✓ Automatically set to "No" based on seller's marital status (<?= ucfirst($seller_marital_status) ?>)
                          <?php endif; ?>
                        </span>
                      <?php else: ?>
                      <select name="dower_rights_apply" id="dowerRightsApply" 
                              onchange="toggleDowerDetails(this.value)" required>
                        <option value="no" <?= ($draft_data['dower_rights_apply'] ?? 'no') == 'no' ? 'selected' : '' ?>>No - Not Applicable</option>
                        <option value="yes" <?= ($draft_data['dower_rights_apply'] ?? '') == 'yes' ? 'selected' : '' ?>>Yes - Applicable</option>
                      </select>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div id="dower-details" style="display: <?php 
                    $show_dower = false;
                    if ($dower_rights_locked) {
                      $show_dower = ($dower_rights_value == 'yes');
                    } else {
                      $show_dower = (($draft_data['dower_rights_apply'] ?? 'no') == 'yes');
                    }
                    echo $show_dower ? 'block' : 'none';
                  ?>">
                    <div class="info-box warning">
                      <p><strong>Important:</strong> If dower rights apply, the seller's spouse must sign the Dower Consent and Acknowledgment form.</p>
                    </div>
                    <div class="form-row">
                      <div class="form-group">
                        <label>Dower Consent Form Due Date *</label>
                        <input type="date" name="dower_consent_date" 
                               value="<?= $draft_data['dower_consent_date'] ?? '' ?>" 
                               min="<?= date('Y-m-d') ?>">
                        <span class="form-hint">Form submission deadline</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>10. Closing Process</h3>
                  
                  <?php if (!empty($rpr_docs)): ?>
                  <p class="section-desc">Seller has provided a copy of the Real Property Report (RPR).</p>
                  
                  <div class="form-row" style="margin-top: 20px;">
                    <div class="form-group full">
                      <label style="margin-bottom: 12px; font-weight: 600; color: #374151;">Uploaded Documents</label>
                      <div class="document-badges-container" style="display: flex; flex-wrap: wrap; gap: 12px;">
                        <?php foreach ($rpr_docs as $doc): ?>
                          <?php
                          // Build file path
                          $file_path = $doc['file_path'];
                          if (!empty($file_path) && !str_starts_with($file_path, 'http') && !str_starts_with($file_path, '/')) {
                              $file_path = '../../' . ltrim($file_path, './');
                          } elseif (str_starts_with($file_path, '/')) {
                              $file_path = '../..' . $file_path;
                          }
                          ?>
                          <div class="document-badge" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; background: #f0f9ff; border: 1px solid #bfdbfe; border-radius: 8px; font-size: 14px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #1e40af; flex-shrink: 0;">
                              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                              <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span style="color: #1e40af; font-weight: 500; flex: 1; min-width: 0;"><?= htmlspecialchars($doc['original_filename']) ?></span>
                            <a href="<?= htmlspecialchars($file_path) ?>" 
                               target="_blank" 
                               style="display: inline-flex; align-items: center; gap: 4px; padding: 4px 8px; background: #1e40af; color: white; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: 500; transition: background 0.2s;"
                               onmouseover="this.style.background='#1e3a8a';"
                               onmouseout="this.style.background='#1e40af';">
                              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12S5 4 12 4s11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                <circle cx="12" cy="12" r="3"/>
                              </svg>
                              View
                            </a>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>
                  
                  <!-- RPR Acknowledgment Checkbox -->
                  <div class="form-row" style="margin-top: 24px;">
                    <div class="form-group full">
                      <label style="display: flex; align-items: center; gap: 12px; cursor: pointer; font-size: 14px; color: #374151; font-weight: 500;">
                        <input type="checkbox" 
                               name="acknowledge_rpr" 
                               id="acknowledge_rpr"
                               value="1"
                               <?= isset($draft_data['acknowledge_rpr']) && $draft_data['acknowledge_rpr'] == '1' ? 'checked' : '' ?>
                               style="width: 20px; height: 20px; cursor: pointer; accent-color: #1e40af;">
                        <span>I acknowledge that I have reviewed the Real Property Report (RPR).</span>
                      </label>
                    </div>
                  </div>
                  
                  <?php else: ?>
                  <!-- No RPR documents uploaded -->
                  <p class="section-desc">Real Property Report (RPR) documents will be provided by the seller during the closing process.</p>
                  <div class="form-row" style="margin-top: 20px;">
                    <div class="form-group full">
                      <div style="padding: 16px; background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; color: #6b7280; font-size: 14px;">
                        <strong>Note:</strong> No RPR document has been uploaded yet. The seller will provide this document during the closing process.
                      </div>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 5: Attachments & Additional Terms -->
              <div class="step-content" data-step="5">
                <div class="step-header">
                  <h2>Step 5: Attachments & Additional Terms</h2>
                  <p>Set attachments and additional conditions</p>
                </div>

                <div class="form-section-box">
                  <h3>9.1 Attachments</h3>
                  <p class="section-desc">Select schedules to attach to the contract</p>
                  
                  <!-- Navigation Buttons -->
                  <div class="attachment-nav-buttons">
                    <!-- Hidden inputs for attachment fields -->
                    <input type="hidden" name="attachment_financing" value="<?= ($draft_data['attachment_financing'] ?? '') == 'yes' ? 'yes' : 'no' ?>">
                    <input type="hidden" name="attachment_manufactured_home" value="<?= ($draft_data['attachment_manufactured_home'] ?? '') == 'yes' ? 'yes' : 'no' ?>">
                    <input type="hidden" name="attachment_addendum" value="<?= ($draft_data['attachment_addendum'] ?? '') == 'yes' ? 'yes' : 'no' ?>">
                    
                    <label class="attachment-nav-btn">
                      <input type="checkbox" name="attachment_financing_checkbox" 
                             id="attachment_financing_checkbox"
                             onchange="toggleAttachmentSchedule('financing', this.checked)">
                      <span>Financing Schedule</span>
                    </label>
                    
                    <label class="attachment-nav-btn">
                      <input type="checkbox" name="attachment_manufactured_home_checkbox" 
                             id="attachment_manufactured_home_checkbox"
                             onchange="toggleAttachmentSchedule('manufactured_home', this.checked)">
                      <span>Manufactured Home Schedule</span>
                    </label>
                    
                    <label class="attachment-nav-btn">
                      <input type="checkbox" name="attachment_addendum_checkbox" 
                             id="attachment_addendum_checkbox"
                             onchange="toggleAttachmentSchedule('addendum', this.checked)">
                      <span>Addendum</span>
                    </label>
                  </div>

                  <!-- Financing Schedule Form Fields -->
                  <div id="financing_schedule_details" class="attachment-schedule-details" style="display: none;">
                    <h4 style="margin-top: 0; margin-bottom: 16px; color: #374151;">Financing Schedule Details</h4>
                    
                    <!-- Financing Type -->
                  <div class="form-row">
                    <div class="form-group full">
                        <label>Financing Type *</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                    <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_type[]" value="seller_financing" 
                                   <?= (isset($draft_data['financing_schedule_type']) && (is_array($draft_data['financing_schedule_type']) ? in_array('seller_financing', $draft_data['financing_schedule_type']) : $draft_data['financing_schedule_type'] == 'seller_financing')) ? 'checked' : '' ?>>
                            <span>Seller Financing</span>
                    </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_type[]" value="mortgage_assumption"
                                   <?= (isset($draft_data['financing_schedule_type']) && (is_array($draft_data['financing_schedule_type']) ? in_array('mortgage_assumption', $draft_data['financing_schedule_type']) : $draft_data['financing_schedule_type'] == 'mortgage_assumption')) ? 'checked' : '' ?>>
                            <span>Mortgage Assumption</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_type[]" value="other_value" id="financing_type_other"
                                   <?= (isset($draft_data['financing_schedule_type']) && (is_array($draft_data['financing_schedule_type']) ? in_array('other_value', $draft_data['financing_schedule_type']) : $draft_data['financing_schedule_type'] == 'other_value')) ? 'checked' : '' ?>>
                            <span>Other Value</span>
                          </label>
                          <div id="financing_type_other_desc_wrapper" style="display: none; margin-left: 24px;">
                            <input type="text" name="financing_schedule_type_other_desc" 
                                   id="financing_schedule_type_other_desc"
                                   value="<?= htmlspecialchars($draft_data['financing_schedule_type_other_desc'] ?? '') ?>" 
                                   placeholder="Description: ________">
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Principal -->
                    <div class="form-row">
                      <div class="form-group">
                        <label>Principal (Loan Principal)</label>
                        <div class="input-with-prefix">
                          <span class="prefix">$</span>
                          <input type="number" name="financing_schedule_principal" 
                                 id="financing_schedule_principal"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_principal'] ?? '') ?>" 
                                 placeholder="0.00" step="0.01" min="0">
                        </div>
                      </div>
                    </div>

                    <!-- Interest Rate -->
                    <div class="form-row">
                      <div class="form-group">
                        <label>Interest Rate (Annual Interest %)</label>
                        <div class="input-with-suffix">
                          <input type="number" name="financing_schedule_interest_rate" 
                                 id="financing_schedule_interest_rate"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_interest_rate'] ?? '') ?>" 
                                 placeholder="0.00" step="0.01" min="0" max="100">
                          <span class="suffix">%</span>
                        </div>
                      </div>
                      <div class="form-group">
                        <label>Interest Rate Type</label>
                        <div style="display: flex; gap: 16px; align-items: center; margin-top: 8px;">
                    <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_interest_rate_type" value="fixed"
                                   <?= ($draft_data['financing_schedule_interest_rate_type'] ?? '') == 'fixed' ? 'checked' : '' ?>>
                            <span>Fixed</span>
                    </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_interest_rate_type" value="variable"
                                   <?= ($draft_data['financing_schedule_interest_rate_type'] ?? '') == 'variable' ? 'checked' : '' ?>>
                            <span>Variable</span>
                          </label>
                        </div>
                      </div>
                    </div>

                    <div class="form-row">
                      <div class="form-group full">
                        <label>Interest Rate Basis</label>
                        <input type="text" name="financing_schedule_interest_rate_basis" 
                               id="financing_schedule_interest_rate_basis"
                               value="<?= htmlspecialchars($draft_data['financing_schedule_interest_rate_basis'] ?? '') ?>" 
                               placeholder="Basis: ________">
                      </div>
                    </div>

                    <!-- Amortization -->
                    <div class="form-row">
                      <div class="form-group">
                        <label>Amortization (Years)</label>
                        <input type="number" name="financing_schedule_amortization_years" 
                               id="financing_schedule_amortization_years"
                               value="<?= htmlspecialchars($draft_data['financing_schedule_amortization_years'] ?? '') ?>" 
                               placeholder="Years" min="1">
                      </div>
                    </div>

                    <!-- Term -->
                    <div class="form-row">
                      <div class="form-group">
                        <label>Term (Maturity)</label>
                        <div style="display: flex; gap: 12px; align-items: center;">
                          <input type="number" name="financing_schedule_term" 
                                 id="financing_schedule_term"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_term'] ?? '') ?>" 
                                 placeholder="0" min="1" style="flex: 1;">
                          <select name="financing_schedule_term_unit" id="financing_schedule_term_unit" class="form-input" style="flex: 1;">
                            <option value="years" <?= ($draft_data['financing_schedule_term_unit'] ?? '') == 'years' ? 'selected' : '' ?>>Years</option>
                            <option value="months" <?= ($draft_data['financing_schedule_term_unit'] ?? '') == 'months' ? 'selected' : '' ?>>Months</option>
                          </select>
                        </div>
                      </div>
                    </div>

                    <!-- Payment Schedule -->
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Payment Schedule</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                    <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_payment_schedule" value="monthly"
                                   <?= ($draft_data['financing_schedule_payment_schedule'] ?? '') == 'monthly' ? 'checked' : '' ?>>
                            <span>Monthly</span>
                    </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_payment_schedule" value="bi_weekly"
                                   <?= ($draft_data['financing_schedule_payment_schedule'] ?? '') == 'bi_weekly' ? 'checked' : '' ?>>
                            <span>Bi-weekly</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_payment_schedule" value="other" id="payment_schedule_other"
                                   <?= ($draft_data['financing_schedule_payment_schedule'] ?? '') == 'other' ? 'checked' : '' ?>>
                            <span>Other</span>
                          </label>
                          <div id="payment_schedule_other_wrapper" style="display: none; margin-left: 24px;">
                            <input type="text" name="financing_schedule_payment_schedule_other" 
                                   id="financing_schedule_payment_schedule_other"
                                   value="<?= htmlspecialchars($draft_data['financing_schedule_payment_schedule_other'] ?? '') ?>" 
                                   placeholder="Other: ________">
                          </div>
                        </div>
                      </div>
                  </div>

                    <!-- First Payment Date -->
                    <div class="form-row">
                      <div class="form-group">
                        <label>First Payment Date</label>
                        <input type="date" name="financing_schedule_first_payment_date" 
                               id="financing_schedule_first_payment_date"
                               value="<?= htmlspecialchars($draft_data['financing_schedule_first_payment_date'] ?? '') ?>">
                      </div>
                    </div>

                    <!-- Prepayment Privilege -->
                  <div class="form-row">
                    <div class="form-group full">
                        <label>Prepayment Privilege</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_prepayment_privilege" value="none"
                                   <?= ($draft_data['financing_schedule_prepayment_privilege'] ?? '') == 'none' ? 'checked' : '' ?>>
                            <span>None</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_prepayment_privilege" value="up_to_percent" id="prepayment_up_to"
                                   <?= ($draft_data['financing_schedule_prepayment_privilege'] ?? '') == 'up_to_percent' ? 'checked' : '' ?>>
                            <span>Up to <input type="number" name="financing_schedule_prepayment_percent" 
                                                 id="financing_schedule_prepayment_percent"
                                                 value="<?= htmlspecialchars($draft_data['financing_schedule_prepayment_percent'] ?? '') ?>" 
                                                 placeholder="%" step="0.01" min="0" max="100" style="width: 80px; margin: 0 4px;">% annually</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_prepayment_privilege" value="other" id="prepayment_other"
                                   <?= ($draft_data['financing_schedule_prepayment_privilege'] ?? '') == 'other' ? 'checked' : '' ?>>
                            <span>Other</span>
                          </label>
                          <div id="prepayment_other_wrapper" style="display: none; margin-left: 24px;">
                            <input type="text" name="financing_schedule_prepayment_other" 
                                   id="financing_schedule_prepayment_other"
                                   value="<?= htmlspecialchars($draft_data['financing_schedule_prepayment_other'] ?? '') ?>" 
                                   placeholder="Other: ________">
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Security -->
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Security (Collateral)</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_security[]" value="first_mortgage"
                                   <?= (isset($draft_data['financing_schedule_security']) && (is_array($draft_data['financing_schedule_security']) ? in_array('first_mortgage', $draft_data['financing_schedule_security']) : $draft_data['financing_schedule_security'] == 'first_mortgage')) ? 'checked' : '' ?>>
                            <span>First Mortgage</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_security[]" value="second_mortgage"
                                   <?= (isset($draft_data['financing_schedule_security']) && (is_array($draft_data['financing_schedule_security']) ? in_array('second_mortgage', $draft_data['financing_schedule_security']) : $draft_data['financing_schedule_security'] == 'second_mortgage')) ? 'checked' : '' ?>>
                            <span>Second Mortgage</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_security[]" value="assignment_of_rents"
                                   <?= (isset($draft_data['financing_schedule_security']) && (is_array($draft_data['financing_schedule_security']) ? in_array('assignment_of_rents', $draft_data['financing_schedule_security']) : $draft_data['financing_schedule_security'] == 'assignment_of_rents')) ? 'checked' : '' ?>>
                            <span>Assignment of Rents</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_security[]" value="other" id="security_other"
                                   <?= (isset($draft_data['financing_schedule_security']) && (is_array($draft_data['financing_schedule_security']) ? in_array('other', $draft_data['financing_schedule_security']) : $draft_data['financing_schedule_security'] == 'other')) ? 'checked' : '' ?>>
                            <span>Other</span>
                          </label>
                          <div id="security_other_wrapper" style="display: none; margin-left: 24px;">
                            <input type="text" name="financing_schedule_security_other" 
                                   id="financing_schedule_security_other"
                                   value="<?= htmlspecialchars($draft_data['financing_schedule_security_other'] ?? '') ?>" 
                                   placeholder="Other: ________">
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Due on Sale -->
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Due on Sale</label>
                        <div style="display: flex; gap: 16px; align-items: center;">
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_due_on_sale" value="yes"
                                   <?= ($draft_data['financing_schedule_due_on_sale'] ?? '') == 'yes' ? 'checked' : '' ?>>
                            <span>Yes</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="radio" name="financing_schedule_due_on_sale" value="no"
                                   <?= ($draft_data['financing_schedule_due_on_sale'] ?? '') == 'no' ? 'checked' : '' ?>>
                            <span>No</span>
                          </label>
                        </div>
                      </div>
                    </div>

                    <!-- Assumption Only Section -->
                    <div class="form-section-box" style="margin-top: 20px; padding: 15px; background: #fff; border: 1px solid #e5e7eb;">
                      <h4 style="margin-top: 0; margin-bottom: 16px; color: #374151;">Mortgage Assumption Only</h4>
                      
                      <div class="form-row">
                        <div class="form-group full">
                          <label>Current Lender</label>
                          <input type="text" name="financing_schedule_current_lender" 
                                 id="financing_schedule_current_lender"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_current_lender'] ?? '') ?>" 
                                 placeholder="Current Lender: ___________________">
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group full">
                          <label>Current Rate/Term</label>
                          <input type="text" name="financing_schedule_current_rate_term" 
                                 id="financing_schedule_current_rate_term"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_current_rate_term'] ?? '') ?>" 
                                 placeholder="Current Rate/Term: ________________">
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group">
                          <label>Lender Consent Deadline</label>
                          <input type="date" name="financing_schedule_lender_consent_deadline" 
                                 id="financing_schedule_lender_consent_deadline"
                                 value="<?= htmlspecialchars($draft_data['financing_schedule_lender_consent_deadline'] ?? '') ?>">
                        </div>
                      </div>
                    </div>

                    <!-- Conditions Precedent -->
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Conditions Precedent</label>
                        <p style="font-size: 13px; color: #666; margin-bottom: 8px;">
                          "This schedule is conditional upon Buyer obtaining lender/holder consent (if required) on or before [date]. Failing which, the deposit shall be returned in full and this contract shall be null and void."
                        </p>
                        <input type="date" name="financing_schedule_conditions_precedent_date" 
                               id="financing_schedule_conditions_precedent_date"
                               value="<?= htmlspecialchars($draft_data['financing_schedule_conditions_precedent_date'] ?? '') ?>">
                      </div>
                    </div>

                    <!-- Documents to be Provided by Seller -->
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Documents to be Provided by Seller</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_documents_provided[]" value="current_mortgage_statement"
                                   <?= (isset($draft_data['financing_schedule_documents_provided']) && (is_array($draft_data['financing_schedule_documents_provided']) ? in_array('current_mortgage_statement', $draft_data['financing_schedule_documents_provided']) : false)) ? 'checked' : '' ?>>
                            <span>Current Mortgage Statement</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_documents_provided[]" value="payout_assumption_letter"
                                   <?= (isset($draft_data['financing_schedule_documents_provided']) && (is_array($draft_data['financing_schedule_documents_provided']) ? in_array('payout_assumption_letter', $draft_data['financing_schedule_documents_provided']) : false)) ? 'checked' : '' ?>>
                            <span>Payout/Assumption Letter</span>
                          </label>
                          <label class="checkbox-label">
                            <input type="checkbox" name="financing_schedule_documents_provided[]" value="other" id="documents_other"
                                   <?= (isset($draft_data['financing_schedule_documents_provided']) && (is_array($draft_data['financing_schedule_documents_provided']) ? in_array('other', $draft_data['financing_schedule_documents_provided']) : false)) ? 'checked' : '' ?>>
                            <span>Other</span>
                          </label>
                          <div id="documents_other_wrapper" style="display: none; margin-left: 24px;">
                            <input type="text" name="financing_schedule_documents_provided_other" 
                                   id="financing_schedule_documents_provided_other"
                                   value="<?= htmlspecialchars($draft_data['financing_schedule_documents_provided_other'] ?? '') ?>" 
                                   placeholder="Other: ________">
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- PDF Default Text -->
                    <div class="form-row">
                      <div class="form-group full">
                        <p style="font-size: 13px; color: #666; font-style: italic; margin-top: 20px; padding: 15px; background: #f0f0f0; border-left: 4px solid #3b82f6;">
                          <strong>PDF Default Text (Auto-generated):</strong><br>
                          "Financing Schedule attached and forms part of the contract. The parties agree to the terms above including principal, interest, amortization, payment schedule, security, and (if applicable) lender consent for assumption."
                        </p>
                      </div>
                    </div>
                    <div class="attachment-schedule-actions">
                      <div class="schedule-status-indicator" id="financing_status_indicator" style="display: none;">
                        <span class="status-badge saved">Saved</span>
                      </div>
                      <button type="button" class="btn-save-schedule" id="financing_save_btn" onclick="saveAttachmentSchedule('financing')">
                        <span class="btn-text-primary">Save</span>
                        <span class="btn-text-secondary" style="display: none;">Save Changes</span>
                      </button>
                    </div>
                  </div>

                  <!-- Manufactured Home Schedule Form Fields -->
                  <div id="manufactured_home_schedule_details" class="attachment-schedule-details" style="display: none;">
                    <h4 style="margin-top: 0; margin-bottom: 16px; color: #374151;">Manufactured Home Schedule Details</h4>
                    <div class="form-row">
                      <div class="form-group full">
                        <p style="color: #666; font-style: italic;">Manufactured home schedule form will be implemented here.</p>
                      </div>
                    </div>
                    <div class="attachment-schedule-actions">
                      <div class="schedule-status-indicator" id="manufactured_home_status_indicator" style="display: none;">
                        <span class="status-badge saved">Saved</span>
                      </div>
                      <button type="button" class="btn-save-schedule" id="manufactured_home_save_btn" onclick="saveAttachmentSchedule('manufactured_home')">
                        <span class="btn-text-primary">Save</span>
                        <span class="btn-text-secondary" style="display: none;">Save Changes</span>
                      </button>
                    </div>
                  </div>

                  <!-- Addendum Form Fields -->
                  <div id="addendum_schedule_details" class="attachment-schedule-details" style="display: none;">
                    <h4 style="margin-top: 0; margin-bottom: 16px; color: #374151;">Addendum Details</h4>
                    <div class="form-row">
                      <div class="form-group full">
                        <p style="color: #666; font-style: italic;">Addendum form will be implemented here.</p>
                      </div>
                    </div>
                    <div class="attachment-schedule-actions">
                      <div class="schedule-status-indicator" id="addendum_status_indicator" style="display: none;">
                        <span class="status-badge saved">Saved</span>
                      </div>
                      <button type="button" class="btn-save-schedule" id="addendum_save_btn" onclick="saveAttachmentSchedule('addendum')">
                        <span class="btn-text-primary">Save</span>
                        <span class="btn-text-secondary" style="display: none;">Save Changes</span>
                      </button>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>9.2 Additional Terms</h3>
                  <p class="section-desc">Enter additional conditions or special agreements to include in the contract</p>
                  
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Other Terms</label>
                      <textarea name="additional_terms" rows="5" 
                                placeholder="e.g., Specific repair requests, special allocation conditions, etc."><?= htmlspecialchars($draft_data['additional_terms'] ?? '') ?></textarea>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>Message to Seller</h3>
                  <p class="section-desc">Enter a message you would like to send to the seller (optional)</p>
                  
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Personal Message</label>
                      <textarea name="message" rows="4" 
                                placeholder="e.g., We are very interested in your beautiful home..."><?= htmlspecialchars($draft_data['message'] ?? '') ?></textarea>
                    </div>
                  </div>
                </div>

                <?php if ($show_tenancy_info): ?>
                <div class="form-section-box">
                  <h3>Tenancy Information</h3>
                  <p class="section-desc">Deposit and rent information will be reflected in the statement of adjustments.</p>
                  
                  <?php if ($tenancy_handover === 'vacant_on_closing'): ?>
                  <!-- Vacant Possession Type -->
                  <div class="form-group" style="margin-top: 20px;">
                    <label class="form-label" style="font-weight: 600;">Handover Type</label>
                    <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #10b981;">
                          <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span style="font-weight: 600; color: #1f2937;">Vacant possession on closing</span>
                      </div>
                      <div style="margin-top: 12px; padding: 12px; background: #fef2f2; border-radius: 6px; border-left: 4px solid #dc2626;">
                        <span style="font-size: 13px; color: #991b1b; font-weight: 600;">
                          ⚠️ Legal notice to terminate required. Notice must be uploaded before conditions removal.
                        </span>
                      </div>
                    </div>
                  </div>
                  
                  <?php if ($tenancy_vacant_summary): ?>
                  <div class="form-group" style="margin-top: 20px;">
                    <label class="form-label" style="font-weight: 600;">Vacant Possession Summary</label>
                    <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                      <p style="margin: 0; color: #374151; line-height: 1.6;">
                        <?= htmlspecialchars($tenancy_vacant_summary) ?>
                      </p>
                    </div>
                  </div>
                  <?php endif; ?>
                  
                  <?php elseif ($tenancy_handover === 'assume_on_closing' && $tenancy_lease_data): ?>
                  <!-- Assume Existing Tenancy Type -->
                  <div class="form-group" style="margin-top: 20px;">
                    <label class="form-label" style="font-weight: 600;">Handover Type</label>
                    <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: #3b82f6;">
                          <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                          <circle cx="9" cy="7" r="4"/>
                          <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                          <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                        <span style="font-weight: 600; color: #1f2937;">Buyer assumes existing tenancy</span>
                      </div>
                    </div>
                  </div>
                  
                  <!-- Lease Details -->
                  <div class="form-group" style="margin-top: 20px;">
                    <label class="form-label" style="font-weight: 600;">Lease Details</label>
                    <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                        <?php if (isset($tenancy_lease_data['type'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Lease Type:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            <?= htmlspecialchars($tenancy_lease_data['type'] === 'long' ? 'Long-term lease' : ($tenancy_lease_data['type'] === 'short' ? 'Short-term lease' : $tenancy_lease_data['type'])) ?>
                          </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (isset($tenancy_lease_data['tenant_count'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Number of Tenants:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            <?= htmlspecialchars($tenancy_lease_data['tenant_count']) ?> adult(s)
                          </div>
                        </div>
                        <?php endif; ?>
                      </div>
                      
                      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                        <?php if (isset($tenancy_lease_data['start'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Lease Start Date:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            <?= htmlspecialchars($tenancy_lease_data['start']) ?>
                          </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (isset($tenancy_lease_data['end']) && !empty($tenancy_lease_data['end'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Lease End Date:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            <?= htmlspecialchars($tenancy_lease_data['end']) ?>
                          </div>
                        </div>
                        <?php else: ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Lease End Date:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            Month-to-Month
                          </div>
                        </div>
                        <?php endif; ?>
                      </div>
                      
                      <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                        <?php if (isset($tenancy_lease_data['rent_amount'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Monthly Rent:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            $<?= number_format(floatval($tenancy_lease_data['rent_amount']), 2) ?>
                          </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (isset($tenancy_lease_data['frequency'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Payment Frequency:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            <?= htmlspecialchars(ucfirst($tenancy_lease_data['frequency'])) ?>
                          </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (isset($tenancy_lease_data['deposit'])): ?>
                        <div>
                          <span style="font-size: 13px; color: #6b7280;">Security Deposit:</span>
                          <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                            $<?= number_format(floatval($tenancy_lease_data['deposit']), 2) ?>
                          </div>
                        </div>
                        <?php endif; ?>
                      </div>
                      
                      <!-- Utilities Included -->
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280; display: block; margin-bottom: 8px;">Utilities Included:</span>
                        <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px;">
                          <?php 
                          // Extract utilities includes array
                          $utilities_includes = [];
                          if (isset($tenancy_lease_data['includes']) && is_array($tenancy_lease_data['includes'])) {
                              $utilities_includes = $tenancy_lease_data['includes'];
                          }
                          // Debug: Check if utilities data exists
                          // var_dump($tenancy_lease_data['includes'] ?? 'not set');
                          ?>
                          <label class="checkbox-label" style="margin: 0; pointer-events: none; opacity: 1;">
                            <input type="checkbox" <?= in_array('heat', $utilities_includes, true) ? 'checked' : '' ?> disabled style="cursor: default; width: 20px; height: 20px; accent-color: var(--brand);">
                            <span>Heat</span>
                          </label>
                          <label class="checkbox-label" style="margin: 0; pointer-events: none; opacity: 1;">
                            <input type="checkbox" <?= in_array('water', $utilities_includes, true) ? 'checked' : '' ?> disabled style="cursor: default; width: 20px; height: 20px; accent-color: var(--brand);">
                            <span>Water</span>
                          </label>
                          <label class="checkbox-label" style="margin: 0; pointer-events: none; opacity: 1;">
                            <input type="checkbox" <?= in_array('electricity', $utilities_includes, true) ? 'checked' : '' ?> disabled style="cursor: default; width: 20px; height: 20px; accent-color: var(--brand);">
                            <span>Electricity</span>
                          </label>
                          <label class="checkbox-label" style="margin: 0; pointer-events: none; opacity: 1;">
                            <input type="checkbox" <?= in_array('internet', $utilities_includes, true) ? 'checked' : '' ?> disabled style="cursor: default; width: 20px; height: 20px; accent-color: var(--brand);">
                            <span>Internet</span>
                          </label>
                        </div>
                      </div>
                      
                      <?php if (isset($tenancy_lease_data['deposit_held_by']) && !empty($tenancy_lease_data['deposit_held_by'])): ?>
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280;">Deposit Held By:</span>
                        <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                          <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $tenancy_lease_data['deposit_held_by']))) ?>
                        </div>
                      </div>
                      <?php endif; ?>
                      
                      <?php if (isset($tenancy_lease_data['parking']['stall']) && !empty($tenancy_lease_data['parking']['stall'])): ?>
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280;">Parking Rights:</span>
                        <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                          <?= htmlspecialchars($tenancy_lease_data['parking']['stall']) ?>
                        </div>
                      </div>
                      <?php endif; ?>
                      
                      <?php if (isset($tenancy_lease_data['storage']['locker']) && !empty($tenancy_lease_data['storage']['locker'])): ?>
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280;">Storage/Locker Rights:</span>
                        <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                          <?= htmlspecialchars($tenancy_lease_data['storage']['locker']) ?>
                        </div>
                      </div>
                      <?php endif; ?>
                      
                      <?php if (isset($tenancy_lease_data['pets']) && !empty($tenancy_lease_data['pets'])): ?>
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280;">Pets Policy:</span>
                        <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                          <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $tenancy_lease_data['pets']))) ?>
                        </div>
                      </div>
                      <?php endif; ?>
                      
                      <?php if (isset($tenancy_lease_data['smoking']) && !empty($tenancy_lease_data['smoking'])): ?>
                      <div style="margin-bottom: 16px;">
                        <span style="font-size: 13px; color: #6b7280;">Smoking Policy:</span>
                        <div style="margin-top: 4px; font-weight: 600; color: #1f2937;">
                          <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $tenancy_lease_data['smoking']))) ?>
                        </div>
                      </div>
                      <?php endif; ?>
                      
                      <!-- Buyer Response to Tenancy Request -->
                      <div style="margin-top: 24px; padding-top: 24px; border-top: 2px solid #e5e7eb;">
                        <label class="form-label" style="font-weight: 600; margin-bottom: 16px; display: block;">Buyer's Response to Tenancy Request *</label>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                          <label class="checkbox-label" style="display: flex; align-items: center; gap: 12px; cursor: pointer;">
                            <input type="radio" name="tenancy_buyer_response" value="agree" 
                                   id="tenancy_response_agree"
                                   <?= ($draft_data['tenancy_buyer_response'] ?? '') == 'agree' ? 'checked' : '' ?> required
                                   onchange="handleTenancyResponseChange('agree')">
                            <span>I agree to assume existing tenancy as requested by seller</span>
                          </label>
                          
                          <!-- Seller Docs Deadline Section (shown when "agree" is selected) -->
                          <div id="tenancy_seller_docs_deadline_section" style="display: <?= ($draft_data['tenancy_buyer_response'] ?? '') == 'agree' ? 'block' : 'none' ?>; margin-top: 12px; margin-left: 32px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                            <div class="form-row">
                              <div class="form-group full">
                                <label>Seller Docs Deadline *</label>
                                <div style="display: flex; align-items: center; gap: 12px;">
                                  <span style="font-size: 13px; color: #6b7280;">Acceptance +</span>
                                  <input type="number" name="tenancy_seller_docs_business_days" 
                                         id="tenancy_seller_docs_business_days"
                                         value="<?= htmlspecialchars($draft_data['tenancy_seller_docs_business_days'] ?? '5') ?>"
                                         min="1" max="30" style="width: 80px; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px;">
                                  <span style="font-size: 13px; color: #6b7280;">business days</span>
                                </div>
                              </div>
                            </div>
                          </div>
                          
                          <label class="checkbox-label" style="display: flex; align-items: center; gap: 12px; cursor: pointer;">
                            <input type="radio" name="tenancy_buyer_response" value="vacant" 
                                   id="tenancy_response_vacant"
                                   <?= ($draft_data['tenancy_buyer_response'] ?? '') == 'vacant' ? 'checked' : '' ?> required
                                   onchange="handleTenancyResponseChange('vacant')">
                            <span>I request vacant possession on closing</span>
                          </label>
                          
                          <!-- Vacant Possession Details Section (shown when "vacant" is selected) -->
                          <div id="tenancy_vacant_details_section" style="display: <?= ($draft_data['tenancy_buyer_response'] ?? '') == 'vacant' ? 'block' : 'none' ?>; margin-top: 12px; margin-left: 32px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                            <!-- Vacancy Deadline -->
                            <div class="form-row" style="margin-bottom: 20px;">
                              <div class="form-group full">
                                <label>Vacancy Deadline</label>
                                <div style="padding: 12px; background: white; border-radius: 6px; border: 1px solid #d1d5db;">
                                  <span id="vacancy_deadline_display" style="font-size: 14px; color: #1f2937; font-weight: 500;">
                                    <?php
                                    if (!empty($draft_data['completion_date'])) {
                                      echo date('F j, Y', strtotime($draft_data['completion_date']));
                                    } else {
                                      echo 'Possession Date';
                                    }
                                    ?>
                                  </span>
                                  <input type="hidden" name="tenancy_vacancy_deadline" id="tenancy_vacancy_deadline" value="<?= htmlspecialchars($draft_data['tenancy_vacancy_deadline'] ?? $draft_data['completion_date'] ?? '') ?>">
                                </div>
                                <p style="font-size: 12px; color: #6b7280; margin-top: 4px; font-style: italic;">
                                  Automatically set to Possession Date (Completion Date)
                                </p>
                              </div>
                            </div>
                            
                            <!-- Remedies -->
                            <div class="form-row">
                              <div class="form-group full">
                                <label>Remedies *</label>
                                <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 8px;">
                                  <!-- Extend -->
                                  <label class="checkbox-label" style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer;">
                                    <input type="checkbox" name="tenancy_remedy_extend" value="yes"
                                           id="tenancy_remedy_extend"
                                           <?= ($draft_data['tenancy_remedy_extend'] ?? 'yes') == 'yes' ? 'checked' : '' ?>
                                           onchange="toggleRemedyExtendDetails(this.checked)">
                                    <div style="flex: 1;">
                                      <span>Extend</span>
                                      <div id="remedy_extend_details" style="display: <?= ($draft_data['tenancy_remedy_extend'] ?? 'yes') == 'yes' ? 'block' : 'none' ?>; margin-top: 8px; margin-left: 0;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                          <span style="font-size: 13px; color: #6b7280;">Possession +</span>
                                          <input type="number" name="tenancy_remedy_extend_business_days" 
                                                 id="tenancy_remedy_extend_business_days"
                                                 value="<?= htmlspecialchars($draft_data['tenancy_remedy_extend_business_days'] ?? '5') ?>"
                                                 min="1" max="30" style="width: 80px; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px;">
                                          <span style="font-size: 13px; color: #6b7280;">business days</span>
                                        </div>
                                      </div>
                                    </div>
                                  </label>
                                  
                                  <!-- Holdback -->
                                  <label class="checkbox-label" style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer;">
                                    <input type="checkbox" name="tenancy_remedy_holdback" value="yes"
                                           id="tenancy_remedy_holdback"
                                           <?= ($draft_data['tenancy_remedy_holdback'] ?? 'yes') == 'yes' ? 'checked' : '' ?>
                                           onchange="toggleRemedyHoldbackDetails(this.checked)">
                                    <div style="flex: 1;">
                                      <span>Holdback</span>
                                      <div id="remedy_holdback_details" style="display: <?= ($draft_data['tenancy_remedy_holdback'] ?? 'yes') == 'yes' ? 'block' : 'none' ?>; margin-top: 8px; margin-left: 0;">
                                        <div style="display: flex; gap: 12px; margin-bottom: 8px;">
                                          <input type="text" name="tenancy_remedy_holdback_amount" 
                                                 id="tenancy_remedy_holdback_amount"
                                                 value="<?= htmlspecialchars($draft_data['tenancy_remedy_holdback_amount'] ?? '$5,000 or 0.5%') ?>"
                                                 placeholder="$5,000 or 0.5%"
                                                 style="flex: 1; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px;">
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                          <span style="font-size: 13px; color: #6b7280;">Possession +</span>
                                          <input type="number" name="tenancy_remedy_holdback_release_business_days" 
                                                 id="tenancy_remedy_holdback_release_business_days"
                                                 value="<?= htmlspecialchars($draft_data['tenancy_remedy_holdback_release_business_days'] ?? '7') ?>"
                                                 min="1" max="30" style="width: 80px; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px;">
                                          <span style="font-size: 13px; color: #6b7280;">business days</span>
                                        </div>
                                      </div>
                                    </div>
                                  </label>
                                  
                                  <!-- Terminate -->
                                  <label class="checkbox-label" style="display: flex; align-items: center; gap: 12px; cursor: pointer;">
                                    <input type="checkbox" name="tenancy_remedy_terminate" value="yes"
                                           id="tenancy_remedy_terminate"
                                           <?= ($draft_data['tenancy_remedy_terminate'] ?? 'no') == 'yes' ? 'checked' : '' ?>>
                                    <span>Terminate (Full refund)</span>
                                  </label>
                                </div>
                              </div>
                            </div>
                          </div>
                        </div>
                        
                      </div>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 6: Buyer Information -->
              <div class="step-content" data-step="6">
                <div class="step-header">
                  <h2>Step 6: Buyer Information</h2>
                  <p>Enter buyer and lawyer information</p>
                </div>

                <div class="form-section-box">
                  <h3>Buyer's Contact Information</h3>
                  
                  <div class="form-row">
                    <div class="form-group">
                      <label>Full Name *</label>
                      <input type="text" name="buyer_full_name" 
                             value="<?= htmlspecialchars($draft_data['buyer_full_name'] ?? '') ?>" required>
          </div>
                    <div class="form-group">
                      <label>Phone Number *</label>
                      <input type="tel" name="buyer_phone" 
                             value="<?= htmlspecialchars($draft_data['buyer_phone'] ?? '') ?>" 
                             placeholder="(403) 123-4567" required>
                    </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group">
                      <label>Email *</label>
                      <input type="email" name="buyer_email" 
                             value="<?= htmlspecialchars($draft_data['buyer_email'] ?? '') ?>" required>
          </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group full">
                      <label>Your Current Address (Buyer's Address) *</label>
                      <textarea name="buyer_address" rows="2" 
                                placeholder="Enter your current residential address" required><?= htmlspecialchars($draft_data['buyer_address'] ?? '') ?></textarea>
                      <span class="form-hint">This is your current home address, not the property you're buying</span>
          </div>
                  </div>

                  <!-- Buyer's Marital Status -->
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Marital Status *</label>
                      <?php 
                      // Auto-set buyer marital status based on seller's marital status if seller is divorced
                      $buyer_marital_status_locked = false;
                      $buyer_marital_status_value = $draft_data['buyer_marital_status'] ?? '';
                      
                      if ($seller_marital_status === 'divorced') {
                          $buyer_marital_status_value = 'divorced';
                          $buyer_marital_status_locked = true;
                      }
                      ?>
                      <?php if ($buyer_marital_status_locked): ?>
                        <div class="radio-cards" style="pointer-events: none; opacity: 0.7;">
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="single" <?= $buyer_marital_status_value === 'single' ? 'checked' : '' ?> required>
                            <div class="radio-card-content">
                              <span>Single</span>
                            </div>
                          </label>
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="married" <?= $buyer_marital_status_value === 'married' ? 'checked' : '' ?>>
                            <div class="radio-card-content">
                              <span>Married</span>
                            </div>
                          </label>
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="divorced" <?= $buyer_marital_status_value === 'divorced' ? 'checked' : '' ?>>
                            <div class="radio-card-content">
                              <span>Divorced</span>
                            </div>
                          </label>
                        </div>
                        <input type="hidden" name="buyer_marital_status" value="<?= htmlspecialchars($buyer_marital_status_value) ?>">
                        <span class="form-hint" style="color: #6b7280; font-style: italic; margin-top: 8px; display: block;">
                          ✓ Automatically set to "Divorced" based on seller's marital status
                        </span>
                      <?php else: ?>
                        <div class="radio-cards">
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="single" <?= ($buyer_marital_status_value === 'single' || $buyer_marital_status_value === '') ? 'checked' : '' ?> required>
                            <div class="radio-card-content">
                              <span>Single</span>
                            </div>
                          </label>
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="married" <?= $buyer_marital_status_value === 'married' ? 'checked' : '' ?>>
                            <div class="radio-card-content">
                              <span>Married</span>
                            </div>
                          </label>
                          <label class="radio-card">
                            <input type="radio" name="buyer_marital_status" value="divorced" <?= $buyer_marital_status_value === 'divorced' ? 'checked' : '' ?>>
                            <div class="radio-card-content">
                              <span>Divorced</span>
                            </div>
                          </label>
                        </div>
                        <p class="form-help" style="margin-top: 8px;">
                          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="16" x2="12" y2="12"></line>
                            <line x1="12" y1="8" x2="12.01" y2="8"></line>
                          </svg>
                          This information is required for legal compliance (Dower Act).
                        </p>
                      <?php endif; ?>
          </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>Buyer's Lawyer Information</h3>
                  <p class="section-desc">If you haven't selected a lawyer yet, you can update this later</p>
                  
                  <!-- Selection Mode Toggle -->
                  <div class="lawyer-selection-mode" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                    <label class="checkbox-label" style="display: inline-flex; align-items: center; margin-right: 20px; cursor: pointer;">
                      <input type="radio" name="buyer_lawyer_selection_mode" value="dropdown" <?= (isset($draft_data['buyer_lawyer_id']) && $draft_data['buyer_lawyer_id']) ? 'checked' : '' ?>>
                      <span>Choose from Listleap's verified partner lawyers</span>
                    </label>
                    <label class="checkbox-label" style="display: inline-flex; align-items: center; margin-right: 20px; cursor: pointer;">
                      <input type="radio" name="buyer_lawyer_selection_mode" value="manual" <?= (isset($draft_data['buyer_lawyer_selection_mode']) && $draft_data['buyer_lawyer_selection_mode'] === 'manual' && (!isset($draft_data['buyer_lawyer_id']) || !$draft_data['buyer_lawyer_id'])) ? 'checked' : '' ?>>
                      <span>I already have a lawyer — I'll enter their information manually</span>
                    </label>
                    <label class="checkbox-label" style="display: inline-flex; align-items: center; cursor: pointer;">
                      <input type="radio" name="buyer_lawyer_selection_mode" value="none" <?= (!isset($draft_data['buyer_lawyer_id']) && !isset($draft_data['buyer_lawyer_name']) && !isset($draft_data['buyer_lawyer_selection_mode'])) || (isset($draft_data['buyer_lawyer_selection_mode']) && $draft_data['buyer_lawyer_selection_mode'] === 'none') ? 'checked' : '' ?>>
                      <span>I don't have a lawyer yet — I'll add one later when it's needed.</span>
                    </label>
                  </div>
                  
                  <!-- Lawyer Dropdown -->
                  <div id="buyerLawyerDropdownContainer" style="<?= (!isset($draft_data['buyer_lawyer_id']) || !$draft_data['buyer_lawyer_id'] || (isset($draft_data['buyer_lawyer_selection_mode']) && $draft_data['buyer_lawyer_selection_mode'] !== 'dropdown')) ? 'display: none;' : '' ?>">
                    <div class="form-row">
                      <div class="form-group full">
                        <label>Select Lawyer *</label>
                        <select name="buyer_lawyer_id" id="buyer_lawyer_id" class="form-select">
                          <option value="">-- Select a lawyer --</option>
                          <?php foreach ($lawyers as $lawyer): ?>
                            <option value="<?= $lawyer['lawyer_id'] ?>" 
                                    <?= (isset($draft_data['buyer_lawyer_id']) && $draft_data['buyer_lawyer_id'] == $lawyer['lawyer_id']) ? 'selected' : '' ?>
                                    data-name="<?= htmlspecialchars($lawyer['full_name']) ?>"
                                    data-firm="<?= htmlspecialchars($lawyer['law_firm_name'] ?? '') ?>"
                                    data-email="<?= htmlspecialchars($lawyer['email']) ?>"
                                    data-province="<?= htmlspecialchars($lawyer['province'] ?? '') ?>">
                              <?= htmlspecialchars($lawyer['full_name']) ?> 
                              <?php if (!empty($lawyer['law_firm_name'])): ?>
                                - <?= htmlspecialchars($lawyer['law_firm_name']) ?>
                              <?php endif; ?>
                              <?php if (!empty($lawyer['province'])): ?>
                                (<?= htmlspecialchars($lawyer['province']) ?>)
                              <?php endif; ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>
                    <?php if (isset($draft_data['buyer_lawyer_id']) && $draft_data['buyer_lawyer_id']): ?>
                      <?php
                      $selected_buyer_lawyer = null;
                      foreach ($lawyers as $lawyer) {
                          if ($lawyer['lawyer_id'] == $draft_data['buyer_lawyer_id']) {
                              $selected_buyer_lawyer = $lawyer;
                              break;
                          }
                      }
                      ?>
                      <?php if ($selected_buyer_lawyer): ?>
                        <div class="selected-lawyer-info" style="margin-top: 8px; padding: 12px; background: #e8f4f8; border-radius: 8px; font-size: 13px;">
                          <div><strong><?= htmlspecialchars($selected_buyer_lawyer['full_name']) ?></strong></div>
                          <?php if (!empty($selected_buyer_lawyer['law_firm_name'])): ?>
                            <div>Law Firm: <?= htmlspecialchars($selected_buyer_lawyer['law_firm_name']) ?></div>
                          <?php endif; ?>
                          <div>Email: <?= htmlspecialchars($selected_buyer_lawyer['email']) ?></div>
                          <?php if (!empty($selected_buyer_lawyer['province'])): ?>
                            <div>Province: <?= htmlspecialchars($selected_buyer_lawyer['province']) ?></div>
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                  
                  <!-- Manual Input -->
                  <div id="buyerLawyerManualContainer" style="<?= ((isset($draft_data['buyer_lawyer_id']) && $draft_data['buyer_lawyer_id']) || (isset($draft_data['buyer_lawyer_selection_mode']) && $draft_data['buyer_lawyer_selection_mode'] === 'none')) ? 'display: none;' : '' ?>">
                  <div class="form-row">
                    <div class="form-group">
                      <label>Lawyer Name</label>
                        <input type="text" name="buyer_lawyer_name" id="buyer_lawyer_name"
                             value="<?= htmlspecialchars($draft_data['buyer_lawyer_name'] ?? '') ?>">
          </div>
                    <div class="form-group">
                      <label>Law Firm</label>
                        <input type="text" name="buyer_lawyer_firm" id="buyer_lawyer_firm"
                             value="<?= htmlspecialchars($draft_data['buyer_lawyer_firm'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group">
                      <label>Lawyer Phone</label>
                        <input type="tel" name="buyer_lawyer_phone" id="buyer_lawyer_phone"
                             value="<?= htmlspecialchars($draft_data['buyer_lawyer_phone'] ?? '') ?>">
          </div>
                    <div class="form-group">
                      <label>Lawyer Email</label>
                        <input type="email" name="buyer_lawyer_email" id="buyer_lawyer_email"
                             value="<?= htmlspecialchars($draft_data['buyer_lawyer_email'] ?? '') ?>">
                    </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group full">
                      <label>Lawyer Address</label>
                        <textarea name="buyer_lawyer_address" id="buyer_lawyer_address" rows="2"><?= htmlspecialchars($draft_data['buyer_lawyer_address'] ?? '') ?></textarea>
                      </div>
          </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>14. Authorization</h3>
                  <p class="section-desc">Designate an agent to receive notifications (optional)</p>
                  
                  <div class="form-row">
                    <div class="form-group full">
                      <label>Authorized Representative</label>
                      <input type="text" name="buyer_authorized_representative" 
                             value="<?= htmlspecialchars($draft_data['buyer_authorized_representative'] ?? '') ?>" 
                             placeholder="e.g., Real estate agent name">
                      <span class="form-hint">Leave blank to receive all notifications directly</span>
          </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>17. Offer Validity</h3>
                  
                  <div class="form-row">
                    <div class="form-group">
                      <label>Offer Valid Until *</label>
                      <input type="datetime-local" name="offer_open_until" 
                             value="<?= $draft_data['offer_open_until'] ?? date('Y-m-d\TH:i', strtotime('+48 hours')) ?>" 
                             min="<?= date('Y-m-d\TH:i') ?>" required>
                      <span class="form-hint">Typically 24-48 hours</span>
                    </div>
                  </div>
                </div>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="button" class="btn-primary" onclick="nextStep()">Next →</button>
                </div>
              </div>

              <!-- STEP 7: Review & Signature -->
              <div class="step-content" data-step="7">
                <div class="step-header">
                  <h2>Step 7: Review & Submit</h2>
                  <p>Review all information and sign</p>
                </div>

                <div class="review-summary">
                  <h3>Contract Summary</h3>
                  
                  <div class="summary-section">
                    <h4>Property Information</h4>
                    <div class="summary-item">
                      <span class="summary-label">Address:</span>
                      <span class="summary-value" id="review-address">-</span>
          </div>
                    <div class="summary-item">
                      <span class="summary-label">Municipality:</span>
                      <span class="summary-value" id="review-municipality">-</span>
          </div>
          </div>
          
                  <div class="summary-section">
                    <h4>Price Information</h4>
                    <div class="summary-item">
                      <span class="summary-label">Offer Amount:</span>
                      <span class="summary-value highlight" id="review-price">$0</span>
              </div>
                    <div class="summary-item">
                      <span class="summary-label">First Deposit:</span>
                      <span class="summary-value" id="review-deposit1">$0</span>
            </div>
                    <div class="summary-item">
                      <span class="summary-label">Completion Date:</span>
                      <span class="summary-value" id="review-completion">-</span>
                    </div>
          </div>
          
                  <div class="summary-section">
                    <h4>Conditions</h4>
                    <div id="review-conditions">
                      <p class="text-muted">No conditions</p>
                    </div>
                  </div>
          </div>
          
                <div class="form-section-box">
                  <h3>15. Confirmation of Contract Terms</h3>
                  
                  <div class="info-box warning">
                    <p><strong>Important Legal Confirmation:</strong></p>
                    <p>This contract sets out all rights and obligations. Oral or separate agreements have no legal effect.</p>
                  </div>

                  <div class="form-row">
                    <div class="form-group full">
                      <label class="checkbox-label">
                        <input type="checkbox" name="entire_agreement_confirmed" value="yes" required>
                        <span>I confirm and agree that this contract represents the entire agreement *</span>
          </label>
                    </div>
                  </div>

                  <div class="form-row">
                    <div class="form-group">
                      <label>Your Initials *</label>
                      <input type="text" name="buyer_initials_text" 
                             placeholder="e.g., JD" maxlength="5" required>
                      <span class="form-hint">Initials for Section 15 confirmation</span>
                    </div>
                  </div>
                </div>

                <div class="form-section-box">
                  <h3>Electronic Signature</h3>
                  
                  <div class="signature-area">
                    <label>Sign Below *</label>
                    <canvas id="signatureCanvas" width="600" height="200"></canvas>
                    <div class="signature-actions">
                      <button type="button" class="btn-secondary btn-sm" onclick="clearSignature()">Clear Signature</button>
                    </div>
                    <input type="hidden" name="buyer_signature_data" id="signatureData">
                  </div>

                  <div class="form-row">
                    <div class="form-group">
                      <label>Signed at *</label>
                      <input type="text" name="buyer_signed_location" 
                             placeholder="e.g., Calgary, Alberta" required>
            </div>
          </div>
          
                  <div class="form-row">
                    <div class="form-group full">
                      <label class="checkbox-label">
                        <input type="checkbox" id="agreedToTerms" required>
                        <span>I have read and understood all terms of this Residential Purchase Contract and agree to be legally bound *</span>
          </label>
                    </div>
                  </div>
                </div>

                <div class="step-actions">
                  <button type="button" class="btn-secondary" onclick="prevStep()">← Previous</button>
                  <button type="button" class="btn-secondary" onclick="saveDraft()">Save Draft</button>
                  <button type="submit" class="btn-primary btn-lg" id="submitBtn">
                    Submit Contract →
                  </button>
                </div>
              </div>

            </form>
          </div>
          
          <!-- Right: Summary Sidebar -->
          <div class="summary-sidebar">
            <div class="summary-card sticky">
              <h3>Property Summary</h3>
              
              <?php if (!empty($post['first_image'])): ?>
              <div class="property-image">
                <img src="../../seller_panel/listing/file_upload/<?= htmlspecialchars($post['first_image']) ?>" 
                     alt="Property">
              </div>
              <?php endif; ?>

              <div class="property-details">
                <h4><?= htmlspecialchars($post['title']) ?></h4>
                <p class="property-address"><?= htmlspecialchars($post['address']) ?></p>
                <p class="property-price">$<?= number_format($post['price'], 2) ?></p>
                
                <div class="property-features">
                  <?php if ($post['bedrooms']): ?>
                  <div class="feature">
                    <span class="feature-icon">🛏️</span>
                    <span><?= $post['bedrooms'] ?> Beds</span>
                  </div>
                  <?php endif; ?>
                  
                  <?php if ($post['bathrooms']): ?>
                  <div class="feature">
                    <span class="feature-icon">🚿</span>
                    <span><?= $post['bathrooms'] ?> Baths</span>
                  </div>
                  <?php endif; ?>
                </div>
              </div>

              <div class="summary-divider"></div>

              <div class="offer-progress">
                <h4>Your Progress</h4>
                <div class="progress-item" data-step="1" style="cursor: pointer;" onclick="goToStep(1)">
                  <span>Step 1: Property Info</span>
                  <span class="progress-status" data-step="1">●</span>
                </div>
                <div class="progress-item" data-step="2" style="cursor: pointer;" onclick="goToStep(2)">
                  <span>Step 2: Price & Deposits</span>
                  <span class="progress-status" data-step="2">○</span>
                </div>
                <div class="progress-item" data-step="3" style="cursor: pointer;" onclick="goToStep(3)">
                  <span>Step 3: Conditions</span>
                  <span class="progress-status" data-step="3">○</span>
                </div>
                <div class="progress-item" data-step="4" style="cursor: pointer;" onclick="goToStep(4)">
                  <span>Step 4: Property Details</span>
                  <span class="progress-status" data-step="4">○</span>
                </div>
                <div class="progress-item" data-step="5" style="cursor: pointer;" onclick="goToStep(5)">
                  <span>Step 5: Additional Terms</span>
                  <span class="progress-status" data-step="5">○</span>
                </div>
                <div class="progress-item" data-step="6" style="cursor: pointer;" onclick="goToStep(6)">
                  <span>Step 6: Buyer Info</span>
                  <span class="progress-status" data-step="6">○</span>
                </div>
                <div class="progress-item" data-step="7" style="cursor: pointer;" onclick="goToStep(7)">
                  <span>Step 7: Final Review</span>
                  <span class="progress-status" data-step="7">○</span>
                </div>
              </div>

              <div class="help-section">
                <h4>Need Help?</h4>
                <p>If you need help with the contract, consult with a lawyer or real estate agent.</p>
                <a href="/company/Help_center.php" target="_blank" class="btn-link">Help Center →</a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  
  <script>
    // MapTiler API Key for map tiles (Google Maps style)
    window.MAPTILER_API_KEY = '<?= htmlspecialchars(env('MAPTILER_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
    // Mapbox API Key for address geocoding
    window.MAPBOX_API_KEY = '<?= htmlspecialchars(env('MAPBOX_API_KEY', ''), ENT_QUOTES, 'UTF-8') ?>';
  </script>
  
  <script src="js/make_offer.js"></script>
  <script>
    // Initialize tenancy response handler on page load
    document.addEventListener('DOMContentLoaded', function() {
      // Initialize seller docs deadline section visibility
      const agreeRadio = document.getElementById('tenancy_response_agree');
      if (agreeRadio && agreeRadio.checked) {
        const deadlineSection = document.getElementById('tenancy_seller_docs_deadline_section');
        if (deadlineSection) {
          deadlineSection.style.display = 'block';
        }
      }
      
      // Initialize vacant details section visibility
      const vacantRadio = document.getElementById('tenancy_response_vacant');
      if (vacantRadio && vacantRadio.checked) {
        const vacantSection = document.getElementById('tenancy_vacant_details_section');
        if (vacantSection) {
          vacantSection.style.display = 'block';
          initializeVacantDefaults();
        }
      }
      
      // Update vacancy deadline when completion_date changes
      const completionDateInput = document.querySelector('input[name="completion_date"]');
      if (completionDateInput) {
        completionDateInput.addEventListener('change', function() {
          updateVacancyDeadlineDisplay();
          updateRemedyDefaults();
        });
      }
    });
    
    /**
     * Handle tenancy response radio button change
     */
    function handleTenancyResponseChange(value) {
      const deadlineSection = document.getElementById('tenancy_seller_docs_deadline_section');
      const vacantSection = document.getElementById('tenancy_vacant_details_section');
      const businessDaysInput = document.getElementById('tenancy_seller_docs_business_days');
      
      if (value === 'agree') {
        if (deadlineSection) deadlineSection.style.display = 'block';
        if (vacantSection) {
          vacantSection.style.display = 'none';
          resetVacantRemedies();
        }
      } else if (value === 'vacant') {
        if (deadlineSection) {
          deadlineSection.style.display = 'none';
          // Reset business days to default value
          if (businessDaysInput) {
            businessDaysInput.value = '5';
            const event = new Event('change', { bubbles: true });
            businessDaysInput.dispatchEvent(event);
          }
        }
        if (vacantSection) {
          vacantSection.style.display = 'block';
          initializeVacantDefaults();
        }
      }
    }
    
    /**
     * Reset vacant remedies to defaults
     */
    function resetVacantRemedies() {
      // Reset Extend
      const extendCheckbox = document.getElementById('tenancy_remedy_extend');
      const extendBusinessDaysInput = document.getElementById('tenancy_remedy_extend_business_days');
      if (extendCheckbox) extendCheckbox.checked = false;
      if (extendBusinessDaysInput) extendBusinessDaysInput.value = '5';
      const extendDetails = document.getElementById('remedy_extend_details');
      if (extendDetails) extendDetails.style.display = 'none';
      
      // Reset Holdback
      const holdbackCheckbox = document.getElementById('tenancy_remedy_holdback');
      const holdbackAmountInput = document.getElementById('tenancy_remedy_holdback_amount');
      const holdbackReleaseBusinessDaysInput = document.getElementById('tenancy_remedy_holdback_release_business_days');
      if (holdbackCheckbox) holdbackCheckbox.checked = false;
      if (holdbackAmountInput) holdbackAmountInput.value = '';
      if (holdbackReleaseBusinessDaysInput) holdbackReleaseBusinessDaysInput.value = '7';
      const holdbackDetails = document.getElementById('remedy_holdback_details');
      if (holdbackDetails) holdbackDetails.style.display = 'none';
      
      // Reset Terminate
      const terminateCheckbox = document.getElementById('tenancy_remedy_terminate');
      if (terminateCheckbox) terminateCheckbox.checked = false;
    }
    
    /**
     * Initialize vacant possession defaults
     */
    function initializeVacantDefaults() {
      updateVacancyDeadlineDisplay();
      
      // Set default checkboxes if not already set
      const extendCheckbox = document.getElementById('tenancy_remedy_extend');
      const holdbackCheckbox = document.getElementById('tenancy_remedy_holdback');
      
      if (extendCheckbox && !extendCheckbox.checked) {
        extendCheckbox.checked = true;
        toggleRemedyExtendDetails(true);
      }
      
      if (holdbackCheckbox && !holdbackCheckbox.checked) {
        holdbackCheckbox.checked = true;
        toggleRemedyHoldbackDetails(true);
      }
      
      updateRemedyDefaults();
    }
    
    /**
     * Update vacancy deadline display
     */
    function updateVacancyDeadlineDisplay() {
      const completionDateInput = document.querySelector('input[name="completion_date"]');
      const vacancyDeadlineDisplay = document.getElementById('vacancy_deadline_display');
      const vacancyDeadlineInput = document.getElementById('tenancy_vacancy_deadline');
      
      if (!completionDateInput || !vacancyDeadlineDisplay || !vacancyDeadlineInput) return;
      
      if (completionDateInput.value) {
        const date = new Date(completionDateInput.value + 'T00:00:00');
        const formattedDate = date.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
        vacancyDeadlineDisplay.textContent = formattedDate;
        vacancyDeadlineInput.value = completionDateInput.value;
      } else {
        vacancyDeadlineDisplay.textContent = 'Possession Date';
        vacancyDeadlineInput.value = '';
      }
    }
    
    /**
     * Calculate business days from a start date
     */
    function addBusinessDays(startDate, businessDays) {
      let currentDate = new Date(startDate);
      let daysAdded = 0;
      
      while (daysAdded < businessDays) {
        currentDate.setDate(currentDate.getDate() + 1);
        const dayOfWeek = currentDate.getDay();
        if (dayOfWeek !== 0 && dayOfWeek !== 6) {
          daysAdded++;
        }
      }
      
      return currentDate;
    }
    
    /**
     * Update remedy defaults based on completion date
     */
    function updateRemedyDefaults() {
      // Set default holdback amount if empty
      const holdbackAmountInput = document.getElementById('tenancy_remedy_holdback_amount');
      if (holdbackAmountInput && !holdbackAmountInput.value) {
        holdbackAmountInput.value = '$5,000 or 0.5%';
        const event = new Event('change', { bubbles: true });
        holdbackAmountInput.dispatchEvent(event);
      }
    }
    
    /**
     * Toggle Extend remedy details
     */
    function toggleRemedyExtendDetails(checked) {
      const detailsDiv = document.getElementById('remedy_extend_details');
      if (detailsDiv) {
        detailsDiv.style.display = checked ? 'block' : 'none';
        if (checked) {
          updateRemedyDefaults();
        }
      }
    }
    
    /**
     * Toggle Holdback remedy details
     */
    function toggleRemedyHoldbackDetails(checked) {
      const detailsDiv = document.getElementById('remedy_holdback_details');
      if (detailsDiv) {
        detailsDiv.style.display = checked ? 'block' : 'none';
        if (checked) {
          updateRemedyDefaults();
        }
      }
    }
  </script>
  <script>
    // Check if access is blocked due to existing submitted offer
    <?php if ($block_access): ?>
    alert('<?= addslashes($block_message) ?>');
    window.location.href = '../view_lists.php';
    <?php else: ?>
    // Initialize with draft data and post data
    const draftData = <?= json_encode($draft_data) ?>;
    const postData = <?= json_encode($post) ?>;
    const postId = <?= $post_id ?>;
    const offerId = <?= json_encode($offer_id) ?>;
    <?php endif; ?>
  </script>
</body>
</html>

