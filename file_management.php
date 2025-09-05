<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit();
}

$action = $_POST['action'] ?? '';
$file_id = (int)($_POST['file_id'] ?? 0);
$folder_id = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int)$_POST['folder_id'] : null;
$password = $_POST['password'] ?? '';

// Initialize database connection
$database = new Database();
$db = $database->getConnection();

try {
    // Verify password for destructive operations
    if (in_array($action, ['delete', 'move', 'copy'])) {
        if (empty($password)) {
            throw new Exception("Password required for this operation.");
        }
        
        // Get user's current password hash
        $query = "SELECT password FROM users WHERE id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $_SESSION['user_id']);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception("User not found.");
        }
        
        // Verify password
        if (!password_verify($password, $user['password'])) {
            throw new Exception("Invalid password.");
        }
    }
    
    // Get file information
    $query = "SELECT * FROM files WHERE id = :file_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':file_id', $file_id);
    $stmt->execute();
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        throw new Exception("File not found.");
    }
    
    // Check if user has permission to manage this file
    if ($file['uploaded_by'] != $_SESSION['user_id']) {
        throw new Exception("You don't have permission to manage this file.");
    }
    
    switch ($action) {
        case 'delete':
            // Delete file from filesystem
            if (file_exists($file['file_path'])) {
                if (!unlink($file['file_path'])) {
                    throw new Exception("Failed to delete file from filesystem.");
                }
            }
            
            // Delete file record from database
            $query = "DELETE FROM files WHERE id = :file_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':file_id', $file_id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete file record from database.");
            }
            
            $success_message = "File deleted successfully.";
            break;
            
        case 'copy':
            // Generate new unique filename for copy
            $file_extension = pathinfo($file['file_name'], PATHINFO_EXTENSION);
            $new_filename = uniqid() . '_' . time() . '_copy.' . $file_extension;
            $new_file_path = 'uploads/files/' . $new_filename;
            
            // Copy file in filesystem
            if (!copy($file['file_path'], $new_file_path)) {
                throw new Exception("Failed to copy file in filesystem.");
            }
            
            // Insert new file record
            $query = "INSERT INTO files (file_name, original_name, file_path, file_size, file_type, folder_id, uploaded_by) 
                      VALUES (:filename, :original, :path, :size, :type, :folder, :user)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':filename', $new_filename);
            $stmt->bindParam(':original', $file['original_name'] . ' (Copy)');
            $stmt->bindParam(':path', $new_file_path);
            $stmt->bindParam(':size', $file['file_size']);
            $stmt->bindParam(':type', $file['file_type']);
            $stmt->bindParam(':folder', $folder_id);
            $stmt->bindParam(':user', $_SESSION['user_id']);
            
            if (!$stmt->execute()) {
                // Clean up copied file if database insert fails
                unlink($new_file_path);
                throw new Exception("Failed to save copied file record to database.");
            }
            
            $success_message = "File copied successfully.";
            break;
            
        case 'move':
            // Update file record with new folder
            $query = "UPDATE files SET folder_id = :folder_id WHERE id = :file_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':folder_id', $folder_id);
            $stmt->bindParam(':file_id', $file_id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to move file record in database.");
            }
            
            $success_message = "File moved successfully.";
            break;
            
        default:
            throw new Exception("Invalid action specified.");
    }
    
    // Log the action in audit log
    $query = "INSERT INTO audit_log (user_id, action, table_name, record_id, new_values) 
              VALUES (:user_id, :action, 'files', :record_id, :new_values)";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $_SESSION['user_id']);
    $stmt->bindParam(':action', $action);
    $stmt->bindParam(':record_id', $file_id);
    $new_values = json_encode(['folder_id' => $folder_id]);
    $stmt->bindParam(':new_values', $new_values);
    $stmt->execute();
    
    // Redirect back to dashboard with success message
    $redirect_url = $folder_id === null ? 'dashboard.php?success=' . urlencode($success_message) : 'dashboard.php?folder=' . $folder_id . '&success=' . urlencode($success_message);
    header('Location: ' . $redirect_url);
    exit();
    
} catch (Exception $e) {
    // Redirect back to dashboard with error message
    $error_message = $e->getMessage();
    $redirect_url = $folder_id === null ? 'dashboard.php?error=' . urlencode($error_message) : 'dashboard.php?folder=' . $folder_id . '&error=' . urlencode($error_message);
    header('Location: ' . $redirect_url);
    exit();
}
?>
