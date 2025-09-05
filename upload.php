<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if file was uploaded
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['file_upload'])) {
    $folder_id = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int)$_POST['folder_id'] : null;
    
    $file = $_FILES['file_upload'];
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_message = "File upload failed. Error code: " . $file['error'];
    } else {
        // Validate file size (max 10MB)
        $max_size = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $max_size) {
            $error_message = "File size too large. Maximum size is 10MB.";
        } else {
            // Create uploads directory if it doesn't exist
            $upload_dir = 'uploads/files/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Generate unique filename
            $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $unique_filename = uniqid() . '_' . time() . '.' . $file_extension;
            $file_path = $upload_dir . $unique_filename;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $file_path)) {
                try {
                    // Save file info to database
                    $database = new Database();
                    $db = $database->getConnection();
                    
                    if ($folder_id === null) {
                        $query = "INSERT INTO files (file_name, original_name, file_path, file_size, file_type, folder_id, uploaded_by) 
                                  VALUES (:filename, :original, :path, :size, :type, NULL, :user)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':filename', $unique_filename);
                        $stmt->bindParam(':original', $file['name']);
                        $stmt->bindParam(':path', $file_path);
                        $stmt->bindParam(':size', $file['size']);
                        $stmt->bindParam(':type', $file['type']);
                        $stmt->bindParam(':user', $_SESSION['user_id']);
                    } else {
                        $query = "INSERT INTO files (file_name, original_name, file_path, file_size, file_type, folder_id, uploaded_by) 
                                  VALUES (:filename, :original, :path, :size, :type, :folder, :user)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':filename', $unique_filename);
                        $stmt->bindParam(':original', $file['name']);
                        $stmt->bindParam(':path', $file_path);
                        $stmt->bindParam(':size', $file['size']);
                        $stmt->bindParam(':type', $file['type']);
                        $stmt->bindParam(':folder', $folder_id);
                        $stmt->bindParam(':user', $_SESSION['user_id']);
                    }
                    
                    if ($stmt->execute()) {
                        // Redirect back to dashboard with success message
                        $redirect_url = $folder_id === null ? 'dashboard.php?upload=success' : 'dashboard.php?folder=' . $folder_id . '&upload=success';
                        header('Location: ' . $redirect_url);
                        exit();
                    } else {
                        $error_message = "Failed to save file information to database.";
                        // Delete the uploaded file if database save failed
                        unlink($file_path);
                    }
                } catch (Exception $e) {
                    $error_message = "Database error: " . $e->getMessage();
                    // Delete the uploaded file if database save failed
                    unlink($file_path);
                }
            } else {
                $error_message = "Failed to move uploaded file.";
            }
        }
    }
} else {
    $error_message = "No file was uploaded.";
}

// If we reach here, there was an error
// Redirect back to dashboard with error message
$folder_id = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int)$_POST['folder_id'] : null;
$redirect_url = $folder_id === null ? 'dashboard.php?error=' . urlencode($error_message) : 'dashboard.php?folder=' . $folder_id . '&error=' . urlencode($error_message);
header('Location: ' . $redirect_url);
exit();
?>
