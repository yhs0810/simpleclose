<?php
/**
 * Generate PDF using Dompdf library
 * Creates an actual PDF file from HTML content
 */

// Load composer autoloader for Dompdf
require_once __DIR__ . '/../../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function generateGoodsPDF($pdo, $post_id, $user_id, $goods_type, $goods_data) {
    // Create upload directory
    $upload_dir = __DIR__ . '/../file_upload/goods_pdfs/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate filename
    $filename_base = $goods_type === 'included' ? 'included_unattached_goods' : 'excluded_attached_goods';
    $filename = $filename_base . '_' . $post_id . '_' . time() . '.pdf';
    $file_path = $upload_dir . $filename;
    $relative_path = 'seller_panel/listing/file_upload/goods_pdfs/' . $filename;

    // Generate HTML content
    $title = $goods_type === 'included' ? 'Included Unattached Goods' : 'Excluded Attached Goods';

    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            line-height: 1.6;
            color: #000;
            margin: 0;
            padding: 20px;
        }
        h1 {
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .item-section {
            margin-bottom: 25px;
            page-break-inside: avoid;
        }
        .item-number {
            font-weight: bold;
            font-size: 12pt;
            margin-bottom: 8px;
        }
        .item-name {
            font-weight: bold;
            font-size: 13pt;
            margin-bottom: 12px;
        }
        .item-details {
            margin-left: 20px;
            margin-bottom: 10px;
        }
        .detail-row {
            margin-bottom: 6px;
        }
        .detail-label {
            font-weight: bold;
            display: inline-block;
            width: 180px;
        }
        .detail-value {
            display: inline-block;
        }
        .detail-value.na {
            font-style: italic;
            color: #666;
        }
        .separator {
            border-top: 1px solid #ccc;
            margin: 15px 0;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #000;
            font-size: 9pt;
            text-align: center;
            color: #666;
        }
    </style>
</head>
<body>
    <h1>' . htmlspecialchars($title) . '</h1>';

    foreach ($goods_data as $index => $item) {
        $item_number = is_numeric($index) ? (int)$index + 1 : 1;
        $item_name = is_string($item) ? $item : ($item['name'] ?? $item['item_name'] ?? 'Item ' . $item_number);
        $brand = is_array($item) ? ($item['brand'] ?? $item['brand_model'] ?? '') : '';
        $location = is_array($item) ? ($item['location'] ?? $item['quantity_location'] ?? '') : '';
        $condition = is_array($item) ? ($item['condition'] ?? '') : '';
        $power_type = is_array($item) ? ($item['power_type'] ?? '') : '';
        $ownership = is_array($item) ? ($item['ownership'] ?? '') : '';
        $notes = is_array($item) ? ($item['notes'] ?? '') : '';
        
        $html .= '
    <div class="item-section">
        <div class="item-number">' . $item_number . '.</div>
        <div class="item-name">' . htmlspecialchars($item_name) . '</div>
        <div class="item-details">
            <div class="detail-row">
                <span class="detail-label">Brand / Model:</span>
                <span class="detail-value' . (empty($brand) ? ' na' : '') . '">' . (empty($brand) ? 'NA' : htmlspecialchars($brand)) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Quantity / Location:</span>
                <span class="detail-value' . (empty($location) ? ' na' : '') . '">' . (empty($location) ? 'NA' : htmlspecialchars($location)) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Condition:</span>
                <span class="detail-value' . (empty($condition) ? ' na' : '') . '">' . (empty($condition) ? 'NA' : htmlspecialchars($condition)) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Power / Connection:</span>
                <span class="detail-value' . (empty($power_type) ? ' na' : '') . '">' . (empty($power_type) ? 'NA' : htmlspecialchars($power_type)) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Ownership:</span>
                <span class="detail-value' . (empty($ownership) ? ' na' : '') . '">' . (empty($ownership) ? 'NA' : htmlspecialchars($ownership)) . '</span>
            </div>';
        
        if (!empty($notes)) {
            $html .= '
            <div class="detail-row">
                <span class="detail-label">Notes / Conditions:</span>
                <span class="detail-value">' . htmlspecialchars($notes) . '</span>
            </div>';
        }
        
        $html .= '
        </div>';
        
        if ($index < count($goods_data) - 1) {
            $html .= '<div class="separator"></div>';
        }
        
        $html .= '
    </div>';
    }

    $html .= '
    <div class="footer">
        Generated: ' . date('Y-m-d H:i:s') . '<br>
        Listing ID: #' . $post_id . '
    </div>
</body>
</html>';

    try {
        // Generate PDF using Dompdf
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', true);
        $options->set('defaultFont', 'Times-Roman');
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Letter', 'portrait');
        $dompdf->render();
        
        // Save to file
        file_put_contents($file_path, $dompdf->output());
        
        // Also save as PDF reference in legal_papers table
        $document_type = $goods_type === 'included' ? 'goods_summary_included' : 'goods_summary_excluded';
        
        // Delete existing PDF if exists
        $stmt = $pdo->prepare("SELECT id, file_path FROM legal_papers 
                               WHERE post_id = ? AND document_type = ?");
        $stmt->execute([$post_id, $document_type]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($existing as $old) {
            $old_file = __DIR__ . '/../' . $old['file_path'];
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
            $stmt_delete = $pdo->prepare("DELETE FROM legal_papers WHERE id = ?");
            $stmt_delete->execute([$old['id']]);
        }
        
        // Insert new record
        $stmt = $pdo->prepare("INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            $filename_base . '.pdf',
            filesize($file_path),
            'uploaded'
        ]);
        
        return true;
    } catch (Exception $e) {
        error_log("PDF generation error: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate Tenancy Summary PDF
 */
function generateTenancyPDF($pdo, $post_id, $user_id, $tenancy_data) {
    // Create upload directory
    $upload_dir = __DIR__ . '/../file_upload/goods_pdfs/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate filename
    $filename = 'tenancy_summary_' . $post_id . '_' . time() . '.pdf';
    $file_path = $upload_dir . $filename;
    $relative_path = 'seller_panel/listing/file_upload/goods_pdfs/' . $filename;

    // Generate HTML content
    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            line-height: 1.6;
            color: #000;
            margin: 0;
            padding: 20px;
        }
        h1 {
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        h2 {
            font-size: 14pt;
            font-weight: bold;
            margin-top: 25px;
            margin-bottom: 15px;
            border-bottom: 1px solid #333;
            padding-bottom: 8px;
        }
        .section {
            margin-bottom: 25px;
            page-break-inside: avoid;
        }
        .detail-row {
            margin-bottom: 8px;
        }
        .detail-label {
            font-weight: bold;
            display: inline-block;
            width: 200px;
        }
        .detail-value {
            display: inline-block;
        }
        .detail-value.na {
            font-style: italic;
            color: #666;
        }
        .separator {
            border-top: 1px solid #ccc;
            margin: 20px 0;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #000;
            font-size: 9pt;
            text-align: center;
            color: #666;
        }
        .notes-block {
            margin-left: 20px;
            margin-top: 10px;
            padding: 10px;
            background: #f9f9f9;
            border-left: 3px solid #333;
        }
    </style>
</head>
<body>
    <h1>Tenancy Information Summary</h1>';

    // Property Status
    $html .= '
    <div class="section">
        <h2>Property Status</h2>
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span class="detail-value">Tenant-occupied</span>
        </div>';
    
    $handover_type = $tenancy_data['handover'] ?? 'N/A';
    $handover_display = ucfirst(str_replace('_', ' ', $handover_type));
    $html .= '
        <div class="detail-row">
            <span class="detail-label">Handover:</span>
            <span class="detail-value">' . htmlspecialchars($handover_display) . '</span>
        </div>
    </div>';

    // Lease Information
    if (isset($tenancy_data['lease'])) {
        $lease = $tenancy_data['lease'];
        
        $html .= '
    <div class="section">
        <h2>Lease Information</h2>';
        
        if (!empty($lease['type'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Lease Type:</span>
            <span class="detail-value">' . htmlspecialchars(ucfirst($lease['type']) . '-term') . '</span>
        </div>';
        }
        
        if (!empty($lease['tenant_count'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Number of Tenants:</span>
            <span class="detail-value">' . htmlspecialchars($lease['tenant_count']) . '</span>
        </div>';
        }
        
        if (!empty($lease['rent_amount'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Monthly Rent:</span>
            <span class="detail-value">CA$' . number_format($lease['rent_amount'], 2) . '</span>
        </div>';
        }
        
        if (!empty($lease['frequency'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Payment Frequency:</span>
            <span class="detail-value">' . htmlspecialchars($lease['frequency']) . '</span>
        </div>';
        }
        
        if (!empty($lease['deposit'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Security Deposit:</span>
            <span class="detail-value">CA$' . number_format($lease['deposit'], 2) . '</span>
        </div>';
        }
        
        if (!empty($lease['deposit_held_by'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Deposit Held By:</span>
            <span class="detail-value">' . htmlspecialchars($lease['deposit_held_by']) . '</span>
        </div>';
        }
        
        if (!empty($lease['start'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Lease Start:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($lease['start'])) . '</span>
        </div>';
        }
        
        if (!empty($lease['end'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Lease End:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($lease['end'])) . '</span>
        </div>';
        } else {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Lease Term:</span>
            <span class="detail-value">Month-to-month</span>
        </div>';
        }
        
        if (!empty($lease['includes']) && is_array($lease['includes'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Utilities Included:</span>
            <span class="detail-value">' . htmlspecialchars(implode(', ', $lease['includes'])) . '</span>
        </div>';
        }
        
        // Parking
        $parking = is_array($lease['parking'] ?? null) ? ($lease['parking']['stall'] ?? '') : ($lease['parking'] ?? '');
        if (!empty($parking)) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Parking:</span>
            <span class="detail-value">' . htmlspecialchars($parking) . '</span>
        </div>';
        }
        
        // Storage
        $storage = is_array($lease['storage'] ?? null) ? ($lease['storage']['locker'] ?? '') : ($lease['storage'] ?? '');
        if (!empty($storage)) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Storage:</span>
            <span class="detail-value">' . htmlspecialchars($storage) . '</span>
        </div>';
        }
        
        if (!empty($lease['pets'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Pets Policy:</span>
            <span class="detail-value">' . htmlspecialchars($lease['pets']) . '</span>
        </div>';
        }
        
        if (!empty($lease['smoking'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Smoking Policy:</span>
            <span class="detail-value">' . htmlspecialchars($lease['smoking']) . '</span>
        </div>';
        }
        
        $html .= '
    </div>';
    }
    
    // Vacant on Closing - Notice Information
    if ($handover_type === 'vacant_on_closing' && isset($tenancy_data['vacant_notice'])) {
        $notice = $tenancy_data['vacant_notice'];
        
        $html .= '
    <div class="section">
        <h2>Notice to Terminate Tenancy</h2>
        <div class="detail-row">
            <span class="detail-label">Notice Served:</span>
            <span class="detail-value">' . (($notice['served'] ?? false) ? 'Yes' : 'No') . '</span>
        </div>';
        
        if ($notice['served'] ?? false) {
            if (!empty($notice['served_on'])) {
                $html .= '
        <div class="detail-row">
            <span class="detail-label">Served On:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($notice['served_on'])) . '</span>
        </div>';
            }
        }
        
        $html .= '
    </div>';
    }
    
    // Outstanding Issues / Disputes
    if (!empty($tenancy_data['disputes'])) {
        $html .= '
    <div class="section">
        <h2>Outstanding Issues / Disputes</h2>
        <div class="notes-block">' . nl2br(htmlspecialchars($tenancy_data['disputes'])) . '</div>
    </div>';
    }

    $html .= '
    <div class="footer">
        Generated: ' . date('Y-m-d H:i:s') . '<br>
        Listing ID: #' . $post_id . '
    </div>
</body>
</html>';

    try {
        // Generate PDF using Dompdf
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', true);
        $options->set('defaultFont', 'Times-Roman');
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Letter', 'portrait');
        $dompdf->render();
        
        // Save to file
        file_put_contents($file_path, $dompdf->output());
        
        // Also save as PDF reference in legal_papers table
        $document_type = 'tenancy_summary';
        
        // Delete existing PDF if exists
        $stmt = $pdo->prepare("SELECT id, file_path FROM legal_papers 
                               WHERE post_id = ? AND document_type = ?");
        $stmt->execute([$post_id, $document_type]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($existing as $old) {
            $old_file = __DIR__ . '/../../../' . $old['file_path'];
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
            $stmt_delete = $pdo->prepare("DELETE FROM legal_papers WHERE id = ?");
            $stmt_delete->execute([$old['id']]);
        }
        
        // Insert new record
        $stmt = $pdo->prepare("INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            'tenancy_summary.pdf',
            filesize($file_path),
            'uploaded'
        ]);
        
        return true;
    } catch (Exception $e) {
        error_log("Tenancy PDF generation error: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate Energy Equipment Summary PDF
 */
function generateEnergyEquipmentPDF($pdo, $post_id, $user_id, $equipment_data) {
    // Check if this is condo energy equipment data (different structure)
    if (isset($equipment_data['applicable'])) {
        // This is condo energy equipment - skip PDF generation for now
        // Condo energy equipment has a different structure and may not need PDF
        return;
    }
    
    // Ensure equipment_data is an array
    if (!is_array($equipment_data)) {
        return;
    }
    
    // If it's an associative array with non-numeric keys, convert to numeric array
    $is_numeric_array = false;
    if (!empty($equipment_data)) {
        $keys = array_keys($equipment_data);
        $is_numeric_array = array_keys($keys) === $keys; // Check if keys are 0, 1, 2, ...
    }
    
    // If not a numeric array, try to extract equipment items
    if (!$is_numeric_array) {
        // Check if it has equipment_types (condo structure)
        if (isset($equipment_data['equipment_types'])) {
            // This is condo energy equipment - skip PDF generation
            return;
        }
        // Otherwise, try to use array_values to get numeric indices
        $equipment_data = array_values($equipment_data);
    }
    
    // Create upload directory
    $upload_dir = __DIR__ . '/../file_upload/goods_pdfs/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate filename
    $filename = 'energy_equipment_summary_' . $post_id . '_' . time() . '.pdf';
    $file_path = $upload_dir . $filename;
    $relative_path = 'seller_panel/listing/file_upload/goods_pdfs/' . $filename;

    // Equipment type labels
    $equipment_types = [
        'solar' => 'Solar PV',
        'heat_pump' => 'Heat Pump',
        'battery' => 'Battery Storage',
        'ev_charger' => 'EV Charger',
        'other' => 'Other Equipment'
    ];
    
    // Ownership type labels
    $ownership_types = [
        'owned' => 'Fully Owned (Free & Clear)',
        'personal_loan' => 'Personal Loan (Non-transferable)',
        'property_tax_program' => 'Property Tax/Utility Program (Transferable)',
        'lease_service' => 'Lease/Service Contract (PPA/Rental)',
        'paid_off' => 'Recently Paid Off (Discharged)'
    ];

    // Generate HTML content
    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            line-height: 1.6;
            color: #000;
            margin: 0;
            padding: 20px;
        }
        h1 {
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        h2 {
            font-size: 13pt;
            font-weight: bold;
            margin-top: 25px;
            margin-bottom: 15px;
            border-bottom: 1px solid #000;
            padding-bottom: 5px;
        }
        .section {
            margin-bottom: 25px;
            page-break-inside: avoid;
        }
        .equipment-header {
            font-weight: bold;
            font-size: 13pt;
            margin-bottom: 12px;
            background: #f0f0f0;
            padding: 8px;
        }
        .detail-row {
            margin-bottom: 6px;
            margin-left: 20px;
        }
        .detail-label {
            font-weight: bold;
            display: inline-block;
            width: 200px;
        }
        .detail-value {
            display: inline-block;
        }
        .detail-value.na {
            font-style: italic;
            color: #666;
        }
        .notes-block {
            margin: 10px 20px;
            padding: 10px;
            background: #f9f9f9;
            border-left: 3px solid #666;
        }
        .separator {
            border-top: 1px solid #ccc;
            margin: 20px 0;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #000;
            font-size: 9pt;
            text-align: center;
            color: #666;
        }
    </style>
</head>
<body>
    <h1>Energy & Equipment Summary</h1>';

    $equipment_counter = 0;
    foreach ($equipment_data as $index => $equipment) {
        $equipment_counter++;
        $type = $equipment['type'] ?? '';
        $type_label = '';
        if ($type === 'other' && !empty($equipment['other_type'])) {
            $type_label = htmlspecialchars($equipment['other_type']);
        } elseif (isset($equipment_types[$type])) {
            $type_label = $equipment_types[$type];
        } else {
            $type_label = 'Equipment ' . $equipment_counter;
        }
        
        $html .= '
    <div class="section">
        <div class="equipment-header">Equipment #' . $equipment_counter . ': ' . $type_label . '</div>';
        
        // Basic Information
        if (!empty($equipment['installed_year'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Installed Year:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['installed_year']) . '</span>
        </div>';
        }
        
        if (!empty($equipment['installer'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Installer/Contractor:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['installer']) . '</span>
        </div>';
        }
        
        if (!empty($equipment['model_capacity'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Model/Capacity:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['model_capacity']) . '</span>
        </div>';
        }
        
        if (!empty($equipment['warranty_expiry'])) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Warranty Expiry:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($equipment['warranty_expiry'])) . '</span>
        </div>';
        }
        
        // Heat Pump specific
        if ($type === 'heat_pump') {
            if (!empty($equipment['existing_equipment'])) {
                $html .= '
        <div class="detail-row">
            <span class="detail-label">Existing Equipment:</span>
            <span class="detail-value">' . ($equipment['existing_equipment'] === 'kept' ? 'Kept' : 'Removed') . '</span>
        </div>';
            }
            
            if (!empty($equipment['backup_heat'])) {
                $html .= '
        <div class="detail-row">
            <span class="detail-label">Backup Heat Source:</span>
            <span class="detail-value">' . ucfirst($equipment['backup_heat']) . '</span>
        </div>';
            }
            
            if (isset($equipment['panel_upgrade']) && $equipment['panel_upgrade']) {
                $panel_text = 'Yes';
                if (!empty($equipment['panel_amps'])) {
                    $panel_text .= ' (' . htmlspecialchars($equipment['panel_amps']) . ' Amps)';
                }
                $html .= '
        <div class="detail-row">
            <span class="detail-label">Electrical Panel Upgraded:</span>
            <span class="detail-value">' . $panel_text . '</span>
        </div>';
            }
        }
        
        // Monitoring
        if (isset($equipment['monitoring']) && $equipment['monitoring']) {
            $monitoring_text = 'Yes';
            if (!empty($equipment['monitoring_guide_url'])) {
                $monitoring_text .= ' (Transfer guide available)';
            }
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Remote Monitoring:</span>
            <span class="detail-value">' . $monitoring_text . '</span>
        </div>';
        }
        
        // Ownership Information
        if (!empty($equipment['ownership'])) {
            $html .= '
        <h2>Ownership Status</h2>
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span class="detail-value">' . ($ownership_types[$equipment['ownership']] ?? htmlspecialchars($equipment['ownership'])) . '</span>
        </div>';
            
            // Personal Loan details
            if ($equipment['ownership'] === 'personal_loan') {
                if (!empty($equipment['loan_lender'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Lender:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['loan_lender']) . '</span>
        </div>';
                }
                if (!empty($equipment['loan_account'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Account/Contract Number:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['loan_account']) . '</span>
        </div>';
                }
                if (!empty($equipment['loan_balance'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Estimated Balance:</span>
            <span class="detail-value">CA$' . number_format($equipment['loan_balance'], 2) . '</span>
        </div>';
                }
            }
            
            // Property Tax Program details
            elseif ($equipment['ownership'] === 'property_tax_program') {
                if (!empty($equipment['program_name'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Program Name:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['program_name']) . '</span>
        </div>';
                }
                if (!empty($equipment['program_entity'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Organization/Municipality:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['program_entity']) . '</span>
        </div>';
                }
                if (!empty($equipment['program_annual_amount'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Annual Amount:</span>
            <span class="detail-value">CA$' . number_format($equipment['program_annual_amount'], 2) . '</span>
        </div>';
                }
                if (!empty($equipment['program_years_remaining'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Years Remaining:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['program_years_remaining']) . '</span>
        </div>';
                }
            }
            
            // Lease/Service Contract details
            elseif ($equipment['ownership'] === 'lease_service') {
                if (!empty($equipment['lease_provider'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Provider/Company:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['lease_provider']) . '</span>
        </div>';
                }
                if (!empty($equipment['lease_monthly_payment'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Monthly Payment:</span>
            <span class="detail-value">CA$' . number_format($equipment['lease_monthly_payment'], 2) . '</span>
        </div>';
                }
                if (!empty($equipment['lease_expiry'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Contract Expiry:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($equipment['lease_expiry'])) . '</span>
        </div>';
                }
                if (!empty($equipment['lease_transfer_requirements'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Transfer Requirements:</span>
            <span class="detail-value">' . htmlspecialchars($equipment['lease_transfer_requirements']) . '</span>
        </div>';
                }
            }
        }
        
        // Notes
        if (!empty($equipment['notes'])) {
            $html .= '
        <h2>Additional Notes</h2>
        <div class="notes-block">' . nl2br(htmlspecialchars($equipment['notes'])) . '</div>';
        }
        
        $html .= '
    </div>';
        
        // Add separator between equipment (except for last one)
        if ($index < count($equipment_data) - 1) {
            $html .= '
    <div class="separator"></div>';
        }
    }

    $html .= '
    <div class="footer">
        Generated: ' . date('Y-m-d H:i:s') . '<br>
        Listing ID: #' . $post_id . '
    </div>
</body>
</html>';

    try {
        // Generate PDF using Dompdf
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', true);
        $options->set('defaultFont', 'Times-Roman');
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Letter', 'portrait');
        $dompdf->render();
        
        // Save to file
        file_put_contents($file_path, $dompdf->output());
        
        // Also save as PDF reference in legal_papers table
        $document_type = 'energy_equipment_summary';
        
        // Delete existing PDF if exists
        $stmt = $pdo->prepare("SELECT id, file_path FROM legal_papers 
                               WHERE post_id = ? AND document_type = ?");
        $stmt->execute([$post_id, $document_type]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($existing as $old) {
            $old_file = __DIR__ . '/../../../' . $old['file_path'];
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
            $stmt_delete = $pdo->prepare("DELETE FROM legal_papers WHERE id = ?");
            $stmt_delete->execute([$old['id']]);
        }
        
        // Insert new record
        $stmt = $pdo->prepare("INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            'energy_equipment_summary.pdf',
            filesize($file_path),
            'uploaded'
        ]);
        
        return true;
    } catch (Exception $e) {
        error_log("Energy Equipment PDF generation error: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate Material Latent Defect Disclosure PDF
 */
function generateMaterialDefectPDF($pdo, $post_id, $user_id, $defect_data) {
    // Create upload directory
    $upload_dir = __DIR__ . '/../file_upload/goods_pdfs/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate filename
    $filename = 'material_defect_summary_' . $post_id . '_' . time() . '.pdf';
    $file_path = $upload_dir . $filename;
    $relative_path = 'seller_panel/listing/file_upload/goods_pdfs/' . $filename;

    // Category labels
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
    
    // Status labels
    $status_labels = [
        'unresolved' => 'Unresolved',
        'monitoring' => 'Under Monitoring',
        'resolved' => 'Resolved'
    ];

    $has_issues = isset($defect_data['has_issues']) && $defect_data['has_issues'];
    $categories = $defect_data['categories'] ?? [];

    // Generate HTML content
    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            line-height: 1.6;
            color: #000;
            margin: 0;
            padding: 20px;
        }
        h1 {
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        h2 {
            font-size: 13pt;
            font-weight: bold;
            margin-top: 25px;
            margin-bottom: 15px;
            background: #f0f0f0;
            padding: 8px;
        }
        .section {
            margin-bottom: 25px;
            page-break-inside: avoid;
        }
        .issue-header {
            font-weight: bold;
            font-size: 12pt;
            margin-bottom: 12px;
            padding: 6px;
            background: #e0e0e0;
        }
        .detail-row {
            margin-bottom: 6px;
            margin-left: 20px;
        }
        .detail-label {
            font-weight: bold;
            display: inline-block;
            width: 180px;
        }
        .detail-value {
            display: inline-block;
        }
        .detail-value.na {
            font-style: italic;
            color: #666;
        }
        .status-badge {
            padding: 3px 8px;
            border: 1px solid #000;
            font-weight: bold;
            font-size: 9pt;
        }
        .status-unresolved {
            background: #fee;
        }
        .status-monitoring {
            background: #ffc;
        }
        .status-resolved {
            background: #efe;
        }
        .notes-block {
            margin: 10px 20px;
            padding: 10px;
            background: #f9f9f9;
            border-left: 3px solid #666;
        }
        .no-issues-block {
            text-align: center;
            padding: 40px;
            background: #f0f9f0;
            border: 2px solid #0a0;
            margin: 20px 0;
        }
        .no-issues-check {
            font-size: 36pt;
            color: #0a0;
            margin-bottom: 15px;
        }
        .separator {
            border-top: 1px solid #ccc;
            margin: 20px 0;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #000;
            font-size: 9pt;
            text-align: center;
            color: #666;
        }
        .disclaimer {
            margin: 30px 0;
            padding: 15px;
            background: #f9f9f9;
            border: 1px solid #666;
            font-size: 10pt;
        }
    </style>
</head>
<body>
    <h1>Material Latent Defect Disclosure</h1>';

    if (!$has_issues) {
        $html .= '
    <div class="no-issues-block">
        <div class="no-issues-check">✓</div>
        <div style="font-size: 14pt; font-weight: bold; margin-bottom: 10px;">No Known Material Defects</div>
        <div style="font-size: 11pt;">The seller has disclosed no known material latent defects at this time.</div>
    </div>';
    } else {
        $issue_count = 0;
        
        foreach ($categories as $category_key => $issues) {
            if (empty($issues) || !is_array($issues)) continue;
            
            $html .= '
    <h2>' . ($category_labels[$category_key] ?? ucfirst(str_replace('_', ' ', $category_key))) . '</h2>';
            
            foreach ($issues as $issue_index => $issue) {
                $issue_count++;
                
                $issue_type = $issue['type'] ?? '';
                if ($issue_type === 'custom' && !empty($issue['custom'])) {
                    $issue_type = $issue['custom'];
                }
                
                $html .= '
    <div class="section">
        <div class="issue-header">Issue #' . $issue_count . ': ' . htmlspecialchars($issue_type) . '</div>';
                
                if (!empty($issue['location'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Location:</span>
            <span class="detail-value">' . htmlspecialchars($issue['location']) . '</span>
        </div>';
                }
                
                if (!empty($issue['status'])) {
                    $status_class = 'status-' . $issue['status'];
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Current Status:</span>
            <span class="status-badge ' . $status_class . '">' . ($status_labels[$issue['status']] ?? ucfirst($issue['status'])) . '</span>
        </div>';
                }
                
                if (!empty($issue['discovered_date'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Discovery Date:</span>
            <span class="detail-value">' . date('M j, Y', strtotime($issue['discovered_date'])) . '</span>
        </div>';
                }
                
                if (!empty($issue['remedy_history'])) {
                    $html .= '
        <div class="detail-row" style="margin-bottom: 10px;">
            <span class="detail-label">Remedy History:</span>
        </div>
        <div class="notes-block">' . nl2br(htmlspecialchars($issue['remedy_history'])) . '</div>';
                }
                
                if (!empty($issue['buyer_note'])) {
                    $html .= '
        <div class="detail-row" style="margin-bottom: 10px;">
            <span class="detail-label">Additional Notes:</span>
        </div>
        <div class="notes-block">' . nl2br(htmlspecialchars($issue['buyer_note'])) . '</div>';
                }
                
                if (!empty($issue['files']) && is_array($issue['files'])) {
                    $html .= '
        <div class="detail-row">
            <span class="detail-label">Attachments:</span>
            <span class="detail-value">' . count($issue['files']) . ' file(s) attached</span>
        </div>';
                }
                
                $html .= '
    </div>';
            }
        }
    }

    $html .= '
    <div class="disclaimer">
        <strong>IMPORTANT DISCLOSURE NOTICE:</strong><br>
        This document represents the seller\'s disclosure of known material latent defects as of the date of generation. 
        Buyers are advised to conduct their own inspections and due diligence. This disclosure does not constitute a warranty 
        or guarantee of the property\'s condition. The seller disclaims any liability for defects that were unknown at the 
        time of disclosure.
    </div>
    
    <div class="footer">
        Generated: ' . date('Y-m-d H:i:s') . '<br>
        Listing ID: #' . $post_id . '<br>
        <strong>This is a legally binding disclosure document. RECA Mandatory.</strong>
    </div>
</body>
</html>';

    try {
        // Generate PDF using Dompdf
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', true);
        $options->set('defaultFont', 'Times-Roman');
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Letter', 'portrait');
        $dompdf->render();
        
        // Save to file
        file_put_contents($file_path, $dompdf->output());
        
        // Also save as PDF reference in legal_papers table
        $document_type = 'material_defect_summary';
        
        // Delete existing PDF if exists
        $stmt = $pdo->prepare("SELECT id, file_path FROM legal_papers 
                               WHERE post_id = ? AND document_type = ?");
        $stmt->execute([$post_id, $document_type]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($existing as $old) {
            $old_file = __DIR__ . '/../../../' . $old['file_path'];
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
            $stmt_delete = $pdo->prepare("DELETE FROM legal_papers WHERE id = ?");
            $stmt_delete->execute([$old['id']]);
        }
        
        // Insert new record
        $stmt = $pdo->prepare("INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            'material_defect_disclosure.pdf',
            filesize($file_path),
            'uploaded'
        ]);
        
        return true;
    } catch (Exception $e) {
        error_log("Material Defect PDF generation error: " . $e->getMessage());
        return false;
    }
}
?>
