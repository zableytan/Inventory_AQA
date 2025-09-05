<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset'])) {
    try {
        // Drop existing tables
        $db->exec("DROP TABLE IF EXISTS files");
        $db->exec("DROP TABLE IF EXISTS folders");
        $db->exec("DROP TABLE IF EXISTS users");
        
        // Recreate users table
        $db->exec("CREATE TABLE users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            email VARCHAR(100),
            full_name VARCHAR(100),
            role ENUM('admin', 'user') DEFAULT 'user',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
        
        // Recreate folders table
        $db->exec("CREATE TABLE folders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            folder_name VARCHAR(255) NOT NULL,
            parent_folder_id INT DEFAULT NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (parent_folder_id) REFERENCES folders(id) ON DELETE CASCADE
        )");
        
        // Recreate files table
        $db->exec("CREATE TABLE files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file_name VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            file_size BIGINT NOT NULL,
            file_type VARCHAR(100),
            folder_id INT DEFAULT 0,
            uploaded_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
        )");
        
        // Insert admin user
        $stmt = $db->prepare("INSERT INTO users (id, username, password, email, full_name, role) VALUES (1, 'admin', ?, 'admin@aqa.com', 'System Administrator', 'admin')");
        $hashed_password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $stmt->execute([$hashed_password]);
        
        // Create default folders
        $default_folders = [
            ['Documents', null, 1],
            ['Images', null, 1],
            ['Videos', null, 1],
            ['Archives', null, 1]
        ];
        
        $stmt = $db->prepare("INSERT INTO folders (folder_name, parent_folder_id, created_by) VALUES (?, ?, ?)");
        foreach ($default_folders as $folder) {
            $stmt->execute($folder);
        }
        
        $message = "Database reset successfully! Please log out and log back in.";
        
    } catch (Exception $e) {
        $error = "Error resetting database: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Database - AQA Office</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            margin: 0;
            padding: 2rem;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            background: #dc3545;
            color: white;
            padding: 1rem 2rem;
            margin: -2rem -2rem 2rem -2rem;
            border-radius: 10px 10px 0 0;
        }
        .message {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: #dc3545;
            color: white;
            text-decoration: none;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            margin-top: 1rem;
        }
        .btn:hover {
            background: #c82333;
        }
        .btn-secondary {
            background: #6c757d;
        }
        .btn-secondary:hover {
            background: #545b62;
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>⚠️ Reset Database</h1>
        </div>
        
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="warning">
            <strong>⚠️ Warning:</strong> This will delete all existing data including users, folders, and files. This action cannot be undone!
        </div>
        
        <p>This tool will reset your database to fix the foreign key constraint error. It will:</p>
        <ul>
            <li>Delete all existing tables and data</li>
            <li>Recreate the database structure</li>
            <li>Add the admin user (admin/admin123)</li>
            <li>Create default folders</li>
        </ul>
        
        <form method="POST" onsubmit="return confirm('Are you sure you want to reset the database? This will delete all data!')">
            <button type="submit" name="reset" class="btn">Reset Database</button>
            <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</body>
</html>
