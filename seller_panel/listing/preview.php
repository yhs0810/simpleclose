<?php
/**
 * ListLeap - Property Listing Preview & Publish
 * Step 6: Review and Publish
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Function to format property type for display
function formatPropertyType($propertyType) {
    if (empty($propertyType)) {
        return '';
    }
    
    // Map old values to new display names
    $typeMap = [
        'house' => 'Detached Single Family',
        'single_family' => 'Detached Single Family',
        'detached_single_family' => 'Detached Single Family',
        'semi_detached_duplex' => 'Semi-Detached Duplex',
        'townhouse' => 'Townhouse Rowhouse',
        'townhouse_rowhouse' => 'Townhouse Rowhouse',
        'apartment' => 'Condo Apartment',
        'condo' => 'Condo Apartment',
        'condo_apartment' => 'Condo Apartment',
        'manufactured_mobile' => 'Manufactured Mobile Home',
        'modular_container' => 'Modular Container Home',
        'other' => 'Other'
    ];
    
    // Check if we have a direct mapping
    if (isset($typeMap[$propertyType])) {
        return $typeMap[$propertyType];
    }
    
    // Otherwise, replace underscores with spaces and capitalize each word
    $formatted = str_replace('_', ' ', $propertyType);
    $formatted = ucwords(strtolower($formatted));
    
    return $formatted;
}

// Check if user is logged in OR if admin is accessing
$is_admin = false;
if (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin') {
    $is_admin = true;
} elseif (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/listing/preview.php'));
    exit;
}

// Check if draft exists - allow draft_id from GET parameter for admin access
$draft_id = null;
if ($is_admin && isset($_GET['draft_id'])) {
    $draft_id = (int)$_GET['draft_id'];
} else {
    $draft_id = $_SESSION['draft_post_id'] ?? null;
}

if (!$draft_id) {
    if ($is_admin) {
        header('Location: /admin/admin_panel.php');
        exit;
    } else {
        header('Location: /seller_panel/listing/step1.php');
        exit;
    }
}

try {
    $pdo = getDBConnection();
    
    // Get draft data with all info - allow admin to view any post
    if ($is_admin) {
        $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ?");
        $stmt->execute([$draft_id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
        $stmt->execute([$draft_id, $_SESSION['user_id']]);
    }
    $draft = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$draft) {
        if ($is_admin) {
            header('Location: /admin/admin_panel.php?error=Post not found');
            exit;
        } else {
            header('Location: /seller_panel/listing/step1.php');
            exit;
        }
    }
    
    // Get images
    $stmt = $pdo->prepare("SELECT * FROM post_images WHERE post_id = ? ORDER BY image_order ASC");
    $stmt->execute([$draft_id]);
    $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get selected plan details
    $plan_details = null;
    if ($draft['plan_type']) {
        $stmt = $pdo->prepare("SELECT * FROM plans WHERE plan_type = ?");
        $stmt->execute([$draft['plan_type']]);
        $plan_details = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Parse highlights
    $highlights_raw = json_decode($draft['highlights'] ?? '[]', true);
    $highlights = [];
    if (is_array($highlights_raw)) {
        // Handle both formats:
        // 1. Indexed array: ['new_roof', 'energy_efficient', ...]
        // 2. Associative array: ['new_roof' => true, 'energy_efficient' => true, ...]
        if (array_keys($highlights_raw) !== range(0, count($highlights_raw) - 1)) {
            // It's an associative array, get the keys where value is truthy
            foreach ($highlights_raw as $key => $value) {
                if ($value) {
                    $highlights[] = $key;
                }
            }
        } else {
            // It's already an indexed array
            $highlights = $highlights_raw;
        }
    }
    
    // Get legal documents
    $legal_docs = [];
    try {
        // Use COALESCE to handle both created_at and upload_date columns
        $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? ORDER BY COALESCE(created_at, upload_date) DESC");
        $stmt->execute([$draft_id]);
        $legal_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching legal documents: " . $e->getMessage());
        // Try alternative query if created_at doesn't exist
        try {
            $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? ORDER BY upload_date DESC");
            $stmt->execute([$draft_id]);
            $legal_docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e2) {
            error_log("Error fetching legal documents (fallback): " . $e2->getMessage());
        }
    }
    
    // Group documents by type, removing duplicates (same post_id + document_type + original_filename)
    $docs_by_type = [];
    $seen_files = []; // Track seen files to prevent duplicates
    
    foreach ($legal_docs as $doc) {
        // Only include documents that have valid id and file_path
        if (!empty($doc['id']) && !empty($doc['file_path'])) {
            $doc_type = $doc['document_type'];
            $original_filename = $doc['original_filename'] ?? $doc['file_name'] ?? '';
            
            // Create unique key for this file (post_id + document_type + original_filename)
            $file_key = $draft_id . '_' . $doc_type . '_' . strtolower(trim($original_filename));
            
            // Only add if we haven't seen this file before
            if (!isset($seen_files[$file_key])) {
                $seen_files[$file_key] = true;
                $docs_by_type[$doc_type][] = $doc;
            } else {
                // Log duplicate for debugging
                error_log("⚠️ Preview: Duplicate file detected and skipped: " . $original_filename . " (ID: " . $doc['id'] . ", Type: " . $doc_type . ")");
            }
        }
    }
    
    // Debug: Log all document types found
    if (!empty($docs_by_type)) {
        error_log("Preview Debug - Total legal documents: " . count($legal_docs));
        error_log("Preview Debug - Document types found: " . implode(', ', array_keys($docs_by_type)));
        foreach ($docs_by_type as $type => $docs) {
            error_log("Preview Debug - $type: " . count($docs) . " file(s)");
        }
    } else {
        error_log("Preview Debug - No legal documents found for post_id: $draft_id");
    }
    
    // Get availability schedules
    $availability_schedules = [];
    try {
        $stmt = $pdo->prepare("SELECT * FROM availability_schedules WHERE post_id = ? ORDER BY start_date, start_time");
        $stmt->execute([$draft_id]);
        $availability_schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // Table might not exist yet
        error_log("Error fetching availability schedules: " . $e->getMessage());
    }
    
    // Get lawyer info if selected
    $lawyer_info = null;
    if (!empty($draft['lawyer_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM lawyer WHERE lawyer_id = ?");
            $stmt->execute([$draft['lawyer_id']]);
            $lawyer_info = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error fetching lawyer: " . $e->getMessage());
        }
    }
    
    // Parse manual lawyer info if exists
    $manual_lawyer_info = null;
    if (!empty($draft['manual_lawyer_info'])) {
        $decoded = json_decode($draft['manual_lawyer_info'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $manual_lawyer_info = $decoded;
        }
    }
    
    // Get seller info if builder
    $seller_info = null;
    try {
        $stmt = $pdo->prepare("SELECT * FROM listing_seller_info WHERE post_id = ?");
        $stmt->execute([$draft_id]);
        $seller_info = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // Table might not exist
    }
    
    // Parse renovations data
    $renovations_data = [];
    if (!empty($draft['renovations_data'])) {
        $decoded = json_decode($draft['renovations_data'], true);
        if (is_array($decoded)) {
            $renovations_data = $decoded;
        }
    }
    
    // Parse JSON data
    $material_defects = null;
    if (!empty($draft['material_latent_defects'])) {
        $decoded = json_decode($draft['material_latent_defects'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $material_defects = $decoded;
        }
    }
    
    // Parse included unattached goods (new format: {items: [], this_applies_to_me: bool, not_applicable: bool, walkthrough_disclaimer: bool})
    $included_items = [];
    $included_this_applies = false;
    $included_not_applicable = false;
    $included_walkthrough_disclaimer = false;
    if (!empty($draft['unattached_goods'])) {
        $decoded = json_decode($draft['unattached_goods'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            // Check if it's the new format (object with items array)
            if (isset($decoded['items']) && is_array($decoded['items'])) {
                // New format
                $included_items = $decoded['items'] ?? [];
                $included_this_applies = $decoded['this_applies_to_me'] ?? false;
                $included_not_applicable = $decoded['not_applicable'] ?? false;
                $included_walkthrough_disclaimer = $decoded['walkthrough_disclaimer'] ?? false;
                
                // Debug: Log parsed items
                error_log("preview.php: Parsed included items (new format): " . count($included_items) . " items");
                if (!empty($included_items)) {
                    error_log("preview.php: First item: " . json_encode($included_items[0] ?? []));
                }
            } else {
                // Old format (array of items)
                $included_items = $decoded;
                error_log("preview.php: Parsed included items (old format): " . count($included_items) . " items");
            }
        } else {
            error_log("preview.php: Failed to parse unattached_goods JSON: " . json_last_error_msg());
        }
    } else {
        error_log("preview.php: unattached_goods is empty or not set");
    }
    
    // Parse excluded attached goods (new format: {items: [], this_applies_to_me: bool, not_applicable: bool, walkthrough_disclaimer: bool})
    $excluded_items = [];
    $excluded_this_applies = false;
    $excluded_not_applicable = false;
    $excluded_walkthrough_disclaimer = false;
    if (!empty($draft['attached_goods_exceptions'])) {
        $decoded = json_decode($draft['attached_goods_exceptions'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            // Check if it's the new format (object with items array)
            if (isset($decoded['items']) && is_array($decoded['items'])) {
                // New format
                $excluded_items = $decoded['items'] ?? [];
                $excluded_this_applies = $decoded['this_applies_to_me'] ?? false;
                $excluded_not_applicable = $decoded['not_applicable'] ?? false;
                $excluded_walkthrough_disclaimer = $decoded['walkthrough_disclaimer'] ?? false;
                
                // Debug: Log parsed items
                error_log("preview.php: Parsed excluded items (new format): " . count($excluded_items) . " items");
                if (!empty($excluded_items)) {
                    error_log("preview.php: First excluded item: " . json_encode($excluded_items[0] ?? []));
                }
            } else {
                // Old format (array of items)
                $excluded_items = $decoded;
                error_log("preview.php: Parsed excluded items (old format): " . count($excluded_items) . " items");
            }
        } else {
            error_log("preview.php: Failed to parse attached_goods_exceptions JSON: " . json_last_error_msg());
        }
    } else {
        error_log("preview.php: attached_goods_exceptions is empty or not set");
    }
    
    $tenancy_data = null;
    if (!empty($draft['tenancy_info'])) {
        $decoded = json_decode($draft['tenancy_info'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $tenancy_data = $decoded;
        }
    }
    
    // Parse energy equipment data (similar to post.php)
    $energy_equipment = [];
    $energy_equipment_applicable = 'no';
    // Try both column names: energy_equipment_json and energy_equipment
    $energy_json = $draft['energy_equipment_json'] ?? $draft['energy_equipment'] ?? null;
    if (!empty($energy_json)) {
        $json_string = $energy_json;
        $decoded = json_decode($json_string, true);
        
        if ($decoded !== null && is_array($decoded)) {
            // Check if it's the new format (object with applicable and equipment array)
            if (isset($decoded['applicable']) && isset($decoded['equipment'])) {
                $energy_equipment_applicable = $decoded['applicable'] ?? 'no';
                $energy_equipment = is_array($decoded['equipment']) ? $decoded['equipment'] : [];
            } else {
                // Old format - array of equipment
                $energy_equipment = $decoded;
                $energy_equipment_applicable = 'yes';
            }
        }
    }
    
    // Parse seller conditions JSON
    $seller_conditions = [];
    if (!empty($draft['seller_conditions'])) {
        $decoded = json_decode($draft['seller_conditions'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $seller_conditions = $decoded;
        }
    }
    // Backward compatibility: convert old seller_conditions_text to new format
    if (empty($seller_conditions) && !empty($draft['seller_conditions_text'])) {
        $seller_conditions = [[
            'type' => 'other',
            'text' => $draft['seller_conditions_text'],
            'deadline' => $draft['seller_conditions_deadline'] ?? null
        ]];
    }
    
    // Check if condo
    $is_condo = isset($draft['property_type']) && strpos(strtolower($draft['property_type']), 'condo') !== false;
    
    // Parse manufactured home data
    $manufactured_home_data = null;
    $is_manufactured_mobile = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'manufactured') !== false || 
         strpos(strtolower($draft['property_type']), 'mobile') !== false);
    
    if ($is_manufactured_mobile) {
        // Check if manufactured_home_data column exists in database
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
        
        // Try to get manufactured_home_data from database
        if ($manufacturedHomeDataColumnExists && isset($draft['manufactured_home_data']) && $draft['manufactured_home_data'] !== null) {
            $raw_data = $draft['manufactured_home_data'];
            
            // MySQL JSON columns can be returned as strings or already decoded
            // Handle both JSON string and already decoded array/object
            if (is_string($raw_data)) {
                // Try to decode JSON string
                $decoded = json_decode($raw_data, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Error decoding manufactured_home_data JSON: " . json_last_error_msg() . " | Raw: " . substr($raw_data, 0, 200));
                    $decoded = null;
                }
            } else if (is_array($raw_data)) {
                // Already decoded array
                $decoded = $raw_data;
            } else if (is_object($raw_data)) {
                // Convert object to array
                $decoded = json_decode(json_encode($raw_data), true);
            } else {
                $decoded = null;
            }
            
            if ($decoded !== null && is_array($decoded) && count($decoded) > 0) {
                $manufactured_home_data = $decoded;
                
                // Debug: Log what we found
                $nonEmptyKeys = [];
                foreach ($decoded as $key => $value) {
                    if (is_array($value)) {
                        if (!empty($value)) {
                            $nonEmptyKeys[] = $key . ' (array with ' . count($value) . ' items)';
                        }
                    } else if (!empty($value) && trim($value) !== '') {
                        $nonEmptyKeys[] = $key . ' = "' . substr($value, 0, 50) . '"';
                    }
                }
                error_log("Preview: Found manufactured_home_data with " . count($decoded) . " keys. Non-empty: " . (count($nonEmptyKeys) > 0 ? implode(', ', $nonEmptyKeys) : 'none'));
            } else {
                if ($decoded === null) {
                    error_log("manufactured_home_data could not be decoded. Type: " . gettype($raw_data));
                } else {
                    error_log("manufactured_home_data is empty array or invalid format.");
                }
                $manufactured_home_data = null;
            }
        } else {
            if (!$manufacturedHomeDataColumnExists) {
                error_log("manufactured_home_data column does not exist in post table. Please run migration SQL.");
            } else {
                error_log("manufactured_home_data is empty or null for manufactured/mobile home property. property_type: " . ($draft['property_type'] ?? 'not set') . " | post_id: " . ($draft_id ?? 'not set'));
            }
            $manufactured_home_data = null;
        }
    }
    
    // Parse condo data
    $condo_data = null;
    $is_condo_preview = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'condo') !== false || 
         strpos(strtolower($draft['property_type']), 'apartment') !== false);
    $is_townhouse_preview = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'townhouse') !== false || 
         strpos(strtolower($draft['property_type']), 'rowhouse') !== false);
    
    if ($is_condo_preview || $is_townhouse_preview) {
        // Check if condo_data column exists in database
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
        
        // Try to get condo_data from database
        if ($condoDataColumnExists) {
            error_log("Preview: condo_data column exists. Checking draft['condo_data']...");
            if (isset($draft['condo_data'])) {
                $raw_data = $draft['condo_data'];
                error_log("Preview: draft['condo_data'] is set. Type: " . gettype($raw_data) . ", Value: " . (is_string($raw_data) ? substr($raw_data, 0, 500) : json_encode($raw_data)));
                
                // MySQL JSON columns can be returned as strings or already decoded
                if (is_string($raw_data)) {
                    $decoded = json_decode($raw_data, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        error_log("Error decoding condo_data JSON: " . json_last_error_msg() . " | Raw: " . substr($raw_data, 0, 200));
                        $decoded = null;
                    } else {
                        error_log("Preview: Successfully decoded condo_data JSON. Keys: " . (is_array($decoded) ? implode(', ', array_keys($decoded)) : 'not an array'));
                    }
                } else if (is_array($raw_data)) {
                    $decoded = $raw_data;
                    error_log("Preview: condo_data is already an array. Keys: " . implode(', ', array_keys($decoded)));
                } else if (is_object($raw_data)) {
                    $decoded = json_decode(json_encode($raw_data), true);
                    error_log("Preview: Converted condo_data from object to array. Keys: " . (is_array($decoded) ? implode(', ', array_keys($decoded)) : 'not an array'));
                } else {
                    error_log("Preview: condo_data is neither string, array, nor object. Type: " . gettype($raw_data));
                    $decoded = null;
                }
                
                if ($decoded !== null && is_array($decoded)) {
                    // Always set condo_data if we have a decoded array, even if values are empty
                    // The display logic will handle empty values
                    $condo_data = $decoded;
                    // Debug: Log what we found
                    error_log("Preview: Found condo_data with " . count($decoded) . " keys: " . implode(', ', array_keys($decoded)));
                    
                    // Log non-empty values for debugging
                    $nonEmptyKeys = [];
                    foreach ($decoded as $key => $value) {
                        if (is_array($value)) {
                            if (!empty($value)) {
                                $nonEmptyKeys[] = $key . ' (array with ' . count($value) . ' items)';
                            }
                        } else if (!empty($value) && trim($value) !== '') {
                            $nonEmptyKeys[] = $key . ' = "' . substr($value, 0, 50) . '"';
                        }
                    }
                    if (!empty($nonEmptyKeys)) {
                        error_log("Preview: condo_data non-empty keys: " . implode(', ', $nonEmptyKeys));
                    } else {
                        error_log("Preview: condo_data has no non-empty values. All keys are empty.");
                    }
                } else {
                    error_log("Preview: condo_data could not be decoded or is not an array. property_type: " . ($draft['property_type'] ?? 'not set') . " | post_id: " . ($draft_id ?? 'not set'));
                    // Try to get raw value for debugging
                    if (isset($draft['condo_data'])) {
                        error_log("Preview: Raw condo_data value: " . substr(json_encode($draft['condo_data']), 0, 500));
                    }
                }
            } else {
                error_log("Preview: draft['condo_data'] is not set. property_type: " . ($draft['property_type'] ?? 'not set') . " | post_id: " . ($draft_id ?? 'not set'));
            }
        } else {
            error_log("Preview: condo_data column does not exist in post table.");
        }
    }
    
    // Parse modular container data
    $modular_container_data = null;
    $is_modular_container = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'modular') !== false || 
         strpos(strtolower($draft['property_type']), 'container') !== false);
    
    if ($is_modular_container) {
        // Check if modular_container_data column exists in database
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
        
        // Try to get modular_container_data from database
        if ($modularContainerDataColumnExists) {
            if (isset($draft['modular_container_data'])) {
                $raw_data = $draft['modular_container_data'];
                
                // MySQL JSON columns can be returned as strings or already decoded
                if (is_string($raw_data)) {
                    $decoded = json_decode($raw_data, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        error_log("Error decoding modular_container_data JSON: " . json_last_error_msg() . " | Raw: " . substr($raw_data, 0, 200));
                        $decoded = null;
                    }
                } else if (is_array($raw_data)) {
                    $decoded = $raw_data;
                } else if (is_object($raw_data)) {
                    $decoded = json_decode(json_encode($raw_data), true);
                } else {
                    $decoded = null;
                }
                
                if ($decoded !== null && is_array($decoded)) {
                    $modular_container_data = $decoded;
                    error_log("Preview: Found modular_container_data with " . count($decoded) . " keys: " . implode(', ', array_keys($decoded)));
                }
            }
        } else {
            error_log("Preview: modular_container_data column does not exist in post table.");
        }
    }
    
    // Parse semi-detached data
    $semi_detached_data = null;
    $is_semi_detached = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'semi_detached') !== false || 
         strpos(strtolower($draft['property_type']), 'duplex') !== false);
    
    if ($is_semi_detached) {
        // Check if semi_detached_data column exists in database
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
        
        // Try to get semi_detached_data from database
        if ($semiDetachedDataColumnExists && isset($draft['semi_detached_data']) && $draft['semi_detached_data'] !== null) {
            $raw_data = $draft['semi_detached_data'];
            
            // MySQL JSON columns can be returned as strings or already decoded
            if (is_string($raw_data)) {
                $decoded = json_decode($raw_data, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Error decoding semi_detached_data JSON: " . json_last_error_msg());
                    $decoded = null;
                }
            } else if (is_array($raw_data)) {
                $decoded = $raw_data;
            } else if (is_object($raw_data)) {
                $decoded = json_decode(json_encode($raw_data), true);
            } else {
                $decoded = null;
            }
            
            if ($decoded !== null && is_array($decoded) && count($decoded) > 0) {
                $semi_detached_data = $decoded;
            }
        }
    }
    
    // Parse detached_data (for detached/single family properties)
    $detached_data = null;
    $is_detached = isset($draft['property_type']) && 
        (strpos(strtolower($draft['property_type']), 'detached') !== false || 
         strpos(strtolower($draft['property_type']), 'house') !== false ||
         strpos(strtolower($draft['property_type']), 'single_family') !== false);
    
    if ($is_detached && isset($draft['detached_data']) && $draft['detached_data'] !== null) {
        $raw_data = $draft['detached_data'];
        
        // MySQL JSON columns can be returned as strings or already decoded
        if (is_string($raw_data)) {
            $decoded = json_decode($raw_data, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("Error decoding detached_data JSON: " . json_last_error_msg());
                $decoded = null;
            }
        } else if (is_array($raw_data)) {
            $decoded = $raw_data;
        } else if (is_object($raw_data)) {
            $decoded = json_decode(json_encode($raw_data), true);
        } else {
            $decoded = null;
        }
        
        if ($decoded !== null && is_array($decoded) && count($decoded) > 0) {
            $detached_data = $decoded;
        }
    }
    
} catch (Exception $e) {
    error_log("Preview error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review & Publish - ListLeap</title>
    <link rel="stylesheet" href="css/steps.css">
    <link rel="stylesheet" href="css/preview.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="container">
        <!-- Header -->
        <header class="header">
            <div class="logo">
                <a href="/index.php">
                    <img src="/logo/Transparent (1).png" alt="SimpleClose" width="202" height="59">
                </a>
            </div>
            <div class="header-actions">
                <button class="questions-btn">Questions?</button>
                <button class="save-exit-btn" onclick="window.location.href='/seller_panel/my_lists.php'">Exit</button>
            </div>
        </header>

        <!-- Progress Bar -->
        <div class="progress-bar">
            <div class="progress-fill" style="width: 100%;"></div>
        </div>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper" style="max-width: 1200px;">
                <!-- Step Info -->
                <div class="step-info">
                    <p class="step-label">Final Review</p>
                    <h1 class="step-title">Review and Publish Your Listing</h1>
                    <p class="step-description">
                        Please review all information carefully. You can edit any section before publishing.
                    </p>
                </div>

                <!-- Preview Sections -->
                <div class="preview-container">
                    
                    <!-- STEP 1: Property Details -->
                <div class="preview-card">
                    <div class="preview-section">
                            <div class="section-header">
                                <h3 class="section-title">Step 1: Property Details</h3>
                                <button type="button" class="btn-edit" onclick="window.location.href='/seller_panel/listing/step1.php?draft_id=<?= $draft_id ?>'">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                            Edit
                        </button>
                    </div>
                        <div class="detail-grid">
                            <div class="detail-item">
                                <span class="detail-label">Type</span>
                                <span class="detail-value"><?= htmlspecialchars(formatPropertyType($draft['property_type'] ?? '')) ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Area</span>
                                <span class="detail-value"><?= number_format($draft['area']) ?> sqft</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Bedrooms</span>
                                <span class="detail-value"><?= $draft['bedrooms'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Bathrooms</span>
                                <span class="detail-value"><?= $draft['bathrooms'] ?></span>
                            </div>
                            <?php if ($draft['lot_size']): ?>
                            <div class="detail-item">
                                <span class="detail-label">Lot Size</span>
                                <span class="detail-value"><?= number_format($draft['lot_size']) ?> sqft</span>
                            </div>
                            <?php endif; ?>
                            <?php if ($draft['basement_type'] && $draft['basement_type'] !== 'none'): ?>
                            <div class="detail-item">
                                <span class="detail-label">Basement</span>
                                <span class="detail-value"><?= ucfirst(str_replace('_', ' ', $draft['basement_type'])) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($draft['address'])): ?>
                            <div class="detail-item" style="grid-column: span 2;">
                                <span class="detail-label">Address</span>
                                <span class="detail-value"><?= htmlspecialchars($draft['address']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($draft['parking_type']) && $draft['parking_type'] !== 'none'): ?>
                            <div class="detail-item">
                                <span class="detail-label">Parking</span>
                                <span class="detail-value"><?= ucfirst(str_replace('_', ' ', $draft['parking_type'])) ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Property Features (Exterior, Roof, Heating, Cooling) - For Semi-Detached -->
                        <?php if ($is_semi_detached && $semi_detached_data): ?>
                        <?php
                        // Get from semi_detached_data first
                        $semi_exterior = $semi_detached_data['exterior'] ?? [];
                        $semi_roof = $semi_detached_data['roof'] ?? [];
                        $semi_heating = $semi_detached_data['heating'] ?? [];
                        $semi_cooling = $semi_detached_data['cooling'] ?? [];
                        
                        // If not found in semi_detached_data, try individual columns as fallback
                        if (empty($semi_exterior) && !empty($draft['exterior'])) {
                            $decoded = is_array($draft['exterior']) ? $draft['exterior'] : json_decode($draft['exterior'], true);
                            if ($decoded && is_array($decoded)) {
                                $semi_exterior = $decoded;
                            }
                        }
                        if (empty($semi_roof) && !empty($draft['roof'])) {
                            $decoded = is_array($draft['roof']) ? $draft['roof'] : json_decode($draft['roof'], true);
                            if ($decoded && is_array($decoded)) {
                                $semi_roof = $decoded;
                            }
                        }
                        if (empty($semi_heating) && !empty($draft['heating'])) {
                            $decoded = is_array($draft['heating']) ? $draft['heating'] : json_decode($draft['heating'], true);
                            if ($decoded && is_array($decoded)) {
                                $semi_heating = $decoded;
                            }
                        }
                        if (empty($semi_cooling) && !empty($draft['cooling'])) {
                            $decoded = is_array($draft['cooling']) ? $draft['cooling'] : json_decode($draft['cooling'], true);
                            if ($decoded && is_array($decoded)) {
                                $semi_cooling = $decoded;
                            }
                        }
                        
                        // Get "other" fields - check both semi_detached_data and draft columns
                        $semi_exterior_other = $semi_detached_data['exterior_other'] ?? '';
                        $semi_roof_other = $semi_detached_data['roof_other'] ?? '';
                        $semi_heating_other = $semi_detached_data['heating_other'] ?? '';
                        $semi_cooling_other = $semi_detached_data['cooling_other'] ?? '';
                        
                        // Fallback to draft columns if not in semi_detached_data
                        if (empty($semi_exterior_other) && !empty($draft['exterior_other'])) {
                            $semi_exterior_other = $draft['exterior_other'];
                        }
                        if (empty($semi_roof_other) && !empty($draft['roof_other'])) {
                            $semi_roof_other = $draft['roof_other'];
                        }
                        if (empty($semi_heating_other) && !empty($draft['heating_other'])) {
                            $semi_heating_other = $draft['heating_other'];
                        }
                        if (empty($semi_cooling_other) && !empty($draft['cooling_other'])) {
                            $semi_cooling_other = $draft['cooling_other'];
                        }
                        
                        // Ensure arrays are properly formatted
                        if (!is_array($semi_exterior)) {
                            $semi_exterior = [];
                        }
                        if (!is_array($semi_roof)) {
                            $semi_roof = [];
                        }
                        if (!is_array($semi_heating)) {
                            $semi_heating = [];
                        }
                        if (!is_array($semi_cooling)) {
                            $semi_cooling = [];
                        }
                        
                        // Always show Property Features section if any data exists
                        if (!empty($semi_exterior) || !empty($semi_roof) || !empty($semi_heating) || !empty($semi_cooling)):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Property Features</h5>
                            <div class="info-grid">
                                <?php if (!empty($semi_exterior) && is_array($semi_exterior)): ?>
                                <div class="info-item">
                                    <span class="info-label">Exterior</span>
                                    <span class="info-value">
                                        <?php
                                        $exteriorLabels = [
                                            'vinyl' => 'Vinyl',
                                            'stucco' => 'Stucco',
                                            'brick' => 'Brick',
                                            'wood' => 'Wood',
                                            'metal' => 'Metal'
                                        ];
                                        $exteriorList = [];
                                        foreach ($semi_exterior as $exterior) {
                                            if (isset($exteriorLabels[$exterior])) {
                                                $exteriorList[] = $exteriorLabels[$exterior];
                                            } else {
                                                $exteriorList[] = ucfirst(str_replace('_', ' ', $exterior));
                                            }
                                        }
                                        // Add custom exterior if exists
                                        if (!empty($semi_exterior_other)) {
                                            $exteriorList[] = htmlspecialchars($semi_exterior_other);
                                        }
                                        echo implode(', ', $exteriorList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($semi_roof) && is_array($semi_roof)): ?>
                                <div class="info-item">
                                    <span class="info-label">Roof</span>
                                    <span class="info-value">
                                        <?php
                                        $roofLabels = [
                                            'asphalt_shingles' => 'Asphalt Shingles',
                                            'metal' => 'Metal',
                                            'tile' => 'Tile',
                                            'flat_membrane' => 'Flat / Membrane'
                                        ];
                                        $roofList = [];
                                        foreach ($semi_roof as $roof) {
                                            if (isset($roofLabels[$roof])) {
                                                $roofList[] = $roofLabels[$roof];
                                            } else {
                                                $roofList[] = ucfirst(str_replace('_', ' ', $roof));
                                            }
                                        }
                                        // Add custom roof if exists
                                        if (!empty($semi_roof_other)) {
                                            $roofList[] = htmlspecialchars($semi_roof_other);
                                        }
                                        echo implode(', ', $roofList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($semi_heating) && is_array($semi_heating)): ?>
                                <div class="heating-info-row" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Heating</h6>
                                    
                                        <?php
                                        $heatingLabels = [
                                            'forced_air_gas' => 'Forced Air (Gas)',
                                            'forced_air_electric' => 'Forced Air (Electric)',
                                            'heat_pump_heating' => 'Heat Pump (Heating)',
                                            'electric_baseboard' => 'Electric Baseboard',
                                            'hydronic_baseboard_boiler' => 'Hydronic Baseboard (Boiler)',
                                            'in_floor_heating' => 'In-floor Heating',
                                            'propane_oil_furnace' => 'Propane/Oil Furnace',
                                            'wood_pellet_stove' => 'Wood/Pellet Stove',
                                            'other' => 'Other'
                                        ];
                                        
                                        // Separate primary and supplemental heating
                                        $primaryHeatingValue = !empty($semi_heating) ? $semi_heating[0] : null;
                                        
                                        // Get supplemental heating from semi_detached_data
                                        $supplementalHeatingValues = $semi_detached_data['supplemental_heating'] ?? [];
                                        if (!is_array($supplementalHeatingValues)) {
                                            $supplementalHeatingValues = [];
                                        }
                                        
                                        $supplementalPrefix = 'supp_';
                                        
                                        // Start single grid for all heating info (primary + supplemental)
                                        // Match heating layout: auto-fit columns with comfortable spacing
                                        echo '<div class="info-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); column-gap: 28px; row-gap: 10px; align-items: flex-start;">';
                                        
                                        // Primary Heating
                                        if ($primaryHeatingValue && in_array($primaryHeatingValue, ['forced_air_gas', 'forced_air_electric', 'heat_pump_heating', 'electric_baseboard', 'hydronic_baseboard_boiler', 'in_floor_heating', 'propane_oil_furnace', 'wood_pellet_stove'])) {
                                            $heatingLabel = isset($heatingLabels[$primaryHeatingValue]) ? $heatingLabels[$primaryHeatingValue] : ucfirst(str_replace('_', ' ', $primaryHeatingValue));
                                            
                                            // Primary Heating Type
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Type</span>';
                                            echo '<span class="info-value">' . htmlspecialchars($heatingLabel) . '</span>';
                                            echo '</div>';
                                            
                                            // Primary Heating Details
                                            if ($primaryHeatingValue === 'forced_air_gas' && !empty($semi_detached_data['forced_air_gas_type'])) {
                                                $gasTypeLabels = ['natural_gas' => 'Natural Gas', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $gasType = isset($gasTypeLabels[$semi_detached_data['forced_air_gas_type']]) 
                                                    ? $gasTypeLabels[$semi_detached_data['forced_air_gas_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['forced_air_gas_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Gas Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($gasType) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'forced_air_electric' && !empty($semi_detached_data['forced_air_electric_type'])) {
                                                $typeLabels = ['electric_furnace' => 'Electric Furnace', 'electric_heat_pump' => 'Electric Heat Pump', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['forced_air_electric_type']]) 
                                                    ? $typeLabels[$semi_detached_data['forced_air_electric_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['forced_air_electric_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">System Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'heat_pump_heating' && !empty($semi_detached_data['heat_pump_type'])) {
                                                $typeLabels = ['air_source' => 'Air Source', 'ground_source' => 'Ground Source (Geothermal)', 'ductless_mini_split' => 'Ductless Mini-Split', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['heat_pump_type']]) 
                                                    ? $typeLabels[$semi_detached_data['heat_pump_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['heat_pump_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Heat Pump Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'electric_baseboard' && !empty($semi_detached_data['electric_baseboard_type'])) {
                                                $typeLabels = ['permanent_hardwired' => 'Permanent/Hardwired', 'portable' => 'Portable', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['electric_baseboard_type']]) 
                                                    ? $typeLabels[$semi_detached_data['electric_baseboard_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['electric_baseboard_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Installation Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'in_floor_heating' && !empty($semi_detached_data['in_floor_type'])) {
                                                $typeLabels = ['electric_radiant' => 'Electric Radiant', 'hydronic_hot_water' => 'Hydronic (Hot Water)', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['in_floor_type']]) 
                                                    ? $typeLabels[$semi_detached_data['in_floor_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['in_floor_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Heating Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'hydronic_baseboard_boiler' && !empty($semi_detached_data['hydronic_baseboard_type'])) {
                                                $typeLabels = ['natural_gas' => 'Natural Gas', 'oil' => 'Oil', 'electric' => 'Electric', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['hydronic_baseboard_type']]) 
                                                    ? $typeLabels[$semi_detached_data['hydronic_baseboard_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['hydronic_baseboard_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Boiler Fuel Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'wood_pellet_stove' && !empty($semi_detached_data['wood_pellet_type'])) {
                                                $typeLabels = ['wood_burning' => 'Wood Burning', 'pellet_burning' => 'Pellet Burning', 'dual_wood_pellet' => 'Dual (Wood & Pellet)', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['wood_pellet_type']]) 
                                                    ? $typeLabels[$semi_detached_data['wood_pellet_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['wood_pellet_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Stove Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            if ($primaryHeatingValue === 'propane_oil_furnace' && !empty($semi_detached_data['propane_oil_type'])) {
                                                $typeLabels = ['propane' => 'Propane', 'heating_oil' => 'Heating Oil', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                $type = isset($typeLabels[$semi_detached_data['propane_oil_type']]) 
                                                    ? $typeLabels[$semi_detached_data['propane_oil_type']] 
                                                    : ucfirst(str_replace('_', ' ', $semi_detached_data['propane_oil_type']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Fuel Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                echo '</div>';
                                            }
                                            
                                            // Primary Heating Install Year
                                            if (!empty($semi_detached_data['heating_install_year']) || !empty($semi_detached_data['heating_install_year_unknown'])) {
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Install Year</span>';
                                                echo '<span class="info-value">';
                                                if (!empty($semi_detached_data['heating_install_year_unknown'])) {
                                                    echo 'Unknown';
                                                } elseif (!empty($semi_detached_data['heating_install_year'])) {
                                                    echo htmlspecialchars($semi_detached_data['heating_install_year']);
                                                }
                                                echo '</span>';
                                                echo '</div>';
                                            }
                                        }
                                        
                                        // Supplemental Heating (added to same grid)
                                        if (!empty($supplementalHeatingValues)) {
                                            foreach ($supplementalHeatingValues as $heating) {
                                                if (!in_array($heating, ['forced_air_gas', 'forced_air_electric', 'heat_pump_heating', 'electric_baseboard', 'hydronic_baseboard_boiler', 'in_floor_heating', 'propane_oil_furnace', 'wood_pellet_stove', 'other'])) {
                                                    continue;
                                                }
                                                
                                                $heatingLabel = isset($heatingLabels[$heating]) ? $heatingLabels[$heating] : ucfirst(str_replace('_', ' ', $heating));
                                                $hasSupplementalDetails = false;
                                                
                                                // Check if this supplemental heating has details
                                                if ($heating === 'forced_air_gas' && !empty($semi_detached_data[$supplementalPrefix . 'forced_air_gas_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'forced_air_electric' && !empty($semi_detached_data[$supplementalPrefix . 'forced_air_electric_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'heat_pump_heating' && !empty($semi_detached_data[$supplementalPrefix . 'heat_pump_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'electric_baseboard' && !empty($semi_detached_data[$supplementalPrefix . 'electric_baseboard_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'hydronic_baseboard_boiler' && !empty($semi_detached_data[$supplementalPrefix . 'hydronic_baseboard_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'in_floor_heating' && !empty($semi_detached_data[$supplementalPrefix . 'in_floor_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'propane_oil_furnace' && !empty($semi_detached_data[$supplementalPrefix . 'propane_oil_type'])) {
                                                    $hasSupplementalDetails = true;
                                                } elseif ($heating === 'wood_pellet_stove' && !empty($semi_detached_data[$supplementalPrefix . 'wood_pellet_type'])) {
                                                    $hasSupplementalDetails = true;
                                                }
                                                
                                                // Check install year for any supplemental heating
                                                $installYearField = '';
                                                if ($heating === 'forced_air_gas') {
                                                    $installYearField = $supplementalPrefix . 'forced_air_install_year';
                                                } elseif ($heating === 'heat_pump_heating') {
                                                    $installYearField = $supplementalPrefix . 'heat_pump_install_year';
                                                } elseif ($heating === 'hydronic_baseboard_boiler') {
                                                    $installYearField = $supplementalPrefix . 'hydronic_install_year';
                                                } elseif ($heating === 'forced_air_electric') {
                                                    $installYearField = $supplementalPrefix . 'forced_air_electric_install_year';
                                                } elseif ($heating === 'electric_baseboard') {
                                                    $installYearField = $supplementalPrefix . 'electric_baseboard_install_year';
                                                } elseif ($heating === 'in_floor_heating') {
                                                    $installYearField = $supplementalPrefix . 'in_floor_install_year';
                                                } elseif ($heating === 'propane_oil_furnace') {
                                                    $installYearField = $supplementalPrefix . 'propane_oil_install_year';
                                                } elseif ($heating === 'wood_pellet_stove') {
                                                    $installYearField = $supplementalPrefix . 'wood_pellet_install_year';
                                                }
                                                
                                                if ($hasSupplementalDetails || (!empty($installYearField) && (!empty($semi_detached_data[$installYearField]) || !empty($semi_detached_data[$installYearField . '_unknown'])))) {
                                                    // Supplemental Heating Type
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">Supplemental Type</span>';
                                                    echo '<span class="info-value">' . htmlspecialchars($heatingLabel) . '</span>';
                                                    echo '</div>';
                                                    
                                                    // Display supplemental details
                                                    if ($heating === 'forced_air_gas' && !empty($semi_detached_data[$supplementalPrefix . 'forced_air_gas_type'])) {
                                                        $gasTypeLabels = ['natural_gas' => 'Natural Gas', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $gasType = isset($gasTypeLabels[$semi_detached_data[$supplementalPrefix . 'forced_air_gas_type']]) 
                                                            ? $gasTypeLabels[$semi_detached_data[$supplementalPrefix . 'forced_air_gas_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'forced_air_gas_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Gas Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($gasType) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'forced_air_electric' && !empty($semi_detached_data[$supplementalPrefix . 'forced_air_electric_type'])) {
                                                        $typeLabels = ['electric_furnace' => 'Electric Furnace', 'electric_heat_pump' => 'Electric Heat Pump', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'forced_air_electric_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'forced_air_electric_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'forced_air_electric_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">System Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'heat_pump_heating' && !empty($semi_detached_data[$supplementalPrefix . 'heat_pump_type'])) {
                                                        $typeLabels = ['air_source' => 'Air Source', 'ground_source' => 'Ground Source (Geothermal)', 'ductless_mini_split' => 'Ductless Mini-Split', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'heat_pump_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'heat_pump_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'heat_pump_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Heat Pump Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'electric_baseboard' && !empty($semi_detached_data[$supplementalPrefix . 'electric_baseboard_type'])) {
                                                        $typeLabels = ['permanent_hardwired' => 'Permanent/Hardwired', 'portable' => 'Portable', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'electric_baseboard_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'electric_baseboard_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'electric_baseboard_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Installation Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'hydronic_baseboard_boiler' && !empty($semi_detached_data[$supplementalPrefix . 'hydronic_baseboard_type'])) {
                                                        $typeLabels = ['natural_gas' => 'Natural Gas', 'oil' => 'Oil', 'electric' => 'Electric', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'hydronic_baseboard_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'hydronic_baseboard_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'hydronic_baseboard_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Boiler Fuel Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'in_floor_heating' && !empty($semi_detached_data[$supplementalPrefix . 'in_floor_type'])) {
                                                        $typeLabels = ['electric_radiant' => 'Electric Radiant', 'hydronic_hot_water' => 'Hydronic (Hot Water)', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'in_floor_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'in_floor_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'in_floor_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Heating Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'propane_oil_furnace' && !empty($semi_detached_data[$supplementalPrefix . 'propane_oil_type'])) {
                                                        $typeLabels = ['propane' => 'Propane', 'heating_oil' => 'Heating Oil', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'propane_oil_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'propane_oil_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'propane_oil_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Fuel Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    if ($heating === 'wood_pellet_stove' && !empty($semi_detached_data[$supplementalPrefix . 'wood_pellet_type'])) {
                                                        $typeLabels = ['wood_burning' => 'Wood Burning', 'pellet_burning' => 'Pellet Burning', 'dual_wood_pellet' => 'Dual (Wood & Pellet)', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                        $type = isset($typeLabels[$semi_detached_data[$supplementalPrefix . 'wood_pellet_type']]) 
                                                            ? $typeLabels[$semi_detached_data[$supplementalPrefix . 'wood_pellet_type']] 
                                                            : ucfirst(str_replace('_', ' ', $semi_detached_data[$supplementalPrefix . 'wood_pellet_type']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Stove Type</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    
                                                    // Supplemental Heating Install Year
                                                    if (!empty($installYearField) && (!empty($semi_detached_data[$installYearField]) || !empty($semi_detached_data[$installYearField . '_unknown']))) {
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Install Year</span>';
                                                        echo '<span class="info-value">';
                                                        if (!empty($semi_detached_data[$installYearField . '_unknown'])) {
                                                            echo 'Unknown';
                                                        } elseif (!empty($semi_detached_data[$installYearField])) {
                                                            echo htmlspecialchars($semi_detached_data[$installYearField]);
                                                        }
                                                        echo '</span>';
                                                        echo '</div>';
                                                    }
                                                }
                                            }
                                        }
                                        
                                        echo '</div>'; // Close info-grid
                                        ?>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($semi_cooling) || !empty($semi_detached_data['cooling_primary'])): ?>
                                <div class="cooling-info-row" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Cooling</h6>
                                    <?php
                                    $cooling_primary = $semi_detached_data['cooling_primary'] ?? '';
                                    $cooling_install_year = $semi_detached_data['cooling_install_year'] ?? '';
                                    $cooling_install_year_unknown = !empty($semi_detached_data['cooling_install_year_unknown']);
                                    $cooling_refrigerant = $semi_detached_data['cooling_refrigerant'] ?? '';
                                    $cooling_zones_count = $semi_detached_data['cooling_zones_count'] ?? '';
                                    $cooling_hp_configuration = $semi_detached_data['cooling_hp_configuration'] ?? '';
                                    $cooling_units_count = $semi_detached_data['cooling_units_count'] ?? '';
                                    $cooling_water_supply = $semi_detached_data['cooling_water_supply'] ?? '';
                                    $cooling_other_description = $semi_detached_data['cooling_other_description'] ?? '';
                                    
                                    $supplemental_cooling = $semi_detached_data['supplemental_cooling'] ?? [];
                                    $supplemental_cooling_details = $semi_detached_data['supplemental_cooling_details'] ?? [];
                                    
                                    $coolingTypeLabels = [
                                        'central_ac' => 'Central AC',
                                        'ductless_mini_split' => 'Ductless Mini-Split',
                                        'heat_pump_cooling' => 'Heat Pump (Cooling)',
                                        'window_wall_ac' => 'Window/Wall AC',
                                        'evaporative_cooler' => 'Evaporative Cooler',
                                        'whole_house_fan' => 'Whole-House Fan',
                                        'other' => 'Other',
                                        'none' => 'None'
                                    ];
                                    
                                    // Primary cooling
                                    if (!empty($cooling_primary)) {
                                        echo '<div style="margin-bottom: 16px;">';
                                        echo '<div style="font-size: 13px; font-weight: 600; color: #6b7280; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">Primary</div>';
                                        // Use same grid layout as heating (auto-fit columns with comfortable spacing)
                                        echo '<div class="info-grid">';
                                        echo '<div class="info-item"><span class="info-label">Type</span><span class="info-value">' . ($coolingTypeLabels[$cooling_primary] ?? ucfirst(str_replace('_', ' ', $cooling_primary))) . '</span></div>';
                                        
                                        // Install year
                                        if (!empty($cooling_install_year)) {
                                            echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">' . htmlspecialchars($cooling_install_year) . '</span></div>';
                                        } elseif ($cooling_install_year_unknown) {
                                            echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">Unknown</span></div>';
                                        }
                                        
                                        // Type-specific details
                                        if (in_array($cooling_primary, ['central_ac', 'ductless_mini_split', 'heat_pump_cooling', 'window_wall_ac'])) {
                                            if (!empty($cooling_refrigerant)) {
                                                echo '<div class="info-item"><span class="info-label">Refrigerant</span><span class="info-value">' . strtoupper(htmlspecialchars($cooling_refrigerant)) . '</span></div>';
                                            }
                                        }
                                        
                                        if ($cooling_primary === 'ductless_mini_split' && !empty($cooling_zones_count)) {
                                            echo '<div class="info-item"><span class="info-label">Zones</span><span class="info-value">' . htmlspecialchars($cooling_zones_count) . '</span></div>';
                                        }
                                        
                                        if ($cooling_primary === 'heat_pump_cooling' && !empty($cooling_hp_configuration)) {
                                            echo '<div class="info-item"><span class="info-label">Configuration</span><span class="info-value">' . ucfirst(htmlspecialchars($cooling_hp_configuration)) . '</span></div>';
                                        }
                                        
                                        if ($cooling_primary === 'window_wall_ac' && !empty($cooling_units_count)) {
                                            echo '<div class="info-item"><span class="info-label">Units Count</span><span class="info-value">' . htmlspecialchars($cooling_units_count) . '</span></div>';
                                        }
                                        
                                        if ($cooling_primary === 'evaporative_cooler' && !empty($cooling_water_supply)) {
                                            echo '<div class="info-item"><span class="info-label">Water Supply</span><span class="info-value">' . ucfirst(str_replace('_', ' ', htmlspecialchars($cooling_water_supply))) . '</span></div>';
                                        }
                                        
                                        if ($cooling_primary === 'other' && !empty($cooling_other_description)) {
                                            echo '<div class="info-item"><span class="info-label">Description</span><span class="info-value">' . htmlspecialchars($cooling_other_description) . '</span></div>';
                                        }
                                        echo '</div>'; // Close primary cooling info-grid
                                        echo '</div>'; // Close primary wrapper
                                    }
                                    
                                    // Supplemental cooling
                                    if (!empty($supplemental_cooling) && is_array($supplemental_cooling)) {
                                        $has_supplemental = false;
                                        foreach ($supplemental_cooling as $supp_type) {
                                            if ($supp_type !== 'none') {
                                                $has_supplemental = true;
                                                break;
                                            }
                                        }
                                        
                                        if ($has_supplemental) {
                                            // Divider line
                                            if (!empty($cooling_primary)) {
                                                echo '<div style="border-top: 1px dashed #d1d5db; margin: 16px 0;"></div>';
                                            }
                                            
                                            echo '<div>';
                                            echo '<div style="font-size: 13px; font-weight: 600; color: #6b7280; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">Supplemental</div>';
                                            
                                            foreach ($supplemental_cooling as $supp_type) {
                                                if ($supp_type === 'none') continue;
                                                
                                                // Each supplemental set of fields in its own horizontal grid row
                                                echo '<div class="info-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); column-gap: 28px; row-gap: 10px; align-items: flex-start; margin-bottom: 12px;">';
                                                echo '<div class="info-item"><span class="info-label">Type</span><span class="info-value">' . ($coolingTypeLabels[$supp_type] ?? ucfirst(str_replace('_', ' ', $supp_type))) . '</span></div>';
                                                
                                                // Get details for this supplemental type
                                                if (!empty($supplemental_cooling_details[$supp_type]) && is_array($supplemental_cooling_details[$supp_type])) {
                                                    $supp_details = $supplemental_cooling_details[$supp_type];
                                                    
                                                    // Install year
                                                    if (!empty($supp_details['install_year'])) {
                                                        echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">' . htmlspecialchars($supp_details['install_year']) . '</span></div>';
                                                    } elseif (!empty($supp_details['install_year_unknown'])) {
                                                        echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">Unknown</span></div>';
                                                    }
                                                    
                                                    // Refrigerant
                                                    if (!empty($supp_details['refrigerant']) && in_array($supp_type, ['central_ac', 'ductless_mini_split', 'heat_pump_cooling', 'window_wall_ac'])) {
                                                        echo '<div class="info-item"><span class="info-label">Refrigerant</span><span class="info-value">' . strtoupper(htmlspecialchars($supp_details['refrigerant'])) . '</span></div>';
                                                    }
                                                    
                                                    // Zones for ductless mini-split
                                                    if (!empty($supp_details['zones_count']) && $supp_type === 'ductless_mini_split') {
                                                        echo '<div class="info-item"><span class="info-label">Zones</span><span class="info-value">' . htmlspecialchars($supp_details['zones_count']) . '</span></div>';
                                                    }
                                                    
                                                    // Configuration for heat pump
                                                    if (!empty($supp_details['hp_configuration']) && $supp_type === 'heat_pump_cooling') {
                                                        echo '<div class="info-item"><span class="info-label">Configuration</span><span class="info-value">' . ucfirst(htmlspecialchars($supp_details['hp_configuration'])) . '</span></div>';
                                                    }
                                                    
                                                    // Units count for window/wall AC
                                                    if (!empty($supp_details['units_count']) && $supp_type === 'window_wall_ac') {
                                                        echo '<div class="info-item"><span class="info-label">Units Count</span><span class="info-value">' . htmlspecialchars($supp_details['units_count']) . '</span></div>';
                                                    }
                                                    
                                                    // Water supply for evaporative cooler
                                                    if (!empty($supp_details['water_supply']) && $supp_type === 'evaporative_cooler') {
                                                        echo '<div class="info-item"><span class="info-label">Water Supply</span><span class="info-value">' . ucfirst(str_replace('_', ' ', htmlspecialchars($supp_details['water_supply']))) . '</span></div>';
                                                    }
                                                    
                                                    // Description for other
                                                    if (!empty($supp_details['other_description']) && $supp_type === 'other') {
                                                        echo '<div class="info-item"><span class="info-label">Description</span><span class="info-value">' . htmlspecialchars($supp_details['other_description']) . '</span></div>';
                                                    }
                                                }
                                                echo '</div>'; // Close supplemental cooling info-grid
                                            }
                                            echo '</div>'; // Close supplemental wrapper
                                        }
                                    }
                                    ?>
                                </div>
                                <?php endif; ?>
                                
                            </div>
                        </div>
                        
                        <!-- Property Ownership, Services, and Property Features Summary - Below Cooling -->
                        <div class="details-section" style="margin-top: 32px;">
                            <h4 class="section-title" style="font-size: 18px; font-weight: 600; margin-bottom: 20px; color: #111827;">Property Information</h4>
                            <div class="info-grid">
                                <!-- Property Ownership -->
                                <div class="info-item">
                                    <span class="info-label">Property Ownership</span>
                                    <span class="info-value">
                                        <?php
                                        $ownershipLabels = [
                                            'sole' => 'Single Owner',
                                            'joint' => 'Joint Ownership'
                                        ];
                                        $ownershipType = $draft['ownership_type'] ?? 'sole';
                                        echo $ownershipLabels[$ownershipType] ?? ucfirst(str_replace('_', ' ', $ownershipType));
                                        ?>
                                    </span>
                                </div>
                                
                                <!-- Services -->
                                <?php if (!empty($semi_detached_data['services']) && is_array($semi_detached_data['services'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Services</span>
                                    <span class="info-value">
                                        <?php
                                        $serviceLabels = [
                                            'water' => 'Water',
                                            'sewer' => 'Sewer',
                                            'electricity' => 'Electricity',
                                            'gas' => 'Gas',
                                            'internet' => 'Internet'
                                        ];
                                        $servicesList = [];
                                        foreach ($semi_detached_data['services'] as $service) {
                                            if (isset($serviceLabels[$service])) {
                                                $servicesList[] = $serviceLabels[$service];
                                            } else {
                                                $servicesList[] = ucfirst(str_replace('_', ' ', $service));
                                            }
                                        }
                                        // Add custom service if exists
                                        if (!empty($semi_detached_data['service_other'])) {
                                            $servicesList[] = htmlspecialchars($semi_detached_data['service_other']);
                                        }
                                        echo implode(', ', $servicesList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Property Features Summary -->
                        <div class="details-section" style="margin-top: 32px;">
                            <h4 class="section-title" style="font-size: 18px; font-weight: 600; margin-bottom: 20px; color: #111827;">Property Features</h4>
                            <div class="info-grid">
                                <?php if (!empty($semi_exterior) && is_array($semi_exterior)): ?>
                                <div class="info-item">
                                    <span class="info-label">Exterior</span>
                                    <span class="info-value">
                                        <?php
                                        $exteriorLabels = [
                                            'brick' => 'Brick',
                                            'vinyl_siding' => 'Vinyl Siding',
                                            'wood_siding' => 'Wood Siding',
                                            'stucco' => 'Stucco',
                                            'stone' => 'Stone',
                                            'fiber_cement' => 'Fiber Cement',
                                            'metal' => 'Metal',
                                            'other' => 'Other'
                                        ];
                                        $exteriorList = [];
                                        foreach ($semi_exterior as $ext) {
                                            if (isset($exteriorLabels[$ext])) {
                                                $exteriorList[] = $exteriorLabels[$ext];
                                            } else {
                                                $exteriorList[] = ucfirst(str_replace('_', ' ', $ext));
                                            }
                                        }
                                        // Add custom exterior if exists
                                        if (!empty($semi_detached_data['exterior_other'])) {
                                            $exteriorList[] = htmlspecialchars($semi_detached_data['exterior_other']);
                                        }
                                        echo implode(', ', $exteriorList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($semi_roof) && is_array($semi_roof)): ?>
                                <div class="info-item">
                                    <span class="info-label">Roof</span>
                                    <span class="info-value">
                                        <?php
                                        $roofLabels = [
                                            'asphalt_shingles' => 'Asphalt Shingles',
                                            'metal' => 'Metal',
                                            'tile' => 'Tile',
                                            'slate' => 'Slate',
                                            'wood_shakes' => 'Wood Shakes',
                                            'flat_roof' => 'Flat Roof',
                                            'other' => 'Other'
                                        ];
                                        $roofList = [];
                                        foreach ($semi_roof as $r) {
                                            if (isset($roofLabels[$r])) {
                                                $roofList[] = $roofLabels[$r];
                                            } else {
                                                $roofList[] = ucfirst(str_replace('_', ' ', $r));
                                            }
                                        }
                                        // Add custom roof if exists
                                        if (!empty($semi_detached_data['roof_other'])) {
                                            $roofList[] = htmlspecialchars($semi_detached_data['roof_other']);
                                        }
                                        echo implode(', ', $roofList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php 
                            endif; // if (!empty($semi_exterior) || ...)
                        endif; // if ($is_semi_detached && $semi_detached_data)
                        ?>
                        
                        <!-- Parking - For Semi-Detached -->
                        <?php if ($is_semi_detached && $semi_detached_data): ?>
                        <?php
                        // Parse parking data from semi_detached_data
                        $semi_parking_types = [];
                        
                        // Get parking types from semi_detached_data
                        if (!empty($semi_detached_data['parking_types']) && is_array($semi_detached_data['parking_types'])) {
                            $semi_parking_types = $semi_detached_data['parking_types'];
                        }
                        
                        // Get parking details from semi_detached_data
                        $semi_garage_spaces = $semi_detached_data['garage_spaces'] ?? '';
                        $semi_driveway_stalls = $semi_detached_data['driveway_stalls'] ?? '';
                        $semi_carport_stalls = $semi_detached_data['carport_stalls'] ?? '';
                        $semi_street_permit_required = $semi_detached_data['street_permit_required'] ?? '';
                        $semi_rv_boat_pad_size = $semi_detached_data['rv_boat_pad_size'] ?? '';
                        
                        // Infer parking types from details if not set
                        if (empty($semi_parking_types)) {
                            if (!empty($semi_garage_spaces)) {
                                $semi_parking_types[] = 'garage';
                            }
                            if (!empty($semi_driveway_stalls)) {
                                $semi_parking_types[] = 'driveway';
                            }
                            if (!empty($semi_carport_stalls)) {
                                $semi_parking_types[] = 'carport';
                            }
                            if (!empty($semi_street_permit_required)) {
                                $semi_parking_types[] = 'street';
                            }
                            if (!empty($semi_rv_boat_pad_size)) {
                                $semi_parking_types[] = 'rv_boat_pad';
                            }
                        }
                        
                        // Get parking details for detailed display
                        $semi_garage_type = $semi_detached_data['garage_type'] ?? '';
                        $semi_garage_attached = $semi_detached_data['garage_attached'] ?? '';
                        $semi_driveway_surface = $semi_detached_data['driveway_surface'] ?? '';
                        $semi_driveway_fits_rv = $semi_detached_data['driveway_fits_rv'] ?? '';
                        $semi_street_parking_notes = $semi_detached_data['street_parking_notes'] ?? '';
                        
                        // Check if we have any detailed parking data
                        $semi_has_parking_data = false;
                        if (!empty($semi_parking_types)) {
                            $semi_has_parking_data = true;
                        } elseif (!empty($semi_garage_spaces) || !empty($semi_driveway_stalls) || !empty($semi_carport_stalls) || 
                                 !empty($semi_street_permit_required) || !empty($semi_rv_boat_pad_size)) {
                            $semi_has_parking_data = true;
                        }
                        
                        // Count parking types
                        $semi_parking_types_count = count($semi_parking_types);
                        
                        if ($semi_has_parking_data):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Parking</h5>
                            
                            <?php if ($semi_parking_types_count > 1): ?>
                                <!-- Multiple parking types - show each type with details vertically -->
                                <?php
                                $parkingLabels = [
                                    'driveway' => 'Driveway',
                                    'garage' => 'Garage',
                                    'carport' => 'Carport',
                                    'street' => 'Street Parking (Permit)',
                                    'rv_boat_pad' => 'RV/Boat Pad',
                                    'none' => 'None'
                                ];
                                
                                foreach ($semi_parking_types as $type):
                                    if ($type === 'none') continue;
                                    $typeLabel = $parkingLabels[$type] ?? ucfirst(str_replace('_', ' ', $type));
                                ?>
                                <div style="margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;"><?= htmlspecialchars($typeLabel) ?> Details</h6>
                                    <div class="info-grid">
                                        <?php if ($type === 'driveway'): ?>
                                            <!-- Driveway Stalls (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Stalls</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_driveway_stalls) ? htmlspecialchars($semi_driveway_stalls) . ' stall' . ($semi_driveway_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Driveway Surface (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Surface</span>
                                                <span class="info-value">
                                                    <?php
                                                    if (!empty($semi_driveway_surface)) {
                                                        $surfaceLabels = [
                                                            'asphalt' => 'Asphalt',
                                                            'concrete' => 'Concrete',
                                                            'gravel' => 'Gravel',
                                                            'paver' => 'Paver'
                                                        ];
                                                        echo $surfaceLabels[$semi_driveway_surface] ?? ucfirst($semi_driveway_surface);
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Driveway Fits RV (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Fits RV</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_driveway_fits_rv) ? ucfirst($semi_driveway_fits_rv) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                        <?php elseif ($type === 'garage'): ?>
                                            <!-- Garage Spaces (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Spaces</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_garage_spaces) ? htmlspecialchars($semi_garage_spaces) . ' space' . ($semi_garage_spaces > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Garage Type (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Garage Type</span>
                                                <span class="info-value">
                                                    <?php
                                                    if (!empty($semi_garage_type)) {
                                                        $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                        echo $garageTypeLabels[$semi_garage_type] ?? ucfirst($semi_garage_type);
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Attached / Detached (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Attached / Detached</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_garage_attached) ? ucfirst($semi_garage_attached) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Heated (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_heated'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Heated</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Insulated (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_insulated'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Insulated</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- EV Charger (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_ev_charger'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">EV Charger</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- 220V Outlet (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_220v_outlet'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">220V Outlet</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Ceiling Height (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_ceiling_height']) && trim($semi_detached_data['garage_ceiling_height']) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Ceiling Height</span>
                                                <span class="info-value"><?= htmlspecialchars($semi_detached_data['garage_ceiling_height']) ?> ft</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Door Size (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_door_size']) && trim($semi_detached_data['garage_door_size']) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Door Size</span>
                                                <span class="info-value"><?= htmlspecialchars($semi_detached_data['garage_door_size']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Garage Size (Optional) -->
                                            <?php if (!empty($semi_detached_data['garage_size']) && trim($semi_detached_data['garage_size']) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Garage Size</span>
                                                <span class="info-value"><?= htmlspecialchars($semi_detached_data['garage_size']) ?> sqft</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                        <?php elseif ($type === 'carport'): ?>
                                            <!-- Carport Stalls (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Stalls</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_carport_stalls) ? htmlspecialchars($semi_carport_stalls) . ' stall' . ($semi_carport_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                        <?php elseif ($type === 'street'): ?>
                                            <!-- Street Parking Permit Required (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Permit Required</span>
                                                <span class="info-value">
                                                    <?= !empty($semi_street_permit_required) ? ucfirst($semi_street_permit_required) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Street Parking Notes (Optional) -->
                                            <?php if (!empty($semi_street_parking_notes)): ?>
                                            <div class="info-item">
                                                <span class="info-label">Notes</span>
                                                <span class="info-value"><?= htmlspecialchars($semi_street_parking_notes) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                        <?php elseif ($type === 'rv_boat_pad'): ?>
                                            <!-- RV/Boat Pad Size (Optional) -->
                                            <div class="info-item">
                                                <span class="info-label">Pad Size</span>
                                                <span class="info-value">
                                                    <?php
                                                    $pad_size_trimmed = trim($semi_rv_boat_pad_size ?? '');
                                                    $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                                    if (!empty($pad_size_trimmed) && !in_array(strtolower($pad_size_trimmed), $invalid_values)) {
                                                        echo htmlspecialchars($pad_size_trimmed) . ' ft';
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                                
                            <?php else: ?>
                                <!-- Single parking type or no types - show in grid format -->
                                <div class="info-grid">
                                    <?php if (!empty($semi_parking_types)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Parking Types</span>
                                        <span class="info-value">
                                            <?php
                                            $parkingLabels = [
                                                'driveway' => 'Driveway',
                                                'garage' => 'Garage',
                                                'carport' => 'Carport',
                                                'street' => 'Street Parking (Permit)',
                                                'rv_boat_pad' => 'RV/Boat Pad',
                                                'none' => 'None'
                                            ];
                                            $parkingList = [];
                                            foreach ($semi_parking_types as $type) {
                                                if (isset($parkingLabels[$type])) {
                                                    $parkingList[] = $parkingLabels[$type];
                                                } else {
                                                    $parkingList[] = ucfirst(str_replace('_', ' ', $type));
                                                }
                                            }
                                            echo implode(', ', $parkingList);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Stalls -->
                                    <?php if (!empty($semi_driveway_stalls)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Stalls</span>
                                        <span class="info-value">
                                            <?= htmlspecialchars($semi_driveway_stalls) . ' stall' . ($semi_driveway_stalls > 1 ? 's' : '') ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Surface -->
                                    <?php if (!empty($semi_driveway_surface)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Surface</span>
                                        <span class="info-value">
                                            <?php
                                            $surfaceLabels = [
                                                'asphalt' => 'Asphalt',
                                                'concrete' => 'Concrete',
                                                'gravel' => 'Gravel',
                                                'paver' => 'Paver'
                                            ];
                                            echo $surfaceLabels[$semi_driveway_surface] ?? ucfirst($semi_driveway_surface);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Fits RV -->
                                    <?php if (!empty($semi_driveway_fits_rv)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Fits RV</span>
                                        <span class="info-value"><?= ucfirst($semi_driveway_fits_rv) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Garage Details -->
                                    <?php if (!empty($semi_garage_spaces)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Garage Spaces</span>
                                        <span class="info-value">
                                            <?php
                                            $garageDetails = [];
                                            $garageDetails[] = $semi_garage_spaces . ' space' . ($semi_garage_spaces > 1 ? 's' : '');
                                            if (!empty($semi_garage_type)) {
                                                $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                $garageDetails[] = $garageTypeLabels[$semi_garage_type] ?? ucfirst($semi_garage_type);
                                            }
                                            if (!empty($semi_garage_attached)) {
                                                $garageDetails[] = ucfirst($semi_garage_attached);
                                            }
                                            echo implode(', ', $garageDetails);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Carport Stalls -->
                                    <?php if (!empty($semi_carport_stalls)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Carport Stalls</span>
                                        <span class="info-value">
                                            <?= $semi_carport_stalls . ' stall' . ($semi_carport_stalls > 1 ? 's' : '') ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Street Parking Details -->
                                    <?php if (!empty($semi_street_permit_required)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Street Parking</span>
                                        <span class="info-value">
                                            <?php
                                            echo 'Permit Required: ' . ucfirst($semi_street_permit_required);
                                            if (!empty($semi_street_parking_notes)) {
                                                echo ' - ' . htmlspecialchars($semi_street_parking_notes);
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- RV/Boat Pad Details -->
                                    <?php 
                                    $semi_pad_size_trimmed = trim($semi_rv_boat_pad_size ?? '');
                                    $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                    if (!empty($semi_pad_size_trimmed) && !in_array(strtolower($semi_pad_size_trimmed), $invalid_values)):
                                    ?>
                                    <div class="info-item">
                                        <span class="info-label">RV/Boat Pad</span>
                                        <span class="info-value"><?= htmlspecialchars($semi_pad_size_trimmed) ?> ft</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                        
                        <!-- Property Features (Exterior, Roof, Heating, Cooling) - For other property types -->
                        <?php
                        // Only show Property Features section for property types that don't have their own Details section
                        // (Semi-Detached and Detached will show these in their own Details sections)
                        $show_general_property_features = !$is_semi_detached && !$is_detached;
                        
                        if ($show_general_property_features):
                            // Parse property features if stored in JSON or separate columns
                            $exterior_features = [];
                            $roof_features = [];
                            $heating_features = [];
                            $cooling_features = [];
                            
                            // Try individual columns first
                            if (!empty($draft['exterior'])) {
                                $decoded = is_array($draft['exterior']) ? $draft['exterior'] : json_decode($draft['exterior'], true);
                                if ($decoded && is_array($decoded)) {
                                    $exterior_features = $decoded;
                                }
                            }
                            if (!empty($draft['roof'])) {
                                $decoded = is_array($draft['roof']) ? $draft['roof'] : json_decode($draft['roof'], true);
                                if ($decoded && is_array($decoded)) {
                                    $roof_features = $decoded;
                                }
                            }
                            if (!empty($draft['heating'])) {
                                $decoded = is_array($draft['heating']) ? $draft['heating'] : json_decode($draft['heating'], true);
                                if ($decoded && is_array($decoded)) {
                                    $heating_features = $decoded;
                                }
                            }
                            if (!empty($draft['cooling'])) {
                                $decoded = is_array($draft['cooling']) ? $draft['cooling'] : json_decode($draft['cooling'], true);
                                if ($decoded && is_array($decoded)) {
                                    $cooling_features = $decoded;
                                }
                            }
                            
                            // Try property_features JSON column as fallback
                            if ((empty($exterior_features) || empty($roof_features) || empty($heating_features) || empty($cooling_features)) && !empty($draft['property_features'])) {
                                $features = json_decode($draft['property_features'], true);
                                if (json_last_error() === JSON_ERROR_NONE && is_array($features)) {
                                    if (empty($exterior_features)) {
                                        $exterior_features = $features['exterior'] ?? [];
                                    }
                                    if (empty($roof_features)) {
                                        $roof_features = $features['roof'] ?? [];
                                    }
                                    if (empty($heating_features)) {
                                        $heating_features = $features['heating'] ?? [];
                                    }
                                    if (empty($cooling_features)) {
                                        $cooling_features = $features['cooling'] ?? [];
                                    }
                                }
                            }
                            
                            // Ensure arrays are properly formatted
                            if (!is_array($exterior_features)) {
                                $exterior_features = [];
                            }
                            if (!is_array($roof_features)) {
                                $roof_features = [];
                            }
                            if (!is_array($heating_features)) {
                                $heating_features = [];
                            }
                            if (!is_array($cooling_features)) {
                                $cooling_features = [];
                            }
                            
                            if (!empty($exterior_features) || !empty($roof_features) || !empty($heating_features) || !empty($cooling_features)):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Property Features</h5>
                            <div class="info-grid">
                                <?php if (!empty($exterior_features)): ?>
                                <div class="info-item">
                                    <span class="info-label">Exterior</span>
                                    <span class="info-value"><?= implode(', ', array_map(function($f) { return ucfirst(str_replace('_', ' ', $f)); }, $exterior_features)) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($roof_features)): ?>
                                <div class="info-item">
                                    <span class="info-label">Roof</span>
                                    <span class="info-value"><?= implode(', ', array_map(function($f) { return ucfirst(str_replace('_', ' ', $f)); }, $roof_features)) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($heating_features)): ?>
                                <div class="info-item">
                                    <span class="info-label">Heating</span>
                                    <span class="info-value"><?= implode(', ', array_map(function($f) { return ucfirst(str_replace('_', ' ', $f)); }, $heating_features)) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($cooling_features)): ?>
                                <div class="info-item">
                                    <span class="info-label">Cooling</span>
                                    <span class="info-value"><?= implode(', ', array_map(function($f) { return ucfirst(str_replace('_', ' ', $f)); }, $cooling_features)) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php 
                            endif; // if (!empty($exterior_features) || ...)
                        endif; // if ($show_general_property_features)
                        ?>
                        
                        <!-- Detached / Single Family Details -->
                        <?php if ($is_detached && $detached_data): ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Detached / Single Family Details</h5>
                            <div class="info-grid">
                                <!-- Exterior -->
                                <?php if (!empty($detached_data['exterior']) && is_array($detached_data['exterior'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Exterior</span>
                                    <span class="info-value">
                                        <?php
                                        $exteriorLabels = [
                                            'vinyl' => 'Vinyl',
                                            'stucco' => 'Stucco',
                                            'brick' => 'Brick',
                                            'wood' => 'Wood',
                                            'metal' => 'Metal'
                                        ];
                                        $exteriorList = [];
                                        foreach ($detached_data['exterior'] as $exterior) {
                                            if (isset($exteriorLabels[$exterior])) {
                                                $exteriorList[] = $exteriorLabels[$exterior];
                                            } else {
                                                $exteriorList[] = ucfirst(str_replace('_', ' ', $exterior));
                                            }
                                        }
                                        // Add custom exterior if exists
                                        if (!empty($detached_data['exterior_other'])) {
                                            $exteriorList[] = htmlspecialchars($detached_data['exterior_other']);
                                        }
                                        echo implode(', ', $exteriorList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Roof -->
                                <?php if (!empty($detached_data['roof']) && is_array($detached_data['roof'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Roof</span>
                                    <span class="info-value">
                                        <?php
                                        $roofLabels = [
                                            'asphalt_shingles' => 'Asphalt Shingles',
                                            'metal' => 'Metal',
                                            'tile' => 'Tile',
                                            'flat_membrane' => 'Flat / Membrane'
                                        ];
                                        $roofList = [];
                                        foreach ($detached_data['roof'] as $roof) {
                                            if (isset($roofLabels[$roof])) {
                                                $roofList[] = $roofLabels[$roof];
                                            } else {
                                                $roofList[] = ucfirst(str_replace('_', ' ', $roof));
                                            }
                                        }
                                        // Add custom roof if exists
                                        if (!empty($detached_data['roof_other'])) {
                                            $roofList[] = htmlspecialchars($detached_data['roof_other']);
                                        }
                                        echo implode(', ', $roofList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Heating -->
                                <?php if (!empty($detached_data['heating']) && is_array($detached_data['heating'])): ?>
                                <div class="heating-info-row" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Heating</h6>
                                    
                                        <?php
                                        $heatingLabels = [
                                            'forced_air_gas' => 'Forced Air (Gas)',
                                        'forced_air_electric' => 'Forced Air (Electric)',
                                        'heat_pump_heating' => 'Heat Pump (Heating)',
                                            'electric_baseboard' => 'Electric Baseboard',
                                        'hydronic_baseboard_boiler' => 'Hydronic Baseboard (Boiler)',
                                            'in_floor_heating' => 'In-floor Heating',
                                        'propane_oil_furnace' => 'Propane/Oil Furnace',
                                        'wood_pellet_stove' => 'Wood/Pellet Stove',
                                        'other' => 'Other'
                                    ];
                                    
                                    // Separate primary and supplemental heating
                                    // Primary is the first item, supplemental are the rest
                                    $primaryHeatingValue = !empty($detached_data['heating']) ? $detached_data['heating'][0] : null;
                                    $supplementalHeatingValues = count($detached_data['heating']) > 1 ? array_slice($detached_data['heating'], 1) : [];
                                    
                                    $supplementalPrefix = 'detached_supplemental_';
                                    
                                    // Start single grid for all heating info (primary + supplemental),
                                    // to match Parking layout.
                                    echo '<div class="info-grid">';
                                    
                                    // Primary Heating
                                    if ($primaryHeatingValue && in_array($primaryHeatingValue, ['forced_air_gas', 'forced_air_electric', 'heat_pump_heating', 'electric_baseboard', 'hydronic_baseboard_boiler', 'in_floor_heating', 'propane_oil_furnace', 'wood_pellet_stove'])) {
                                        $heatingLabel = isset($heatingLabels[$primaryHeatingValue]) ? $heatingLabels[$primaryHeatingValue] : ucfirst(str_replace('_', ' ', $primaryHeatingValue));
                                        
                                        // Primary Heating Type
                                        echo '<div class="info-item">';
                                        echo '<span class="info-label">Type</span>';
                                        echo '<span class="info-value">' . htmlspecialchars($heatingLabel) . '</span>';
                                        echo '</div>';
                                        
                                        // Primary Heating Details
                                        if ($primaryHeatingValue === 'forced_air_gas' && !empty($detached_data['forced_air_gas_type'])) {
                                            $gasTypeLabels = ['natural_gas' => 'Natural Gas', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                            $gasType = isset($gasTypeLabels[$detached_data['forced_air_gas_type']]) 
                                                ? $gasTypeLabels[$detached_data['forced_air_gas_type']] 
                                                : ucfirst(str_replace('_', ' ', $detached_data['forced_air_gas_type']));
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Gas Type</span>';
                                            echo '<span class="info-value">' . htmlspecialchars($gasType) . '</span>';
                                            echo '</div>';
                                        }
                                        
                                        if ($primaryHeatingValue === 'heat_pump_heating') {
                                            if (!empty($detached_data['heat_pump_configuration'])) {
                                                $configLabels = ['ducted' => 'Ducted', 'ductless' => 'Ductless'];
                                                $config = isset($configLabels[$detached_data['heat_pump_configuration']]) 
                                                    ? $configLabels[$detached_data['heat_pump_configuration']] 
                                                    : ucfirst($detached_data['heat_pump_configuration']);
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Configuration</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($config) . '</span>';
                                                echo '</div>';
                                            }
                                            if (!empty($detached_data['heat_pump_aux_heat'])) {
                                                $auxLabels = ['none' => 'None', 'electric_resistance' => 'Electric Resistance', 'gas_furnace' => 'Gas Furnace'];
                                                $aux = isset($auxLabels[$detached_data['heat_pump_aux_heat']]) 
                                                    ? $auxLabels[$detached_data['heat_pump_aux_heat']] 
                                                    : ucfirst(str_replace('_', ' ', $detached_data['heat_pump_aux_heat']));
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Aux/Backup Heat</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($aux) . '</span>';
                                                echo '</div>';
                                            }
                                        }
                                        
                                        if ($primaryHeatingValue === 'hydronic_baseboard_boiler' && !empty($detached_data['hydronic_fuel_power'])) {
                                            $fuelLabels = ['gas' => 'Gas', 'propane' => 'Propane', 'oil' => 'Oil', 'electric' => 'Electric'];
                                            $fuel = isset($fuelLabels[$detached_data['hydronic_fuel_power']]) 
                                                ? $fuelLabels[$detached_data['hydronic_fuel_power']] 
                                                : ucfirst($detached_data['hydronic_fuel_power']);
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Fuel/Power</span>';
                                            echo '<span class="info-value">' . htmlspecialchars($fuel) . '</span>';
                                            echo '</div>';
                                        }
                                        
                                        if ($primaryHeatingValue === 'in_floor_heating' && !empty($detached_data['in_floor_type'])) {
                                            $typeLabels = ['electric' => 'Electric', 'hydronic' => 'Hydronic'];
                                            $type = isset($typeLabels[$detached_data['in_floor_type']]) 
                                                ? $typeLabels[$detached_data['in_floor_type']] 
                                                : ucfirst($detached_data['in_floor_type']);
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">In-floor Type</span>';
                                            echo '<span class="info-value">' . htmlspecialchars($type) . '</span>';
                                            echo '</div>';
                                        }
                                        
                                        if ($primaryHeatingValue === 'propane_oil_furnace') {
                                            if (!empty($detached_data['propane_oil_furnace_fuel'])) {
                                                $fuelLabels = ['propane' => 'Propane', 'oil' => 'Oil'];
                                                $fuel = isset($fuelLabels[$detached_data['propane_oil_furnace_fuel']]) 
                                                    ? $fuelLabels[$detached_data['propane_oil_furnace_fuel']] 
                                                    : ucfirst($detached_data['propane_oil_furnace_fuel']);
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Fuel</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($fuel) . '</span>';
                                                echo '</div>';
                                            }
                                            if (!empty($detached_data['propane_oil_tank_ownership'])) {
                                                $ownershipLabels = ['owned' => 'Owned', 'rented' => 'Rented'];
                                                $ownership = isset($ownershipLabels[$detached_data['propane_oil_tank_ownership']]) 
                                                    ? $ownershipLabels[$detached_data['propane_oil_tank_ownership']] 
                                                    : ucfirst($detached_data['propane_oil_tank_ownership']);
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Tank Ownership</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($ownership) . '</span>';
                                                echo '</div>';
                                            }
                                        }
                                        
                                        if ($primaryHeatingValue === 'wood_pellet_stove' && !empty($detached_data['wood_pellet_wett_status'])) {
                                            $wettLabels = ['yes' => 'Yes', 'no' => 'No', 'unknown' => 'Unknown'];
                                            $wett = isset($wettLabels[$detached_data['wood_pellet_wett_status']]) 
                                                ? $wettLabels[$detached_data['wood_pellet_wett_status']] 
                                                : ucfirst($detached_data['wood_pellet_wett_status']);
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Chimney/WETT Status</span>';
                                            echo '<span class="info-value">' . htmlspecialchars($wett) . '</span>';
                                            echo '</div>';
                                        }
                                        
                                        // Primary Heating Install Year
                                        if (!empty($detached_data['heating_install_year']) || !empty($detached_data['heating_install_year_unknown'])) {
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Install Year</span>';
                                            echo '<span class="info-value">';
                                            if (!empty($detached_data['heating_install_year_unknown'])) {
                                                echo 'Unknown';
                                            } elseif (!empty($detached_data['heating_install_year'])) {
                                                echo htmlspecialchars($detached_data['heating_install_year']);
                                            }
                                            echo '</span>';
                                            echo '</div>';
                                        }
                                    }
                                    
                                    // Supplemental Heating (added to same grid)
                                    if (!empty($supplementalHeatingValues)) {
                                        foreach ($supplementalHeatingValues as $heating) {
                                            if (!in_array($heating, ['forced_air_gas', 'forced_air_electric', 'heat_pump_heating', 'electric_baseboard', 'hydronic_baseboard_boiler', 'in_floor_heating', 'propane_oil_furnace', 'wood_pellet_stove', 'other'])) {
                                                continue;
                                            }
                                            
                                            $heatingLabel = isset($heatingLabels[$heating]) ? $heatingLabels[$heating] : ucfirst(str_replace('_', ' ', $heating));
                                            $hasSupplementalDetails = false;
                                            
                                            // Check if this supplemental heating has details
                                            if ($heating === 'forced_air_gas' && !empty($detached_data[$supplementalPrefix . 'forced_air_gas_type'])) {
                                                $hasSupplementalDetails = true;
                                            } elseif ($heating === 'heat_pump_heating' && (!empty($detached_data[$supplementalPrefix . 'heat_pump_configuration']) || !empty($detached_data[$supplementalPrefix . 'heat_pump_aux_heat']))) {
                                                $hasSupplementalDetails = true;
                                            } elseif ($heating === 'hydronic_baseboard_boiler' && !empty($detached_data[$supplementalPrefix . 'hydronic_fuel_power'])) {
                                                $hasSupplementalDetails = true;
                                            } elseif ($heating === 'in_floor_heating' && !empty($detached_data[$supplementalPrefix . 'in_floor_type'])) {
                                                $hasSupplementalDetails = true;
                                            } elseif ($heating === 'propane_oil_furnace' && (!empty($detached_data[$supplementalPrefix . 'propane_oil_furnace_fuel']) || !empty($detached_data[$supplementalPrefix . 'propane_oil_tank_ownership']))) {
                                                $hasSupplementalDetails = true;
                                            } elseif ($heating === 'wood_pellet_stove' && !empty($detached_data[$supplementalPrefix . 'wood_pellet_wett_status'])) {
                                                $hasSupplementalDetails = true;
                                            } elseif (in_array($heating, ['forced_air_electric', 'electric_baseboard']) && 
                                                     (!empty($detached_data[$supplementalPrefix . 'forced_air_electric_install_year']) || !empty($detached_data[$supplementalPrefix . 'forced_air_electric_install_year_unknown']) ||
                                                      !empty($detached_data[$supplementalPrefix . 'electric_baseboard_install_year']) || !empty($detached_data[$supplementalPrefix . 'electric_baseboard_install_year_unknown']))) {
                                                $hasSupplementalDetails = true;
                                            }
                                            
                                            // Check install year for any supplemental heating
                                            $installYearField = '';
                                            if ($heating === 'forced_air_gas') {
                                                $installYearField = $supplementalPrefix . 'forced_air_install_year';
                                            } elseif ($heating === 'heat_pump_heating') {
                                                $installYearField = $supplementalPrefix . 'heat_pump_install_year';
                                            } elseif ($heating === 'hydronic_baseboard_boiler') {
                                                $installYearField = $supplementalPrefix . 'hydronic_install_year';
                                            } elseif ($heating === 'forced_air_electric') {
                                                $installYearField = $supplementalPrefix . 'forced_air_electric_install_year';
                                            } elseif ($heating === 'electric_baseboard') {
                                                $installYearField = $supplementalPrefix . 'electric_baseboard_install_year';
                                            } elseif ($heating === 'in_floor_heating') {
                                                $installYearField = $supplementalPrefix . 'in_floor_install_year';
                                            } elseif ($heating === 'propane_oil_furnace') {
                                                $installYearField = $supplementalPrefix . 'propane_oil_install_year';
                                            } elseif ($heating === 'wood_pellet_stove') {
                                                $installYearField = $supplementalPrefix . 'wood_pellet_install_year';
                                            }
                                            
                                            if ($hasSupplementalDetails || (!empty($installYearField) && (!empty($detached_data[$installYearField]) || !empty($detached_data[$installYearField . '_unknown'])))) {
                                                // Supplemental Heating Type
                                                echo '<div class="info-item">';
                                                echo '<span class="info-label">Supplemental Type</span>';
                                                echo '<span class="info-value">' . htmlspecialchars($heatingLabel) . '</span>';
                                                echo '</div>';
                                                
                                                // Display supplemental details
                                                if ($heating === 'forced_air_gas' && !empty($detached_data[$supplementalPrefix . 'forced_air_gas_type'])) {
                                                    $gasTypeLabels = ['natural_gas' => 'Natural Gas', 'propane' => 'Propane', 'unknown' => 'Unknown', 'other' => 'Other'];
                                                    $gasType = isset($gasTypeLabels[$detached_data[$supplementalPrefix . 'forced_air_gas_type']]) 
                                                        ? $gasTypeLabels[$detached_data[$supplementalPrefix . 'forced_air_gas_type']] 
                                                        : ucfirst(str_replace('_', ' ', $detached_data[$supplementalPrefix . 'forced_air_gas_type']));
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">Gas Type</span>';
                                                    echo '<span class="info-value">' . htmlspecialchars($gasType) . '</span>';
                                                    echo '</div>';
                                                }
                                                
                                                if ($heating === 'heat_pump_heating') {
                                                    if (!empty($detached_data[$supplementalPrefix . 'heat_pump_configuration'])) {
                                                        $configLabels = ['ducted' => 'Ducted', 'ductless' => 'Ductless'];
                                                        $config = isset($configLabels[$detached_data[$supplementalPrefix . 'heat_pump_configuration']]) 
                                                            ? $configLabels[$detached_data[$supplementalPrefix . 'heat_pump_configuration']] 
                                                            : ucfirst($detached_data[$supplementalPrefix . 'heat_pump_configuration']);
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Configuration</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($config) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    if (!empty($detached_data[$supplementalPrefix . 'heat_pump_aux_heat'])) {
                                                        $auxLabels = ['none' => 'None', 'electric_resistance' => 'Electric Resistance', 'gas_furnace' => 'Gas Furnace'];
                                                        $aux = isset($auxLabels[$detached_data[$supplementalPrefix . 'heat_pump_aux_heat']]) 
                                                            ? $auxLabels[$detached_data[$supplementalPrefix . 'heat_pump_aux_heat']] 
                                                            : ucfirst(str_replace('_', ' ', $detached_data[$supplementalPrefix . 'heat_pump_aux_heat']));
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Aux/Backup Heat</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($aux) . '</span>';
                                                        echo '</div>';
                                                    }
                                                }
                                                
                                                if ($heating === 'hydronic_baseboard_boiler' && !empty($detached_data[$supplementalPrefix . 'hydronic_fuel_power'])) {
                                                    $fuelLabels = ['gas' => 'Gas', 'propane' => 'Propane', 'oil' => 'Oil', 'electric' => 'Electric'];
                                                    $fuel = isset($fuelLabels[$detached_data[$supplementalPrefix . 'hydronic_fuel_power']]) 
                                                        ? $fuelLabels[$detached_data[$supplementalPrefix . 'hydronic_fuel_power']] 
                                                        : ucfirst($detached_data[$supplementalPrefix . 'hydronic_fuel_power']);
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">Fuel/Power</span>';
                                                    echo '<span class="info-value">' . htmlspecialchars($fuel) . '</span>';
                                                    echo '</div>';
                                        }
                                                
                                                if ($heating === 'in_floor_heating' && !empty($detached_data[$supplementalPrefix . 'in_floor_type'])) {
                                                    $typeLabels = ['electric' => 'Electric', 'hydronic' => 'Hydronic'];
                                                    $floorType = isset($typeLabels[$detached_data[$supplementalPrefix . 'in_floor_type']]) 
                                                        ? $typeLabels[$detached_data[$supplementalPrefix . 'in_floor_type']] 
                                                        : ucfirst($detached_data[$supplementalPrefix . 'in_floor_type']);
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">In-floor Type</span>';
                                                    echo '<span class="info-value">' . htmlspecialchars($floorType) . '</span>';
                                                    echo '</div>';
                                                }
                                                
                                                if ($heating === 'propane_oil_furnace') {
                                                    // Check both new and old key formats for backward compatibility
                                                    $fuelValue = $detached_data[$supplementalPrefix . 'propane_oil_furnace_fuel'] ?? $detached_data['supplemental_propane_oil_furnace_fuel'] ?? '';
                                                    if (!empty($fuelValue)) {
                                                        $fuelLabels = ['propane' => 'Propane', 'oil' => 'Oil'];
                                                        $fuel = isset($fuelLabels[$fuelValue]) 
                                                            ? $fuelLabels[$fuelValue] 
                                                            : ucfirst($fuelValue);
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Fuel</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($fuel) . '</span>';
                                                        echo '</div>';
                                                    }
                                                    $ownershipValue = $detached_data[$supplementalPrefix . 'propane_oil_tank_ownership'] ?? $detached_data['supplemental_propane_oil_tank_ownership'] ?? '';
                                                    if (!empty($ownershipValue)) {
                                                        $ownershipLabels = ['owned' => 'Owned', 'rented' => 'Rented'];
                                                        $ownership = isset($ownershipLabels[$ownershipValue]) 
                                                            ? $ownershipLabels[$ownershipValue] 
                                                            : ucfirst($ownershipValue);
                                                        echo '<div class="info-item">';
                                                        echo '<span class="info-label">Tank Ownership</span>';
                                                        echo '<span class="info-value">' . htmlspecialchars($ownership) . '</span>';
                                                        echo '</div>';
                                                    }
                                                }
                                                
                                                if ($heating === 'wood_pellet_stove' && !empty($detached_data[$supplementalPrefix . 'wood_pellet_wett_status'])) {
                                                    $wettLabels = ['yes' => 'Yes', 'no' => 'No', 'unknown' => 'Unknown'];
                                                    $wett = isset($wettLabels[$detached_data[$supplementalPrefix . 'wood_pellet_wett_status']]) 
                                                        ? $wettLabels[$detached_data[$supplementalPrefix . 'wood_pellet_wett_status']] 
                                                        : ucfirst($detached_data[$supplementalPrefix . 'wood_pellet_wett_status']);
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">Chimney/WETT Status</span>';
                                                    echo '<span class="info-value">' . htmlspecialchars($wett) . '</span>';
                                                    echo '</div>';
                                                }
                                                
                                                // Supplemental Install Year
                                                if (!empty($installYearField) && (!empty($detached_data[$installYearField]) || !empty($detached_data[$installYearField . '_unknown']))) {
                                                    echo '<div class="info-item">';
                                                    echo '<span class="info-label">Install Year</span>';
                                                    echo '<span class="info-value">';
                                                    if (!empty($detached_data[$installYearField . '_unknown'])) {
                                                        echo 'Unknown';
                                                    } elseif (!empty($detached_data[$installYearField])) {
                                                        echo htmlspecialchars($detached_data[$installYearField]);
                                                    }
                                                    echo '</span>';
                                                    echo '</div>';
                                                }
                                            }
                                        }
                                    }
                                    
                                    // Handle "Other" heating type (primary only) in same grid
                                    if ($primaryHeatingValue === 'other' && !empty($detached_data['heating_other'])) {
                                        echo '<div class="info-item">';
                                        echo '<span class="info-label">Type</span>';
                                        echo '<span class="info-value">Other: ' . htmlspecialchars($detached_data['heating_other']) . '</span>';
                                        echo '</div>';
                                        if (!empty($detached_data['heating_install_year']) || !empty($detached_data['heating_install_year_unknown'])) {
                                            echo '<div class="info-item">';
                                            echo '<span class="info-label">Install Year</span>';
                                            echo '<span class="info-value">';
                                            if (!empty($detached_data['heating_install_year_unknown'])) {
                                                echo 'Unknown';
                                            } elseif (!empty($detached_data['heating_install_year'])) {
                                                echo htmlspecialchars($detached_data['heating_install_year']);
                                            }
                                            echo '</span>';
                                            echo '</div>';
                                        }
                                    }
                                    
                                    // Close single grid
                                    echo '</div>';
                                    ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Cooling -->
                                <?php if (!empty($detached_data['cooling']) && is_array($detached_data['cooling'])): ?>
                                <div class="heating-info-row" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Cooling</h6>
                                    <?php
                                    // Cooling values: first = primary, rest = supplemental
                                    $detachedCoolingValues = $detached_data['cooling'] ?? [];
                                    if (!is_array($detachedCoolingValues)) {
                                        $detachedCoolingValues = [];
                                    }
                                    $detachedPrimaryCooling = !empty($detachedCoolingValues) ? $detachedCoolingValues[0] : null;
                                    $detachedSupplementalCooling = count($detachedCoolingValues) > 1 ? array_slice($detachedCoolingValues, 1) : [];

                                    // Detailed cooling fields (if available)
                                    $detachedCoolingInstallYear = $detached_data['cooling_install_year'] ?? ($draft_data['detached_cooling_install_year'] ?? '');
                                    $detachedCoolingInstallYearUnknown = !empty($detached_data['cooling_install_year_unknown']) || !empty($draft_data['detached_cooling_install_year_unknown']);
                                    $detachedCoolingRefrigerant = $detached_data['cooling_refrigerant'] ?? ($draft_data['detached_cooling_refrigerant'] ?? '');
                                    $detachedCoolingZonesCount = $detached_data['cooling_zones_count'] ?? ($draft_data['detached_cooling_zones_count'] ?? '');
                                    $detachedCoolingHpConfiguration = $detached_data['cooling_hp_configuration'] ?? ($draft_data['detached_cooling_hp_configuration'] ?? '');
                                    $detachedCoolingUnitsCount = $detached_data['cooling_units_count'] ?? ($draft_data['detached_cooling_units_count'] ?? '');
                                    $detachedCoolingWaterSupply = $detached_data['cooling_water_supply'] ?? ($draft_data['detached_cooling_water_supply'] ?? '');
                                    $detachedCoolingOtherDescription = $detached_data['cooling_other_description'] ?? ($draft_data['detached_cooling_other_description'] ?? '');

                                    // Supplemental cooling details (may or may not exist for detached)
                                    $detachedSupplementalCoolingDetails = $detached_data['supplemental_cooling_details'] ?? [];
                                    if (!is_array($detachedSupplementalCoolingDetails)) {
                                        $detachedSupplementalCoolingDetails = [];
                                    }

                                    $detachedCoolingTypeLabels = [
                                        'central_ac' => 'Central AC',
                                        'ductless_mini_split' => 'Ductless Mini-Split',
                                        'heat_pump_cooling' => 'Heat Pump (Cooling)',
                                        'window_wall_ac' => 'Window/Wall AC',
                                        'evaporative_cooler' => 'Evaporative Cooler',
                                        'whole_house_fan' => 'Whole-House Fan',
                                        'window_ac' => 'Window AC',
                                        'heat_pump' => 'Heat Pump',
                                        'other' => 'Other',
                                        'none' => 'None'
                                    ];

                                    // Primary cooling block
                                    if ($detachedPrimaryCooling) {
                                        echo '<div style="margin-bottom: 16px;">';
                                        echo '<div style="font-size: 13px; font-weight: 600; color: #6b7280; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">Primary</div>';
                                        echo '<div class="info-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); column-gap: 28px; row-gap: 10px; align-items: flex-start;">';

                                        // Type
                                        $primaryCoolingLabel = $detachedCoolingTypeLabels[$detachedPrimaryCooling] ?? ucfirst(str_replace('_', ' ', $detachedPrimaryCooling));
                                        echo '<div class="info-item"><span class="info-label">Type</span><span class="info-value">' . htmlspecialchars($primaryCoolingLabel) . '</span></div>';

                                        // Install year
                                        if (!empty($detachedCoolingInstallYear)) {
                                            echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">' . htmlspecialchars($detachedCoolingInstallYear) . '</span></div>';
                                        } elseif ($detachedCoolingInstallYearUnknown) {
                                            echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">Unknown</span></div>';
                                        }

                                        // Refrigerant (for refrigerant-based systems)
                                        if (in_array($detachedPrimaryCooling, ['central_ac', 'ductless_mini_split', 'heat_pump_cooling', 'window_wall_ac', 'heat_pump']) && !empty($detachedCoolingRefrigerant)) {
                                            echo '<div class="info-item"><span class="info-label">Refrigerant</span><span class="info-value">' . strtoupper(htmlspecialchars($detachedCoolingRefrigerant)) . '</span></div>';
                                        }

                                        // Zones (ductless)
                                        if ($detachedPrimaryCooling === 'ductless_mini_split' && !empty($detachedCoolingZonesCount)) {
                                            echo '<div class="info-item"><span class="info-label">Zones</span><span class="info-value">' . htmlspecialchars($detachedCoolingZonesCount) . '</span></div>';
                                        }

                                        // Configuration (heat pump cooling)
                                        if ($detachedPrimaryCooling === 'heat_pump_cooling' && !empty($detachedCoolingHpConfiguration)) {
                                            echo '<div class="info-item"><span class="info-label">Configuration</span><span class="info-value">' . ucfirst(htmlspecialchars($detachedCoolingHpConfiguration)) . '</span></div>';
                                        }

                                        // Units count (window AC)
                                        if ($detachedPrimaryCooling === 'window_wall_ac' && !empty($detachedCoolingUnitsCount)) {
                                            echo '<div class="info-item"><span class="info-label">Units Count</span><span class="info-value">' . htmlspecialchars($detachedCoolingUnitsCount) . '</span></div>';
                                        }

                                        // Water supply (evap cooler)
                                        if ($detachedPrimaryCooling === 'evaporative_cooler' && !empty($detachedCoolingWaterSupply)) {
                                            echo '<div class="info-item"><span class="info-label">Water Supply</span><span class="info-value">' . ucfirst(str_replace('_', ' ', htmlspecialchars($detachedCoolingWaterSupply))) . '</span></div>';
                                        }

                                        // Description (other)
                                        if ($detachedPrimaryCooling === 'other' && !empty($detachedCoolingOtherDescription)) {
                                            echo '<div class="info-item"><span class="info-label">Description</span><span class="info-value">' . htmlspecialchars($detachedCoolingOtherDescription) . '</span></div>';
                                        }

                                        echo '</div>'; // info-grid
                                        echo '</div>'; // primary wrapper
                                    }

                                    // Supplemental cooling block (treat remaining cooling values as supplemental types)
                                    if (!empty($detachedSupplementalCooling)) {
                                        // Divider line if we also have primary
                                        if ($detachedPrimaryCooling) {
                                            echo '<div style="border-top: 1px dashed #d1d5db; margin: 16px 0;"></div>';
                                        }

                                        echo '<div>';
                                        echo '<div style="font-size: 13px; font-weight: 600; color: #6b7280; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">Supplemental</div>';

                                        foreach ($detachedSupplementalCooling as $suppType) {
                                            if ($suppType === 'none') continue;

                                            echo '<div class="info-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); column-gap: 28px; row-gap: 10px; align-items: flex-start; margin-bottom: 12px;">';

                                            $suppLabel = $detachedCoolingTypeLabels[$suppType] ?? ucfirst(str_replace('_', ' ', $suppType));
                                            echo '<div class="info-item"><span class="info-label">Type</span><span class="info-value">' . htmlspecialchars($suppLabel) . '</span></div>';

                                            // Per-type details if we ever stored them
                                            $suppDetails = $detachedSupplementalCoolingDetails[$suppType] ?? [];
                                            if (is_array($suppDetails) && !empty($suppDetails)) {
                                                if (!empty($suppDetails['install_year'])) {
                                                    echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">' . htmlspecialchars($suppDetails['install_year']) . '</span></div>';
                                                } elseif (!empty($suppDetails['install_year_unknown'])) {
                                                    echo '<div class="info-item"><span class="info-label">Install Year</span><span class="info-value">Unknown</span></div>';
                                                }

                                                if (!empty($suppDetails['refrigerant']) && in_array($suppType, ['central_ac', 'ductless_mini_split', 'heat_pump_cooling', 'window_wall_ac', 'heat_pump'])) {
                                                    echo '<div class="info-item"><span class="info-label">Refrigerant</span><span class="info-value">' . strtoupper(htmlspecialchars($suppDetails['refrigerant'])) . '</span></div>';
                                                }

                                                if (!empty($suppDetails['zones_count']) && $suppType === 'ductless_mini_split') {
                                                    echo '<div class="info-item"><span class="info-label">Zones</span><span class="info-value">' . htmlspecialchars($suppDetails['zones_count']) . '</span></div>';
                                                }

                                                if (!empty($suppDetails['hp_configuration']) && $suppType === 'heat_pump_cooling') {
                                                    echo '<div class="info-item"><span class="info-label">Configuration</span><span class="info-value">' . ucfirst(htmlspecialchars($suppDetails['hp_configuration'])) . '</span></div>';
                                                }

                                                if (!empty($suppDetails['units_count']) && $suppType === 'window_wall_ac') {
                                                    echo '<div class="info-item"><span class="info-label">Units Count</span><span class="info-value">' . htmlspecialchars($suppDetails['units_count']) . '</span></div>';
                                                }

                                                if (!empty($suppDetails['water_supply']) && $suppType === 'evaporative_cooler') {
                                                    echo '<div class="info-item"><span class="info-label">Water Supply</span><span class="info-value">' . ucfirst(str_replace('_', ' ', htmlspecialchars($suppDetails['water_supply']))) . '</span></div>';
                                                }

                                                if (!empty($suppDetails['other_description']) && $suppType === 'other') {
                                                    echo '<div class="info-item"><span class="info-label">Description</span><span class="info-value">' . htmlspecialchars($suppDetails['other_description']) . '</span></div>';
                                                }
                                            }

                                            echo '</div>'; // supplemental info-grid
                                        }

                                        echo '</div>'; // supplemental wrapper
                                    }
                                    ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Services -->
                                <?php if (!empty($detached_data['services']) && is_array($detached_data['services'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Services</span>
                                    <span class="info-value">
                                        <?php
                                        $serviceLabels = [
                                            'water' => 'Water',
                                            'sewer' => 'Sewer',
                                            'electricity' => 'Electricity',
                                            'gas' => 'Gas',
                                            'internet' => 'Internet'
                                        ];
                                        $servicesList = [];
                                        foreach ($detached_data['services'] as $service) {
                                            if (isset($serviceLabels[$service])) {
                                                $servicesList[] = $serviceLabels[$service];
                                            } else {
                                                $servicesList[] = ucfirst(str_replace('_', ' ', $service));
                                            }
                                        }
                                        // Add custom service if exists
                                        if (!empty($detached_data['service_other'])) {
                                            $servicesList[] = htmlspecialchars($detached_data['service_other']);
                                        }
                                        echo implode(', ', $servicesList);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Property Ownership -->
                                <div class="info-item">
                                    <span class="info-label">Property Ownership</span>
                                    <span class="info-value">
                                        <?php
                                        $ownershipLabels = [
                                            'sole' => 'Single Owner',
                                            'joint' => 'Joint Ownership'
                                        ];
                                        $ownershipType = $draft['ownership_type'] ?? 'sole';
                                        echo $ownershipLabels[$ownershipType] ?? ucfirst(str_replace('_', ' ', $ownershipType));
                                        ?>
                                    </span>
                                </div>
                                
                                <!-- Owners Relationship (only for Joint Ownership) -->
                                <?php if (($draft['ownership_type'] ?? '') === 'joint' && !empty($draft['owners_relationship'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Owners Relationship</span>
                                    <span class="info-value">
                                        <?php
                                        $relationshipLabels = [
                                            'spouses' => 'Spouses/Partners',
                                            'other' => 'Other Relationship'
                                        ];
                                        $relationshipType = $draft['owners_relationship'];
                                        echo $relationshipLabels[$relationshipType] ?? ucfirst(str_replace('_', ' ', $relationshipType));
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Parking -->
                                <?php
                                // Parse parking data from detached_data
                                $parking_types = [];
                                
                                // Debug: Log detached_data for parking
                                error_log("preview.php: Checking detached_data for parking - detached_data is " . (isset($detached_data) ? "set" : "not set"));
                                if (isset($detached_data)) {
                                    error_log("preview.php: detached_data keys: " . implode(', ', array_keys($detached_data)));
                                    error_log("preview.php: parking_types in detached_data: " . (isset($detached_data['parking_types']) ? json_encode($detached_data['parking_types']) : "not set"));
                                    error_log("preview.php: driveway_stalls: " . ($detached_data['driveway_stalls'] ?? 'not set'));
                                    error_log("preview.php: carport_stalls: " . ($detached_data['carport_stalls'] ?? 'not set'));
                                    error_log("preview.php: rv_boat_pad_size: " . ($detached_data['rv_boat_pad_size'] ?? 'not set'));
                                }
                                
                                // Get parking types from detached_data
                                if (!empty($detached_data['parking_types']) && is_array($detached_data['parking_types'])) {
                                    $parking_types = $detached_data['parking_types'];
                                    error_log("preview.php: Found parking_types in detached_data: " . json_encode($parking_types));
                                } elseif (!empty($detached_data['parking']) && is_array($detached_data['parking'])) {
                                    $parking_types = $detached_data['parking'];
                                    error_log("preview.php: Found parking in detached_data: " . json_encode($parking_types));
                                }
                                
                                // Get parking details from detached_data
                                $garage_spaces = $detached_data['garage_spaces'] ?? '';
                                $driveway_stalls = $detached_data['driveway_stalls'] ?? '';
                                $carport_stalls = $detached_data['carport_stalls'] ?? '';
                                $street_permit_required = $detached_data['street_permit_required'] ?? '';
                                $rv_boat_pad_size = $detached_data['rv_boat_pad_size'] ?? '';
                                
                                // Infer parking types from details if not set
                                if (empty($parking_types)) {
                                    if (!empty($garage_spaces)) {
                                        $parking_types[] = 'garage';
                                        error_log("preview.php: Inferred 'garage' from garage_spaces: " . $garage_spaces);
                                    }
                                    if (!empty($driveway_stalls)) {
                                        $parking_types[] = 'driveway';
                                        error_log("preview.php: Inferred 'driveway' from driveway_stalls: " . $driveway_stalls);
                                    }
                                    if (!empty($carport_stalls)) {
                                        $parking_types[] = 'carport';
                                        error_log("preview.php: Inferred 'carport' from carport_stalls: " . $carport_stalls);
                                    }
                                    if (!empty($street_permit_required)) {
                                        $parking_types[] = 'street';
                                        error_log("preview.php: Inferred 'street' from street_permit_required: " . $street_permit_required);
                                    }
                                    if (!empty($rv_boat_pad_size)) {
                                        $parking_types[] = 'rv_boat_pad';
                                        error_log("preview.php: Inferred 'rv_boat_pad' from rv_boat_pad_size: " . $rv_boat_pad_size);
                                    }
                                    error_log("preview.php: Final inferred parking_types: " . json_encode($parking_types));
                                }
                                ?>
                            </div>
                            
                            <!-- Parking Details -->
                            <?php
                            // Get parking details from detached_data for detailed display
                            $garage_type = $detached_data['garage_type'] ?? '';
                            $garage_attached = $detached_data['garage_attached'] ?? '';
                            $driveway_surface = $detached_data['driveway_surface'] ?? '';
                            $driveway_fits_rv = $detached_data['driveway_fits_rv'] ?? '';
                            $street_parking_notes = $detached_data['street_parking_notes'] ?? '';
                            
                            // Check if we have any detailed parking data
                            $has_parking_data = false;
                            if (!empty($parking_types)) {
                                $has_parking_data = true;
                            } elseif (!empty($garage_spaces) || !empty($driveway_stalls) || !empty($carport_stalls) || 
                                     !empty($street_permit_required) || !empty($rv_boat_pad_size)) {
                                $has_parking_data = true;
                            }
                            
                            // Count parking types
                            $parking_types_count = count($parking_types);
                            
                            if ($has_parking_data):
                            ?>
                            <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Parking</h6>
                                
                                <?php if ($parking_types_count > 1): ?>
                                    <!-- Multiple parking types - show each type with details vertically -->
                                    <?php
                                    $parkingLabels = [
                                        'driveway' => 'Driveway',
                                        'garage' => 'Garage',
                                        'carport' => 'Carport',
                                        'street' => 'Street Parking (Permit)',
                                        'rv_boat_pad' => 'RV/Boat Pad',
                                        'none' => 'None'
                                    ];
                                    
                                    foreach ($parking_types as $type):
                                        if ($type === 'none') continue;
                                        $typeLabel = $parkingLabels[$type] ?? ucfirst(str_replace('_', ' ', $type));
                                    ?>
                                    <div style="margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e5e7eb;">
                                        <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;"><?= htmlspecialchars($typeLabel) ?> Details</h6>
                                        <div class="info-grid">
                                            <?php if ($type === 'driveway'): ?>
                                                <!-- Driveway Stalls (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Stalls</span>
                                                    <span class="info-value">
                                                        <?= !empty($driveway_stalls) ? htmlspecialchars($driveway_stalls) . ' stall' . ($driveway_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Driveway Surface (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Surface</span>
                                                    <span class="info-value">
                                                        <?php
                                                        if (!empty($driveway_surface)) {
                                                            $surfaceLabels = [
                                                                'asphalt' => 'Asphalt',
                                                                'concrete' => 'Concrete',
                                                                'gravel' => 'Gravel',
                                                                'paver' => 'Paver'
                                                            ];
                                                            echo $surfaceLabels[$driveway_surface] ?? ucfirst($driveway_surface);
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Driveway Fits RV (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Fits RV</span>
                                                    <span class="info-value">
                                                        <?= !empty($driveway_fits_rv) ? ucfirst($driveway_fits_rv) : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                            <?php elseif ($type === 'garage'): ?>
                                                <!-- Garage Spaces (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Spaces</span>
                                                    <span class="info-value">
                                                        <?= !empty($garage_spaces) ? htmlspecialchars($garage_spaces) . ' space' . ($garage_spaces > 1 ? 's' : '') : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Garage Type (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Garage Type</span>
                                                    <span class="info-value">
                                                        <?php
                                                        if (!empty($garage_type)) {
                                                            $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                            echo $garageTypeLabels[$garage_type] ?? ucfirst($garage_type);
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Attached / Detached (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Attached / Detached</span>
                                                    <span class="info-value">
                                                        <?= !empty($garage_attached) ? ucfirst($garage_attached) : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Heated (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Heated</span>
                                                    <span class="info-value">
                                                        <?= !empty($detached_data['garage_heated']) ? 'Yes' : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Insulated (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Insulated</span>
                                                    <span class="info-value">
                                                        <?= !empty($detached_data['garage_insulated']) ? 'Yes' : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- EV Charger (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">EV Charger</span>
                                                    <span class="info-value">
                                                        <?= !empty($detached_data['garage_ev_charger']) ? 'Yes' : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- 220V Outlet (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">220V Outlet</span>
                                                    <span class="info-value">
                                                        <?= !empty($detached_data['garage_220v_outlet']) ? 'Yes' : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Ceiling Height (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Ceiling Height</span>
                                                    <span class="info-value">
                                                        <?php
                                                        if (!empty($detached_data['garage_ceiling_height']) && trim($detached_data['garage_ceiling_height']) !== '') {
                                                            echo htmlspecialchars($detached_data['garage_ceiling_height']) . ' ft';
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Door Size (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Door Size</span>
                                                    <span class="info-value">
                                                        <?php
                                                        if (!empty($detached_data['garage_door_size']) && trim($detached_data['garage_door_size']) !== '') {
                                                            echo htmlspecialchars($detached_data['garage_door_size']);
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Garage Size (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Garage Size</span>
                                                    <span class="info-value">
                                                        <?php
                                                        if (!empty($detached_data['garage_size']) && trim($detached_data['garage_size']) !== '') {
                                                            echo htmlspecialchars($detached_data['garage_size']) . ' sqft';
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                            <?php elseif ($type === 'carport'): ?>
                                                <!-- Carport Stalls (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Stalls</span>
                                                    <span class="info-value">
                                                        <?= !empty($carport_stalls) ? htmlspecialchars($carport_stalls) . ' stall' . ($carport_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                            <?php elseif ($type === 'street'): ?>
                                                <!-- Street Parking Permit Required (Required) -->
                                                <div class="info-item">
                                                    <span class="info-label">Permit Required</span>
                                                    <span class="info-value">
                                                        <?= !empty($street_permit_required) ? ucfirst($street_permit_required) : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                                <!-- Street Parking Notes (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Notes</span>
                                                    <span class="info-value">
                                                        <?= !empty($street_parking_notes) ? htmlspecialchars($street_parking_notes) : 'N/A' ?>
                                                    </span>
                                                </div>
                                                
                                            <?php elseif ($type === 'rv_boat_pad'): ?>
                                                <!-- RV/Boat Pad Size (Optional) -->
                                                <div class="info-item">
                                                    <span class="info-label">Pad Size</span>
                                                    <span class="info-value">
                                                        <?php
                                                        $pad_size_trimmed = trim($rv_boat_pad_size ?? '');
                                                        $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                                        if (!empty($pad_size_trimmed) && !in_array(strtolower($pad_size_trimmed), $invalid_values)) {
                                                            echo htmlspecialchars($pad_size_trimmed) . ' ft';
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    
                                <?php else: ?>
                                    <!-- Single parking type or no types - show in grid format -->
                                    <div class="info-grid">
                                        <?php if (!empty($parking_types)): ?>
                                        <div class="info-item">
                                            <span class="info-label">Parking Types</span>
                                            <span class="info-value">
                                                <?php
                                                $parkingLabels = [
                                                    'driveway' => 'Driveway',
                                                    'garage' => 'Garage',
                                                    'carport' => 'Carport',
                                                    'street' => 'Street Parking (Permit)',
                                                    'rv_boat_pad' => 'RV/Boat Pad',
                                                    'none' => 'None'
                                                ];
                                                $parkingList = [];
                                                foreach ($parking_types as $type) {
                                                    if (isset($parkingLabels[$type])) {
                                                        $parkingList[] = $parkingLabels[$type];
                                                    } else {
                                                        $parkingList[] = ucfirst(str_replace('_', ' ', $type));
                                                    }
                                                }
                                                echo implode(', ', $parkingList);
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Driveway Stalls -->
                                        <div class="info-item">
                                            <span class="info-label">Stalls</span>
                                            <span class="info-value">
                                                <?= !empty($driveway_stalls) ? htmlspecialchars($driveway_stalls) . ' stall' . ($driveway_stalls > 1 ? 's' : '') : 'N/A' ?>
                                            </span>
                                        </div>
                                        
                                        <!-- Driveway Surface -->
                                        <div class="info-item">
                                            <span class="info-label">Surface</span>
                                            <span class="info-value">
                                                <?php
                                                if (!empty($driveway_surface)) {
                                                    $surfaceLabels = [
                                                        'asphalt' => 'Asphalt',
                                                        'concrete' => 'Concrete',
                                                        'gravel' => 'Gravel',
                                                        'paver' => 'Paver'
                                                    ];
                                                    echo $surfaceLabels[$driveway_surface] ?? ucfirst($driveway_surface);
                                                } else {
                                                    echo 'N/A';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                        
                                        <!-- Driveway Fits RV -->
                                        <div class="info-item">
                                            <span class="info-label">Fits RV</span>
                                            <span class="info-value">
                                                <?= !empty($driveway_fits_rv) ? ucfirst($driveway_fits_rv) : 'N/A' ?>
                                            </span>
                                        </div>
                                        
                                        <!-- Garage Details -->
                                        <?php if (in_array('garage', $parking_types) || !empty($garage_spaces)): ?>
                                        <div class="info-item">
                                            <span class="info-label">Garage</span>
                                            <span class="info-value">
                                                <?php
                                                $garageDetails = [];
                                                if (!empty($garage_spaces)) {
                                                    $garageDetails[] = $garage_spaces . ' space' . ($garage_spaces > 1 ? 's' : '');
                                                } else {
                                                    $garageDetails[] = 'N/A';
                                                }
                                                if (!empty($garage_type)) {
                                                    $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                    $garageDetails[] = $garageTypeLabels[$garage_type] ?? ucfirst($garage_type);
                                                } else {
                                                    $garageDetails[] = 'N/A';
                                                }
                                                if (!empty($garage_attached)) {
                                                    $garageDetails[] = ucfirst($garage_attached);
                                                } else {
                                                    $garageDetails[] = 'N/A';
                                                }
                                                // Additional garage features from detached_data
                                                if (!empty($detached_data['garage_heated'])) {
                                                    $garageDetails[] = 'Heated';
                                                } else {
                                                    $garageDetails[] = 'Heated: N/A';
                                                }
                                                if (!empty($detached_data['garage_insulated'])) {
                                                    $garageDetails[] = 'Insulated';
                                                } else {
                                                    $garageDetails[] = 'Insulated: N/A';
                                                }
                                                if (!empty($detached_data['garage_ev_charger'])) {
                                                    $garageDetails[] = 'EV Charger';
                                                } else {
                                                    $garageDetails[] = 'EV Charger: N/A';
                                                }
                                                if (!empty($detached_data['garage_220v_outlet'])) {
                                                    $garageDetails[] = '220V Outlet';
                                                } else {
                                                    $garageDetails[] = '220V Outlet: N/A';
                                                }
                                                if (!empty($detached_data['garage_ceiling_height'])) {
                                                    $garageDetails[] = 'Ceiling: ' . htmlspecialchars($detached_data['garage_ceiling_height']) . 'ft';
                                                } else {
                                                    $garageDetails[] = 'Ceiling: N/A';
                                                }
                                                if (!empty($detached_data['garage_door_size'])) {
                                                    $garageDetails[] = 'Door: ' . htmlspecialchars($detached_data['garage_door_size']);
                                                } else {
                                                    $garageDetails[] = 'Door: N/A';
                                                }
                                                if (!empty($detached_data['garage_size'])) {
                                                    $garageDetails[] = 'Size: ' . htmlspecialchars($detached_data['garage_size']) . ' sqft';
                                                } else {
                                                    $garageDetails[] = 'Size: N/A';
                                                }
                                                echo implode(', ', $garageDetails);
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Carport Details -->
                                        <?php if (in_array('carport', $parking_types) || !empty($carport_stalls)): ?>
                                        <div class="info-item">
                                            <span class="info-label">Carport</span>
                                            <span class="info-value">
                                                <?= !empty($carport_stalls) ? $carport_stalls . ' stall' . ($carport_stalls > 1 ? 's' : '') : 'N/A' ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Street Parking Details -->
                                        <?php if (in_array('street', $parking_types) || !empty($street_permit_required)): ?>
                                        <div class="info-item">
                                            <span class="info-label">Street Parking</span>
                                            <span class="info-value">
                                                <?php
                                                if (!empty($street_permit_required)) {
                                                    echo 'Permit Required: ' . ucfirst($street_permit_required);
                                                } else {
                                                    echo 'Permit Required: N/A';
                                                }
                                                if (!empty($street_parking_notes)) {
                                                    echo ' - ' . htmlspecialchars($street_parking_notes);
                                                } else {
                                                    echo ' - Notes: N/A';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- RV/Boat Pad Details -->
                                        <?php if (in_array('rv_boat_pad', $parking_types) || !empty($rv_boat_pad_size)): ?>
                                        <div class="info-item">
                                            <span class="info-label">RV/Boat Pad</span>
                                            <span class="info-value">
                                                <?php
                                                $pad_size_trimmed = trim($rv_boat_pad_size ?? '');
                                                $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                                if (!empty($pad_size_trimmed) && !in_array(strtolower($pad_size_trimmed), $invalid_values)) {
                                                    echo 'Size: ' . htmlspecialchars($pad_size_trimmed) . ' ft';
                                                } else {
                                                    echo 'N/A';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Owner Information -->
                        <?php
                        $owner_first_name = $draft['owner_first_name'] ?? '';
                        $owner_last_name = $draft['owner_last_name'] ?? '';
                        $owner_email = $draft['owner_email'] ?? '';
                        $owner_phone = $draft['owner_phone'] ?? '';
                        $marital_status = $draft['marital_status'] ?? '';
                        $spouse_first_name = $draft['spouse_first_name'] ?? '';
                        $spouse_last_name = $draft['spouse_last_name'] ?? '';
                        $spouse_middle_name = $draft['spouse_middle_name'] ?? '';
                        $spouse_email = $draft['spouse_email'] ?? '';
                        $spouse_phone = $draft['spouse_phone'] ?? '';
                        $spouse_timezone = $draft['spouse_timezone'] ?? '';
                        $spouse_availability = $draft['spouse_availability'] ?? '';
                        
                        if (!empty($owner_first_name) || !empty($owner_last_name) || !empty($owner_email) || !empty($owner_phone) || !empty($marital_status)):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Owner Information</h5>
                            <div class="info-grid">
                                <?php if (!empty($owner_first_name) || !empty($owner_last_name)): ?>
                                <div class="info-item">
                                    <span class="info-label">Owner Name</span>
                                    <span class="info-value"><?= htmlspecialchars(trim($owner_first_name . ' ' . $owner_last_name)) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($owner_email)): ?>
                                <div class="info-item">
                                    <span class="info-label">Email</span>
                                    <span class="info-value"><?= htmlspecialchars($owner_email) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($owner_phone)): ?>
                                <div class="info-item">
                                    <span class="info-label">Phone</span>
                                    <span class="info-value"><?= htmlspecialchars($owner_phone) ?></span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Marital Status (always show) -->
                                <div class="info-item">
                                    <span class="info-label">Marital Status</span>
                                    <span class="info-value">
                                        <?php
                                        $maritalLabels = [
                                            'single' => 'Single',
                                            'married' => 'Married/AIP',
                                            'divorced' => 'Divorced'
                                        ];
                                        $displayMaritalStatus = !empty($marital_status) ? $marital_status : 'single';
                                        echo $maritalLabels[$displayMaritalStatus] ?? ucfirst($displayMaritalStatus);
                                        ?>
                                    </span>
                                </div>
                                
                                <?php if ($marital_status === 'married'): ?>
                                <?php 
                                // Check if any spouse information exists
                                $has_spouse_info = !empty($spouse_first_name) || !empty($spouse_last_name) || !empty($spouse_middle_name) || 
                                                   !empty($spouse_email) || !empty($spouse_phone) || !empty($spouse_timezone) || !empty($spouse_availability);
                                ?>
                                <?php if ($has_spouse_info): ?>
                                <?php if (!empty($spouse_first_name) || !empty($spouse_last_name) || !empty($spouse_middle_name)): ?>
                                <div class="info-item">
                                    <span class="info-label">Spouse Name</span>
                                    <span class="info-value">
                                        <?php
                                        $spouseNameParts = [];
                                        if (!empty($spouse_first_name)) $spouseNameParts[] = $spouse_first_name;
                                        if (!empty($spouse_middle_name)) $spouseNameParts[] = $spouse_middle_name;
                                        if (!empty($spouse_last_name)) $spouseNameParts[] = $spouse_last_name;
                                        echo htmlspecialchars(implode(' ', $spouseNameParts));
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($spouse_email)): ?>
                                <div class="info-item">
                                    <span class="info-label">Spouse Email</span>
                                    <span class="info-value"><?= htmlspecialchars($spouse_email) ?></span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($spouse_phone)): ?>
                                <div class="info-item">
                                    <span class="info-label">Spouse Phone</span>
                                    <span class="info-value"><?= htmlspecialchars($spouse_phone) ?></span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($spouse_timezone)): ?>
                                <div class="info-item">
                                    <span class="info-label">Spouse Time Zone</span>
                                    <span class="info-value">
                                        <?php
                                        $timezoneLabels = [
                                            'America/Edmonton' => 'Mountain Time (MT)',
                                            'America/Vancouver' => 'Pacific Time (PT)',
                                            'America/Winnipeg' => 'Central Time (CT)',
                                            'America/Toronto' => 'Eastern Time (ET)'
                                        ];
                                        echo $timezoneLabels[$spouse_timezone] ?? $spouse_timezone;
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($spouse_availability)): ?>
                                <div class="info-item">
                                    <span class="info-label">Spouse Preferred Availability</span>
                                    <span class="info-value">
                                        <?php
                                        $availabilityLabels = [
                                            'morning' => 'Morning (9 AM - 12 PM)',
                                            'afternoon' => 'Afternoon (12 PM - 5 PM)',
                                            'evening' => 'Evening (5 PM - 8 PM)',
                                            'flexible' => 'Flexible (Any time)'
                                        ];
                                        echo $availabilityLabels[$spouse_availability] ?? ucfirst($spouse_availability);
                                        ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Ownership Type - For Townhouse / Rowhouse -->
                        <?php 
                        // Check if this is a Townhouse / Rowhouse property
                        $is_townhouse = isset($draft['property_type']) && 
                            (strpos(strtolower($draft['property_type']), 'townhouse') !== false || 
                             strpos(strtolower($draft['property_type']), 'rowhouse') !== false);
                        
                        // Get townhouse ownership type
                        $townhouse_ownership_type = '';
                        if ($is_townhouse) {
                            // Try to get from draft first
                            $townhouse_ownership_type = $draft['townhouse_ownership_type'] ?? '';
                            
                            // If not in draft, try to get from condo_data
                            if (empty($townhouse_ownership_type) && $condo_data && is_array($condo_data)) {
                                $townhouse_ownership_type = $condo_data['ownership_type'] ?? '';
                            }
                        }
                        
                        // Display ownership type if available
                        if ($is_townhouse && !empty($townhouse_ownership_type)):
                            $ownership_labels = [
                                'fee_simple' => 'Fee Simple (House + Land)',
                                'bare_land_condo' => 'Bare Land Condo (Block/Lot Unit Condo)',
                                'conventional_condo' => 'Conventional Condo / Strata (Traditional Condo)'
                            ];
                            
                            $ownership_descriptions = [
                                'fee_simple' => 'Own both the building and land',
                                'bare_land_condo' => 'Block/lot unit condominium',
                                'conventional_condo' => 'Traditional condominium/strata'
                            ];
                            
                            $ownership_label = $ownership_labels[$townhouse_ownership_type] ?? ucfirst(str_replace('_', ' ', $townhouse_ownership_type));
                            $ownership_description = $ownership_descriptions[$townhouse_ownership_type] ?? '';
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Ownership Type</h5>
                            <div class="info-grid">
                                <div class="info-item">
                                    <span class="info-label">Type</span>
                                    <span class="info-value"><?= htmlspecialchars($ownership_label) ?></span>
                                </div>
                                <?php if (!empty($ownership_description)): ?>
                                <div class="info-item">
                                    <span class="info-label">Description</span>
                                    <span class="info-value"><?= htmlspecialchars($ownership_description) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Parking - For Townhouse / Rowhouse -->
                        <?php 
                        // Initialize parking data variables
                        $townhouse_parking_types = [];
                        $townhouse_garage_spaces = '';
                        $townhouse_driveway_stalls = '';
                        $townhouse_carport_stalls = '';
                        $townhouse_street_permit_required = '';
                        $townhouse_rv_boat_pad_size = '';
                        $townhouse_garage_type = '';
                        $townhouse_garage_attached = '';
                        $townhouse_driveway_surface = '';
                        $townhouse_driveway_fits_rv = '';
                        $townhouse_street_parking_notes = '';
                        $townhouse_garage_heated = false;
                        $townhouse_garage_insulated = false;
                        $townhouse_garage_ev_charger = false;
                        $townhouse_garage_220v_outlet = false;
                        $townhouse_garage_ceiling_height = '';
                        $townhouse_garage_door_size = '';
                        $townhouse_garage_size = '';
                        
                        if ($is_townhouse) {
                            // Debug: Log townhouse detection and condo_data status
                            error_log("Preview: is_townhouse = " . ($is_townhouse ? 'true' : 'false'));
                            error_log("Preview: condo_data exists = " . ($condo_data ? 'true' : 'false'));
                            if ($condo_data) {
                                error_log("Preview: condo_data is_array = " . (is_array($condo_data) ? 'true' : 'false'));
                                if (is_array($condo_data)) {
                                    error_log("Preview: condo_data keys = " . implode(', ', array_keys($condo_data)));
                                    error_log("Preview: condo_data parking_types = " . (isset($condo_data['parking_types']) ? json_encode($condo_data['parking_types']) : 'not set'));
                                    if (isset($condo_data['ownership_type'])) {
                                        error_log("Preview: condo_data ownership_type = " . $condo_data['ownership_type']);
                                    }
                                }
                            }
                            
                            // Parse parking data from condo_data if available
                            if ($condo_data && is_array($condo_data)) {
                                // Get parking types from condo_data
                                if (!empty($condo_data['parking_types']) && is_array($condo_data['parking_types'])) {
                                    $townhouse_parking_types = array_filter($condo_data['parking_types'], function($p) { 
                                        return $p !== 'none' && !empty($p); 
                                    });
                                }
                                
                                // Get parking details from condo_data
                                $townhouse_garage_spaces = $condo_data['garage_spaces'] ?? '';
                                $townhouse_driveway_stalls = $condo_data['driveway_stalls'] ?? '';
                                $townhouse_carport_stalls = $condo_data['carport_stalls'] ?? '';
                                $townhouse_street_permit_required = $condo_data['street_permit_required'] ?? '';
                                $townhouse_rv_boat_pad_size = $condo_data['rv_boat_pad_size'] ?? '';
                                
                                // Get parking details for detailed display
                                $townhouse_garage_type = $condo_data['garage_type'] ?? '';
                                $townhouse_garage_attached = $condo_data['garage_attached'] ?? '';
                                $townhouse_driveway_surface = $condo_data['driveway_surface'] ?? '';
                                $townhouse_driveway_fits_rv = $condo_data['driveway_fits_rv'] ?? '';
                                $townhouse_street_parking_notes = $condo_data['street_parking_notes'] ?? '';
                                $townhouse_garage_heated = $condo_data['garage_heated'] ?? false;
                                $townhouse_garage_insulated = $condo_data['garage_insulated'] ?? false;
                                $townhouse_garage_ev_charger = $condo_data['garage_ev_charger'] ?? false;
                                $townhouse_garage_220v_outlet = $condo_data['garage_220v_outlet'] ?? false;
                                $townhouse_garage_ceiling_height = $condo_data['garage_ceiling_height'] ?? '';
                                $townhouse_garage_door_size = $condo_data['garage_door_size'] ?? '';
                                $townhouse_garage_size = $condo_data['garage_size'] ?? '';
                            }
                            
                            // Infer parking types from details if not set
                            if (empty($townhouse_parking_types)) {
                                if (!empty($townhouse_garage_spaces)) {
                                    $townhouse_parking_types[] = 'garage';
                                }
                                if (!empty($townhouse_driveway_stalls)) {
                                    $townhouse_parking_types[] = 'driveway';
                                }
                                if (!empty($townhouse_carport_stalls)) {
                                    $townhouse_parking_types[] = 'carport';
                                }
                                if (!empty($townhouse_street_permit_required)) {
                                    $townhouse_parking_types[] = 'street';
                                }
                                if (!empty($townhouse_rv_boat_pad_size)) {
                                    $townhouse_parking_types[] = 'rv_boat_pad';
                                }
                            }
                            
                            // Check if we have any detailed parking data
                            $townhouse_has_parking_data = false;
                            if (!empty($townhouse_parking_types)) {
                                $townhouse_has_parking_data = true;
                            } elseif (!empty($townhouse_garage_spaces) || !empty($townhouse_driveway_stalls) || !empty($townhouse_carport_stalls) || 
                                     !empty($townhouse_street_permit_required) || !empty($townhouse_rv_boat_pad_size)) {
                                $townhouse_has_parking_data = true;
                            }
                            
                            // Debug: Log parking data status
                            error_log("Preview: townhouse_has_parking_data = " . ($townhouse_has_parking_data ? 'true' : 'false'));
                            error_log("Preview: townhouse_parking_types = " . json_encode($townhouse_parking_types));
                            error_log("Preview: townhouse_parking_types count = " . count($townhouse_parking_types));
                            
                            // Count parking types
                            $townhouse_parking_types_count = count($townhouse_parking_types);
                            
            // TEMPORARY DEBUG OUTPUT - Remove this after fixing
            if (!$townhouse_has_parking_data && $is_townhouse) {
                echo '<div style="padding: 20px; background: #fee; border: 2px solid #f00; margin: 20px 0;">';
                echo '<h3 style="color: #c00;">🚨 DEBUG: Parking Data Not Showing</h3>';
                echo '<p><strong>townhouse_has_parking_data:</strong> ' . ($townhouse_has_parking_data ? 'true' : 'false') . '</p>';
                echo '<p><strong>townhouse_parking_types:</strong> ' . json_encode($townhouse_parking_types) . '</p>';
                echo '<p><strong>condo_data exists:</strong> ' . ($condo_data ? 'true' : 'false') . '</p>';
                if ($condo_data && is_array($condo_data)) {
                    echo '<p><strong>condo_data keys:</strong> ' . implode(', ', array_keys($condo_data)) . '</p>';
                    echo '<p><strong>condo_data parking_types:</strong> ' . json_encode($condo_data['parking_types'] ?? 'not set') . '</p>';
                    echo '<p><strong>condo_data ownership_type:</strong> ' . ($condo_data['ownership_type'] ?? 'not set') . '</p>';
                }
                
                // Check database directly
                try {
                    $debug_stmt = $pdo->prepare("SELECT condo_data FROM post WHERE post_id = ?");
                    $debug_stmt->execute([$draft_id]);
                    $debug_result = $debug_stmt->fetch(PDO::FETCH_ASSOC);
                    echo '<hr><h4>🔍 Direct Database Check (post_id: ' . $draft_id . ')</h4>';
                    if ($debug_result) {
                        $raw_condo = $debug_result['condo_data'];
                        echo '<p><strong>condo_data from DB (raw):</strong> ' . gettype($raw_condo) . '</p>';
                        if ($raw_condo === null) {
                            echo '<p style="color: red;">❌ condo_data is NULL in database!</p>';
                        } else {
                            echo '<p style="color: green;">✅ condo_data exists in database</p>';
                            echo '<p><strong>Raw value (first 500 chars):</strong><br><code>' . htmlspecialchars(substr($raw_condo, 0, 500)) . '</code></p>';
                            $parsed = json_decode($raw_condo, true);
                            if ($parsed) {
                                echo '<p><strong>Parsed keys:</strong> ' . implode(', ', array_keys($parsed)) . '</p>';
                                echo '<p><strong>Parking types in DB:</strong> ' . json_encode($parsed['parking_types'] ?? 'not set') . '</p>';
                                echo '<p><strong>Ownership type in DB:</strong> ' . ($parsed['ownership_type'] ?? 'not set') . '</p>';
                            }
                        }
                    } else {
                        echo '<p style="color: red;">❌ Post not found in database!</p>';
                    }
                } catch (Exception $e) {
                    echo '<p style="color: red;">Error querying database: ' . htmlspecialchars($e->getMessage()) . '</p>';
                }
                echo '</div>';
            }
                            
                            if ($townhouse_has_parking_data):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Parking</h5>
                            
                            <?php 
                            // Check if this is Fee Simple parking (driveway, garage, carport, street, rv_boat_pad)
                            // or Condo parking (titled, assigned, leased, underground, surface, street, visitor)
                            $is_fee_simple_parking = false;
                            $is_condo_parking = false;
                            
                            $fee_simple_parking_types = ['driveway', 'garage', 'carport', 'street', 'rv_boat_pad'];
                            $condo_parking_types_list = ['titled', 'assigned', 'leased', 'underground', 'surface', 'visitor'];
                            
                            foreach ($townhouse_parking_types as $type) {
                                if (in_array($type, $fee_simple_parking_types)) {
                                    $is_fee_simple_parking = true;
                                }
                                if (in_array($type, $condo_parking_types_list)) {
                                    $is_condo_parking = true;
                                }
                            }
                            
                            // Log for debugging
                            error_log("Preview: townhouse_parking_types = " . json_encode($townhouse_parking_types));
                            error_log("Preview: is_fee_simple_parking = " . ($is_fee_simple_parking ? 'true' : 'false'));
                            error_log("Preview: is_condo_parking = " . ($is_condo_parking ? 'true' : 'false'));
                            
                            // Display Condo Parking (for Bare Land Condo / Conventional Condo)
                            if ($is_condo_parking):
                            ?>
                            <div class="info-grid">
                                <?php
                                $condo_parking_labels = [
                                    'titled' => 'Titled Parking Stall',
                                    'assigned' => 'Assigned Parking',
                                    'leased' => 'Leased Parking',
                                    'underground' => 'Underground Parkade',
                                    'surface' => 'Surface Stall',
                                    'street' => 'Street Parking',
                                    'visitor' => 'Visitor Parking Only'
                                ];
                                
                                // Remove duplicates to prevent showing same parking type multiple times
                                $unique_parking_types = array_unique($townhouse_parking_types);
                                $processed_types = []; // Track which types we've already processed
                                
                                foreach ($unique_parking_types as $parking_type):
                                    // Skip if we've already processed this type
                                    if (in_array($parking_type, $processed_types)) {
                                        continue;
                                    }
                                    
                                    if (isset($condo_parking_labels[$parking_type])):
                                        $processed_types[] = $parking_type; // Mark as processed
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Parking Type</span>
                                    <span class="info-value"><?= htmlspecialchars($condo_parking_labels[$parking_type]) ?></span>
                                </div>
                                <?php
                                    endif;
                                    
                                    // Show additional details based on parking type (only once per type)
                                    if ($parking_type === 'titled' && !empty($condo_data['parking_title_number']) && !in_array('titled_details', $processed_types)):
                                        $processed_types[] = 'titled_details'; // Mark details as shown
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Title Number / Stall ID</span>
                                    <span class="info-value"><?= htmlspecialchars($condo_data['parking_title_number']) ?></span>
                                </div>
                                <?php
                                    endif;
                                    
                                    // Show parking title document if uploaded (only once)
                                    if ($parking_type === 'titled' && isset($docs_by_type['condo_parking_title']) && !empty($docs_by_type['condo_parking_title']) && !in_array('titled_doc', $processed_types)):
                                        $processed_types[] = 'titled_doc'; // Mark document as shown
                                ?>
                                <div class="info-item" style="grid-column: 1 / -1;">
                                    <span class="info-label">Parking Title Document</span>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 4px;">
                                        <?php foreach ($docs_by_type['condo_parking_title'] as $doc): ?>
                                            <?php if (!empty($doc['file_path'])): ?>
                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                                View <?= htmlspecialchars($doc['original_filename'] ?? 'Document') ?>
                                            </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php
                                    endif;
                                    
                                    if ($parking_type === 'leased' && !empty($condo_data['parking_lease_monthly']) && !in_array('leased_details', $processed_types)):
                                        $processed_types[] = 'leased_details';
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Monthly Lease Fee</span>
                                    <span class="info-value">$<?= number_format((float)$condo_data['parking_lease_monthly'], 2) ?>/month</span>
                                </div>
                                <?php
                                    endif;
                                    
                                    // Show parking lease document if uploaded (only once)
                                    if ($parking_type === 'leased' && isset($docs_by_type['condo_parking_lease']) && !empty($docs_by_type['condo_parking_lease']) && !in_array('leased_doc', $processed_types)):
                                        $processed_types[] = 'leased_doc';
                                ?>
                                <div class="info-item" style="grid-column: 1 / -1;">
                                    <span class="info-label">Lease Agreement Document</span>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 4px;">
                                        <?php foreach ($docs_by_type['condo_parking_lease'] as $doc): ?>
                                            <?php if (!empty($doc['file_path'])): ?>
                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                                View <?= htmlspecialchars($doc['original_filename'] ?? 'Document') ?>
                                            </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php
                                    endif;
                                    
                                    if ($parking_type === 'assigned' && !empty($condo_data['parking_assigned_stall']) && !in_array('assigned_details', $processed_types)):
                                        $processed_types[] = 'assigned_details';
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Assigned Stall #</span>
                                    <span class="info-value"><?= htmlspecialchars($condo_data['parking_assigned_stall']) ?></span>
                                </div>
                                <?php
                                    endif;
                                    
                                    if ($parking_type === 'underground' && !empty($condo_data['parking_underground_level']) && !in_array('underground_details', $processed_types)):
                                        $processed_types[] = 'underground_details';
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Level/Floor #</span>
                                    <span class="info-value"><?= htmlspecialchars($condo_data['parking_underground_level']) ?></span>
                                </div>
                                <?php
                                    endif;
                                endforeach;
                                ?>
                            </div>
                            <?php 
                            // Display Fee Simple Parking (for Fee Simple ownership)
                            elseif ($is_fee_simple_parking):
                            ?>
                            
                            <?php if ($townhouse_parking_types_count > 1): ?>
                                <!-- Multiple parking types - show each type with details vertically -->
                                <?php
                                $parkingLabels = [
                                    'driveway' => 'Driveway',
                                    'garage' => 'Garage',
                                    'carport' => 'Carport',
                                    'street' => 'Street Parking (Permit)',
                                    'rv_boat_pad' => 'RV/Boat Pad',
                                    'none' => 'None'
                                ];
                                
                                foreach ($townhouse_parking_types as $type):
                                    if ($type === 'none') continue;
                                    $typeLabel = $parkingLabels[$type] ?? ucfirst(str_replace('_', ' ', $type));
                                ?>
                                <div style="margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;"><?= htmlspecialchars($typeLabel) ?> Details</h6>
                                    <div class="info-grid">
                                        <?php if ($type === 'driveway'): ?>
                                            <!-- Driveway Stalls (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Stalls</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_driveway_stalls) ? htmlspecialchars($townhouse_driveway_stalls) . ' stall' . ($townhouse_driveway_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Driveway Surface (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Surface</span>
                                                <span class="info-value">
                                                    <?php
                                                    if (!empty($townhouse_driveway_surface)) {
                                                        $surfaceLabels = [
                                                            'asphalt' => 'Asphalt',
                                                            'concrete' => 'Concrete',
                                                            'gravel' => 'Gravel',
                                                            'paver' => 'Paver'
                                                        ];
                                                        echo $surfaceLabels[$townhouse_driveway_surface] ?? ucfirst($townhouse_driveway_surface);
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Driveway Fits RV (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Fits RV</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_driveway_fits_rv) ? ucfirst($townhouse_driveway_fits_rv) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                        <?php elseif ($type === 'garage'): ?>
                                            <!-- Garage Spaces (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Spaces</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_garage_spaces) ? htmlspecialchars($townhouse_garage_spaces) . ' space' . ($townhouse_garage_spaces > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Garage Type (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Garage Type</span>
                                                <span class="info-value">
                                                    <?php
                                                    if (!empty($townhouse_garage_type)) {
                                                        $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                        echo $garageTypeLabels[$townhouse_garage_type] ?? ucfirst($townhouse_garage_type);
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Attached / Detached (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Attached / Detached</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_garage_attached) ? ucfirst($townhouse_garage_attached) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Heated (Optional) -->
                                            <?php if (!empty($townhouse_garage_heated)): ?>
                                            <div class="info-item">
                                                <span class="info-label">Heated</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Insulated (Optional) -->
                                            <?php if (!empty($townhouse_garage_insulated)): ?>
                                            <div class="info-item">
                                                <span class="info-label">Insulated</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- EV Charger (Optional) -->
                                            <?php if (!empty($townhouse_garage_ev_charger)): ?>
                                            <div class="info-item">
                                                <span class="info-label">EV Charger</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- 220V Outlet (Optional) -->
                                            <?php if (!empty($townhouse_garage_220v_outlet)): ?>
                                            <div class="info-item">
                                                <span class="info-label">220V Outlet</span>
                                                <span class="info-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Ceiling Height (Optional) -->
                                            <?php if (!empty($townhouse_garage_ceiling_height) && trim($townhouse_garage_ceiling_height) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Ceiling Height</span>
                                                <span class="info-value"><?= htmlspecialchars($townhouse_garage_ceiling_height) ?> ft</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Door Size (Optional) -->
                                            <?php if (!empty($townhouse_garage_door_size) && trim($townhouse_garage_door_size) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Door Size</span>
                                                <span class="info-value"><?= htmlspecialchars($townhouse_garage_door_size) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Garage Size (Optional) -->
                                            <?php if (!empty($townhouse_garage_size) && trim($townhouse_garage_size) !== ''): ?>
                                            <div class="info-item">
                                                <span class="info-label">Garage Size</span>
                                                <span class="info-value"><?= htmlspecialchars($townhouse_garage_size) ?> sqft</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                        <?php elseif ($type === 'carport'): ?>
                                            <!-- Carport Stalls (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Stalls</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_carport_stalls) ? htmlspecialchars($townhouse_carport_stalls) . ' stall' . ($townhouse_carport_stalls > 1 ? 's' : '') : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                        <?php elseif ($type === 'street'): ?>
                                            <!-- Street Parking Permit Required (Required) -->
                                            <div class="info-item">
                                                <span class="info-label">Permit Required</span>
                                                <span class="info-value">
                                                    <?= !empty($townhouse_street_permit_required) ? ucfirst($townhouse_street_permit_required) : 'N/A' ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Street Parking Notes (Optional) -->
                                            <?php if (!empty($townhouse_street_parking_notes)): ?>
                                            <div class="info-item">
                                                <span class="info-label">Notes</span>
                                                <span class="info-value"><?= htmlspecialchars($townhouse_street_parking_notes) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                        <?php elseif ($type === 'rv_boat_pad'): ?>
                                            <!-- RV/Boat Pad Size (Optional) -->
                                            <div class="info-item">
                                                <span class="info-label">Pad Size</span>
                                                <span class="info-value">
                                                    <?php
                                                    $pad_size_trimmed = trim($townhouse_rv_boat_pad_size ?? '');
                                                    $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                                    if (!empty($pad_size_trimmed) && !in_array(strtolower($pad_size_trimmed), $invalid_values)) {
                                                        echo htmlspecialchars($pad_size_trimmed) . ' ft';
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                                
                            <?php else: ?>
                                <!-- Single parking type or no types - show in grid format -->
                                <div class="info-grid">
                                    <?php if (!empty($townhouse_parking_types)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Parking Types</span>
                                        <span class="info-value">
                                            <?php
                                                $parkingLabels = [
                                                    'driveway' => 'Driveway',
                                                    'garage' => 'Garage',
                                                    'carport' => 'Carport',
                                                    'street' => 'Street Parking (Permit)',
                                                    'rv_boat_pad' => 'RV/Boat Pad',
                                                    'none' => 'None'
                                                ];
                                                $parkingList = [];
                                                foreach ($townhouse_parking_types as $type) {
                                                    if (isset($parkingLabels[$type])) {
                                                        $parkingList[] = $parkingLabels[$type];
                                                    } else {
                                                        $parkingList[] = ucfirst(str_replace('_', ' ', $type));
                                                    }
                                                }
                                                echo implode(', ', $parkingList);
                                                ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Stalls -->
                                    <?php if (!empty($townhouse_driveway_stalls)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Stalls</span>
                                        <span class="info-value">
                                            <?= htmlspecialchars($townhouse_driveway_stalls) . ' stall' . ($townhouse_driveway_stalls > 1 ? 's' : '') ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Surface -->
                                    <?php if (!empty($townhouse_driveway_surface)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Surface</span>
                                        <span class="info-value">
                                            <?php
                                                $surfaceLabels = [
                                                    'asphalt' => 'Asphalt',
                                                    'concrete' => 'Concrete',
                                                    'gravel' => 'Gravel',
                                                    'paver' => 'Paver'
                                                ];
                                                echo $surfaceLabels[$townhouse_driveway_surface] ?? ucfirst($townhouse_driveway_surface);
                                                ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Driveway Fits RV -->
                                    <?php if (!empty($townhouse_driveway_fits_rv)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Driveway Fits RV</span>
                                        <span class="info-value"><?= ucfirst($townhouse_driveway_fits_rv) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Garage Details -->
                                    <?php if (!empty($townhouse_garage_spaces)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Garage Spaces</span>
                                        <span class="info-value">
                                            <?php
                                                $garageDetails = [];
                                                $garageDetails[] = $townhouse_garage_spaces . ' space' . ($townhouse_garage_spaces > 1 ? 's' : '');
                                                if (!empty($townhouse_garage_type)) {
                                                    $garageTypeLabels = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple'];
                                                    $garageDetails[] = $garageTypeLabels[$townhouse_garage_type] ?? ucfirst($townhouse_garage_type);
                                                }
                                                if (!empty($townhouse_garage_attached)) {
                                                    $garageDetails[] = ucfirst($townhouse_garage_attached);
                                                }
                                                echo implode(', ', $garageDetails);
                                                ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Carport Stalls -->
                                    <?php if (!empty($townhouse_carport_stalls)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Carport Stalls</span>
                                        <span class="info-value">
                                            <?= $townhouse_carport_stalls . ' stall' . ($townhouse_carport_stalls > 1 ? 's' : '') ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Street Parking Details -->
                                    <?php if (!empty($townhouse_street_permit_required)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Street Parking</span>
                                        <span class="info-value">
                                            <?php
                                                echo 'Permit Required: ' . ucfirst($townhouse_street_permit_required);
                                                if (!empty($townhouse_street_parking_notes)) {
                                                    echo ' - ' . htmlspecialchars($townhouse_street_parking_notes);
                                                }
                                                ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- RV/Boat Pad Details -->
                                    <?php 
                                    $townhouse_pad_size_trimmed = trim($townhouse_rv_boat_pad_size ?? '');
                                    $invalid_values = ['n/a', 'na', 'null', 'none', ''];
                                    if (!empty($townhouse_pad_size_trimmed) && !in_array(strtolower($townhouse_pad_size_trimmed), $invalid_values)):
                                    ?>
                                    <div class="info-item">
                                        <span class="info-label">RV/Boat Pad</span>
                                        <span class="info-value"><?= htmlspecialchars($townhouse_pad_size_trimmed) ?> ft</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; // end fee simple parking display ?>
                            <?php endif; // end if ($is_condo_parking) / elseif ($is_fee_simple_parking) ?>
                        </div>
                        <?php 
                            endif; // if ($townhouse_has_parking_data)
                        } // if ($is_townhouse)
                        ?>
                        
                        <!-- Joint Owners Information -->
                        <?php
                        $ownership_type = $draft['ownership_type'] ?? '';
                        $joint_owners_data = $draft['joint_owners_data'] ?? '';
                        
                        if ($ownership_type === 'joint' && !empty($joint_owners_data)):
                            $joint_owners = json_decode($joint_owners_data, true);
                            if (is_array($joint_owners) && count($joint_owners) > 0):
                        ?>
                        <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Joint Owners Information</h5>
                            
                            <?php foreach ($joint_owners as $index => $owner): ?>
                            <div style="margin-bottom: 24px; padding: 20px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
                                <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">
                                    Joint Owner <?= $index + 1 ?>
                                </h6>
                                <div class="info-grid">
                                    <?php if (!empty($owner['first_name']) || !empty($owner['last_name']) || !empty($owner['middle_name'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Name</span>
                                        <span class="info-value">
                                            <?php
                                            $nameParts = [];
                                            if (!empty($owner['first_name'])) $nameParts[] = $owner['first_name'];
                                            if (!empty($owner['middle_name'])) $nameParts[] = $owner['middle_name'];
                                            if (!empty($owner['last_name'])) $nameParts[] = $owner['last_name'];
                                            echo htmlspecialchars(implode(' ', $nameParts));
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['email'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Email</span>
                                        <span class="info-value"><?= htmlspecialchars($owner['email']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['phone'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Phone</span>
                                        <span class="info-value"><?= htmlspecialchars($owner['phone']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Marital Status (always show) -->
                                    <div class="info-item">
                                        <span class="info-label">Marital Status</span>
                                        <span class="info-value">
                                            <?php
                                            $maritalLabels = [
                                                'single' => 'Single',
                                                'married' => 'Married/AIP',
                                                'divorced' => 'Divorced'
                                            ];
                                            $ownerMaritalStatus = $owner['marital_status'] ?? 'single';
                                            echo $maritalLabels[$ownerMaritalStatus] ?? ucfirst($ownerMaritalStatus);
                                            ?>
                                        </span>
                                    </div>
                                    
                                    <?php if (($owner['marital_status'] ?? '') === 'married' && (!empty($owner['spouse_first_name']) || !empty($owner['spouse_last_name']) || !empty($owner['spouse_middle_name']))): ?>
                                    <div class="info-item">
                                        <span class="info-label">Spouse Name</span>
                                        <span class="info-value">
                                            <?php
                                            $spouseNameParts = [];
                                            if (!empty($owner['spouse_first_name'])) $spouseNameParts[] = $owner['spouse_first_name'];
                                            if (!empty($owner['spouse_middle_name'])) $spouseNameParts[] = $owner['spouse_middle_name'];
                                            if (!empty($owner['spouse_last_name'])) $spouseNameParts[] = $owner['spouse_last_name'];
                                            echo htmlspecialchars(implode(' ', $spouseNameParts));
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['spouse_email'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Spouse Email</span>
                                        <span class="info-value"><?= htmlspecialchars($owner['spouse_email']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['spouse_phone'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Spouse Phone</span>
                                        <span class="info-value"><?= htmlspecialchars($owner['spouse_phone']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['spouse_timezone'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Spouse Time Zone</span>
                                        <span class="info-value">
                                            <?php
                                            $timezoneLabels = [
                                                'America/Edmonton' => 'Mountain Time (MT)',
                                                'America/Vancouver' => 'Pacific Time (PT)',
                                                'America/Winnipeg' => 'Central Time (CT)',
                                                'America/Toronto' => 'Eastern Time (ET)'
                                            ];
                                            echo $timezoneLabels[$owner['spouse_timezone']] ?? $owner['spouse_timezone'];
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($owner['spouse_availability'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Spouse Preferred Availability</span>
                                        <span class="info-value">
                                            <?php
                                            $availabilityLabels = [
                                                'morning' => 'Morning (9 AM - 12 PM)',
                                                'afternoon' => 'Afternoon (12 PM - 5 PM)',
                                                'evening' => 'Evening (5 PM - 8 PM)',
                                                'flexible' => 'Flexible (Any time)'
                                            ];
                                            echo $availabilityLabels[$owner['spouse_availability']] ?? ucfirst($owner['spouse_availability']);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php
                            endif;
                        endif;
                        ?>
                            
                            <!-- Manufactured / Mobile Home Details -->
                            <?php if ($is_manufactured_mobile): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Manufactured / Mobile Home Details</h5>
                                <?php 
                                // Check if we have manufactured_home_data structure
                                $has_manufactured_data = ($manufactured_home_data && is_array($manufactured_home_data) && count($manufactured_home_data) > 0);
                                
                                // Check if we have at least one non-empty field (excluding metadata like last_saved)
                                $has_any_data = false;
                                $data_fields_to_check = ['make_model_year', 'serial_vin', 'width', 'length', 'height', 'ownership_type', 
                                                         'legal_description', 'park_name', 'lot_number', 'pad_rent', 'services', 'park_services',
                                                         'tiedown_status', 'park_tiedown_status', 'inclusions', 'park_inclusions', 
                                                         'inclusions_other', 'park_inclusions_other'];
                                
                                if ($has_manufactured_data) {
                                    foreach ($data_fields_to_check as $field) {
                                        if (isset($manufactured_home_data[$field])) {
                                            $value = $manufactured_home_data[$field];
                                        if (is_array($value)) {
                                            if (!empty($value)) {
                                                $has_any_data = true;
                                                break;
                                            }
                                        } else if (!empty($value) && trim($value) !== '') {
                                            $has_any_data = true;
                                            break;
                                        }
                                        }
                                    }
                                }
                                
                                // Debug logging
                                if ($is_manufactured_mobile) {
                                    error_log("Preview Debug - is_manufactured_mobile: true, has_manufactured_data: " . ($has_manufactured_data ? 'true' : 'false') . ", has_any_data: " . ($has_any_data ? 'true' : 'false'));
                                    if ($has_manufactured_data) {
                                        error_log("Preview Debug - manufactured_home_data keys: " . implode(', ', array_keys($manufactured_home_data)));
                                    }
                                }
                                ?>
                                <?php if ($has_manufactured_data && $has_any_data): ?>
                                <div class="info-grid">
                                    <?php if (!empty($manufactured_home_data['make_model_year'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Make / Model / Year</span>
                                        <span class="info-value"><?= htmlspecialchars($manufactured_home_data['make_model_year']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($manufactured_home_data['serial_vin'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Serial / VIN</span>
                                        <span class="info-value"><?= htmlspecialchars($manufactured_home_data['serial_vin']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($manufactured_home_data['width']) || !empty($manufactured_home_data['length']) || !empty($manufactured_home_data['height'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Dimensions</span>
                                        <span class="info-value">
                                            <?php
                                            $dims = [];
                                            if (!empty($manufactured_home_data['width'])) $dims[] = 'W: ' . htmlspecialchars($manufactured_home_data['width']) . 'ft';
                                            if (!empty($manufactured_home_data['length'])) $dims[] = 'L: ' . htmlspecialchars($manufactured_home_data['length']) . 'ft';
                                            if (!empty($manufactured_home_data['height'])) $dims[] = 'H: ' . htmlspecialchars($manufactured_home_data['height']) . 'ft';
                                            echo implode(' × ', $dims);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Ownership Type -->
                                <?php if (!empty($manufactured_home_data['ownership_type'])): ?>
                                <div class="info-section" style="margin-top: 16px;">
                                    <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Ownership Type</h5>
                                    <?php if ($manufactured_home_data['ownership_type'] === 'fee_simple'): ?>
                                        <div class="info-item">
                                            <span class="info-label">Type</span>
                                            <span class="info-value">Home + Land (Fee Simple)</span>
                                            </div>
                                            
                                            <!-- Services -->
                                            <?php if (!empty($manufactured_home_data['services']) && is_array($manufactured_home_data['services'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Services</span>
                                            <span class="info-value">
                                                        <?php
                                                        $serviceLabels = [
                                                            'water' => 'Water',
                                                            'sewer' => 'Sewer',
                                                            'electricity' => 'Electricity',
                                                            'gas' => 'Gas',
                                                            'internet' => 'Internet'
                                                        ];
                                                $servicesList = array_map(function($service) use ($serviceLabels) {
                                                    return $serviceLabels[$service] ?? ucfirst(str_replace('_', ' ', $service));
                                                }, $manufactured_home_data['services']);
                                                echo implode(', ', $servicesList);
                                                ?>
                                                            </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Tie-down Status -->
                                            <?php if (!empty($manufactured_home_data['tiedown_status'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Tie-down / Permits / Compliance</span>
                                            <span class="info-value">
                                                        <?php
                                                        $tiedownLabels = [
                                                            'provided' => 'Provided',
                                                            'not_provided' => 'Not Provided',
                                                            'to_be_provided' => 'To be Provided Before Closing'
                                                        ];
                                                        echo htmlspecialchars($tiedownLabels[$manufactured_home_data['tiedown_status']] ?? ucfirst($manufactured_home_data['tiedown_status']));
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Inclusions -->
                                            <?php if (!empty($manufactured_home_data['inclusions']) && is_array($manufactured_home_data['inclusions'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Inclusions</span>
                                            <span class="info-value">
                                                        <?php
                                                        $inclusionLabels = [
                                                            'skirting' => 'Skirting',
                                                            'deck' => 'Deck',
                                                            'shed' => 'Shed',
                                                            'appliances' => 'Appliances'
                                                        ];
                                                $inclusionsList = [];
                                                        foreach ($manufactured_home_data['inclusions'] as $inclusion):
                                                    $inclusionsList[] = $inclusionLabels[$inclusion] ?? ucfirst(str_replace('_', ' ', $inclusion));
                                                endforeach;
                                                if (!empty($manufactured_home_data['inclusions_other'])) {
                                                    $inclusionsList[] = htmlspecialchars($manufactured_home_data['inclusions_other']);
                                                }
                                                echo implode(', ', $inclusionsList);
                                                ?>
                                                            </span>
                                                </div>
                                            <?php endif; ?>
                                    <?php elseif ($manufactured_home_data['ownership_type'] === 'park_lease'): ?>
                                        <div class="info-item">
                                            <span class="info-label">Type</span>
                                            <span class="info-value">Home Only on Park/Pad Lease</span>
                                        </div>
                                                <?php if (!empty($manufactured_home_data['park_name'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">Park Name</span>
                                                    <span class="info-value"><?= htmlspecialchars($manufactured_home_data['park_name']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($manufactured_home_data['lot_number'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">Lot #</span>
                                                    <span class="info-value"><?= htmlspecialchars($manufactured_home_data['lot_number']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($manufactured_home_data['pad_rent'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">Pad Rent</span>
                                                    <span class="info-value">CA$<?= number_format($manufactured_home_data['pad_rent'], 2) ?>/month</span>
                                                </div>
                                                <?php endif; ?>
                                            
                                            <!-- Park Services -->
                                            <?php if (!empty($manufactured_home_data['park_services']) && is_array($manufactured_home_data['park_services'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Services</span>
                                            <span class="info-value">
                                                        <?php
                                                        $serviceLabels = [
                                                            'water' => 'Water',
                                                            'sewer' => 'Sewer',
                                                            'electricity' => 'Electricity',
                                                            'gas' => 'Gas',
                                                            'internet' => 'Internet'
                                                        ];
                                                $servicesList = array_map(function($service) use ($serviceLabels) {
                                                    return $serviceLabels[$service] ?? ucfirst(str_replace('_', ' ', $service));
                                                }, $manufactured_home_data['park_services']);
                                                echo implode(', ', $servicesList);
                                                ?>
                                                            </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Park Tie-down Status -->
                                            <?php if (!empty($manufactured_home_data['park_tiedown_status'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Tie-down / Permits / Compliance</span>
                                            <span class="info-value">
                                                        <?php
                                                        $tiedownLabels = [
                                                            'provided' => 'Provided',
                                                            'not_provided' => 'Not Provided',
                                                            'to_be_provided' => 'To be Provided Before Closing'
                                                        ];
                                                        echo htmlspecialchars($tiedownLabels[$manufactured_home_data['park_tiedown_status']] ?? ucfirst($manufactured_home_data['park_tiedown_status']));
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Park Inclusions -->
                                            <?php if (!empty($manufactured_home_data['park_inclusions']) && is_array($manufactured_home_data['park_inclusions'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Inclusions</span>
                                            <span class="info-value">
                                                        <?php
                                                        $inclusionLabels = [
                                                            'skirting' => 'Skirting',
                                                            'deck' => 'Deck',
                                                            'shed' => 'Shed',
                                                            'appliances' => 'Appliances'
                                                        ];
                                                $inclusionsList = [];
                                                        foreach ($manufactured_home_data['park_inclusions'] as $inclusion):
                                                    $inclusionsList[] = $inclusionLabels[$inclusion] ?? ucfirst(str_replace('_', ' ', $inclusion));
                                                endforeach;
                                                if (!empty($manufactured_home_data['park_inclusions_other'])) {
                                                    $inclusionsList[] = htmlspecialchars($manufactured_home_data['park_inclusions_other']);
                                                }
                                                echo implode(', ', $inclusionsList);
                                                ?>
                                                            </span>
                                                </div>
                                            <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php elseif ($has_manufactured_data && !$has_any_data): ?>
                                <div style="padding: 16px; background: #f0f9ff; border: 1px solid #93c5fd; border-radius: 8px;">
                                    <p style="color: #1e3a8a; font-size: 14px; margin: 0; font-weight: 500;">
                                        ℹ️ Manufactured / Mobile Home information has been saved, but no details are currently displayed.
                                    </p>
                                    <p style="color: #1e3a8a; font-size: 13px; margin: 8px 0 0 0;">
                                        Please go back to Step 1 to add specific details about your manufactured / mobile home.
                                    </p>
                                </div>
                                <?php else: ?>
                                <div style="padding: 16px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 8px;">
                                    <p style="color: #92400e; font-size: 14px; margin: 0; font-weight: 500;">
                                        ⚠️ No manufactured / mobile home details found.
                                    </p>
                                    <p style="color: #92400e; font-size: 13px; margin: 8px 0 0 0;">
                                        Please go back to Step 1 and enter the manufactured / mobile home information.
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Semi-Detached / Duplex Details -->
                            <?php if ($is_semi_detached && $semi_detached_data): ?>
                            
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Party Wall / Shared Services</h5>
                                <?php 
                                $shared_arrangements = $semi_detached_data['shared_arrangements'] ?? [];
                                $shared_other = $semi_detached_data['shared_other'] ?? '';
                                
                                $shared_labels = [
                                    'party_wall' => 'Party wall agreement registered on title',
                                    'shared_driveway' => 'Shared driveway',
                                    'shared_water_sewer' => 'Shared water/sewer line',
                                    'shared_fence' => 'Shared fence or retaining wall'
                                ];
                                
                                if (!empty($shared_arrangements) || !empty($shared_other)):
                                ?>
                                <div class="info-grid">
                                    <?php foreach ($shared_arrangements as $arrangement): ?>
                                        <?php if (isset($shared_labels[$arrangement])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Shared Arrangement</span>
                                            <span class="info-value"><?= htmlspecialchars($shared_labels[$arrangement]) ?></span>
                                </div>
                                <?php else: ?>
                                        <div class="info-item">
                                            <span class="info-label">Shared Arrangement</span>
                                            <span class="info-value"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $arrangement))) ?></span>
                                </div>
                                <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if (!empty($shared_other)): ?>
                                    <div class="info-item">
                                        <span class="info-label">Other Shared Arrangement</span>
                                        <span class="info-value"><?= htmlspecialchars($shared_other) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php else: ?>
                                <p style="color: #6b7280; font-size: 14px; margin: 0;">No shared arrangements specified.</p>
                                <?php endif; ?>
                            </div>
                            
                            <?php endif; ?>
                            
                            <!-- Condo / Apartment Details -->
                            <?php 
                            // Debug logging
                            if ($is_condo_preview) {
                                error_log("Preview Debug - is_condo_preview: true, condo_data exists: " . ($condo_data ? 'true' : 'false'));
                                if ($condo_data) {
                                    error_log("Preview Debug - condo_data keys: " . implode(', ', array_keys($condo_data)));
                                    error_log("Preview Debug - condo_data content: " . json_encode($condo_data));
                                } else {
                                    error_log("Preview Debug - condo_data is null or empty");
                                    error_log("Preview Debug - draft['condo_data']: " . (isset($draft['condo_data']) ? 'exists (' . gettype($draft['condo_data']) . ')' : 'not set'));
                                    if (isset($draft['condo_data'])) {
                                        error_log("Preview Debug - draft['condo_data'] value: " . substr(json_encode($draft['condo_data']), 0, 500));
                                    }
                                }
                            }
                            ?>
                            <?php if ($is_condo_preview): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;"> Condo / Apartment Details</h5>
                                <?php 
                                // Check if condo_data exists and has at least one non-empty value
                                $has_condo_data = false;
                                if ($condo_data && is_array($condo_data)) {
                                    // Check if at least one field has a value
                                    foreach ($condo_data as $key => $value) {
                                        if (is_array($value)) {
                                            if (!empty($value)) {
                                                $has_condo_data = true;
                                                break;
                                            }
                                        } else if (!empty($value) && trim($value) !== '') {
                                            $has_condo_data = true;
                                            break;
                                        }
                                    }
                                }
                                ?>
                                <?php if ($has_condo_data): ?>
                                <div class="info-grid">
                                    <?php if (!empty($condo_data['plan_number'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Condominium Plan Number</span>
                                        <span class="info-value"><?= htmlspecialchars($condo_data['plan_number']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($condo_data['unit_number'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Unit Number</span>
                                        <span class="info-value"><?= htmlspecialchars($condo_data['unit_number']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($condo_data['monthly_fee'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Monthly Condo Fee</span>
                                        <span class="info-value">$<?= number_format((float)$condo_data['monthly_fee'], 2) ?>/month</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($condo_data['parking_fee'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Parking Fee</span>
                                        <span class="info-value">$<?= number_format((float)$condo_data['parking_fee'], 2) ?>/month</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($condo_data['management_company'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Management Company</span>
                                        <span class="info-value"><?= htmlspecialchars($condo_data['management_company']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($condo_data['special_assessments'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Special Assessments</span>
                                        <span class="info-value">
                                            <?php if ($condo_data['special_assessments'] === 'yes' && !empty($condo_data['assessments_description'])): ?>
                                                <?= nl2br(htmlspecialchars($condo_data['assessments_description'])) ?>
                                            <?php else: ?>
                                                None
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Condo Parking Details -->
                                <?php
                                if ($condo_data):
                                    $parking_types = $condo_data['parking_types'] ?? [];
                                    if (!empty($parking_types) && is_array($parking_types)):
                                ?>
                                <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                    <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Parking</h5>
                                    <div class="info-grid">
                                        <?php
                                        $parking_labels = [
                                            'titled' => 'Titled Parking Stall',
                                            'assigned' => 'Assigned Parking',
                                            'leased' => 'Leased Parking',
                                            'underground' => 'Underground Parkade',
                                            'surface' => 'Surface Stall',
                                            'street' => 'Street Parking',
                                            'none' => 'No Parking',
                                            'visitor' => 'Visitor Parking Only'
                                        ];
                                        
                                        foreach ($parking_types as $parking_type):
                                            if (isset($parking_labels[$parking_type])):
                                        ?>
                                        <div class="info-item">
                                            <span class="info-label">Parking Type</span>
                                            <span class="info-value"><?= htmlspecialchars($parking_labels[$parking_type]) ?></span>
                                        </div>
                                        <?php
                                            endif;
                                            
                                            // Show additional details based on parking type
                                            if ($parking_type === 'titled' && !empty($condo_data['parking_title_number'])):
                                        ?>
                                        <div class="info-item">
                                            <span class="info-label">Title Number / Stall ID</span>
                                            <span class="info-value"><?= htmlspecialchars($condo_data['parking_title_number']) ?></span>
                                        </div>
                                        <?php
                                            endif;
                                            
                                            if ($parking_type === 'leased' && !empty($condo_data['parking_lease_monthly'])):
                                        ?>
                                        <div class="info-item">
                                            <span class="info-label">Monthly Lease Fee</span>
                                            <span class="info-value">$<?= number_format((float)$condo_data['parking_lease_monthly'], 2) ?>/month</span>
                                        </div>
                                        <?php
                                            endif;
                                            
                                            if ($parking_type === 'assigned' && !empty($condo_data['parking_assigned_stall'])):
                                        ?>
                                        <div class="info-item">
                                            <span class="info-label">Assigned Stall #</span>
                                            <span class="info-value"><?= htmlspecialchars($condo_data['parking_assigned_stall']) ?></span>
                                        </div>
                                        <?php
                                            endif;
                                            
                                            if ($parking_type === 'underground' && !empty($condo_data['parking_underground_level'])):
                                        ?>
                                        <div class="info-item">
                                            <span class="info-label">Level/Floor #</span>
                                            <span class="info-value"><?= htmlspecialchars($condo_data['parking_underground_level']) ?></span>
                                        </div>
                                        <?php
                                            endif;
                                        endforeach;
                                        ?>
                                    </div>
                                </div>
                                <?php 
                                    endif;
                                endif;
                                ?>
                                <?php else: ?>
                                <div style="padding: 16px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 8px;">
                                    <p style="color: #92400e; font-size: 14px; margin: 0; font-weight: 500;">
                                        ⚠️ No condo details found.
                                    </p>
                                    <p style="color: #92400e; font-size: 13px; margin: 8px 0 0 0;">
                                        Please go back to Step 1 to add condo information.
                                    </p>
                                    <?php if ($is_condo_preview): ?>
                                    <p style="color: #92400e; font-size: 12px; margin: 8px 0 0 0; font-style: italic;">
                                        Debug: Property type is "<?= htmlspecialchars($draft['property_type'] ?? 'not set') ?>". 
                                        Condo data column exists: <?= isset($condoDataColumnExists) && $condoDataColumnExists ? 'Yes' : 'No' ?>. 
                                        Condo data value: <?= isset($draft['condo_data']) ? (is_string($draft['condo_data']) ? 'String (' . strlen($draft['condo_data']) . ' chars)' : gettype($draft['condo_data'])) : 'Not set' ?>.
                                    </p>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Modular / Container Home Details -->
                            <?php if ($is_modular_container): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Modular / Container Home Details</h5>
                                <?php 
                                // Check if modular_container_data exists and has at least one non-empty value
                                $has_modular_data = false;
                                if ($modular_container_data && is_array($modular_container_data)) {
                                    // Check if at least one field has a value
                                    foreach ($modular_container_data as $key => $value) {
                                        if (is_array($value)) {
                                            if (!empty($value)) {
                                                $has_modular_data = true;
                                                break;
                                            }
                                        } else if (!empty($value) && trim($value) !== '') {
                                            $has_modular_data = true;
                                            break;
                                        }
                                    }
                                }
                                ?>
                                <?php if ($has_modular_data): ?>
                                <div class="info-grid">
                                    <?php if (!empty($modular_container_data['year_built'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Year Built</span>
                                        <span class="info-value"><?= htmlspecialchars($modular_container_data['year_built']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['make_model'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Make / Model</span>
                                        <span class="info-value"><?= htmlspecialchars($modular_container_data['make_model']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['width']) || !empty($modular_container_data['length'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Dimensions</span>
                                        <span class="info-value">
                                            <?php 
                                            $dims = [];
                                            if (!empty($modular_container_data['width'])) $dims[] = htmlspecialchars($modular_container_data['width']) . ' ft (W)';
                                            if (!empty($modular_container_data['length'])) $dims[] = htmlspecialchars($modular_container_data['length']) . ' ft (L)';
                                            if (!empty($modular_container_data['height'])) $dims[] = htmlspecialchars($modular_container_data['height']) . ' ft (H)';
                                            echo implode(' × ', $dims);
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['legal_description'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Legal Description</span>
                                        <span class="info-value"><?= htmlspecialchars($modular_container_data['legal_description']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['foundation_type'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Foundation Type</span>
                                        <span class="info-value"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $modular_container_data['foundation_type']))) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['permit_provided']) || !empty($modular_container_data['permit_to_be_provided'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Permit / Compliance</span>
                                        <span class="info-value">
                                            <?php 
                                            if (!empty($modular_container_data['permit_provided'])) {
                                                echo 'Provided';
                                            } else if (!empty($modular_container_data['permit_to_be_provided'])) {
                                                echo 'To be provided';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($modular_container_data['services']) && is_array($modular_container_data['services'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Services</span>
                                        <span class="info-value"><?= htmlspecialchars(implode(', ', array_map(function($s) { return ucfirst(str_replace('_', ' ', $s)); }, $modular_container_data['services']))) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php else: ?>
                                <div style="padding: 16px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 8px;">
                                    <p style="color: #92400e; font-size: 14px; margin: 0; font-weight: 500;">
                                        ⚠️ No modular / container home details found.
                                    </p>
                                    <p style="color: #92400e; font-size: 13px; margin: 8px 0 0 0;">
                                        Please go back to Step 1 to add modular / container home information.
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Condo Heating Information -->
                            <?php if ($is_condo_preview && !empty($heating_features)): ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Heating</h5>
                                <div class="info-item">
                                    <span class="info-label">Heating Type</span>
                                    <span class="info-value"><?= implode(', ', array_map(function($f) { return ucfirst(str_replace('_', ' ', $f)); }, $heating_features)) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Step 1 Uploaded Files -->
                            <?php
                            // Collect Step 1 uploaded files
                            $step1_docs = [];
                            
                            if ($is_manufactured_mobile) {
                                // Manufactured/Mobile Home files from Step 1
                                if (isset($docs_by_type['rpr_title_insurance']) && !empty($docs_by_type['rpr_title_insurance'])) {
                                    $step1_docs['RPR'] = $docs_by_type['rpr_title_insurance'];
                                }
                                if (isset($docs_by_type['city_compliance']) && !empty($docs_by_type['city_compliance'])) {
                                    $step1_docs['Municipal Compliance'] = $docs_by_type['city_compliance'];
                                }
                                if (isset($docs_by_type['land_title']) && !empty($docs_by_type['land_title'])) {
                                    $step1_docs['Land Title'] = $docs_by_type['land_title'];
                                }
                                if (isset($docs_by_type['dower_consent']) && !empty($docs_by_type['dower_consent'])) {
                                    $step1_docs['Dower Consent'] = $docs_by_type['dower_consent'];
                                }
                            } elseif ($is_condo) {
                                // Condo parking files from Step 1
                                if (isset($docs_by_type['condo_parking_title']) && !empty($docs_by_type['condo_parking_title'])) {
                                    $step1_docs['Parking Title'] = $docs_by_type['condo_parking_title'];
                                }
                                if (isset($docs_by_type['condo_parking_lease']) && !empty($docs_by_type['condo_parking_lease'])) {
                                    $step1_docs['Parking Lease Agreement'] = $docs_by_type['condo_parking_lease'];
                                }
                            }
                            
                            if (!empty($step1_docs)):
                            ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Uploaded Files</h5>
                                <div class="documents-list">
                                    <?php foreach ($step1_docs as $doc_label => $docs): ?>
                                    <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                        <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                            <span class="document-label"><?= htmlspecialchars($doc_label) ?>:</span>
                                            <span class="document-status">
                                                <?php 
                                                $doc_count = count($docs);
                                                echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                ?>
                                            </span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                        </div>
                                        <div style="display: flex; gap: 8px;">
                                            <?php foreach ($docs as $doc): ?>
                                                <?php if (!empty($doc['file_path'])): ?>
                                                <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                    View
                                                </a>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                    </div>
                </div>
                
                <!-- Renovations / Upgrades Section -->
                <?php if (!empty($renovations_data)): ?>
                <div class="preview-card" style="margin-top: 24px;">
                    <div class="preview-section">
                        <div class="info-section">
                            <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Renovations / Upgrades</h5>
                            <div style="display: flex; flex-direction: column; gap: 20px;">
                                
                                <!-- Kitchen Remodel -->
                                <?php if (!empty($renovations_data['kitchen_remodel'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Kitchen Remodel</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['kitchen_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['kitchen_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($renovations_data['kitchen_changes'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Major Changes</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['kitchen_changes']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['kitchen_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['kitchen_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Bathroom Remodel -->
                                <?php if (!empty($renovations_data['bathroom_remodel'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Bathroom Remodel</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['bathroom_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['bathroom_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['bathroom_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['bathroom_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Flooring Upgrade -->
                                <?php if (!empty($renovations_data['flooring_upgrade'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Flooring Upgrade</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['flooring_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['flooring_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($renovations_data['flooring_material'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Material</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['flooring_material']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['flooring_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['flooring_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Windows/Doors -->
                                <?php if (!empty($renovations_data['windows_doors'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Windows/Doors</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['windows_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Replacement Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['windows_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($renovations_data['windows_glass'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Glass Spec</span>
                                            <span class="info-value">
                                                <?php
                                                $glassLabels = [
                                                    'double' => 'Double Pane',
                                                    'triple' => 'Triple Pane'
                                                ];
                                                echo $glassLabels[$renovations_data['windows_glass']] ?? ucfirst($renovations_data['windows_glass']);
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['windows_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['windows_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Roof -->
                                <?php if (!empty($renovations_data['roof'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Roof</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['roof_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Replacement Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['roof_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['roof_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['roof_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Exterior Siding -->
                                <?php if (!empty($renovations_data['exterior_siding'])): ?>
                                <div style="padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin: 0 0 12px 0; color: #1f2937;">Exterior Siding</h6>
                                    <div class="info-grid">
                                        <?php if (!empty($renovations_data['siding_year'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Repair/Replacement Year</span>
                                            <span class="info-value"><?= htmlspecialchars($renovations_data['siding_year']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($renovations_data['siding_notes'])): ?>
                                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                        <div class="info-item">
                                            <span class="info-label">Notes for Buyers</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($renovations_data['siding_notes'])) ?></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- STEP 2: Photos, Title & Description -->
                <div class="preview-card">
                        <div class="preview-section">
                            <div class="section-header">
                                <h3 class="section-title">Step 2: Photos, Title & Description</h3>
                                <button type="button" class="btn-edit" onclick="window.location.href='/seller_panel/listing/step2.php?draft_id=<?= $draft_id ?>'">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                            Edit
                        </button>
                    </div>
                            <?php if (count($images) > 0): ?>
                            <div class="preview-images-grid">
                                <?php foreach (array_slice($images, 0, 6) as $img): ?>
                                    <div class="preview-image">
                                        <img src="/<?= htmlspecialchars($img['image_path']) ?>" alt="Property photo">
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($images) > 6): ?>
                                    <div class="preview-image more-images">
                                        <span>+<?= count($images) - 6 ?> more</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                            <p class="preview-empty">No photos uploaded</p>
                            <?php endif; ?>
                            
                        <?php if ($draft['headline']): ?>
                            <p class="preview-headline"><?= htmlspecialchars($draft['headline']) ?></p>
                        <?php endif; ?>
                        <h4 class="preview-title"><?= htmlspecialchars($draft['title']) ?></h4>
                        <p class="preview-description"><?= nl2br(htmlspecialchars($draft['description'])) ?></p>
                        
                        <?php if (!empty($highlights)): ?>
                            <div class="preview-highlights">
                                <h5>Highlights:</h5>
                                <ul>
                                    <?php 
                                    // Feature labels mapping (same as post.php)
                                    $feature_labels = [
                                        'pool' => 'Pool',
                                        'garage' => 'Garage',
                                        'fireplace' => 'Fireplace',
                                        'hardwood' => 'Hardwood Floors',
                                        'hardwood_floors' => 'Hardwood Floors',
                                        'granite' => 'Granite Countertops',
                                        'stainless' => 'Stainless Steel Appliances',
                                        'central_air' => 'Central Air',
                                        'walk_in_closet' => 'Walk-in Closet',
                                        'new_roof' => 'New Roof',
                                        'energy_efficient' => 'Energy Efficient',
                                        'balcony' => 'Balcony',
                                        'gym' => 'Gym',
                                        'concierge' => 'Concierge',
                                        'security' => 'Security System',
                                        'parking' => 'Parking',
                                        'elevator' => 'Elevator',
                                        'laundry' => 'Laundry',
                                        'dishwasher' => 'Dishwasher',
                                        'microwave' => 'Microwave',
                                        'refrigerator' => 'Refrigerator',
                                        'washer_dryer' => 'Washer/Dryer',
                                        'patio' => 'Patio',
                                        'yard' => 'Yard',
                                        'deck' => 'Deck',
                                        'basement' => 'Basement',
                                        'attic' => 'Attic',
                                        'storage' => 'Storage',
                                        'workshop' => 'Workshop',
                                        'greenhouse' => 'Greenhouse',
                                        'shed' => 'Shed',
                                        'barn' => 'Barn'
                                    ];
                                    
                                    foreach ($highlights as $highlight): 
                                        // Normalize highlight key (handle both array keys and values)
                                        $highlight_key = is_string($highlight) ? $highlight : (string)$highlight;
                                        
                                        // Always ensure underscore is removed and words are capitalized
                                        if (isset($feature_labels[$highlight_key])) {
                                            $display_name = $feature_labels[$highlight_key];
                                        } else {
                                            // Convert snake_case to Title Case
                                            $display_name = ucwords(str_replace('_', ' ', $highlight_key));
                                        }
                                        
                                        // Final safety check: remove any remaining underscores
                                        $display_name = str_replace('_', ' ', $display_name);
                                        $display_name = ucwords($display_name);
                                    ?>
                                        <li><?= htmlspecialchars($display_name) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        </div>
                    </div>

                    <!-- STEP 3: Price & Expenses -->
                    <div class="preview-card">
                        <div class="preview-section">
                            <div class="section-header">
                                <h3 class="section-title">Step 3: Price & Monthly Expenses</h3>
                                <button type="button" class="btn-edit" onclick="window.location.href='/seller_panel/listing/step3.php?draft_id=<?= $draft_id ?>'">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                            Edit
                        </button>
                    </div>
                            <div class="preview-price-box">
                        <p class="preview-price">CA$<?= number_format($draft['price'], 0) ?></p>
                        <?php if ($draft['ai_estimated_price']): ?>
                            <p class="ai-estimate-note">
                                AI Estimated Price: CA$<?= number_format($draft['ai_estimated_price'], 0) ?>
                            </p>
                        <?php endif; ?>
                            </div>
                            
                            <?php 
                            // Check both old and new column names for backward compatibility
                            $monthlyTaxes = $draft['monthly_taxes'] ?? $draft['property_tax'] ?? null;
                            $monthlyHoa = $draft['monthly_hoa'] ?? $draft['hoa_fee'] ?? null;
                            $monthlyUtilities = $draft['monthly_utilities'] ?? $draft['utilities'] ?? null;
                            $monthlyInsurance = $draft['monthly_insurance'] ?? $draft['insurance'] ?? null;
                            
                            if ($monthlyTaxes || $monthlyHoa || $monthlyUtilities || $monthlyInsurance): 
                            ?>
                            <div class="expenses-grid">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: var(--text-primary);">Monthly Expenses:</h5>
                                <div class="expense-list">
                                    <?php if ($monthlyTaxes): ?>
                                    <div class="expense-item">
                                        <span class="expense-label">Property Taxes</span>
                                        <span class="expense-value">CA$<?= number_format($monthlyTaxes, 2) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($monthlyHoa): ?>
                                    <div class="expense-item">
                                        <span class="expense-label">HOA/Condo Fees</span>
                                        <span class="expense-value">CA$<?= number_format($monthlyHoa, 2) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($monthlyUtilities): ?>
                                    <div class="expense-item">
                                        <span class="expense-label">Utilities</span>
                                        <span class="expense-value">CA$<?= number_format($monthlyUtilities, 2) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($monthlyInsurance): ?>
                                    <div class="expense-item">
                                        <span class="expense-label">Insurance</span>
                                        <span class="expense-value">CA$<?= number_format($monthlyInsurance, 2) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- STEP 4: Legal Documents & Required Information -->
                    <div class="preview-card">
                        <div class="preview-section">
                            <div class="section-header">
                                <h3 class="section-title">Step 4: Legal Documents & Required Information</h3>
                                <button type="button" class="btn-edit" onclick="window.location.href='/seller_panel/listing/step4.php?draft_id=<?= $draft_id ?>'">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                            Edit
                        </button>
                    </div>

                            <!-- Expected Closing Date -->
                            <?php if ($draft['expected_closing_date']): ?>
                            <div class="info-item">
                                <span class="info-label">Expected Closing Date</span>
                                <span class="info-value"><?= date('F j, Y', strtotime($draft['expected_closing_date'])) ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Builder Information -->
                            <?php if (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 1 && $seller_info): ?>
                            <div class="info-section">
                                <h5>Builder Information</h5>
                                <div class="info-grid">
                                    <?php if (!empty($seller_info['builder_legal_name'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Legal Name</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['builder_legal_name']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['gst_business_number'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">GST Business Number</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['gst_business_number']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['authorized_officer_name'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Authorized Officer Name</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['authorized_officer_name']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['officer_title'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Officer Title</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['officer_title']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['company_address'])): ?>
                                    <div class="info-item" style="grid-column: 1 / -1;">
                                        <span class="info-label">Company Address</span>
                                        <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($seller_info['company_address'])) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['contact_email'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Contact Email</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['contact_email']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($seller_info['contact_phone'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Contact Phone</span>
                                        <span class="info-value"><?= htmlspecialchars($seller_info['contact_phone']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Lawyer Selection -->
                            <?php if ($lawyer_info || $manual_lawyer_info || $draft['trust_holder_info']): ?>
                            <div class="info-section">
                                <h5>Trust Holder / Lawyer</h5>
                                <?php if ($lawyer_info): ?>
                                    <div class="info-item">
                                        <span class="info-value"><?= htmlspecialchars($lawyer_info['full_name']) ?>
                                            <?= !empty($lawyer_info['law_firm_name']) ? ' - ' . htmlspecialchars($lawyer_info['law_firm_name']) : '' ?>
                                        </span>
                                    </div>
                                <?php elseif ($manual_lawyer_info): ?>
                                    <div class="info-grid">
                                        <?php if (!empty($manual_lawyer_info['firm_name'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Firm Name</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['firm_name']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['lawyer_name'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Lawyer Name</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['lawyer_name']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['work_email'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Email</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['work_email']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['phone'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Phone</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['phone']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['province'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Province / Law Society</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['province']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['contact_window'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Contact Window</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['contact_window']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($manual_lawyer_info['office_address'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Office Address</span>
                                                <span class="info-value"><?= htmlspecialchars($manual_lawyer_info['office_address']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($draft['trust_holder_info']): ?>
                                    <div class="info-item">
                                        <span class="info-value"><?= nl2br(htmlspecialchars($draft['trust_holder_info'])) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Tenancy Information -->
                            <?php if ($tenancy_data): ?>
                            <div class="info-section">
                                <h5>Tenancy Information</h5>
                                <?php 
                                $tenancy_status = $tenancy_data['status'] ?? 'owner';
                                $status_labels = [
                                    'owner' => 'Owner-occupied',
                                    'vacant' => 'Vacant',
                                    'tenant' => 'Tenant-occupied',
                                    'short_term' => 'Short-term rental (Airbnb, etc.)'
                                ];
                                ?>
                                <div class="info-item">
                                    <span class="info-label">Status</span>
                                    <span class="info-value"><?= $status_labels[$tenancy_status] ?? ucfirst($tenancy_status) ?></span>
                                </div>
                                
                                <?php if ($tenancy_status === 'tenant'): ?>
                                    <?php 
                                    $handover = $tenancy_data['handover'] ?? 'vacant_on_closing';
                                    $handover_labels = [
                                        'vacant_on_closing' => 'Vacant possession on closing',
                                        'assume_on_closing' => 'Buyer assumes existing tenancy'
                                    ];
                                    ?>
                                    <div class="info-item" style="margin-top: 12px;">
                                        <span class="info-label">Handover Type</span>
                                        <span class="info-value"><?= $handover_labels[$handover] ?? ucfirst(str_replace('_', ' ', $handover)) ?></span>
                                    </div>
                                    
                                    <?php if ($handover === 'vacant_on_closing'): ?>
                                    <div class="info-item" style="margin-top: 12px;">
                                        <span class="info-label">Vacant Possession Summary</span>
                                        <span class="info-value" style="white-space: pre-line;"><?= !empty($tenancy_data['vacant_summary']) ? nl2br(htmlspecialchars($tenancy_data['vacant_summary'])) : 'Not provided' ?></span>
                                    </div>
                                    
                                    <!-- Vacant Notice Information -->
                                    <?php 
                                    $vacant_notice = $tenancy_data['vacant_notice'] ?? [];
                                    $vacant_notice_status = $vacant_notice['status'] ?? 'later';
                                    $notice_served = $vacant_notice['served'] ?? false;
                                    $notice_served_on = $vacant_notice['served_on'] ?? '';
                                    $has_vacant_notice_doc = isset($docs_by_type['vacant_notice']) && !empty($docs_by_type['vacant_notice']);
                                    ?>
                                    <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                                        <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Notice to Terminate Tenancy</h6>
                                        
                                        <?php if ($notice_served): ?>
                                        <div class="info-item" style="margin-bottom: 8px;">
                                            <span class="info-label">Notice has been served</span>
                                            <span class="info-value">Yes</span>
                                        </div>
                                        <?php if (!empty($notice_served_on)): ?>
                                        <div class="info-item" style="margin-bottom: 12px;">
                                            <span class="info-label">Notice Served On</span>
                                            <span class="info-value"><?= date('F j, Y', strtotime($notice_served_on)) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <div class="document-item" style="margin-top: 12px;">
                                            <span class="document-label">Notice Document:</span>
                                            <?php if ($vacant_notice_status === 'later'): ?>
                                            <span class="document-status">I will upload later</span>
                                            <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                            <?php elseif ($has_vacant_notice_doc): ?>
                                            <?php $doc_count = count($docs_by_type['vacant_notice']); ?>
                                            <span class="document-status"><?= $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded' ?></span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                            <?php else: ?>
                                            <span class="document-status">Not uploaded</span>
                                            <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (isset($tenancy_data['lease'])): ?>
                                        <?php $lease = $tenancy_data['lease']; ?>
                                        <div class="info-grid" style="margin-top: 16px;">
                                            <?php if (!empty($lease['type'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Lease Type</span>
                                                <span class="info-value"><?= ucfirst($lease['type']) ?>-term lease</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (isset($lease['tenant_count']) && $lease['tenant_count'] > 0): ?>
                                            <div class="info-item">
                                                <span class="info-label">Number of Tenants</span>
                                                <span class="info-value"><?= htmlspecialchars($lease['tenant_count']) ?> adult(s)</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['start'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Lease Start Date</span>
                                                <span class="info-value"><?= date('F j, Y', strtotime($lease['start'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['end'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Lease End Date</span>
                                                <span class="info-value"><?= date('F j, Y', strtotime($lease['end'])) ?></span>
                                            </div>
                                            <?php else: ?>
                                            <div class="info-item">
                                                <span class="info-label">Lease End Date</span>
                                                <span class="info-value">Month-to-month</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (isset($lease['rent_amount'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Rent Amount</span>
                                                <span class="info-value">CA$<?= number_format($lease['rent_amount'], 2) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['frequency'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Payment Frequency</span>
                                                <span class="info-value"><?= ucfirst($lease['frequency']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (isset($lease['deposit'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Security Deposit</span>
                                                <span class="info-value">CA$<?= number_format($lease['deposit'], 2) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['deposit_held_by'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Deposit Held By</span>
                                                <span class="info-value">
                                                    <?php
                                                    $deposit_held_labels = [
                                                        'seller' => 'Seller (Landlord)',
                                                        'trust_account' => 'Trust Account',
                                                        'third_party' => 'Third Party'
                                                    ];
                                                    echo $deposit_held_labels[$lease['deposit_held_by']] ?? ucfirst(str_replace('_', ' ', $lease['deposit_held_by']));
                                                    ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['parking']['stall'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Parking Rights</span>
                                                <span class="info-value"><?= htmlspecialchars($lease['parking']['stall']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['storage']['locker'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Storage/Locker Rights</span>
                                                <span class="info-value"><?= htmlspecialchars($lease['storage']['locker']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['pets'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Pets Policy</span>
                                                <span class="info-value">
                                                    <?php
                                                    $pets_labels = [
                                                        'allowed' => 'Allowed',
                                                        'allowed_with_fee' => 'Allowed with fee',
                                                        'not_allowed' => 'Not allowed'
                                                    ];
                                                    echo $pets_labels[$lease['pets']] ?? ucfirst(str_replace('_', ' ', $lease['pets']));
                                                    ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($lease['smoking'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Smoking Policy</span>
                                                <span class="info-value">
                                                    <?php
                                                    $smoking_labels = [
                                                        'allowed' => 'Allowed',
                                                        'not_allowed' => 'Not allowed',
                                                        'outdoor_only' => 'Outdoor only'
                                                    ];
                                                    echo $smoking_labels[$lease['smoking']] ?? ucfirst(str_replace('_', ' ', $lease['smoking']));
                                                    ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if (!empty($lease['includes']) && is_array($lease['includes'])): ?>
                                        <div class="info-item" style="margin-top: 12px;">
                                            <span class="info-label">Utilities Included</span>
                                            <span class="info-value">
                                                <?php 
                                                $utilityLabels = [
                                                    'heat' => 'Heat',
                                                    'water' => 'Water',
                                                    'electricity' => 'Electricity',
                                                    'internet' => 'Internet'
                                                ];
                                                $utilitiesList = array_map(function($util) use ($utilityLabels) {
                                                    return $utilityLabels[$util] ?? ucfirst($util);
                                                }, $lease['includes']);
                                                echo implode(', ', $utilitiesList);
                                                ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($tenancy_data['disputes'])): ?>
                                        <div class="info-item" style="margin-top: 12px;">
                                            <span class="info-label">Outstanding Payments / Disputes</span>
                                            <span class="info-value" style="white-space: pre-line;"><?= nl2br(htmlspecialchars($tenancy_data['disputes'])) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (isset($tenancy_data['condo_manager_notified']) && $tenancy_data['condo_manager_notified']): ?>
                                        <div class="info-item" style="margin-top: 12px;">
                                            <span class="info-label">Condo Manager Notified</span>
                                            <span class="info-value">Yes</span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Tenancy Documents (only shown when assume_on_closing is selected) -->
                                        <?php if ($handover === 'assume_on_closing'): ?>
                                        <?php 
                                        $has_lease_docs = isset($docs_by_type['lease_documents']) && !empty($docs_by_type['lease_documents']);
                                        $has_rent_ledger = isset($docs_by_type['rent_ledger']) && !empty($docs_by_type['rent_ledger']);
                                        ?>
                                        <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                                            <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Tenancy Documents</h6>
                                            <div class="documents-list">
                                                <?php if ($has_lease_docs): ?>
                                                <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                        <span class="document-label">Lease Documents:</span>
                                                        <span class="document-status">
                                                            <?php 
                                                            $doc_count = count($docs_by_type['lease_documents']);
                                                            echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                            ?>
                                                        </span>
                                                        <span class="document-badge uploaded">Uploaded</span>
                                                    </div>
                                                    <div style="display: flex; gap: 8px;">
                                                        <?php foreach ($docs_by_type['lease_documents'] as $doc): ?>
                                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                </svg>
                                                                View
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <?php else: ?>
                                                <div class="document-item">
                                                    <span class="document-label">Lease Documents:</span>
                                                    <span class="document-status">Not uploaded</span>
                                                    <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if ($has_rent_ledger): ?>
                                                <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                        <span class="document-label">Rent Ledger:</span>
                                                        <span class="document-status">
                                                            <?php 
                                                            $doc_count = count($docs_by_type['rent_ledger']);
                                                            echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                            ?>
                                                        </span>
                                                        <span class="document-badge uploaded">Uploaded</span>
                                                    </div>
                                                    <div style="display: flex; gap: 8px;">
                                                        <?php foreach ($docs_by_type['rent_ledger'] as $doc): ?>
                                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                </svg>
                                                                View
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <?php else: ?>
                                                <div class="document-item">
                                                    <span class="document-label">Rent Ledger:</span>
                                                    <span class="document-status">Not uploaded</span>
                                                    <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Legal Documents -->
                            <div class="info-section">
                                <h5><?= $is_condo ? 'Condo Documents' : 'Legal Documents' ?></h5>
                                <div class="documents-list">
                                    <?php 
                                    // Condo Documents (for Condo/Apartment properties)
                                    if ($is_condo):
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
                                        
                                        $required_docs = [
                                            'condo_land_title',
                                            'condo_plan',
                                            'condo_estoppel',
                                            'condo_bylaws',
                                            'condo_financial',
                                            'condo_reserve_fund',
                                            'condo_insurance'
                                        ];
                                        
                                        $optional_docs = [
                                            'condo_management_agreement',
                                            'condo_parking_storage'
                                        ];
                                        
                                        foreach ($condo_doc_types as $doc_type => $doc_label):
                                            $has_doc = isset($docs_by_type[$doc_type]) && !empty($docs_by_type[$doc_type]);
                                            $is_required = in_array($doc_type, $required_docs);
                                            $is_optional = in_array($doc_type, $optional_docs);
                                    ?>
                                        <?php if ($has_doc): // Only show uploaded documents ?>
                                        <div class="document-item">
                                            <span class="document-label"><?= htmlspecialchars($doc_label) ?>:</span>
                                            <span class="document-status">
                                                <?php 
                                                $doc_count = count($docs_by_type[$doc_type]);
                                                echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                ?>
                                            </span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                        </div>
                                        <?php endif; ?>
                                    <?php 
                                        endforeach;
                                    ?>
                                    
                                    <?php 
                                    // RPR / Title Insurance (for non-condo properties, but hide for Manufactured Mobile Home)
                                    elseif (!$is_condo && !$is_manufactured_mobile): 
                                        $rpr_selection = $draft['rpr_selection'] ?? 'rpr';
                                        
                                        // Debug: Log RPR information
                                        error_log("Preview RPR Debug - is_condo: " . ($is_condo ? 'true' : 'false') . ", rpr_selection: " . $rpr_selection);
                                        error_log("Preview RPR Debug - docs_by_type keys: " . implode(', ', array_keys($docs_by_type)));
                                        if (isset($docs_by_type['rpr_title_insurance'])) {
                                            error_log("Preview RPR Debug - rpr_title_insurance count: " . count($docs_by_type['rpr_title_insurance']));
                                        }
                                        if (isset($docs_by_type['city_compliance'])) {
                                            error_log("Preview RPR Debug - city_compliance count: " . count($docs_by_type['city_compliance']));
                                        }
                                        
                                        // More strict check: ensure arrays are not empty and contain valid documents
                                        $has_rpr_docs = false;
                                        if (isset($docs_by_type['rpr_title_insurance']) && is_array($docs_by_type['rpr_title_insurance'])) {
                                            // Filter out any null or empty entries
                                            $rpr_docs = array_filter($docs_by_type['rpr_title_insurance'], function($doc) {
                                                return !empty($doc) && isset($doc['id']) && isset($doc['file_path']);
                                            });
                                            $has_rpr_docs = count($rpr_docs) > 0;
                                        }
                                        if (!$has_rpr_docs && isset($docs_by_type['city_compliance']) && is_array($docs_by_type['city_compliance'])) {
                                            // Filter out any null or empty entries
                                            $compliance_docs = array_filter($docs_by_type['city_compliance'], function($doc) {
                                                return !empty($doc) && isset($doc['id']) && isset($doc['file_path']);
                                            });
                                            $has_rpr_docs = count($compliance_docs) > 0;
                                        }
                                        
                                        // Show if uploaded OR if "later" is selected
                                        if ($has_rpr_docs || $rpr_selection === 'later'):
                                    ?>
                                        <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                            <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                <span class="document-label">RPR / Title Insurance:</span>
                                                <span class="document-status">
                                                    <?php if ($rpr_selection === 'rpr'): ?>
                                                        RPR with Municipal Compliance
                                                    <?php elseif ($rpr_selection === 'title_insurance'): ?>
                                                        Title Insurance
                                                        <?php if ($draft['title_insurance_cost_bearer']): ?>
                                                            (Cost: <?= ucfirst($draft['title_insurance_cost_bearer']) ?>)
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        I will upload later
                                                    <?php endif; ?>
                                                </span>
                                                <?php if ($rpr_selection === 'later'): ?>
                                                    <!-- If "I will upload later" is selected, always show Pending -->
                                                    <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                                <?php elseif ($has_rpr_docs): ?>
                                                    <span class="document-badge uploaded">Uploaded</span>
                                                <?php else: ?>
                                                    <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($has_rpr_docs): ?>
                                            <div style="display: flex; gap: 8px;">
                                                <?php 
                                                // Show RPR documents
                                                if (isset($docs_by_type['rpr_title_insurance']) && is_array($docs_by_type['rpr_title_insurance'])) {
                                                    foreach ($docs_by_type['rpr_title_insurance'] as $doc) {
                                                        if (!empty($doc['file_path'])): ?>
                                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                </svg>
                                                                View
                                                            </a>
                                                        <?php endif;
                                                    }
                                                }
                                                // Show City Compliance documents
                                                if (isset($docs_by_type['city_compliance']) && is_array($docs_by_type['city_compliance'])) {
                                                    foreach ($docs_by_type['city_compliance'] as $doc) {
                                                        if (!empty($doc['file_path'])): ?>
                                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                </svg>
                                                                View
                                                            </a>
                                                        <?php endif;
                                                    }
                                                }
                                                ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <?php if ($is_condo): ?>
                                        <?php 
                                        // Check if condo has "submit later" option
                                        $condo_submit_status = $draft['condo_submit_status'] ?? 'upload';
                                        if (isset($draft['condo_submit_later']) && $draft['condo_submit_later'] == 1) {
                                            $condo_submit_status = 'later'; // Backward compatibility
                                        }
                                        ?>
                                        <?php if (isset($docs_by_type['condo_package']) && !empty($docs_by_type['condo_package'])): // Only show if uploaded ?>
                                        <div class="document-item">
                                            <span class="document-label">Estoppel/Status Documents:</span>
                                            <span class="document-status">
                                                <?php 
                                                $doc_count = count($docs_by_type['condo_package']);
                                                echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                ?>
                                            </span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                        </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <?php 
                                    // Show Land Title if uploaded OR if "later" is selected
                                    $land_title_status = $draft['land_title_status'] ?? 'has';
                                    
                                    // More strict check: ensure array is not empty and contains valid documents
                                    $has_land_title_docs = false;
                                    if (isset($docs_by_type['land_title']) && is_array($docs_by_type['land_title'])) {
                                        // Filter out any null or empty entries
                                        $land_title_docs = array_filter($docs_by_type['land_title'], function($doc) {
                                            return !empty($doc) && isset($doc['id']) && isset($doc['file_path']);
                                        });
                                        $has_land_title_docs = count($land_title_docs) > 0;
                                    }
                                    
                                    if ($has_land_title_docs || $land_title_status === 'later'): 
                                    ?>
                                        <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                            <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                <span class="document-label">Land Title:</span>
                                                <span class="document-status">
                                                    <?php if ($has_land_title_docs): ?>
                                                        <?php 
                                                        $doc_count = count($land_title_docs);
                                                        echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                        ?>
                                                    <?php else: ?>
                                                        I will upload later
                                                    <?php endif; ?>
                                                </span>
                                                <?php if ($has_land_title_docs): ?>
                                                    <span class="document-badge uploaded">Uploaded</span>
                                                <?php else: ?>
                                                    <span class="document-badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24;">Pending</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($has_land_title_docs): ?>
                                            <div style="display: flex; gap: 8px;">
                                                <?php foreach ($land_title_docs as $doc): ?>
                                                    <?php if (!empty($doc['file_path'])): ?>
                                                    <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                            <circle cx="12" cy="12" r="3"></circle>
                                                        </svg>
                                                        View
                                                    </a>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Legal Documents / Legal Description -->
                            <?php 
                            // For Manufactured Mobile Home, show legal description from Step 1
                            if ($is_manufactured_mobile && !empty($manufactured_home_data['legal_description'])): 
                                $mh_legal_desc = $manufactured_home_data['legal_description'];
                                $mh_has_rpr = (isset($docs_by_type['rpr_title_insurance']) && !empty($docs_by_type['rpr_title_insurance'])) || 
                                             (isset($docs_by_type['city_compliance']) && !empty($docs_by_type['city_compliance']));
                                $mh_has_land_title = isset($docs_by_type['land_title']) && !empty($docs_by_type['land_title']);
                            ?>
                            <div class="info-section">
                                <h5>Legal Documents</h5>
                                <div class="info-item">
                                    <span class="info-label">Legal Description</span>
                                    <span class="info-value"><?= nl2br(htmlspecialchars($mh_legal_desc)) ?></span>
                                </div>
                                <div class="info-item" style="margin-top: 12px;">
                                    <span class="info-label">RPR</span>
                                    <span class="info-value">
                                        <?php if ($mh_has_rpr): ?>
                                            <span style="display: inline-block; padding: 4px 10px; background: #dcfce7; border: 1px solid #86efac; border-radius: 4px; font-size: 12px; color: #166534;">
                                                Uploaded
                                            </span>
                                        <?php else: ?>
                                            <span style="display: inline-block; padding: 4px 10px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 4px; font-size: 12px; color: #92400e;">
                                                Pending
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="info-item" style="margin-top: 12px;">
                                    <span class="info-label">Land Title</span>
                                    <span class="info-value">
                                        <?php if ($mh_has_land_title): ?>
                                            <span style="display: inline-block; padding: 4px 10px; background: #dcfce7; border: 1px solid #86efac; border-radius: 4px; font-size: 12px; color: #166534;">
                                                Uploaded
                                            </span>
                                        <?php else: ?>
                                            <span style="display: inline-block; padding: 4px 10px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 4px; font-size: 12px; color: #92400e;">
                                                Pending
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php if (!empty($draft['title_encumbrances'])): ?>
                                <div class="info-item" style="margin-top: 12px;">
                                    <span class="info-label">Additional Encumbrances / HOA Restrictions</span>
                                    <span class="info-value"><?= nl2br(htmlspecialchars($draft['title_encumbrances'])) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php elseif (isset($draft['legal_description_later']) && ($draft['legal_description_later'] == 1 || $draft['legal_description_later'] === '1')): ?>
                            <div class="info-section">
                                <h5>Legal Description</h5>
                                <div class="info-item">
                                    <span class="info-label">Status</span>
                                    <span class="info-value">I will provide later</span>
                                </div>
                                <?php if (!empty($draft['title_encumbrances'])): ?>
                                <div class="info-item" style="margin-top: 12px;">
                                    <span class="info-label">Additional Encumbrances / HOA Restrictions</span>
                                    <span class="info-value"><?= nl2br(htmlspecialchars($draft['title_encumbrances'])) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php elseif ($draft['property_legal_plan'] || $draft['property_legal_block'] || $draft['property_legal_lot']): ?>
                            <div class="info-section">
                                <h5>Legal Description</h5>
                                <div class="info-grid">
                                    <?php if ($draft['property_legal_plan']): ?>
                                    <div class="info-item">
                                        <span class="info-label">Plan</span>
                                        <span class="info-value"><?= htmlspecialchars($draft['property_legal_plan']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($draft['property_legal_block']): ?>
                                    <div class="info-item">
                                        <span class="info-label">Block</span>
                                        <span class="info-value"><?= htmlspecialchars($draft['property_legal_block']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($draft['property_legal_lot']): ?>
                                    <div class="info-item">
                                        <span class="info-label">Lot</span>
                                        <span class="info-value"><?= htmlspecialchars($draft['property_legal_lot']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($draft['title_encumbrances'])): ?>
                                <div class="info-item" style="margin-top: 12px;">
                                    <span class="info-label">Additional Encumbrances / HOA Restrictions</span>
                                    <span class="info-value"><?= nl2br(htmlspecialchars($draft['title_encumbrances'])) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php elseif (!empty($draft['title_encumbrances'])): ?>
                            <div class="info-section">
                                <h5>Legal Documents</h5>
                                <div class="info-item">
                                    <span class="info-label">Additional Encumbrances / HOA Restrictions</span>
                                    <span class="info-value"><?= nl2br(htmlspecialchars($draft['title_encumbrances'])) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Step 4 Additional Uploaded Files (Tenancy-related documents) -->
                            <?php
                            // Collect Step 4 additional uploaded files (not already shown in Legal Documents section)
                            $step4_additional_docs = [];
                            
                            // Tenancy-related documents
                            if (isset($docs_by_type['lease_documents']) && !empty($docs_by_type['lease_documents'])) {
                                $step4_additional_docs['Lease Documents'] = $docs_by_type['lease_documents'];
                            }
                            if (isset($docs_by_type['rent_ledger']) && !empty($docs_by_type['rent_ledger'])) {
                                $step4_additional_docs['Rent Ledger'] = $docs_by_type['rent_ledger'];
                            }
                            
                            // Material Defect Disclosure document
                            if (isset($docs_by_type['material_defect_disclosure']) && !empty($docs_by_type['material_defect_disclosure'])) {
                                $step4_additional_docs['Material Defect Disclosure'] = $docs_by_type['material_defect_disclosure'];
                            }
                            
                            // Note: Equipment Documents and Item Attachments are now shown in their respective sections
                            // (Energy Equipment section and Included/Excluded Items sections)
                            
                            if (!empty($step4_additional_docs)):
                            ?>
                            <div class="info-section" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <h5 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">Additional Uploaded Documents</h5>
                                <div class="documents-list">
                                    <?php foreach ($step4_additional_docs as $doc_label => $docs): ?>
                                    <?php if (is_array($docs) && isset($docs['label'])): ?>
                                    <!-- Special handling for item attachments -->
                                    <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                        <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                            <span class="document-label"><?= htmlspecialchars($docs['label']) ?>:</span>
                                            <span class="document-status"><?= htmlspecialchars($docs['details']) ?></span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                        </div>
                                        <?php if (isset($docs['files']) && is_array($docs['files'])): ?>
                                        <div style="display: flex; gap: 8px;">
                                            <?php foreach ($docs['files'] as $file): ?>
                                                <?php if (!empty($file['file_path'])): ?>
                                                <a href="/<?= htmlspecialchars($file['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                    View
                                                </a>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php else: ?>
                                    <!-- Regular document -->
                                    <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                        <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                            <span class="document-label"><?= htmlspecialchars($doc_label) ?>:</span>
                                            <span class="document-status">
                                                <?php 
                                                $doc_count = count($docs);
                                                echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                ?>
                                            </span>
                                            <span class="document-badge uploaded">Uploaded</span>
                                        </div>
                                        <div style="display: flex; gap: 8px;">
                                            <?php foreach ($docs as $doc): ?>
                                                <?php if (!empty($doc['file_path'])): ?>
                                                <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                    View
                                                </a>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Material Latent Defect Disclosure -->
                            <?php if ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === false): ?>
                            <div class="info-section">
                                <h5>Material Latent Defect Disclosure</h5>
                                <p class="disclosure-status">No issues disclosed</p>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Seller's Conditions -->
                            <?php if (!empty($seller_conditions)): ?>
                            <div class="info-section">
                                <h5>Seller's Conditions</h5>
                                <div class="conditions-list">
                                    <?php 
                                    $typeLabels = [
                                        'possession' => 'Possession/Completion timing',
                                        'rpr_compliance' => 'RPR & municipal compliance',
                                        'title_clear' => 'Title clear / encumbrances',
                                        'tenancy' => 'Tenancy (vacant/assume)',
                                        'inclusions' => 'Inclusions/Exclusions',
                                        'lawyer_review' => 'Lawyer review/approval',
                                        'seller_financing' => 'Seller financing availability',
                                        'other' => 'Other'
                                    ];
                                    foreach ($seller_conditions as $index => $condition): 
                                        if (empty($condition['text'])) continue;
                                    ?>
                                        <div class="condition-card" style="margin-bottom: 16px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 8px;">
                                                <strong style="font-size: 14px; color: #1f2937;">Condition #<?= $index + 1 ?></strong>
                                                <?php if (!empty($condition['type']) && isset($typeLabels[$condition['type']])): ?>
                                                    <span style="font-size: 12px; color: #6b7280; background: #e5e7eb; padding: 4px 8px; border-radius: 4px;">
                                                        <?= htmlspecialchars($typeLabels[$condition['type']]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <p style="margin: 0 0 8px 0; font-size: 14px; color: #374151; line-height: 1.5;">
                                                <?= nl2br(htmlspecialchars($condition['text'])) ?>
                                            </p>
                                            <?php if (!empty($condition['deadline'])): ?>
                                                <div style="margin-top: 8px;">
                                                    <span style="font-size: 12px; color: #6b7280;">Deadline: </span>
                                                    <span style="font-size: 12px; color: #1f2937; font-weight: 500;">
                                                        <?= date('F j, Y', strtotime($condition['deadline'])) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Availability Schedule -->
                            <?php if (!empty($availability_schedules)): ?>
                            <div class="info-section">
                                <h5>Availability Schedule</h5>
                                <div class="schedules-list">
                                    <?php 
                                    $weekdayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                                    foreach ($availability_schedules as $index => $schedule): 
                                    ?>
                                        <div class="schedule-card" style="margin-bottom: 16px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 12px;">
                                                <strong style="font-size: 14px; color: #1f2937;">Schedule #<?= $index + 1 ?></strong>
                                                <span style="font-size: 12px; color: #6b7280; background: #e5e7eb; padding: 4px 8px; border-radius: 4px;">
                                                    <?= ucfirst($schedule['rule_type']) ?>
                                                </span>
                                            </div>
                                            <div class="info-grid" style="margin-bottom: 12px;">
                                                <div class="info-item">
                                                    <span class="info-label">Date Range</span>
                                                    <span class="info-value">
                                                        <?= date('M j, Y', strtotime($schedule['start_date'])) ?> - <?= date('M j, Y', strtotime($schedule['end_date'])) ?>
                                                    </span>
                                                </div>
                                                <div class="info-item">
                                                    <span class="info-label">Time</span>
                                                    <span class="info-value">
                                                        <?= date('g:i A', strtotime($schedule['start_time'])) ?> - <?= date('g:i A', strtotime($schedule['end_time'])) ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <?php if ($schedule['rule_type'] === 'weekday' && !empty($schedule['weekdays'])): 
                                                $weekdays = json_decode($schedule['weekdays'], true);
                                                if (is_array($weekdays) && !empty($weekdays)):
                                            ?>
                                                <div class="info-item">
                                                    <span class="info-label">Available Days</span>
                                                    <span class="info-value">
                                                        <?php 
                                                        $selectedDays = array_map(function($day) use ($weekdayNames) {
                                                            return $weekdayNames[$day] ?? '';
                                                        }, $weekdays);
                                                        echo implode(', ', $selectedDays);
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; endif; ?>
                                            <?php if ($schedule['rule_type'] === 'specific' && !empty($schedule['specific_date'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">Specific Date</span>
                                                    <span class="info-value">
                                                        <?= date('F j, Y', strtotime($schedule['specific_date'])) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Included Unattached Goods Details -->
                            <?php 
                            // Filter out empty items and ensure we only show valid items
                            $valid_included_items = [];
                            foreach ($included_items as $item) {
                                if (is_array($item)) {
                                    $itemName = $item['name'] ?? '';
                                    if (!empty($itemName)) {
                                        $valid_included_items[] = $item;
                                    }
                                } elseif (is_string($item) && !empty(trim($item))) {
                                    // Old format - convert to array format
                                    $valid_included_items[] = ['name' => $item];
                                }
                            }
                            ?>
                            <?php if ($included_not_applicable || !empty($valid_included_items)): ?>
                            <div class="info-section">
                                <h5>Included Unattached Goods</h5>
                                <?php if ($included_not_applicable): ?>
                                <div style="padding: 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; margin-top: 12px;">
                                    <p style="margin: 0; color: #6b7280; font-size: 14px;">
                                        <strong style="color: #374151;">Not Applicable</strong> - No included unattached goods
                                    </p>
                                </div>
                                <?php else: ?>
                                <div class="items-details-list">
                                    <?php foreach ($valid_included_items as $item): ?>
                                        <?php
                                        // Handle both old format (string) and new format (object)
                                        $itemName = is_array($item) ? ($item['name'] ?? '') : $item;
                                        $itemBrand = is_array($item) ? ($item['brand'] ?? '') : '';
                                        $itemLocation = is_array($item) ? ($item['location'] ?? '') : '';
                                        $itemCondition = is_array($item) ? ($item['condition'] ?? '') : '';
                                        $itemNotes = is_array($item) ? ($item['notes'] ?? '') : '';
                                        $itemAsIs = is_array($item) ? ($item['as_is'] ?? false) : false;
                                        $itemTvOption = is_array($item) ? ($item['tv_option'] ?? '') : '';
                                        $itemId = is_array($item) ? ($item['item_id'] ?? null) : null;
                                        
                                        // Skip if item name is empty
                                        if (empty($itemName) || trim($itemName) === '') continue;
                                        
                                        // Find attachments for this specific item
                                        $item_attachments = [];
                                        if ($itemId && (isset($docs_by_type['item_attachment_photo']) || isset($docs_by_type['item_attachment_receipt']))) {
                                            foreach (array_merge(
                                                $docs_by_type['item_attachment_photo'] ?? [],
                                                $docs_by_type['item_attachment_receipt'] ?? []
                                            ) as $attachment) {
                                                $notes = json_decode($attachment['notes'] ?? '{}', true);
                                                $attachment_item_id = $notes['item_id'] ?? null;
                                                $attachment_item_type = $notes['item_type'] ?? null;
                                                
                                                // Match by item_id and item_type
                                                if ($attachment_item_id && $attachment_item_type === 'included') {
                                                    // Try exact match first
                                                    if ($attachment_item_id === $itemId) {
                                                        $item_attachments[] = $attachment;
                                                    } else {
                                                        // Try numeric matching (extract numbers from both IDs)
                                                        $item_id_nums = [];
                                                        $attachment_id_nums = [];
                                                        preg_match_all('/(\d+)/', $itemId, $item_id_nums);
                                                        preg_match_all('/(\d+)/', $attachment_item_id, $attachment_id_nums);
                                                        
                                                        // If any number matches, consider it a match
                                                        if (!empty($item_id_nums[1]) && !empty($attachment_id_nums[1])) {
                                                            $matched = false;
                                                            foreach ($item_id_nums[1] as $num) {
                                                                if (in_array($num, $attachment_id_nums[1])) {
                                                                    $matched = true;
                                                                    break;
                                                                }
                                                            }
                                                            if ($matched) {
                                                                $item_attachments[] = $attachment;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                        
                                        // Count photos and receipts for this item
                                        $item_photos = [];
                                        $item_receipts = [];
                                        foreach ($item_attachments as $att) {
                                            $notes = json_decode($att['notes'] ?? '{}', true);
                                            $att_type = $notes['attachment_type'] ?? '';
                                            if ($att_type === 'photo' || (isset($att['document_type']) && $att['document_type'] === 'item_attachment_photo')) {
                                                $item_photos[] = $att;
                                            } else {
                                                $item_receipts[] = $att;
                                            }
                                        }
                                        ?>
                                        <div class="item-detail-card">
                                            <div class="item-detail-header">
                                                <strong><?= htmlspecialchars($itemName) ?></strong>
                                                <?php if ($itemAsIs): ?>
                                                    <span class="item-badge">As-is</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($itemBrand): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Brand/Model:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemBrand) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemLocation): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Location:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemLocation) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemCondition): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Condition:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemCondition) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemTvOption): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">TV Option:</span>
                                                    <span class="detail-value">
                                                        <?php
                                                        $tvLabels = [
                                                            'tv_only' => 'TV only remains (bracket removed)',
                                                            'tv_and_bracket' => 'TV + bracket both remain',
                                                            'take_all' => 'TV and bracket both taken'
                                                        ];
                                                        echo $tvLabels[$itemTvOption] ?? ucfirst($itemTvOption);
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemNotes): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Notes:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemNotes) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Item Attachments for this specific item -->
                                            <?php if (!empty($item_attachments)): ?>
                                            <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                                <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Uploaded Attachments</h6>
                                                <div class="documents-list">
                                                    <?php
                                                    $attachment_counts = [];
                                                    if (count($item_photos) > 0) {
                                                        $attachment_counts[] = count($item_photos) . ' photo' . (count($item_photos) > 1 ? 's' : '');
                                                    }
                                                    if (count($item_receipts) > 0) {
                                                        $attachment_counts[] = count($item_receipts) . ' receipt' . (count($item_receipts) > 1 ? 's' : '');
                                                    }
                                                    ?>
                                                    <?php if (!empty($attachment_counts)): ?>
                                                    <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                        <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                            <span class="document-label">Item Attachments:</span>
                                                            <span class="document-status"><?= implode(', ', $attachment_counts) ?></span>
                                                            <span class="document-badge uploaded">Uploaded</span>
                                                        </div>
                                                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                                            <?php foreach ($item_photos as $photo): ?>
                                                                <?php if (!empty($photo['file_path'])): ?>
                                                                <a href="/<?= htmlspecialchars($photo['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                        <circle cx="12" cy="12" r="3"></circle>
                                                                    </svg>
                                                                    View Photo
                                                                </a>
                                                                <?php endif; ?>
                                                            <?php endforeach; ?>
                                                            <?php foreach ($item_receipts as $receipt): ?>
                                                                <?php if (!empty($receipt['file_path'])): ?>
                                                                <a href="/<?= htmlspecialchars($receipt['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                        <circle cx="12" cy="12" r="3"></circle>
                                                                    </svg>
                                                                    View Receipt
                                                                </a>
                                                                <?php endif; ?>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Excluded Attached Goods Details -->
                            <?php 
                            // Filter out empty items and ensure we only show valid items
                            $valid_excluded_items = [];
                            foreach ($excluded_items as $item) {
                                if (is_array($item)) {
                                    $itemName = $item['name'] ?? '';
                                    if (!empty($itemName)) {
                                        $valid_excluded_items[] = $item;
                                    }
                                } elseif (is_string($item) && !empty(trim($item))) {
                                    // Old format - convert to array format
                                    $valid_excluded_items[] = ['name' => $item];
                                }
                            }
                            ?>
                            <?php if ($excluded_not_applicable || !empty($valid_excluded_items)): ?>
                            <div class="info-section">
                                <h5>Excluded Attached Goods</h5>
                                <?php if ($excluded_not_applicable): ?>
                                <div style="padding: 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; margin-top: 12px;">
                                    <p style="margin: 0; color: #6b7280; font-size: 14px;">
                                        <strong style="color: #374151;">Not Applicable</strong> - No excluded attached goods (all included)
                                    </p>
                                </div>
                                <?php else: ?>
                                <div class="items-details-list">
                                    <?php foreach ($valid_excluded_items as $item): ?>
                                        <?php
                                        // Handle both old format (string) and new format (object)
                                        $itemName = is_array($item) ? ($item['name'] ?? '') : $item;
                                        $itemBrand = is_array($item) ? ($item['brand'] ?? '') : '';
                                        $itemLocation = is_array($item) ? ($item['location'] ?? '') : '';
                                        $itemCondition = is_array($item) ? ($item['condition'] ?? '') : '';
                                        $itemNotes = is_array($item) ? ($item['notes'] ?? '') : '';
                                        $itemRestoreOption = is_array($item) ? ($item['restore_option'] ?? '') : '';
                                        $itemId = is_array($item) ? ($item['item_id'] ?? null) : null;
                                        
                                        // Skip if item name is empty
                                        if (empty($itemName) || trim($itemName) === '') continue;
                                        
                                        // Find attachments for this specific item
                                        $item_attachments = [];
                                        if ($itemId && (isset($docs_by_type['item_attachment_photo']) || isset($docs_by_type['item_attachment_receipt']))) {
                                            foreach (array_merge(
                                                $docs_by_type['item_attachment_photo'] ?? [],
                                                $docs_by_type['item_attachment_receipt'] ?? []
                                            ) as $attachment) {
                                                $notes = json_decode($attachment['notes'] ?? '{}', true);
                                                $attachment_item_id = $notes['item_id'] ?? null;
                                                $attachment_item_type = $notes['item_type'] ?? null;
                                                
                                                // Match by item_id and item_type
                                                if ($attachment_item_id && $attachment_item_type === 'excluded') {
                                                    // Try exact match first
                                                    if ($attachment_item_id === $itemId) {
                                                        $item_attachments[] = $attachment;
                                                    } else {
                                                        // Try numeric matching (extract numbers from both IDs)
                                                        $item_id_nums = [];
                                                        $attachment_id_nums = [];
                                                        preg_match_all('/(\d+)/', $itemId, $item_id_nums);
                                                        preg_match_all('/(\d+)/', $attachment_item_id, $attachment_id_nums);
                                                        
                                                        // If any number matches, consider it a match
                                                        if (!empty($item_id_nums[1]) && !empty($attachment_id_nums[1])) {
                                                            $matched = false;
                                                            foreach ($item_id_nums[1] as $num) {
                                                                if (in_array($num, $attachment_id_nums[1])) {
                                                                    $matched = true;
                                                                    break;
                                                                }
                                                            }
                                                            if ($matched) {
                                                                $item_attachments[] = $attachment;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                        
                                        // Count photos and receipts for this item
                                        $item_photos = [];
                                        $item_receipts = [];
                                        foreach ($item_attachments as $att) {
                                            $notes = json_decode($att['notes'] ?? '{}', true);
                                            $att_type = $notes['attachment_type'] ?? '';
                                            if ($att_type === 'photo' || (isset($att['document_type']) && $att['document_type'] === 'item_attachment_photo')) {
                                                $item_photos[] = $att;
                                            } else {
                                                $item_receipts[] = $att;
                                            }
                                        }
                                        ?>
                                        <div class="item-detail-card">
                                            <div class="item-detail-header">
                                                <strong><?= htmlspecialchars($itemName) ?></strong>
                                            </div>
                                            <?php if ($itemBrand): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Brand/Model:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemBrand) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemLocation): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Location:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemLocation) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemCondition): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Condition:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemCondition) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemRestoreOption): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Restoration:</span>
                                                    <span class="detail-value">
                                                        <?php
                                                        $restoreLabels = [
                                                            'replace_equivalent' => 'Replace with equivalent',
                                                            'patch_paint' => 'Patch and paint wall',
                                                            'none' => 'No restoration needed'
                                                        ];
                                                        echo $restoreLabels[$itemRestoreOption] ?? ucfirst($itemRestoreOption);
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($itemNotes): ?>
                                                <div class="item-detail-row">
                                                    <span class="detail-label">Notes:</span>
                                                    <span class="detail-value"><?= htmlspecialchars($itemNotes) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Item Attachments for this specific item -->
                                            <?php if (!empty($item_attachments)): ?>
                                            <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                                <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Uploaded Attachments</h6>
                                                <div class="documents-list">
                                                    <?php
                                                    $attachment_counts = [];
                                                    if (count($item_photos) > 0) {
                                                        $attachment_counts[] = count($item_photos) . ' photo' . (count($item_photos) > 1 ? 's' : '');
                                                    }
                                                    if (count($item_receipts) > 0) {
                                                        $attachment_counts[] = count($item_receipts) . ' receipt' . (count($item_receipts) > 1 ? 's' : '');
                                                    }
                                                    ?>
                                                    <?php if (!empty($attachment_counts)): ?>
                                                    <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                        <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                            <span class="document-label">Item Attachments:</span>
                                                            <span class="document-status"><?= implode(', ', $attachment_counts) ?></span>
                                                            <span class="document-badge uploaded">Uploaded</span>
                                                        </div>
                                                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                                            <?php foreach ($item_photos as $photo): ?>
                                                                <?php if (!empty($photo['file_path'])): ?>
                                                                <a href="/<?= htmlspecialchars($photo['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                        <circle cx="12" cy="12" r="3"></circle>
                                                                    </svg>
                                                                    View Photo
                                                                </a>
                                                                <?php endif; ?>
                                                            <?php endforeach; ?>
                                                            <?php foreach ($item_receipts as $receipt): ?>
                                                                <?php if (!empty($receipt['file_path'])): ?>
                                                                <a href="/<?= htmlspecialchars($receipt['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                        <circle cx="12" cy="12" r="3"></circle>
                                                                    </svg>
                                                                    View Receipt
                                                                </a>
                                                                <?php endif; ?>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Energy Equipment Details -->
                            <?php 
                            // Check if we have valid energy equipment
                            $has_energy_equipment = false;
                            $valid_equipment = [];
                            foreach ($energy_equipment as $index => $equipment) {
                                if (!is_array($equipment)) {
                                    continue;
                                }
                                
                                // Skip only if ALL key fields are completely empty
                                $has_any_data = false;
                                if (!empty($equipment['type']) || !empty($equipment['other_type']) ||
                                    !empty($equipment['model_capacity']) || 
                                    !empty($equipment['installed_year']) ||
                                    !empty($equipment['installer']) ||
                                    !empty($equipment['memo']) ||
                                    !empty($equipment['ownership']) ||
                                    (isset($equipment['monitoring_transfer']) && $equipment['monitoring_transfer'])) {
                                    $has_any_data = true;
                                }
                                
                                if ($has_any_data) {
                                    $valid_equipment[] = $equipment;
                                    $has_energy_equipment = true;
                                }
                            }
                            ?>
                            <?php if ($has_energy_equipment): ?>
                            <div class="info-section">
                                <h5>Energy Equipment</h5>
                                <div class="items-details-list">
                                    <?php 
                                    $equipment_type_labels = [
                                        'solar_pv' => 'Solar PV',
                                        'battery' => 'Battery',
                                        'heat_pump' => 'Heat Pump',
                                        'ev_charger' => 'EV Charger',
                                        'boiler' => 'Boiler',
                                        'ac' => 'AC',
                                        'water_heater' => 'Water Heater',
                                        'other' => 'Other'
                                    ];
                                    
                                    $ownership_labels = [
                                        'owned' => 'Owned',
                                        'financed' => 'Financed',
                                        'lease_ppa' => 'Lease/PPA'
                                    ];
                                    
                                    foreach ($valid_equipment as $index => $equipment): 
                                        $equipment_type = $equipment['type'] ?? '';
                                        $type_label = isset($equipment_type_labels[$equipment_type]) 
                                            ? $equipment_type_labels[$equipment_type] 
                                            : ($equipment['other_type'] ?? ucwords(str_replace('_', ' ', $equipment_type)));
                                        
                                        $ownership = $equipment['ownership'] ?? 'owned';
                                        $ownership_label = isset($ownership_labels[$ownership]) 
                                            ? $ownership_labels[$ownership] 
                                            : 'Owned';
                                        
                                        $equipmentId = $equipment['equipment_id'] ?? null;
                                        
                                        // Find documents for this specific equipment
                                        $equipment_documents = [];
                                        if ($equipmentId && isset($docs_by_type['equipment_document']) && !empty($docs_by_type['equipment_document'])) {
                                            foreach ($docs_by_type['equipment_document'] as $doc) {
                                                $notes = json_decode($doc['notes'] ?? '{}', true);
                                                $doc_equipment_id = $notes['equipment_id'] ?? null;
                                                
                                                // Match by equipment_id
                                                if ($doc_equipment_id && $doc_equipment_id === $equipmentId) {
                                                    $equipment_documents[] = $doc;
                                                }
                                            }
                                        }
                                    ?>
                                    <div class="item-detail-card">
                                        <div class="item-detail-header">
                                            <strong><?= htmlspecialchars($type_label) ?></strong>
                                        </div>
                                        
                                        <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px;">
                                            <?php if (!empty($equipment['type']) || !empty($equipment['other_type'])): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Equipment Type:</span>
                                                <span class="detail-value"><?= htmlspecialchars($type_label) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($equipment['installed_year'])): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Installation Year:</span>
                                                <span class="detail-value"><?= htmlspecialchars($equipment['installed_year']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($equipment['model_capacity'])): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Capacity/Model:</span>
                                                <span class="detail-value"><?= htmlspecialchars($equipment['model_capacity']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($equipment['installer'])): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Installer:</span>
                                                <span class="detail-value"><?= htmlspecialchars($equipment['installer']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($ownership)): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Ownership Type:</span>
                                                <span class="detail-value"><?= htmlspecialchars($ownership_label) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($equipment['monitoring_transfer']) && $equipment['monitoring_transfer']): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Monitoring Account Transfer:</span>
                                                <span class="detail-value">Yes</span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($equipment['memo'])): ?>
                                            <div class="item-detail-row">
                                                <span class="detail-label">Memo:</span>
                                                <span class="detail-value" style="flex: 1;"><?= nl2br(htmlspecialchars($equipment['memo'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Equipment Documents for this specific equipment -->
                                        <?php if (!empty($equipment_documents)): ?>
                                        <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                            <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Uploaded Documents</h6>
                                            <div class="documents-list">
                                                <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                        <span class="document-label">Equipment Documents:</span>
                                                        <span class="document-status">
                                                            <?php 
                                                            $doc_count = count($equipment_documents);
                                                            echo $doc_count > 1 ? $doc_count . ' files uploaded' : 'Uploaded';
                                                            ?>
                                                        </span>
                                                        <span class="document-badge uploaded">Uploaded</span>
                                                    </div>
                                                    <div style="display: flex; gap: 8px;">
                                                        <?php foreach ($equipment_documents as $doc): ?>
                                                            <?php if (!empty($doc['file_path'])): ?>
                                                            <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                </svg>
                                                                View
                                                            </a>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <!-- Energy Equipment Documents (Common documents for all equipment) -->
                                <?php if (isset($docs_by_type['energy_equipment_docs']) && !empty($docs_by_type['energy_equipment_docs'])): ?>
                                <?php 
                                // Filter out any null or empty entries
                                $energy_docs = array_filter($docs_by_type['energy_equipment_docs'], function($doc) {
                                    return !empty($doc) && isset($doc['id']) && isset($doc['file_path']);
                                });
                                ?>
                                <?php if (!empty($energy_docs)): ?>
                                <div style="margin-top: 24px; padding-top: 24px; border-top: 2px solid #e5e7eb;">
                                    <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Energy Equipment Documents</h6>
                                    <div class="documents-list">
                                        <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                            <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                <span class="document-label">Uploaded Documents:</span>
                                                <span class="document-status">
                                                    <?php 
                                                    $doc_count = count($energy_docs);
                                                    echo $doc_count > 1 ? $doc_count . ' files uploaded' : '1 file uploaded';
                                                    ?>
                                                </span>
                                                <span class="document-badge uploaded">Uploaded</span>
                                            </div>
                                            <div style="display: flex; gap: 8px;">
                                                <?php foreach ($energy_docs as $doc): ?>
                                                    <?php if (!empty($doc['file_path'])): ?>
                                                    <a href="/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                            <circle cx="12" cy="12" r="3"></circle>
                                                        </svg>
                                                        View
                                                    </a>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Material Latent Defects Details -->
                            <?php if ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === true && isset($material_defects['categories'])): ?>
                            <div class="info-section">
                                <h5>Material Latent Defect Disclosure Details</h5>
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
                                    'monitoring' => 'Monitoring',
                                    'resolved' => 'Resolved',
                                    'ongoing' => 'Ongoing',
                                    'fixed' => 'Fixed',
                                    'unknown' => 'Unknown'
                                ];
                                
                                foreach ($material_defects['categories'] as $cat => $issues): 
                                    if (!empty($issues) && is_array($issues)):
                                ?>
                                    <div class="disclosure-category-detail">
                                        <h6><?= $category_labels[$cat] ?? ucfirst($cat) ?></h6>
                                        <div class="disclosure-issues-list">
                                            <?php foreach ($issues as $issueIndex => $issue): ?>
                                                <?php if (is_string($issue)): ?>
                                                    <div class="defect-issue-card">
                                                        <p><?= htmlspecialchars($issue) ?></p>
                                                    </div>
                                                <?php elseif (is_array($issue)): ?>
                                                    <div class="defect-issue-card">
                                                        <?php 
                                                        // Determine issue type display
                                                        $issueTypeDisplay = '';
                                                        if (isset($issue['type'])) {
                                                            if ($issue['type'] === 'custom' && !empty($issue['custom'])) {
                                                                $issueTypeDisplay = htmlspecialchars($issue['custom']);
                                                            } else {
                                                                $issueTypeDisplay = htmlspecialchars($issue['type']);
                                                            }
                                                        }
                                                        ?>
                                                        <?php if (!empty($issueTypeDisplay)): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Issue Type:</span>
                                                                <span class="defect-value"><?= $issueTypeDisplay ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['description']) && !empty($issue['description'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Description:</span>
                                                                <span class="defect-value"><?= nl2br(htmlspecialchars($issue['description'])) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['status']) && !empty($issue['status'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Status:</span>
                                                                <span class="defect-value">
                                                                    <span class="defect-status-badge status-<?= htmlspecialchars($issue['status']) ?>">
                                                                        <?= htmlspecialchars($status_labels[$issue['status']] ?? ucfirst($issue['status'])) ?>
                                                                    </span>
                                                                </span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['location']) && !empty($issue['location'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Location:</span>
                                                                <span class="defect-value"><?= htmlspecialchars($issue['location']) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['date']) && !empty($issue['date'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Date:</span>
                                                                <span class="defect-value"><?= htmlspecialchars($issue['date']) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['notes']) && !empty($issue['notes'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Additional Notes:</span>
                                                                <span class="defect-value"><?= nl2br(htmlspecialchars($issue['notes'])) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (isset($issue['buyer_note']) && !empty($issue['buyer_note'])): ?>
                                                            <div class="defect-field">
                                                                <span class="defect-label">Buyer Notes:</span>
                                                                <span class="defect-value"><?= nl2br(htmlspecialchars($issue['buyer_note'])) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Issue Files/Photos -->
                                                        <?php
                                                        // Find files for this specific issue
                                                        // Issue ID format: issue-{categoryKey}-{index}
                                                        $issueId = "issue-{$cat}-{$issueIndex}";
                                                        $issue_files = [];
                                                        
                                                        // First, check if issue has files array (even without file_path)
                                                        if (isset($issue['files']) && is_array($issue['files']) && !empty($issue['files'])) {
                                                            foreach ($issue['files'] as $file) {
                                                                // Add files even if file_path is missing (for display purposes)
                                                                $issue_files[] = [
                                                                    'name' => $file['name'] ?? $file['original_filename'] ?? 'Unknown',
                                                                    'file_path' => $file['file_path'] ?? '',
                                                                    'type' => $file['type'] ?? 'unknown'
                                                                ];
                                                            }
                                                        }
                                                        
                                                        // Also check legal_papers for material defect issue photos/documents
                                                        // Look for documents with notes containing category and index
                                                        if (isset($docs_by_type['material_defect_photo']) || isset($docs_by_type['material_defect_document'])) {
                                                            $defect_docs = array_merge(
                                                                $docs_by_type['material_defect_photo'] ?? [],
                                                                $docs_by_type['material_defect_document'] ?? []
                                                            );
                                                            
                                                            foreach ($defect_docs as $doc) {
                                                                $notes = json_decode($doc['notes'] ?? '{}', true);
                                                                $doc_category = $notes['category'] ?? null;
                                                                $doc_index = $notes['index'] ?? null;
                                                                
                                                                // Check if this file is already added from $issue['files']
                                                                $already_added = false;
                                                                if (!empty($doc['file_path'])) {
                                                                    foreach ($issue_files as $existing_file) {
                                                                        if (!empty($existing_file['file_path']) && $existing_file['file_path'] === $doc['file_path']) {
                                                                            $already_added = true;
                                                                            break;
                                                                        }
                                                                    }
                                                                }
                                                                
                                                                if ($doc_category === $cat && $doc_index === $issueIndex && !empty($doc['file_path']) && !$already_added) {
                                                                    $issue_files[] = [
                                                                        'name' => $doc['original_filename'] ?? 'Unknown',
                                                                        'file_path' => $doc['file_path'],
                                                                        'type' => $doc['document_type'] ?? 'unknown'
                                                                    ];
                                                                }
                                                            }
                                                        }
                                                        ?>
                                                        <?php if (!empty($issue_files)): ?>
                                                        <div style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                                            <h6 style="font-size: 14px; font-weight: 600; margin-bottom: 12px; color: #1f2937;">Uploaded Attachments</h6>
                                                            <div class="documents-list">
                                                                <div class="document-item" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                                                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                                                                        <span class="document-label">Uploaded Documents:</span>
                                                                        <span class="document-status">
                                                                            <?php 
                                                                            $file_count = count($issue_files);
                                                                            echo $file_count > 1 ? $file_count . ' files uploaded' : '1 file uploaded';
                                                                            ?>
                                                                        </span>
                                                                        <span class="document-badge uploaded">Uploaded</span>
                                                                    </div>
                                                                    <div style="display: flex; gap: 8px;">
                                                                        <?php foreach ($issue_files as $file): ?>
                                                                            <?php if (!empty($file['file_path'])): ?>
                                                                            <a href="/<?= htmlspecialchars($file['file_path']) ?>" target="_blank" class="btn-view-document" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #1e5aff; color: white; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#1a4de6';" onmouseout="this.style.background='#1e5aff';">
                                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                                                    <circle cx="12" cy="12" r="3"></circle>
                                                                                </svg>
                                                                                View
                                                                            </a>
                                                                            <?php endif; ?>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php 
                                    endif;
                                endforeach; 
                                ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- STEP 5: Selling Plan -->
                    <?php if ($plan_details): ?>
                    <div class="preview-card">
                    <div class="preview-section">
                            <div class="section-header">
                                <h3 class="section-title">Step 5: Selling Plan</h3>
                                <button type="button" class="btn-edit" onclick="window.location.href='/seller_panel/listing/step5.php?draft_id=<?= $draft_id ?>'">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                                    Edit
                                </button>
                            </div>
                        <div class="selected-plan-card">
                            <h4><?= htmlspecialchars($plan_details['plan_name']) ?></h4>
                            <p class="plan-pricing">
                                <?php if ($plan_details['upfront_fee'] > 0): ?>
                                    CA$<?= number_format($plan_details['upfront_fee'], 0) ?>
                                    <?php if ($plan_details['percentage_fee'] > 0): ?>
                                        + <?= $plan_details['percentage_fee'] ?>% at closing
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?= $plan_details['percentage_fee'] ?>% at closing
                                <?php endif; ?>
                            </p>
                            <p><?= htmlspecialchars($plan_details['description']) ?></p>
                        </div>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>

                <!-- Publish Agreement -->
                <div class="publish-agreement">
                    <label class="agreement-label">
                        <input type="checkbox" id="agreeTerms" required>
                        <span>
                            I agree to the <a href="/terms.php" target="_blank">Terms of Service</a>, 
                            <a href="/privacy.php" target="_blank">Privacy Policy</a>, and 
                            <a href="/seller-terms.php" target="_blank">Seller Terms</a>.
                        </span>
                    </label>
                </div>
            </div>
        </main>

        <!-- Footer Navigation -->
        <footer class="footer-nav">
            <button type="button" class="btn-secondary" onclick="window.location.href='/seller_panel/listing/step5.php?draft_id=<?= $draft_id ?>'">
                Back
            </button>
            <button type="button" class="btn-primary btn-publish" id="publishBtn">
                🎉 Publish Listing
            </button>
        </footer>
    </div>

    <script>
        const postId = <?= $draft_id ?>;
    </script>
    <script src="js/preview.js"></script>
</body>
</html>
