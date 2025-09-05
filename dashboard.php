<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit();
}

// Get current folder ID from URL parameter
$current_folder_id = isset($_GET['folder']) ? (int)$_GET['folder'] : null;

// Get filter parameters
$filter_year = isset($_GET['filter_year']) ? $_GET['filter_year'] : '';
$filter_month = isset($_GET['filter_month']) ? $_GET['filter_month'] : '';

// Handle success/error messages
$success_message = '';
$error_message = '';
if (isset($_GET['upload']) && $_GET['upload'] == 'success') {
    $success_message = 'File uploaded successfully!';
}
if (isset($_GET['success'])) {
    $success_message = htmlspecialchars($_GET['success']);
}
if (isset($_GET['error'])) {
    $error_message = htmlspecialchars($_GET['error']);
}

// Initialize database connection
$database = new Database();
$db = $database->getConnection();

// Handle folder creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'create_folder') {
        $folder_name = trim($_POST['folder_name']);
        if (!empty($folder_name)) {
            try {
                // Check if database connection exists
                if (!$db) {
                    $error_message = "Database connection failed.";
                } else {
                    // First, verify that the user exists in the database
                    $user_check_query = "SELECT id FROM users WHERE id = :user_id";
                    $user_stmt = $db->prepare($user_check_query);
                    $user_stmt->bindParam(':user_id', $_SESSION['user_id']);
                    $user_stmt->execute();
                    
                    if ($user_stmt->rowCount() == 0) {
                        $error_message = "User not found in database. Please log out and log back in.";
                    } else {
                        if ($current_folder_id === null) {
                            $query = "INSERT INTO folders (folder_name, parent_folder_id, created_by) VALUES (:name, NULL, :user)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':name', $folder_name);
                            $stmt->bindParam(':user', $_SESSION['user_id']);
                        } else {
                            $query = "INSERT INTO folders (folder_name, parent_folder_id, created_by) VALUES (:name, :parent, :user)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':name', $folder_name);
                            $stmt->bindParam(':parent', $current_folder_id);
                            $stmt->bindParam(':user', $_SESSION['user_id']);
                        }
                        
                        if ($stmt->execute()) {
                            $redirect_url = $current_folder_id === null ? 'dashboard.php' : 'dashboard.php?folder=' . $current_folder_id;
                            header('Location: ' . $redirect_url . '&success=Folder created successfully!');
                            exit();
                        } else {
                            $error_message = "Failed to execute folder creation query.";
                        }
                    }
                }
            } catch (Exception $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        } else {
            $error_message = "Please enter a folder name.";
        }
    }
}

// Get folders in current directory
$folders = [];
$files = [];

try {
    // Get folders
    if ($current_folder_id === null) {
        $query = "SELECT * FROM folders WHERE parent_folder_id IS NULL";
        
        // Add date filters if provided
        if (!empty($filter_year)) {
            $query .= " AND YEAR(created_at) = :filter_year";
        }
        if (!empty($filter_month)) {
            $query .= " AND MONTH(created_at) = :filter_month";
        }
        
        $query .= " ORDER BY folder_name";
        $stmt = $db->prepare($query);
        
        // Bind filter parameters if provided
        if (!empty($filter_year)) {
            $stmt->bindParam(':filter_year', $filter_year);
        }
        if (!empty($filter_month)) {
            $stmt->bindParam(':filter_month', $filter_month);
        }
    } else {
        $query = "SELECT * FROM folders WHERE parent_folder_id = :parent";
        
        // Add date filters if provided
        if (!empty($filter_year)) {
            $query .= " AND YEAR(created_at) = :filter_year";
        }
        if (!empty($filter_month)) {
            $query .= " AND MONTH(created_at) = :filter_month";
        }
        
        $query .= " ORDER BY folder_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':parent', $current_folder_id);
        
        // Bind filter parameters if provided
        if (!empty($filter_year)) {
            $stmt->bindParam(':filter_year', $filter_year);
        }
        if (!empty($filter_month)) {
            $stmt->bindParam(':filter_month', $filter_month);
        }
    }
    $stmt->execute();
    $folders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get files
    if ($current_folder_id === null) {
        $query = "SELECT * FROM files WHERE folder_id IS NULL ORDER BY file_name";
        $stmt = $db->prepare($query);
    } else {
        $query = "SELECT * FROM files WHERE folder_id = :folder ORDER BY file_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':folder', $current_folder_id);
    }
    $stmt->execute();
    $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    $error_message = "Failed to load folders and files.";
}

// Get breadcrumb navigation
$breadcrumbs = [];
if ($current_folder_id !== null && $current_folder_id > 0) {
    $folder_id = $current_folder_id;
    while ($folder_id !== null && $folder_id > 0) {
        $query = "SELECT id, folder_name, parent_folder_id FROM folders WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $folder_id);
        $stmt->execute();
        $folder = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($folder) {
            array_unshift($breadcrumbs, $folder);
            $folder_id = $folder['parent_folder_id'];
        } else {
            break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>File Manager - AQA Office</title>
    <link rel="icon" href="uploads/DMSF_Logo.png" type="image/png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
        }

        .header {
            background: #186098;
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header h1 {
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logout-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 8px 16px;
            border-radius: 5px;
            text-decoration: none;
            transition: background 0.3s ease;
            min-width: 80px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            box-sizing: border-box;
        }

        .logout-btn:hover {
            background: rgba(255,255,255,0.3);
        }

        .toolbar {
            background: white;
            padding: 1rem 2rem;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .filter-controls {
            display: flex;
            gap: 10px;
            align-items: center;
            margin: 0 auto;
        }
        
        .filter-select {
            padding: 6px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: white;
            font-size: 14px;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .breadcrumb a {
            color: #186098;
            text-decoration: none;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            transition: background 0.2s;
        }

        .breadcrumb a:hover {
            background: #f0f0f0;
        }

        .breadcrumb .separator {
            color: #666;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
        }

        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            min-height: 44px;
            min-width: 44px;
        }
        
        .btn:focus {
            outline: 2px solid #186098;
            outline-offset: 2px;
        }
        
        .btn:focus-visible {
            outline: 2px solid #186098;
            outline-offset: 2px;
        }

        .btn-primary {
            background: #186098;
            color: white;
        }

        .btn-primary:hover {
            background: #0f4a6b;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #545b62;
        }

        .btn.danger {
            background: #dc3545;
            color: white;
        }

        .btn.danger:hover {
            background: #c82333;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .file-grid {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-top: 2rem;
        }

        .file-item {
            background: white;
            border-radius: 8px;
            padding: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.2s;
            cursor: pointer;
            border: 2px solid transparent;
            position: relative;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .file-item:focus {
            outline: 2px solid #186098;
            outline-offset: 2px;
        }
        
        .file-item:focus-visible {
            outline: 2px solid #186098;
            outline-offset: 2px;
        }

        .file-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            border-color: #186098;
        }

        .file-icon {
            font-size: 2.5rem;
            flex-shrink: 0;
        }

        .folder-icon {
            color: #ffc107;
        }

        .file-icon {
            color: #6c757d;
        }

        .file-name {
            font-weight: 500;
            color: #333;
            word-break: break-word;
            flex-grow: 1;
        }

        .file-meta {
            font-size: 0.8rem;
            color: #666;
            flex-shrink: 0;
            width: 100px;
            text-align: right;
        }
        
        /* Folder Rearrangement Styles */
        .folder-actions {
            display: none; /* Initially hidden */
            gap: 5px;
            flex-shrink: 0;
        }
        
        .rearrange-mode .folder-actions {
            display: flex; /* Show when in rearrange mode */
        }
        
        .folder-action-btn {
            background: rgba(255,255,255,0.9);
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 4px 8px;
            cursor: pointer;
            font-size: 14px;
            color: #333;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .folder-action-btn:hover {
            background: #186098;
            color: white;
            border-color: #186098;
        }
        
        .folder-action-btn.move-up:hover {
            background: #28a745;
            border-color: #28a745;
        }
        
        .folder-action-btn.move-down:hover {
            background: #17a2b8;
            border-color: #17a2b8;
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: #666;
        }

        .empty-state .icon {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: #ccc;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: white;
            margin: 15% auto;
            padding: 2rem;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-header h3 {
            color: #333;
        }

        .close {
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }

        .close:hover {
            color: #000;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }

        .form-group input {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 1rem;
        }

        .form-group input:focus {
            outline: none;
            border-color: #186098;
        }

        .modal-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 1rem;
            border-left: 4px solid #c33;
            font-size: 0.9rem;
        }

        .success-message {
            background: #efe;
            color: #3c3;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 1rem;
            border-left: 4px solid #3c3;
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }

            .header h1 {
                font-size: 1.2rem;
            }
            
            .logout-btn {
                min-width: 70px;
                height: 32px;
                font-size: 0.8rem;
                padding: 6px 12px;
            }

            .user-info {
                flex-direction: column;
                gap: 0.5rem;
            }

            .toolbar {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }

            .breadcrumb {
                flex-wrap: wrap;
                justify-content: center;
            }

            .action-buttons {
                flex-wrap: wrap;
                justify-content: center;
                gap: 0.5rem;
            }

            .btn {
                padding: 0.6rem 1rem;
                font-size: 0.9rem;
                min-width: 120px;
            }

            .container {
                padding: 1rem;
            }

            .file-grid {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
                gap: 1rem;
            }

            .file-item {
                padding: 1rem;
                min-height: 120px;
            }

            .file-icon {
                font-size: 2.5rem;
                margin-bottom: 0.5rem;
            }

            .file-name {
                font-size: 0.9rem;
                line-height: 1.3;
            }

            .file-meta {
                font-size: 0.75rem;
            }

            .file-actions {
                position: static;
                display: flex;
                justify-content: center;
                margin-top: 0.5rem;
                gap: 0.25rem;
                align-items: center;
            }

            .file-action-btn {
                padding: 4px 8px;
                font-size: 10px;
                min-width: 60px;
                height: 28px;
            }

            .file-checkbox {
                position: static;
                margin-bottom: 0.5rem;
            }

            .bulk-actions {
                flex-direction: column;
                gap: 0.5rem;
                text-align: center;
            }

            .bulk-actions .btn {
                width: 100%;
                max-width: 200px;
            }

            .modal-content {
                width: 95%;
                margin: 10% auto;
                padding: 1.5rem;
            }

            .preview-modal {
                max-width: 95vw;
                max-height: 95vh;
                margin: 2% auto;
            }

            .preview-content {
                max-height: 75vh;
                padding: 0.5rem;
            }

            .preview-content img {
                max-height: 50vh;
                padding: 5px;
            }

            .preview-actions {
                flex-direction: column;
                gap: 0.5rem;
            }

            .context-menu {
                min-width: 120px;
                font-size: 0.9rem;
            }

            .context-menu-item {
                padding: 8px 12px;
            }
        }

        @media (max-width: 480px) {
            .header {
                padding: 0.75rem;
            }

            .container {
                padding: 0.75rem;
            }

            .file-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
                gap: 0.75rem;
            }

            .file-item {
                padding: 0.75rem;
                min-height: 100px;
            }

            .file-icon {
                font-size: 2rem;
            }

            .file-name {
                font-size: 0.8rem;
            }

            .file-meta {
                font-size: 0.7rem;
            }

            .btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.8rem;
                min-width: 100px;
            }

            .modal-content {
                padding: 1rem;
            }

            .form-group input,
            .form-group textarea {
                padding: 0.5rem;
                font-size: 0.9rem;
            }
        }

        .login-logo {
            width: 50px;
            height: 50px;
            margin-bottom: 0rem;
        }

        /* File Management Styles */
        .file-item {
            position: relative;
        }

        .file-item.selected {
            border-color: #186098;
            background: #f0f8ff;
        }

        .file-checkbox {
            position: absolute;
            top: 10px;
            left: 10px;
            width: 18px;
            height: 18px;
            z-index: 10;
        }

        .file-actions {
            position: absolute;
            top: 10px;
            right: 10px;
            display: none;
            gap: 5px;
            align-items: center;
        }

        .file-item:hover .file-actions {
            display: none;
        }

        .file-action-btn {
            background: rgba(255,255,255,0.9);
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 6px 12px;
            cursor: pointer;
            font-size: 12px;
            color: #333;
            text-decoration: none;
            transition: all 0.2s;
            min-width: 70px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .file-action-btn:hover {
            background: #186098;
            color: white;
            border-color: #186098;
        }

        .bulk-actions {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            display: none;
            align-items: center;
            gap: 1rem;
        }

        .bulk-actions.show {
            display: flex;
        }

        .bulk-actions .selected-count {
            font-weight: 500;
            color: #186098;
        }

        .context-menu {
            position: fixed;
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 1000;
            display: none;
            min-width: 150px;
        }

        .context-menu-item {
            padding: 10px 15px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.2s;
        }

        .context-menu-item:last-child {
            border-bottom: none;
        }

        .context-menu-item:hover {
            background: #f8f9fa;
        }

        .context-menu-item.danger {
            color: #dc3545;
        }

        .context-menu-item.danger:hover {
            background: #f8d7da;
        }

        /* Folder selection modal */
        .folder-select-modal {
            display: none;
        }

        .folder-tree {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 10px;
        }

        .folder-item {
            padding: 5px 10px;
            cursor: pointer;
            border-radius: 4px;
            margin: 2px 0;
            transition: background 0.2s;
        }

        .folder-item:hover {
            background: #f0f0f0;
        }

        .folder-item.selected {
            background: #186098;
            color: white;
        }

        .folder-item.has-children {
            font-weight: 500;
        }

        .folder-children {
            margin-left: 20px;
        }

        /* File Preview Modal Styles */
        .preview-modal {
            max-width: 90vw;
            max-height: 90vh;
            width: auto;
            height: auto;
            margin: 5% auto;
        }

        .preview-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .preview-modal .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e0e0e0;
        }

        .preview-modal .modal-header h3 {
            margin: 0;
            color: #333;
            font-size: 1.2rem;
        }

        .preview-content {
            max-height: 70vh;
            overflow: auto;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 6px;
        }

        .preview-content img {
            max-width: 100%;
            max-height: 60vh;
            object-fit: contain;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            display: block;
            margin: 0 auto;
            background: #fff;
            padding: 10px;
        }

        .preview-content pre {
            background: #fff;
            padding: 1rem;
            border-radius: 6px;
            border: 1px solid #e0e0e0;
            overflow: auto;
            max-height: 60vh;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            line-height: 1.4;
        }

        .preview-content .pdf-preview {
            width: 100%;
            height: 60vh;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
        }

        .preview-content .unsupported-file {
            text-align: center;
            padding: 2rem;
            color: #666;
        }

        .preview-content .unsupported-file .icon {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: #ccc;
        }

        .preview-content .file-info {
            background: #fff;
            padding: 1rem;
            border-radius: 6px;
            border: 1px solid #e0e0e0;
            margin-bottom: 1rem;
        }

        .preview-content .file-info h4 {
            margin: 0 0 0.5rem 0;
            color: #333;
        }

        .preview-content .file-info p {
            margin: 0.25rem 0;
            color: #666;
            font-size: 0.9rem;
        }

        .loading {
            text-align: center;
            padding: 2rem;
            color: #666;
        }

        .loading::after {
            content: '';
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #186098;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-left: 10px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
    </style>
</head>
<body>
    <div class="header">
        <img src="uploads/DMSF_Logo.png" alt="AQA Logo" class="login-logo">
        <div class="user-info">
            <span>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            <a href="?logout=1" class="logout-btn">Logout</a>
        </div>
    </div>

    <div class="toolbar">
        <div class="breadcrumb">
            <a href="dashboard.php">🏠 Home</a>
            <?php foreach ($breadcrumbs as $breadcrumb): ?>
                <span class="separator">›</span>
                <a href="dashboard.php?folder=<?php echo $breadcrumb['id']; ?>">
                    <?php echo htmlspecialchars($breadcrumb['folder_name']); ?>
                </a>
            <?php endforeach; ?>
        </div>
        
        <div class="filter-controls">
            <!-- Year filter -->
            <select id="filterYear" onchange="filterFolders()" class="filter-select">
                <option value="" <?php echo $filter_year === '' ? 'selected' : ''; ?>>All Years</option>
                <?php
                // Get available years from folders
                $years_query = "SELECT DISTINCT YEAR(created_at) as year FROM folders ORDER BY year DESC";
                $years_stmt = $db->prepare($years_query);
                $years_stmt->execute();
                $years = $years_stmt->fetchAll(PDO::FETCH_COLUMN);
                
                foreach ($years as $year): ?>
                    <option value="<?php echo $year; ?>" <?php echo $filter_year == $year ? 'selected' : ''; ?>>
                        <?php echo $year; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <!-- Month filter -->
            <select id="filterMonth" onchange="filterFolders()" class="filter-select">
                <option value="" <?php echo $filter_month === '' ? 'selected' : ''; ?>>All Months</option>
                <?php
                $months = [
                    '1' => 'January',
                    '2' => 'February',
                    '3' => 'March',
                    '4' => 'April',
                    '5' => 'May',
                    '6' => 'June',
                    '7' => 'July',
                    '8' => 'August',
                    '9' => 'September',
                    '10' => 'October',
                    '11' => 'November',
                    '12' => 'December'
                ];
                
                foreach ($months as $num => $name): ?>
                    <option value="<?php echo $num; ?>" <?php echo $filter_month == $num ? 'selected' : ''; ?>>
                        <?php echo $name; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="action-buttons">
            <a href="inventory.php" class="btn btn-secondary" aria-label="Go to Equipment Inventory">📦 Inventory</a>
            <button class="btn btn-primary" onclick="openCreateFolderModal()" aria-label="Create new folder">
                📁 New Folder
            </button>
            <button class="btn btn-secondary" onclick="openUploadModal()" aria-label="Upload new file">
                📄 Upload File
            </button>
            <button id="rearrangeBtn" class="btn btn-secondary" onclick="toggleRearrangeMode()" aria-label="Toggle folder rearrangement mode">
                🔄 Rearrange Folders
            </button>
        </div>
    </div>

    <div class="container">
        <?php if (!empty($success_message)): ?>
            <div class="success-message">
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <!-- Bulk Actions Toolbar -->
        <div id="bulkActions" class="bulk-actions">
            <span class="selected-count" id="selectedCount">0 files selected</span>
            <button class="btn btn-secondary" onclick="bulkMove()">📁 Move</button>
            <button class="btn btn-secondary" onclick="bulkCopy()">📋 Copy</button>
            <button class="btn btn-secondary danger" onclick="bulkDelete()">🗑️ Delete</button>
            <button class="btn btn-secondary" onclick="clearSelection()">✕ Clear Selection</button>
        </div>

        <?php if (empty($folders) && empty($files)): ?>
            <div class="empty-state">
                <div class="icon">📁</div>
                <h3>This folder is empty</h3>
                <p>Create a new folder or upload files to get started</p>
            </div>
        <?php else: ?>
            <div class="file-grid">
                <?php foreach ($folders as $folder): ?>
                    <div class="file-item" data-folder-id="<?php echo $folder['id']; ?>" data-folder-name="<?php echo htmlspecialchars($folder['folder_name']); ?>">
                        <div class="file-icon folder-icon">📁</div>
                        <div class="file-name"><?php echo htmlspecialchars($folder['folder_name']); ?></div>
                        <div class="file-meta">Folder</div>
                        <div class="folder-actions">
                            <button class="folder-action-btn move-up" onclick="event.stopPropagation(); moveFolderUp(this)" title="Move Up">↑</button>
                            <button class="folder-action-btn move-down" onclick="event.stopPropagation(); moveFolderDown(this)" title="Move Down">↓</button>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php foreach ($files as $file): ?>
                    <div class="file-item" data-file-id="<?php echo $file['id']; ?>" onclick="handleFileClick(event, <?php echo $file['id']; ?>)" oncontextmenu="showFileContextMenu(event, <?php echo $file['id']; ?>); return false;">
                        <input type="checkbox" class="file-checkbox" onchange="toggleFileSelection(<?php echo $file['id']; ?>, this.checked)">
                        <div class="file-actions">
                            <button class="file-action-btn" onclick="event.stopPropagation(); previewFile(<?php echo $file['id']; ?>)" title="Preview">👁️</button>
                            <button class="file-action-btn" onclick="event.stopPropagation(); copyFile(<?php echo $file['id']; ?>)" title="Copy">📋</button>
                            <button class="file-action-btn" onclick="event.stopPropagation(); moveFile(<?php echo $file['id']; ?>)" title="Move">📁</button>
                            <button class="file-action-btn danger" onclick="event.stopPropagation(); deleteFile(<?php echo $file['id']; ?>)" title="Delete">🗑️</button>
                        </div>
                        <div class="file-icon">📄</div>
                        <div class="file-name"><?php echo htmlspecialchars($file['original_name']); ?></div>
                        <div class="file-meta"><?php echo date('M j, Y', strtotime($file['created_at'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Create Folder Modal -->
    <div id="createFolderModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Create New Folder</h3>
                <span class="close" onclick="closeCreateFolderModal()">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="create_folder">
                <div class="form-group">
                    <label for="folder_name">Folder Name</label>
                    <input type="text" id="folder_name" name="folder_name" required 
                           placeholder="Enter folder name">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeCreateFolderModal()">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">
                        Create Folder
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Upload File Modal -->
    <div id="uploadModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Upload File</h3>
                <span class="close" onclick="closeUploadModal()">&times;</span>
            </div>
            <form method="POST" action="upload.php" enctype="multipart/form-data">
                <input type="hidden" name="folder_id" value="<?php echo $current_folder_id; ?>">
                <div class="form-group">
                    <label for="file_upload">Select File</label>
                    <input type="file" id="file_upload" name="file_upload" required>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeUploadModal()">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">
                        Upload File
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Folder Selection Modal -->
    <div id="folderSelectModal" class="modal folder-select-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="folderSelectTitle">Select Destination Folder</h3>
                <span class="close" onclick="closeFolderSelectModal()">&times;</span>
            </div>
            <div class="folder-tree" id="folderTree">
                <!-- Folder tree will be populated by JavaScript -->
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeFolderSelectModal()">
                    Cancel
                </button>
                <button type="button" class="btn btn-primary" id="confirmFolderAction" onclick="confirmFolderAction()">
                    Confirm
                </button>
            </div>
        </div>
    </div>

    <!-- Context Menu -->
    <div id="contextMenu" class="context-menu">
        <div class="context-menu-item" onclick="contextPreview()">👁️ Preview</div>
        <div class="context-menu-item" onclick="contextCopy()">📋 Copy</div>
        <div class="context-menu-item" onclick="contextMove()">📁 Move</div>
        <div class="context-menu-item danger" onclick="contextDelete()">🗑️ Delete</div>
    </div>

    <!-- Password Confirmation Modal -->
    <div id="passwordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="passwordModalTitle">Confirm Action</h3>
                <span class="close" onclick="closePasswordModal()">&times;</span>
            </div>
            <div class="form-group">
                <label for="confirmPassword">Enter your password to confirm this action:</label>
                <input type="password" id="confirmPassword" name="confirmPassword" required 
                       placeholder="Enter your password">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closePasswordModal()">
                    Cancel
                </button>
                <button type="button" class="btn btn-primary" id="confirmPasswordBtn" onclick="confirmPasswordAction()">
                    Confirm
                </button>
            </div>
        </div>
    </div>

    <!-- File Preview Modal -->
    <div id="filePreviewModal" class="modal">
        <div class="modal-content preview-modal">
            <div class="modal-header">
                <h3 id="previewModalTitle">File Preview</h3>
                <div class="preview-actions">
                    <button class="btn btn-secondary" onclick="downloadPreviewFile()" id="downloadPreviewBtn">⬇️ Download</button>
                    <span class="close" onclick="closeFilePreviewModal()">&times;</span>
                </div>
            </div>
            <div class="preview-content" id="previewContent">
                <div class="loading">Loading preview...</div>
            </div>
        </div>
    </div>

    <script>
        function openCreateFolderModal() {
            document.getElementById('createFolderModal').style.display = 'block';
        }

        function closeCreateFolderModal() {
            document.getElementById('createFolderModal').style.display = 'none';
        }

        function openUploadModal() {
            document.getElementById('uploadModal').style.display = 'block';
        }

        function closeUploadModal() {
            document.getElementById('uploadModal').style.display = 'none';
        }

        function downloadFile(fileId) {
            window.location.href = 'download.php?id=' + fileId;
        }

        // File Preview Functions
        let currentPreviewFileId = null;

        function previewFile(fileId) {
            currentPreviewFileId = fileId;
            openFilePreviewModal();
            loadFilePreview(fileId);
        }

        function openFilePreviewModal() {
            document.getElementById('filePreviewModal').style.display = 'block';
        }

        function closeFilePreviewModal() {
            document.getElementById('filePreviewModal').style.display = 'none';
            currentPreviewFileId = null;
        }

        function downloadPreviewFile() {
            if (currentPreviewFileId) {
                downloadFile(currentPreviewFileId);
            }
        }

        function loadFilePreview(fileId) {
            const previewContent = document.getElementById('previewContent');
            previewContent.innerHTML = '<div class="loading">Loading preview...</div>';

            fetch('file_preview.php?id=' + fileId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayPreview(data);
                    } else {
                        previewContent.innerHTML = `
                            <div class="unsupported-file">
                                <div class="icon">❌</div>
                                <h3>Preview Not Available</h3>
                                <p>${data.error || 'Unable to preview this file type.'}</p>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    previewContent.innerHTML = `
                        <div class="unsupported-file">
                            <div class="icon">❌</div>
                            <h3>Error Loading Preview</h3>
                            <p>Failed to load file preview: ${error.message}</p>
                        </div>
                    `;
                });
        }

        function displayPreview(data) {
            const previewContent = document.getElementById('previewContent');
            const modalTitle = document.getElementById('previewModalTitle');
            
            modalTitle.textContent = data.file_name;

            let content = `
                <div class="file-info">
                    <h4>${data.file_name}</h4>
                    <p><strong>Type:</strong> ${data.file_type || 'Unknown'}</p>
                    <p><strong>Size:</strong> ${formatFileSize(data.file_size)}</p>
                    <p><strong>Uploaded:</strong> ${new Date(data.created_at).toLocaleDateString()}</p>
                </div>
            `;

            switch (data.preview_type) {
                case 'image':
                    content += `<img src="${data.preview_url}" alt="${data.file_name}" />`;
                    break;
                case 'text':
                    content += `<pre>${escapeHtml(data.content)}</pre>`;
                    break;
                case 'pdf':
                    content += `<iframe src="${data.preview_url}" class="pdf-preview"></iframe>`;
                    break;
                case 'unsupported':
                    content += `
                        <div class="unsupported-file">
                            <div class="icon">📄</div>
                            <h3>Preview Not Available</h3>
                            <p>This file type cannot be previewed. Click download to view the file.</p>
                        </div>
                    `;
                    break;
                default:
                    content += `
                        <div class="unsupported-file">
                            <div class="icon">❓</div>
                            <h3>Unknown File Type</h3>
                            <p>Unable to determine how to preview this file.</p>
                        </div>
                    `;
            }

            previewContent.innerHTML = content;
        }

        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // File Management Variables
        let selectedFiles = new Set();
        let currentAction = '';
        let currentFileId = null;
        let selectedFolderId = null;
        let pendingAction = null; // Store action details for password confirmation

        // File Selection Functions
        function handleFileClick(event, fileId) {
            if (event.target.type === 'checkbox' || event.target.classList.contains('file-action-btn')) {
                return;
            }
            previewFile(fileId);
        }

        function toggleFileSelection(fileId, checked) {
            if (checked) {
                selectedFiles.add(fileId);
                document.querySelector(`[data-file-id="${fileId}"]`).classList.add('selected');
            } else {
                selectedFiles.delete(fileId);
                document.querySelector(`[data-file-id="${fileId}"]`).classList.remove('selected');
            }
            updateBulkActions();
        }

        function updateBulkActions() {
            const count = selectedFiles.size;
            const bulkActions = document.getElementById('bulkActions');
            const selectedCount = document.getElementById('selectedCount');
            
            if (count > 0) {
                bulkActions.classList.add('show');
                selectedCount.textContent = `${count} file${count > 1 ? 's' : ''} selected`;
            } else {
                bulkActions.classList.remove('show');
            }
        }

        function clearSelection() {
            selectedFiles.clear();
            document.querySelectorAll('.file-item').forEach(item => {
                item.classList.remove('selected');
                const checkbox = item.querySelector('.file-checkbox');
                if (checkbox) checkbox.checked = false;
            });
            updateBulkActions();
        }

        // Individual File Actions
        function copyFile(fileId) {
            pendingAction = {
                type: 'copy',
                fileId: fileId,
                message: 'Copy File'
            };
            openPasswordModal('Copy File');
        }

        function moveFile(fileId) {
            pendingAction = {
                type: 'move',
                fileId: fileId,
                message: 'Move File'
            };
            openPasswordModal('Move File');
        }

        function deleteFile(fileId) {
            pendingAction = {
                type: 'delete',
                fileId: fileId,
                message: 'Delete File'
            };
            openPasswordModal('Delete File');
        }

        // Bulk Actions
        function bulkCopy() {
            if (selectedFiles.size === 0) return;
            pendingAction = {
                type: 'bulk_copy',
                fileIds: Array.from(selectedFiles),
                message: 'Copy Files'
            };
            openPasswordModal('Copy Files');
        }

        function bulkMove() {
            if (selectedFiles.size === 0) return;
            pendingAction = {
                type: 'bulk_move',
                fileIds: Array.from(selectedFiles),
                message: 'Move Files'
            };
            openPasswordModal('Move Files');
        }

        function bulkDelete() {
            if (selectedFiles.size === 0) return;
            pendingAction = {
                type: 'bulk_delete',
                fileIds: Array.from(selectedFiles),
                message: 'Delete Files'
            };
            openPasswordModal('Delete Files');
        }

        // Folder Selection Modal
        function openFolderSelectModal(title) {
            document.getElementById('folderSelectTitle').textContent = title;
            document.getElementById('folderSelectModal').style.display = 'block';
            loadFolderTree();
        }

        function closeFolderSelectModal() {
            document.getElementById('folderSelectModal').style.display = 'none';
            selectedFolderId = null;
            currentAction = '';
            currentFileId = null;
        }

        function loadFolderTree() {
            const folderTree = document.getElementById('folderTree');
            folderTree.innerHTML = '<div class="folder-item" onclick="selectFolder(null)">📁 Root (Current Location)</div>';
            
            // Load folders via AJAX
            fetch('get_folders.php')
                .then(response => response.json())
                .then(folders => {
                    folders.forEach(folder => {
                        const folderItem = document.createElement('div');
                        folderItem.className = 'folder-item';
                        folderItem.innerHTML = `📁 ${folder.folder_name}`;
                        folderItem.onclick = () => selectFolder(folder.id);
                        folderTree.appendChild(folderItem);
                    });
                })
                .catch(error => {
                    console.error('Error loading folders:', error);
                });
        }

        function selectFolder(folderId) {
            selectedFolderId = folderId;
            document.querySelectorAll('.folder-item').forEach(item => {
                item.classList.remove('selected');
            });
            event.target.classList.add('selected');
        }

        function confirmFolderAction() {
            if (currentFileId) {
                // Single file action
                performFileAction(currentAction, currentFileId, selectedFolderId);
            } else {
                // Bulk action
                selectedFiles.forEach(fileId => {
                    performFileAction(currentAction, fileId, selectedFolderId);
                });
                clearSelection();
            }
            closeFolderSelectModal();
        }

        // Password Confirmation Modal Functions
        function openPasswordModal(title) {
            document.getElementById('passwordModalTitle').textContent = `Confirm ${title}`;
            document.getElementById('passwordModal').style.display = 'block';
            document.getElementById('confirmPassword').value = '';
            document.getElementById('confirmPassword').focus();
            
            // Add Enter key listener
            document.getElementById('confirmPassword').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    confirmPasswordAction();
                }
            });
        }

        function closePasswordModal() {
            document.getElementById('passwordModal').style.display = 'none';
            pendingAction = null;
        }

        function confirmPasswordAction() {
            const password = document.getElementById('confirmPassword').value;
            if (!password) {
                alert('Please enter your password.');
                return;
            }

            if (!pendingAction) {
                alert('No action pending.');
                return;
            }

            // Verify password first
            verifyPassword(password)
                .then(isValid => {
                    if (isValid) {
                        executePendingAction();
                    } else {
                        alert('Invalid password. Please try again.');
                        document.getElementById('confirmPassword').value = '';
                        document.getElementById('confirmPassword').focus();
                    }
                })
                .catch(error => {
                    alert('Error verifying password: ' + error.message);
                });
        }

        function verifyPassword(password) {
            return fetch('verify_password.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'password=' + encodeURIComponent(password)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    return true;
                } else {
                    return false;
                }
            });
        }

        function executePendingAction() {
            if (!pendingAction) return;

            switch (pendingAction.type) {
                case 'copy':
                    currentAction = 'copy';
                    currentFileId = pendingAction.fileId;
                    closePasswordModal();
                    openFolderSelectModal('Copy File');
                    break;
                    
                case 'move':
                    currentAction = 'move';
                    currentFileId = pendingAction.fileId;
                    closePasswordModal();
                    openFolderSelectModal('Move File');
                    break;
                    
                case 'delete':
                    performFileAction('delete', pendingAction.fileId, null);
                    closePasswordModal();
                    break;
                    
                case 'bulk_copy':
                    currentAction = 'copy';
                    closePasswordModal();
                    openFolderSelectModal('Copy Files');
                    break;
                    
                case 'bulk_move':
                    currentAction = 'move';
                    closePasswordModal();
                    openFolderSelectModal('Move Files');
                    break;
                    
                case 'bulk_delete':
                    pendingAction.fileIds.forEach(fileId => {
                        performFileAction('delete', fileId, null);
                    });
                    clearSelection();
                    closePasswordModal();
                    break;
            }
        }

        // Perform File Action
        function performFileAction(action, fileId, folderId) {
            const formData = new FormData();
            formData.append('action', action);
            formData.append('file_id', fileId);
            if (folderId !== null) {
                formData.append('folder_id', folderId);
            }
            
            // Add password for destructive operations
            if (['delete', 'move', 'copy'].includes(action)) {
                const password = document.getElementById('confirmPassword').value;
                formData.append('password', password);
            }

            fetch('file_management.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (response.ok) {
                    location.reload();
                } else {
                    throw new Error('Action failed');
                }
            })
            .catch(error => {
                alert('Error performing action: ' + error.message);
            });
        }

        // Context Menu Functions
        function showContextMenu(event, fileId) {
            event.preventDefault();
            currentFileId = fileId;
            const contextMenu = document.getElementById('contextMenu');
            contextMenu.style.display = 'block';
            contextMenu.style.left = event.pageX + 'px';
            contextMenu.style.top = event.pageY + 'px';
        }

        function hideContextMenu() {
            document.getElementById('contextMenu').style.display = 'none';
        }

        function showFileContextMenu(event, fileId) {
            event.preventDefault();
            currentFileId = fileId;
            const contextMenu = document.getElementById('contextMenu');
            contextMenu.style.display = 'block';
            contextMenu.style.left = event.pageX + 'px';
            contextMenu.style.top = event.pageY + 'px';
        }

        function contextPreview() {
            previewFile(currentFileId);
            hideContextMenu();
        }

        function contextCopy() {
            copyFile(currentFileId);
            hideContextMenu();
        }

        function contextMove() {
            moveFile(currentFileId);
            hideContextMenu();
        }

        function contextDelete() {
            deleteFile(currentFileId);
            hideContextMenu();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const createModal = document.getElementById('createFolderModal');
            const uploadModal = document.getElementById('uploadModal');
            const folderSelectModal = document.getElementById('folderSelectModal');
            const passwordModal = document.getElementById('passwordModal');
            const filePreviewModal = document.getElementById('filePreviewModal');
            const contextMenu = document.getElementById('contextMenu');
            
            if (event.target == createModal) {
                closeCreateFolderModal();
            }
            if (event.target == uploadModal) {
                closeUploadModal();
            }
            if (event.target == folderSelectModal) {
                closeFolderSelectModal();
            }
            if (event.target == passwordModal) {
                closePasswordModal();
            }
            if (event.target == filePreviewModal) {
                closeFilePreviewModal();
            }
            if (!event.target.closest('.context-menu')) {
                hideContextMenu();
            }
        }

        // Add right-click context menu to file items
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.file-item').forEach(item => {
                item.addEventListener('contextmenu', function(event) {
                    const fileId = this.getAttribute('data-file-id');
                    if (fileId) {
                        showContextMenu(event, fileId);
                    }
                });
            });
        });

        // Keyboard shortcuts are handled by the event listener above
        
        // Folder rearrangement functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Add click event to navigate to folder
            const folderItems = document.querySelectorAll('.file-item[data-folder-id]');
            
            folderItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    // Only navigate if we're not clicking a button
                    if (!e.target.closest('.folder-actions')) {
                        const folderId = this.getAttribute('data-folder-id');
                        location.href = 'dashboard.php?folder=' + folderId;
                    }
                });
            });
            
            // Load saved folder order
            loadFolderOrder();
        });
        
        // Function to move a folder up in the list
        function moveFolderUp(button) {
            const folderItem = button.closest('.file-item');
            const prevItem = folderItem.previousElementSibling;
            
            if (prevItem && prevItem.hasAttribute('data-folder-id')) {
                folderItem.parentNode.insertBefore(folderItem, prevItem);
                saveFolderOrder();
                
                // Add a brief highlight effect
                folderItem.style.backgroundColor = '#e6f7ff';
                setTimeout(() => {
                    folderItem.style.backgroundColor = '';
                }, 500);
            }
        }
        
        // Function to move a folder down in the list
        function moveFolderDown(button) {
            const folderItem = button.closest('.file-item');
            const nextItem = folderItem.nextElementSibling;
            
            if (nextItem && nextItem.hasAttribute('data-folder-id')) {
                folderItem.parentNode.insertBefore(nextItem, folderItem);
                saveFolderOrder();
                
                // Add a brief highlight effect
                folderItem.style.backgroundColor = '#e6f7ff';
                setTimeout(() => {
                    folderItem.style.backgroundColor = '';
                }, 500);
            }
        }
        
        // Function to toggle rearrangement mode
        function toggleRearrangeMode() {
            const fileGrid = document.querySelector('.file-grid');
            const rearrangeBtn = document.getElementById('rearrangeBtn');
            
            if (fileGrid.classList.contains('rearrange-mode')) {
                // Turn off rearrange mode
                fileGrid.classList.remove('rearrange-mode');
                rearrangeBtn.textContent = '🔄 Rearrange Folders';
                rearrangeBtn.classList.remove('btn-primary');
                rearrangeBtn.classList.add('btn-secondary');
            } else {
                // Turn on rearrange mode
                fileGrid.classList.add('rearrange-mode');
                rearrangeBtn.textContent = '✓ Done Rearranging';
                rearrangeBtn.classList.remove('btn-secondary');
                rearrangeBtn.classList.add('btn-primary');
            }
        }
        
        // Function to save folder order to localStorage
        function saveFolderOrder() {
                const folderItems = document.querySelectorAll('.file-item.draggable');
                const folderOrder = [];
                
                folderItems.forEach(item => {
                    folderOrder.push({
                        id: item.getAttribute('data-folder-id'),
                        name: item.getAttribute('data-folder-name')
                    });
                });
                
                // Save to localStorage
                const currentFolderId = new URLSearchParams(window.location.search).get('folder') || 'root';
                localStorage.setItem('folderOrder_' + currentFolderId, JSON.stringify(folderOrder));
                
                console.log('Folder order saved:', folderOrder);
            }
        
        // Function to load folder order from localStorage
        function loadFolderOrder() {
            const currentFolderId = new URLSearchParams(window.location.search).get('folder') || 'root';
            const savedOrder = localStorage.getItem('folderOrder_' + currentFolderId);
            
            if (savedOrder) {
                const folderOrder = JSON.parse(savedOrder);
                const fileGrid = document.querySelector('.file-grid');
                
                // Rearrange folders based on saved order
                folderOrder.forEach(folder => {
                    const folderItem = document.querySelector(`.file-item.draggable[data-folder-id="${folder.id}"]`);
                    if (folderItem) {
                        fileGrid.appendChild(folderItem);
                    }
                });
            }
        }
        
        // Load saved folder order when DOM is ready
        document.addEventListener('DOMContentLoaded', function() {
            loadFolderOrder();
        });
        
        // Keyboard shortcuts are handled by the main event listener above
        
        // Function to filter folders by date
        function filterFolders() {
            const filterYear = document.getElementById('filterYear').value;
            const filterMonth = document.getElementById('filterMonth').value;
            
            // Get current URL and folder parameter
            const url = new URL(window.location.href);
            
            // Update or remove filter parameters
            if (filterYear) {
                url.searchParams.set('filter_year', filterYear);
            } else {
                url.searchParams.delete('filter_year');
            }
            
            if (filterMonth) {
                url.searchParams.set('filter_month', filterMonth);
            } else {
                url.searchParams.delete('filter_month');
            }
            
            // Navigate to filtered URL
            window.location.href = url.toString();
        }
    </script>
</body>
</html>