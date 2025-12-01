<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'tripgo_booking');

// API Keys (configure these with your actual keys)
define('GOOGLE_MAPS_API_KEY', 'YOUR_GOOGLE_MAPS_API_KEY');
define('STRIPE_SECRET_KEY', 'sk_test_your_stripe_secret_key');
define('STRIPE_PUBLISHABLE_KEY', 'pk_test_your_stripe_publishable_key');
define('PAYPAL_CLIENT_ID', 'your_paypal_client_id');
define('PAYPAL_CLIENT_SECRET', 'your_paypal_client_secret');

// Create connection
function getConnection() {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        return $pdo;
    } catch(PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        if (defined('DEBUG') && DEBUG) {
            die("Database connection failed: " . $e->getMessage());
        } else {
            die("Database connection failed. Please try again later.");
        }
    }
}

// Initialize database tables
function initializeDatabase() {
    try {
        $pdo = getConnection();
    } catch (Exception $e) {
        error_log("Failed to get database connection: " . $e->getMessage());
        return false;
    }
    
    try {
        // Users table (for both passengers and drivers)
        $sql = "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            user_type ENUM('passenger', 'driver', 'admin') DEFAULT 'passenger',
            is_verified BOOLEAN DEFAULT FALSE,
            profile_image VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $pdo->exec($sql);
        
        // Add profile_image column if it doesn't exist (for existing databases)
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL");
        } catch (Exception $e) {
            // Column already exists, ignore error
        }
        
        // Driver profiles table
        $sql = "CREATE TABLE IF NOT EXISTS driver_profiles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            license_number VARCHAR(50) NOT NULL,
            vehicle_model VARCHAR(100) NOT NULL,
            vehicle_plate VARCHAR(20) NOT NULL,
            vehicle_color VARCHAR(30) NOT NULL,
            is_available BOOLEAN DEFAULT TRUE,
            current_latitude DECIMAL(10, 8),
            current_longitude DECIMAL(11, 8),
            rating DECIMAL(3, 2) DEFAULT 0.00,
            total_rides INT DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $pdo->exec($sql);
        
        // Bookings table
        $sql = "CREATE TABLE IF NOT EXISTS bookings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            passenger_id INT NOT NULL,
            driver_id INT,
            pickup_address TEXT NOT NULL,
            dropoff_address TEXT NOT NULL,
            pickup_latitude DECIMAL(10, 8),
            pickup_longitude DECIMAL(11, 8),
            dropoff_latitude DECIMAL(10, 8),
            dropoff_longitude DECIMAL(11, 8),
            estimated_fare DECIMAL(10, 2),
            actual_fare DECIMAL(10, 2),
            distance_km DECIMAL(8, 2),
            status ENUM('pending', 'accepted', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
            booking_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            pickup_time TIMESTAMP NULL,
            dropoff_time TIMESTAMP NULL,
            payment_method ENUM('cash', 'card', 'paypal') DEFAULT 'cash',
            payment_status ENUM('pending', 'paid', 'failed') DEFAULT 'pending',
            transaction_id VARCHAR(191) NULL,
            driver_latitude DECIMAL(10, 8) NULL,
            driver_longitude DECIMAL(11, 8) NULL,
            FOREIGN KEY (passenger_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL
        )";
        $pdo->exec($sql);
        
        // Ride tracking table
        $sql = "CREATE TABLE IF NOT EXISTS ride_tracking (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NULL,
            driver_id INT NULL,
            driver_latitude DECIMAL(10, 8),
            driver_longitude DECIMAL(11, 8),
            status_update TEXT,
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
            FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL
        )";
        $pdo->exec($sql);
        
        // Reviews table
        $sql = "CREATE TABLE IF NOT EXISTS reviews (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            reviewer_id INT NOT NULL,
            reviewee_id INT NOT NULL,
            rating INT CHECK (rating >= 1 AND rating <= 5),
            comment TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
            FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (reviewee_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $pdo->exec($sql);
    
    // Bookings table
    $sql = "CREATE TABLE IF NOT EXISTS bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        passenger_id INT NOT NULL,
        driver_id INT,
        pickup_address TEXT NOT NULL,
        dropoff_address TEXT NOT NULL,
        pickup_latitude DECIMAL(10, 8),
        pickup_longitude DECIMAL(11, 8),
        dropoff_latitude DECIMAL(10, 8),
        dropoff_longitude DECIMAL(11, 8),
        estimated_fare DECIMAL(10, 2),
        actual_fare DECIMAL(10, 2),
        distance_km DECIMAL(8, 2),
        status ENUM('pending', 'accepted', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
        booking_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        pickup_time TIMESTAMP NULL,
        dropoff_time TIMESTAMP NULL,
        payment_method ENUM('cash', 'card', 'paypal') DEFAULT 'cash',
        payment_status ENUM('pending', 'paid', 'failed') DEFAULT 'pending',
        transaction_id VARCHAR(191) NULL,
        driver_latitude DECIMAL(10, 8) NULL,
        driver_longitude DECIMAL(11, 8) NULL,
        FOREIGN KEY (passenger_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL
    )";
    $pdo->exec($sql);
    
    // Ride tracking table
    $sql = "CREATE TABLE IF NOT EXISTS ride_tracking (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_id INT NULL,
        driver_id INT NULL,
        driver_latitude DECIMAL(10, 8),
        driver_longitude DECIMAL(11, 8),
        status_update TEXT,
        timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
        FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL
    )";
    $pdo->exec($sql);
    
    // Reviews table
    $sql = "CREATE TABLE IF NOT EXISTS reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_id INT NOT NULL,
        reviewer_id INT NOT NULL,
        reviewee_id INT NOT NULL,
        rating INT CHECK (rating >= 1 AND rating <= 5),
        comment TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
        FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (reviewee_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);

    // API tokens table
    $sql = "CREATE TABLE IF NOT EXISTS api_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(191) UNIQUE NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);

    // Payment transactions table
    $sql = "CREATE TABLE IF NOT EXISTS payment_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_id INT NOT NULL,
        user_id INT NOT NULL,
        payment_method ENUM('cash','card','paypal') NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        transaction_id VARCHAR(191),
        status ENUM('pending','paid','failed') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);

    // Push subscriptions table
    $sql = "CREATE TABLE IF NOT EXISTS push_subscriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        endpoint TEXT NOT NULL,
        p256dh_key TEXT NOT NULL,
        auth_key TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);

    // Notification logs table
    $sql = "CREATE TABLE IF NOT EXISTS notification_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(191) NOT NULL,
        body TEXT NOT NULL,
        data JSON NULL,
        sent_count INT DEFAULT 0,
        total_count INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);
    
    // System settings table
    $sql = "CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(50) UNIQUE NOT NULL,
        setting_value TEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    $pdo->exec($sql);
    
    // Insert default settings
    $defaultSettings = [
        ['base_fare', '2.50'],
        ['per_km_rate', '1.20'],
        ['per_minute_rate', '0.30'],
        ['minimum_fare', '5.00'],
        ['maximum_fare', '100.00']
    ];
    
    foreach ($defaultSettings as $setting) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->execute($setting);
    }

    // Create admin user if not exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE user_type = 'admin'");
    $stmt->execute();
    $adminCount = $stmt->fetchColumn();

    if ($adminCount == 0) {
        $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, phone, user_type, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute(['admin', 'admin@tripgo.com', $adminPassword, 'System Administrator', '0000000000', 'admin', true]);
    }

    return true;
    } catch (PDOException $e) {
        error_log("Database initialization error: " . $e->getMessage());
        return false;
    }
}

// Initialize database on first run
//initializeDatabase();
?>
