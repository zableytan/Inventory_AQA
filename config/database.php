<?php
/**
 * Database Configuration for AQA Inventory System
 * Database: aqa_db
 */

class Database {
    private $host = 'localhost';
    private $db_name = 'aqa_db';
    private $username = 'root';  // Default XAMPP username
    private $password = '';      // Default XAMPP password (empty)
    private $charset = 'utf8mb4';
    private $conn;

    /**
     * Get database connection
     * @return PDO|null
     */
    public function getConnection() {
        $this->conn = null;

        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=" . $this->charset;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
            
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }

    /**
     * Test database connection
     * @return bool
     */
    public function testConnection() {
        try {
            $conn = $this->getConnection();
            if ($conn) {
                echo "Database connection successful!";
                return true;
            }
        } catch(Exception $e) {
            echo "Database connection failed: " . $e->getMessage();
        }
        return false;
    }
}

// Usage example:
// $database = new Database();
// $db = $database->getConnection();
?>
