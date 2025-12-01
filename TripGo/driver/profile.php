<?php
require_once '../config/database.php';
require_once '../config/session.php';

requireDriver();

$currentUser = getCurrentUser();
$pdo = getConnection();

$success = '';
$error = '';

// Get driver profile
$stmt = $pdo->prepare("SELECT * FROM driver_profiles WHERE user_id = ?");
$stmt->execute([$currentUser['id']]);
$driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profile'])) {
        $licenseNumber = trim($_POST['license_number']);
        $vehicleModel = trim($_POST['vehicle_model']);
        $vehiclePlate = trim($_POST['vehicle_plate']);
        $vehicleColor = trim($_POST['vehicle_color']);
        
        if (empty($licenseNumber) || empty($vehicleModel) || empty($vehiclePlate) || empty($vehicleColor)) {
            $error = 'All fields are required.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE driver_profiles 
                    SET license_number = ?, vehicle_model = ?, vehicle_plate = ?, vehicle_color = ?
                    WHERE user_id = ?
                ");
                $stmt->execute([$licenseNumber, $vehicleModel, $vehiclePlate, $vehicleColor, $currentUser['id']]);
                $success = 'Profile updated successfully!';
                
                // Refresh profile data
                $stmt = $pdo->prepare("SELECT * FROM driver_profiles WHERE user_id = ?");
                $stmt->execute([$currentUser['id']]);
                $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $error = 'Failed to update profile. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Profile - TripGO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="container">
            <div class="header-content">
                <a href="../index.php" class="logo">
                    <i class="fas fa-car"></i> TripGO
                </a>
                
                <nav class="nav">
                    <a href="../index.php">Home</a>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="earnings.php">Earnings</a>
                    <a href="profile.php">Profile</a>
                </nav>
                
                <div class="user-menu">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($currentUser['full_name'], 0, 1)); ?>
                        </div>
                        <span><?php echo htmlspecialchars($currentUser['full_name']); ?></span>
                    </div>
                    <a href="../auth/logout.php" class="btn btn-danger">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <div class="container" style="padding: 40px 0;">
        <div class="dashboard-grid">
            <!-- Profile Information -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-user"></i> Driver Profile
                    </h2>
                </div>
                
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" value="<?php echo htmlspecialchars($currentUser['full_name']); ?>" disabled>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" value="<?php echo htmlspecialchars($currentUser['email']); ?>" disabled>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone</label>
                        <input type="tel" id="phone" value="<?php echo htmlspecialchars($currentUser['phone']); ?>" disabled>
                    </div>
                    
                    <div class="form-group">
                        <label for="license_number">License Number</label>
                        <input type="text" id="license_number" name="license_number" 
                               value="<?php echo htmlspecialchars($driverProfile['license_number']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="vehicle_model">Vehicle Model</label>
                        <input type="text" id="vehicle_model" name="vehicle_model" 
                               value="<?php echo htmlspecialchars($driverProfile['vehicle_model']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="vehicle_plate">License Plate</label>
                        <input type="text" id="vehicle_plate" name="vehicle_plate" 
                               value="<?php echo htmlspecialchars($driverProfile['vehicle_plate']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="vehicle_color">Vehicle Color</label>
                        <input type="text" id="vehicle_color" name="vehicle_color" 
                               value="<?php echo htmlspecialchars($driverProfile['vehicle_color']); ?>" required>
                    </div>
                    
                    <button type="submit" name="update_profile" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Profile
                    </button>
                </form>
            </div>
            
            <!-- Driver Statistics -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-chart-bar"></i> Driver Statistics
                    </h3>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                            <i class="fas fa-route"></i>
                        </div>
                        <div class="stat-number"><?php echo $driverProfile['total_rides']; ?></div>
                        <div class="stat-label">Total Rides</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-number"><?php echo number_format($driverProfile['rating'], 1); ?></div>
                        <div class="stat-label">Rating</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="stat-number">$<?php echo number_format($driverProfile['total_rides'] * 15, 2); ?></div>
                        <div class="stat-label">Estimated Earnings</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

