<?php
/**
 * Debug tool to check for duplicate files in database
 * Use this to find and remove duplicate entries
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die('Please login first');
}

$post_id = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
$filename = isset($_GET['filename']) ? $_GET['filename'] : '';

if (!$post_id) {
    die('Please provide post_id parameter (e.g., check_duplicate_files.php?post_id=123)');
}

try {
    $pdo = getDBConnection();
    
    // Verify user owns this post
    $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post || (int)$post['user_id'] !== (int)$_SESSION['user_id']) {
        die('You do not have permission to view this post');
    }
    
    echo '<h1>Duplicate File Checker</h1>';
    echo '<p>Post ID: ' . $post_id . '</p>';
    
    if ($filename) {
        echo '<h2>Searching for: ' . htmlspecialchars($filename) . '</h2>';
        
        // Search for this specific filename
        $stmt = $pdo->prepare("
            SELECT id, document_type, original_filename, file_path, file_size, upload_date, status
            FROM legal_papers
            WHERE post_id = ? AND original_filename = ?
            ORDER BY upload_date DESC
        ");
        $stmt->execute([$post_id, $filename]);
        $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($files)) {
            echo '<p style="color: green;">✅ No files found with this name in database.</p>';
            echo '<p>You can safely upload this file.</p>';
        } else {
            echo '<p style="color: red;">⚠️ Found ' . count($files) . ' file(s) with this name:</p>';
            echo '<table border="1" cellpadding="10" style="border-collapse: collapse;">';
            echo '<tr>';
            echo '<th>ID</th>';
            echo '<th>Document Type</th>';
            echo '<th>Filename</th>';
            echo '<th>Upload Date</th>';
            echo '<th>Status</th>';
            echo '<th>File Exists?</th>';
            echo '<th>Action</th>';
            echo '</tr>';
            
            foreach ($files as $file) {
                $file_path = '../../' . $file['file_path'];
                $file_exists = file_exists($file_path);
                
                echo '<tr>';
                echo '<td>' . $file['id'] . '</td>';
                echo '<td>' . htmlspecialchars($file['document_type']) . '</td>';
                echo '<td>' . htmlspecialchars($file['original_filename']) . '</td>';
                echo '<td>' . $file['upload_date'] . '</td>';
                echo '<td>' . $file['status'] . '</td>';
                echo '<td>' . ($file_exists ? '✅ Yes' : '❌ No (orphaned)') . '</td>';
                echo '<td>';
                echo '<a href="?post_id=' . $post_id . '&delete_id=' . $file['id'] . '&filename=' . urlencode($filename) . '" ';
                echo 'onclick="return confirm(\'Are you sure you want to delete this record?\')" ';
                echo 'style="color: red; text-decoration: none;">Delete</a>';
                echo '</td>';
                echo '</tr>';
            }
            
            echo '</table>';
        }
    }
    
    // Handle delete request
    if (isset($_GET['delete_id'])) {
        $delete_id = (int)$_GET['delete_id'];
        
        // Get file info
        $stmt = $pdo->prepare("SELECT file_path FROM legal_papers WHERE id = ? AND post_id = ?");
        $stmt->execute([$delete_id, $post_id]);
        $file_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($file_to_delete) {
            // Delete physical file
            $file_path = '../../' . $file_to_delete['file_path'];
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
            
            // Delete database record
            $stmt = $pdo->prepare("DELETE FROM legal_papers WHERE id = ? AND post_id = ?");
            $stmt->execute([$delete_id, $post_id]);
            
            echo '<p style="color: green;">✅ File deleted successfully!</p>';
            echo '<p><a href="?post_id=' . $post_id . '&filename=' . urlencode($filename) . '">Check again</a></p>';
        }
    }
    
    // Show all files for this post
    echo '<hr>';
    echo '<h2>All Files for Post #' . $post_id . '</h2>';
    
    $stmt = $pdo->prepare("
        SELECT id, document_type, original_filename, file_size, upload_date
        FROM legal_papers
        WHERE post_id = ?
        ORDER BY document_type, upload_date DESC
    ");
    $stmt->execute([$post_id]);
    $all_files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($all_files)) {
        echo '<p>No files found for this post.</p>';
    } else {
        $grouped = [];
        foreach ($all_files as $file) {
            $grouped[$file['document_type']][] = $file;
        }
        
        foreach ($grouped as $doc_type => $files) {
            echo '<h3>' . htmlspecialchars($doc_type) . ' (' . count($files) . ')</h3>';
            echo '<ul>';
            foreach ($files as $file) {
                echo '<li>';
                echo htmlspecialchars($file['original_filename']);
                echo ' - <a href="?post_id=' . $post_id . '&filename=' . urlencode($file['original_filename']) . '">Check/Delete</a>';
                echo '</li>';
            }
            echo '</ul>';
        }
    }
    
    echo '<hr>';
    echo '<p><a href="step4.php?draft_id=' . $post_id . '">← Back to Step 4</a></p>';
    
} catch (Exception $e) {
    echo '<p style="color: red;">Error: ' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>

