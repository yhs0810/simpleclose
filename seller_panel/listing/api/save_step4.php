<?php
/**
 * Save Step 4: Legal Documents & Information
 */

// Start output buffering to prevent any accidental output from corrupting JSON
ob_start();

session_start();
require_once __DIR__ . '/../../../config/env_loader.php';

// Clean any output that may have occurred during includes
ob_clean();

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.']);
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    exit;
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Debug: Log received data
    error_log("=== Step 4 Save Debug ===");
    error_log("Received input: " . json_encode($input));
    
    if (!$input || !isset($input['post_id'])) {
        throw new Exception('잘못된 요청입니다.');
    }
    
    $post_id = (int)$input['post_id'];
    $user_id = (int)$_SESSION['user_id'];
    
    $pdo = getDBConnection();
    
    // Verify ownership
    $stmt = $pdo->prepare("SELECT post_id FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$post_id, $user_id]);
    if (!$stmt->fetch()) {
        throw new Exception('권한이 없습니다.');
    }
    
    // Update post table with additional information
    $updateFields = [];
    $updateValues = [];
    
    // Expected closing date
    if (isset($input['expected_closing_date']) && !empty($input['expected_closing_date'])) {
        $updateFields[] = "expected_closing_date = ?";
        $updateValues[] = $input['expected_closing_date'];
    }
    
    // Condo Additional Title Registrations or Restrictions
    // Check if condo_additional_title_restrictions column exists
    $condo_additional_title_restrictions_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'condo_additional_title_restrictions'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $condo_additional_title_restrictions_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking condo_additional_title_restrictions column: " . $e->getMessage());
    }
    
    if ($condo_additional_title_restrictions_column_exists && isset($input['condo_additional_title_restrictions'])) {
        $updateFields[] = "condo_additional_title_restrictions = ?";
        $updateValues[] = trim($input['condo_additional_title_restrictions']);
    }
    
    // Seller is registered builder (radio button: 1 = yes, 0 = no)
    // Check if seller_is_builder column exists
    $seller_is_builder_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'seller_is_builder'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $seller_is_builder_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking seller_is_builder column: " . $e->getMessage());
    }
    
    if ($seller_is_builder_column_exists) {
        $seller_is_builder = isset($input['seller_is_builder']) ? (int)$input['seller_is_builder'] : 0;
        $updateFields[] = "seller_is_builder = ?";
        $updateValues[] = $seller_is_builder;
    }
    
    // Save or update builder information if seller is a builder
    $seller_is_builder_value = isset($input['seller_is_builder']) ? (int)$input['seller_is_builder'] : 0;
    if ($seller_is_builder_column_exists && $seller_is_builder_value == 1) {
        // Check if listing_seller_info table exists
        $seller_info_table_exists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.TABLES 
                                WHERE TABLE_SCHEMA = DATABASE() 
                                AND TABLE_NAME = 'listing_seller_info'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $seller_info_table_exists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking listing_seller_info table: " . $e->getMessage());
        }
        
        if ($seller_info_table_exists) {
            // Check if record exists
            $stmt = $pdo->prepare("SELECT id FROM listing_seller_info WHERE post_id = ?");
            $stmt->execute([$post_id]);
            $existing_record = $stmt->fetch();
            
            $builder_data = [
                'builder_legal_name' => $input['builder_legal_name'] ?? '',
                'gst_business_number' => $input['gst_business_number'] ?? '',
                'authorized_officer_name' => $input['authorized_officer_name'] ?? '',
                'officer_title' => $input['officer_title'] ?? '',
                'company_address' => $input['company_address'] ?? '',
                'contact_email' => $input['contact_email'] ?? '',
                'contact_phone' => $input['contact_phone'] ?? ''
            ];
            
            if ($existing_record) {
                // Update existing record
                $stmt = $pdo->prepare("
                    UPDATE listing_seller_info SET
                        builder_legal_name = ?,
                        gst_business_number = ?,
                        authorized_officer_name = ?,
                        officer_title = ?,
                        company_address = ?,
                        contact_email = ?,
                        contact_phone = ?,
                        updated_at = NOW()
                    WHERE post_id = ?
                ");
                $stmt->execute([
                    $builder_data['builder_legal_name'],
                    $builder_data['gst_business_number'],
                    $builder_data['authorized_officer_name'],
                    $builder_data['officer_title'],
                    $builder_data['company_address'],
                    $builder_data['contact_email'],
                    $builder_data['contact_phone'],
                    $post_id
                ]);
            } else {
                // Insert new record
                $stmt = $pdo->prepare("
                    INSERT INTO listing_seller_info 
                    (post_id, builder_legal_name, gst_business_number, authorized_officer_name, 
                     officer_title, company_address, contact_email, contact_phone)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $post_id,
                    $builder_data['builder_legal_name'],
                    $builder_data['gst_business_number'],
                    $builder_data['authorized_officer_name'],
                    $builder_data['officer_title'],
                    $builder_data['company_address'],
                    $builder_data['contact_email'],
                    $builder_data['contact_phone']
                ]);
            }
        }
    } else {
        // If seller is not a builder, delete builder info if exists
        try {
            $stmt = $pdo->prepare("DELETE FROM listing_seller_info WHERE post_id = ?");
            $stmt->execute([$post_id]);
        } catch (Exception $e) {
            // Table might not exist, ignore error
            error_log("Error deleting builder info: " . $e->getMessage());
        }
    }
    
    // Check if lawyer_id column exists
    $lawyer_id_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'lawyer_id'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $lawyer_id_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking lawyer_id column: " . $e->getMessage());
    }
    
    // Lawyer selection - if lawyer_id is selected, use it; otherwise use manual input
    if (isset($input['lawyer_selection_mode'])) {
        if ($input['lawyer_selection_mode'] === 'dropdown') {
            // Dropdown mode - save lawyer_id (only if column exists)
            if ($lawyer_id_column_exists && isset($input['lawyer_id']) && !empty($input['lawyer_id'])) {
                $lawyer_id = (int)$input['lawyer_id'];
                // Verify lawyer exists and is active
                $stmt = $pdo->prepare("SELECT lawyer_id FROM lawyer WHERE lawyer_id = ? AND status = 'active'");
                $stmt->execute([$lawyer_id]);
                if ($stmt->fetch()) {
                    $updateFields[] = "lawyer_id = ?";
                    $updateValues[] = $lawyer_id;
                    // Clear manual input when using dropdown
                    $updateFields[] = "trust_holder_info = NULL";
                }
            } elseif (!$lawyer_id_column_exists && isset($input['lawyer_id']) && !empty($input['lawyer_id'])) {
                // Column doesn't exist - save to trust_holder_info as fallback
                $lawyer_id = (int)$input['lawyer_id'];
                $stmt = $pdo->prepare("SELECT full_name, law_firm_name, email FROM lawyer WHERE lawyer_id = ? AND status = 'active'");
                $stmt->execute([$lawyer_id]);
                $lawyer = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($lawyer) {
                    $lawyer_info = $lawyer['full_name'];
                    if (!empty($lawyer['law_firm_name'])) {
                        $lawyer_info .= " - " . $lawyer['law_firm_name'];
                    }
                    if (!empty($lawyer['email'])) {
                        $lawyer_info .= " (" . $lawyer['email'] . ")";
                    }
                    $updateFields[] = "trust_holder_info = ?";
                    $updateValues[] = $lawyer_info;
                }
            }
        } elseif ($input['lawyer_selection_mode'] === 'manual') {
            // Manual mode - save manual lawyer info as JSON
            $manual_lawyer_data = [
                'firm_name' => $input['manual_lawyer_firm_name'] ?? '',
                'lawyer_name' => $input['manual_lawyer_name'] ?? '',
                'work_email' => $input['manual_lawyer_email'] ?? '',
                'phone' => $input['manual_lawyer_phone'] ?? '',
                'province' => $input['manual_lawyer_province'] ?? '',
                'contact_window' => $input['manual_lawyer_contact_window'] ?? '',
                'office_address' => $input['manual_lawyer_address'] ?? ''
            ];
            
            // Check if manual_lawyer_info column exists
            $manual_lawyer_info_column_exists = false;
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                     WHERE TABLE_SCHEMA = DATABASE() 
                                     AND TABLE_NAME = 'post' 
                                     AND COLUMN_NAME = 'manual_lawyer_info'");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $manual_lawyer_info_column_exists = ($result['cnt'] > 0);
            } catch (Exception $e) {
                error_log("Error checking manual_lawyer_info column: " . $e->getMessage());
            }
            
            if ($manual_lawyer_info_column_exists) {
                $updateFields[] = "manual_lawyer_info = ?";
                $updateValues[] = json_encode($manual_lawyer_data);
            } else {
                // Fallback: save as trust_holder_info
                $trust_info = "Firm: " . $manual_lawyer_data['firm_name'] . "\n";
                $trust_info .= "Lawyer: " . $manual_lawyer_data['lawyer_name'] . "\n";
                $trust_info .= "Email: " . $manual_lawyer_data['work_email'] . "\n";
                $trust_info .= "Phone: " . $manual_lawyer_data['phone'] . "\n";
                $trust_info .= "Province: " . $manual_lawyer_data['province'] . "\n";
                if (!empty($manual_lawyer_data['contact_window'])) {
                    $trust_info .= "Contact Window: " . $manual_lawyer_data['contact_window'] . "\n";
                }
                if (!empty($manual_lawyer_data['office_address'])) {
                    $trust_info .= "Address: " . $manual_lawyer_data['office_address'];
                }
                $updateFields[] = "trust_holder_info = ?";
                $updateValues[] = $trust_info;
                // Also save JSON in a separate way for future use
                // We'll create the column in a migration, but for now store both
            }
            
            // Clear lawyer_id when using manual input (only if column exists)
            if ($lawyer_id_column_exists) {
                $updateFields[] = "lawyer_id = NULL";
            }
        }
    } else {
        // Legacy: if no selection mode specified, use old logic
    if (isset($input['trust_holder_info'])) {
        $updateFields[] = "trust_holder_info = ?";
        $updateValues[] = $input['trust_holder_info'];
            if ($lawyer_id_column_exists) {
                $updateFields[] = "lawyer_id = NULL";
            }
        }
    }
    
    // Tenancy info (JSON format)
    // Check if tenancy_info column exists
    $tenancy_info_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'tenancy_info'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $tenancy_info_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking tenancy_info column: " . $e->getMessage());
    }
    
    if ($tenancy_info_column_exists && isset($input['tenancy_info'])) {
        // Validate it's valid JSON
        $decoded = json_decode($input['tenancy_info'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            // Store as JSON string
            $updateFields[] = "tenancy_info = ?";
            $updateValues[] = $input['tenancy_info'];
        } else {
            // If it's not valid JSON but a string, store as-is (for backward compatibility)
            $updateFields[] = "tenancy_info = ?";
            $updateValues[] = $input['tenancy_info'];
        }
    } elseif (!$tenancy_info_column_exists && isset($input['tenancy_info'])) {
        error_log("Warning: tenancy_info column does not exist. Run setup/add_step4_columns_complete.sql");
    }
    
    // Check if unattached_goods column exists
    $unattached_goods_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'unattached_goods'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $unattached_goods_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking unattached_goods column: " . $e->getMessage());
    }
    
    // Check if attached_goods_exceptions column exists
    $attached_goods_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'attached_goods_exceptions'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $attached_goods_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking attached_goods_exceptions column: " . $e->getMessage());
    }
    
    // Included Unattached Goods (JSON format)
    if ($unattached_goods_column_exists) {
        if (isset($input['unattached_goods_json'])) {
            // Validate and store JSON (supports both old string array and new detailed object format)
            $unattached_goods_json = $input['unattached_goods_json'];
            
            // Validate JSON format
            $decoded = json_decode($unattached_goods_json, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                // Valid JSON - store as is
                $updateFields[] = "unattached_goods = ?";
                $updateValues[] = $unattached_goods_json;
            } else {
                // Invalid JSON - store empty array
                error_log("Invalid unattached_goods JSON: " . json_last_error_msg());
                $updateFields[] = "unattached_goods = ?";
                $updateValues[] = json_encode([]);
            }
        } elseif (isset($input['included_items'])) {
            // Fallback: convert array to JSON (old format)
            $included_items = is_array($input['included_items']) ? $input['included_items'] : [];
            if (isset($input['included_other']) && !empty($input['included_other'])) {
                $included_items[] = 'Other: ' . $input['included_other'];
            }
            $updateFields[] = "unattached_goods = ?";
            $updateValues[] = json_encode($included_items);
        } elseif (isset($input['included_items_na']) && $input['included_items_na'] == '1') {
            // "Not Applicable" selected
            $updateFields[] = "unattached_goods = ?";
            $updateValues[] = json_encode([]);
        }
    }
    
    // Excluded Attached Goods (JSON format)
    if ($attached_goods_column_exists) {
        if (isset($input['attached_goods_exceptions_json'])) {
            // Validate and store JSON (supports both old string array and new detailed object format)
            $attached_goods_json = $input['attached_goods_exceptions_json'];
            
            // Validate JSON format
            $decoded = json_decode($attached_goods_json, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                // Valid JSON - store as is
                $updateFields[] = "attached_goods_exceptions = ?";
                $updateValues[] = $attached_goods_json;
            } else {
                // Invalid JSON - store empty array
                error_log("Invalid attached_goods_exceptions JSON: " . json_last_error_msg());
                $updateFields[] = "attached_goods_exceptions = ?";
                $updateValues[] = json_encode([]);
            }
        } elseif (isset($input['excluded_items'])) {
            // Fallback: convert array to JSON (old format)
            $excluded_items = is_array($input['excluded_items']) ? $input['excluded_items'] : [];
            if (isset($input['excluded_other']) && !empty($input['excluded_other'])) {
                $excluded_items[] = 'Other: ' . $input['excluded_other'];
            }
            $updateFields[] = "attached_goods_exceptions = ?";
            $updateValues[] = json_encode($excluded_items);
        } elseif (isset($input['excluded_items_na']) && $input['excluded_items_na'] == '1') {
            // "Not Applicable" selected
            $updateFields[] = "attached_goods_exceptions = ?";
            $updateValues[] = json_encode([]);
        }
    }
    
    // Energy Equipment (JSON format)
    // Check if energy_equipment column exists
    $energy_equipment_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'energy_equipment'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $energy_equipment_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking energy_equipment column: " . $e->getMessage());
    }
    
    if ($energy_equipment_column_exists) {
        if (isset($input['energy_equipment_json'])) {
            $energy_equipment_json = $input['energy_equipment_json'];
            
            // Validate JSON format
            $decoded = json_decode($energy_equipment_json, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $updateFields[] = "energy_equipment = ?";
                $updateValues[] = $energy_equipment_json;
            } else {
                error_log("Invalid energy_equipment JSON: " . json_last_error_msg());
                $updateFields[] = "energy_equipment = ?";
                $updateValues[] = json_encode([]);
            }
        }
    }
    
    // Legacy support: include_items and exclude_items (for backward compatibility)
    if (isset($input['include_items']) && !isset($input['unattached_goods_json'])) {
        $updateFields[] = "include_items = ?";
        $updateValues[] = $input['include_items'];
    }
    
    if (isset($input['exclude_items']) && !isset($input['attached_goods_exceptions_json'])) {
        $updateFields[] = "exclude_items = ?";
        $updateValues[] = $input['exclude_items'];
    }
    
    // No spouse flag
    // Check if has_spouse column exists
    $has_spouse_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'has_spouse'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $has_spouse_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking has_spouse column: " . $e->getMessage());
    }
    
    if ($has_spouse_column_exists && isset($input['no_spouse']) && $input['no_spouse'] == '1') {
        $updateFields[] = "has_spouse = ?";
        $updateValues[] = 0;
    } elseif (!$has_spouse_column_exists && isset($input['no_spouse'])) {
        error_log("Warning: has_spouse column does not exist. Run setup/add_step4_columns_complete.sql");
    }
    
    // Marital status
    // Check if marital_status column exists
    $marital_status_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'marital_status'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $marital_status_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking marital_status column: " . $e->getMessage());
    }
    
    if ($marital_status_column_exists && isset($input['marital_status'])) {
        $updateFields[] = "marital_status = ?";
        $updateValues[] = $input['marital_status'];
    } elseif (!$marital_status_column_exists && isset($input['marital_status'])) {
        error_log("Warning: marital_status column does not exist. Run setup/add_step4_columns_complete.sql");
    }
    
    // Spouse information (if marital_status is 'married')
    // Check if spouse columns exist
    $spouse_name_columns_exist = false;
    $spouse_contact_columns_exist = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME IN ('spouse_last_name', 'spouse_first_name', 'spouse_middle_name')");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $spouse_name_columns_exist = ($result['cnt'] >= 3);
        
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME IN ('spouse_email', 'spouse_phone', 'spouse_timezone', 'spouse_availability')");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $spouse_contact_columns_exist = ($result['cnt'] >= 4);
    } catch (Exception $e) {
        error_log("Error checking spouse columns: " . $e->getMessage());
    }
    
    // Save spouse name information
    if ($spouse_name_columns_exist) {
        if (isset($input['spouse_first_name'])) {
            $updateFields[] = "spouse_first_name = ?";
            $updateValues[] = $input['spouse_first_name'] ?? '';
        }
        if (isset($input['spouse_last_name'])) {
            $updateFields[] = "spouse_last_name = ?";
            $updateValues[] = $input['spouse_last_name'] ?? '';
        }
        if (isset($input['spouse_middle_name'])) {
            $updateFields[] = "spouse_middle_name = ?";
            $updateValues[] = $input['spouse_middle_name'] ?? '';
        }
    }
    
    // Save spouse contact information
    if ($spouse_contact_columns_exist) {
        if (isset($input['spouse_email'])) {
            $updateFields[] = "spouse_email = ?";
            $updateValues[] = $input['spouse_email'] ?? '';
        }
        if (isset($input['spouse_phone'])) {
            $updateFields[] = "spouse_phone = ?";
            $updateValues[] = $input['spouse_phone'] ?? '';
        }
        if (isset($input['spouse_timezone'])) {
            $updateFields[] = "spouse_timezone = ?";
            $updateValues[] = $input['spouse_timezone'] ?? '';
        }
        if (isset($input['spouse_availability'])) {
            $updateFields[] = "spouse_availability = ?";
            $updateValues[] = $input['spouse_availability'] ?? '';
        }
    }
    
    // Seller's Conditions (new JSON format)
    // Check if seller_conditions column exists
    $seller_conditions_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'seller_conditions'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $seller_conditions_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking seller_conditions column: " . $e->getMessage());
    }
    
    if ($seller_conditions_column_exists && isset($input['seller_conditions'])) {
        // Validate it's valid JSON
        $decoded = json_decode($input['seller_conditions'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            // Store as JSON string
            $updateFields[] = "seller_conditions = ?";
            $updateValues[] = $input['seller_conditions'];
            error_log("Step 4: Saving seller_conditions: " . substr($input['seller_conditions'], 0, 200));
        } else {
            error_log("Step 4: Warning - seller_conditions is not valid JSON: " . substr($input['seller_conditions'], 0, 100));
        }
    } elseif (!$seller_conditions_column_exists && isset($input['seller_conditions'])) {
        error_log("Warning: seller_conditions column does not exist. Run setup/add_seller_conditions_columns.sql");
    } else {
        error_log("Step 4: seller_conditions not provided in input");
    }
    
    // Seller's Conditions (backward compatibility)
    // Check if seller_conditions_text column exists
    $seller_conditions_text_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'seller_conditions_text'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $seller_conditions_text_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking seller_conditions_text column: " . $e->getMessage());
    }
    
    if ($seller_conditions_text_column_exists && isset($input['seller_conditions_text'])) {
        $updateFields[] = "seller_conditions_text = ?";
        $updateValues[] = $input['seller_conditions_text'];
        error_log("Step 4: Saving seller_conditions_text: " . substr($input['seller_conditions_text'], 0, 100));
    } elseif (!$seller_conditions_text_column_exists && isset($input['seller_conditions_text'])) {
        error_log("Warning: seller_conditions_text column does not exist. Run setup/add_seller_conditions_columns.sql");
    } else {
        error_log("Step 4: seller_conditions_text not provided in input");
    }
    
    // Check if seller_conditions_deadline column exists
    $seller_conditions_deadline_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'seller_conditions_deadline'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $seller_conditions_deadline_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking seller_conditions_deadline column: " . $e->getMessage());
    }
    
    if ($seller_conditions_deadline_column_exists && isset($input['seller_conditions_deadline'])) {
        if (!empty($input['seller_conditions_deadline'])) {
            $updateFields[] = "seller_conditions_deadline = ?";
            $updateValues[] = $input['seller_conditions_deadline'];
            error_log("Step 4: Saving seller_conditions_deadline: " . $input['seller_conditions_deadline']);
        } else {
            $updateFields[] = "seller_conditions_deadline = NULL";
            error_log("Step 4: seller_conditions_deadline is empty, setting to NULL");
        }
    } elseif (!$seller_conditions_deadline_column_exists && isset($input['seller_conditions_deadline'])) {
        error_log("Warning: seller_conditions_deadline column does not exist. Run setup/add_seller_conditions_columns.sql");
    } else {
        error_log("Step 4: seller_conditions_deadline not provided in input");
    }
    
    // RPR Selection (new design: required selection between RPR, Title Insurance, or Later)
    if (isset($input['rpr_selection'])) {
        $rpr_selection = $input['rpr_selection'];
        if (in_array($rpr_selection, ['rpr', 'title_insurance', 'later'])) {
            // Check if column exists
            $rpr_selection_column_exists = false;
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'rpr_selection'");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $rpr_selection_column_exists = ($result['cnt'] > 0);
            } catch (Exception $e) {
                error_log("Error checking rpr_selection column: " . $e->getMessage());
            }
            
            if ($rpr_selection_column_exists) {
                $updateFields[] = "rpr_selection = ?";
                $updateValues[] = $rpr_selection;
            } else {
                // Fallback: use has_rpr field (backward compatibility)
                $updateFields[] = "has_rpr = ?";
                $updateValues[] = $rpr_selection === 'rpr' ? 1 : 0;
            }
        }
    }
    
    // Title Insurance Cost Bearer
    if (isset($input['title_insurance_cost_bearer'])) {
        $cost_bearer = $input['title_insurance_cost_bearer'];
        if (in_array($cost_bearer, ['seller', 'buyer', '50:50'])) {
            // Check if column exists
            $cost_bearer_column_exists = false;
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'title_insurance_cost_bearer'");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $cost_bearer_column_exists = ($result['cnt'] > 0);
            } catch (Exception $e) {
                error_log("Error checking title_insurance_cost_bearer column: " . $e->getMessage());
            }
            
            if ($cost_bearer_column_exists) {
                $updateFields[] = "title_insurance_cost_bearer = ?";
                $updateValues[] = $cost_bearer;
            }
        }
    }
    
    // Legacy: RPR availability (for backward compatibility)
    if (isset($input['has_rpr']) && !isset($input['rpr_selection'])) {
        $updateFields[] = "has_rpr = ?";
        $updateValues[] = $input['has_rpr'] == '1' ? 1 : 0;
    }
    
    // Pre-closing document availability
    if (isset($input['has_city_compliance'])) {
        $updateFields[] = "has_city_compliance = ?";
        $updateValues[] = $input['has_city_compliance'] == '1' ? 1 : 0;
    }
    
    // Land Title Status (new design: radio selection - 'has' or 'later' only, 'none' removed)
    if (isset($input['land_title_status'])) {
        $land_title_status = $input['land_title_status'];
        // Convert 'none' to 'later' for backward compatibility
        if ($land_title_status === 'none') {
            $land_title_status = 'later';
        }
        if (in_array($land_title_status, ['has', 'later'])) {
            // Check if column exists
            $land_title_status_column_exists = false;
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'land_title_status'");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $land_title_status_column_exists = ($result['cnt'] > 0);
            } catch (Exception $e) {
                error_log("Error checking land_title_status column: " . $e->getMessage());
            }
            
            if ($land_title_status_column_exists) {
                $updateFields[] = "land_title_status = ?";
                $updateValues[] = $land_title_status;
            }
            
            // Also update has_land_title for backward compatibility
            $updateFields[] = "has_land_title = ?";
            $updateValues[] = $land_title_status === 'has' ? 1 : 0;
        }
    }
    
    // Legacy: Land Title availability (for backward compatibility)
    if (isset($input['has_land_title']) && !isset($input['land_title_status'])) {
        $updateFields[] = "has_land_title = ?";
        $updateValues[] = $input['has_land_title'] == '1' ? 1 : 0;
    }
    
    if (isset($input['has_legal_description'])) {
        $updateFields[] = "has_legal_description = ?";
        $updateValues[] = $input['has_legal_description'] == '1' ? 1 : 0;
    }
    
    // Legal Description (Plan/Block/Lot)
    if (isset($input['property_legal_plan'])) {
        $updateFields[] = "property_legal_plan = ?";
        $updateValues[] = $input['property_legal_plan'];
    }
    
    if (isset($input['property_legal_block'])) {
        $updateFields[] = "property_legal_block = ?";
        $updateValues[] = $input['property_legal_block'];
    }
    
    if (isset($input['property_legal_lot'])) {
        $updateFields[] = "property_legal_lot = ?";
        $updateValues[] = $input['property_legal_lot'];
    }
    
    // Legal Description "I will provide later" checkbox
    // Check if legal_description_later column exists
    $legal_description_later_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'legal_description_later'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $legal_description_later_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking legal_description_later column: " . $e->getMessage());
    }
    
    if ($legal_description_later_column_exists) {
        $legal_description_later = isset($input['legal_description_later']) ? ($input['legal_description_later'] == '1' || $input['legal_description_later'] === true ? 1 : 0) : 0;
        $updateFields[] = "legal_description_later = ?";
        $updateValues[] = $legal_description_later;
        error_log("💾 Saving legal_description_later: " . $legal_description_later . " (input value: " . ($input['legal_description_later'] ?? 'not set') . ")");
    } else {
        error_log("⚠️ legal_description_later column does not exist in post table");
    }
    
    // Title Encumbrances (Additional encumbrances seller wants buyer to assume)
    if (isset($input['title_encumbrances'])) {
        $updateFields[] = "title_encumbrances = ?";
        $updateValues[] = trim($input['title_encumbrances']);
    }
    
    // Monthly expenses (check each column exists)
    $monthly_columns = ['monthly_taxes', 'monthly_hoa', 'monthly_utilities', 'monthly_insurance'];
    foreach ($monthly_columns as $column) {
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = '$column'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($result['cnt'] > 0 && isset($input[$column])) {
                $updateFields[] = "$column = ?";
                $updateValues[] = (float)$input[$column];
            } elseif ($result['cnt'] == 0 && isset($input[$column])) {
                error_log("Warning: $column column does not exist. Run setup/add_step4_columns_complete.sql");
            }
        } catch (Exception $e) {
            error_log("Error checking $column column: " . $e->getMessage());
        }
    }
    
    // Material Latent Defects Disclosure (JSON)
    // Check if material_latent_defects column exists
    $material_latent_defects_column_exists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'material_latent_defects'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $material_latent_defects_column_exists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking material_latent_defects column: " . $e->getMessage());
    }
    
    if ($material_latent_defects_column_exists) {
        if (isset($input['material_latent_defects'])) {
            // Validate it's valid JSON
            $decoded = json_decode($input['material_latent_defects'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                // Store as JSON string
                $updateFields[] = "material_latent_defects = ?";
                $updateValues[] = $input['material_latent_defects'];
            } else {
                // If it's not valid JSON but a string, store as-is (for backward compatibility)
                $updateFields[] = "material_latent_defects = ?";
                $updateValues[] = $input['material_latent_defects'];
            }
        }
    } else {
        // Column doesn't exist - log warning but don't fail
        if (isset($input['material_latent_defects'])) {
            error_log("Warning: material_latent_defects column does not exist in post table. Data not saved.");
        }
    }
    
    // Update current step
    $updateFields[] = "current_step = ?";
    $updateValues[] = 4;
    
    // Update Manufactured/Mobile Home Legal Description if provided
    if (isset($input['mh_legal_description'])) {
        try {
            // Get existing manufactured_home_data
            $stmt = $pdo->prepare("SELECT manufactured_home_data FROM post WHERE post_id = ?");
            $stmt->execute([$post_id]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $mh_data = [];
            if (!empty($existing['manufactured_home_data'])) {
                $decoded = json_decode($existing['manufactured_home_data'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $mh_data = $decoded;
                }
            }
            
            // Update legal_description
            $mh_data['legal_description'] = trim($input['mh_legal_description']);
            
            // Save back to database
            $updateFields[] = "manufactured_home_data = ?";
            $updateValues[] = json_encode($mh_data);
        } catch (Exception $e) {
            error_log("Error updating MH legal description: " . $e->getMessage());
        }
    }
    
    // Save Energy Equipment Legal Conditions
    if (isset($input['energy_equipment_legal_conditions'])) {
        // Check if column exists
        $energyLegalColumnExists = false;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                 WHERE TABLE_SCHEMA = DATABASE() 
                                 AND TABLE_NAME = 'post' 
                                 AND COLUMN_NAME = 'energy_equipment_legal_conditions'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $energyLegalColumnExists = ($result['cnt'] > 0);
        } catch (Exception $e) {
            error_log("Error checking energy_equipment_legal_conditions column: " . $e->getMessage());
        }
        
        if ($energyLegalColumnExists) {
            $updateFields[] = "energy_equipment_legal_conditions = ?";
            $updateValues[] = trim($input['energy_equipment_legal_conditions']);
        }
    }
    
    // Update Condo Plan Number and Unit Number if provided
    if (isset($input['condo_plan_number']) || isset($input['condo_unit_number'])) {
        try {
            // Check if condo_data column exists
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
                // Get existing condo_data
                $stmt = $pdo->prepare("SELECT condo_data FROM post WHERE post_id = ?");
                $stmt->execute([$post_id]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $condo_data = [];
                if (!empty($existing['condo_data'])) {
                    $decoded = json_decode($existing['condo_data'], true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $condo_data = $decoded;
                    }
                }
                
                // Update plan_number and unit_number
                if (isset($input['condo_plan_number'])) {
                    $condo_data['plan_number'] = trim($input['condo_plan_number']);
                }
                if (isset($input['condo_unit_number'])) {
                    $condo_data['unit_number'] = trim($input['condo_unit_number']);
                }
                
                // Save back to database
                $updateFields[] = "condo_data = ?";
                $updateValues[] = json_encode($condo_data);
                
                error_log("Step 4: Updated condo_data with plan_number and unit_number for post_id=" . $post_id);
            } else {
                error_log("Step 4: condo_data column does not exist, skipping update");
            }
        } catch (Exception $e) {
            error_log("Error updating condo plan number and unit number: " . $e->getMessage());
        }
    }
    
    // Update modified timestamp
    $updateFields[] = "updated_at = NOW()";
    
    // Execute update if there are fields to update
    if (!empty($updateFields)) {
        $updateValues[] = $post_id;
        $updateValues[] = $user_id;
        
        $sql = "UPDATE post SET " . implode(", ", $updateFields) . " WHERE post_id = ? AND user_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($updateValues);
        
        error_log("Step 4: Updated " . count($updateFields) . " fields for post_id=" . $post_id);
        error_log("Step 4: Updated fields: " . implode(", ", array_map(function($field) {
            return preg_replace('/\s*=.*$/', '', $field);
        }, $updateFields)));
    } else {
        error_log("Step 4: WARNING - No fields to update! post_id=" . $post_id);
    }
    
    // Save availability schedules
    if (isset($input['availability_schedules_json'])) {
        try {
            // Check if availability_schedules table exists
            $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.TABLES 
                                WHERE TABLE_SCHEMA = DATABASE() 
                                AND TABLE_NAME = 'availability_schedules'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $tableExists = ($result['cnt'] > 0);
            
            if ($tableExists) {
                // Delete existing schedules for this post
                $stmt = $pdo->prepare("DELETE FROM availability_schedules WHERE post_id = ?");
                $stmt->execute([$post_id]);
                
                // Parse and insert new schedules
                $schedules = json_decode($input['availability_schedules_json'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($schedules)) {
                    foreach ($schedules as $schedule) {
                        if (!isset($schedule['rule_type']) || !isset($schedule['start_date']) || 
                            !isset($schedule['end_date']) || !isset($schedule['start_time']) || 
                            !isset($schedule['end_time'])) {
                            continue; // Skip invalid schedules
                        }
                        
                        $weekdays = null;
                        $specificDate = null;
                        
                        if ($schedule['rule_type'] === 'weekday' && isset($schedule['weekdays'])) {
                            $weekdays = json_encode($schedule['weekdays']);
                        } elseif ($schedule['rule_type'] === 'specific' && isset($schedule['specific_date'])) {
                            $specificDate = $schedule['specific_date'];
                        }
                        
                        $stmt = $pdo->prepare("INSERT INTO availability_schedules 
                                            (post_id, rule_type, start_date, end_date, start_time, end_time, weekdays, specific_date, created_at) 
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                        $stmt->execute([
                            $post_id,
                            $schedule['rule_type'],
                            $schedule['start_date'],
                            $schedule['end_date'],
                            $schedule['start_time'],
                            $schedule['end_time'],
                            $weekdays,
                            $specificDate
                        ]);
                    }
                    error_log("Step 4: Saved " . count($schedules) . " availability schedules for post_id=" . $post_id);
                }
            } else {
                error_log("Step 4: availability_schedules table does not exist. Run install_availability_schedules.php first.");
            }
        } catch (Exception $e) {
            error_log("Step 4: Error saving availability schedules: " . $e->getMessage());
            // Don't fail the entire save if schedules fail
        }
    }
    
    // Send JSON response first
    $response = json_encode([
        'success' => true,
        'message' => '저장되었습니다.',
        'post_id' => $post_id,
        'fields_updated' => count($updateFields)
    ]);
    
    // Clean the output buffer and send response
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    echo $response;
    
    // Flush and close the output buffer to send response to client
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    
    // Close the connection to client so PDF generation happens after response
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    
    // Now generate PDFs after response is sent
    // Start new output buffer to catch any PDF generation output
    ob_start();
    
    try {
        require_once __DIR__ . '/generate_goods_pdf_html.php';
        
        // Check if goods data exists
        $stmt = $pdo->prepare("SELECT unattached_goods, attached_goods_exceptions, tenancy_info, energy_equipment, material_latent_defects FROM post WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $post_result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($post_result) {
            // Generate Included Unattached Goods PDF
            if (!empty($post_result['unattached_goods'])) {
                $decoded = json_decode($post_result['unattached_goods'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !empty($decoded)) {
                    generateGoodsPDF($pdo, $post_id, $user_id, 'included', $decoded);
                }
            }
            
            // Generate Excluded Attached Goods PDF
            if (!empty($post_result['attached_goods_exceptions'])) {
                $decoded = json_decode($post_result['attached_goods_exceptions'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !empty($decoded)) {
                    generateGoodsPDF($pdo, $post_id, $user_id, 'excluded', $decoded);
                }
            }
            
            // Generate Tenancy Summary PDF
            if (!empty($post_result['tenancy_info'])) {
                $decoded = json_decode($post_result['tenancy_info'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    // Only generate if status is 'tenant'
                    if (isset($decoded['status']) && $decoded['status'] === 'tenant') {
                        generateTenancyPDF($pdo, $post_id, $user_id, $decoded);
                    }
                }
            }
            
            // Generate Energy & Equipment Summary PDF
            if (!empty($post_result['energy_equipment'])) {
                $decoded = json_decode($post_result['energy_equipment'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !empty($decoded)) {
                    generateEnergyEquipmentPDF($pdo, $post_id, $user_id, $decoded);
                }
            }
            
            // Generate Material Latent Defect Disclosure PDF
            if (!empty($post_result['material_latent_defects'])) {
                $decoded = json_decode($post_result['material_latent_defects'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    generateMaterialDefectPDF($pdo, $post_id, $user_id, $decoded);
                }
            }
        }
    } catch (Exception $e) {
        // Don't fail the save if PDF generation fails
        error_log("PDF generation error: " . $e->getMessage());
    }
    
    // Clear PDF generation output buffer
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Exit to prevent any further output
    exit;
    
} catch (Exception $e) {
    error_log("Save Step 4 error: " . $e->getMessage());
    
    // Clean output buffer before sending error response
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
}
