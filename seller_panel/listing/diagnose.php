<?php
/**
 * Web-based diagnostic page for data persistence issues
 * Access this page while logged in to check what's in the database
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$diagnostics = [];
$errors = [];

try {
    $pdo = getDBConnection();
    
    // Get the latest draft for this user
    $stmt = $pdo->prepare("SELECT * FROM post WHERE user_id = ? AND listing_status = 'draft' ORDER BY updated_at DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $draft = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$draft) {
        $errors[] = "No draft found for your account. Please start creating a listing first.";
    } else {
        $post_id = $draft['post_id'];
        $diagnostics['post_id'] = $post_id;
        $diagnostics['last_updated'] = $draft['updated_at'];
        
        // Check Step 1 fields
        $step1_fields = [
            'marital_status' => 'Marital Status',
            'spouse_first_name' => 'Spouse First Name',
            'spouse_middle_name' => 'Spouse Middle Name',
            'spouse_last_name' => 'Spouse Last Name',
            'spouse_email' => 'Spouse Email',
            'spouse_phone' => 'Spouse Phone',
            'spouse_timezone' => 'Spouse Timezone',
            'spouse_availability' => 'Spouse Availability'
        ];
        
        $diagnostics['step1'] = [];
        foreach ($step1_fields as $field => $label) {
            $value = $draft[$field] ?? null;
            $diagnostics['step1'][$field] = [
                'label' => $label,
                'value' => $value,
                'filled' => !empty($value)
            ];
        }
        
        // Check Step 4 fields
        $step4_fields = [
            'rpr_selection' => 'RPR Selection',
            'title_insurance_cost_bearer' => 'Title Insurance Cost Bearer',
            'rpr_submission_date' => 'RPR Submission Date',
            'land_title_status' => 'Land Title Status',
            'has_land_title' => 'Has Land Title',
            'lawyer_id' => 'Lawyer ID',
            'manual_lawyer_info' => 'Manual Lawyer Info'
        ];
        
        $diagnostics['step4'] = [];
        foreach ($step4_fields as $field => $label) {
            $value = $draft[$field] ?? null;
            $diagnostics['step4'][$field] = [
                'label' => $label,
                'value' => $value,
                'filled' => !empty($value)
            ];
        }
        
        // Check JSON fields
        $json_fields = [
            'unattached_goods' => 'Included Unattached Goods',
            'attached_goods_exceptions' => 'Excluded Attached Goods',
            'energy_equipment' => 'Energy Equipment',
            'material_latent_defects' => 'Material Latent Defects',
            'tenancy_info' => 'Tenancy Information'
        ];
        
        $diagnostics['json_fields'] = [];
        foreach ($json_fields as $field => $label) {
            $value = $draft[$field] ?? null;
            $count = 0;
            $valid = false;
            $sample = null;
            
            if (!empty($value)) {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $valid = true;
                    if (is_array($decoded)) {
                        $count = count($decoded);
                        if ($count > 0 && $count <= 2) {
                            $sample = $decoded;
                        }
                    }
                }
            }
            
            $diagnostics['json_fields'][$field] = [
                'label' => $label,
                'filled' => !empty($value),
                'valid_json' => $valid,
                'count' => $count,
                'sample' => $sample
            ];
        }
        
        // Check column existence
        $required_columns = [
            'spouse_email', 'spouse_phone', 'spouse_timezone', 'spouse_availability',
            'rpr_selection', 'title_insurance_cost_bearer', 'rpr_submission_date',
            'land_title_status', 'manual_lawyer_info',
            'unattached_goods', 'attached_goods_exceptions',
            'energy_equipment', 'material_latent_defects', 'tenancy_info'
        ];
        
        $stmt = $pdo->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
                               WHERE TABLE_SCHEMA = DATABASE() 
                               AND TABLE_NAME = 'post' 
                               AND COLUMN_NAME IN ('" . implode("','", $required_columns) . "')");
        $stmt->execute();
        $existing_columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $diagnostics['columns'] = [];
        foreach ($required_columns as $col) {
            $diagnostics['columns'][$col] = in_array($col, $existing_columns);
        }
        
        $missing_columns = array_diff($required_columns, $existing_columns);
        if (count($missing_columns) > 0) {
            $errors[] = count($missing_columns) . " database columns are missing: " . implode(', ', $missing_columns);
        }
    }
    
} catch (Exception $e) {
    $errors[] = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Persistence Diagnostic</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            background: #f5f5f5;
        }
        h1, h2, h3 {
            color: #333;
        }
        .card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .error {
            background: #fee;
            border-left: 4px solid #f44;
            padding: 12px;
            margin-bottom: 16px;
            border-radius: 4px;
        }
        .success {
            background: #efe;
            border-left: 4px solid #4f4;
            padding: 12px;
            margin-bottom: 16px;
            border-radius: 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            text-align: left;
            padding: 12px;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #f8f9fa;
            font-weight: 600;
        }
        .status-icon {
            font-size: 18px;
            margin-right: 8px;
        }
        .filled { color: #4caf50; }
        .empty { color: #f44336; }
        .code {
            background: #f5f5f5;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
            font-size: 13px;
        }
        pre {
            background: #f5f5f5;
            padding: 12px;
            border-radius: 4px;
            overflow-x: auto;
        }
        .actions {
            margin-top: 20px;
        }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #007bff;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            margin-right: 10px;
        }
        .btn:hover {
            background: #0056b3;
        }
        .btn-secondary {
            background: #6c757d;
        }
        .btn-secondary:hover {
            background: #545b62;
        }
    </style>
</head>
<body>
    <h1>🔍 Data Persistence Diagnostic</h1>
    
    <?php if (count($errors) > 0): ?>
        <?php foreach ($errors as $error): ?>
            <div class="error">
                <strong>⚠️ Error:</strong> <?= htmlspecialchars($error) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <?php if (isset($diagnostics['post_id'])): ?>
        <div class="success">
            <strong>✓ Draft Found:</strong> Post ID <?= $diagnostics['post_id'] ?><br>
            <strong>Last Updated:</strong> <?= $diagnostics['last_updated'] ?>
        </div>
        
        <!-- Step 1 Fields -->
        <div class="card">
            <h2>Step 1: Spouse/Partner Information</h2>
            <table>
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Field</th>
                        <th>Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diagnostics['step1'] as $field => $data): ?>
                        <tr>
                            <td>
                                <span class="status-icon <?= $data['filled'] ? 'filled' : 'empty' ?>">
                                    <?= $data['filled'] ? '✓' : '✗' ?>
                                </span>
                            </td>
                            <td><span class="code"><?= htmlspecialchars($data['label']) ?></span></td>
                            <td><?= $data['filled'] ? htmlspecialchars($data['value']) : '<em>(empty)</em>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Step 4 Scalar Fields -->
        <div class="card">
            <h2>Step 4: Legal Documents (Scalar Fields)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Field</th>
                        <th>Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diagnostics['step4'] as $field => $data): ?>
                        <tr>
                            <td>
                                <span class="status-icon <?= $data['filled'] ? 'filled' : 'empty' ?>">
                                    <?= $data['filled'] ? '✓' : '✗' ?>
                                </span>
                            </td>
                            <td><span class="code"><?= htmlspecialchars($data['label']) ?></span></td>
                            <td>
                                <?php if ($data['filled']): ?>
                                    <?php if (strlen($data['value']) > 100): ?>
                                        <?= htmlspecialchars(substr($data['value'], 0, 100)) . '...' ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($data['value']) ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <em>(empty)</em>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Step 4 JSON Fields -->
        <div class="card">
            <h2>Step 4: JSON Data Fields</h2>
            <table>
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Field</th>
                        <th>Count</th>
                        <th>Sample Data</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diagnostics['json_fields'] as $field => $data): ?>
                        <tr>
                            <td>
                                <span class="status-icon <?= $data['filled'] ? 'filled' : 'empty' ?>">
                                    <?= $data['filled'] ? '✓' : '✗' ?>
                                </span>
                            </td>
                            <td><span class="code"><?= htmlspecialchars($data['label']) ?></span></td>
                            <td><?= $data['count'] ?> items</td>
                            <td>
                                <?php if ($data['sample']): ?>
                                    <pre><?= htmlspecialchars(json_encode($data['sample'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                <?php else: ?>
                                    <em>(no data)</em>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Column Existence -->
        <div class="card">
            <h2>Database Column Existence</h2>
            <table>
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Column Name</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diagnostics['columns'] as $col => $exists): ?>
                        <tr>
                            <td>
                                <span class="status-icon <?= $exists ? 'filled' : 'empty' ?>">
                                    <?= $exists ? '✓' : '✗' ?>
                                </span>
                            </td>
                            <td><span class="code"><?= htmlspecialchars($col) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    
    <div class="card actions">
        <h3>What to do next?</h3>
        
        <?php if (count($errors) > 0 && strpos($errors[0], 'columns are missing') !== false): ?>
            <p><strong>⚠️ Missing columns detected!</strong> Run this command in terminal:</p>
            <pre>php setup/run_fix_persistence.php</pre>
            <p>Or manually run the SQL script in your database client.</p>
        <?php elseif (!isset($diagnostics['post_id'])): ?>
            <p><strong>No draft found.</strong> Please create a listing first:</p>
            <a href="step1.php" class="btn">Go to Step 1</a>
        <?php else: ?>
            <?php 
            $step1_empty = count(array_filter($diagnostics['step1'], function($v) { return !$v['filled']; }));
            $step4_empty = count(array_filter($diagnostics['step4'], function($v) { return !$v['filled']; }));
            $json_empty = count(array_filter($diagnostics['json_fields'], function($v) { return !$v['filled']; }));
            ?>
            
            <?php if ($step1_empty > 0): ?>
                <p><strong><?= $step1_empty ?> Step 1 fields are empty.</strong></p>
                <p>Go to Step 1, fill in spouse information, and click "Next" to save.</p>
                <a href="step1.php?draft_id=<?= $diagnostics['post_id'] ?>" class="btn">Go to Step 1</a>
            <?php endif; ?>
            
            <?php if ($step4_empty > 0 || $json_empty > 0): ?>
                <p><strong><?= $step4_empty + $json_empty ?> Step 4 fields are empty.</strong></p>
                <p>Go to Step 4, fill in legal documents, and click "Next" to save.</p>
                <a href="step4.php?draft_id=<?= $diagnostics['post_id'] ?>" class="btn">Go to Step 4</a>
            <?php endif; ?>
            
            <?php if ($step1_empty == 0 && $step4_empty == 0): ?>
                <div class="success">
                    <strong>✓ All fields are filled!</strong> If data is not showing on the forms:
                    <ul>
                        <li>Clear browser cache (Ctrl+Shift+Delete)</li>
                        <li>Check browser console (F12) for JavaScript errors</li>
                        <li>Make sure you're using the correct draft_id in the URL</li>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <br>
        <a href="step1.php" class="btn btn-secondary">Back to Listing</a>
        <a href="#" onclick="location.reload()" class="btn btn-secondary">Refresh Diagnostic</a>
    </div>
</body>
</html>

