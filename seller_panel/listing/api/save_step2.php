<?php
/**
 * ListLeap - Save Step 2 API
 * Saves photos and description
 */

require_once __DIR__ . '/api_helper.php';
require_once __DIR__ . '/../../../config/env_loader.php';

// Initialize API
initializeAPI();
requirePost();
$userId = requireAuth();

try {
    $pdo = getDBConnection();
    
    // Get and validate post_id
    $postId = sanitizeNumeric($_POST['post_id'] ?? '');
    if (!$postId) {
        sendError('Invalid post ID');
    }
    
    // Verify ownership
    verifyPostOwnership($pdo, $postId, $userId);
    
    // Get and sanitize form data
    $highlights = $_POST['highlights'] ?? [];
    $headline = sanitizeString($_POST['headline'] ?? '', 50); // Optional now
    $title = sanitizeString($_POST['title'] ?? '', 255);
    $description = sanitizeString($_POST['description'] ?? '', 500);
    $isDraft = isset($_POST['is_draft']) && $_POST['is_draft'] === '1';
    
    // Validate highlights (max 10)
    if (count($highlights) > 10) {
        sendError('Maximum 10 features allowed');
    }
    
    // Validate required fields (if not draft)
    if (!$isDraft) {
        validateRequired([
            'title' => $title,
            'description' => $description
        ], [
            'title' => 'Title',
            'description' => 'Description'
        ]);
    }
    
    // Convert highlights to JSON
    $highlightsJson = json_encode($highlights);
    
    // Collect renovations data
    $renovations = $_POST['renovations'] ?? [];
    $renovationsData = [];
    
    // Kitchen Remodel
    if (in_array('kitchen_remodel', $renovations)) {
        $renovationsData['kitchen_remodel'] = true;
        $renovationsData['kitchen_year'] = sanitizeString($_POST['kitchen_year'] ?? '');
        $renovationsData['kitchen_changes'] = sanitizeString($_POST['kitchen_changes'] ?? '');
        $renovationsData['kitchen_notes'] = sanitizeString($_POST['kitchen_notes'] ?? '');
    }
    
    // Bathroom Remodel
    if (in_array('bathroom_remodel', $renovations)) {
        $renovationsData['bathroom_remodel'] = true;
        $renovationsData['bathroom_year'] = sanitizeString($_POST['bathroom_year'] ?? '');
        $renovationsData['bathroom_notes'] = sanitizeString($_POST['bathroom_notes'] ?? '');
    }
    
    // Flooring Upgrade
    if (in_array('flooring_upgrade', $renovations)) {
        $renovationsData['flooring_upgrade'] = true;
        $renovationsData['flooring_year'] = sanitizeString($_POST['flooring_year'] ?? '');
        $renovationsData['flooring_material'] = sanitizeString($_POST['flooring_material'] ?? '');
        $renovationsData['flooring_notes'] = sanitizeString($_POST['flooring_notes'] ?? '');
    }
    
    // Windows/Doors
    if (in_array('windows_doors', $renovations)) {
        $renovationsData['windows_doors'] = true;
        $renovationsData['windows_year'] = sanitizeString($_POST['windows_year'] ?? '');
        $renovationsData['windows_glass'] = sanitizeString($_POST['windows_glass'] ?? '');
        $renovationsData['windows_notes'] = sanitizeString($_POST['windows_notes'] ?? '');
    }
    
    // Roof
    if (in_array('roof', $renovations)) {
        $renovationsData['roof'] = true;
        $renovationsData['roof_year'] = sanitizeString($_POST['roof_year'] ?? '');
        $renovationsData['roof_notes'] = sanitizeString($_POST['roof_notes'] ?? '');
    }
    
    // Exterior Siding
    if (in_array('exterior_siding', $renovations)) {
        $renovationsData['exterior_siding'] = true;
        $renovationsData['siding_year'] = sanitizeString($_POST['siding_year'] ?? '');
        $renovationsData['siding_notes'] = sanitizeString($_POST['siding_notes'] ?? '');
    }
    
    $renovationsJson = json_encode($renovationsData);
    
    // Get energy equipment JSON (regular or condo)
    $energyEquipmentJson = '';
    $condoEnergyEquipmentJson = $_POST['condo_energy_equipment_json'] ?? '';
    
    if (!empty($condoEnergyEquipmentJson)) {
        // Validate condo energy equipment JSON format
        $decoded = json_decode($condoEnergyEquipmentJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Invalid condo_energy_equipment JSON: " . json_last_error_msg());
            $energyEquipmentJson = json_encode([]);
        } else {
            // Use condo energy equipment data
            $energyEquipmentJson = $condoEnergyEquipmentJson;
        }
    } else {
        // Get regular energy equipment JSON
        $energyEquipmentJson = $_POST['energy_equipment_json'] ?? '';
        if (!empty($energyEquipmentJson)) {
            // Validate JSON format
            $decoded = json_decode($energyEquipmentJson, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("Invalid energy_equipment JSON: " . json_last_error_msg());
                $energyEquipmentJson = json_encode([]);
            }
        } else {
            $energyEquipmentJson = json_encode([]);
        }
    }
    
    // Check if renovations_data column exists
    $renovationsColumnExists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'renovations_data'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $renovationsColumnExists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking renovations_data column: " . $e->getMessage());
    }
    
    // Check if energy_equipment column exists
    $energyEquipmentColumnExists = false;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                             AND TABLE_NAME = 'post' 
                             AND COLUMN_NAME = 'energy_equipment'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $energyEquipmentColumnExists = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking energy_equipment column: " . $e->getMessage());
    }
    
    // Update post
    $updateFields = [];
    $updateValues = [];
    
    $updateFields[] = "highlights = ?";
    $updateValues[] = $highlightsJson;
    
    if ($headline) {
        $updateFields[] = "headline = ?";
        $updateValues[] = $headline;
    }
    
    $updateFields[] = "title = ?";
    $updateValues[] = $title;
    
    $updateFields[] = "description = ?";
    $updateValues[] = $description;
    
    if ($renovationsColumnExists) {
        $updateFields[] = "renovations_data = ?";
        $updateValues[] = $renovationsJson;
    }
    
    // Handle condo energy equipment PDF uploads (permit/approval files) BEFORE database update
    if (!empty($condoEnergyEquipmentJson)) {
        $condoData = json_decode($condoEnergyEquipmentJson, true);
        $uploadDir = __DIR__ . '/../file_upload/';
        
        // Create directory if needed
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Handle EV Charger permit file
        if (isset($_FILES['condo_ev_permit_file']) && $_FILES['condo_ev_permit_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['condo_ev_permit_file'];
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if ($extension === 'pdf' && $file['size'] <= 10 * 1024 * 1024) { // Max 10MB
                // Validate PDF header
                $handle = fopen($file['tmp_name'], 'r');
                $header = fread($handle, 4);
                fclose($handle);
                
                if ($header === '%PDF') {
                    $uniqueName = uniqid() . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
                    $uploadPath = $uploadDir . $uniqueName;
                    
                    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                        $relativePath = 'seller_panel/listing/file_upload/' . $uniqueName;
                        $condoData['ev_permit_file'] = $relativePath;
                        $energyEquipmentJson = json_encode($condoData);
                    }
                }
            }
        }
        
        // Handle Heat Pump permit file
        if (isset($_FILES['condo_hp_permit_file']) && $_FILES['condo_hp_permit_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['condo_hp_permit_file'];
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if ($extension === 'pdf' && $file['size'] <= 10 * 1024 * 1024) { // Max 10MB
                // Validate PDF header
                $handle = fopen($file['tmp_name'], 'r');
                $header = fread($handle, 4);
                fclose($handle);
                
                if ($header === '%PDF') {
                    $uniqueName = uniqid() . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
                    $uploadPath = $uploadDir . $uniqueName;
                    
                    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                        $relativePath = 'seller_panel/listing/file_upload/' . $uniqueName;
                        $condoData['hp_permit_file'] = $relativePath;
                        $energyEquipmentJson = json_encode($condoData);
                    }
                }
            }
        }
    }
    
    if ($energyEquipmentColumnExists) {
        $updateFields[] = "energy_equipment = ?";
        $updateValues[] = $energyEquipmentJson;
    }
    
    $updateFields[] = "current_step = 2";
    $updateFields[] = "updated_at = NOW()";
    
    $updateValues[] = $postId;
    $updateValues[] = $userId;
    
    $sql = "UPDATE post SET " . implode(", ", $updateFields) . " WHERE post_id = ? AND user_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($updateValues);
    
    // Handle photo uploads
    $uploadedCount = 0;
    if (isset($_FILES['new_photos']) && !empty($_FILES['new_photos']['name'][0])) {
        // Check for PHP upload limit exceeded error
        $maxFileUploads = ini_get('max_file_uploads');
        $totalFiles = count($_FILES['new_photos']['name']);
        
        // Check if files exceed PHP max_file_uploads limit
        if ($maxFileUploads && $totalFiles > $maxFileUploads) {
            sendError('Too many files selected. Maximum ' . $maxFileUploads . ' files can be uploaded at once. Please upload files in smaller batches.');
        }
        
        // Check for upload errors before processing
        $uploadErrors = [];
        for ($i = 0; $i < $totalFiles; $i++) {
            if (isset($_FILES['new_photos']['error'][$i])) {
                $errorCode = $_FILES['new_photos']['error'][$i];
                if ($errorCode !== UPLOAD_ERR_OK && $errorCode !== UPLOAD_ERR_NO_FILE) {
                    // Handle specific upload errors
                    switch ($errorCode) {
                        case UPLOAD_ERR_INI_SIZE:
                        case UPLOAD_ERR_FORM_SIZE:
                            sendError('File size exceeds the maximum allowed limit. Please reduce file sizes or upload fewer files.');
                            break;
                        case UPLOAD_ERR_PARTIAL:
                            sendError('File upload was interrupted. Please try again.');
                            break;
                        case UPLOAD_ERR_NO_TMP_DIR:
                            sendError('Temporary folder is missing. Please contact support.');
                            break;
                        case UPLOAD_ERR_CANT_WRITE:
                            sendError('Failed to write file to disk. Please try again.');
                            break;
                        case UPLOAD_ERR_EXTENSION:
                            sendError('File upload was blocked by server configuration. Please contact support.');
                            break;
                        default:
                            sendError('File upload failed. Please try again or upload fewer files at once.');
                    }
                }
            }
        }
        
        $uploadDir = __DIR__ . '/../file_upload/';
        
        // Get current max order
        $stmt = $pdo->prepare("SELECT COALESCE(MAX(image_order), -1) as max_order FROM post_images WHERE post_id = ?");
        $stmt->execute([$postId]);
        $maxOrder = $stmt->fetch(PDO::FETCH_ASSOC)['max_order'];
        
        for ($i = 0; $i < $totalFiles; $i++) {
            $file = [
                'name' => $_FILES['new_photos']['name'][$i],
                'tmp_name' => $_FILES['new_photos']['tmp_name'][$i],
                'error' => $_FILES['new_photos']['error'][$i],
                'size' => $_FILES['new_photos']['size'][$i]
            ];
            
            // Skip files with errors (except NO_FILE which is fine)
            if ($file['error'] !== UPLOAD_ERR_OK && $file['error'] !== UPLOAD_ERR_NO_FILE) {
                continue;
            }
            
            // Skip if no file was uploaded
            if ($file['error'] === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
                continue;
            }
            
            $uniqueName = handleImageUpload($file, $uploadDir);
            
            if ($uniqueName) {
                $relativePath = 'seller_panel/listing/file_upload/' . $uniqueName;
                $imageOrder = $maxOrder + $uploadedCount + 1;
                
                // Insert into database
                $stmt = $pdo->prepare("INSERT INTO post_images (post_id, image_path, image_order) VALUES (?, ?, ?)");
                $stmt->execute([$postId, $relativePath, $imageOrder]);
                
                $uploadedCount++;
                
                // Set first image as main image if not set
                if ($uploadedCount === 1) {
                    $stmt = $pdo->prepare("UPDATE post SET main_image = ? WHERE post_id = ? AND main_image IS NULL");
                    $stmt->execute([$relativePath, $postId]);
                }
            }
        }
    }
    
    // Validate total photos (if not draft)
    if (!$isDraft) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM post_images WHERE post_id = ?");
        $stmt->execute([$postId]);
        $photoCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($photoCount < 5) {
            sendError('Minimum 5 photos required. Current: ' . $photoCount);
        }
    }
    
    sendSuccess('Saved successfully', [
        'post_id' => $postId,
        'uploaded_photos' => $uploadedCount
    ]);
    
} catch (PDOException $e) {
    logError('Step 2 database error', [
        'error' => $e->getMessage(),
        'user_id' => $userId ?? 'unknown',
        'post_id' => $postId ?? 'unknown'
    ]);
    sendError('Database error occurred', 500);
    
} catch (Exception $e) {
    logError('Step 2 error', [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    sendError('An error occurred: ' . $e->getMessage(), 500);
}
