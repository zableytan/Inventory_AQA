<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

// Set content type to JSON
header('Content-Type: application/json');

$file_id = (int)($_GET['id'] ?? 0);

if ($file_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid file ID']);
    exit();
}

try {
    // Initialize database connection
    $database = new Database();
    $db = $database->getConnection();
    
    // Get file information
    $query = "SELECT * FROM files WHERE id = :file_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':file_id', $file_id);
    $stmt->execute();
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        echo json_encode(['success' => false, 'error' => 'File not found']);
        exit();
    }
    
    // Check if user has permission to view this file
    if ($file['uploaded_by'] != $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'error' => 'Access denied']);
        exit();
    }
    
    // Check if file exists on filesystem
    if (!file_exists($file['file_path'])) {
        echo json_encode(['success' => false, 'error' => 'File not found on server']);
        exit();
    }
    
    // Determine file type and preview method
    $file_extension = strtolower(pathinfo($file['file_name'], PATHINFO_EXTENSION));
    $mime_type = $file['file_type'] ?? mime_content_type($file['file_path']);
    
    $response = [
        'success' => true,
        'file_name' => $file['original_name'],
        'file_type' => $mime_type,
        'file_size' => (int)$file['file_size'],
        'created_at' => $file['created_at']
    ];
    
    // Handle different file types
    if (in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'])) {
        // Image files
        $response['preview_type'] = 'image';
        $response['preview_url'] = 'download.php?id=' . $file_id;
        
    } elseif (in_array($file_extension, ['pdf'])) {
        // PDF files
        $response['preview_type'] = 'pdf';
        $response['preview_url'] = 'download.php?id=' . $file_id;
        
    } elseif (in_array($file_extension, ['txt', 'md', 'json', 'xml', 'csv', 'log', 'ini', 'conf', 'php', 'js', 'css', 'html', 'htm'])) {
        // Text files
        $response['preview_type'] = 'text';
        
        // Read file content (limit to first 50KB for performance)
        $content = file_get_contents($file['file_path'], false, null, 0, 51200);
        
        // Check if file is binary
        if (is_binary($content)) {
            $response['preview_type'] = 'unsupported';
            $response['error'] = 'File appears to be binary and cannot be previewed as text';
        } else {
            // Truncate if too long
            if (strlen($content) >= 51200) {
                $content .= "\n\n... (file truncated, download to view full content)";
            }
            $response['content'] = $content;
        }
        
    } elseif (in_array($file_extension, ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'])) {
        // Office documents - not supported for preview
        $response['preview_type'] = 'unsupported';
        $response['error'] = 'Office documents cannot be previewed. Please download to view.';
        
    } elseif (in_array($file_extension, ['zip', 'rar', '7z', 'tar', 'gz'])) {
        // Archive files - not supported for preview
        $response['preview_type'] = 'unsupported';
        $response['error'] = 'Archive files cannot be previewed. Please download to extract.';
        
    } elseif (in_array($file_extension, ['mp4', 'avi', 'mov', 'wmv', 'flv', 'webm'])) {
        // Video files - not supported for preview
        $response['preview_type'] = 'unsupported';
        $response['error'] = 'Video files cannot be previewed. Please download to view.';
        
    } elseif (in_array($file_extension, ['mp3', 'wav', 'ogg', 'flac', 'aac'])) {
        // Audio files - not supported for preview
        $response['preview_type'] = 'unsupported';
        $response['error'] = 'Audio files cannot be previewed. Please download to play.';
        
    } else {
        // Unknown file type
        $response['preview_type'] = 'unsupported';
        $response['error'] = 'File type not supported for preview';
    }
    
    echo json_encode($response);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
}

// Helper function to check if content is binary
function is_binary($content) {
    // Check for null bytes or high percentage of non-printable characters
    if (strpos($content, "\0") !== false) {
        return true;
    }
    
    $non_printable = 0;
    $length = strlen($content);
    
    for ($i = 0; $i < $length; $i++) {
        $char = $content[$i];
        $ord = ord($char);
        
        // Count non-printable characters (except common whitespace)
        if ($ord < 32 && !in_array($ord, [9, 10, 13])) {
            $non_printable++;
        } elseif ($ord > 126) {
            $non_printable++;
        }
    }
    
    // If more than 30% non-printable characters, consider it binary
    return ($non_printable / $length) > 0.3;
}
?>
