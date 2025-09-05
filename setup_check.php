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

$checks = [];
$all_good = true;

// Check database connection
if ($db) {
    $checks[] = "✅ Database connection successful";
} else {
    $checks[] = "❌ Database connection failed";
    $all_good = false;
}

// Check if tables exist
if ($db) {
    try {
        $tables = ['users', 'folders', 'files'];
        foreach ($tables as $table) {
            $query = "SHOW TABLES LIKE '$table'";
            $stmt = $db->prepare($query);
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                $checks[] = "✅ Table '$table' exists";
            } else {
                $checks[] = "❌ Table '$table' does not exist";
                $all_good = false;
            }
        }
    } catch (Exception $e) {
        $checks[] = "❌ Error checking tables: " . $e->getMessage();
        $all_good = false;
    }
}

// Check if user exists
if ($db) {
    try {
        $query = "SELECT COUNT(*) as count FROM users";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result['count'] > 0) {
            $checks[] = "✅ Users table has data";
        } else {
            $checks[] = "❌ Users table is empty";
            $all_good = false;
        }
    } catch (Exception $e) {
        $checks[] = "❌ Error checking users: " . $e->getMessage();
        $all_good = false;
    }
}

// Check uploads directory
$upload_dir = 'uploads/files/';
if (file_exists($upload_dir)) {
    $checks[] = "✅ Uploads directory exists";
} else {
    $checks[] = "❌ Uploads directory does not exist";
    $all_good = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Check - AQA Office</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            margin: 0;
            padding: 2rem;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            background: #186098;
            color: white;
            padding: 1rem 2rem;
            margin: -2rem -2rem 2rem -2rem;
            border-radius: 10px 10px 0 0;
        }
        .check-item {
            padding: 0.5rem 0;
            border-bottom: 1px solid #eee;
        }
        .check-item:last-child {
            border-bottom: none;
        }
        .status {
            font-weight: bold;
            margin-bottom: 1rem;
            padding: 1rem;
            border-radius: 5px;
        }
        .status.good {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .status.bad {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .btn {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: #186098;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin-top: 1rem;
        }
        .btn:hover {
            background: #0f4a6b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔧 System Setup Check</h1>
        </div>
        
        <div class="status <?php echo $all_good ? 'good' : 'bad'; ?>">
            <?php if ($all_good): ?>
                ✅ All systems are working correctly!
            <?php else: ?>
                ❌ Some issues were found. Please fix them before using the system.
            <?php endif; ?>
        </div>
        
        <h3>System Checks:</h3>
        <?php foreach ($checks as $check): ?>
            <div class="check-item"><?php echo $check; ?></div>
        <?php endforeach; ?>
        
        <?php if (!$all_good): ?>
            <div style="margin-top: 2rem; padding: 1rem; background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 5px;">
                <h4>🔧 How to Fix:</h4>
                <ol>
                    <li><strong>Database Issues:</strong> Run the <code>database_setup.sql</code> file in phpMyAdmin</li>
                    <li><strong>Upload Directory:</strong> Create the <code>uploads/files/</code> directory manually</li>
                    <li><strong>Permissions:</strong> Make sure the uploads directory is writable (chmod 755)</li>
                </ol>
            </div>
        <?php endif; ?>
        
        <a href="dashboard.php" class="btn">← Back to Dashboard</a>
    </div>
</body>
</html>
