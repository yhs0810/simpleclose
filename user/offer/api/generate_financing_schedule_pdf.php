<?php
/**
 * Generate Financing Schedule PDF
 * Creates PDF for Financing Schedule attachment
 */

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/../../../config/env_loader.php';
require_once __DIR__ . '/../../../config/db_connection.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function generateFinancingSchedulePDF($pdo, $offer_id, $post_id, $buyer_id, $financing_data) {
    // Create upload directory
    $upload_dir = __DIR__ . '/../../seller_panel/listing/file_upload/financing_schedules/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate filename
    $filename = 'financing_schedule_' . $offer_id . '_' . time() . '.pdf';
    $file_path = $upload_dir . $filename;
    $relative_path = 'seller_panel/listing/file_upload/financing_schedules/' . $filename;

    // Get offer and property information
    $stmt = $pdo->prepare("SELECT o.*, p.title as post_title, p.address FROM offers o 
                           LEFT JOIN post p ON o.post_id = p.post_id 
                           WHERE o.offer_id = ?");
    $stmt->execute([$offer_id]);
    $offer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        error_log("Offer not found: " . $offer_id);
        return false;
    }

    // Get buyer information
    $stmt = $pdo->prepare("SELECT user_name, email, phone FROM user WHERE user_id = ?");
    $stmt->execute([$buyer_id]);
    $buyer = $stmt->fetch(PDO::FETCH_ASSOC);

    // Format financing type
    $financing_type_map = [
        'seller_financing' => 'Seller Financing',
        'mortgage_assumption' => 'Mortgage Assumption',
        'other_value' => 'Other Value'
    ];
    $type_arr = explode(',', $financing_data['type'] ?? '');
    $financing_type_display = '';
    foreach ($type_arr as $type) {
        $type = trim($type);
        if (isset($financing_type_map[$type])) {
            $financing_type_display .= $financing_type_map[$type] . ' ';
        }
    }
    if (!empty($financing_data['type_other_desc'])) {
        $financing_type_display .= ' (Description: ' . htmlspecialchars($financing_data['type_other_desc']) . ')';
    }
    if (empty($financing_type_display)) {
        $financing_type_display = 'N/A';
    }

    // Format values
    $principal = isset($financing_data['principal']) && $financing_data['principal'] > 0 
        ? '$' . number_format($financing_data['principal'], 2) 
        : 'N/A';
    $amount = isset($financing_data['amount']) && $financing_data['amount'] > 0 
        ? '$' . number_format($financing_data['amount'], 2) 
        : 'N/A';
    $interest_rate = isset($financing_data['interest_rate']) && $financing_data['interest_rate'] > 0 
        ? number_format($financing_data['interest_rate'], 2) . '%' 
        : 'N/A';
    $interest_rate_type = '';
    if (!empty($financing_data['interest_rate_type'])) {
        $interest_rate_type = ($financing_data['interest_rate_type'] === 'fixed') ? 'Fixed' : 'Variable';
        if (!empty($financing_data['interest_rate_basis'])) {
            $interest_rate_type .= ', Basis: ' . htmlspecialchars($financing_data['interest_rate_basis']);
        }
    }
    $amortization = isset($financing_data['amortization_years']) && $financing_data['amortization_years'] > 0 
        ? $financing_data['amortization_years'] . ' years' 
        : 'N/A';
    $term = isset($financing_data['term']) && $financing_data['term'] > 0 
        ? $financing_data['term'] . ' ' . ($financing_data['term_unit'] ?? 'months') 
        : 'N/A';
    $payment_schedule = '';
    if (!empty($financing_data['payment_schedule'])) {
        $payment_map = [
            'monthly' => 'Monthly',
            'bi_weekly' => 'Bi-weekly',
            'other' => 'Other'
        ];
        $payment_schedule = $payment_map[$financing_data['payment_schedule']] ?? '';
        if ($financing_data['payment_schedule'] === 'other' && !empty($financing_data['payment_schedule_other'])) {
            $payment_schedule .= ': ' . htmlspecialchars($financing_data['payment_schedule_other']);
        }
    }
    $first_payment_date = !empty($financing_data['first_payment_date']) 
        ? date('Y-m-d', strtotime($financing_data['first_payment_date'])) 
        : 'N/A';
    $prepayment_privilege = '';
    if (!empty($financing_data['prepayment_privilege'])) {
        if ($financing_data['prepayment_privilege'] === 'none') {
            $prepayment_privilege = 'None';
        } elseif ($financing_data['prepayment_privilege'] === 'up_to_percent') {
            $prepayment_privilege = 'Up to ' . ($financing_data['prepayment_percent'] ?? '0') . '% annually';
        } elseif ($financing_data['prepayment_privilege'] === 'other') {
            $prepayment_privilege = 'Other: ' . htmlspecialchars($financing_data['prepayment_other'] ?? '');
        }
    }
    $security = '';
    if (!empty($financing_data['security'])) {
        $security_arr = json_decode($financing_data['security'], true) ?: [];
        $security_map = [
            'first_mortgage' => 'First Mortgage',
            'second_mortgage' => 'Second Mortgage',
            'assignment_of_rents' => 'Assignment of Rents',
            'other' => 'Other'
        ];
        foreach ($security_arr as $sec) {
            if (isset($security_map[$sec])) {
                $security .= $security_map[$sec] . ' ';
            }
        }
        if (in_array('other', $security_arr) && !empty($financing_data['security_other'])) {
            $security .= ' (' . htmlspecialchars($financing_data['security_other']) . ')';
        }
    }
    $due_on_sale = !empty($financing_data['due_on_sale']) 
        ? ($financing_data['due_on_sale'] === 'yes' ? 'Yes' : 'No') 
        : 'N/A';
    $current_lender = $financing_data['current_lender'] ?? 'N/A';
    $current_rate_term = $financing_data['current_rate_term'] ?? 'N/A';
    $lender_consent_deadline = !empty($financing_data['lender_consent_deadline']) 
        ? date('Y-m-d', strtotime($financing_data['lender_consent_deadline'])) 
        : 'N/A';
    $conditions_precedent_date = !empty($financing_data['conditions_precedent_date']) 
        ? date('Y-m-d', strtotime($financing_data['conditions_precedent_date'])) 
        : 'N/A';
    $documents_provided = '';
    if (!empty($financing_data['documents_provided'])) {
        $docs_arr = json_decode($financing_data['documents_provided'], true) ?: [];
        $docs_map = [
            'current_mortgage_statement' => 'Current Mortgage Statement',
            'payout_assumption_letter' => 'Payout/Assumption Letter',
            'other' => 'Other'
        ];
        foreach ($docs_arr as $doc) {
            if (isset($docs_map[$doc])) {
                $documents_provided .= $docs_map[$doc] . ' ';
            }
        }
        if (in_array('other', $docs_arr) && !empty($financing_data['documents_provided_other'])) {
            $documents_provided .= ' (' . htmlspecialchars($financing_data['documents_provided_other']) . ')';
        }
    }
    $monthly_payment = isset($financing_data['monthly_payment']) && $financing_data['monthly_payment'] > 0 
        ? '$' . number_format($financing_data['monthly_payment'], 2) 
        : 'N/A';
    $lender = $financing_data['lender'] ?? 'N/A';
    $notes = $financing_data['notes'] ?? '';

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
            font-size: 18pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .info-section {
            margin-bottom: 25px;
        }
        .info-section h2 {
            font-size: 14pt;
            font-weight: bold;
            margin-bottom: 15px;
            border-bottom: 1px solid #000;
            padding-bottom: 5px;
        }
        .info-row {
            display: table;
            width: 100%;
            margin-bottom: 12px;
        }
        .info-label {
            display: table-cell;
            font-weight: bold;
            width: 200px;
            vertical-align: top;
        }
        .info-value {
            display: table-cell;
            padding-left: 10px;
        }
        .notes-section {
            margin-top: 30px;
            padding: 15px;
            background: #f9f9f9;
            border: 1px solid #ddd;
        }
        .notes-section h3 {
            font-size: 12pt;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .footer {
            margin-top: 40px;
            padding-top: 15px;
            border-top: 1px solid #000;
            font-size: 9pt;
            color: #666;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>FINANCING SCHEDULE</h1>
    
    <div class="info-section">
        <h2>Property Information</h2>
        <div class="info-row">
            <div class="info-label">Property Address:</div>
            <div class="info-value">' . htmlspecialchars($offer['address'] ?? 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Property Title:</div>
            <div class="info-value">' . htmlspecialchars($offer['post_title'] ?? 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Offer ID:</div>
            <div class="info-value">#' . htmlspecialchars($offer_id) . '</div>
        </div>
    </div>

    <div class="info-section">
        <h2>Buyer Information</h2>
        <div class="info-row">
            <div class="info-label">Buyer Name:</div>
            <div class="info-value">' . htmlspecialchars($buyer['user_name'] ?? 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Email:</div>
            <div class="info-value">' . htmlspecialchars($buyer['email'] ?? 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Phone:</div>
            <div class="info-value">' . htmlspecialchars($buyer['phone'] ?? 'N/A') . '</div>
        </div>
    </div>

    <div class="info-section">
        <h2>Financing Details</h2>
        <div class="info-row">
            <div class="info-label">Financing Type:</div>
            <div class="info-value">' . htmlspecialchars($financing_type_display) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Principal (Loan Principal):</div>
            <div class="info-value">' . htmlspecialchars($principal) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Interest Rate (Annual Interest %):</div>
            <div class="info-value">' . htmlspecialchars($interest_rate) . ($interest_rate_type ? ' (' . htmlspecialchars($interest_rate_type) . ')' : '') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Amortization (Years):</div>
            <div class="info-value">' . htmlspecialchars($amortization) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Term (Maturity):</div>
            <div class="info-value">' . htmlspecialchars($term) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Payment Schedule:</div>
            <div class="info-value">' . htmlspecialchars($payment_schedule ?: 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">First Payment Date:</div>
            <div class="info-value">' . htmlspecialchars($first_payment_date) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Prepayment Privilege:</div>
            <div class="info-value">' . htmlspecialchars($prepayment_privilege ?: 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Security (Collateral):</div>
            <div class="info-value">' . htmlspecialchars($security ?: 'N/A') . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Due on Sale:</div>
            <div class="info-value">' . htmlspecialchars($due_on_sale) . '</div>
        </div>
    </div>';

    // Mortgage Assumption Only Section
    if (strpos($financing_data['type'] ?? '', 'mortgage_assumption') !== false) {
        $html .= '
    <div class="info-section">
        <h2>Mortgage Assumption Only</h2>
        <div class="info-row">
            <div class="info-label">Current Lender:</div>
            <div class="info-value">' . htmlspecialchars($current_lender) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Current Rate/Term:</div>
            <div class="info-value">' . htmlspecialchars($current_rate_term) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Lender Consent Deadline:</div>
            <div class="info-value">' . htmlspecialchars($lender_consent_deadline) . '</div>
        </div>
    </div>';
    }

    // Conditions Precedent
    if (!empty($conditions_precedent_date) && $conditions_precedent_date !== 'N/A') {
        $html .= '
    <div class="info-section">
        <h2>Conditions Precedent</h2>
        <div class="info-row">
            <div class="info-value" style="font-style: italic; padding-left: 0;">
                "This schedule is conditional upon Buyer obtaining lender/holder consent (if required) on or before ' . htmlspecialchars($conditions_precedent_date) . '. Failing which, the deposit shall be returned in full and this contract shall be null and void."
            </div>
        </div>
    </div>';
    }

    // Documents to be Provided by Seller
    if (!empty($documents_provided)) {
        $html .= '
    <div class="info-section">
        <h2>Documents to be Provided by Seller</h2>
        <div class="info-row">
            <div class="info-value" style="padding-left: 0;">' . htmlspecialchars($documents_provided) . '</div>
        </div>
    </div>';
    }

    // Additional fields
    $html .= '
    <div class="info-section">
        <h2>Additional Information</h2>
        <div class="info-row">
            <div class="info-label">Financing Amount:</div>
            <div class="info-value">' . htmlspecialchars($amount) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Monthly Payment:</div>
            <div class="info-value">' . htmlspecialchars($monthly_payment) . '</div>
        </div>
        <div class="info-row">
            <div class="info-label">Lender/Institution:</div>
            <div class="info-value">' . htmlspecialchars($lender) . '</div>
        </div>
    </div>';

    if (!empty($notes)) {
        $html .= '
    <div class="notes-section">
        <h3>Additional Terms/Notes:</h3>
        <div style="white-space: pre-wrap;">' . nl2br(htmlspecialchars($notes)) . '</div>
    </div>';
    }

    // Default PDF text
    $html .= '
    <div class="notes-section" style="margin-top: 30px;">
        <p style="font-weight: bold; margin-bottom: 10px;">Financing Schedule attached and forms part of the contract.</p>
        <p>The parties agree to the terms above including principal, interest, amortization, payment schedule, security, and (if applicable) lender consent for assumption.</p>
    </div>';

    $html .= '
    <div class="footer">
        Generated: ' . date('Y-m-d H:i:s') . '<br>
        Offer ID: #' . $offer_id . ' | Property ID: #' . $post_id . '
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
        
        // Save as PDF reference in legal_papers table
        $document_type = 'financing_schedule';
        
        // Delete existing PDF if exists for this offer
        $stmt = $pdo->prepare("SELECT id, file_path FROM legal_papers 
                               WHERE post_id = ? AND document_type = ? AND original_filename LIKE ?");
        $stmt->execute([$post_id, $document_type, '%financing_schedule_' . $offer_id . '%']);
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
            $buyer_id,
            $document_type,
            $relative_path,
            'financing_schedule_' . $offer_id . '.pdf',
            filesize($file_path),
            'uploaded'
        ]);
        
        return $relative_path;
    } catch (Exception $e) {
        error_log("Financing Schedule PDF generation error: " . $e->getMessage());
        return false;
    }
}

// If called directly via API (not when included as function)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_pdf') {
    header('Content-Type: application/json');
    
    try {
        $pdo = getDBConnection();
        
        $offer_id = $_POST['offer_id'] ?? null;
        $post_id = $_POST['post_id'] ?? null;
        $buyer_id = $_POST['buyer_id'] ?? null;
        
        if (!$offer_id || !$post_id || !$buyer_id) {
            echo json_encode(['success' => false, 'error' => 'Missing required parameters']);
            exit;
        }
        
        // Get financing schedule data from offer
        $stmt = $pdo->prepare("SELECT financing_schedule_type, financing_schedule_amount, financing_schedule_interest_rate,
                               financing_schedule_term, financing_schedule_monthly_payment, financing_schedule_lender,
                               financing_schedule_notes FROM offers WHERE offer_id = ?");
        $stmt->execute([$offer_id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$offer) {
            echo json_encode(['success' => false, 'error' => 'Offer not found']);
            exit;
        }
        
        $financing_data = [
            'type' => $offer['financing_schedule_type'] ?? '',
            'amount' => $offer['financing_schedule_amount'] ?? '',
            'interest_rate' => $offer['financing_schedule_interest_rate'] ?? '',
            'term' => $offer['financing_schedule_term'] ?? '',
            'monthly_payment' => $offer['financing_schedule_monthly_payment'] ?? '',
            'lender' => $offer['financing_schedule_lender'] ?? '',
            'notes' => $offer['financing_schedule_notes'] ?? ''
        ];
        
        $result = generateFinancingSchedulePDF($pdo, $offer_id, $post_id, $buyer_id, $financing_data);
        
        if ($result) {
            echo json_encode([
                'success' => true,
                'file_path' => $result,
                'message' => 'PDF generated successfully'
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to generate PDF']);
        }
    } catch (Exception $e) {
        error_log("API Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

