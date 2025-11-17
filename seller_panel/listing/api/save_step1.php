<?php
/**
 * ListLeap - Save Step 1 API
 * Saves property basic information
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Check phone verification
    $stmt = $pdo->prepare("SELECT phone_verified FROM user WHERE user_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user || !$user['phone_verified']) {
        sendError('Phone verification required', 403);
    }
    
    // Get and sanitize form data
    $propertyType = sanitizeString($_POST['property_type'] ?? '');
    $propertySubtype = sanitizeString($_POST['property_subtype'] ?? '');
    $area = sanitizeNumeric($_POST['area'] ?? '');
    $lotSize = sanitizeNumeric($_POST['lot_size'] ?? '');
    $bedrooms = sanitizeNumeric($_POST['bedrooms'] ?? '', false, 0);
    $bathrooms = sanitizeNumeric($_POST['bathrooms'] ?? '', false, 0);
    
    $basementType = sanitizeString($_POST['basement_type'] ?? '');
    // Debug: Log basement_type received
    error_log("save_step1: Received basement_type: '" . $basementType . "' (empty: " . (empty($basementType) ? 'yes' : 'no') . ")");
    error_log("save_step1: POST keys: " . implode(', ', array_keys($_POST)));
    if (isset($_POST['basement_type'])) {
        error_log("save_step1: basement_type in POST: '" . $_POST['basement_type'] . "'");
    } else {
        error_log("save_step1: basement_type NOT in POST!");
    }
    
    // Validate basement_type - only allow valid values or set to NULL
    $validBasementTypes = ['none', 'unfinished', 'finished', 'suite'];
    if (!empty($basementType) && !in_array($basementType, $validBasementTypes)) {
        error_log("save_step1: Invalid basement_type value: '" . $basementType . "'");
        $basementType = null;
    } elseif (empty($basementType)) {
        error_log("save_step1: basement_type is empty, setting to NULL");
        $basementType = null; // Set to NULL instead of empty string
    } else {
        error_log("save_step1: Valid basement_type: '" . $basementType . "'");
    }
    $basementLegalStatus = sanitizeString($_POST['basement_legal_status'] ?? '');
    // Only set basement_legal_status if basement_type is 'suite', otherwise set to NULL
    if ($basementType !== 'suite') {
        $basementLegalStatus = null;
    } elseif (empty($basementLegalStatus)) {
        $basementLegalStatus = null;
    }
    $parkingType = sanitizeString($_POST['parking_type'] ?? 'none');
    
    // Address components
    $unitNumber = sanitizeString($_POST['unit_number'] ?? '');
    $houseNumber = sanitizeString($_POST['house_number'] ?? '');
    $streetName = sanitizeString($_POST['street_name'] ?? '');
    $streetType = sanitizeString($_POST['street_type'] ?? '');
    $city = sanitizeString($_POST['city'] ?? '');
    $state = strtoupper(sanitizeString($_POST['state'] ?? ''));
    $postalCode = sanitizeString($_POST['postal_code'] ?? '');
    
    // Build full address: [Unit Number] [House Number] [Street Name] [Street Type], [City], [State] [Postal Code]
    $address = '';
    if ($unitNumber) {
        $address = 'Unit ' . $unitNumber;
    }
    if ($houseNumber || $streetName || $streetType) {
        if ($address) $address .= ' ';
        $address .= trim($houseNumber . ' ' . $streetName . ' ' . $streetType);
    }
    $address .= ', ' . $city . ', ' . $state . ' ' . $postalCode;
    $address = sanitizeString($address);
    
    $latitude = sanitizeNumeric($_POST['latitude'] ?? '');
    $longitude = sanitizeNumeric($_POST['longitude'] ?? '');
    $maritalStatus = sanitizeString($_POST['marital_status'] ?? 'single');
    $ownershipType = sanitizeString($_POST['ownership_type'] ?? '');
    $ownersRelationship = sanitizeString($_POST['owners_relationship'] ?? '');
    $jointOwnersData = sanitizeString($_POST['joint_owners_data'] ?? '');
    
    // Spouse information (only if married)
    $spouseLastName = '';
    $spouseFirstName = '';
    $spouseMiddleName = '';
    $spouseEmail = '';
    $spousePhone = '';
    $spouseTimezone = '';
    $spouseAvailability = '';
    if ($maritalStatus === 'married') {
        $spouseLastName = sanitizeString($_POST['spouse_last_name'] ?? '');
        $spouseFirstName = sanitizeString($_POST['spouse_first_name'] ?? '');
        $spouseMiddleName = sanitizeString($_POST['spouse_middle_name'] ?? '');
        $spouseEmail = sanitizeString($_POST['spouse_email'] ?? '');
        $spousePhone = sanitizeString($_POST['spouse_phone'] ?? '');
        $spouseTimezone = sanitizeString($_POST['spouse_timezone'] ?? '');
        $spouseAvailability = sanitizeString($_POST['spouse_availability'] ?? '');
    }
    
    $isDraft = isset($_POST['is_draft']) && $_POST['is_draft'] === '1';
    
    // For draft saves, allow area to be empty/null, but set to 0 if empty to avoid NULL constraint violation
    if ($isDraft && (empty($area) || $area === '' || $area === null)) {
        $area = 0; // Set to 0 for draft to avoid NULL constraint
    }
    
    // Get manufactured home data
    $manufacturedHomeData = $_POST['manufactured_home_data'] ?? '';
    
    // Debug: Log if we received manufactured_home_data
    if (!empty($manufacturedHomeData)) {
        error_log("save_step1: Received manufactured_home_data (length: " . strlen($manufacturedHomeData) . ")");
    } else {
        error_log("save_step1: No manufactured_home_data in POST. POST keys: " . implode(', ', array_keys($_POST)));
    }
    
    // Get semi-detached data
    $semiDetachedData = $_POST['semi_detached_data'] ?? '';
    
    // Get condo data
    $condoData = $_POST['condo_data'] ?? '';
    
    // Get modular container data
    $modularContainerData = $_POST['modular_container_data'] ?? '';
    
    // Get detached data (for detached/single family properties)
    $detachedData = $_POST['detached_data'] ?? '';
    
    // Debug: Log detached_data
    error_log("save_step1: ========== DETACHED_DATA DEBUG ==========");
    error_log("save_step1: Received detached_data (length: " . strlen($detachedData) . ")");
    if (!empty($detachedData)) {
        error_log("save_step1: detached_data preview: " . substr($detachedData, 0, 500));
        // Try to decode and log services
        $decoded = json_decode($detachedData, true);
        if ($decoded && isset($decoded['services'])) {
            error_log("save_step1: Services in received detached_data: " . implode(', ', $decoded['services']));
        }
    } else {
        error_log("save_step1: detached_data is EMPTY!");
        error_log("save_step1: POST keys: " . implode(', ', array_keys($_POST)));
        error_log("save_step1: All POST data: " . print_r($_POST, true));
    }
    error_log("save_step1: =========================================");
    
    // Get cooling data (array from checkboxes)
    $cooling = $_POST['cooling'] ?? [];
    $coolingOther = sanitizeString($_POST['cooling_other'] ?? '');
    $coolingData = [];
    if (!empty($cooling) && is_array($cooling)) {
        $coolingData = $cooling;
    }
    if (!empty($coolingOther)) {
        $coolingData[] = $coolingOther;
    }
    $coolingJson = !empty($coolingData) ? json_encode($coolingData) : null;
    
    // Debug: Log all POST keys to see what we received
    error_log("save_step1: POST keys: " . implode(', ', array_keys($_POST)));
    error_log("save_step1: condo_data in POST: " . (isset($_POST['condo_data']) ? 'yes (length: ' . strlen($condoData) . ')' : 'no'));
    if (!empty($condoData)) {
        error_log("save_step1: condo_data value: " . substr($condoData, 0, 500));
    }
    
    // Validate required fields (only if not draft)
    if (!$isDraft) {
        validateRequired([
            'property_type' => $propertyType,
            'area' => $area,
            'address' => $address
        ], [
            'property_type' => 'Property type',
            'area' => 'Area',
            'address' => 'Address'
        ]);
        
        if ($area < 100) {
            sendError('Minimum area is 100 sqft');
        }
    }
    
    // Check if draft exists
    $draftId = $_SESSION['draft_post_id'] ?? null;
    error_log("save_step1: draftId from session: " . ($draftId ?? 'NULL') . ", userId: $userId");
    $shouldUpdate = false;

    if ($draftId) {
        // Check if draft actually exists in database
        $stmt = $pdo->prepare("SELECT post_id FROM post WHERE post_id = ? AND user_id = ?");
        $stmt->execute([$draftId, $userId]);
        $existingDraft = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existingDraft) {
            $shouldUpdate = true;
            error_log("save_step1: Draft exists in database, will update");
        } else {
            // Draft ID in session but not in DB, clear it
            unset($_SESSION['draft_post_id']);
            $draftId = null;
        }
    }
    
    // If no draft ID, check if user has an existing draft and reuse it
    if (!$draftId) {
        $stmt = $pdo->prepare("SELECT post_id FROM post WHERE user_id = ? AND listing_status = 'draft' ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([$userId]);
        $existingDraft = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existingDraft) {
            $draftId = $existingDraft['post_id'];
            $_SESSION['draft_post_id'] = $draftId;
            $shouldUpdate = true;
            error_log("save_step1: Found existing draft (post_id: $draftId), will update instead of creating new one");
        }
    }
    
    if ($shouldUpdate && $draftId) {
        // Check if spouse name columns exist
        $spouseNameColumnsExist = false;
        $spouseContactColumnsExist = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME IN ('spouse_last_name', 'spouse_first_name', 'spouse_middle_name')");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $spouseNameColumnsExist = ($result['cnt'] >= 3);
            
            // Check for spouse contact columns
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME IN ('spouse_email', 'spouse_phone', 'spouse_timezone', 'spouse_availability')");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $spouseContactColumnsExist = ($result['cnt'] >= 4);
        } catch (Exception $e) {
            error_log("Error checking spouse columns: " . $e->getMessage());
        }
        
        // Get current listing_status to preserve it when editing existing posts
        $currentListingStatus = null;
        $stmt = $pdo->prepare("SELECT listing_status FROM post WHERE post_id = ? AND user_id = ?");
        $stmt->execute([$draftId, $userId]);
        $currentPost = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($currentPost) {
            $currentListingStatus = $currentPost['listing_status'];
        }
        
        // Update existing draft
        $updateFields = [
            "property_type = ?",
            "property_subtype = ?",
            "area = ?",
            "lot_size = ?",
            "bedrooms = ?",
            "bathrooms = ?",
            "basement_type = ?",
            "basement_legal_status = ?",
            "parking_type = ?",
            "marital_status = ?",
            "address = ?",
            "unit_number = ?",
            "house_number = ?",
            "street_name = ?",
            "street_type = ?",
            "city = ?",
            "state = ?",
            "postal_code = ?",
            "latitude = ?",
            "longitude = ?",
            "current_step = 1",
            "updated_at = NOW()"
        ];
        
        // Preserve listing_status when editing (don't force to 'draft')
        // If it's a new draft or explicitly being saved as draft, set to 'draft'
        // Otherwise, preserve the existing status (active, rejected, etc.)
        if ($isDraft || !$currentListingStatus || $currentListingStatus === 'draft') {
            $updateFields[] = "listing_status = 'draft'";
        } else {
            // When editing an active/rejected post, change to 'under_review' for re-approval
            // This allows admin to review the changes
            $updateFields[] = "listing_status = 'under_review'";
            // Clear rejection reason if it exists
            $updateFields[] = "rejection_reason = NULL";
        }
        
        // Check if ownership_type, owners_relationship, and joint_owners_data columns exist
        $ownershipTypeColumnExists = false;
        $ownersRelationshipColumnExists = false;
        $jointOwnersDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'ownership_type'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $ownershipTypeColumnExists = ($result['cnt'] > 0);
            
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'owners_relationship'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $ownersRelationshipColumnExists = ($result['cnt'] > 0);
            
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'joint_owners_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $jointOwnersDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking ownership columns: " . $e->getMessage());
        }
        
        if ($ownershipTypeColumnExists) {
            $updateFields[] = "ownership_type = ?";
        }
        if ($ownersRelationshipColumnExists) {
            $updateFields[] = "owners_relationship = ?";
        }
        if ($jointOwnersDataColumnExists) {
            $updateFields[] = "joint_owners_data = ?";
        }
        
        $updateValues = [
            $propertyType, $propertySubtype, $area, $lotSize,
            $bedrooms, $bathrooms, $basementType ?: null, $basementLegalStatus ?: null, $parkingType, $maritalStatus,
            $address, $unitNumber, $houseNumber, $streetName, $streetType, $city, $state, $postalCode,
            $latitude, $longitude
        ];
        
        // Add ownership fields if columns exist
        if ($ownershipTypeColumnExists) {
            $updateValues[] = $ownershipType ?: null;
        }
        if ($ownersRelationshipColumnExists) {
            $updateValues[] = $ownersRelationship ?: null;
        }
        if ($jointOwnersDataColumnExists) {
            $updateValues[] = $jointOwnersData ?: null;
        }
        
        // Add spouse name fields if columns exist
        if ($spouseNameColumnsExist) {
            $updateFields[] = "spouse_last_name = ?";
            $updateFields[] = "spouse_first_name = ?";
            $updateFields[] = "spouse_middle_name = ?";
            $updateValues[] = $spouseLastName;
            $updateValues[] = $spouseFirstName;
            $updateValues[] = $spouseMiddleName;
        }
        
        // Add spouse contact fields if columns exist
        if ($spouseContactColumnsExist) {
            $updateFields[] = "spouse_email = ?";
            $updateFields[] = "spouse_phone = ?";
            $updateFields[] = "spouse_timezone = ?";
            $updateFields[] = "spouse_availability = ?";
            $updateValues[] = $spouseEmail;
            $updateValues[] = $spousePhone;
            $updateValues[] = $spouseTimezone;
            $updateValues[] = $spouseAvailability;
        } elseif (!$spouseContactColumnsExist && $maritalStatus === 'married' && ($spouseEmail || $spousePhone)) {
            error_log("Warning: spouse contact columns (spouse_email, spouse_phone, spouse_timezone, spouse_availability) do not exist in post table. Please add them via SQL.");
        }
        
        // Check if manufactured_home_data column exists and add it if it does
        $manufacturedHomeDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'manufactured_home_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $manufacturedHomeDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking manufactured_home_data column: " . $e->getMessage());
        }
        
        if ($manufacturedHomeDataColumnExists) {
            // Validate JSON format
            if (!empty($manufacturedHomeData)) {
                $decoded = json_decode($manufacturedHomeData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid manufactured_home_data JSON: " . json_last_error_msg());
                    $manufacturedHomeData = ''; // Clear invalid JSON
                } else {
                    // Check if we have any actual data (not just empty strings)
                    $hasData = false;
                    foreach ($decoded as $key => $value) {
                        if (is_array($value)) {
                            if (!empty($value)) {
                                $hasData = true;
                                break;
                            }
                        } else if (!empty($value) && trim($value) !== '') {
                            $hasData = true;
                            break;
                        }
                    }
                    if (!$hasData) {
                        error_log("save_step1 UPDATE: manufactured_home_data contains only empty values, saving anyway");
                    } else {
                        error_log("save_step1 UPDATE: manufactured_home_data has actual data, saving");
                    }
                }
            } else {
                error_log("save_step1 UPDATE: manufactured_home_data is empty, setting to NULL");
                $manufacturedHomeData = null;
            }
            $updateFields[] = "manufactured_home_data = ?";
            $updateValues[] = $manufacturedHomeData;
        }
        
        // Check if semi_detached_data column exists and handle it
        $semiDetachedDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'semi_detached_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $semiDetachedDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking semi_detached_data column: " . $e->getMessage());
        }
        
        if ($semiDetachedDataColumnExists) {
            // Validate JSON format
            if (!empty($semiDetachedData)) {
                $decoded = json_decode($semiDetachedData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid semi_detached_data JSON: " . json_last_error_msg());
                    $semiDetachedData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Check shared arrangements
                    if (isset($decoded['shared_arrangements']) && !empty($decoded['shared_arrangements'])) {
                        $hasData = true;
                    } else if (!empty($decoded['shared_other']) && trim($decoded['shared_other']) !== '') {
                        $hasData = true;
                    }
                    // Check exterior, roof, heating, cooling, services
                    if (!empty($decoded['exterior']) && is_array($decoded['exterior']) && count($decoded['exterior']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof']) && is_array($decoded['roof']) && count($decoded['roof']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating']) && is_array($decoded['heating']) && count($decoded['heating']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['cooling']) && is_array($decoded['cooling']) && count($decoded['cooling']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                    }
                    // Check "other" fields
                    if (!empty($decoded['exterior_other']) && trim($decoded['exterior_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof_other']) && trim($decoded['roof_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating_other']) && trim($decoded['heating_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['cooling_other']) && trim($decoded['cooling_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['service_other']) && trim($decoded['service_other']) !== '') {
                        $hasData = true;
                    }
                    // Check parking data
                    if (!empty($decoded['parking_types']) && is_array($decoded['parking_types']) && count($decoded['parking_types']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['garage_spaces']) || !empty($decoded['driveway_stalls']) || !empty($decoded['carport_stalls']) || 
                        !empty($decoded['street_permit_required']) || !empty($decoded['rv_boat_pad_size'])) {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        $semiDetachedData = null;
                    }
                }
            } else {
                $semiDetachedData = null;
            }
            $updateFields[] = "semi_detached_data = ?";
            $updateValues[] = $semiDetachedData;
        }
        
        // Check if condo_data column exists and handle it
        $condoDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'condo_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $condoDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking condo_data column: " . $e->getMessage());
        }
        
        if ($condoDataColumnExists) {
            // Debug: Log received condo_data
            error_log("save_step1: Received condo_data (length: " . strlen($condoData) . ")");
            if (!empty($condoData)) {
                error_log("save_step1: condo_data content: " . substr($condoData, 0, 500));
            }
            
            // Validate JSON format
            if (!empty($condoData)) {
                $decoded = json_decode($condoData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid condo_data JSON: " . json_last_error_msg());
                    $condoData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Condo/Apartment fields
                    if (!empty($decoded['plan_number']) || !empty($decoded['unit_number']) || !empty($decoded['monthly_fee'])) {
                        $hasData = true;
                    }
                    // Townhouse ownership_type (for Bare Land Condo, Conventional Condo, Fee Simple)
                    if (!empty($decoded['ownership_type'])) {
                        $hasData = true;
                    }
                    // Townhouse monthly fee (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['townhouse_monthly_fee'])) {
                        $hasData = true;
                    }
                    // Townhouse services (for Fee Simple)
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                    }
                    // Townhouse fee includes (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['fee_includes']) && is_array($decoded['fee_includes']) && count($decoded['fee_includes']) > 0) {
                        $hasData = true;
                    }
                    // Townhouse utilities included (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['utilities_included']) && is_array($decoded['utilities_included']) && count($decoded['utilities_included']) > 0) {
                        $hasData = true;
                    }
                    // Parking types (for both Condo/Apartment and Townhouse)
                    if (!empty($decoded['parking_types']) && is_array($decoded['parking_types']) && count($decoded['parking_types']) > 0) {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        error_log("save_step1: condo_data has no valid data. Keys: " . implode(', ', array_keys($decoded)));
                        $condoData = null;
                    } else {
                        error_log("save_step1: condo_data validated successfully. Keys: " . implode(', ', array_keys($decoded)));
                    }
                }
            } else {
                error_log("save_step1: condo_data is empty");
                $condoData = null;
            }
            $updateFields[] = "condo_data = ?";
            $updateValues[] = $condoData;
        } else {
            error_log("save_step1: condo_data column does not exist");
        }
        
        // Check if modular_container_data column exists and handle it
        $modularContainerDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'modular_container_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $modularContainerDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking modular_container_data column: " . $e->getMessage());
        }
        
        if ($modularContainerDataColumnExists) {
            // Only save modular_container_data if property type is modular_container
            if ($propertyType === 'modular_container') {
                // Validate JSON format
                if (!empty($modularContainerData)) {
                    $decoded = json_decode($modularContainerData, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        error_log("Invalid modular_container_data JSON: " . json_last_error_msg());
                        $modularContainerData = null;
                    } else {
                        // Check if we have any actual data
                        $hasData = false;
                        foreach ($decoded as $key => $value) {
                            if (is_array($value)) {
                                if (!empty($value)) {
                                    $hasData = true;
                                    break;
                                }
                            } else if (!empty($value) && trim($value) !== '') {
                                $hasData = true;
                                break;
                            }
                        }
                        if (!$hasData) {
                            error_log("save_step1 UPDATE: modular_container_data contains only empty values, saving anyway");
                        } else {
                            error_log("save_step1 UPDATE: modular_container_data has actual data, saving");
                        }
                    }
                } else {
                    error_log("save_step1 UPDATE: modular_container_data is empty, setting to NULL");
                    $modularContainerData = null;
                }
            } else {
                // Property type is not modular_container, clear the data
                error_log("save_step1 UPDATE: Property type is not modular_container, clearing modular_container_data");
                $modularContainerData = null;
            }
            $updateFields[] = "modular_container_data = ?";
            $updateValues[] = $modularContainerData;
        } else {
            error_log("save_step1: modular_container_data column does not exist");
        }
        
        // Check if detached_data column exists and handle it
        $detachedDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'detached_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $detachedDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking detached_data column: " . $e->getMessage());
        }
        
        if ($detachedDataColumnExists) {
            // Validate JSON format
            if (!empty($detachedData)) {
                $decoded = json_decode($detachedData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid detached_data JSON: " . json_last_error_msg());
                    $detachedData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Check for exterior, roof, heating, services, etc.
                    if (!empty($decoded['exterior']) && is_array($decoded['exterior']) && count($decoded['exterior']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof']) && is_array($decoded['roof']) && count($decoded['roof']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating']) && is_array($decoded['heating']) && count($decoded['heating']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                        error_log("save_step1: Found services in detached_data: " . implode(', ', $decoded['services']));
                    }
                    if (!empty($decoded['cooling']) && is_array($decoded['cooling']) && count($decoded['cooling']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['exterior_other']) && trim($decoded['exterior_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof_other']) && trim($decoded['roof_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating_other']) && trim($decoded['heating_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['service_other']) && trim($decoded['service_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['cooling_other']) && trim($decoded['cooling_other']) !== '') {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        error_log("save_step1: No data found in detached_data, setting to null");
                        $detachedData = null;
                    } else {
                        error_log("save_step1: Valid detached_data found, will save to database");
                    }
                }
            } else {
                error_log("save_step1: detached_data is empty, setting to null");
                $detachedData = null;
            }
            $updateFields[] = "detached_data = ?";
            $updateValues[] = $detachedData;
            $detachedDataIndex = count($updateFields) - 1;
            error_log("save_step1: Adding detached_data to updateFields at index " . $detachedDataIndex . ", value length: " . ($detachedData ? strlen($detachedData) : 0));
            if ($detachedData) {
                $decoded = json_decode($detachedData, true);
                if ($decoded && isset($decoded['services'])) {
                    error_log("save_step1: Services in detached_data being saved: " . implode(', ', $decoded['services']));
                }
            }
            
            // Validate detached services and cooling (required if property type is detached_single_family and not draft)
            if (!$isDraft && ($propertyType === 'detached_single_family' || $propertyType === 'house' || $propertyType === 'single_family')) {
                if (empty($detachedData)) {
                    sendError('At least one Service must be selected for Detached / Single Family properties.');
                } else {
                    $decoded = json_decode($detachedData, true);
                    if ($decoded && isset($decoded['services']) && is_array($decoded['services'])) {
                        $services = array_filter($decoded['services'], function($s) { return !empty(trim($s)); });
                        if (empty($services) && empty($decoded['service_other'] ?? '')) {
                            sendError('At least one Service must be selected for Detached / Single Family properties.');
                        }
                    } else {
                        sendError('At least one Service must be selected for Detached / Single Family properties.');
                    }
                    
                    // Validate cooling
                    if (isset($decoded['cooling']) && is_array($decoded['cooling'])) {
                        $cooling = array_filter($decoded['cooling'], function($c) { return !empty(trim($c)); });
                        if (empty($cooling) && empty($decoded['cooling_other'] ?? '')) {
                            sendError('At least one Cooling option must be selected for Detached / Single Family properties.');
                        }
                    } else {
                        // Check if cooling is in detached_data or separate field
                        $coolingFromPost = $_POST['cooling'] ?? [];
                        if (empty($coolingFromPost) || !is_array($coolingFromPost) || count(array_filter($coolingFromPost)) === 0) {
                            $coolingOther = $_POST['cooling_other'] ?? '';
                            if (empty($coolingOther)) {
                                sendError('At least one Cooling option must be selected for Detached / Single Family properties.');
                            }
                        }
                    }
                    
                    // Validate parking (required if property type is detached_single_family and not draft)
                    // For detached_single_family, parking_types are in detached_data JSON
                    $parkingTypes = [];
                    if ($decoded && isset($decoded['parking_types']) && is_array($decoded['parking_types'])) {
                        $parkingTypes = array_filter($decoded['parking_types'], function($p) { 
                            return !empty(trim($p)) && $p !== 'none'; 
                        });
                    }
                    
                    // Debug: Log parking validation
                    error_log("save_step1: Parking validation for detached - parkingTypes: " . json_encode($parkingTypes));
                    error_log("save_step1: decoded keys: " . ($decoded ? implode(', ', array_keys($decoded)) : 'null'));
                    if ($decoded && isset($decoded['driveway_stalls'])) {
                        error_log("save_step1: driveway_stalls in decoded: '" . $decoded['driveway_stalls'] . "'");
                    } else {
                        error_log("save_step1: driveway_stalls NOT in decoded");
                    }
                    error_log("save_step1: POST driveway_stalls: '" . ($_POST['driveway_stalls'] ?? 'not set') . "'");
                    error_log("save_step1: POST semi_detached_driveway_stalls: '" . ($_POST['semi_detached_driveway_stalls'] ?? 'not set') . "'");
                    
                    if (empty($parkingTypes)) {
                        sendError('At least one Parking option must be selected for Detached / Single Family properties.');
                    }
                    
                    // Validate parking detail fields based on selected options
                    if (in_array('garage', $parkingTypes)) {
                        // Try multiple sources for garage data - check detached_data JSON first, then POST
                        $garageSpaces = $decoded['garage_spaces'] ?? $_POST['detached_garage_spaces'] ?? $_POST['garage_spaces'] ?? $_POST['semi_detached_garage_spaces'] ?? '';
                        $garageType = $decoded['garage_type'] ?? $_POST['detached_garage_type'] ?? $_POST['garage_type'] ?? $_POST['semi_detached_garage_type'] ?? '';
                        $garageAttached = $decoded['garage_attached'] ?? $_POST['detached_garage_attached'] ?? $_POST['garage_attached'] ?? $_POST['semi_detached_garage_attached'] ?? '';
                        
                        error_log("save_step1: Garage validation - spaces: '$garageSpaces', type: '$garageType', attached: '$garageAttached'");
                        
                        if (empty($garageSpaces) || trim($garageSpaces) === '') {
                            sendError('Please enter the number of Garage Spaces.');
                        }
                        if (empty($garageType) || !in_array($garageType, ['single', 'double', 'triple'])) {
                            sendError('Please select a Garage Type.');
                        }
                        if (empty($garageAttached) || !in_array($garageAttached, ['attached', 'detached'])) {
                            sendError('Please select whether the Garage is Attached or Detached.');
                        }
                    }
                    
                    if (in_array('driveway', $parkingTypes)) {
                        // Try multiple sources for driveway data - check detached_data JSON first, then POST
                        $drivewayStalls = $decoded['driveway_stalls'] ?? $_POST['detached_driveway_stalls'] ?? $_POST['driveway_stalls'] ?? $_POST['semi_detached_driveway_stalls'] ?? '';
                        $drivewaySurface = $decoded['driveway_surface'] ?? $_POST['detached_driveway_surface'] ?? $_POST['driveway_surface'] ?? $_POST['semi_detached_driveway_surface'] ?? '';
                        $drivewayFitsRv = $decoded['driveway_fits_rv'] ?? $_POST['detached_driveway_fits_rv'] ?? $_POST['driveway_fits_rv'] ?? $_POST['semi_detached_driveway_fits_rv'] ?? '';
                        
                        error_log("save_step1: Driveway validation - stalls: '$drivewayStalls', surface: '$drivewaySurface', fits_rv: '$drivewayFitsRv'");
                        error_log("save_step1: From decoded - stalls: '" . ($decoded['driveway_stalls'] ?? 'not set') . "', surface: '" . ($decoded['driveway_surface'] ?? 'not set') . "', fits_rv: '" . ($decoded['driveway_fits_rv'] ?? 'not set') . "'");
                        error_log("save_step1: POST detached_driveway_stalls: '" . ($_POST['detached_driveway_stalls'] ?? 'not set') . "'");
                        
                        if (empty($drivewayStalls) || trim($drivewayStalls) === '') {
                            sendError('Please enter the number of Driveway Stalls.');
                        }
                        if (empty($drivewaySurface) || !in_array($drivewaySurface, ['asphalt', 'concrete', 'gravel', 'paver'])) {
                            sendError('Please select a Driveway Surface type.');
                        }
                        if (empty($drivewayFitsRv) || !in_array($drivewayFitsRv, ['yes', 'no'])) {
                            sendError('Please select whether the Driveway fits an RV.');
                        }
                    }
                    
                    if (in_array('carport', $parkingTypes)) {
                        // Try multiple sources for carport data - check detached_data JSON first, then POST
                        $carportStalls = $decoded['carport_stalls'] ?? $_POST['detached_carport_stalls'] ?? $_POST['carport_stalls'] ?? $_POST['semi_detached_carport_stalls'] ?? '';
                        if (empty($carportStalls) || trim($carportStalls) === '') {
                            sendError('Please enter the number of Carport Stalls.');
                        }
                    }
                    
                    if (in_array('street', $parkingTypes)) {
                        // Try multiple sources for street parking data - check detached_data JSON first, then POST
                        $streetPermit = $decoded['street_permit_required'] ?? $_POST['detached_street_permit_required'] ?? $_POST['street_permit_required'] ?? $_POST['semi_detached_street_permit_required'] ?? '';
                        if (empty($streetPermit) || !in_array($streetPermit, ['yes', 'no'])) {
                            sendError('Please select whether a Permit is Required for Street Parking.');
                        }
                    }
                }
            }
        } else {
            error_log("save_step1: detached_data column does not exist in database");
        }
        
        // Validate basement (required if not draft)
        if (!$isDraft) {
            $basementRequiredPropertyTypes = [
                'detached_single_family', 'single_family', 'house',
                'semi_detached_duplex',
                'townhouse_rowhouse', 'townhouse'
            ];

            if (in_array($propertyType, $basementRequiredPropertyTypes, true) && ($basementType === null || $basementType === '')) {
                sendError('Basement type is required.');
            }
        }
        
        // Check if cooling column exists and add it if it does
        $coolingColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'cooling'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $coolingColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking cooling column: " . $e->getMessage());
        }
        
        if ($coolingColumnExists) {
            $updateFields[] = "cooling = ?";
            $updateValues[] = $coolingJson;
        }
        
        $updateValues[] = $draftId;
        $updateValues[] = $userId;
        
        // Debug: Log SQL query and values
        $sql = "UPDATE post SET " . implode(", ", $updateFields) . " WHERE post_id = ? AND user_id = ?";
        error_log("save_step1: SQL Query: " . $sql);
        error_log("save_step1: Update fields count: " . count($updateFields));
        error_log("save_step1: Update values count: " . count($updateValues));
        
        // Find condo_data position in updateFields (for debugging only)
        $condoDataIndex = array_search("condo_data = ?", $updateFields);
        if ($condoDataIndex !== false && isset($updateValues[$condoDataIndex])) {
            $condoDataValue = $updateValues[$condoDataIndex];
            error_log("save_step1: condo_data value at index " . $condoDataIndex . ": " . ($condoDataValue !== null ? substr($condoDataValue, 0, 500) : 'NULL'));
        } else {
            error_log("save_step1: condo_data is NOT in updateFields or index out of bounds!");
        }
        
        try {
            // Debug: Log detached_data value before execution
            if ($detachedDataColumnExists && isset($detachedDataIndex)) {
                $detachedDataValue = $updateValues[$detachedDataIndex] ?? null;
                error_log("save_step1: detached_data value at index " . $detachedDataIndex . " before execute: " . ($detachedDataValue ? substr($detachedDataValue, 0, 200) : 'NULL'));
                // Also log the actual JSON string length
                if ($detachedDataValue && is_string($detachedDataValue)) {
                    error_log("save_step1: detached_data JSON string length: " . strlen($detachedDataValue));
                }
            }
            
            // Debug: Log all update values for detached_data
            error_log("save_step1: Total updateValues count: " . count($updateValues));
            error_log("save_step1: detachedDataIndex: " . ($detachedDataIndex ?? 'NOT_SET'));
            if (isset($detachedDataIndex) && isset($updateValues[$detachedDataIndex])) {
                $actualValue = $updateValues[$detachedDataIndex];
                error_log("save_step1: Actual detached_data value type: " . gettype($actualValue));
                if (is_string($actualValue)) {
                    error_log("save_step1: Actual detached_data string length: " . strlen($actualValue));
                    error_log("save_step1: Actual detached_data preview: " . substr($actualValue, 0, 300));
                }
            }
            
            $stmt = $pdo->prepare($sql);
            
            // Debug: Log the WHERE clause values
            $wherePostId = $updateValues[count($updateValues) - 2] ?? null;
            $whereUserId = $updateValues[count($updateValues) - 1] ?? null;
            error_log("save_step1: WHERE clause - post_id=$wherePostId, user_id=$whereUserId");
            
            $result = $stmt->execute($updateValues);
            
            // Debug: Log execution result
            error_log("save_step1: UPDATE executed. Result: " . ($result ? 'success' : 'failed'));
            if ($result) {
                $rowsAffected = $stmt->rowCount();
                error_log("save_step1: Rows affected: $rowsAffected");
                if ($rowsAffected === 0) {
                    error_log("save_step1: WARNING - No rows affected! This might mean:");
                    error_log("save_step1: - post_id=$wherePostId and user_id=$whereUserId don't match any row");
                    error_log("save_step1: - OR all values are the same as existing values");
                    
                    // Check if post exists
                    $checkStmt = $pdo->prepare("SELECT post_id, user_id FROM post WHERE post_id = ?");
                    $checkStmt->execute([$wherePostId]);
                    $checkResult = $checkStmt->fetch(PDO::FETCH_ASSOC);
                    if ($checkResult) {
                        error_log("save_step1: Post exists with user_id=" . $checkResult['user_id'] . " (expected: $whereUserId)");
                    } else {
                        error_log("save_step1: Post does not exist with post_id=$wherePostId");
                    }
                }
                
                // Verify condo_data was saved (only if column exists)
                if ($condoDataColumnExists) {
                    try {
                        $verifyStmt = $pdo->prepare("SELECT condo_data FROM post WHERE post_id = ?");
                        $verifyStmt->execute([$draftId]);
                        $verifyResult = $verifyStmt->fetch(PDO::FETCH_ASSOC);
                        if ($verifyResult) {
                            error_log("save_step1: Verified condo_data in DB: " . ($verifyResult['condo_data'] !== null ? substr($verifyResult['condo_data'], 0, 500) : 'NULL'));
                        }
                    } catch (Exception $verifyE) {
                        error_log("save_step1: Error verifying condo_data: " . $verifyE->getMessage());
                    }
                }
                
                // Verify detached_data was saved (only if column exists)
                if ($detachedDataColumnExists) {
                    try {
                        $verifyStmt = $pdo->prepare("SELECT detached_data FROM post WHERE post_id = ? AND user_id = ?");
                        $verifyStmt->execute([$draftId, $userId]);
                        $verifyResult = $verifyStmt->fetch(PDO::FETCH_ASSOC);
                        if ($verifyResult) {
                            $savedData = $verifyResult['detached_data'];
                            error_log("save_step1: Verified detached_data in DB: " . ($savedData !== null ? substr($savedData, 0, 500) : 'NULL'));
                            if ($savedData) {
                                $decoded = json_decode($savedData, true);
                                if ($decoded && isset($decoded['services'])) {
                                    error_log("save_step1: Services in saved detached_data: " . implode(', ', $decoded['services']));
                                }
                            }
                        } else {
                            error_log("save_step1: Verification failed - no post found with post_id=$draftId and user_id=$userId");
                        }
                    } catch (Exception $verifyE) {
                        error_log("save_step1: Error verifying detached_data: " . $verifyE->getMessage());
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("save_step1: PDO Error: " . $e->getMessage());
            error_log("save_step1: SQL State: " . $e->getCode());
            error_log("save_step1: SQL Query: " . $sql);
            // Safely log update values (some values might not be JSON encodable)
            $logValues = [];
            foreach ($updateValues as $idx => $val) {
                if (is_string($val) && strlen($val) > 500) {
                    $logValues[$idx] = substr($val, 0, 500) . '... (truncated)';
                } else {
                    $logValues[$idx] = $val;
                }
            }
            error_log("save_step1: Update values count: " . count($updateValues));
            error_log("save_step1: Update fields: " . implode(', ', $updateFields));
            throw $e; // Re-throw to be caught by outer try-catch
        }
        
        sendSuccess('Draft updated successfully', ['post_id' => $draftId]);
        
    } else {
        // Check if spouse name columns exist
        $spouseNameColumnsExist = false;
        $spouseContactColumnsExist = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME IN ('spouse_last_name', 'spouse_first_name', 'spouse_middle_name')");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $spouseNameColumnsExist = ($result['cnt'] >= 3);
            
            // Check for spouse contact columns
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME IN ('spouse_email', 'spouse_phone', 'spouse_timezone', 'spouse_availability')");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $spouseContactColumnsExist = ($result['cnt'] >= 4);
        } catch (Exception $e) {
            error_log("Error checking spouse columns: " . $e->getMessage());
        }
        
        // Check if ownership_type, owners_relationship, and joint_owners_data columns exist
        $ownershipTypeColumnExists = false;
        $ownersRelationshipColumnExists = false;
        $jointOwnersDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'ownership_type'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $ownershipTypeColumnExists = ($result['cnt'] > 0);
            
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'owners_relationship'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $ownersRelationshipColumnExists = ($result['cnt'] > 0);
            
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'joint_owners_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $jointOwnersDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking ownership columns: " . $e->getMessage());
        }
        
        // Create new draft
        $insertFields = [
            "user_id", "property_type", "property_subtype",
            "area", "lot_size", "bedrooms", "bathrooms", "basement_type", "basement_legal_status",
            "parking_type", "marital_status", "address", "unit_number", "house_number", "street_name", "street_type",
            "city", "state", "postal_code", "latitude", "longitude",
            "title", "description", "price", "listing_status", "current_step"
        ];
        $insertValues = [
            $userId, $propertyType, $propertySubtype, $area,
            $lotSize, $bedrooms, $bathrooms, $basementType ?: null, $basementLegalStatus ?: null, $parkingType, $maritalStatus,
            $address, $unitNumber, $houseNumber, $streetName, $streetType, $city, $state, $postalCode,
            $latitude, $longitude, 
            'Draft Title', 'Draft Description', 0, 'draft', 1
        ];
        
        // Add ownership fields if columns exist
        if ($ownershipTypeColumnExists) {
            $insertFields[] = "ownership_type";
            $insertValues[] = $ownershipType ?: null;
        }
        if ($ownersRelationshipColumnExists) {
            $insertFields[] = "owners_relationship";
            $insertValues[] = $ownersRelationship ?: null;
        }
        if ($jointOwnersDataColumnExists) {
            $insertFields[] = "joint_owners_data";
            $insertValues[] = $jointOwnersData ?: null;
        }
        
        // Add spouse name fields if columns exist
        if ($spouseNameColumnsExist) {
            $insertFields[] = "spouse_last_name";
            $insertFields[] = "spouse_first_name";
            $insertFields[] = "spouse_middle_name";
            $insertValues[] = $spouseLastName;
            $insertValues[] = $spouseFirstName;
            $insertValues[] = $spouseMiddleName;
        }
        
        // Add spouse contact fields if columns exist
        if ($spouseContactColumnsExist) {
            $insertFields[] = "spouse_email";
            $insertFields[] = "spouse_phone";
            $insertFields[] = "spouse_timezone";
            $insertFields[] = "spouse_availability";
            $insertValues[] = $spouseEmail;
            $insertValues[] = $spousePhone;
            $insertValues[] = $spouseTimezone;
            $insertValues[] = $spouseAvailability;
        } elseif (!$spouseContactColumnsExist && $maritalStatus === 'married' && ($spouseEmail || $spousePhone)) {
            error_log("Warning: spouse contact columns (spouse_email, spouse_phone, spouse_timezone, spouse_availability) do not exist in post table. Please add them via SQL.");
        }
        
        // Check if manufactured_home_data column exists and add it if it does
        $manufacturedHomeDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'manufactured_home_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $manufacturedHomeDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking manufactured_home_data column: " . $e->getMessage());
        }
        
        if ($manufacturedHomeDataColumnExists) {
            // Validate JSON format
            if (!empty($manufacturedHomeData)) {
                $decoded = json_decode($manufacturedHomeData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid manufactured_home_data JSON: " . json_last_error_msg());
                    $manufacturedHomeData = ''; // Clear invalid JSON
                } else {
                    // Check if we have any actual data (not just empty strings)
                    $hasData = false;
                    foreach ($decoded as $key => $value) {
                        if (is_array($value)) {
                            if (!empty($value)) {
                                $hasData = true;
                                break;
                            }
                        } else if (!empty($value) && trim($value) !== '') {
                            $hasData = true;
                            break;
                        }
                    }
                    if (!$hasData) {
                        error_log("save_step1 INSERT: manufactured_home_data contains only empty values, saving anyway");
                    } else {
                        error_log("save_step1 INSERT: manufactured_home_data has actual data, saving");
                    }
                }
            } else {
                error_log("save_step1 INSERT: manufactured_home_data is empty, setting to NULL");
                $manufacturedHomeData = null;
            }
            $insertFields[] = "manufactured_home_data";
            $insertValues[] = $manufacturedHomeData;
        }
        
        // Check if semi_detached_data column exists and handle it
        $semiDetachedDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'semi_detached_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $semiDetachedDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking semi_detached_data column: " . $e->getMessage());
        }
        
        if ($semiDetachedDataColumnExists) {
            // Validate JSON format
            if (!empty($semiDetachedData)) {
                $decoded = json_decode($semiDetachedData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid semi_detached_data JSON: " . json_last_error_msg());
                    $semiDetachedData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Check shared arrangements
                    if (isset($decoded['shared_arrangements']) && !empty($decoded['shared_arrangements'])) {
                        $hasData = true;
                    } else if (!empty($decoded['shared_other']) && trim($decoded['shared_other']) !== '') {
                        $hasData = true;
                    }
                    // Check exterior, roof, heating, cooling, services
                    if (!empty($decoded['exterior']) && is_array($decoded['exterior']) && count($decoded['exterior']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof']) && is_array($decoded['roof']) && count($decoded['roof']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating']) && is_array($decoded['heating']) && count($decoded['heating']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['cooling']) && is_array($decoded['cooling']) && count($decoded['cooling']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                    }
                    // Check "other" fields
                    if (!empty($decoded['exterior_other']) && trim($decoded['exterior_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof_other']) && trim($decoded['roof_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating_other']) && trim($decoded['heating_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['cooling_other']) && trim($decoded['cooling_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['service_other']) && trim($decoded['service_other']) !== '') {
                        $hasData = true;
                    }
                    // Check parking data
                    if (!empty($decoded['parking_types']) && is_array($decoded['parking_types']) && count($decoded['parking_types']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['garage_spaces']) || !empty($decoded['driveway_stalls']) || !empty($decoded['carport_stalls']) || 
                        !empty($decoded['street_permit_required']) || !empty($decoded['rv_boat_pad_size'])) {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        $semiDetachedData = null;
                    }
                }
            } else {
                $semiDetachedData = null;
            }
            $insertFields[] = "semi_detached_data";
            $insertValues[] = $semiDetachedData;
        }
        
        // Check if condo_data column exists and handle it
        $condoDataColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'condo_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $condoDataColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking condo_data column: " . $e->getMessage());
        }
        
        if ($condoDataColumnExists) {
            // Validate JSON format
            if (!empty($condoData)) {
                $decoded = json_decode($condoData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid condo_data JSON: " . json_last_error_msg());
                    $condoData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Condo/Apartment fields
                    if (!empty($decoded['plan_number']) || !empty($decoded['unit_number']) || !empty($decoded['monthly_fee'])) {
                        $hasData = true;
                    }
                    // Townhouse ownership_type (for Bare Land Condo, Conventional Condo, Fee Simple)
                    if (!empty($decoded['ownership_type'])) {
                        $hasData = true;
                    }
                    // Townhouse monthly fee (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['townhouse_monthly_fee'])) {
                        $hasData = true;
                    }
                    // Townhouse services (for Fee Simple)
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                    }
                    // Townhouse fee includes (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['fee_includes']) && is_array($decoded['fee_includes']) && count($decoded['fee_includes']) > 0) {
                        $hasData = true;
                    }
                    // Townhouse utilities included (for Bare Land Condo and Conventional Condo)
                    if (!empty($decoded['utilities_included']) && is_array($decoded['utilities_included']) && count($decoded['utilities_included']) > 0) {
                        $hasData = true;
                    }
                    // Parking types (for both Condo/Apartment and Townhouse)
                    if (!empty($decoded['parking_types']) && is_array($decoded['parking_types']) && count($decoded['parking_types']) > 0) {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        $condoData = null;
                    }
                }
            } else {
                $condoData = null;
            }
            $insertFields[] = "condo_data";
            $insertValues[] = $condoData;
        }
        
        // Check if modular_container_data column exists and handle it for INSERT
        $modularContainerDataColumnExistsInsert = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'modular_container_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $modularContainerDataColumnExistsInsert = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking modular_container_data column for INSERT: " . $e->getMessage());
        }
        
        if ($modularContainerDataColumnExistsInsert) {
            // Only save modular_container_data if property type is modular_container
            if ($propertyType === 'modular_container') {
                // Validate JSON format
                if (!empty($modularContainerData)) {
                    $decoded = json_decode($modularContainerData, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        error_log("Invalid modular_container_data JSON: " . json_last_error_msg());
                        $modularContainerData = null;
                    } else {
                        // Check if we have any actual data
                        $hasData = false;
                        foreach ($decoded as $key => $value) {
                            if (is_array($value)) {
                                if (!empty($value)) {
                                    $hasData = true;
                                    break;
                                }
                            } else if (!empty($value) && trim($value) !== '') {
                                $hasData = true;
                                break;
                            }
                        }
                        if (!$hasData) {
                            error_log("save_step1 INSERT: modular_container_data contains only empty values, saving anyway");
                        } else {
                            error_log("save_step1 INSERT: modular_container_data has actual data, saving");
                        }
                    }
                } else {
                    error_log("save_step1 INSERT: modular_container_data is empty, setting to NULL");
                    $modularContainerData = null;
                }
            } else {
                // Property type is not modular_container, clear the data
                error_log("save_step1 INSERT: Property type is not modular_container, clearing modular_container_data");
                $modularContainerData = null;
            }
            $insertFields[] = "modular_container_data";
            $insertValues[] = $modularContainerData;
        }
        
        // Check if detached_data column exists and handle it for INSERT
        $detachedDataColumnExistsInsert = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'detached_data'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $detachedDataColumnExistsInsert = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking detached_data column for INSERT: " . $e->getMessage());
        }
        
        if ($detachedDataColumnExistsInsert) {
            // Validate JSON format
            if (!empty($detachedData)) {
                $decoded = json_decode($detachedData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Invalid detached_data JSON: " . json_last_error_msg());
                    $detachedData = null;
                } else {
                    // Check if we have any actual data
                    $hasData = false;
                    // Check for exterior, roof, heating, services, etc.
                    if (!empty($decoded['exterior']) && is_array($decoded['exterior']) && count($decoded['exterior']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof']) && is_array($decoded['roof']) && count($decoded['roof']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating']) && is_array($decoded['heating']) && count($decoded['heating']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['services']) && is_array($decoded['services']) && count($decoded['services']) > 0) {
                        $hasData = true;
                    }
                    if (!empty($decoded['exterior_other']) && trim($decoded['exterior_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['roof_other']) && trim($decoded['roof_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['heating_other']) && trim($decoded['heating_other']) !== '') {
                        $hasData = true;
                    }
                    if (!empty($decoded['service_other']) && trim($decoded['service_other']) !== '') {
                        $hasData = true;
                    }
                    if (!$hasData) {
                        $detachedData = null;
                    }
                }
            } else {
                $detachedData = null;
            }
            $insertFields[] = "detached_data";
            $insertValues[] = $detachedData;
        }
        
        // Check if cooling column exists and add it if it does
        $coolingColumnExistsInsert = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'cooling'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $coolingColumnExistsInsert = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking cooling column: " . $e->getMessage());
        }
        
        if ($coolingColumnExistsInsert) {
            $insertFields[] = "cooling";
            $insertValues[] = $coolingJson;
        }
        
        $placeholders = str_repeat('?,', count($insertValues) - 1) . '?';
        $sql = "INSERT INTO post (" . implode(", ", $insertFields) . ") VALUES (" . $placeholders . ")";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($insertValues);
        
        $newPostId = $pdo->lastInsertId();
        $_SESSION['draft_post_id'] = $newPostId;
        
        sendSuccess('Draft created successfully', ['post_id' => $newPostId]);
    }
    
} catch (PDOException $e) {
    logError('Step 1 database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'sql_state' => $e->getCode(),
        'trace' => $e->getTraceAsString()
    ]);
    // 상세 에러 메시지 표시 (개발 중이므로 항상 표시)
    $errorMessage = 'Database error: ' . $e->getMessage() . ' (SQL State: ' . $e->getCode() . ')';
    sendError($errorMessage, 500);
    
} catch (Exception $e) {
    logError('Step 1 error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    // 개발 환경에서 상세 에러 메시지 표시
    $errorMessage = 'Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
    sendError($errorMessage, 500);
}
