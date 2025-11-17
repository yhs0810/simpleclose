<?php
/**
 * File Upload Status Checker
 * 파일이 실제로 저장되었는지 확인하는 디버깅 페이지
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die('Please login first');
}

$post_id = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;

if ($post_id <= 0) {
    die('Invalid post ID');
}

try {
    $pdo = getDBConnection();
    
    // Get all legal documents for this post
    $stmt = $pdo->prepare("SELECT * FROM legal_papers WHERE post_id = ? ORDER BY upload_date DESC");
    $stmt->execute([$post_id]);
    $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check uploads directory
    $upload_dir = __DIR__ . '/../legal_papers/uploads/';
    $upload_dir_exists = file_exists($upload_dir);
    $upload_dir_writable = is_writable($upload_dir);
    
    // Get all files in upload directory
    $uploaded_files = [];
    if ($upload_dir_exists) {
        $files = scandir($upload_dir);
        foreach ($files as $file) {
            if ($file !== '.' && $file !== '..') {
                $full_path = $upload_dir . $file;
                $uploaded_files[] = [
                    'name' => $file,
                    'size' => filesize($full_path),
                    'exists' => file_exists($full_path),
                    'path' => $full_path,
                    'relative_path' => 'seller_panel/legal_papers/uploads/' . $file
                ];
            }
        }
    }
    
} catch (Exception $e) {
    die('Error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Status Check - Post #<?= $post_id ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
        }
        h2 {
            color: #555;
            margin-top: 30px;
        }
        .status {
            padding: 10px;
            margin: 10px 0;
            border-radius: 4px;
        }
        .status.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .status.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .status.warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #007bff;
            color: white;
        }
        tr:hover {
            background: #f5f5f5;
        }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .badge.success {
            background: #28a745;
            color: white;
        }
        .badge.error {
            background: #dc3545;
            color: white;
        }
        .badge.warning {
            background: #ffc107;
            color: #333;
        }
        .file-path {
            font-family: monospace;
            font-size: 12px;
            color: #666;
            word-break: break-all;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📄 Upload Status Check - Post ID: <?= $post_id ?></h1>
        
        <!-- Upload Directory Status -->
        <h2>📁 Upload Directory Status</h2>
        <div class="status <?= $upload_dir_exists ? 'success' : 'error' ?>">
            <strong>Directory Path:</strong> <?= htmlspecialchars($upload_dir) ?><br>
            <strong>Exists:</strong> <?= $upload_dir_exists ? '✅ Yes' : '❌ No' ?><br>
            <strong>Writable:</strong> <?= $upload_dir_writable ? '✅ Yes' : '❌ No' ?>
        </div>
        
        <!-- Database Records -->
        <h2>💾 Database Records (legal_papers table)</h2>
        <?php if (empty($docs)): ?>
            <div class="status warning">
                ⚠️ No documents found in database for post ID <?= $post_id ?>
            </div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Document Type</th>
                        <th>Original Filename</th>
                        <th>File Path</th>
                        <th>File Size</th>
                        <th>Upload Date</th>
                        <th>File Exists</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($docs as $doc): 
                        $full_path = __DIR__ . '/../../' . $doc['file_path'];
                        $file_exists = file_exists($full_path);
                        $actual_size = $file_exists ? filesize($full_path) : 0;
                    ?>
                        <tr>
                            <td><?= $doc['id'] ?></td>
                            <td><?= htmlspecialchars($doc['document_type']) ?></td>
                            <td><?= htmlspecialchars($doc['original_filename']) ?></td>
                            <td class="file-path"><?= htmlspecialchars($doc['file_path']) ?></td>
                            <td>
                                <?= number_format($doc['file_size']) ?> bytes
                                <?php if ($file_exists && $actual_size != $doc['file_size']): ?>
                                    <br><small style="color: red;">⚠️ Size mismatch! Actual: <?= number_format($actual_size) ?> bytes</small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($doc['upload_date'] ?? $doc['created_at'] ?? 'N/A') ?></td>
                            <td>
                                <?php if ($file_exists): ?>
                                    <span class="badge success">✅ Exists</span>
                                    <br><small>Size: <?= number_format($actual_size) ?> bytes</small>
                                <?php else: ?>
                                    <span class="badge error">❌ Missing</span>
                                    <br><small class="file-path">Expected: <?= htmlspecialchars($full_path) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <!-- Physical Files in Upload Directory -->
        <h2>📂 Physical Files in Upload Directory</h2>
        <?php if (empty($uploaded_files)): ?>
            <div class="status warning">
                ⚠️ No files found in upload directory: <?= htmlspecialchars($upload_dir) ?>
            </div>
        <?php else: ?>
            <p><strong>Total files:</strong> <?= count($uploaded_files) ?></p>
            <table>
                <thead>
                    <tr>
                        <th>Filename</th>
                        <th>Size</th>
                        <th>In Database?</th>
                        <th>Full Path</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($uploaded_files as $file): 
                        // Check if this file is in database
                        $in_db = false;
                        foreach ($docs as $doc) {
                            if (basename($doc['file_path']) === $file['name']) {
                                $in_db = true;
                                break;
                            }
                        }
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($file['name']) ?></td>
                            <td><?= number_format($file['size']) ?> bytes (<?= number_format($file['size'] / 1024, 2) ?> KB)</td>
                            <td>
                                <?php if ($in_db): ?>
                                    <span class="badge success">✅ Yes</span>
                                <?php else: ?>
                                    <span class="badge warning">⚠️ Orphaned</span>
                                <?php endif; ?>
                            </td>
                            <td class="file-path"><?= htmlspecialchars($file['relative_path']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <!-- Summary -->
        <h2>📊 Summary</h2>
        <div class="status success">
            <strong>Database Records:</strong> <?= count($docs) ?><br>
            <strong>Physical Files:</strong> <?= count($uploaded_files) ?><br>
            <strong>Upload Directory:</strong> <?= htmlspecialchars($upload_dir) ?>
        </div>
        
        <p style="margin-top: 30px;">
            <a href="step4.php?draft_id=<?= $post_id ?>" style="color: #007bff; text-decoration: none;">← Back to Step 4</a>
        </p>
    </div>
</body>
</html>

