<?php
/**
 * ListLeap - Property Listing Step 2
 * Photos & Description
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/seller_panel/listing/step2.php'));
    exit;
}

// Check if draft exists
// Check URL parameter first, then session
$draft_id = isset($_GET['draft_id']) ? (int)$_GET['draft_id'] : ($_SESSION['draft_post_id'] ?? null);

// If draft_id from URL, update session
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
    
    if (!$draft) {
        header('Location: /seller_panel/listing/step1.php');
        exit;
    }
    
    // Debug: Log condo_data for townhouse (remove after debugging)
    if (($draft['property_type'] ?? '') === 'townhouse_rowhouse') {
        error_log("Step2 Debug - Townhouse property type detected");
        if (!empty($draft['condo_data'])) {
            error_log("Step2 Debug - Townhouse condo_data exists: " . substr($draft['condo_data'], 0, 200));
        } else {
            error_log("Step2 Debug - Townhouse condo_data is empty");
        }
        if (!empty($draft['ownership_type'])) {
            error_log("Step2 Debug - Townhouse ownership_type column: " . $draft['ownership_type']);
        }
    }
    
    // Get existing images
    $stmt = $pdo->prepare("SELECT * FROM post_images WHERE post_id = ? ORDER BY image_order ASC");
    $stmt->execute([$draft_id]);
    $existing_images = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Determine property type and ownership type for conditional fields
    $property_type = $draft['property_type'] ?? '';
    $is_fee_simple = false;
    $is_bare_land = false;
    
    // Check if it's fee simple or bare land
    if (strpos(strtolower($property_type), 'bare_land') !== false || strpos(strtolower($property_type), 'bare land') !== false) {
        $is_bare_land = true;
        $is_fee_simple = true; // Bare land is fee simple
    } else {
        // Check ownership type from various sources
        $ownership_type = $draft['ownership_type'] ?? '';
        if ($ownership_type === 'fee_simple') {
            $is_fee_simple = true;
        }
        
        // Check manufactured home data
        if (!empty($draft['manufactured_home_data'])) {
            $mh_data = json_decode($draft['manufactured_home_data'], true);
            if (is_array($mh_data) && ($mh_data['ownership_type'] ?? '') === 'fee_simple') {
                $is_fee_simple = true;
            }
        }
        
        // Check modular container data
        if (!empty($draft['modular_container_data'])) {
            $mc_data = json_decode($draft['modular_container_data'], true);
            if (is_array($mc_data) && ($mc_data['ownership_type'] ?? '') === 'fee_simple') {
                $is_fee_simple = true;
            }
        }
    }
    
    // Parse renovations data if exists
    $renovations_data = [];
    if (!empty($draft['renovations_data'])) {
        $decoded = json_decode($draft['renovations_data'], true);
        if (is_array($decoded)) {
            $renovations_data = $decoded;
        }
    }
    
    // Parse energy equipment data if exists
    $energy_equipment = [];
    $energy_equipment_applicable = 'yes'; // Default to 'yes'
    if (!empty($draft['energy_equipment'])) {
        $decoded = json_decode($draft['energy_equipment'], true);
        if (is_array($decoded)) {
            // Check if it's the new format (object with applicable and equipment) or old format (array of equipment)
            if (isset($decoded['applicable'])) {
                // New format with applicable field
                $energy_equipment_applicable = $decoded['applicable'] ?? 'yes';
                $energy_equipment = isset($decoded['equipment']) && is_array($decoded['equipment']) ? $decoded['equipment'] : [];
            } else {
                // Old format - array of equipment items
                $energy_equipment = $decoded;
                $energy_equipment_applicable = !empty($decoded) ? 'yes' : 'no';
            }
        }
    }
    
    // Check if it's a condo/apartment
    $is_condo_apartment = ($property_type === 'condo_apartment');
    
    // Check if it's a townhouse with condo ownership (conventional_condo or bare_land_condo)
    $is_townhouse_condo = false;
    $townhouse_ownership_type = '';
    if ($property_type === 'townhouse_rowhouse') {
        // First, check condo_data for townhouse ownership type
        if (!empty($draft['condo_data'])) {
            $condo_data_raw = $draft['condo_data'];
            $condo_data_decoded = null;
            
            // Try to decode JSON
            if (is_string($condo_data_raw)) {
                $condo_data_decoded = json_decode($condo_data_raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("Step2 Debug - JSON decode error: " . json_last_error_msg());
                    error_log("Step2 Debug - Raw condo_data: " . substr($condo_data_raw, 0, 500));
                }
            } else if (is_array($condo_data_raw)) {
                $condo_data_decoded = $condo_data_raw;
            }
            
            if (is_array($condo_data_decoded) && !empty($condo_data_decoded)) {
                $townhouse_ownership_type = $condo_data_decoded['ownership_type'] ?? '';
                error_log("Step2 Debug - Parsed ownership_type from condo_data: '" . $townhouse_ownership_type . "'");
                error_log("Step2 Debug - All condo_data keys: " . implode(', ', array_keys($condo_data_decoded)));
                
                // Check for both conventional_condo and bare_land_condo
                if ($townhouse_ownership_type === 'conventional_condo' || $townhouse_ownership_type === 'bare_land_condo') {
                    $is_townhouse_condo = true;
                    error_log("Step2 Debug - is_townhouse_condo set to TRUE (ownership_type: " . $townhouse_ownership_type . ")");
                } else {
                    error_log("Step2 Debug - ownership_type '" . $townhouse_ownership_type . "' does not match conventional_condo or bare_land_condo");
                }
            } else {
                error_log("Step2 Debug - condo_data_decoded is not array or empty. Type: " . gettype($condo_data_decoded));
            }
        } else {
            error_log("Step2 Debug - condo_data is empty or not set");
        }
        
        // Also check ownership_type column directly (backup method)
        if (!$is_townhouse_condo && !empty($draft['ownership_type'])) {
            $direct_ownership = $draft['ownership_type'];
            error_log("Step2 Debug - Checking ownership_type column directly: " . $direct_ownership);
            if ($direct_ownership === 'conventional_condo' || $direct_ownership === 'bare_land_condo') {
                $is_townhouse_condo = true;
                $townhouse_ownership_type = $direct_ownership;
                error_log("Step2 Debug - is_townhouse_condo set to TRUE from ownership_type column");
            }
        }
        
        // Final debug log
        error_log("Step2 Debug - Final is_townhouse_condo: " . ($is_townhouse_condo ? 'TRUE' : 'FALSE'));
        error_log("Step2 Debug - Final townhouse_ownership_type: " . $townhouse_ownership_type);
    }
    
    // Parse condo energy equipment data if exists
    $condo_energy_equipment = [
        'applicable' => 'yes',
        'equipment_types' => [],
        'warranty_expiry' => '',
        'notes_buyers' => ''
    ];
    if ($is_condo_apartment || $is_townhouse_condo) {
        // Check both condo_energy_equipment column and energy_equipment column (for backward compatibility)
        $condo_energy_json = $draft['condo_energy_equipment'] ?? $draft['energy_equipment'] ?? '';
        if (!empty($condo_energy_json)) {
            $decoded = json_decode($condo_energy_json, true);
            if (is_array($decoded)) {
                $condo_energy_equipment = array_merge($condo_energy_equipment, $decoded);
                // Ensure equipment_types is an array
                if (!isset($condo_energy_equipment['equipment_types']) || !is_array($condo_energy_equipment['equipment_types'])) {
                    $condo_energy_equipment['equipment_types'] = [];
                }
            }
        }
    }
    
} catch (Exception $e) {
    error_log("Step2 error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Step 2: Photos & Description - ListLeap</title>
    <link rel="stylesheet" href="css/steps.css">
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
            <div class="progress-fill" style="width: 40%;"></div>
        </div>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <!-- Step Info -->
                <div class="step-info">
                    <p class="step-label">Step 2</p>
                    <h1 class="step-title">Make your property stand out</h1>
                    <p class="step-description">
                        In this step, add some amenities for your property and upload 5 or more photos.
                        Then write a title and description.
                    </p>
                </div>

                <!-- Form -->
                <form id="step2Form" class="step-form">
                    <!-- Highlights/Amenities -->
                    <div class="form-section">
                        <label class="form-label">Property Features (Select up to 10)</label>
                        <div class="checkbox-list" id="highlightsList">
                            <?php
                            $highlights = [
                                'new_roof' => 'New Roof',
                                'finished_basement' => 'Finished Basement',
                                'energy_efficient' => 'Energy Efficient',
                                'renovated_kitchen' => 'Renovated Kitchen',
                                'hardwood_floors' => 'Hardwood Floors',
                                'fireplace' => 'Fireplace',
                                'pool' => 'Pool',
                                'large_yard' => 'Large Yard',
                                'walk_in_closet' => 'Walk-in Closet',
                                'smart_home' => 'Smart Home'
                            ];
                            
                            $draft_highlights = json_decode($draft['highlights'] ?? '[]', true);
                            
                            foreach ($highlights as $key => $label) {
                                $checked = in_array($key, $draft_highlights) ? 'checked' : '';
                                echo "<label class='checkbox-label'>";
                                echo "<input type='checkbox' name='highlights[]' value='$key' $checked>";
                                echo "<span>$label</span>";
                                echo "</label>";
                            }
                            ?>
                        </div>
                        <p class="form-help" id="highlightsCount">Selected: 0/10</p>
                    </div>

                    <!-- Renovations / Upgrades -->
                    <div class="form-section">
                        <label class="form-label">Renovations / Upgrades</label>
                        <p class="form-help" style="margin-bottom: 16px;">Select completed renovations and provide details</p>
                        
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                        <!-- Kitchen Remodel -->
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="kitchen_remodel" id="renovation_kitchen" <?= !empty($renovations_data['kitchen_remodel']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Kitchen Remodel</span>
                            </label>
                            <div class="renovation-details" id="kitchen_details" style="display: <?= !empty($renovations_data['kitchen_remodel']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 12px; margin-bottom: 12px;">
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Year *</label>
                                        <input type="number" name="kitchen_year" class="form-input" placeholder="e.g., 2023" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['kitchen_year'] ?? '') ?>" <?= !empty($renovations_data['kitchen_remodel']) ? 'required' : '' ?>>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Major Changes (Counters/Cabinets/Appliances)</label>
                                        <input type="text" name="kitchen_changes" class="form-input" placeholder="e.g., New quartz counters, custom cabinets, stainless appliances" value="<?= htmlspecialchars($renovations_data['kitchen_changes'] ?? '') ?>">
                                    </div>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="kitchen_notes" class="form-textarea" rows="3" placeholder="e.g., All appliances are under warranty until 2026. Custom cabinets were professionally installed by ABC Kitchen Design." <?= !empty($renovations_data['kitchen_remodel']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['kitchen_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Bathroom Remodel -->
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="bathroom_remodel" id="renovation_bathroom" <?= !empty($renovations_data['bathroom_remodel']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Bathroom Remodel</span>
                            </label>
                            <div class="renovation-details" id="bathroom_details" style="display: <?= !empty($renovations_data['bathroom_remodel']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="max-width: 200px; margin-bottom: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Year *</label>
                                    <input type="number" name="bathroom_year" class="form-input" placeholder="e.g., 2022" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['bathroom_year'] ?? '') ?>" <?= !empty($renovations_data['bathroom_remodel']) ? 'required' : '' ?>>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="bathroom_notes" class="form-textarea" rows="3" placeholder="e.g., New tiles, fixtures, and vanity. Water-efficient fixtures installed. All work completed by licensed plumber." <?= !empty($renovations_data['bathroom_remodel']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['bathroom_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Flooring Upgrade -->
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="flooring_upgrade" id="renovation_flooring" <?= !empty($renovations_data['flooring_upgrade']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Flooring Upgrade</span>
                            </label>
                            <div class="renovation-details" id="flooring_details" style="display: <?= !empty($renovations_data['flooring_upgrade']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 12px; margin-bottom: 12px;">
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Year *</label>
                                        <input type="number" name="flooring_year" class="form-input" placeholder="e.g., 2021" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['flooring_year'] ?? '') ?>" <?= !empty($renovations_data['flooring_upgrade']) ? 'required' : '' ?>>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Material</label>
                                        <input type="text" name="flooring_material" class="form-input" placeholder="e.g., Hardwood, Luxury Vinyl, Tile" value="<?= htmlspecialchars($renovations_data['flooring_material'] ?? '') ?>">
                                    </div>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="flooring_notes" class="form-textarea" rows="3" placeholder="e.g., Engineered hardwood throughout main floor. Waterproof luxury vinyl in basement. Professional installation with 10-year warranty." <?= !empty($renovations_data['flooring_upgrade']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['flooring_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Windows/Doors -->
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="windows_doors" id="renovation_windows" <?= !empty($renovations_data['windows_doors']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Windows/Doors</span>
                            </label>
                            <div class="renovation-details" id="windows_details" style="display: <?= !empty($renovations_data['windows_doors']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Replacement Year *</label>
                                        <input type="number" name="windows_year" class="form-input" placeholder="e.g., 2020" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['windows_year'] ?? '') ?>" <?= !empty($renovations_data['windows_doors']) ? 'required' : '' ?>>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size: 14px;">Glass Spec (Double/Triple Pane)</label>
                                        <select name="windows_glass" class="form-input">
                                            <option value="">Select...</option>
                                            <option value="double" <?= ($renovations_data['windows_glass'] ?? '') === 'double' ? 'selected' : '' ?>>Double Pane</option>
                                            <option value="triple" <?= ($renovations_data['windows_glass'] ?? '') === 'triple' ? 'selected' : '' ?>>Triple Pane</option>
                                        </select>
                                    </div>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="windows_notes" class="form-textarea" rows="3" placeholder="e.g., All windows replaced with energy-efficient models. Includes warranty. Front door also replaced with security door." <?= !empty($renovations_data['windows_doors']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['windows_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Roof (Hidden for Condo/Apartment) -->
                        <?php if (!$is_condo_apartment): ?>
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="roof" id="renovation_roof" <?= !empty($renovations_data['roof']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Roof</span>
                            </label>
                            <div class="renovation-details" id="roof_details" style="display: <?= !empty($renovations_data['roof']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="max-width: 200px; margin-bottom: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Replacement Year *</label>
                                    <input type="number" name="roof_year" class="form-input" placeholder="e.g., 2019" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['roof_year'] ?? '') ?>" <?= !empty($renovations_data['roof']) ? 'required' : '' ?>>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="roof_notes" class="form-textarea" rows="3" placeholder="e.g., Complete roof replacement with 30-year shingles. Includes new gutters and downspouts. Transferable warranty available." <?= !empty($renovations_data['roof']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['roof_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Exterior Siding (Hidden for Condo/Apartment) -->
                        <?php if (!$is_condo_apartment): ?>
                        <div class="renovation-item">
                            <label class="checkbox-label" style="display: flex; align-items: center;">
                                <input type="checkbox" name="renovations[]" value="exterior_siding" id="renovation_siding" <?= !empty($renovations_data['exterior_siding']) ? 'checked' : '' ?>>
                                <span style="font-weight: 600; margin-left: 8px;">Exterior Siding</span>
                            </label>
                            <div class="renovation-details" id="siding_details" style="display: <?= !empty($renovations_data['exterior_siding']) ? 'block' : 'none' ?>; margin-top: 12px; padding-left: 28px;">
                                <div style="max-width: 200px; margin-bottom: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Repair/Replacement Year *</label>
                                    <input type="number" name="siding_year" class="form-input" placeholder="e.g., 2021" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($renovations_data['siding_year'] ?? '') ?>" <?= !empty($renovations_data['exterior_siding']) ? 'required' : '' ?>>
                                </div>
                                <div style="margin-top: 12px;">
                                    <label class="form-label" style="font-size: 14px;">Notes for Buyers *</label>
                                    <textarea name="siding_notes" class="form-textarea" rows="3" placeholder="e.g., Complete siding replacement with low-maintenance vinyl. Includes new trim and soffits. Professional installation with warranty." <?= !empty($renovations_data['exterior_siding']) ? 'required' : '' ?>><?= htmlspecialchars($renovations_data['siding_notes'] ?? '') ?></textarea>
                                    <small style="font-size: 12px; color: #6b7280; margin-top: 4px; display: block;">Share any additional information that would be helpful for buyers to know about this renovation.</small>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        </div>
                    </div>

                    <!-- Energy & Equipment -->
                    <?php 
                    // Debug output (remove after fixing)
                    if ($property_type === 'townhouse_rowhouse') {
                        echo "<!-- DEBUG: property_type = townhouse_rowhouse -->";
                        echo "<!-- DEBUG: is_townhouse_condo = " . ($is_townhouse_condo ? 'true' : 'false') . " -->";
                        echo "<!-- DEBUG: townhouse_ownership_type = " . htmlspecialchars($townhouse_ownership_type) . " -->";
                        echo "<!-- DEBUG: condo_data exists = " . (!empty($draft['condo_data']) ? 'yes' : 'no') . " -->";
                        if (!empty($draft['condo_data'])) {
                            $test_decode = json_decode($draft['condo_data'], true);
                            echo "<!-- DEBUG: condo_data decode success = " . (is_array($test_decode) ? 'yes' : 'no') . " -->";
                            if (is_array($test_decode)) {
                                echo "<!-- DEBUG: ownership_type in condo_data = " . htmlspecialchars($test_decode['ownership_type'] ?? 'NOT FOUND') . " -->";
                            }
                        }
                    }
                    ?>
                    <?php if ($is_condo_apartment || $is_townhouse_condo): ?>
                    <!-- Condo/Apartment or Townhouse Condo Energy & Equipment (Unit-Owned) -->
                    <div class="form-section" id="condo-energy-section">
                        <label class="form-label">Energy & Equipment (Unit-Owned)</label>
                        
                        <!-- Toggle: This applies to my unit / Not applicable -->
                        <div style="margin-bottom: 20px;">
                            <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                                <label class="radio-label">
                                    <input type="radio" name="condo_energy_applicable" value="yes" id="condo_energy_yes" <?= (!empty($condo_energy_equipment) && ($condo_energy_equipment['applicable'] ?? 'yes') === 'yes') ? 'checked' : '' ?>>
                                    <span>This applies to my unit</span>
                                </label>
                                <label class="radio-label">
                                    <input type="radio" name="condo_energy_applicable" value="no" id="condo_energy_no" <?= (empty($condo_energy_equipment) || ($condo_energy_equipment['applicable'] ?? 'yes') === 'no') ? 'checked' : '' ?>>
                                    <span>Not applicable</span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Equipment Details (shown when "This applies to my unit" is selected) -->
                        <div id="condo-energy-details" style="display: <?= (!empty($condo_energy_equipment) && ($condo_energy_equipment['applicable'] ?? 'yes') === 'yes') ? 'block' : 'none' ?>;">
                            <!-- Equipment Type (Multi-select) -->
                            <div style="margin-bottom: 20px;">
                                <label class="form-label" style="margin-bottom: 12px;">Equipment Type</label>
                                <div class="checkbox-list">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="condo_equipment[]" value="ev_charger" id="condo_equip_ev_charger" <?= in_array('ev_charger', $condo_energy_equipment['equipment_types'] ?? []) ? 'checked' : '' ?>>
                                        <span>EV Charger at Parking Stall</span>
                                    </label>
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="condo_equipment[]" value="ev_ready_wiring" id="condo_equip_ev_ready" <?= in_array('ev_ready_wiring', $condo_energy_equipment['equipment_types'] ?? []) ? 'checked' : '' ?>>
                                        <span>EV-Ready wiring only</span>
                                    </label>
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="condo_equipment[]" value="heat_pump" id="condo_equip_heat_pump" <?= in_array('heat_pump', $condo_energy_equipment['equipment_types'] ?? []) ? 'checked' : '' ?>>
                                        <span>Heat Pump / Mini-Split</span>
                                    </label>
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="condo_equipment[]" value="hrv_other" id="condo_equip_hrv" <?= in_array('hrv_other', $condo_energy_equipment['equipment_types'] ?? []) ? 'checked' : '' ?>>
                                        <span>HRV / Other in-suite equipment</span>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- EV Charger Details -->
                            <div id="condo-ev-charger-details" style="display: <?= in_array('ev_charger', $condo_energy_equipment['equipment_types'] ?? []) ? 'block' : 'none' ?>; margin-bottom: 20px; padding: 16px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb;">
                                <h4 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600;">EV Charger Details</h4>
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                    <div>
                                        <label class="form-label">Stall Type *</label>
                                        <select name="condo_ev_stall_type" class="form-input condo-ev-required">
                                            <option value="">Select...</option>
                                            <option value="titled" <?= ($condo_energy_equipment['ev_stall_type'] ?? '') === 'titled' ? 'selected' : '' ?>>Titled</option>
                                            <option value="assigned" <?= ($condo_energy_equipment['ev_stall_type'] ?? '') === 'assigned' ? 'selected' : '' ?>>Assigned</option>
                                            <option value="leased" <?= ($condo_energy_equipment['ev_stall_type'] ?? '') === 'leased' ? 'selected' : '' ?>>Leased</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label">Stall ID / Level (Optional)</label>
                                        <input type="text" name="condo_ev_stall_id" class="form-input" placeholder="e.g., P-123, Level B2" value="<?= htmlspecialchars($condo_energy_equipment['ev_stall_id'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                    <div>
                                        <label class="form-label">Ownership *</label>
                                        <select name="condo_ev_ownership" class="form-input condo-ev-required">
                                            <option value="">Select...</option>
                                            <option value="unit" <?= ($condo_energy_equipment['ev_ownership'] ?? '') === 'unit' ? 'selected' : '' ?>>Unit</option>
                                            <option value="condo_corp" <?= ($condo_energy_equipment['ev_ownership'] ?? '') === 'condo_corp' ? 'selected' : '' ?>>Condo Corp</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label">Metering *</label>
                                        <select name="condo_ev_metering" class="form-input condo-ev-required">
                                            <option value="">Select...</option>
                                            <option value="unit_meter" <?= ($condo_energy_equipment['ev_metering'] ?? '') === 'unit_meter' ? 'selected' : '' ?>>Unit meter</option>
                                            <option value="common_meter" <?= ($condo_energy_equipment['ev_metering'] ?? '') === 'common_meter' ? 'selected' : '' ?>>Common meter</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div style="margin-bottom: 16px;">
                                    <label class="form-label">Permit/Approval</label>
                                    <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                                        <label class="radio-label">
                                            <input type="radio" name="condo_ev_permit" value="yes" id="condo_ev_permit_yes" <?= ($condo_energy_equipment['ev_permit'] ?? '') === 'yes' ? 'checked' : '' ?>>
                                            <span>Yes</span>
                                        </label>
                                        <label class="radio-label">
                                            <input type="radio" name="condo_ev_permit" value="no" id="condo_ev_permit_no" <?= ($condo_energy_equipment['ev_permit'] ?? '') === 'no' ? 'checked' : '' ?>>
                                            <span>No</span>
                                        </label>
                                    </div>
                                </div>
                                
                                <div id="condo-ev-permit-upload" style="display: <?= ($condo_energy_equipment['ev_permit'] ?? '') === 'yes' ? 'block' : 'none' ?>; margin-top: 12px;">
                                    <label class="form-label">Upload Approval/Permit PDF (Optional for listing, Required before closing)</label>
                                    <input type="file" name="condo_ev_permit_file" accept=".pdf" class="form-input">
                                    <?php if (!empty($condo_energy_equipment['ev_permit_file'])): ?>
                                        <p class="form-help" style="margin-top: 8px; color: #059669;">
                                            Current file: <?= htmlspecialchars($condo_energy_equipment['ev_permit_file']) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Heat Pump / Mini-Split Details -->
                            <div id="condo-heat-pump-details" style="display: <?= in_array('heat_pump', $condo_energy_equipment['equipment_types'] ?? []) ? 'block' : 'none' ?>; margin-bottom: 20px; padding: 16px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb;">
                                <h4 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600;">Heat Pump / Mini-Split Details</h4>
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                                    <div>
                                        <label class="form-label">Installed Year *</label>
                                        <input type="number" name="condo_hp_installed_year" class="form-input condo-hp-required" placeholder="e.g., 2023" min="1900" max="<?= date('Y') ?>" value="<?= htmlspecialchars($condo_energy_equipment['hp_installed_year'] ?? '') ?>">
                                    </div>
                                    <div>
                                        <label class="form-label">Bylaw Compliance (Outdoor unit location allowed)</label>
                                        <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                                            <label class="radio-label">
                                                <input type="radio" name="condo_hp_bylaw" value="yes" id="condo_hp_bylaw_yes" <?= ($condo_energy_equipment['hp_bylaw'] ?? '') === 'yes' ? 'checked' : '' ?>>
                                                <span>Yes</span>
                                            </label>
                                            <label class="radio-label">
                                                <input type="radio" name="condo_hp_bylaw" value="no" id="condo_hp_bylaw_no" <?= ($condo_energy_equipment['hp_bylaw'] ?? '') === 'no' ? 'checked' : '' ?>>
                                                <span>No</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div style="margin-bottom: 16px;">
                                    <label class="form-label">Capacity / Model (Optional)</label>
                                    <input type="text" name="condo_hp_capacity" class="form-input" placeholder="e.g., 24k BTU" value="<?= htmlspecialchars($condo_energy_equipment['hp_capacity'] ?? '') ?>">
                                </div>
                                
                                <div style="margin-bottom: 16px;">
                                    <label class="form-label">Permit/Approval</label>
                                    <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                                        <label class="radio-label">
                                            <input type="radio" name="condo_hp_permit" value="yes" id="condo_hp_permit_yes" <?= ($condo_energy_equipment['hp_permit'] ?? '') === 'yes' ? 'checked' : '' ?>>
                                            <span>Yes</span>
                                        </label>
                                        <label class="radio-label">
                                            <input type="radio" name="condo_hp_permit" value="no" id="condo_hp_permit_no" <?= ($condo_energy_equipment['hp_permit'] ?? '') === 'no' ? 'checked' : '' ?>>
                                            <span>No</span>
                                        </label>
                                    </div>
                                </div>
                                
                                <div id="condo-hp-permit-upload" style="display: <?= ($condo_energy_equipment['hp_permit'] ?? '') === 'yes' ? 'block' : 'none' ?>; margin-top: 12px;">
                                    <label class="form-label">Upload Approval/Receipt PDF (Optional for listing, Required before closing)</label>
                                    <input type="file" name="condo_hp_permit_file" accept=".pdf" class="form-input">
                                    <?php if (!empty($condo_energy_equipment['hp_permit_file'])): ?>
                                        <p class="form-help" style="margin-top: 8px; color: #059669;">
                                            Current file: <?= htmlspecialchars($condo_energy_equipment['hp_permit_file']) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Common Fields -->
                            <div style="margin-bottom: 20px; padding: 16px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb;">
                                <h4 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600;">Additional Information</h4>
                                
                                <div style="margin-bottom: 16px;">
                                    <label class="form-label">Warranty Expiry (Optional)</label>
                                    <input type="date" name="condo_warranty_expiry" class="form-input" value="<?= htmlspecialchars($condo_energy_equipment['warranty_expiry'] ?? '') ?>">
                                </div>
                                
                                <div>
                                    <label class="form-label">Notes to Buyers (Optional)</label>
                                    <textarea name="condo_notes_buyers" class="form-textarea" rows="3" placeholder="Any additional notes about the energy equipment for potential buyers"><?= htmlspecialchars($condo_energy_equipment['notes_buyers'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <input type="hidden" id="condo_energy_equipment_json" name="condo_energy_equipment_json" value="<?= htmlspecialchars(json_encode($condo_energy_equipment)) ?>">
                    </div>
                    <?php else: ?>
                    <!-- Regular Energy & Equipment (Non-Condo) -->
                    <div class="form-section">
                        <label class="form-label">Energy & Equipment</label>
                        <p class="form-help" style="margin-bottom: 16px;">Add solar panels, heat pumps, batteries, EV chargers, and other energy equipment</p>
                        
                        <!-- Toggle: This applies to my unit / Not applicable -->
                        <div style="margin-bottom: 20px;">
                            <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                                <label class="radio-label">
                                    <input type="radio" name="energy_applicable" value="yes" id="energy_yes" <?= ($energy_equipment_applicable === 'yes') ? 'checked' : '' ?>>
                                    <span>This applies to my unit</span>
                                </label>
                                <label class="radio-label">
                                    <input type="radio" name="energy_applicable" value="no" id="energy_no" <?= ($energy_equipment_applicable === 'no') ? 'checked' : '' ?>>
                                    <span>Not applicable</span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Equipment Details (shown when "This applies to my unit" is selected) -->
                        <div id="energy-equipment-details" style="display: <?= ($energy_equipment_applicable === 'yes') ? 'block' : 'none' ?>;">
                            <!-- Preview Badges -->
                            <div id="energy-equipment-badges" style="margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 8px; min-height: 40px;">
                                <!-- Badges will be dynamically added here -->
                            </div>
                            
                            <!-- Equipment List Container -->
                            <div id="energy-equipment-list" style="margin-bottom: 20px;">
                                <!-- Equipment items will be dynamically added here -->
                            </div>
                            
                            <!-- Add Equipment Button -->
                            <button type="button" id="add-energy-equipment-btn" class="btn-secondary" style="margin-bottom: 20px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                Add Equipment
                            </button>
                        </div>
                        
                        <input type="hidden" id="energy_equipment_json" name="energy_equipment_json" value="<?= htmlspecialchars(json_encode(['applicable' => $energy_equipment_applicable, 'equipment' => $energy_equipment])) ?>">
                    </div>
                    <?php endif; ?>

                    <!-- Photos Upload -->
                    <div class="form-section">
                        <label class="form-label" for="fileInput">Add Property Photos (Minimum 5 required)</label>
                        <div class="upload-area" id="uploadArea" onclick="document.getElementById('fileInput').click();" style="cursor: pointer;">
                            <div class="upload-icon">
                                <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M32 8L8 28h12v20h24V28h12L32 8z" fill="currentColor"/>
                                </svg>
                            </div>
                            <p class="upload-text">Add Photos</p>
                            <p class="upload-hint">or drag & drop</p>
                        </div>
                        <input 
                            type="file" 
                            id="fileInput" 
                            name="photos[]" 
                            accept="image/*" 
                            multiple 
                            style="display: none;"
                            aria-label="Upload property photos"
                            title="Choose photos to upload">
                        
                        <!-- Image Preview Grid -->
                        <div class="image-preview-grid" id="imagePreviewGrid">
                            <?php foreach ($existing_images as $img): ?>
                                <div class="image-preview-item" data-image-id="<?= $img['image_id'] ?>">
                                    <img src="/<?= htmlspecialchars($img['image_path']) ?>" alt="Property photo">
                                    <button type="button" class="remove-image-btn" data-image-id="<?= $img['image_id'] ?>">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <p class="form-help" id="photoCount">Uploaded photos: <?= count($existing_images) ?>/5</p>
                    </div>

                    <!-- Property Title -->
                    <div class="form-section">
                        <label class="form-label">Property Title</label>
                        <input 
                            type="text" 
                            name="title" 
                            class="form-input"
                            placeholder="e.g., Beautiful 3-Bedroom House with Backyard in Downtown"
                            maxlength="100"
                            value="<?= htmlspecialchars($draft['title'] ?? '') ?>"
                            required
                        >
                        <p class="form-help" id="titleCount">0/100 characters</p>
                    </div>

                    <!-- Description -->
                    <div class="form-section">
                        <label class="form-label">Property description (within 500 characters)</label>
                        <textarea 
                            name="description" 
                            class="form-textarea"
                            placeholder="Describe what makes your property special. Include location advantages, recent renovations, special features, etc."
                            maxlength="500"
                            required
                        ><?= htmlspecialchars($draft['description'] ?? '') ?></textarea>
                        <p class="form-help" id="descriptionCount">0/500</p>
                    </div>

                    <!-- Hidden field for post_id -->
                    <input type="hidden" name="post_id" value="<?= $draft_id ?>">
                </form>
            </div>
        </main>

        <!-- Footer Navigation -->
        <footer class="footer-nav">
            <button type="button" class="btn-secondary" onclick="window.location.href='/seller_panel/listing/step1.php'">
                Back
            </button>
            <button type="submit" form="step2Form" class="btn-primary" id="nextBtn">
                Next
            </button>
        </footer>
    </div>

    <script src="js/step2.js"></script>
    
    <!-- Energy Equipment Form Template -->
    <script type="text/template" id="energy-equipment-template">
        <div class="energy-equipment-card" data-equipment-id="{{EQUIPMENT_ID}}" style="margin-bottom: 20px; padding: 20px; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h4 style="margin: 0; font-size: 16px; font-weight: 600; color: #1f2937;">Equipment Details</h4>
                <button type="button" class="btn-remove-energy-equipment" data-equipment-id="{{EQUIPMENT_ID}}" style="color: #dc2626; padding: 4px 8px; border: none; background: none; cursor: pointer;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label">Equipment Type *</label>
                    <select class="equipment-type-select form-input" required>
                        <option value="">Select type...</option>
                        <option value="solar_pv" {{TYPE_SOLAR}}>Solar PV</option>
                        <option value="battery" {{TYPE_BATTERY}}>Battery</option>
                        <option value="heat_pump" {{TYPE_HEAT_PUMP}}>Heat Pump</option>
                        <option value="ev_charger" {{TYPE_EV_CHARGER}}>EV Charger</option>
                        <option value="boiler" {{TYPE_BOILER}}>Boiler</option>
                        <option value="ac" {{TYPE_AC}}>AC</option>
                        <option value="water_heater" {{TYPE_WATER_HEATER}}>Water Heater</option>
                        <option value="other" {{TYPE_OTHER}}>Other</option>
                    </select>
                    <input 
                        type="text" 
                        class="equipment-other-type-input form-input" 
                        placeholder="Specify other equipment type *"
                        value="{{OTHER_TYPE}}"
                        style="margin-top: 8px; display: none;"
                    >
                </div>
                <div class="form-group">
                    <label class="form-label">Installation Year *</label>
                    <input 
                        type="number" 
                        class="equipment-installed-year form-input" 
                        placeholder="e.g., 2023"
                        value="{{INSTALLED_YEAR}}"
                        min="1900"
                        max="<?= date('Y') + 1 ?>"
                        required
                    >
                </div>
            </div>
            
            <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label">Capacity/Model *</label>
                    <input 
                        type="text" 
                        class="equipment-model-capacity form-input" 
                        placeholder="e.g., 8.0 kW, 24k BTU, 10 kWh"
                        value="{{MODEL_CAPACITY}}"
                        required
                    >
                </div>
                <div class="form-group">
                    <label class="form-label">Installer (Optional)</label>
                    <input 
                        type="text" 
                        class="equipment-installer form-input" 
                        placeholder="Installation company name"
                        value="{{INSTALLER}}"
                    >
                </div>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label">Ownership Type *</label>
                <div class="radio-group" style="gap: 12px; margin-top: 8px;">
                    <label class="radio-label">
                        <input type="radio" name="ownership_{{EQUIPMENT_ID}}" value="owned" {{OWNERSHIP_OWNED}} required>
                        <span>Owned</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="ownership_{{EQUIPMENT_ID}}" value="financed" {{OWNERSHIP_FINANCED}}>
                        <span>Financed</span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="ownership_{{EQUIPMENT_ID}}" value="lease_ppa" {{OWNERSHIP_LEASE}}>
                        <span>Lease/PPA</span>
                    </label>
                </div>
            </div>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label class="checkbox-label">
                    <input type="checkbox" class="monitoring-transfer-checkbox" {{MONITORING_CHECKED}}>
                    <span>Monitoring account transfer needed</span>
                </label>
            </div>
            
            <div class="form-group">
                <label class="form-label">Memo (Optional)</label>
                <textarea 
                    class="equipment-memo form-input" 
                    rows="2"
                    placeholder="Additional notes about this equipment"
                >{{MEMO}}</textarea>
            </div>
        </div>
    </script>
</body>
</html>



