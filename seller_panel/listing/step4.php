<?php
/**
 * ListLeap - Property Listing Step 4
 * Legal Documents & Required Information
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/seller_panel/listing/step4.php'));
    exit;
}

// Check if draft exists
$draft_id = isset($_GET['draft_id']) ? (int)$_GET['draft_id'] : ($_SESSION['draft_post_id'] ?? null);

if (isset($_GET['draft_id']) && $_GET['draft_id']) {
    $_SESSION['draft_post_id'] = (int)$_GET['draft_id'];
    $draft_id = (int)$_GET['draft_id'];
}

if (!$draft_id) {
    header('Location: /seller_panel/listing/step1.php');
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Get draft data
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$draft_id, $_SESSION['user_id']]);
    $draft = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Debug: Log legal_description_later value from database
    if (isset($draft['legal_description_later'])) {
        error_log("🔍 step4.php: Loaded legal_description_later from database: " . var_export($draft['legal_description_later'], true) . " (type: " . gettype($draft['legal_description_later']) . ")");
    } else {
        error_log("⚠️ step4.php: legal_description_later not found in draft data");
    }
    
    if (!$draft) {
        header('Location: /seller_panel/listing/step1.php');
        exit;
    }
    
    // Determine property type flags early (needed for document fetching)
    $property_type = $draft['property_type'] ?? '';
    $is_manufactured_mobile = (strpos(strtolower($property_type), 'manufactured') !== false || strpos(strtolower($property_type), 'mobile') !== false);
    $is_modular_container = (strpos(strtolower($property_type), 'modular') !== false || strpos(strtolower($property_type), 'container') !== false);
    $is_condo = isset($draft['property_type']) && strpos(strtolower($draft['property_type']), 'condo') !== false;
    
    // Initialize fee simple flags (will be set properly later when data is parsed)
    $is_mh_fee_simple = false;
    $is_mc_fee_simple = false;
    
    // Parse manufactured home data early to set $is_mh_fee_simple before document fetching
    if ($is_manufactured_mobile && !empty($draft['manufactured_home_data'])) {
        $decoded = json_decode($draft['manufactured_home_data'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $is_mh_fee_simple = ($decoded['ownership_type'] ?? '') === 'fee_simple';
        }
    }
    
    // Parse modular/container home data early to set $is_mc_fee_simple before document fetching
    if ($is_modular_container && !empty($draft['modular_container_data'])) {
        $decoded = json_decode($draft['modular_container_data'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $is_mc_fee_simple = ($decoded['ownership_type'] ?? '') === 'fee_simple';
        }
    }
    
    // Check if there's an accepted offer for this post
    $has_accepted_offer = false;
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM offers WHERE post_id = ? AND offer_status = 'accepted'");
        $stmt->execute([$draft_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $has_accepted_offer = ($result['cnt'] > 0);
    } catch (Exception $e) {
        error_log("Error checking accepted offer: " . $e->getMessage());
    }
    
    // Get existing legal documents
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
            error_log("Error fetching legal documents (alternative): " . $e2->getMessage());
        }
    }
    
    // Get RPR and Land Title documents for Manufactured/Mobile Home
    $mh_rpr_doc = null;
    $mh_land_title_doc = null;
    if ($is_manufactured_mobile && $is_mh_fee_simple) {
        try {
            // Get RPR documents
            $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? AND document_type IN ('rpr_title_insurance', 'city_compliance', 'mh_rpr') ORDER BY COALESCE(created_at, upload_date) DESC LIMIT 1");
            $stmt->execute([$draft_id]);
            $mh_rpr_doc = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get Land Title documents
            $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? AND document_type IN ('land_title', 'mh_land_title') ORDER BY COALESCE(created_at, upload_date) DESC LIMIT 1");
            $stmt->execute([$draft_id]);
            $mh_land_title_doc = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error fetching MH documents: " . $e->getMessage());
        }
    }
    
    // Group documents by type, removing duplicates (same post_id + document_type + original_filename)
    $docs_by_type = [];
    $seen_files = []; // Track seen files to prevent duplicates
    
    foreach ($legal_docs as $doc) {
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
            error_log("⚠️ Duplicate file detected and skipped: " . $original_filename . " (ID: " . $doc['id'] . ", Type: " . $doc_type . ")");
        }
    }
    
    // Debug: Log energy_equipment_docs count
    if (isset($docs_by_type['energy_equipment_docs'])) {
        error_log("🔍 step4.php: Found " . count($docs_by_type['energy_equipment_docs']) . " energy_equipment_docs files");
        foreach ($docs_by_type['energy_equipment_docs'] as $doc) {
            error_log("  - File: " . ($doc['original_filename'] ?? $doc['file_name'] ?? 'unknown') . " (ID: " . $doc['id'] . ")");
        }
    } else {
        error_log("⚠️ step4.php: No energy_equipment_docs found in docs_by_type");
    }
    
    // Get lawyers for dropdown
    $lawyers = [];
    try {
        $stmt = $pdo->query("SELECT lawyer_id, full_name, law_firm_name, email FROM lawyer WHERE status = 'active' ORDER BY full_name");
        $lawyers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching lawyers: " . $e->getMessage());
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
    
    // Parse material latent defects JSON
    $material_defects = null;
    if (!empty($draft['material_latent_defects'])) {
        $decoded = json_decode($draft['material_latent_defects'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $material_defects = $decoded;
        }
    }
    
    /**
     * Decode JSON stored in database, handling double-encoded strings and HTML entities.
     */
    $decodeJsonArray = function ($value): array {
        if (empty($value)) {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        $rawValue = $value;
        $attempts = [$rawValue];

        // If value still contains HTML entities, decode once for good measure
        $htmlDecoded = html_entity_decode($rawValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($htmlDecoded !== $rawValue) {
            $attempts[] = $htmlDecoded;
        }

        foreach ($attempts as $attempt) {
            $decoded = json_decode($attempt, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                if (is_array($decoded)) {
                    return $decoded;
                }
                if (is_string($decoded)) {
                    $secondPass = json_decode($decoded, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($secondPass)) {
                        return $secondPass;
                    }
                }
            }
        }

        return [];
    };

    // Parse included/excluded items
    // Parse included/excluded items with new JSON structure support
    $included_items_raw = $draft['unattached_goods'] ?? '';
    $excluded_items_raw = $draft['attached_goods_exceptions'] ?? '';
    
    // Initialize metadata
    $included_this_applies = false;
    $included_not_applicable = false;
    $included_walkthrough_disclaimer = false;
    $excluded_this_applies = false;
    $excluded_not_applicable = false;
    $excluded_walkthrough_disclaimer = false;
    
    // Parse included items (new format: {items: [], this_applies_to_me: bool, not_applicable: bool, walkthrough_disclaimer: bool})
    if (!empty($included_items_raw)) {
        $decoded = json_decode($included_items_raw, true);
        if (is_array($decoded) && isset($decoded['items'])) {
            // New format
            $included_items = $decoded['items'] ?? [];
            $included_this_applies = $decoded['this_applies_to_me'] ?? false;
            $included_not_applicable = $decoded['not_applicable'] ?? false;
            $included_walkthrough_disclaimer = $decoded['walkthrough_disclaimer'] ?? false;
        } else {
            // Old format (array of items)
            $included_items = $decodeJsonArray($included_items_raw);
        }
    } else {
        $included_items = [];
    }
    
    // Parse excluded items (new format)
    if (!empty($excluded_items_raw)) {
        $decoded = json_decode($excluded_items_raw, true);
        if (is_array($decoded) && isset($decoded['items'])) {
            // New format
            $excluded_items = $decoded['items'] ?? [];
            $excluded_this_applies = $decoded['this_applies_to_me'] ?? false;
            $excluded_not_applicable = $decoded['not_applicable'] ?? false;
            $excluded_walkthrough_disclaimer = $decoded['walkthrough_disclaimer'] ?? false;
        } else {
            // Old format (array of items)
            $excluded_items = $decodeJsonArray($excluded_items_raw);
        }
    } else {
        $excluded_items = [];
    }
    
    // Ensure arrays (handle legacy string lists)
    if (!empty($included_items) && is_array($included_items) && is_string($included_items[0] ?? null)) {
        $included_items = array_values($included_items);
    }
    if (!empty($excluded_items) && is_array($excluded_items) && is_string($excluded_items[0] ?? null)) {
        $excluded_items = array_values($excluded_items);
    }
    
    // Load existing item attachments from database
    try {
        $stmt = $pdo->prepare("SELECT * FROM legal_papers 
                               WHERE post_id = ? 
                               AND document_type IN ('item_attachment_photo', 'item_attachment_receipt')
                               ORDER BY COALESCE(created_at, upload_date) DESC");
        $stmt->execute([$draft_id]);
        $item_attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Group attachments by item_id and item_type
        $attachments_by_item = [];
        foreach ($item_attachments as $attachment) {
            $notes = json_decode($attachment['notes'] ?? '{}', true);
            if (isset($notes['item_id']) && isset($notes['item_type'])) {
                $item_id = $notes['item_id'];
                $item_type = $notes['item_type']; // 'included' or 'excluded'
                $attachment_type = $notes['attachment_type'] ?? ($attachment['document_type'] === 'item_attachment_photo' ? 'photo' : 'receipt');
                
                // Create key for grouping
                // Map 'included'/'excluded' to match item_id format
                // item_id format: 'unattached_X_Y' or 'attached_X_Y'
                $key = $item_type . '_' . $item_id;
                
                // Also store with alternative keys for flexible matching
                // Extract numeric parts from item_id for matching
                $numeric_keys = [];
                if (preg_match_all('/(\d+)/', $item_id, $matches)) {
                    foreach ($matches[1] as $num) {
                        $numeric_keys[] = $item_type . '_' . $num;
                        // Also try with prefix
                        if (strpos($item_id, 'unattached_') === 0) {
                            $numeric_keys[] = $item_type . '_unattached_' . $num;
                        } elseif (strpos($item_id, 'attached_') === 0) {
                            $numeric_keys[] = $item_type . '_attached_' . $num;
                        }
                    }
                }
                
                // Prepare file info
                $file_info = [
                    'original_filename' => $attachment['original_filename'],
                    'file_path' => $attachment['file_path'],
                    'file_size' => $attachment['file_size'] ?? 0,
                    'upload_date' => $attachment['upload_date'] ?? ($attachment['created_at'] ?? date('Y-m-d H:i:s')),
                    'attachment_type' => $attachment_type,
                    'legal_papers_id' => $attachment['id']
                ];
                
                // Store under primary key
                if (!isset($attachments_by_item[$key])) {
                    $attachments_by_item[$key] = ['photos' => [], 'receipts' => []];
                }
                
                if ($attachment_type === 'photo') {
                    $attachments_by_item[$key]['photos'][] = $file_info;
                } else {
                    $attachments_by_item[$key]['receipts'][] = $file_info;
                }
                
                // Also store under alternative numeric keys for flexible matching
                foreach ($numeric_keys as $alt_key) {
                    if (!isset($attachments_by_item[$alt_key])) {
                        $attachments_by_item[$alt_key] = ['photos' => [], 'receipts' => []];
                    }
                    if ($attachment_type === 'photo') {
                        $attachments_by_item[$alt_key]['photos'][] = $file_info;
                    } else {
                        $attachments_by_item[$alt_key]['receipts'][] = $file_info;
                    }
                }
            }
        }
        
        // Merge attachments into items
        // For included items (unattached)
        foreach ($included_items as $index => $item) {
            if (!is_array($item)) {
                $included_items[$index] = ['name' => $item, 'photos' => [], 'receipts' => []];
                $item = $included_items[$index];
            }
            
            // Initialize arrays
            if (!isset($included_items[$index]['photos'])) $included_items[$index]['photos'] = [];
            if (!isset($included_items[$index]['receipts'])) $included_items[$index]['receipts'] = [];
            
            $item_id = $item['item_id'] ?? null;
            $item_name = $item['name'] ?? '';
            
            // Try multiple matching strategies
            $matched_attachments = ['photos' => [], 'receipts' => []];
            
            if ($item_id) {
                // Strategy 1: Direct match by item_id
                $key = 'included_' . $item_id;
                if (isset($attachments_by_item[$key])) {
                    $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$key]['photos']);
                    $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$key]['receipts']);
                }
                
                // Strategy 2: Match by numeric parts of item_id (e.g., "unattached_1_123456" -> "1", "123456")
                if (preg_match_all('/(\d+)/', $item_id, $matches)) {
                    foreach ($matches[1] as $num) {
                        $num_key = 'included_' . $num;
                        if (isset($attachments_by_item[$num_key])) {
                            $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$num_key]['photos']);
                            $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$num_key]['receipts']);
                        }
                        
                        $unattached_key = 'included_unattached_' . $num;
                        if (isset($attachments_by_item[$unattached_key])) {
                            $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$unattached_key]['photos']);
                            $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$unattached_key]['receipts']);
                        }
                    }
                }
            }
            
            // Strategy 3: Try to match by index (fallback for items without item_id)
            if (empty($matched_attachments['photos']) && empty($matched_attachments['receipts'])) {
                // Get all included attachments and try to match by order
                $included_attachment_keys = array_filter(array_keys($attachments_by_item), function($key) {
                    return strpos($key, 'included_') === 0;
                });
                $included_attachment_keys = array_values($included_attachment_keys);
                
                if (isset($included_attachment_keys[$index])) {
                    $match_key = $included_attachment_keys[$index];
                    if (isset($attachments_by_item[$match_key])) {
                        $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$match_key]['photos']);
                        $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$match_key]['receipts']);
                    }
                }
            }
            
            // Remove duplicates from matched_attachments first (by legal_papers_id)
            $seen_photo_ids = [];
            $seen_receipt_ids = [];
            $unique_photos = [];
            $unique_receipts = [];
            
            foreach ($matched_attachments['photos'] as $photo) {
                $photo_id = $photo['legal_papers_id'] ?? null;
                if ($photo_id && !in_array($photo_id, $seen_photo_ids)) {
                    $seen_photo_ids[] = $photo_id;
                    $unique_photos[] = $photo;
                }
            }
            
            foreach ($matched_attachments['receipts'] as $receipt) {
                $receipt_id = $receipt['legal_papers_id'] ?? null;
                if ($receipt_id && !in_array($receipt_id, $seen_receipt_ids)) {
                    $seen_receipt_ids[] = $receipt_id;
                    $unique_receipts[] = $receipt;
                }
            }
            
            // Merge unique attachments without duplicates
            $existing_photo_ids = array_column($included_items[$index]['photos'], 'legal_papers_id');
            $existing_receipt_ids = array_column($included_items[$index]['receipts'], 'legal_papers_id');
            
            foreach ($unique_photos as $photo) {
                $photo_id = $photo['legal_papers_id'] ?? null;
                if ($photo_id && !in_array($photo_id, $existing_photo_ids)) {
                    $included_items[$index]['photos'][] = $photo;
                }
            }
            foreach ($unique_receipts as $receipt) {
                $receipt_id = $receipt['legal_papers_id'] ?? null;
                if ($receipt_id && !in_array($receipt_id, $existing_receipt_ids)) {
                    $included_items[$index]['receipts'][] = $receipt;
                }
            }
        }
        
        // For excluded items (attached)
        foreach ($excluded_items as $index => $item) {
            if (!is_array($item)) {
                $excluded_items[$index] = ['name' => $item, 'photos' => [], 'receipts' => []];
                $item = $excluded_items[$index];
            }
            
            // Initialize arrays
            if (!isset($excluded_items[$index]['photos'])) $excluded_items[$index]['photos'] = [];
            if (!isset($excluded_items[$index]['receipts'])) $excluded_items[$index]['receipts'] = [];
            
            $item_id = $item['item_id'] ?? null;
            $item_name = $item['name'] ?? '';
            
            // Try multiple matching strategies
            $matched_attachments = ['photos' => [], 'receipts' => []];
            
            if ($item_id) {
                // Strategy 1: Direct match by item_id
                $key = 'excluded_' . $item_id;
                if (isset($attachments_by_item[$key])) {
                    $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$key]['photos']);
                    $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$key]['receipts']);
                }
                
                // Strategy 2: Match by numeric parts of item_id (e.g., "attached_1_123456" -> "1", "123456")
                if (preg_match_all('/(\d+)/', $item_id, $matches)) {
                    foreach ($matches[1] as $num) {
                        $num_key = 'excluded_' . $num;
                        if (isset($attachments_by_item[$num_key])) {
                            $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$num_key]['photos']);
                            $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$num_key]['receipts']);
                        }
                        
                        $attached_key = 'excluded_attached_' . $num;
                        if (isset($attachments_by_item[$attached_key])) {
                            $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$attached_key]['photos']);
                            $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$attached_key]['receipts']);
                        }
                    }
                }
            }
            
            // Strategy 3: Try to match by index (fallback for items without item_id)
            if (empty($matched_attachments['photos']) && empty($matched_attachments['receipts'])) {
                // Get all excluded attachments and try to match by order
                $excluded_attachment_keys = array_filter(array_keys($attachments_by_item), function($key) {
                    return strpos($key, 'excluded_') === 0;
                });
                $excluded_attachment_keys = array_values($excluded_attachment_keys);
                
                if (isset($excluded_attachment_keys[$index])) {
                    $match_key = $excluded_attachment_keys[$index];
                    if (isset($attachments_by_item[$match_key])) {
                        $matched_attachments['photos'] = array_merge($matched_attachments['photos'], $attachments_by_item[$match_key]['photos']);
                        $matched_attachments['receipts'] = array_merge($matched_attachments['receipts'], $attachments_by_item[$match_key]['receipts']);
                    }
                }
            }
            
            // Remove duplicates from matched_attachments first (by legal_papers_id)
            $seen_photo_ids = [];
            $seen_receipt_ids = [];
            $unique_photos = [];
            $unique_receipts = [];
            
            foreach ($matched_attachments['photos'] as $photo) {
                $photo_id = $photo['legal_papers_id'] ?? null;
                if ($photo_id && !in_array($photo_id, $seen_photo_ids)) {
                    $seen_photo_ids[] = $photo_id;
                    $unique_photos[] = $photo;
                }
            }
            
            foreach ($matched_attachments['receipts'] as $receipt) {
                $receipt_id = $receipt['legal_papers_id'] ?? null;
                if ($receipt_id && !in_array($receipt_id, $seen_receipt_ids)) {
                    $seen_receipt_ids[] = $receipt_id;
                    $unique_receipts[] = $receipt;
                }
            }
            
            // Merge unique attachments without duplicates
            $existing_photo_ids = array_column($excluded_items[$index]['photos'], 'legal_papers_id');
            $existing_receipt_ids = array_column($excluded_items[$index]['receipts'], 'legal_papers_id');
            
            foreach ($unique_photos as $photo) {
                $photo_id = $photo['legal_papers_id'] ?? null;
                if ($photo_id && !in_array($photo_id, $existing_photo_ids)) {
                    $excluded_items[$index]['photos'][] = $photo;
                }
            }
            foreach ($unique_receipts as $receipt) {
                $receipt_id = $receipt['legal_papers_id'] ?? null;
                if ($receipt_id && !in_array($receipt_id, $existing_receipt_ids)) {
                    $excluded_items[$index]['receipts'][] = $receipt;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error loading item attachments: " . $e->getMessage());
        // Continue without attachments if there's an error
    }
    
    // Determine lawyer selection mode (default to dropdown, remove 'none' option)
    $lawyer_selection_mode = 'dropdown';
    if (!empty($draft['lawyer_id'])) {
        $lawyer_selection_mode = 'dropdown';
    } elseif (!empty($draft['manual_lawyer_info'])) {
        $lawyer_selection_mode = 'manual';
    } elseif (!empty($draft['trust_holder_info'])) {
        $lawyer_selection_mode = 'manual';
    }
    
    // Parse manual lawyer info if exists
    $manual_lawyer_info = null;
    if (!empty($draft['manual_lawyer_info'])) {
        $decoded = json_decode($draft['manual_lawyer_info'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $manual_lawyer_info = $decoded;
        }
    }
    
    // Parse tenancy information JSON
    $tenancy_data = null;
    if (!empty($draft['tenancy_info'])) {
        $decoded = json_decode($draft['tenancy_info'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $tenancy_data = $decoded;
        }
    }
    
    // Energy equipment is now handled in step2, but we still need to read it for legal text generation
    // This is done inline in the template where it's used
    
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
    
    // Parse manufactured home data to check if legal description exists
    $manufactured_home_data = null;
    $mh_legal_description = null;
    $is_mh_fee_simple = false;
    $has_mh_data = false;
    if (!empty($draft['manufactured_home_data'])) {
        $decoded = json_decode($draft['manufactured_home_data'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $manufactured_home_data = $decoded;
            $mh_legal_description = $manufactured_home_data['legal_description'] ?? null;
            $is_mh_fee_simple = ($manufactured_home_data['ownership_type'] ?? '') === 'fee_simple';
            
            // Check if any MH data was entered (not just empty values)
            $has_mh_data = !empty($manufactured_home_data['make_model_year']) || 
                          !empty($manufactured_home_data['serial_vin']) ||
                          !empty($manufactured_home_data['width']) ||
                          !empty($manufactured_home_data['length']) ||
                          !empty($manufactured_home_data['legal_description']) ||
                          !empty($manufactured_home_data['park_name']) ||
                          !empty($manufactured_home_data['lot_number']) ||
                          !empty($manufactured_home_data['pad_rent']) ||
                          !empty($manufactured_home_data['services']) ||
                          !empty($manufactured_home_data['park_services']) ||
                          !empty($manufactured_home_data['inclusions']) ||
                          !empty($manufactured_home_data['park_inclusions']);
        }
    }
    
    // Parse modular/container home data to check if legal description exists
    $modular_container_data = null;
    $mc_legal_description = null;
    $is_mc_fee_simple = false;
    $has_mc_data = false;
    if (!empty($draft['modular_container_data'])) {
        $decoded = json_decode($draft['modular_container_data'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $modular_container_data = $decoded;
            $mc_legal_description = $modular_container_data['legal_description_fee'] ?? null;
            $is_mc_fee_simple = ($modular_container_data['ownership_type'] ?? '') === 'fee_simple';
            
            // Check if any MC data was entered
            $has_mc_data = !empty($modular_container_data['year_built']) || 
                          !empty($modular_container_data['make_model']) ||
                          !empty($modular_container_data['width']) ||
                          !empty($modular_container_data['length']) ||
                          !empty($modular_container_data['legal_description_fee']) ||
                          !empty($modular_container_data['park_name']) ||
                          !empty($modular_container_data['lot_number']) ||
                          !empty($modular_container_data['pad_rent']);
        }
    }
    
    // Check property type to ensure it's manufactured/mobile home or modular/container home
    $property_type = $draft['property_type'] ?? '';
    $is_manufactured_mobile = (strpos(strtolower($property_type), 'manufactured') !== false || strpos(strtolower($property_type), 'mobile') !== false);
    $is_modular_container = (strpos(strtolower($property_type), 'modular') !== false || strpos(strtolower($property_type), 'container') !== false);
    
    // Only disable if it's manufactured/mobile home AND fee simple AND has legal description
    // OR if it's modular/container home AND fee simple AND has legal description
    $should_disable_legal_description = ($is_manufactured_mobile && $is_mh_fee_simple && $mh_legal_description) || 
                                        ($is_modular_container && $is_mc_fee_simple && $mc_legal_description);
    
    // Disable Legal Description and RPR sections if Manufactured/Mobile Home or Modular/Container Home is selected
    $should_disable_legal_and_rpr = $is_manufactured_mobile || $is_modular_container;
    
    // Check if property is condo (define early for use throughout the page)
    $is_condo = isset($draft['property_type']) && strpos(strtolower($draft['property_type']), 'condo') !== false;
    
    // Decode condo_data to get plan_number and unit_number for condos
    $condo_plan_number = '';
    $condo_unit_number = '';
    if ($is_condo && !empty($draft['condo_data'])) {
        $condo_data_raw = $draft['condo_data'];
        if (is_string($condo_data_raw)) {
            $condo_data_decoded = json_decode($condo_data_raw, true);
        } else if (is_array($condo_data_raw)) {
            $condo_data_decoded = $condo_data_raw;
        } else if (is_object($condo_data_raw)) {
            $condo_data_decoded = json_decode(json_encode($condo_data_raw), true);
        } else {
            $condo_data_decoded = null;
        }
        
        if ($condo_data_decoded && is_array($condo_data_decoded)) {
            $condo_plan_number = $condo_data_decoded['plan_number'] ?? '';
            $condo_unit_number = $condo_data_decoded['unit_number'] ?? '';
        }
    }
    
    // Get existing availability schedules
    $availability_schedules = [];
    try {
        $stmt = $pdo->prepare("SELECT * FROM availability_schedules WHERE post_id = ? ORDER BY start_date, start_time");
        $stmt->execute([$draft_id]);
        $availability_schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // Table might not exist yet
        error_log("Error fetching availability schedules: " . $e->getMessage());
    }
    
} catch (Exception $e) {
    error_log("Step4 error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Step 4: Legal Documents - ListLeap</title>
    <link rel="stylesheet" href="css/steps.css?v=<?= time() ?>">
    <link rel="stylesheet" href="css/step5.css?v=<?= time() ?>">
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
                <button class="questions-btn">Have questions?</button>
                <button class="save-exit-btn" id="saveExitBtn">Save & Exit</button>
            </div>
        </header>

        <!-- Progress Bar -->
        <div class="progress-bar">
            <div class="progress-fill" style="width: 67%;"></div>
        </div>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <!-- Step Info -->
                <div class="step-info">
                    <p class="step-label">Step 4</p>
                    <h1 class="step-title">Legal Documents & Required Information</h1>
                    <p class="step-description">
                        Complete required legal documentation and provide essential information for your listing.
                    </p>
                </div>

                <!-- Form -->
                <form id="step4Form" class="step-form" enctype="multipart/form-data">
                    <input type="hidden" name="post_id" value="<?= $draft_id ?>">
                    <input type="hidden" name="user_id" id="step4_user_id" value="<?= $_SESSION['user_id'] ?>">
                    
                    <!-- Expected Closing Date -->
                    <div class="form-section">
                        <label class="form-label">Expected Closing Date (Optional)</label>
                        <input 
                            type="date" 
                            name="expected_closing_date" 
                            class="form-input"
                            value="<?= htmlspecialchars($draft['expected_closing_date'] ?? '') ?>"
                        >
                        <p class="form-help">Estimated date for property closing</p>
                    </div>
                    
                    <!-- Marital Status (for Single Owner) -->
                    <div class="form-section">
                        <label class="form-label">Your Marital Status</label>
                        <p class="form-help" style="margin-bottom: 16px;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="16" x2="12" y2="12"></line>
                                <line x1="12" y1="8" x2="12.01" y2="8"></line>
                            </svg>
                            This information is required for legal compliance (Dower Act).
                        </p>
                        <div class="radio-cards" style="grid-template-columns: repeat(3, 1fr); gap: 12px;">
                            <?php
                            // Determine default marital status
                            // If owners_relationship is 'spouses', default to 'married'
                            // Otherwise, use the saved marital_status or default to 'single'
                            $defaultMaritalStatus = 'single';
                            
                            // Get owners_relationship from draft (check if column exists)
                            $ownersRelationship = '';
                            if (isset($draft['owners_relationship'])) {
                                $ownersRelationship = $draft['owners_relationship'];
                            }
                            
                            // Check if owners_relationship is 'spouses' (case-insensitive)
                            $isSpouses = !empty($ownersRelationship) && strtolower(trim($ownersRelationship)) === 'spouses';
                            
                            // Debug: Log all relevant values
                            error_log("step4.php: owners_relationship = " . var_export($ownersRelationship, true));
                            error_log("step4.php: marital_status = " . var_export($draft['marital_status'] ?? '', true));
                            error_log("step4.php: ownership_type = " . var_export($draft['ownership_type'] ?? '', true));
                            error_log("step4.php: isSpouses = " . var_export($isSpouses, true));
                            
                            if ($isSpouses) {
                                $defaultMaritalStatus = 'married';
                                error_log("step4.php: Setting defaultMaritalStatus to 'married' because owners_relationship is 'spouses'");
                            } elseif (!empty($draft['marital_status'])) {
                                $defaultMaritalStatus = $draft['marital_status'];
                                error_log("step4.php: Setting defaultMaritalStatus to saved value: " . $defaultMaritalStatus);
                            } else {
                                error_log("step4.php: Using default 'single'");
                            }
                            
                            error_log("step4.php: Final defaultMaritalStatus = " . $defaultMaritalStatus);
                            ?>
                            <label class="radio-card" <?= $isSpouses ? 'style="opacity: 0.5; pointer-events: none; cursor: not-allowed;"' : '' ?>>
                                <input type="radio" name="marital_status" value="single" <?= $defaultMaritalStatus === 'single' ? 'checked' : '' ?> <?= $isSpouses ? 'disabled' : '' ?>>
                                <div class="radio-card-content" style="padding: 16px 12px; min-height: 80px;">
                                    <svg class="card-icon" viewBox="0 0 24 24" fill="none" style="width: 24px; height: 24px; margin-bottom: 8px;">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                        <circle cx="12" cy="7" r="4"/>
                                    </svg>
                                    <span style="font-size: 13px;">Single</span>
                                </div>
                            </label>
                            <label class="radio-card" <?= $isSpouses ? 'style="opacity: 0.5; pointer-events: none; cursor: not-allowed;"' : '' ?>>
                                <input type="radio" name="marital_status" value="divorced" <?= $defaultMaritalStatus === 'divorced' ? 'checked' : '' ?> <?= $isSpouses ? 'disabled' : '' ?>>
                                <div class="radio-card-content" style="padding: 16px 12px; min-height: 80px;">
                                    <svg class="card-icon" viewBox="0 0 24 24" fill="none" style="width: 24px; height: 24px; margin-bottom: 8px;">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                        <circle cx="8.5" cy="7" r="4"/>
                                        <line x1="20" y1="8" x2="20" y1="14"/>
                                        <line x1="23" y1="11" x2="17" y1="11"/>
                                        <line x1="20" y1="8" x2="17" y1="11"/>
                                        <line x1="20" y1="14" x2="17" y1="11"/>
                                    </svg>
                                    <span style="font-size: 13px;">Divorced</span>
                                </div>
                            </label>
                            <label class="radio-card">
                                <input type="radio" name="marital_status" value="married" id="marital_status_married" <?= $defaultMaritalStatus === 'married' ? 'checked' : '' ?>>
                                <div class="radio-card-content" style="padding: 16px 12px; min-height: 80px;">
                                    <svg class="card-icon" viewBox="0 0 24 24" fill="none" style="width: 24px; height: 24px; margin-bottom: 8px;">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                        <circle cx="8.5" cy="7" r="4"/>
                                        <line x1="20" y1="8" x2="20" y1="14"/>
                                        <line x1="23" y1="11" x2="17" y1="11"/>
                                    </svg>
                                    <span style="font-size: 13px;">Married/AIP</span>
                                </div>
                            </label>
                        </div>

                        <!-- Spouse Information (shown only when Married is selected) -->
                        <div id="spouse-info-section" class="form-section" style="display: none; margin-top: 20px; opacity: 1; transform: translateY(0px); transition: 0.4s;">
                            <label class="form-label" style="margin-bottom: 12px;">Spouse/Partner Information (Not on Title)</label>
                            
                            <!-- Dower Process Badge -->
                            <div style="margin-bottom: 16px; padding: 12px 16px; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); border: 1px solid #60a5fa; border-radius: 8px;">
                                <div style="display: flex; align-items: start; gap: 10px;">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" style="flex-shrink: 0; margin-top: 2px;">
                                        <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <div style="flex: 1;">
                                        <p style="margin: 0 0 8px 0; color: #1e40af; font-size: 13px; font-weight: 600; line-height: 1.4;">
                                            📋 Dower Consent Process
                                        </p>
                                        <p style="margin: 0; color: #1e40af; font-size: 12px; line-height: 1.6;">
                                            A draft consent document will be automatically prepared and sent to your lawyer. <strong>Your spouse will sign at the closing stage</strong> via lawyer-supervised video signing session.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Name Fields -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                                <!-- Last Name (Family Name) -->
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Last Name (Family Name) *</label>
                                    <input type="text" 
                                           name="spouse_last_name" 
                                           id="spouse_last_name"
                                           class="form-input" 
                                           style="padding: 10px 12px; font-size: 14px;"
                                           placeholder="Last name"
                                           value="<?= htmlspecialchars($draft['spouse_last_name'] ?? '') ?>">
                                </div>
                                
                                <!-- First Name -->
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">First Name *</label>
                                    <input type="text" 
                                           name="spouse_first_name" 
                                           id="spouse_first_name"
                                           class="form-input" 
                                           style="padding: 10px 12px; font-size: 14px;"
                                           placeholder="First name"
                                           value="<?= htmlspecialchars($draft['spouse_first_name'] ?? '') ?>">
                                </div>
                                
                                <!-- Middle Name (Optional) -->
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Middle Name (Optional)</label>
                                    <input type="text" 
                                           name="spouse_middle_name" 
                                           id="spouse_middle_name"
                                           class="form-input" 
                                           style="padding: 10px 12px; font-size: 14px;"
                                           placeholder="Middle name"
                                           value="<?= htmlspecialchars($draft['spouse_middle_name'] ?? '') ?>">
                                </div>
                            </div>

                            <!-- Contact Fields -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Email Address *</label>
                                    <input type="email" 
                                           name="spouse_email" 
                                           id="spouse_email"
                                           class="form-input" 
                                           style="padding: 10px 12px; font-size: 14px;"
                                           placeholder="spouse@example.com"
                                           value="<?= htmlspecialchars($draft['spouse_email'] ?? '') ?>">
                                </div>
                                
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Phone Number *</label>
                                    <input type="tel" 
                                           name="spouse_phone" 
                                           id="spouse_phone"
                                           class="form-input" 
                                           style="padding: 10px 12px; font-size: 14px;"
                                           placeholder="(403) 555-1234"
                                           value="<?= htmlspecialchars($draft['spouse_phone'] ?? '') ?>">
                                </div>
                            </div>

                            <!-- Preferred Time Zone & Availability -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 12px;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Time Zone</label>
                                    <select name="spouse_timezone" id="spouse_timezone" class="form-select" style="padding: 10px 12px; font-size: 14px;">
                                        <option value="America/Edmonton" <?= ($draft['spouse_timezone'] ?? '') === 'America/Edmonton' ? 'selected' : '' ?>>Mountain Time (MT)</option>
                                        <option value="America/Vancouver" <?= ($draft['spouse_timezone'] ?? '') === 'America/Vancouver' ? 'selected' : '' ?>>Pacific Time (PT)</option>
                                        <option value="America/Winnipeg" <?= ($draft['spouse_timezone'] ?? '') === 'America/Winnipeg' ? 'selected' : '' ?>>Central Time (CT)</option>
                                        <option value="America/Toronto" <?= ($draft['spouse_timezone'] ?? '') === 'America/Toronto' ? 'selected' : '' ?>>Eastern Time (ET)</option>
                                    </select>
                                </div>
                                
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="margin-bottom: 6px; font-size: 13px;">Preferred Availability</label>
                                    <select name="spouse_availability" id="spouse_availability" class="form-select" style="padding: 10px 12px; font-size: 14px;">
                                        <option value="morning" <?= ($draft['spouse_availability'] ?? '') === 'morning' ? 'selected' : '' ?>>Morning (9 AM - 12 PM)</option>
                                        <option value="afternoon" <?= ($draft['spouse_availability'] ?? '') === 'afternoon' ? 'selected' : '' ?>>Afternoon (12 PM - 5 PM)</option>
                                        <option value="evening" <?= ($draft['spouse_availability'] ?? '') === 'evening' ? 'selected' : '' ?>>Evening (5 PM - 8 PM)</option>
                                        <option value="flexible" <?= ($draft['spouse_availability'] ?? '') === 'flexible' ? 'selected' : '' ?>>Flexible (Any time)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Dower Status Badge -->
                        <div id="dower-status-badge" style="display: none; margin-top: 15px; padding: 14px 18px; background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%); border: 2px solid #fb923c; border-radius: 10px; box-shadow: 0 2px 10px rgba(251, 146, 60, 0.15);">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="background: #fff; border-radius: 50%; padding: 8px; display: flex; align-items: center; justify-content: center;">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#ea580c" stroke-width="2.5">
                                        <path d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                        <span style="background: #ea580c; color: white; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 12px; text-transform: uppercase; letter-spacing: 0.5px;">Dower: Pending</span>
                                        <span style="color: #9a3412; font-size: 13px; font-weight: 600;">To be signed at closing</span>
                                    </div>
                                    <p style="margin: 0; color: #9a3412; font-size: 12px; line-height: 1.5;">
                                        <strong>Owner: 1 (Married)</strong> • Draft consent document will be auto-generated and sent to your lawyer.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Dower Rights Alert -->
                        <div id="dower-rights-alert" style="display: none; margin-top: 15px; padding: 16px; background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); border: 1px solid #2196f3; border-radius: 8px; box-shadow: 0 2px 8px rgba(33, 150, 243, 0.1);">
                            <div style="display: flex; align-items: flex-start; gap: 12px;">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2196f3" stroke-width="2" style="flex-shrink: 0; margin-top: 2px;">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <line x1="12" y1="16" x2="12" y2="12"></line>
                                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                                </svg>
                                <div style="flex: 1;">
                                    <h4 style="margin: 0 0 8px 0; color: #1565c0; font-size: 16px; font-weight: 600;">⚖️ About Dower Rights</h4>
                                    <div style="color: #424242; line-height: 1.6; font-size: 14px;">
                                        <p style="margin: 0 0 10px 0;"><strong>What you need to know:</strong></p>
                                        <ul style="margin: 0 0 12px 0; padding-left: 20px; color: #424242;">
                                            <li style="margin-bottom: 6px;">
                                                <strong>For listing & offers:</strong> Only you (the registered owner) need to sign documents.
                                            </li>
                                            <li style="margin-bottom: 6px;">
                                                <strong>For closing:</strong> Your spouse will sign Dower Consent with the lawyer via video call.
                                            </li>
                                            <li style="margin-bottom: 6px;">
                                                <strong>Right now:</strong> We just need their contact information. No action required yet.
                                            </li>
                                        </ul>
                                        <div style="background: rgba(255, 255, 255, 0.6); padding: 10px 12px; border-radius: 6px; border-left: 3px solid #2196f3;">
                                            <p style="margin: 0; font-size: 13px; color: #0d47a1; line-height: 1.6;">
                                                📋 <strong>Auto-Generated Document:</strong> Upon listing completion, a draft Dower Consent (v0) will be created with property and owner details, then forwarded to your lawyer. The final signed version will be completed at closing via lawyer-supervised video signing.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Seller is Builder -->
                    <?php
                    try {
                        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS 
                                             WHERE TABLE_SCHEMA = DATABASE() 
                                             AND TABLE_NAME = 'post' 
                                             AND COLUMN_NAME = 'seller_is_builder'");
                        $result = $stmt->fetch(PDO::FETCH_ASSOC);
                        $seller_is_builder_exists = ($result['cnt'] > 0);
                    } catch (Exception $e) {
                        $seller_is_builder_exists = false;
                    }
                    
                    if ($seller_is_builder_exists):
                    ?>
                    <div class="form-section">
                        <label class="form-label">Are you a registered builder?</label>
                        <div class="radio-group">
                            <label class="radio-label">
                                <input 
                                    type="radio" 
                                    name="seller_is_builder" 
                                    value="0" 
                                    <?= (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 0) ? 'checked' : '' ?>
                                >
                                <span>No</span>
                            </label>
                            <label class="radio-label">
                                <input 
                                    type="radio" 
                                    name="seller_is_builder" 
                                    value="1" 
                                    <?= (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 1) ? 'checked' : '' ?>
                                >
                                <span>Yes</span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- Builder Information (shown if yes) -->
                    <div class="form-section" id="builderInfoContainer" style="display: <?= (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 1) ? 'block' : 'none' ?>;">
                        <label class="form-label">Builder Information</label>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">Legal Name</label>
                                <input 
                                    type="text" 
                                    name="builder_legal_name" 
                                    id="builder_legal_name"
                                    class="form-input"
                                    value="<?= htmlspecialchars($seller_info['builder_legal_name'] ?? '') ?>"
                                    <?= (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 1) ? 'required' : '' ?>
                                >
                            </div>
                            <div class="form-group">
                                <label class="form-label">GST Business Number *</label>
                                <input 
                                    type="text" 
                                    name="gst_business_number" 
                                    id="gst_business_number"
                                    class="form-input"
                                    value="<?= htmlspecialchars($seller_info['gst_business_number'] ?? '') ?>"
                                    <?= (isset($draft['seller_is_builder']) && $draft['seller_is_builder'] == 1) ? 'required' : '' ?>
                                >
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">Authorized Officer Name</label>
                                <input 
                                    type="text" 
                                    name="authorized_officer_name" 
                                    class="form-input"
                                    value="<?= htmlspecialchars($seller_info['authorized_officer_name'] ?? '') ?>"
                                >
                            </div>
                            <div class="form-group">
                                <label class="form-label">Officer Title</label>
                                <input 
                                    type="text" 
                                    name="officer_title" 
                                    class="form-input"
                                    value="<?= htmlspecialchars($seller_info['officer_title'] ?? '') ?>"
                                >
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Company Address</label>
                            <textarea 
                                name="company_address" 
                                class="form-input"
                                rows="2"
                            ><?= htmlspecialchars($seller_info['company_address'] ?? '') ?></textarea>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">Contact Email</label>
                                <input 
                                    type="email" 
                                    name="contact_email" 
                                    class="form-input"
                                    value="<?= htmlspecialchars($seller_info['contact_email'] ?? '') ?>"
                                >
                            </div>
                            <div class="form-group">
                                <label class="form-label">Contact Phone</label>
                                <input 
                                    type="tel" 
                                    name="contact_phone" 
                                    id="contact_phone"
                                    class="form-input"
                                    pattern="[0-9]+"
                                    placeholder="e.g., 4031234567"
                                    value="<?= htmlspecialchars($seller_info['contact_phone'] ?? '') ?>"
                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                >
                                <span class="form-hint">Numbers only (no spaces, dashes, or other characters)</span>
                            </div>
                        </div>
                    </div>
                            <?php endif; ?>
                            
                    <!-- Lawyer Selection -->
                    <div class="form-section">
                        <label class="form-label">Trust Holder / Lawyer *</label>
                        <div class="radio-group">
                            <label class="radio-label">
                                <input 
                                    type="radio" 
                                    name="lawyer_selection_mode" 
                                    value="dropdown" 
                                    <?= $lawyer_selection_mode === 'dropdown' ? 'checked' : '' ?>
                                    onchange="handleLawyerSelectionChange('dropdown')"
                                >
                                <span>Select from SimpleClose partnership lawyer</span>
                            </label>
                            <label class="radio-label">
                                <input 
                                    type="radio" 
                                    name="lawyer_selection_mode" 
                                    value="manual" 
                                    <?= $lawyer_selection_mode === 'manual' ? 'checked' : '' ?>
                                    onchange="handleLawyerSelectionChange('manual')"
                                >
                                <span>Enter manually</span>
                            </label>
                        </div>
                        
                        <!-- Lawyer Dropdown -->
                        <div id="lawyerDropdownContainer" style="display: <?= $lawyer_selection_mode === 'dropdown' ? 'block' : 'none' ?>; margin-top: 16px;">
                            <select 
                                name="lawyer_id" 
                                id="lawyer_id"
                                class="form-input"
                                <?= $lawyer_selection_mode === 'dropdown' ? 'required' : '' ?>
                            >
                                <option value="">Select a lawyer</option>
                                <?php foreach ($lawyers as $lawyer): ?>
                                    <option 
                                        value="<?= $lawyer['lawyer_id'] ?>" 
                                        <?= (isset($draft['lawyer_id']) && $draft['lawyer_id'] == $lawyer['lawyer_id']) ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($lawyer['full_name']) ?>
                                        <?= !empty($lawyer['law_firm_name']) ? ' - ' . htmlspecialchars($lawyer['law_firm_name']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Manual Input Form -->
                        <div id="lawyerManualContainer" style="display: <?= $lawyer_selection_mode === 'manual' ? 'block' : 'none' ?>; margin-top: 16px;">
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Firm Name *</label>
                                    <input 
                                        type="text" 
                                        name="manual_lawyer_firm_name" 
                                        id="manual_lawyer_firm_name"
                                        class="form-input"
                                        placeholder="Law firm name"
                                        value="<?= htmlspecialchars($manual_lawyer_info['firm_name'] ?? '') ?>"
                                        <?= $lawyer_selection_mode === 'manual' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Lawyer Name</label>
                                    <input 
                                        type="text" 
                                        name="manual_lawyer_name" 
                                        id="manual_lawyer_name"
                                        class="form-input"
                                        placeholder="Lawyer's full name"
                                        value="<?= htmlspecialchars($manual_lawyer_info['lawyer_name'] ?? '') ?>"
                                        <?= $lawyer_selection_mode === 'manual' ? 'required' : '' ?>
                                    >
                                </div>
                            </div>
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Work Email</label>
                                    <input 
                                        type="email" 
                                        name="manual_lawyer_email" 
                                        id="manual_lawyer_email"
                                        class="form-input"
                                        placeholder="lawyer@firm.com"
                                        value="<?= htmlspecialchars($manual_lawyer_info['work_email'] ?? '') ?>"
                                        <?= $lawyer_selection_mode === 'manual' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Phone</label>
                                    <input 
                                        type="tel" 
                                        name="manual_lawyer_phone" 
                                        id="manual_lawyer_phone"
                                        class="form-input"
                                        placeholder="(403) 555-1234"
                                        value="<?= htmlspecialchars($manual_lawyer_info['phone'] ?? '') ?>"
                                        <?= $lawyer_selection_mode === 'manual' ? 'required' : '' ?>
                                    >
                                </div>
                            </div>
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Province / Law Society</label>
                                    <input 
                                        type="text" 
                                        name="manual_lawyer_province" 
                                        id="manual_lawyer_province"
                                        class="form-input"
                                        placeholder="e.g., Alberta / LSA"
                                        value="<?= htmlspecialchars($manual_lawyer_info['province'] ?? '') ?>"
                                        <?= $lawyer_selection_mode === 'manual' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Preferred Contact Window</label>
                                    <input 
                                        type="text" 
                                        name="manual_lawyer_contact_window" 
                                        id="manual_lawyer_contact_window"
                                        class="form-input"
                                        placeholder="e.g., 9-5 MT"
                                        value="<?= htmlspecialchars($manual_lawyer_info['contact_window'] ?? '') ?>"
                                    >
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Office Address</label>
                                <input 
                                    type="text" 
                                    name="manual_lawyer_address" 
                                    id="manual_lawyer_address"
                                    class="form-input"
                                    placeholder="City, Postal Code"
                                    value="<?= htmlspecialchars($manual_lawyer_info['office_address'] ?? '') ?>"
                                >
                            </div>
                        </div>
                    </div>
                    
                    <!-- Tenancy Information -->
                    <div class="form-section">
                        <label class="form-label">Tenancy Information</label>
                        <p class="form-help" style="margin-bottom: 16px;">Is the property occupied? If tenant-occupied, will you deliver vacant possession or buyer assume tenancy?</p>
                        
                        <?php 
                        $tenancy_status = $tenancy_data['status'] ?? 'owner';
                        $handover_type = $tenancy_data['handover'] ?? 'vacant_on_closing';
                        $lease_data = $tenancy_data['lease'] ?? [];
                        $vacant_notice = $tenancy_data['vacant_notice'] ?? [];
                        // Get vacant notice status (default to 'later' if not set)
                        $vacant_notice_status = $vacant_notice['status'] ?? 'later';
                        ?>
                        
                        <!-- Status Toggle -->
                        <div class="form-group" style="margin-bottom: 20px;">
                            <div class="radio-group" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                                <label class="radio-label">
                                    <input 
                                        type="radio" 
                                        name="tenancy_status" 
                                        value="owner" 
                                        id="tenancy_owner"
                                        <?= $tenancy_status === 'owner' ? 'checked' : '' ?>
                                        onchange="handleTenancyStatusChange('owner')"
                                    >
                                    <span>Owner-occupied</span>
                                </label>
                                <label class="radio-label">
                                    <input 
                                        type="radio" 
                                        name="tenancy_status" 
                                        value="vacant" 
                                        id="tenancy_vacant"
                                        <?= $tenancy_status === 'vacant' ? 'checked' : '' ?>
                                        onchange="handleTenancyStatusChange('vacant')"
                                    >
                                    <span>Vacant</span>
                                </label>
                                <label class="radio-label">
                                    <input 
                                        type="radio" 
                                        name="tenancy_status" 
                                        value="tenant" 
                                        id="tenancy_tenant"
                                        <?= $tenancy_status === 'tenant' ? 'checked' : '' ?>
                                        onchange="handleTenancyStatusChange('tenant')"
                                    >
                                    <span>Tenant-occupied *</span>
                                </label>
                                <label class="radio-label">
                                    <input 
                                        type="radio" 
                                        name="tenancy_status" 
                                        value="short_term" 
                                        id="tenancy_short_term"
                                        <?= $tenancy_status === 'short_term' ? 'checked' : '' ?>
                                        onchange="handleTenancyStatusChange('short_term')"
                                    >
                                    <span>Short-term rental (Airbnb, etc.)</span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Tenant-occupied Required Fields -->
                        <div id="tenancyDetailsSection" style="display: <?= $tenancy_status === 'tenant' ? 'block' : 'none' ?>; margin-top: 24px; padding: 20px; background: #f9fafb; border-radius: 12px; border: 1px solid #e5e7eb;">
                            <div style="margin-bottom: 20px;">
                                <h3 style="font-size: 16px; font-weight: 600; color: #1f2937; margin: 0 0 8px 0;">Tenancy Details (Required)</h3>
                                <p style="font-size: 13px; color: #6b7280; margin: 0;">Deposit and rent information will be reflected in the statement of adjustments.</p>
                            </div>
                            
                            <!-- Handover Type -->
                            <div class="form-group" style="margin-bottom: 20px;">
                                <label class="form-label" style="font-weight: 600;">Handover Type *</label>
                                <div class="radio-group">
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="tenancy_handover" 
                                            value="vacant_on_closing" 
                                            id="handover_vacant"
                                            <?= $handover_type === 'vacant_on_closing' ? 'checked' : '' ?>
                                            onchange="handleHandoverTypeChange('vacant')"
                                        >
                                        <span>Vacant possession on closing</span>
                                    </label>
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="tenancy_handover" 
                                            value="assume_on_closing" 
                                            id="handover_assume"
                                            <?= $handover_type === 'assume_on_closing' ? 'checked' : '' ?>
                                            onchange="handleHandoverTypeChange('assume')"
                                        >
                                        <span>Buyer assumes existing tenancy</span>
                                    </label>
                                </div>
                                <div id="vacantNoticeBadge" style="margin-top: 12px; display: <?= $handover_type === 'vacant_on_closing' ? 'block' : 'none' ?>;">
                                    <span class="badge badge-required" style="background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 8px 12px; font-size: 13px; font-weight: 600;">
                                        ⚠️ Legal notice to terminate required. Notice must be uploaded before conditions removal.
                                    </span>
                                </div>
                            </div>
                            
                            <!-- Vacant Summary Section (shown when vacant possession is selected) -->
                            <div id="vacantSummarySection" style="display: <?= $handover_type === 'vacant_on_closing' ? 'block' : 'none' ?>; margin-top: 20px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <h4 style="font-size: 14px; font-weight: 600; color: #1f2937; margin: 0 0 12px 0;">Vacant Possession Summary</h4>
                                <div class="form-group">
                                    <label class="form-label">Summary Statement *</label>
                                    <textarea 
                                        name="vacant_summary" 
                                        id="vacant_summary"
                                        class="form-input" 
                                        rows="3"
                                        placeholder="e.g., Property has no tenants. Seller confirms vacant possession will be delivered on closing date."
                                        required
                                    ><?= htmlspecialchars($tenancy_data['vacant_summary'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280;">Please provide a clear statement confirming that there are no tenants.</small>
                                </div>
                            </div>
                            
                            <!-- Vacant Notice Section (for vacant possession) - MUST be outside tenancyDetailsForm -->
                            <div id="vacantNoticeSection" style="display: <?= $handover_type === 'vacant_on_closing' ? 'block' : 'none' ?>; margin-top: 20px; padding: 16px; background: #ffffff; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <h4 style="font-size: 14px; font-weight: 600; color: #1f2937; margin: 0 0 12px 0;">Notice to Terminate Tenancy</h4>
                                <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                    <div class="form-group">
                                        <label class="checkbox-label">
                                            <input 
                                                type="checkbox" 
                                                name="notice_served" 
                                                id="notice_served"
                                                <?= ($vacant_notice['served'] ?? false) ? 'checked' : '' ?>
                                                onchange="handleNoticeServedChange()"
                                            >
                                            <span>Notice has been served</span>
                                        </label>
                                    </div>
                                    <div class="form-group" id="noticeDateContainer" style="display: <?= ($vacant_notice['served'] ?? false) ? 'block' : 'none' ?>;">
                                        <label class="form-label">Notice Served On</label>
                                        <input 
                                            type="date" 
                                            name="notice_served_on" 
                                            id="notice_served_on"
                                            class="form-input" 
                                            value="<?= htmlspecialchars($vacant_notice['served_on'] ?? '') ?>"
                                        >
                                    </div>
                                </div>
                                
                                <!-- Radio buttons for notice document status -->
                                <div class="form-group" style="margin-bottom: 16px;">
                                    <div class="radio-group">
                                        <label class="radio-label">
                                            <input 
                                                type="radio" 
                                                name="vacant_notice_status" 
                                                value="has" 
                                                id="vacant_notice_has"
                                                <?= $vacant_notice_status === 'has' ? 'checked' : '' ?>
                                                onchange="handleVacantNoticeStatusChange('has')"
                                            >
                                            <span>I have notice document available</span>
                                        </label>
                                        <label class="radio-label">
                                            <input 
                                                type="radio" 
                                                name="vacant_notice_status" 
                                                value="later" 
                                                id="vacant_notice_later"
                                                <?= $vacant_notice_status === 'later' ? 'checked' : '' ?>
                                                onchange="handleVacantNoticeStatusChange('later')"
                                            >
                                            <span>I will upload later</span>
                                        </label>
                                    </div>
                                </div>
                                
                                <!-- Badge Display for "I will upload later" -->
                                <div id="vacantNoticeLaterBadgeContainer" style="margin-top: 12px; display: <?= $vacant_notice_status === 'later' ? 'block' : 'none' ?>;">
                                    <span class="badge badge-required" style="background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 8px 12px; font-size: 13px; font-weight: 600;">
                                        ⚠️ Must be submitted before conditions removal
                                    </span>
                                </div>
                                
                                <!-- Upload area (shown when "I have notice document available" is selected) -->
                                <div id="vacantNoticeUploadArea" style="display: <?= $vacant_notice_status === 'has' ? 'block' : 'none' ?>; margin-top: 16px;">
                                    <div class="form-group">
                                        <label class="form-label">Notice Document (PDF)</label>
                                        <div class="upload-area" style="padding: 16px;">
                                            <input type="file" id="vacant_notice_doc" accept=".pdf" style="display: none;">
                                            <label for="vacant_notice_doc" class="upload-content">
                                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span>Click to upload notice document</span>
                                                <small>or drag and drop</small>
                                            </label>
                                        </div>
                                        <!-- Uploaded Files Badges Container -->
                                        <div class="uploaded-files-container" id="vacantNoticeFilesContainer" style="margin-top: 12px;">
                                            <?php if ($vacant_notice_status === 'has' && isset($docs_by_type['vacant_notice'])): ?>
                                                <?php foreach ($docs_by_type['vacant_notice'] as $doc): ?>
                                                    <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                            <polyline points="14 2 14 8 20 8"/>
                                                        </svg>
                                                        <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                        <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="vacant_notice" onclick="deleteUploadedFile(this)">×</button>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Tenancy Details Form (shown when assume tenancy is selected) -->
                            <div id="tenancyDetailsForm" style="display: <?= $handover_type === 'assume_on_closing' ? 'block' : 'none' ?>;">
                            <!-- Lease Type -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Lease Type *</label>
                                    <select name="lease_type" id="lease_type" class="form-input" <?= $tenancy_status === 'tenant' ? 'required' : '' ?>>
                                        <option value="">Select type</option>
                                        <option value="long" <?= ($lease_data['type'] ?? '') === 'long' ? 'selected' : '' ?>>Long-term lease</option>
                                        <option value="short" <?= ($lease_data['type'] ?? '') === 'short' ? 'selected' : '' ?>>Short-term lease</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Number of Tenants (Adults) *</label>
                                    <input 
                                        type="number" 
                                        name="tenant_count" 
                                        id="tenant_count"
                                        class="form-input" 
                                        min="1" 
                                        value="<?= htmlspecialchars($lease_data['tenant_count'] ?? '') ?>"
                                        <?= $tenancy_status === 'tenant' ? 'required' : '' ?>
                            >
                                </div>
                            </div>
                            
                            <!-- Lease Dates -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Lease Start Date *</label>
                                    <input 
                                        type="date" 
                                        name="lease_start" 
                                        id="lease_start"
                                        class="form-input" 
                                        value="<?= htmlspecialchars($lease_data['start'] ?? '') ?>"
                                        <?= $tenancy_status === 'tenant' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Lease End Date (or month-to-month)</label>
                                    <input 
                                        type="date" 
                                        name="lease_end" 
                                        id="lease_end"
                                        class="form-input" 
                                        value="<?= htmlspecialchars($lease_data['end'] ?? '') ?>"
                                    >
                                    <small style="font-size: 12px; color: #6b7280;">Leave empty if month-to-month</small>
                                </div>
                            </div>
                            
                            <!-- Rent Amount and Frequency -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Monthly Rent Amount *</label>
                                    <input 
                                        type="number" 
                                        name="rent_amount" 
                                        id="rent_amount"
                                        class="form-input" 
                                        min="0" 
                                        step="0.01"
                                        value="<?= htmlspecialchars($lease_data['rent_amount'] ?? '') ?>"
                                        <?= $tenancy_status === 'tenant' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Payment Frequency *</label>
                                    <select name="rent_frequency" id="rent_frequency" class="form-input" <?= $tenancy_status === 'tenant' ? 'required' : '' ?>>
                                        <option value="">Select frequency</option>
                                        <option value="monthly" <?= ($lease_data['frequency'] ?? '') === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                                        <option value="biweekly" <?= ($lease_data['frequency'] ?? '') === 'biweekly' ? 'selected' : '' ?>>Bi-weekly</option>
                                        <option value="weekly" <?= ($lease_data['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Utilities Included</label>
                                    <?php
                                    // Get saved utilities from tenancy_data
                                    $saved_utilities = [];
                                    if (isset($tenancy_data['lease']['includes']) && is_array($tenancy_data['lease']['includes'])) {
                                        $saved_utilities = $tenancy_data['lease']['includes'];
                                    }
                                    ?>
                                    <div id="utilities-container" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-top: 8px;">
                                        <label class="utility-button" data-utility="heat" style="
                                            display: inline-flex;
                                            align-items: center;
                                            justify-content: center;
                                            padding: 8px 13px;
                                            background: <?= in_array('heat', $saved_utilities) ? '#3b82f6' : '#ffffff' ?>;
                                            border: 1px solid <?= in_array('heat', $saved_utilities) ? '#2563eb' : '#d1d5db' ?>;
                                            border-radius: 8px;
                                            font-size: 14px;
                                            font-weight: 500;
                                            color: <?= in_array('heat', $saved_utilities) ? '#ffffff' : '#374151' ?>;
                                            cursor: pointer;
                                            transition: all 0.2s ease;
                                            text-align: center;
                                        ">
                                            <input 
                                                type="checkbox" 
                                                name="utilities[]" 
                                                value="heat"
                                                style="display: none;"
                                                <?= in_array('heat', $saved_utilities) ? 'checked' : '' ?>
                                            >
                                            <span>Heat</span>
                                        </label>
                                        <label class="utility-button" data-utility="water" style="
                                            display: inline-flex;
                                            align-items: center;
                                            justify-content: center;
                                            padding: 8px 13px;
                                            background: <?= in_array('water', $saved_utilities) ? '#3b82f6' : '#ffffff' ?>;
                                            border: 1px solid <?= in_array('water', $saved_utilities) ? '#2563eb' : '#d1d5db' ?>;
                                            border-radius: 8px;
                                            font-size: 14px;
                                            font-weight: 500;
                                            color: <?= in_array('water', $saved_utilities) ? '#ffffff' : '#374151' ?>;
                                            cursor: pointer;
                                            transition: all 0.2s ease;
                                            text-align: center;
                                        ">
                                            <input 
                                                type="checkbox" 
                                                name="utilities[]" 
                                                value="water"
                                                style="display: none;"
                                                <?= in_array('water', $saved_utilities) ? 'checked' : '' ?>
                                            >
                                            <span>Water</span>
                                        </label>
                                        <label class="utility-button" data-utility="electricity" style="
                                            display: inline-flex;
                                            align-items: center;
                                            justify-content: center;
                                            padding: 8px 13px;
                                            background: <?= in_array('electricity', $saved_utilities) ? '#3b82f6' : '#ffffff' ?>;
                                            border: 1px solid <?= in_array('electricity', $saved_utilities) ? '#2563eb' : '#d1d5db' ?>;
                                            border-radius: 8px;
                                            font-size: 14px;
                                            font-weight: 500;
                                            color: <?= in_array('electricity', $saved_utilities) ? '#ffffff' : '#374151' ?>;
                                            cursor: pointer;
                                            transition: all 0.2s ease;
                                            text-align: center;
                                        ">
                                            <input 
                                                type="checkbox" 
                                                name="utilities[]" 
                                                value="electricity"
                                                style="display: none;"
                                                <?= in_array('electricity', $saved_utilities) ? 'checked' : '' ?>
                                            >
                                            <span>Electricity</span>
                                        </label>
                                        <label class="utility-button" data-utility="internet" style="
                                            display: inline-flex;
                                            align-items: center;
                                            justify-content: center;
                                            padding: 8px 13px;
                                            background: <?= in_array('internet', $saved_utilities) ? '#3b82f6' : '#ffffff' ?>;
                                            border: 1px solid <?= in_array('internet', $saved_utilities) ? '#2563eb' : '#d1d5db' ?>;
                                            border-radius: 8px;
                                            font-size: 14px;
                                            font-weight: 500;
                                            color: <?= in_array('internet', $saved_utilities) ? '#ffffff' : '#374151' ?>;
                                            cursor: pointer;
                                            transition: all 0.2s ease;
                                            text-align: center;
                                        ">
                                            <input 
                                                type="checkbox" 
                                                name="utilities[]" 
                                                value="internet"
                                                style="display: none;"
                                                <?= in_array('internet', $saved_utilities) ? 'checked' : '' ?>
                                            >
                                            <span>Internet</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Security Deposit -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Security Deposit Amount *</label>
                                    <input 
                                        type="number" 
                                        name="deposit_amount" 
                                        id="deposit_amount"
                                        class="form-input" 
                                        min="0" 
                                        step="0.01"
                                        value="<?= htmlspecialchars($lease_data['deposit'] ?? '') ?>"
                                        <?= $tenancy_status === 'tenant' ? 'required' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Deposit Held By *</label>
                                    <select name="deposit_held_by" id="deposit_held_by" class="form-input" <?= $tenancy_status === 'tenant' ? 'required' : '' ?>>
                                        <option value="">Select</option>
                                        <option value="seller" <?= ($lease_data['deposit_held_by'] ?? '') === 'seller' ? 'selected' : '' ?>>Seller (Landlord)</option>
                                        <option value="trust_account" <?= ($lease_data['deposit_held_by'] ?? '') === 'trust_account' ? 'selected' : '' ?>>Trust Account</option>
                                        <option value="third_party" <?= ($lease_data['deposit_held_by'] ?? '') === 'third_party' ? 'selected' : '' ?>>Third Party</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- Parking and Storage -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Parking Rights</label>
                                    <input 
                                        type="text" 
                                        name="parking_info" 
                                        id="parking_info"
                                        class="form-input" 
                                        placeholder="e.g., Stall P2-117, 1 space, Exclusive"
                                        value="<?= htmlspecialchars(is_array($lease_data['parking'] ?? []) ? ($lease_data['parking']['stall'] ?? '') : ($lease_data['parking'] ?? '')) ?>"
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Storage/Locker Rights</label>
                                    <input 
                                        type="text" 
                                        name="storage_info" 
                                        id="storage_info"
                                        class="form-input" 
                                        placeholder="e.g., Locker L-09"
                                        value="<?= htmlspecialchars(is_array($lease_data['storage'] ?? []) ? ($lease_data['storage']['locker'] ?? '') : ($lease_data['storage'] ?? '')) ?>"
                                    >
                                </div>
                            </div>
                            
                            <!-- Pets and Smoking -->
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Pets Policy</label>
                                    <select name="pets_policy" id="pets_policy" class="form-input">
                                        <option value="">Select policy</option>
                                        <option value="allowed" <?= ($lease_data['pets'] ?? '') === 'allowed' ? 'selected' : '' ?>>Allowed</option>
                                        <option value="allowed_with_fee" <?= ($lease_data['pets'] ?? '') === 'allowed_with_fee' ? 'selected' : '' ?>>Allowed with fee</option>
                                        <option value="not_allowed" <?= ($lease_data['pets'] ?? '') === 'not_allowed' ? 'selected' : '' ?>>Not allowed</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Smoking Policy</label>
                                    <select name="smoking_policy" id="smoking_policy" class="form-input">
                                        <option value="">Select policy</option>
                                        <option value="allowed" <?= ($lease_data['smoking'] ?? '') === 'allowed' ? 'selected' : '' ?>>Allowed</option>
                                        <option value="not_allowed" <?= ($lease_data['smoking'] ?? '') === 'no' ? 'selected' : '' ?>>Not allowed</option>
                                        <option value="outdoor_only" <?= ($lease_data['smoking'] ?? '') === 'outdoor_only' ? 'selected' : '' ?>>Outdoor only</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group" style="margin-top: 20px;">
                                <label class="form-label" style="font-weight: 600;">Lease Documents (Recommended) *</label>
                                <p style="font-size: 13px; color: #6b7280; margin: 0 0 12px 0;">Lease agreement and related documents. Required for assume tenancy.</p>
                                <div class="upload-area" style="padding: 16px;">
                                    <input type="file" id="lease_documents" accept=".pdf" multiple style="display: none;">
                                    <label for="lease_documents" class="upload-content">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                        </svg>
                                        <span>Click to upload lease documents</span>
                                        <small>or drag and drop (multiple files allowed)</small>
                                    </label>
                                </div>
                                <div class="uploaded-files-container" id="leaseDocsContainer" style="margin-top: 12px;">
                                    <?php if (isset($docs_by_type['lease_documents'])): ?>
                                        <?php foreach ($docs_by_type['lease_documents'] as $doc): ?>
                                            <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="lease_documents" onclick="deleteUploadedFile(this)">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Rent Ledger Upload -->
                            <div class="form-group" style="margin-top: 16px;">
                                <label class="form-label">Recent 12-Month Rent Ledger (Optional)</label>
                                <div class="upload-area" style="padding: 16px;">
                                    <input type="file" id="rent_ledger" accept=".pdf,.jpg,.jpeg,.png" style="display: none;">
                                    <label for="rent_ledger" class="upload-content">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                        </svg>
                                        <span>Click to upload rent ledger</span>
                                        <small>or drag and drop</small>
                                    </label>
                                </div>
                                <div class="uploaded-files-container" id="rentLedgerContainer" style="margin-top: 12px;">
                                    <?php if (isset($docs_by_type['rent_ledger'])): ?>
                                        <?php foreach ($docs_by_type['rent_ledger'] as $doc): ?>
                                            <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="rent_ledger" onclick="deleteUploadedFile(this)">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Outstanding Issues -->
                            <div class="form-group" style="margin-top: 16px;">
                                <label class="form-label">Outstanding Payments / Disputes</label>
                                <textarea 
                                    name="tenancy_disputes" 
                                    id="tenancy_disputes"
                                    class="form-input" 
                                    rows="3"
                                    placeholder="Any unpaid rent, disputes, or special circumstances (if applicable)"
                                ><?= htmlspecialchars($tenancy_data['disputes'] ?? '') ?></textarea>
                                <small style="font-size: 12px; color: #6b7280;">If disputes exist, supporting documents should be uploaded separately.</small>
                            </div>
                            
                            <!-- Condo Notice (if condo) -->
                            <?php if ($is_condo): ?>
                            <div class="form-group" style="margin-top: 16px;">
                                <label class="checkbox-label">
                                    <input 
                                        type="checkbox" 
                                        name="condo_manager_notified" 
                                        id="condo_manager_notified"
                                        <?= ($tenancy_data['condo_manager_notified'] ?? false) ? 'checked' : '' ?>
                                    >
                                    <span>Condo manager/property management has been notified of tenancy termination</span>
                                </label>
                            </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <!-- End of tenancyDetailsForm -->
                                
                        <!-- Hidden input for tenancy JSON -->
                        <input type="hidden" id="tenancy_info_json" name="tenancy_info_json" value="<?= htmlspecialchars(json_encode($tenancy_data ?? [])) ?>">
                    </div>
                    
                    
                    <!-- Document Uploads -->
                    <div class="form-section">
                        <h2 class="section-title">Legal Documents</h2>
                        
                        <?php 
                        // Get saved RPR selection (default to 'rpr' if not set)
                        $rpr_selection = $draft['rpr_selection'] ?? 'rpr';
                        $title_insurance_cost_bearer = $draft['title_insurance_cost_bearer'] ?? 'seller';
                        ?>
                        
                        <!-- RPR / Title Insurance (House/Townhouse only) -->
                        <?php if (!$is_condo): ?>
                        <div class="document-upload-card" id="rprTitleInsuranceCard" style="<?= $should_disable_legal_and_rpr ? 'display: none;' : '' ?>">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>RPR / Title Insurance *</h3>
                                    <p>Real Property Report with Municipal Compliance or Title Insurance</p>
                                </div>
                                </div>
                                
                            <!-- Radio Selection (Required) -->
                            <div class="form-group" style="margin-bottom: 16px;">
                                <div class="radio-group">
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="rpr_selection" 
                                            value="rpr" 
                                            id="rpr_radio"
                                            <?= $rpr_selection === 'rpr' ? 'checked' : '' ?>
                                            <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                            <?= !$should_disable_legal_and_rpr ? 'required' : '' ?>
                                        >
                                        <span>RPR (Real Property Report) with Municipal Compliance</span>
                                    </label>
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="rpr_selection" 
                                            value="title_insurance" 
                                            id="title_insurance_radio"
                                            <?= $rpr_selection === 'title_insurance' ? 'checked' : '' ?>
                                            <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                        >
                                        <span>Title Insurance</span>
                                    </label>
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="rpr_selection" 
                                            value="later" 
                                            id="rpr_later_radio"
                                            <?= $rpr_selection === 'later' ? 'checked' : '' ?>
                                            <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                        >
                         <span>I will upload later</span>
                                    </label>
                            </div>
                                
                                <!-- Badge Display -->
                                <div id="rprBadgeContainer" style="margin-top: 12px; display: <?= $rpr_selection === 'rpr' ? 'block' : 'none' ?>;">
                                    <span class="badge badge-info">RPR preparation required (municipal compliance included)</span>
                                </div>
                                <div id="titleInsuranceBadgeContainer" style="margin-top: 12px; display: <?= $rpr_selection === 'title_insurance' ? 'block' : 'none' ?>;">
                                    <span class="badge badge-warning" id="titleInsuranceBadge">Title Insurance scheduled — Cost: <?= ucfirst($title_insurance_cost_bearer) ?></span>
                                </div>
                                <div id="rprLaterBadgeContainer" style="margin-top: 12px; display: <?= $rpr_selection === 'later' ? 'block' : 'none' ?>;">
                                    <span class="badge badge-required" style="background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 8px 12px; font-size: 13px; font-weight: 600;">
                                        ⚠️ Must be submitted before conditions removal
                                    </span>
                                </div>
                                
                                <!-- Title Insurance Cost Bearer Toggle (shown when Title Insurance is selected) -->
                                <div id="titleInsuranceCostContainer" style="margin-top: 12px; display: <?= $rpr_selection === 'title_insurance' ? 'block' : 'none' ?>;">
                                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px;">Cost Bearer:</label>
                                    <div class="radio-group">
                                        <label class="radio-label">
                                            <input 
                                                type="radio" 
                                                name="title_insurance_cost_bearer" 
                                                value="seller" 
                                                <?= $title_insurance_cost_bearer === 'seller' ? 'checked' : '' ?>
                                                <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                            >
                                            <span>Seller</span>
                        </label>
                                        <label class="radio-label">
                                            <input 
                                                type="radio" 
                                                name="title_insurance_cost_bearer" 
                                                value="buyer" 
                                                <?= $title_insurance_cost_bearer === 'buyer' ? 'checked' : '' ?>
                                                <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                            >
                                            <span>Buyer</span>
                                        </label>
                                        <label class="radio-label">
                                            <input 
                                                type="radio" 
                                                name="title_insurance_cost_bearer" 
                                                value="50:50" 
                                                <?= $title_insurance_cost_bearer === '50:50' ? 'checked' : '' ?>
                                                <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                            >
                                            <span>50:50</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- RPR Upload Section (shown when RPR is selected) -->
                            <div class="form-group" id="rprUploadSection" style="display: <?= $rpr_selection === 'rpr' ? 'block' : 'none' ?>; margin-top: 16px;">
                                <!-- RPR Upload -->
                                <label class="form-label" style="font-size: 14px; margin-bottom: 8px;">Upload RPR (PDF):</label>
                                <div class="upload-area">
                                    <input type="file" id="rpr_doc" accept=".pdf" style="display: none;" <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>>
                                    <label for="rpr_doc" class="upload-content" style="<?= $should_disable_legal_and_rpr ? 'pointer-events: none; cursor: not-allowed;' : '' ?>">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                            <line x1="16" y1="13" x2="8" y2="13"/>
                                            <line x1="16" y1="17" x2="8" y2="17"/>
                                            <polyline points="10 9 9 9 8 9"/>
                                        </svg>
                                        <span>Click to upload PDF</span>
                                        <small>or drag and drop</small>
                                    </label>
                                </div>
                                <!-- Uploaded Files Badges Container -->
                                <div class="uploaded-files-container" id="rprFilesContainer">
                                    <?php if ($rpr_selection === 'rpr' && isset($docs_by_type['rpr_title_insurance'])): ?>
                                        <?php foreach ($docs_by_type['rpr_title_insurance'] as $doc): ?>
                                            <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="rpr_title_insurance" onclick="deleteUploadedFile(this)">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Municipal Compliance Upload -->
                                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; margin-top: 16px;">Upload Municipal Compliance (PDF):</label>
                                <div class="upload-area">
                                    <input type="file" id="city_compliance_doc" accept=".pdf" style="display: none;" <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>>
                                    <label for="city_compliance_doc" class="upload-content" style="<?= $should_disable_legal_and_rpr ? 'pointer-events: none; cursor: not-allowed;' : '' ?>">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                            <line x1="16" y1="13" x2="8" y2="13"/>
                                            <line x1="16" y1="17" x2="8" y2="17"/>
                                            <polyline points="10 9 9 9 8 9"/>
                                        </svg>
                                        <span>Click to upload PDF</span>
                                        <small>or drag and drop</small>
                                    </label>
                    </div>
                                <!-- Uploaded Files Badges Container -->
                                <div class="uploaded-files-container" id="cityComplianceFilesContainer">
                                    <?php if ($rpr_selection === 'rpr' && isset($docs_by_type['city_compliance'])): ?>
                                        <?php foreach ($docs_by_type['city_compliance'] as $doc): ?>
                                            <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="city_compliance" onclick="deleteUploadedFile(this)">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Compliance Info -->
                                <div style="margin-top: 12px; padding: 12px; background: #f0f9ff; border-radius: 8px; border-left: 4px solid #1e5aff;">
                                    <p style="font-size: 13px; color: #1e3a8a; margin: 0; line-height: 1.5;">
                                        <strong>Note:</strong> Municipal compliance may be stamped on the RPR or issued as a separate letter. Upload either one.
                                    </p>
                                </div>
                        </div>
                        
                            <!-- Title Insurance Info Section (shown when Title Insurance is selected) -->
                            <div id="titleInsuranceInfoSection" style="display: <?= $rpr_selection === 'title_insurance' ? 'block' : 'none' ?>; margin-top: 16px; padding: 12px; background: #f0f9ff; border-radius: 8px; border-left: 4px solid #1e5aff;">
                                <p style="font-size: 13px; color: #1e3a8a; margin: 0; line-height: 1.5;">
                                    <strong>Note:</strong> Title insurance is issued by the lawyer on the closing date. No file upload is required at this stage.
                                </p>
                            </div>
                            
                        </div>
                        <?php endif; ?>
                                
                        <!-- Condo Documents (Condo only) -->
                        <?php if ($is_condo): ?>
                        <div class="document-upload-card" id="condoDocumentsCard">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>Condo Documents</h3>
                                    <p>Upload required condominium documents</p>
                            </div>
                            </div>
                            
                            <!-- Condo Plan Number and Unit Number -->
                            <div style="margin-bottom: 24px; padding: 20px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
                                <h4 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937;">
                                    Condo Information
                                </h4>
                                <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px;">
                                    <div class="form-group">
                                        <label class="form-label">Condominium Plan Number *</label>
                                        <input 
                                            type="text" 
                                            name="condo_plan_number" 
                                            id="condo_plan_number"
                                            class="form-input"
                                            placeholder="e.g., Plan 0324567"
                                            value="<?= htmlspecialchars($condo_plan_number) ?>"
                                            required
                                        >
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Unit Number *</label>
                                        <input 
                                            type="text" 
                                            name="condo_unit_number" 
                                            id="condo_unit_number"
                                            class="form-input"
                                            placeholder="e.g., Unit 304"
                                            value="<?= htmlspecialchars($condo_unit_number) ?>"
                                            required
                                        >
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Required to publish listing -->
                            <div style="margin-bottom: 32px;">
                                <h4 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937; padding-bottom: 8px; border-bottom: 2px solid #e5e7eb;">
                                    Required to publish listing:
                                </h4>
                                
                                <!-- Land Title (Optional) -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Land Title (PDF) <span style="color: #6b7280; font-size: 12px;">(Optional)</span>
                                    </label>
                                    <div style="margin-bottom: 12px; padding: 10px 12px; background: #eff6ff; border-left: 3px solid #3b82f6; border-radius: 4px;">
                                        <p style="margin: 0; font-size: 13px; color: #1e40af; line-height: 1.5;">
                                            <strong>📋 Note:</strong> Required when an offer is received.
                                        </p>
                                    </div>
                                    <div class="upload-area">
                                        <input type="file" id="condo_land_title" accept=".pdf" style="display: none;" data-document-type="condo_land_title">
                                        <label for="condo_land_title" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoLandTitleFilesContainer">
                                        <?php if (isset($docs_by_type['condo_land_title'])): ?>
                                            <?php foreach ($docs_by_type['condo_land_title'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_land_title" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Condominium Plan (Optional) -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Condominium Plan (PDF) <span style="color: #6b7280; font-size: 12px;">(Optional)</span>
                                    </label>
                                    <div style="margin-bottom: 12px; padding: 10px 12px; background: #eff6ff; border-left: 3px solid #3b82f6; border-radius: 4px;">
                                        <p style="margin: 0; font-size: 13px; color: #1e40af; line-height: 1.5;">
                                            <strong>📋 Note:</strong> Required when an offer is received.
                                        </p>
                                    </div>
                                    <div class="upload-area">
                                        <input type="file" id="condo_plan" accept=".pdf" style="display: none;" data-document-type="condo_plan">
                                        <label for="condo_plan" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoPlanFilesContainer">
                                        <?php if (isset($docs_by_type['condo_plan'])): ?>
                                            <?php foreach ($docs_by_type['condo_plan'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_plan" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Additional Title Registrations or Restrictions (Optional) -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Additional Title Registrations or Restrictions <span style="color: #6b7280; font-size: 12px;">(Optional)</span>
                                    </label>
                                    <p style="margin: 0 0 12px 0; font-size: 14px; color: #4b5563; line-height: 1.6;">
                                        Use this only if there's something beyond standard condo documents buyers should know (e.g., caveat on unit title, exclusive-use license conditions, pending legal notices from condo corporation).
                                    </p>
                                    <textarea 
                                        name="condo_additional_title_restrictions" 
                                        id="condo_additional_title_restrictions"
                                        class="form-input"
                                        rows="4"
                                        placeholder="e.g., &quot;Caveat registered by condo corp (arrears paid; discharge pending).&quot;&#10;&#10;e.g., &quot;Exclusive-use patio license; no enclosure permitted.&quot;&#10;&#10;e.g., &quot;Parking is assigned, not titled (subject to reassignment by management).&quot;&#10;&#10;e.g., &quot;Storage is common property; locker numbers may change.&quot;"
                                        style="resize: vertical; min-height: 100px;"
                                    ><?= htmlspecialchars($draft['condo_additional_title_restrictions'] ?? '') ?></textarea>
                                    <div style="margin-top: 12px; padding: 12px; background: #fef3c7; border-left: 3px solid #f59e0b; border-radius: 4px;">
                                        <p style="margin: 0; font-size: 13px; color: #92400e; line-height: 1.5;">
                                            <strong>⚠️ Note:</strong> General regulations such as pet restrictions, rental restrictions, or renovation prohibitions are covered by Bylaws, so there's no need to repeat them here.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Required before closing (shown only if offer is accepted) -->
                            <?php if ($has_accepted_offer): ?>
                            <div style="margin-top: 32px; padding-top: 32px; border-top: 2px solid #e5e7eb;">
                                <h4 style="font-size: 16px; font-weight: 600; margin-bottom: 16px; color: #1f2937; padding-bottom: 8px; border-bottom: 2px solid #e5e7eb;">
                                    Required before closing (you can upload later):
                                </h4>
                            
                            <?php 
                                // Check which documents are uploaded
                                $condo_doc_status = [
                                    'estoppel' => isset($docs_by_type['condo_estoppel']) && !empty($docs_by_type['condo_estoppel']),
                                    'bylaws' => isset($docs_by_type['condo_bylaws']) && !empty($docs_by_type['condo_bylaws']),
                                    'financial' => isset($docs_by_type['condo_financial']) && !empty($docs_by_type['condo_financial']),
                                    'reserve_fund' => isset($docs_by_type['condo_reserve_fund']) && !empty($docs_by_type['condo_reserve_fund']),
                                    'insurance' => isset($docs_by_type['condo_insurance']) && !empty($docs_by_type['condo_insurance']),
                                    'management_agreement' => isset($docs_by_type['condo_management_agreement']) && !empty($docs_by_type['condo_management_agreement']),
                                    'parking_storage' => isset($docs_by_type['condo_parking_storage']) && !empty($docs_by_type['condo_parking_storage'])
                                ];
                                
                                // Required documents
                                $required_docs = ['estoppel', 'bylaws', 'financial', 'reserve_fund', 'insurance'];
                                $all_required_uploaded = true;
                                foreach ($required_docs as $doc_key) {
                                    if (!$condo_doc_status[$doc_key]) {
                                        $all_required_uploaded = false;
                                        break;
                                    }
                                }
                                ?>
                                
                                <!-- Document Checklist -->
                                <div style="margin-bottom: 24px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                                        <span style="font-weight: 600; color: #1f2937;">Document Upload Status</span>
                                        <?php if ($all_required_uploaded): ?>
                                            <span data-status-badge style="padding: 4px 12px; background: #dcfce7; color: #166534; border-radius: 4px; font-size: 12px; font-weight: 600;">
                                                ✓ Ready to Close
                                            </span>
                                        <?php else: ?>
                                            <span data-status-badge style="padding: 4px 12px; background: #fef3c7; color: #92400e; border-radius: 4px; font-size: 12px; font-weight: 600;">
                                                ⚠ Pending Documents
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px;">
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['estoppel'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['estoppel'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['estoppel'] ? '✓' : '⬜' ?> Estoppel Certificate
                                            </span>
                                    </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['bylaws'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['bylaws'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['bylaws'] ? '✓' : '⬜' ?> Bylaws
                                            </span>
                                        </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['financial'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['financial'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['financial'] ? '✓' : '⬜' ?> Financial Statements
                                            </span>
                                        </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['reserve_fund'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['reserve_fund'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['reserve_fund'] ? '✓' : '⬜' ?> Reserve Fund Study
                                            </span>
                                        </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['insurance'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['insurance'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['insurance'] ? '✓' : '⬜' ?> Insurance Certificate
                                            </span>
                                        </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['management_agreement'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['management_agreement'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['management_agreement'] ? '✓' : '⬜' ?> Management Agreement (Optional)
                                            </span>
                                        </label>
                                        <label style="display: flex; align-items: center; padding: 8px; cursor: pointer;">
                                            <input type="checkbox" disabled style="margin-right: 8px;" <?= $condo_doc_status['parking_storage'] ? 'checked' : '' ?>>
                                            <span style="color: <?= $condo_doc_status['parking_storage'] ? '#166534' : '#6b7280' ?>;">
                                                <?= $condo_doc_status['parking_storage'] ? '✓' : '⬜' ?> Parking / Storage Proof (Optional)
                                            </span>
                                    </label>
                                </div>
                            </div>
                            
                                <!-- Estoppel Certificate -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Estoppel Certificate (PDF) <span style="color: #dc2626;">*</span>
                                    </label>
                                <div class="upload-area">
                                        <input type="file" id="condo_estoppel" accept=".pdf" style="display: none;" data-document-type="condo_estoppel">
                                        <label for="condo_estoppel" class="upload-content">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                        </svg>
                                        <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                    </label>
                                </div>
                                    <div class="uploaded-files-container" id="condoEstoppelFilesContainer">
                                        <?php if (isset($docs_by_type['condo_estoppel'])): ?>
                                            <?php foreach ($docs_by_type['condo_estoppel'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_estoppel" onclick="deleteUploadedFile(this)">×</button>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                    </div>
                            </div>
                            
                                <!-- Bylaws -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Bylaws (PDF) <span style="color: #dc2626;">*</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_bylaws" accept=".pdf" style="display: none;" data-document-type="condo_bylaws">
                                        <label for="condo_bylaws" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                            </div>
                                    <div class="uploaded-files-container" id="condoBylawsFilesContainer">
                                        <?php if (isset($docs_by_type['condo_bylaws'])): ?>
                                            <?php foreach ($docs_by_type['condo_bylaws'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_bylaws" onclick="deleteUploadedFile(this)">×</button>
                        </div>
                                            <?php endforeach; ?>
                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Financial Statements -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Financial Statements (PDF) <span style="color: #dc2626;">*</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_financial" accept=".pdf" style="display: none;" data-document-type="condo_financial">
                                        <label for="condo_financial" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoFinancialFilesContainer">
                                        <?php if (isset($docs_by_type['condo_financial'])): ?>
                                            <?php foreach ($docs_by_type['condo_financial'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_financial" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Reserve Fund Study -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Reserve Fund Study (PDF) <span style="color: #dc2626;">*</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_reserve_fund" accept=".pdf" style="display: none;" data-document-type="condo_reserve_fund">
                                        <label for="condo_reserve_fund" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoReserveFundFilesContainer">
                                        <?php if (isset($docs_by_type['condo_reserve_fund'])): ?>
                                            <?php foreach ($docs_by_type['condo_reserve_fund'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_reserve_fund" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Insurance Certificate -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Insurance Certificate (PDF) <span style="color: #dc2626;">*</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_insurance" accept=".pdf" style="display: none;" data-document-type="condo_insurance">
                                        <label for="condo_insurance" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoInsuranceFilesContainer">
                                        <?php if (isset($docs_by_type['condo_insurance'])): ?>
                                            <?php foreach ($docs_by_type['condo_insurance'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_insurance" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Management Agreement (Optional) -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Management Agreement (PDF) <span style="color: #6b7280; font-size: 12px;">(Optional)</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_management_agreement" accept=".pdf" style="display: none;" data-document-type="condo_management_agreement">
                                        <label for="condo_management_agreement" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoManagementAgreementFilesContainer">
                                        <?php if (isset($docs_by_type['condo_management_agreement'])): ?>
                                            <?php foreach ($docs_by_type['condo_management_agreement'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_management_agreement" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Parking / Storage Proof (Optional) -->
                                <div class="form-group" style="margin-bottom: 20px;">
                                    <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                        Upload Parking / Storage Proof (PDF) <span style="color: #6b7280; font-size: 12px;">(Optional)</span>
                                    </label>
                                    <div class="upload-area">
                                        <input type="file" id="condo_parking_storage" accept=".pdf" style="display: none;" data-document-type="condo_parking_storage">
                                        <label for="condo_parking_storage" class="upload-content">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span>Click to upload PDF</span>
                                            <small>or drag and drop</small>
                                        </label>
                                    </div>
                                    <div class="uploaded-files-container" id="condoParkingStorageFilesContainer">
                                        <?php if (isset($docs_by_type['condo_parking_storage'])): ?>
                                            <?php foreach ($docs_by_type['condo_parking_storage'] as $doc): ?>
                                                <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                    <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="condo_parking_storage" onclick="deleteUploadedFile(this)">×</button>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                            <!-- Info message when no offer is accepted yet -->
                            <div style="margin-top: 32px; padding: 16px; background: #eff6ff; border-left: 3px solid #3b82f6; border-radius: 4px;">
                                <p style="margin: 0; font-size: 14px; color: #1e40af; line-height: 1.5;">
                                    <strong>ℹ️ Note:</strong> The remaining condo documents (Estoppel Certificate, Bylaws, Financial Statements, Reserve Fund Study, Insurance Certificate) can be uploaded after an offer is accepted. These documents are required before closing.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Land Title (Hidden for Condo/Apartment and Manufactured/Mobile Home) -->
                        <div class="document-upload-card" style="<?= ($should_disable_legal_and_rpr || $is_condo) ? 'display: none;' : '' ?>">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>Land Title</h3>
                                    <p>Land title document (optional)</p>
                                </div>
                            </div>
                            <?php 
                            // Get saved land title status (default to 'later' if not set)
                            $land_title_status = $draft['land_title_status'] ?? 'later';
                            if (isset($draft['has_land_title']) && $draft['has_land_title'] == 1) {
                                $land_title_status = 'has'; // Backward compatibility
                            }
                            // If status is 'none', change to 'later'
                            if ($land_title_status === 'none') {
                                $land_title_status = 'later';
                            }
                            ?>
                            <div class="form-group" style="margin-bottom: 16px;">
                                <div class="radio-group">
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="land_title_status" 
                                            value="has" 
                                            id="land_title_has"
                                            <?= $land_title_status === 'has' ? 'checked' : '' ?>
                                            <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                        >
                                        <span>I have Land Title document available</span>
                                    </label>
                                    <label class="radio-label">
                                        <input 
                                            type="radio" 
                                            name="land_title_status" 
                                            value="later" 
                                            id="land_title_later"
                                            <?= $land_title_status === 'later' ? 'checked' : '' ?>
                                            <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                        >
                                        <span>I will upload later</span>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Badge Display for "I will upload later" -->
                            <div id="landTitleLaterBadgeContainer" style="margin-top: 12px; display: <?= $land_title_status === 'later' ? 'block' : 'none' ?>;">
                                <span class="badge badge-required" style="background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 8px 12px; font-size: 13px; font-weight: 600;">
                                    ⚠️ Must be submitted before conditions removal
                                </span>
                            </div>
                            
                            <div id="landTitleUploadArea" style="display: <?= $land_title_status === 'has' ? 'block' : 'none' ?>; opacity: <?= ($land_title_status === 'has' && !$should_disable_legal_and_rpr) ? '1' : '0.5' ?>; pointer-events: <?= ($land_title_status === 'has' && !$should_disable_legal_and_rpr) ? 'auto' : 'none' ?>;">
                                <div class="upload-area">
                                    <input type="file" id="land_title_doc" accept=".pdf" style="display: none;" <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>>
                                    <label for="land_title_doc" class="upload-content" style="<?= $should_disable_legal_and_rpr ? 'pointer-events: none; cursor: not-allowed;' : '' ?>">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                            <line x1="16" y1="13" x2="8" y2="13"/>
                                            <line x1="16" y1="17" x2="8" y2="17"/>
                                            <polyline points="10 9 9 9 8 9"/>
                                        </svg>
                                        <span>Click to upload PDF</span>
                                        <small>or drag and drop</small>
                                    </label>
                                </div>
                                <!-- Uploaded Files Badges Container -->
                                <div class="uploaded-files-container" id="landTitleFilesContainer">
                                    <?php if ($land_title_status === 'has' && isset($docs_by_type['land_title'])): ?>
                                        <?php foreach ($docs_by_type['land_title'] as $doc): ?>
                                            <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                </svg>
                                                <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                                <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="land_title" onclick="deleteUploadedFile(this)">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Additional Encumbrances Input (Optional) - Always enabled -->
                            <div class="form-group" style="margin-top: 20px; opacity: 1; pointer-events: auto;">
                                <label class="form-label">Additional Encumbrances or HOA Restrictions (Optional)</label>
                                <textarea 
                                    name="title_encumbrances" 
                                    id="title_encumbrances"
                                    class="form-input"
                                    rows="3"
                                    placeholder="e.g., Utility easement along north boundary. HOA restricts RV parking in driveway."
                                ><?= htmlspecialchars($draft['title_encumbrances'] ?? '') ?></textarea>
                                <p class="form-help">Note: Leave blank to apply standard title exceptions only.</p>
                            </div>
                        </div>
                        
                        <!-- Additional Encumbrances (Separate section for Manufactured/Mobile Home) -->
                        <?php if ($should_disable_legal_and_rpr): ?>
                        <div class="form-section">
                            <div class="document-upload-card">
                                <?php if ($is_manufactured_mobile && $is_mh_fee_simple): ?>
                                <!-- Legal Description -->
                                <div class="form-group" style="margin-top: 20px;">
                                    <label class="form-label">Legal Description *</label>
                                    <input 
                                        type="text" 
                                        name="mh_legal_description" 
                                        id="mh_legal_description"
                                        class="form-input"
                                        placeholder="e.g., Lot 12, Block 5, Plan 8812345"
                                        value="<?= htmlspecialchars($mh_legal_description ?? '') ?>"
                                        required
                                    >
                                    <small style="display: block; margin-top: 6px; color: #6b7280; font-size: 13px; line-height: 1.5;">
                                        <strong>How to find your Legal Description:</strong><br>
                                        • Check your property title or certificate of title<br>
                                        • Look for "Legal Description" or "Description of Land" section<br>
                                        • Common formats: "Lot 12, Block 5, Plan 8812345" or "Plan 12345, Block 6, Lot 8"<br>
                                        • You can also find this on your Real Property Report (RPR) or property tax assessment
                                    </small>
                                </div>

                                <!-- RPR Upload -->
                                <div class="form-group" style="margin-top: 20px;">
                                    <label class="form-label">RPR Upload (Recommended)</label>
                                    <input 
                                        type="file" 
                                        name="mh_rpr_file" 
                                        id="mh_rpr_file"
                                        class="form-input"
                                        accept=".pdf"
                                        style="display: none;"
                                    >
                                    <label for="mh_rpr_file" style="display: inline-block; padding: 10px 16px; background: #1e5aff; color: white; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 500; transition: all 0.2s; margin-bottom: 12px;" onmouseover="this.style.background='#1a4de6'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#1e5aff'; this.style.transform='translateY(0)';">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: middle; margin-right: 6px;">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                            <polyline points="17 8 12 3 7 8"/>
                                            <line x1="12" y1="3" x2="12" y2="15"/>
                                        </svg>
                                        Choose PDF File
                                    </label>
                                    <small style="color: #6b7280; font-size: 12px; display: block; margin-top: 4px;">Upload Real Property Report (PDF)</small>
                                    
                                    <!-- Uploaded File Display Container -->
                                    <div id="mh-rpr-file-container" style="margin-top: 12px;"></div>
                                </div>

                                <!-- Land Title Upload -->
                                <div class="form-group" style="margin-top: 20px;">
                                    <label class="form-label">Land Title Upload (Optional)</label>
                                    <input 
                                        type="file" 
                                        name="mh_land_title_file" 
                                        id="mh_land_title_file"
                                        class="form-input"
                                        accept=".pdf"
                                        style="display: none;"
                                    >
                                    <label for="mh_land_title_file" style="display: inline-block; padding: 10px 16px; background: #1e5aff; color: white; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 500; transition: all 0.2s; margin-bottom: 12px;" onmouseover="this.style.background='#1a4de6'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#1e5aff'; this.style.transform='translateY(0)';">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: middle; margin-right: 6px;">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                            <polyline points="17 8 12 3 7 8"/>
                                            <line x1="12" y1="3" x2="12" y2="15"/>
                                        </svg>
                                        Choose PDF File
                                    </label>
                                    <small style="color: #6b7280; font-size: 12px; display: block; margin-top: 4px;">Upload Land Title document (PDF)</small>
                                    
                                    <!-- Uploaded File Display Container -->
                                    <div id="mh-land-title-file-container" style="margin-top: 12px;"></div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Additional Encumbrances or HOA Restrictions -->
                                <div class="form-group" style="margin-top: 20px;">
                                    <label class="form-label">Additional Encumbrances or HOA Restrictions (Optional)</label>
                                    <textarea 
                                        name="title_encumbrances" 
                                        id="title_encumbrances_mh"
                                        class="form-input"
                                        rows="3"
                                        placeholder="e.g., Utility easement along north boundary. HOA restricts RV parking in driveway."
                                    ><?= htmlspecialchars($draft['title_encumbrances'] ?? '') ?></textarea>
                                    <p class="form-help">Note: Leave blank to apply standard title exceptions only.</p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Legal Description (Hidden for Condo/Apartment, Manufactured/Mobile Home, and Modular/Container Home) -->
                    <div class="form-section" id="legal-description-section" style="<?= ($should_disable_legal_and_rpr || $is_condo) ? 'display: none;' : '' ?>">
                        <div class="document-upload-card">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>Legal Description</h3>
                                    <?php if ($should_disable_legal_description): ?>
                                        <p style="font-size: 12px; color: #6b7280; font-weight: normal; margin-top: 4px;">(from Step 1)</p>
                                    <?php else: ?>
                                        <p>Property identification: Plan / Block / Lot</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <?php if ($should_disable_legal_description): ?>
                                <div style="margin-bottom: 12px; padding: 12px; background: #f0f9ff; border-left: 4px solid #1e5aff; border-radius: 4px;">
                                    <p style="margin: 0; font-size: 14px; color: #1e3a8a; font-weight: 500;">
                                        <?= htmlspecialchars($mh_legal_description ?? $mc_legal_description ?? '') ?>
                                    </p>
                                    <p style="margin: 8px 0 0 0; font-size: 12px; color: #6b7280;">
                                        <?php if ($is_manufactured_mobile): ?>
                                            This legal description was entered in Step 1 for your Manufactured / Mobile Home (Fee Simple). 
                                        <?php elseif ($is_modular_container): ?>
                                            This legal description was entered in Step 1 for your Modular / Container Home (Fee Simple). 
                                        <?php endif; ?>
                                        The fields below are disabled to prevent duplicate entry.
                                    </p>
                                </div>
                            <?php else: ?>
                            <?php endif; ?>
                            
                            <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr;">
                                <div class="form-group">
                                    <label class="form-label">Plan</label>
                                    <input 
                                        type="text" 
                                        name="property_legal_plan" 
                                        id="property_legal_plan"
                                        class="form-input"
                                        value="<?= htmlspecialchars($draft['property_legal_plan'] ?? '') ?>"
                                        <?= ($should_disable_legal_description || $should_disable_legal_and_rpr || $is_condo || (isset($draft['legal_description_later']) && ($draft['legal_description_later'] == 1 || $draft['legal_description_later'] === '1'))) ? 'disabled' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Block</label>
                                    <input 
                                        type="text" 
                                        name="property_legal_block" 
                                        id="property_legal_block"
                                        class="form-input"
                                        value="<?= htmlspecialchars($draft['property_legal_block'] ?? '') ?>"
                                        <?= ($should_disable_legal_description || $should_disable_legal_and_rpr || $is_condo || (isset($draft['legal_description_later']) && ($draft['legal_description_later'] == 1 || $draft['legal_description_later'] === '1'))) ? 'disabled' : '' ?>
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Lot</label>
                                    <input 
                                        type="text" 
                                        name="property_legal_lot" 
                                        id="property_legal_lot"
                                        class="form-input"
                                        value="<?= htmlspecialchars($draft['property_legal_lot'] ?? '') ?>"
                                        <?= ($should_disable_legal_description || $should_disable_legal_and_rpr || $is_condo || (isset($draft['legal_description_later']) && ($draft['legal_description_later'] == 1 || $draft['legal_description_later'] === '1'))) ? 'disabled' : '' ?>
                                    >
                                </div>
                            </div>
                            
                            <?php if (!$should_disable_legal_description): ?>
                                <!-- I will provide later radio button style -->
                                <div class="form-group" style="margin-top: 16px; margin-bottom: 0;">
                                    <div class="radio-group">
                                        <label class="radio-label">
                                            <input 
                                                type="checkbox" 
                                                name="legal_description_later" 
                                                id="legal_description_later"
                                                value="1"
                                                onchange="handleLegalDescriptionLaterChange(this)"
                                                style="appearance: none; -webkit-appearance: none; -moz-appearance: none; width: 20px; height: 20px; margin: 0; cursor: pointer; border: 2px solid #d1d5db; border-radius: 50%; background: #ffffff; position: relative; transition: all 0.2s ease;"
                                                <?= (isset($draft['legal_description_later']) && ($draft['legal_description_later'] == 1 || $draft['legal_description_later'] === '1')) ? 'checked' : '' ?>
                                            >
                                            <span>I will provide later</span>
                                        </label>
                                    </div>
                                </div>
                                <style>
                                    #legal_description_later:checked {
                                        border-color: #1e5aff !important;
                                        background: #ffffff !important;
                                    }
                                    #legal_description_later:checked::before {
                                        content: '';
                                        position: absolute;
                                        top: 50%;
                                        left: 50%;
                                        transform: translate(-50%, -50%);
                                        width: 10px;
                                        height: 10px;
                                        border-radius: 50%;
                                        background: #1e5aff;
                                    }
                                    #legal_description_later:hover {
                                        border-color: #1e5aff !important;
                                    }
                                    #legal_description_later:focus {
                                        outline: none;
                                        box-shadow: 0 0 0 3px rgba(30, 90, 255, 0.1);
                                    }
                                </style>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Included Items (Unattached Goods) -->
                    <div class="form-section" style="<?= $should_disable_legal_and_rpr ? 'display: none;' : '' ?>">
                        <div class="document-upload-card">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>Included Unattached Goods</h3>
                                    <p>Please check all items included in the sale.</p>
                                </div>
                            </div>
                            
                            <!-- Explanation Badge -->
                            <div style="background: #eef2ff; border-left: 4px solid #1e5aff; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
                                <div style="display: flex; align-items: start; gap: 8px;">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#1e5aff" stroke-width="2" style="flex-shrink: 0; margin-top: 2px;">
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <line x1="12" y1="16" x2="12" y2="12"></line>
                                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                                    </svg>
                                    <div style="font-size: 14px; color: #1e3a8a; line-height: 1.5;">
                                        <strong>Unattached Goods:</strong> Easily removable items. Must be explicitly listed to be included.
                                        <br>Examples: Refrigerator, stove, washer/dryer, freestanding furniture, TV (not bracket), rugs, plug-in devices.
                                        <br><br>
                                        <strong>Wall-Mounted TV Rule:</strong> TV body = Unattached (include here). TV bracket = Attached (exclude in next section if removing).
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Toggle Button -->
                            <div class="form-group" style="margin-bottom: 16px;">
                                <button 
                                    type="button" 
                                    class="btn-secondary selectable-toggle-btn" 
                                    id="toggleUnattachedQuickAdd"
                                    onclick="toggleQuickAddSection('unattached')"
                                    style="width: 100%; display: flex; align-items: center; justify-content: center; gap: 8px;"
                                    <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" id="unattachedToggleIcon">
                                        <polyline points="6 9 12 15 18 9"></polyline>
                                    </svg>
                                    <span>This applies to me</span>
                                </button>
                            </div>
                            
                            <!-- Quick Add Buttons (Hidden by default) -->
                            <div id="unattachedQuickAddSection" style="display: none; margin-bottom: 20px;">
                                <div style="font-size: 14px; font-weight: 600; color: #374151; margin-bottom: 12px;">Quick Add Common Items:</div>
                                <div class="quick-add-buttons" style="display: flex; flex-wrap: wrap; gap: 8px;">
                                    <button type="button" class="quick-add-btn" data-item="Refrigerator" data-type="unattached">Refrigerator</button>
                                    <button type="button" class="quick-add-btn" data-item="Stove/Oven" data-type="unattached">Stove/Oven</button>
                                    <button type="button" class="quick-add-btn" data-item="Washer" data-type="unattached">Washer</button>
                                    <button type="button" class="quick-add-btn" data-item="Dryer" data-type="unattached">Dryer</button>
                                    <button type="button" class="quick-add-btn" data-item="Dishwasher" data-type="unattached">Dishwasher</button>
                                    <button type="button" class="quick-add-btn" data-item="Microwave" data-type="unattached">Microwave</button>
                                    <button type="button" class="quick-add-btn" data-item="TV" data-type="unattached" data-is-tv="true">TV</button>
                                    <button type="button" class="quick-add-btn" data-item="Freestanding Furniture" data-type="unattached">Furniture</button>
                                    <button type="button" class="quick-add-btn" data-item="Rugs" data-type="unattached">Rugs</button>
                                    <button type="button" class="quick-add-btn" data-item="Plug-in Security Cameras" data-type="unattached">Security Cameras</button>
                                </div>
                            </div>
                        
                            <!-- Items List Container -->
                            <div id="unattached-goods-list" style="margin-bottom: 20px;">
                                <!-- Items will be dynamically added here -->
                            </div>
                            
                            <!-- Add New Item Button (Hidden by default) -->
                            <button type="button" id="add-unattached-item-btn" class="btn-secondary" style="margin-bottom: 20px; display: none;" <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                Add Item
                            </button>
                            
                            <!-- Not Applicable Checkbox -->
                            <div class="form-group" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <label class="checkbox-label selectable-option">
                                            <input 
                                                type="checkbox" 
                                        id="included_items_na"
                                        onchange="handleItemsNA('included', this.checked)"
                                        <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                    >
                                    <span>Not Applicable (No included unattached goods)</span>
                                </label>
                                        </div>
                                        
                            <!-- Walk-through Disclaimer -->
                            <div class="form-group" style="margin-top: 20px;">
                                <label class="checkbox-label selectable-option">
                                    <input 
                                        type="checkbox" 
                                        id="unattached_walkthrough_disclaimer"
                                        onchange="toggleWalkthroughDisclaimer('unattached', this.checked)"
                                        checked
                                        disabled
                                        <?= $should_disable_legal_and_rpr ? '' : '' ?>
                                    >
                                    <span>Include walk-through disclaimer</span>
                                </label>
                                <div id="unattached_disclaimer_text" style="margin-top: 12px; padding: 12px; background: #f9fafb; border-radius: 8px; font-size: 13px; color: #6b7280; display: none;">
                                    <strong>Disclaimer:</strong> Included unattached goods will be verified during final walk-through. All items are included as-is, no warranty, no value consideration in purchase price.
                                </div>
                                        </div>
                                        
                            <input type="hidden" id="unattached_goods_json" name="unattached_goods_json" value="<?= htmlspecialchars(json_encode(['items' => $included_items, 'this_applies_to_me' => $included_this_applies, 'not_applicable' => $included_not_applicable, 'walkthrough_disclaimer' => $included_walkthrough_disclaimer])) ?>">
                                        </div>
                                    </div>
                        
                    <!-- Excluded Items (Attached Goods Exceptions) -->
                    <div class="form-section" style="<?= $should_disable_legal_and_rpr ? 'display: none;' : '' ?>">
                        <div class="document-upload-card">
                            <div class="document-header">
                                <div class="document-info">
                                    <h3>Excluded Attached Goods</h3>
                                    <p>Please check any attached items you intend to remove before closing.</p>
                                </div>
                            </div>
                            
                            <!-- Explanation Badge -->
                            <div style="background: #fef2f2; border-left: 4px solid #dc2626; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
                                <div style="display: flex; align-items: start; gap: 8px;">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" style="flex-shrink: 0; margin-top: 2px;">
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <line x1="12" y1="16" x2="12" y2="12"></line>
                                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                                    </svg>
                                    <div style="font-size: 14px; color: #991b1b; line-height: 1.5;">
                                        <strong>Attached Goods:</strong> Items attached/wired/plumbed to the house. <strong>Included by default.</strong> Must be explicitly listed here if removing.
                                        <br>Examples: Ceiling lights, window blinds (+ rails), curtain rods/brackets, TV wall brackets, smart thermostat (wired), hardwired security, built-in speakers, fixed mirrors.
                                        <br><strong>Note:</strong> If removing attached items, you may need to replace with equivalent or restore wall surface.
                            </div>
                                </div>
                    </div>

                            <!-- Toggle Button -->
                            <div class="form-group" style="margin-bottom: 16px;">
                                <button 
                                    type="button" 
                                    class="btn-secondary selectable-toggle-btn" 
                                    id="toggleAttachedQuickAdd"
                                    onclick="toggleQuickAddSection('attached')"
                                    style="width: 100%; display: flex; align-items: center; justify-content: center; gap: 8px;"
                                    <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" id="attachedToggleIcon">
                                        <polyline points="6 9 12 15 18 9"></polyline>
                                    </svg>
                                    <span>This applies to me</span>
                                </button>
                    </div>

                            <!-- Quick Add Buttons (Hidden by default) -->
                            <div id="attachedQuickAddSection" style="display: none; margin-bottom: 20px;">
                                <div style="font-size: 14px; font-weight: 600; color: #374151; margin-bottom: 12px;">Quick Add Common Items to Exclude:</div>
                                <div class="quick-add-buttons" style="display: flex; flex-wrap: wrap; gap: 8px;">
                                    <button type="button" class="quick-add-btn" data-item="Ceiling Light Fixtures" data-type="attached">Ceiling Lights</button>
                                    <button type="button" class="quick-add-btn" data-item="Window Blinds (+ Rails)" data-type="attached">Window Blinds</button>
                                    <button type="button" class="quick-add-btn" data-item="Curtain Rods/Brackets" data-type="attached">Curtain Rods</button>
                                    <button type="button" class="quick-add-btn" data-item="TV Wall Bracket" data-type="attached" data-is-tv-bracket="true">TV Bracket</button>
                                    <button type="button" class="quick-add-btn" data-item="Smart Thermostat (Wired)" data-type="attached">Smart Thermostat</button>
                                    <button type="button" class="quick-add-btn" data-item="Hardwired Security System" data-type="attached">Security System</button>
                                    <button type="button" class="quick-add-btn" data-item="Built-in Speakers" data-type="attached">Built-in Speakers</button>
                                    <button type="button" class="quick-add-btn" data-item="Fixed Mirrors" data-type="attached">Fixed Mirrors</button>
                                    <button type="button" class="quick-add-btn" data-item="Wall-mounted Shelves" data-type="attached">Wall Shelves</button>
                                </div>
                            </div>
                        
                            <!-- Items List Container -->
                            <div id="attached-goods-list" style="margin-bottom: 20px;">
                                <!-- Items will be dynamically added here -->
                            </div>
                            
                            <!-- Add New Item Button (Hidden by default) -->
                            <button type="button" id="add-attached-item-btn" class="btn-secondary" style="margin-bottom: 20px; display: none;" <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                Add Item
                            </button>
                            
                            <!-- Not Applicable Checkbox -->
                            <div class="form-group" style="margin-top: 24px; padding-top: 24px; border-top: 1px solid #e5e7eb;">
                                <label class="checkbox-label selectable-option">
                                    <input 
                                        type="checkbox" 
                                        id="excluded_items_na"
                                        onchange="handleItemsNA('excluded', this.checked)"
                                        <?= $should_disable_legal_and_rpr ? 'disabled' : '' ?>
                                    >
                                    <span>Not Applicable (No excluded attached goods - all included)</span>
                                </label>
                            </div>
                            
                            <!-- Walk-through Disclaimer -->
                            <div class="form-group" style="margin-top: 20px;">
                                <label class="checkbox-label selectable-option">
                                    <input 
                                        type="checkbox" 
                                        id="attached_walkthrough_disclaimer"
                                        onchange="toggleWalkthroughDisclaimer('attached', this.checked)"
                                        checked
                                        disabled
                                        <?= $should_disable_legal_and_rpr ? '' : '' ?>
                                    >
                                    <span>Include walk-through disclaimer</span>
                                </label>
                                <div id="attached_disclaimer_text" style="margin-top: 12px; padding: 12px; background: #f9fafb; border-radius: 8px; font-size: 13px; color: #6b7280; display: none;">
                                    <strong>Disclaimer:</strong> Excluded attached goods will be verified during final walk-through. Seller will replace removed items with equivalent alternatives or restore mounting holes/connections. Wall surfaces will be patched and painted to match adjacent areas.
                                </div>
                            </div>
                            
                            <input type="hidden" id="attached_goods_exceptions_json" name="attached_goods_exceptions_json" value="<?= htmlspecialchars(json_encode(['items' => $excluded_items, 'this_applies_to_me' => $excluded_this_applies, 'not_applicable' => $excluded_not_applicable, 'walkthrough_disclaimer' => $excluded_walkthrough_disclaimer])) ?>">
                        </div>
                    </div>
                    
                    <!-- Energy Equipment Legal Conditions (Auto-generated) -->
                    <?php
                    // Generate legal text from energy equipment
                    $energy_equipment_legal_text = '';
                    // Parse energy equipment data (similar to preview.php and post.php)
                    $energy_equipment_parsed = [];
                    $energy_equipment_applicable = 'no';
                    // Try both column names: energy_equipment_json and energy_equipment
                    // Note: save_step2.php saves to 'energy_equipment' column
                    $energy_json = $draft['energy_equipment'] ?? $draft['energy_equipment_json'] ?? null;
                    
                    // Debug: Log what we found
                    error_log("step4.php: Checking energy equipment data");
                    error_log("step4.php: energy_equipment column value: " . (isset($draft['energy_equipment']) ? substr($draft['energy_equipment'], 0, 200) : 'NOT SET'));
                    error_log("step4.php: energy_equipment_json column value: " . (isset($draft['energy_equipment_json']) ? substr($draft['energy_equipment_json'], 0, 200) : 'NOT SET'));
                    
                    if (!empty($energy_json)) {
                        $json_string = $energy_json;
                        $decoded = json_decode($json_string, true);
                        
                        error_log("step4.php: JSON decode result: " . ($decoded !== null ? 'SUCCESS' : 'FAILED - ' . json_last_error_msg()));
                        
                        if ($decoded !== null && is_array($decoded)) {
                            // Check if it's the new format (object with applicable and equipment array)
                            if (isset($decoded['applicable']) && isset($decoded['equipment'])) {
                                $energy_equipment_applicable = $decoded['applicable'] ?? 'no';
                                $energy_equipment_parsed = is_array($decoded['equipment']) ? $decoded['equipment'] : [];
                                error_log("step4.php: New format detected - applicable: " . $energy_equipment_applicable . ", equipment count: " . count($energy_equipment_parsed));
                            } else {
                                // Old format - array of equipment
                                $energy_equipment_parsed = $decoded;
                                $energy_equipment_applicable = 'yes';
                                error_log("step4.php: Old format detected - equipment count: " . count($energy_equipment_parsed));
                            }
                        }
                    } else {
                        error_log("step4.php: No energy equipment data found in draft");
                    }
                    
                    // Only generate legal text if applicable is 'yes' and we have equipment
                    error_log("step4.php: Final check - applicable: " . $energy_equipment_applicable . ", parsed count: " . count($energy_equipment_parsed));
                    if ($energy_equipment_applicable === 'yes' && !empty($energy_equipment_parsed) && is_array($energy_equipment_parsed)) {
                        error_log("step4.php: Generating legal text from " . count($energy_equipment_parsed) . " equipment items");
                        $conditions = [];
                        $typeLabels = [
                            'solar_pv' => 'Solar PV',
                            'battery' => 'Battery',
                            'heat_pump' => 'Heat Pump',
                            'ev_charger' => 'EV Charger',
                            'boiler' => 'Boiler',
                            'ac' => 'AC',
                            'water_heater' => 'Water Heater',
                            'other' => 'Other Equipment'
                        ];
                        
                        foreach ($energy_equipment_parsed as $item) {
                            if (!is_array($item)) {
                                continue;
                            }
                            
                            // Skip if all key fields are empty
                            $has_any_data = false;
                            if (!empty($item['type']) || !empty($item['other_type']) ||
                                !empty($item['model_capacity']) || 
                                !empty($item['installed_year']) ||
                                !empty($item['installer']) ||
                                !empty($item['memo']) ||
                                !empty($item['ownership']) ||
                                (isset($item['monitoring_transfer']) && $item['monitoring_transfer'])) {
                                $has_any_data = true;
                            }
                            
                            if (!$has_any_data) {
                                continue;
                            }
                            
                            $typeLabel = $typeLabels[$item['type'] ?? ''] ?? ($item['other_type'] ?? 'Equipment');
                            $model = $item['model_capacity'] ?? '';
                            
                            // Lease/PPA conditions
                            if (($item['ownership'] ?? '') === 'lease_ppa') {
                                $conditions[] = "Equipment contract transfer required for {$typeLabel}" . ($model ? " ({$model})" : '') . ". Unpaid/remaining balance disclosure and supplier consent/credit approval conditions apply.";
                            }
                            
                            // Financed conditions
                            if (($item['ownership'] ?? '') === 'financed') {
                                $conditions[] = "Related security/mortgage release or balance settlement/transfer required for {$typeLabel}" . ($model ? " ({$model})" : '') . ".";
                            }
                            
                            // Monitoring transfer
                            if (!empty($item['monitoring_transfer'])) {
                                $conditions[] = "Monitoring/app account transfer and password reset required for {$typeLabel}" . ($model ? " ({$model})" : '') . ".";
                            }
                        }
                        
                        if (!empty($conditions)) {
                            $energy_equipment_legal_text = implode("\n\n", $conditions);
                            error_log("step4.php: Generated legal text with " . count($conditions) . " conditions");
                        } else {
                            error_log("step4.php: No conditions generated (all equipment may be 'owned' with no monitoring transfer)");
                        }
                    } else {
                        error_log("step4.php: Skipping legal text generation - applicable: " . $energy_equipment_applicable . ", parsed empty: " . (empty($energy_equipment_parsed) ? 'YES' : 'NO'));
                    }
                    ?>
                    
                    <!-- Energy Equipment Legal Conditions -->
                    <div class="form-section">
                        <div class="document-upload-card">
                        <div style="margin-bottom: 20px;">
                            <label class="form-label">Energy Equipment Legal Conditions</label>
                            <?php 
                            // Check if we have energy equipment (even if no legal text was generated)
                            $has_energy_equipment_data = ($energy_equipment_applicable === 'yes' && !empty($energy_equipment_parsed) && is_array($energy_equipment_parsed) && count($energy_equipment_parsed) > 0);
                            ?>
                            <?php if ($has_energy_equipment_data): ?>
                            <p class="form-help" style="margin-bottom: 12px;">
                                <span style="padding: 4px 8px; background: #dbeafe; color: #1e40af; border-radius: 4px; font-size: 12px; font-weight: 600;">Auto-generated from Energy Equipment</span>
                            </p>
                            <?php else: ?>
                            <p class="form-help" style="margin-bottom: 12px;">
                                <span style="padding: 4px 8px; background: #fef3c7; color: #92400e; border-radius: 4px; font-size: 12px; font-weight: 600;">No energy equipment added in Step 2</span>
                            </p>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (!empty($energy_equipment_legal_text)): ?>
                        <!-- Auto-generated text (read-only preview) -->
                        <div style="margin-bottom: 16px; padding: 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
                            <div style="font-size: 13px; font-weight: 600; color: #6b7280; margin-bottom: 8px;">Auto-generated Conditions:</div>
                            <div style="font-size: 14px; color: #374151; line-height: 1.6; white-space: pre-wrap;"><?= htmlspecialchars($energy_equipment_legal_text) ?></div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Editable textarea for manual additions -->
                        <div class="form-group">
                            <label class="form-label">Legal Conditions</label>
                            <p class="form-help" style="margin-bottom: 8px;">
                                <?php if (!empty($energy_equipment_legal_text)): ?>
                                You can add additional conditions or modify the auto-generated text below:
                                <?php else: ?>
                                Add legal conditions related to energy equipment (if any equipment was added in Step 2, conditions will be auto-generated):
                                <?php endif; ?>
                            </p>
                            <textarea 
                                name="energy_equipment_legal_conditions" 
                                id="energy_equipment_legal_conditions"
                                class="form-input"
                                rows="6"
                                placeholder="Add any legal conditions related to energy equipment here..."
                            ><?= htmlspecialchars($draft['energy_equipment_legal_conditions'] ?? $energy_equipment_legal_text) ?></textarea>
                        </div>
                        
                        <!-- Document Upload Section -->
                        <div class="form-group" style="margin-top: 20px;">
                            <label class="form-label" style="font-weight: 600; margin-bottom: 8px;">
                                Energy Equipment Documents <span style="color: #6b7280; font-size: 12px;">(Optional now, Required before closing)</span>
                            </label>
                            <p class="form-help" style="margin-bottom: 12px;">Upload contracts, receipts, warranties, or inspection reports (PDF)</p>
                            <div class="upload-area">
                                <input type="file" id="energy_equipment_docs" accept=".pdf" multiple style="display: none;" data-document-type="energy_equipment_docs">
                                <label for="energy_equipment_docs" class="upload-content">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                        <polyline points="14 2 14 8 20 8"/>
                                    </svg>
                                    <span>Click to upload PDF documents</span>
                                    <small>or drag and drop</small>
                                </label>
                            </div>
                            <div class="uploaded-files-container" id="energyEquipmentDocsContainer">
                                <?php if (isset($docs_by_type['energy_equipment_docs'])): ?>
                                    <?php foreach ($docs_by_type['energy_equipment_docs'] as $doc): ?>
                                        <div class="uploaded-file-badge" data-doc-id="<?= $doc['id'] ?>">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                            </svg>
                                            <span class="file-name"><?= htmlspecialchars($doc['original_filename'] ?? $doc['file_name'] ?? 'document.pdf') ?></span>
                                            <button type="button" class="btn-delete-file" data-doc-id="<?= $doc['id'] ?>" data-document-type="energy_equipment_docs" onclick="deleteUploadedFile(this)">×</button>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        </div>
                    </div>
                    
                    <!-- Material Latent Defect Disclosure -->
                    <div class="form-section">
                        <div class="document-upload-card">
                        <div class="disclosure-header">
                            <div class="label-with-badges">
                                <label class="form-label">Material Latent Defect Disclosure *</label>
                                <div class="badge-group-inline">
                                    <span class="badge badge-required">Required</span>
                                    <span class="badge badge-reca">RECA Mandatory</span>
                            </div>
                            </div>
                            <p class="form-help">Disclose any known material defects that may affect the property value or buyer's decision</p>
                    </div>

                        <!-- Step 1: Quick Check -->
                        <div class="disclosure-step-1">
                            <div class="quick-check-toggle">
                                <label class="toggle-option <?= ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === false) ? 'active' : (!isset($material_defects['has_issues']) ? 'active' : '') ?>">
                                    <input 
                                        type="radio" 
                                        name="quick_check" 
                                        value="none"
                                        <?= ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === false) ? 'checked' : (!isset($material_defects['has_issues']) ? 'checked' : '') ?>
                                        onchange="handleQuickCheck('none')"
                                    >
                                    <span class="toggle-label">No issues (None)</span>
                                </label>
                                <label class="toggle-option <?= ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === true) ? 'active' : '' ?>">
                                    <input 
                                        type="radio" 
                                        name="quick_check" 
                                        value="issues"
                                        <?= ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === true) ? 'checked' : '' ?>
                                        onchange="handleQuickCheck('issues')"
                                    >
                                    <span class="toggle-label">Add issues (Has issues to disclose)</span>
                                </label>
                            </div>
                    </div>

                        <!-- Step 2: Category Selection -->
                        <div id="disclosureStep2" style="display: <?= ($material_defects && isset($material_defects['has_issues']) && $material_defects['has_issues'] === true) ? 'block' : 'none' ?>;">
                            <div class="disclosure-step-2">
                                <p class="form-help" style="margin-bottom: 16px;">Select categories that apply to your property:</p>
                                <div class="category-chips-container">
                                    <div class="category-chips">
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['structural'])) ? 'active' : '' ?>"
                                            data-category="structural"
                                            onclick="toggleCategory('structural')"
                                        >Structure/Exterior</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['moisture'])) ? 'active' : '' ?>"
                                            data-category="moisture"
                                            onclick="toggleCategory('moisture')"
                                        >Moisture/Mold</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['electrical'])) ? 'active' : '' ?>"
                                            data-category="electrical"
                                            onclick="toggleCategory('electrical')"
                                        >Electrical/Gas/Plumbing</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['hazardous'])) ? 'active' : '' ?>"
                                            data-category="hazardous"
                                            onclick="toggleCategory('hazardous')"
                                        >Hazardous Materials</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['pest'])) ? 'active' : '' ?>"
                                            data-category="pest"
                                            onclick="toggleCategory('pest')"
                                        >Pest/Animals</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['illegal'])) ? 'active' : '' ?>"
                                            data-category="illegal"
                                            onclick="toggleCategory('illegal')"
                                        >Illegal/Unpermitted</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['legal'])) ? 'active' : '' ?>"
                                            data-category="legal"
                                            onclick="toggleCategory('legal')"
                                        >Legal/Rights</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['condo'])) ? 'active' : '' ?>"
                                            data-category="condo"
                                            onclick="toggleCategory('condo')"
                                        >Condo/Strata</button>
                                        <button 
                                            type="button" 
                                            class="category-chip <?= (isset($material_defects['categories']['other'])) ? 'active' : '' ?>"
                                            data-category="other"
                                            onclick="toggleCategory('other')"
                                        >Other Material Facts</button>
                                    </div>
                                </div>
                                
                                <!-- Category Cards Container -->
                                <div id="categoryCardsContainer" class="category-cards-container"></div>
                            </div>
                        </div>
                        
                        <!-- Hidden input for disclosure JSON -->
                        <input type="hidden" id="material_latent_defects_json" value="<?= htmlspecialchars($draft['material_latent_defects'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Seller's Conditions (Optional) -->
                    <div class="document-upload-card" style="margin-top: 24px;">
                        <div class="document-header">
                            <div class="document-info">
                                <h3>Seller's Conditions</h3>
                                <div class="badge-group-inline" style="margin-top: 4px;">
                                    <span class="badge" style="background: #E5E7EB; color: #6B7280; font-size: 12px;">Optional</span>
                                </div>
                                <p style="font-size: 13px; color: #6B7280; margin-top: 8px; margin-bottom: 0;">Enter any conditions you require for accepting an offer. Conditions visible to buyers will be shown when they make an offer.</p>
                            </div>
                        </div>

                        <!-- Conditions List Container -->
                        <div id="seller-conditions-list" style="margin-top: 20px;">
                            <!-- Condition cards will be dynamically added here -->
                        </div>

                        <!-- Add Condition Button -->
                        <button 
                            type="button" 
                            id="add-seller-condition-btn" 
                            class="btn-secondary" 
                            style="margin-top: 16px;"
                            onclick="addSellerCondition()"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;">
                                <line x1="12" y1="5" x2="12" y2="19"></line>
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                            </svg>
                            Add condition
                        </button>

                        <div id="seller-conditions-max-warning" style="display: none; margin-top: 12px; padding: 12px; background: #fef3c7; border-radius: 8px; border-left: 4px solid #f59e0b;">
                            <p style="font-size: 13px; color: #92400e; margin: 0;">
                                <strong>Maximum reached:</strong> You can add up to 5 conditions. Remove one to add another.
                            </p>
                        </div>

                        <!-- Hidden input for seller conditions JSON -->
                        <input type="hidden" id="seller_conditions_json" name="seller_conditions_json" value="<?= htmlspecialchars(json_encode($seller_conditions)) ?>">
                    </div>
                    
                    <!-- Availability Schedule (Optional) -->
                    <div class="document-upload-card" style="margin-top: 24px;">
                        <div class="document-header">
                            <div class="document-info">
                                <h3>Availability Schedule</h3>
                                <div class="badge-group-inline" style="margin-top: 4px;">
                                    <span class="badge" style="background: #E5E7EB; color: #6B7280; font-size: 12px;">Optional</span>
                                </div>
                                <p style="font-size: 13px; color: #6B7280; margin-top: 8px; margin-bottom: 0;">Set when your property is available for viewings. You can add multiple schedules for different time periods.</p>
                            </div>
                        </div>
                        
                        <!-- Schedules List Container -->
                        <div id="availability-schedules-list" style="margin-top: 20px;">
                            <!-- Schedule cards will be dynamically added here -->
                        </div>
                        
                        <!-- Add Schedule Button -->
                        <button 
                            type="button" 
                            id="add-availability-schedule-btn" 
                            class="btn-secondary" 
                            style="margin-top: 16px;"
                            onclick="addAvailabilitySchedule()"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;">
                                <line x1="12" y1="5" x2="12" y2="19"></line>
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                            </svg>
                            Add Schedule
                        </button>
                        
                        <!-- Hidden input for availability schedules JSON -->
                        <input type="hidden" id="availability_schedules_json" name="availability_schedules_json" value="<?= htmlspecialchars(json_encode($availability_schedules)) ?>">
                    </div>
                </form>
            </div>
        </main>

        <!-- Footer Navigation -->
        <footer class="footer-nav">
            <button type="button" class="btn-secondary" onclick="window.location.href='step3.php?draft_id=<?= $draft_id ?>'">
                Back
            </button>
            <button type="button" class="btn-primary" id="nextBtn">
                Next
            </button>
        </footer>
    </div>

    <!-- Item Form Template (Hidden) -->
    <script type="text/template" id="item-form-template">
        <div class="item-form-card" data-item-id="{{ITEM_ID}}">
            <div class="item-form-header">
                <div style="flex: 1;">
                    <input 
                        type="text" 
                        class="item-name-input form-input" 
                        placeholder="Item name / type (required)" 
                        value="{{NAME}}"
                        required
                    >
                </div>
                <button type="button" class="btn-remove-item" onclick="removeItem(this)" style="margin-left: 12px; color: #dc2626; padding: 8px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                <div class="form-group">
                    <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Brand / Model (Recommended)</label>
                    <input 
                        type="text" 
                        class="item-brand-input form-input" 
                        placeholder="e.g., Samsung QN65Q90, LG LFXS28968S"
                        value="{{BRAND}}"
                    >
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Quantity / Location</label>
                    <input 
                        type="text" 
                        class="item-location-input form-input" 
                        placeholder="e.g., Living 1 / Bedroom 2, Kitchen island"
                        value="{{LOCATION}}"
                    >
                </div>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 12px;">
                <div class="form-group">
                    <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Condition (Optional)</label>
                    <select class="item-condition-input form-select">
                        <option value="">Select condition</option>
                        <option value="New" {{CONDITION_NEW}}>New</option>
                        <option value="Good" {{CONDITION_GOOD}}>Good</option>
                        <option value="Fair" {{CONDITION_FAIR}}>Fair</option>
                        <option value="Needs repair" {{CONDITION_REPAIR}}>Needs repair</option>
                    </select>
                </div>
                <div class="form-group" id="power-type-group-{{ITEM_ID}}">
                    <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Power / Connection</label>
                    <div class="radio-group" style="gap: 12px; margin-top: 4px;">
                        <label class="radio-label">
                            <input type="radio" name="power_type_{{ITEM_ID}}" value="hardwired" {{POWER_HARDWIRED}}>
                            <span style="font-size: 13px;">Hardwired</span>
                        </label>
                        <label class="radio-label">
                            <input type="radio" name="power_type_{{ITEM_ID}}" value="plug-in" {{POWER_PLUGIN}}>
                            <span style="font-size: 13px;">Plug-in</span>
                        </label>
                        <label class="radio-label">
                            <input type="radio" name="power_type_{{ITEM_ID}}" value="battery" {{POWER_BATTERY}}>
                            <span style="font-size: 13px;">Battery</span>
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="form-group" style="margin-top: 12px;" id="ownership-group-{{ITEM_ID}}">
                <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Ownership</label>
                <div class="radio-group" style="gap: 12px; margin-top: 4px;">
                    <label class="radio-label">
                        <input type="radio" name="ownership_{{ITEM_ID}}" value="owned" {{OWNERSHIP_OWNED}}>
                        <span style="font-size: 13px;">Owned</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="ownership_{{ITEM_ID}}" value="rented" {{OWNERSHIP_RENTED}}>
                        <span style="font-size: 13px;">Rented/Subscription</span>
                    </label>
                </div>
                <div id="rental-details-{{ITEM_ID}}" style="margin-top: 12px; display: none;">
                    <input 
                        type="text" 
                        class="item-rental-provider form-input" 
                        placeholder="Provider (e.g., Enercare, Reliance)"
                        value="{{RENTAL_PROVIDER}}"
                        style="margin-bottom: 8px;"
                    >
                    <div class="radio-group" style="gap: 12px;">
                        <label class="radio-label">
                            <input type="radio" name="rental_assumption_{{ITEM_ID}}" value="buyer_assumes" {{RENTAL_BUYER}}>
                            <span style="font-size: 13px;">Buyer assumes</span>
                        </label>
                        <label class="radio-label">
                            <input type="radio" name="rental_assumption_{{ITEM_ID}}" value="seller_buys_out" {{RENTAL_SELLER}}>
                            <span style="font-size: 13px;">Seller buys out</span>
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="form-group" style="margin-top: 12px;">
                <label class="form-label" style="font-size: 13px; margin-bottom: 6px;">Notes / Conditions (Optional)</label>
                <textarea 
                    class="item-notes-input form-textarea" 
                    placeholder="e.g., Bracket excluded, as-is no value, amp/hub excluded"
                    rows="2"
                    style="resize: vertical;"
                >{{NOTES}}</textarea>
            </div>
            
            <!-- TV Special Handling -->
            <div id="tv-options-{{ITEM_ID}}" style="margin-top: 12px; padding: 12px; background: #fef3c7; border-radius: 8px; display: none;">
                <div style="font-size: 13px; font-weight: 600; color: #92400e; margin-bottom: 8px;">TV & Bracket Combination *</div>
                <div class="radio-group" style="gap: 12px;">
                    <label class="radio-label">
                        <input type="radio" name="tv_option_{{ITEM_ID}}" value="tv_only" {{TV_TV_ONLY}}>
                        <span style="font-size: 13px;">A. TV only remains (bracket removed)</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="tv_option_{{ITEM_ID}}" value="tv_and_bracket" {{TV_BOTH}}>
                        <span style="font-size: 13px;">B. TV + bracket both remain</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="tv_option_{{ITEM_ID}}" value="take_all" {{TV_TAKE_ALL}}>
                        <span style="font-size: 13px;">C. TV and bracket both taken</span>
                    </label>
                </div>
                
                <!-- Conditional Restore Section (for TV options A and C only) -->
                <div id="tv-restore-options-{{ITEM_ID}}" style="margin-top: 12px; padding: 12px; background: #f9fafb; border-radius: 8px; display: none;">
                    <div style="font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px;">Restoration Option:</div>
                    <label class="checkbox-label">
                        <input type="checkbox" name="tv_restore_wall_{{ITEM_ID}}" id="tv_restore_wall_{{ITEM_ID}}" {{TV_RESTORE_WALL}} checked>
                        <span style="font-size: 13px;">Patch & Paint wall</span>
                    </label>
                </div>
            </div>
            
            <!-- Restore/Replace Options (for attached items) -->
            <div id="restore-options-{{ITEM_ID}}" style="margin-top: 12px; padding: 12px; background: #f9fafb; border-radius: 8px; display: none;">
                <div style="font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px;">Restoration Option:</div>
                <div class="radio-group" style="gap: 12px;">
                    <label class="radio-label">
                        <input type="radio" name="restore_option_{{ITEM_ID}}" value="replace_equivalent" {{RESTORE_REPLACE}}>
                        <span style="font-size: 13px;">Replace with equivalent</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="restore_option_{{ITEM_ID}}" value="patch_paint" {{RESTORE_PATCH}}>
                        <span style="font-size: 13px;">Patch and paint wall</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="restore_option_{{ITEM_ID}}" value="none" {{RESTORE_NONE}}>
                        <span style="font-size: 13px;">No restoration needed</span>
                    </label>
                </div>
            </div>
            
            <!-- File Uploads -->
            <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                <div style="font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px;">Attachments (Optional):</div>
                <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div>
                        <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">Photo</label>
                        <input type="file" class="item-photo-input" accept="image/*" multiple>
                        <div class="item-photos-preview" style="margin-top: 8px;"></div>
                    </div>
                    <div>
                        <label class="form-label" style="font-size: 12px; margin-bottom: 4px;">Receipt/Warranty</label>
                        <input type="file" class="item-receipt-input" accept=".pdf,.jpg,.jpeg,.png">
                        <div class="item-receipt-preview" style="margin-top: 8px;"></div>
                    </div>
                </div>
            </div>
            
            <!-- As-is Checkbox -->
            <div class="form-group" style="margin-top: 12px;">
                <label class="checkbox-label">
                    <input type="checkbox" class="item-as-is-input" {{AS_IS_CHECKED}}>
                    <span style="font-size: 13px;">As-is, no value consideration</span>
                </label>
            </div>
            
            <!-- Generated Schedule Text Preview -->
            <div class="schedule-preview" style="margin-top: 12px; padding: 10px; background: #f9fafb; border-radius: 6px; font-size: 12px; color: #6b7280; display: none;">
                <strong>Schedule text:</strong> <span class="schedule-text-preview"></span>
            </div>
        </div>
    </script>

    <!-- Availability Schedule Card Template -->
    <script type="text/template" id="availability-schedule-template">
        <div class="availability-schedule-card" data-schedule-id="{{SCHEDULE_ID}}" style="margin-bottom: 20px; padding: 20px; background: #f9fafb; border-radius: 12px; border: 1px solid #e5e7eb;">
            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 16px;">
                <h4 style="font-size: 15px; font-weight: 600; color: #1f2937; margin: 0;">Schedule #{{SCHEDULE_NUMBER}}</h4>
                <button type="button" class="btn-remove-schedule" onclick="removeAvailabilitySchedule(this)" style="color: #dc2626; padding: 4px 8px; background: transparent; border: none; cursor: pointer; font-size: 18px; line-height: 1;">
                    ×
                </button>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Schedule Type *</label>
                <div class="radio-group">
                    <label class="radio-label">
                        <input type="radio" name="schedule_type_{{SCHEDULE_ID}}" value="weekday" {{TYPE_WEEKDAY}} required onchange="handleScheduleTypeChange('{{SCHEDULE_ID}}', 'weekday')">
                        <span>Recurring (Weekdays)</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="schedule_type_{{SCHEDULE_ID}}" value="specific" {{TYPE_SPECIFIC}} required onchange="handleScheduleTypeChange('{{SCHEDULE_ID}}', 'specific')">
                        <span>Specific Date</span>
                    </label>
                </div>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Start Date *</label>
                    <input 
                        type="date" 
                        class="schedule-start-date form-input" 
                        value="{{START_DATE}}"
                        required
                        min="<?= date('Y-m-d') ?>"
                    >
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">End Date *</label>
                    <input 
                        type="date" 
                        class="schedule-end-date form-input" 
                        value="{{END_DATE}}"
                        required
                        min="<?= date('Y-m-d') ?>"
                    >
                </div>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Start Time *</label>
                    <input 
                        type="time" 
                        class="schedule-start-time form-input" 
                        value="{{START_TIME}}"
                        required
                    >
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">End Time *</label>
                    <input 
                        type="time" 
                        class="schedule-end-time form-input" 
                        value="{{END_TIME}}"
                        required
                    >
                </div>
            </div>
            
            <!-- Weekday Selection (shown when weekday type is selected) -->
            <div id="weekday-selection-{{SCHEDULE_ID}}" style="display: {{WEEKDAY_DISPLAY}}; margin-bottom: 16px;">
                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Select Weekdays *</label>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{SUN_BG}}; border: 1px solid {{SUN_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="0" {{SUN_CHECKED}}>
                        <span>Sun</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{MON_BG}}; border: 1px solid {{MON_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="1" {{MON_CHECKED}}>
                        <span>Mon</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{TUE_BG}}; border: 1px solid {{TUE_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="2" {{TUE_CHECKED}}>
                        <span>Tue</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{WED_BG}}; border: 1px solid {{WED_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="3" {{WED_CHECKED}}>
                        <span>Wed</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{THU_BG}}; border: 1px solid {{THU_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="4" {{THU_CHECKED}}>
                        <span>Thu</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{FRI_BG}}; border: 1px solid {{FRI_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="5" {{FRI_CHECKED}}>
                        <span>Fri</span>
                    </label>
                    <label class="checkbox-label" style="padding: 8px 12px; background: {{SAT_BG}}; border: 1px solid {{SAT_BORDER}}; border-radius: 6px; cursor: pointer;">
                        <input type="checkbox" class="weekday-checkbox" value="6" {{SAT_CHECKED}}>
                        <span>Sat</span>
                    </label>
                </div>
            </div>
            
            <!-- Specific Date Selection (shown when specific type is selected) -->
            <div id="specific-date-selection-{{SCHEDULE_ID}}" style="display: {{SPECIFIC_DISPLAY}}; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Specific Date *</label>
                    <input 
                        type="date" 
                        class="schedule-specific-date form-input" 
                        value="{{SPECIFIC_DATE}}"
                        min="<?= date('Y-m-d') ?>"
                    >
                </div>
            </div>
        </div>
    </script>

    <!-- Seller Condition Card Template -->
    <script type="text/template" id="seller-condition-template">
        <div class="seller-condition-card" data-condition-id="{{CONDITION_ID}}" style="margin-bottom: 20px; padding: 20px; background: #f9fafb; border-radius: 12px; border: 1px solid #e5e7eb;">
            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 16px;">
                <h4 style="font-size: 15px; font-weight: 600; color: #1f2937; margin: 0;">Condition #{{CONDITION_NUMBER}}</h4>
                <button type="button" class="btn-remove-condition" onclick="removeSellerCondition(this)" style="color: #dc2626; padding: 4px 8px; background: transparent; border: none; cursor: pointer; font-size: 18px; line-height: 1;">
                    ×
                </button>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Type (Optional)</label>
                <select class="condition-type-select form-input">
                    <option value="">Select type (optional)</option>
                    <option value="possession" {{TYPE_POSSESSION}}>Possession/Completion timing</option>
                    <option value="rpr_compliance" {{TYPE_RPR}}>RPR & municipal compliance</option>
                    <option value="title_clear" {{TYPE_TITLE}}>Title clear / encumbrances</option>
                    <option value="tenancy" {{TYPE_TENANCY}}>Tenancy (vacant/assume)</option>
                    <option value="inclusions" {{TYPE_INCLUSIONS}}>Inclusions/Exclusions</option>
                    <option value="lawyer_review" {{TYPE_LAWYER}}>Lawyer review/approval</option>
                    <option value="seller_financing" {{TYPE_FINANCING}}>Seller financing availability</option>
                    <option value="other" {{TYPE_OTHER}}>Other</option>
                </select>
                <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Selecting a type will auto-fill a template you can customize</small>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Description / Clause Text *</label>
                <textarea 
                    class="condition-text-input form-textarea" 
                    placeholder="Enter condition description or clause text..."
                    rows="3"
                    maxlength="300"
                    required
                >{{TEXT}}</textarea>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                    <small style="font-size: 12px; color: #6b7280;">
                        <span class="condition-char-count">0</span>/300 characters
                    </small>
                    <small style="font-size: 12px; color: #dc2626; display: none;" class="condition-text-warning">
                        Contains prohibited content (contact info, links, etc.)
                    </small>
                </div>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label" style="font-size: 14px; margin-bottom: 8px; font-weight: 600; color: #374151;">Deadline (Optional)</label>
                <input 
                    type="date" 
                    class="condition-deadline-input form-input" 
                    placeholder="yyyy-mm-dd"
                    min="<?= date('Y-m-d') ?>"
                    value="{{DEADLINE}}"
                    style="max-width: 300px;"
                >
                <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Deadline must be today or later</small>
            </div>
        </div>
    </script>

    <script>
        // Pass owners_relationship from step1 to JavaScript
        window.ownersRelationship = <?= json_encode($draft['owners_relationship'] ?? '') ?>;
        console.log('🔍 step4.php: owners_relationship from database =', window.ownersRelationship);
        console.log('🔍 step4.php: marital_status from database =', <?= json_encode($draft['marital_status'] ?? '') ?>);
        <?php
        // Make sure $defaultMaritalStatus is available in this scope
        $defaultMaritalStatus = 'single';
        $ownersRelationship = $draft['owners_relationship'] ?? '';
        if ($ownersRelationship === 'spouses') {
            $defaultMaritalStatus = 'married';
        } elseif (!empty($draft['marital_status'])) {
            $defaultMaritalStatus = $draft['marital_status'];
        }
        ?>
        console.log('🔍 step4.php: defaultMaritalStatus should be =', <?= json_encode($defaultMaritalStatus) ?>);
        
        // Pass MH document data to JavaScript
        <?php if ($is_manufactured_mobile && $is_mh_fee_simple): ?>
        <?php if ($mh_rpr_doc): ?>
        window.mhRprDocData = <?= json_encode([
            'id' => $mh_rpr_doc['id'],
            'original_filename' => $mh_rpr_doc['original_filename'] ?? '',
            'file_name' => $mh_rpr_doc['file_name'] ?? ''
        ]) ?>;
        <?php else: ?>
        window.mhRprDocData = null;
        <?php endif; ?>
        
        <?php if ($mh_land_title_doc): ?>
        window.mhLandTitleDocData = <?= json_encode([
            'id' => $mh_land_title_doc['id'],
            'original_filename' => $mh_land_title_doc['original_filename'] ?? '',
            'file_name' => $mh_land_title_doc['file_name'] ?? ''
        ]) ?>;
        <?php else: ?>
        window.mhLandTitleDocData = null;
        <?php endif; ?>
        <?php else: ?>
        window.mhRprDocData = null;
        window.mhLandTitleDocData = null;
        <?php endif; ?>
    </script>
    
    <!-- Marital Status and Spouse Information JavaScript -->
    <script>
        // Marital Status and Spouse Information Handling
        document.addEventListener('DOMContentLoaded', function() {
            const maritalStatusRadios = document.querySelectorAll('input[name="marital_status"]');
            const dowerAlert = document.getElementById('dower-rights-alert');
            const dowerStatusBadge = document.getElementById('dower-status-badge');
            const spouseInfoSection = document.getElementById('spouse-info-section');
            
            // Initialize on page load
            const checkedMaritalStatus = document.querySelector('input[name="marital_status"]:checked');
            if (checkedMaritalStatus && checkedMaritalStatus.value === 'married') {
                if (spouseInfoSection) spouseInfoSection.style.display = 'block';
                if (dowerAlert) dowerAlert.style.display = 'block';
                if (dowerStatusBadge) dowerStatusBadge.style.display = 'block';
                
                // Set required on spouse fields
                if (spouseInfoSection) {
                    const spouseFields = spouseInfoSection.querySelectorAll('#spouse_last_name, #spouse_first_name, #spouse_email, #spouse_phone');
                    spouseFields.forEach(field => {
                        if (field) field.setAttribute('required', 'required');
                    });
                }
            }
            
            // Handle marital status change
            maritalStatusRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    if (this.value === 'married') {
                        // Show spouse info section and dower badges
                        if (spouseInfoSection) spouseInfoSection.style.display = 'block';
                        if (dowerAlert) dowerAlert.style.display = 'block';
                        if (dowerStatusBadge) dowerStatusBadge.style.display = 'block';
                        
                        // Set required on spouse fields
                        if (spouseInfoSection) {
                            const spouseFields = spouseInfoSection.querySelectorAll('#spouse_last_name, #spouse_first_name, #spouse_email, #spouse_phone');
                            spouseFields.forEach(field => {
                                if (field) field.setAttribute('required', 'required');
                            });
                        }
                        
                        // Scroll to spouse section
                        setTimeout(() => {
                            if (spouseInfoSection) {
                                spouseInfoSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            }
                        }, 100);
                    } else {
                        // Hide spouse info section and dower badges
                        if (spouseInfoSection) spouseInfoSection.style.display = 'none';
                        if (dowerAlert) dowerAlert.style.display = 'none';
                        if (dowerStatusBadge) dowerStatusBadge.style.display = 'none';
                        
                        // Remove required from spouse fields
                        if (spouseInfoSection) {
                            const spouseFields = spouseInfoSection.querySelectorAll('input[required], select[required]');
                            spouseFields.forEach(field => {
                                field.removeAttribute('required');
                            });
                        }
                    }
                });
            });
        });
    </script>
    
    <script src="js/step4.js?v=<?= time() ?>"></script>
    
    <script>
        // Utility button styling
        function updateUtilityButtonStyle(button) {
            if (!button) return;
            const checkbox = button.querySelector('input[type="checkbox"]');
            if (!checkbox) return;
            
            if (checkbox.checked) {
                // Checked: Blue
                button.style.background = '#3b82f6';
                button.style.borderColor = '#2563eb';
                button.style.color = '#ffffff';
            } else {
                // Unchecked: White
                button.style.background = '#ffffff';
                button.style.borderColor = '#d1d5db';
                button.style.color = '#374151';
            }
        }
        
        // Make updateUtilityButtonStyle globally accessible
        window.updateUtilityButtonStyle = updateUtilityButtonStyle;
        
        function initializeUtilityButtons() {
            const buttons = document.querySelectorAll('.utility-button');
            
            // Initialize styles for all buttons
            buttons.forEach(button => {
                updateUtilityButtonStyle(button);
            });
        }
        
        let utilityEventsSetup = false;
        function setupUtilityButtonEvents() {
            if (utilityEventsSetup) return;
            
            // Use event delegation on utilities container
            const utilitiesContainer = document.getElementById('utilities-container');
            if (utilitiesContainer) {
                utilitiesContainer.addEventListener('click', function(e) {
                    const button = e.target.closest('.utility-button');
                    if (button) {
                        const checkbox = button.querySelector('input[type="checkbox"]');
                        if (checkbox) {
                            // Let the default label behavior happen (checkbox will toggle)
                            // Then update style after a short delay
                            setTimeout(function() {
                                updateUtilityButtonStyle(button);
                            }, 10);
                        }
                    }
                });
                utilityEventsSetup = true;
            }
        }
        
        // Use event delegation for checkbox changes (backup)
        document.addEventListener('change', function(e) {
            if (e.target && e.target.matches('input[type="checkbox"][name="utilities[]"]')) {
                const button = e.target.closest('.utility-button');
                if (button) {
                    updateUtilityButtonStyle(button);
                }
            }
        });
        
        // Initialize after all scripts are loaded
        window.addEventListener('load', function() {
            setTimeout(function() {
                initializeUtilityButtons();
                setupUtilityButtonEvents();
            }, 200);
        });
        
        // Also initialize on DOMContentLoaded as backup
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                initializeUtilityButtons();
                setupUtilityButtonEvents();
            }, 300);
        });
        
        // Also initialize if DOM is already loaded
        if (document.readyState !== 'loading') {
            setTimeout(function() {
                initializeUtilityButtons();
                setupUtilityButtonEvents();
            }, 300);
        }
    </script>

    <script>
        // Seller Conditions Management
        let sellerConditionCounter = 0;
        const MAX_CONDITIONS = 5;
        
        // Template texts for each condition type
        const conditionTemplates = {
            'possession': 'Possession shall be on or before [date].',
            'rpr_compliance': 'Seller to provide RPR with municipal compliance by [date]; failing which Buyer may extend or terminate with full deposit refund.',
            'title_clear': 'Seller to discharge all non-permitted encumbrances on or before closing.',
            'tenancy': 'Seller to deliver vacant possession on Possession Date.',
            'inclusions': 'All fixtures and attached goods included as per Schedule A. Unattached goods as listed.',
            'lawyer_review': 'Subject to Seller\'s lawyer review within [n] business days of acceptance.',
            'seller_financing': 'Seller may consider vendor take-back financing subject to terms acceptable to Seller.',
            'other': ''
        };
        
        // Prohibited content patterns
        const prohibitedPatterns = [
            /@/g,  // Email addresses
            /https?:\/\//gi,  // URLs
            /www\./gi,  // URLs
            /\d{3}[-.\s]?\d{3}[-.\s]?\d{4}/g,  // Phone numbers
        ];
        
        function addSellerCondition() {
            const container = document.getElementById('seller-conditions-list');
            const existingConditions = container.querySelectorAll('.seller-condition-card');
            
            if (existingConditions.length >= MAX_CONDITIONS) {
                document.getElementById('seller-conditions-max-warning').style.display = 'block';
                return;
            }
            
            document.getElementById('seller-conditions-max-warning').style.display = 'none';
            
            sellerConditionCounter++;
            const conditionId = 'condition_' + sellerConditionCounter;
            const conditionNumber = existingConditions.length + 1;
            
            const template = document.getElementById('seller-condition-template').innerHTML;
            const html = template
                .replace(/\{\{CONDITION_ID\}\}/g, conditionId)
                .replace(/\{\{CONDITION_NUMBER\}\}/g, conditionNumber)
                .replace(/\{\{TYPE_POSSESSION\}\}/g, '')
                .replace(/\{\{TYPE_RPR\}\}/g, '')
                .replace(/\{\{TYPE_TITLE\}\}/g, '')
                .replace(/\{\{TYPE_TENANCY\}\}/g, '')
                .replace(/\{\{TYPE_INCLUSIONS\}\}/g, '')
                .replace(/\{\{TYPE_LAWYER\}\}/g, '')
                .replace(/\{\{TYPE_FINANCING\}\}/g, '')
                .replace(/\{\{TYPE_OTHER\}\}/g, '')
                .replace(/\{\{TEXT\}\}/g, '')
                .replace(/\{\{DEADLINE\}\}/g, '');
            
            const div = document.createElement('div');
            div.innerHTML = html;
            container.appendChild(div.firstElementChild);
            
            // Add event listeners to new card
            const newCard = container.lastElementChild;
            const textInput = newCard.querySelector('.condition-text-input');
            if (textInput) {
                textInput.addEventListener('input', function() {
                    updateSellerConditionsJSON();
                    updateConditionCharCount(this);
                });
            }
            
            const deadlineInput = newCard.querySelector('.condition-deadline-input');
            if (deadlineInput) {
                deadlineInput.addEventListener('change', function() {
                    updateSellerConditionsJSON();
                    validateConditionDeadline(this);
                });
            }
            
            const typeSelect = newCard.querySelector('.condition-type-select');
            if (typeSelect) {
                typeSelect.addEventListener('change', function() {
                    handleConditionTypeChange(this);
                });
            }
            
            // Update condition numbers
            updateConditionNumbers();
            updateSellerConditionsJSON();
        }
        
        function removeSellerCondition(button) {
            const card = button.closest('.seller-condition-card');
            card.remove();
            updateConditionNumbers();
            updateSellerConditionsJSON();
            document.getElementById('seller-conditions-max-warning').style.display = 'none';
        }
        
        function updateConditionNumbers() {
            const container = document.getElementById('seller-conditions-list');
            const cards = container.querySelectorAll('.seller-condition-card');
            cards.forEach((card, index) => {
                const header = card.querySelector('h4');
                if (header) {
                    header.textContent = 'Condition #' + (index + 1);
                }
            });
        }
        
        function handleConditionTypeChange(select) {
            const type = select.value;
            const card = select.closest('.seller-condition-card');
            const textInput = card.querySelector('.condition-text-input');
            
            if (type && conditionTemplates[type]) {
                const template = conditionTemplates[type];
                // Only auto-fill if textarea is empty
                if (!textInput.value.trim()) {
                    textInput.value = template;
                    updateConditionCharCount(textInput);
                }
            }
            
            updateSellerConditionsJSON();
        }
        
        function updateConditionCharCount(textarea) {
            const card = textarea.closest('.seller-condition-card');
            const charCount = card.querySelector('.condition-char-count');
            if (charCount) {
                charCount.textContent = textarea.value.length;
            }
            
            // Check for prohibited content
            const warning = card.querySelector('.condition-text-warning');
            if (warning) {
                const hasProhibited = prohibitedPatterns.some(pattern => pattern.test(textarea.value));
                warning.style.display = hasProhibited ? 'block' : 'none';
            }
        }
        
        function validateConditionDeadline(input) {
            const deadline = new Date(input.value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            if (deadline < today) {
                alert('Deadline must be today or later.');
                input.value = '';
            }
        }
        
        function updateSellerConditionsJSON() {
            const container = document.getElementById('seller-conditions-list');
            const cards = container.querySelectorAll('.seller-condition-card');
            const conditions = [];
            
            cards.forEach(card => {
                const typeSelect = card.querySelector('.condition-type-select');
                const type = typeSelect ? (typeSelect.value || null) : null;
                const text = card.querySelector('.condition-text-input').value.trim();
                const deadline = card.querySelector('.condition-deadline-input').value || null;
                
                if (text) {  // Only add if text is provided
                    conditions.push({
                        type: type || null,  // Ensure null instead of empty string
                        text: text,
                        deadline: deadline || null
                    });
                }
            });
            
            document.getElementById('seller_conditions_json').value = JSON.stringify(conditions);
        }
        
        // Initialize seller conditions on page load
        function initializeSellerConditions() {
            const jsonInput = document.getElementById('seller_conditions_json');
            if (!jsonInput || !jsonInput.value) return;
            
            try {
                const conditions = JSON.parse(jsonInput.value);
                if (Array.isArray(conditions) && conditions.length > 0) {
                    conditions.forEach((condition, index) => {
                        sellerConditionCounter++;
                        const conditionId = 'condition_' + sellerConditionCounter;
                        
                        const template = document.getElementById('seller-condition-template').innerHTML;
                        // Handle type: null, undefined, empty string, or 'null' string should all result in empty string
                        let typeSelected = '';
                        if (condition.type && condition.type !== 'null' && condition.type !== 'undefined') {
                            typeSelected = condition.type;
                        }
                        const html = template
                            .replace(/\{\{CONDITION_ID\}\}/g, conditionId)
                            .replace(/\{\{CONDITION_NUMBER\}\}/g, index + 1)
                            .replace(/\{\{TYPE_POSSESSION\}\}/g, typeSelected === 'possession' ? 'selected' : '')
                            .replace(/\{\{TYPE_RPR\}\}/g, typeSelected === 'rpr_compliance' ? 'selected' : '')
                            .replace(/\{\{TYPE_TITLE\}\}/g, typeSelected === 'title_clear' ? 'selected' : '')
                            .replace(/\{\{TYPE_TENANCY\}\}/g, typeSelected === 'tenancy' ? 'selected' : '')
                            .replace(/\{\{TYPE_INCLUSIONS\}\}/g, typeSelected === 'inclusions' ? 'selected' : '')
                            .replace(/\{\{TYPE_LAWYER\}\}/g, typeSelected === 'lawyer_review' ? 'selected' : '')
                            .replace(/\{\{TYPE_FINANCING\}\}/g, typeSelected === 'seller_financing' ? 'selected' : '')
                            .replace(/\{\{TYPE_OTHER\}\}/g, typeSelected === 'other' ? 'selected' : '')
                            .replace(/\{\{TEXT\}\}/g, (condition.text || '').replace(/"/g, '&quot;').replace(/'/g, '&#39;'))
                            .replace(/\{\{DEADLINE\}\}/g, condition.deadline || '');
                        
                        const div = document.createElement('div');
                        div.innerHTML = html;
                        const container = document.getElementById('seller-conditions-list');
                        container.appendChild(div.firstElementChild);
                        
                        // Add event listeners to loaded card
                        const loadedCard = container.lastElementChild;
                        const textInput = loadedCard.querySelector('.condition-text-input');
                        if (textInput) {
                            textInput.addEventListener('input', function() {
                                updateSellerConditionsJSON();
                                updateConditionCharCount(this);
                            });
                            updateConditionCharCount(textInput);
                        }
                        
                        const deadlineInput = loadedCard.querySelector('.condition-deadline-input');
                        if (deadlineInput) {
                            deadlineInput.addEventListener('change', function() {
                                updateSellerConditionsJSON();
                                validateConditionDeadline(this);
                            });
                        }
                        
                        const typeSelect = loadedCard.querySelector('.condition-type-select');
                        if (typeSelect) {
                            // Set the value explicitly to ensure it's selected
                            if (typeSelected) {
                                typeSelect.value = typeSelected;
                            }
                            typeSelect.addEventListener('change', function() {
                                handleConditionTypeChange(this);
                            });
                        }
                    });
                }
            } catch (e) {
                console.error('Error loading seller conditions:', e);
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                initializeSellerConditions();
            }, 100);
        });
        
        if (document.readyState !== 'loading') {
            setTimeout(function() {
                initializeSellerConditions();
            }, 100);
        }
    </script>
</body>
</html>
