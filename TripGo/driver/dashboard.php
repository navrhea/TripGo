<?php
require_once '../config/database.php';
require_once '../config/session.php';

requireDriver();

$currentUser = getCurrentUser();
$pdo = getConnection();

// Get driver profile
$stmt = $pdo->prepare("SELECT * FROM driver_profiles WHERE user_id = ?");
$stmt->execute([$currentUser['id']]);
$driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);

// Get pending booking requests
$stmt = $pdo->prepare("
    SELECT b.*, u.full_name as passenger_name, u.phone as passenger_phone 
    FROM bookings b 
    JOIN users u ON b.passenger_id = u.id 
    WHERE b.status = 'pending' 
    ORDER BY b.booking_time DESC
");
$stmt->execute();
$pendingBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get driver's active bookings
$stmt = $pdo->prepare("
    SELECT b.*, u.full_name as passenger_name, u.phone as passenger_phone 
    FROM bookings b 
    JOIN users u ON b.passenger_id = u.id 
    WHERE b.driver_id = ? AND b.status IN ('accepted', 'in_progress')
    ORDER BY b.booking_time DESC
");
$stmt->execute([$currentUser['id']]);
$activeBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get driver statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_rides,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_rides,
        SUM(CASE WHEN status = 'completed' THEN actual_fare ELSE 0 END) as total_earnings,
        AVG(CASE WHEN status = 'completed' THEN actual_fare ELSE NULL END) as avg_fare
    FROM bookings 
    WHERE driver_id = ?
");
$stmt->execute([$currentUser['id']]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['toggle_availability'])) {
        $isAvailable = $_POST['is_available'] === '1';
        $stmt = $pdo->prepare("UPDATE driver_profiles SET is_available = ? WHERE user_id = ?");
        $stmt->execute([$isAvailable, $currentUser['id']]);
        header('Location: dashboard.php');
        exit();
    }
    
    if (isset($_POST['accept_booking'])) {
        $bookingId = $_POST['booking_id'];
        $stmt = $pdo->prepare("UPDATE bookings SET driver_id = ?, status = 'accepted' WHERE id = ? AND status = 'pending'");
        $stmt->execute([$currentUser['id'], $bookingId]);
        header('Location: dashboard.php');
        exit();
    }
    
    if (isset($_POST['reject_booking'])) {
        $bookingId = $_POST['booking_id'];
        // In a real system, this would notify other drivers
        header('Location: dashboard.php');
        exit();
    }
    
    if (isset($_POST['update_ride_status'])) {
        $bookingId = $_POST['booking_id'];
        $newStatus = $_POST['status'];
        $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ? AND driver_id = ?");
        $stmt->execute([$newStatus, $bookingId, $currentUser['id']]);
        
        if ($newStatus === 'completed') {
            $stmt = $pdo->prepare("UPDATE bookings SET actual_fare = estimated_fare, dropoff_time = NOW() WHERE id = ?");
            $stmt->execute([$bookingId]);
        }
        
        header('Location: dashboard.php');
        exit();
    }
}

// Update driver profile availability
$stmt = $pdo->prepare("SELECT is_available FROM driver_profiles WHERE user_id = ?");
$stmt->execute([$currentUser['id']]);
$isAvailable = $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Dashboard - TripGO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Leaflet CSS for OpenStreetMap -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        #driverMap { 
            height: 400px; 
            width: 100%; 
            border-radius: 12px; 
            margin: 20px 0;
            border: 2px solid var(--border-color);
        }
        .leaflet-control-custom {
            background: white;
            border: 2px solid var(--primary-color);
            border-radius: 8px;
            padding: 5px 10px;
            font-weight: bold;
            color: var(--primary-color);
        }
        .driver-marker {
            background: var(--primary-color);
            border: 3px solid white;
            border-radius: 50%;
            width: 12px;
            height: 12px;
        }
        .booking-card {
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        .booking-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }
        .status-indicator {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
            animation: pulse 2s infinite;
        }
        .status-available { background: var(--success-color); }
        .status-busy { background: var(--creative-accent); }
        .status-offline { background: var(--text-muted); }
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        .real-time-info {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
    </style>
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
        <!-- Driver Status -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h1 class="card-title">
                    <i class="fas fa-car"></i> Driver Dashboard
                </h1>
            </div>
            
            <div class="driver-status">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <span style="font-weight: 600; font-size: 1.1rem;">Status:</span>
                    <span id="statusText" style="padding: 8px 16px; border-radius: 20px; font-weight: 600; 
                         background: <?php echo $isAvailable ? '#d4edda' : '#f8d7da'; ?>; 
                         color: <?php echo $isAvailable ? '#155724' : '#721c24'; ?>;">
                        <?php echo $isAvailable ? 'Available' : 'Offline'; ?>
                    </span>
                </div>
                
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="toggle_availability" value="1">
                    <input type="hidden" name="is_available" value="<?php echo $isAvailable ? '0' : '1'; ?>">
                    <button type="submit" class="btn <?php echo $isAvailable ? 'btn-danger' : 'btn-success'; ?>">
                        <i class="fas fa-<?php echo $isAvailable ? 'pause' : 'play'; ?>"></i>
                        <?php echo $isAvailable ? 'Go Offline' : 'Go Online'; ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Real-Time Map -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h2 class="card-title">
                    <i class="fas fa-map"></i> Real-Time Location Tracking
                </h2>
            </div>
            
            <div class="real-time-info">
                <div style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                    <span class="status-indicator <?php echo $isAvailable ? 'status-available' : 'status-offline'; ?>"></span>
                    <span style="font-weight: 600;">
                        <?php echo $isAvailable ? 'Online & Tracking Location' : 'Offline - Location Tracking Paused'; ?>
                    </span>
                </div>
                <div style="margin-top: 10px; font-size: 0.9rem; opacity: 0.9;">
                    <i class="fas fa-sync-alt"></i> Location updates every 5 seconds
                </div>
            </div>
            
            <div id="driverMap"></div>
            
            <div style="display: flex; gap: 15px; margin-top: 15px; flex-wrap: wrap;">
                <button type="button" id="centerOnDriver" class="btn btn-secondary" style="font-size: 14px;">
                    <i class="fas fa-crosshairs"></i> Center on My Location
                </button>
                <button type="button" id="showNearbyRequests" class="btn btn-primary" style="font-size: 14px;">
                    <i class="fas fa-search"></i> Show Nearby Requests
                </button>
            </div>
        </div>

        <!-- Statistics -->
        <div class="stats-grid" style="margin-bottom: 40px;">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                    <i class="fas fa-route"></i>
                </div>
                <div class="stat-number"><?php echo $stats['total_rides']; ?></div>
                <div class="stat-label">Total Rides</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number"><?php echo $stats['completed_rides']; ?></div>
                <div class="stat-label">Completed Rides</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <div class="stat-number">₱<?php echo number_format($stats['total_earnings'], 2); ?></div>
                <div class="stat-label">Total Earnings</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #dc3545 0%, #e83e8c 100%);">
                    <i class="fas fa-star"></i>
                </div>
                <div class="stat-number"><?php echo number_format($driverProfile['rating'], 1); ?></div>
                <div class="stat-label">Average Rating</div>
            </div>
        </div>

        <div class="dashboard-grid">
            <!-- Pending Booking Requests -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-clock" style="color: #667eea;"></i>
                        Booking Requests
                    </h3>
                </div>
                
                <?php if (empty($pendingBookings)): ?>
                    <p style="text-align: center; color: #666; padding: 20px;">
                        <i class="fas fa-info-circle"></i> No pending booking requests
                    </p>
                <?php else: ?>
                    <div class="booking-list">
                        <?php foreach ($pendingBookings as $booking): ?>
                            <div class="booking-item">
                                <div class="booking-header">
                                    <span class="booking-id">#<?php echo $booking['id']; ?></span>
                                    <span class="booking-status status-pending">
                                        Pending
                                    </span>
                                </div>
                                <div class="booking-details">
                                    <div class="booking-detail">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <span><?php echo htmlspecialchars($booking['pickup_address']); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-flag-checkered"></i>
                                        <span><?php echo htmlspecialchars($booking['dropoff_address']); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-dollar-sign"></i>
                                        <span>$<?php echo number_format($booking['estimated_fare'], 2); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($booking['passenger_name']); ?></span>
                                    </div>
                                </div>
                                <div style="margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 8px;">
                                    <strong>Passenger:</strong> <?php echo htmlspecialchars($booking['passenger_name']); ?><br>
                                    <strong>Phone:</strong> <?php echo htmlspecialchars($booking['passenger_phone']); ?>
                                </div>
                                <div class="booking-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="accept_booking" value="1">
                                        <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-check"></i> Accept
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="reject_booking" value="1">
                                        <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                        <button type="submit" class="btn btn-danger">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Active Bookings -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-car" style="color: #28a745;"></i>
                        Active Rides
                    </h3>
                </div>
                
                <?php if (empty($activeBookings)): ?>
                    <p style="text-align: center; color: #666; padding: 20px;">
                        <i class="fas fa-info-circle"></i> No active rides
                    </p>
                <?php else: ?>
                    <div class="booking-list">
                        <?php foreach ($activeBookings as $booking): ?>
                            <div class="booking-item" id="activeBooking_<?php echo $booking['id']; ?>">
                                <div class="booking-header">
                                    <span class="booking-id">#<?php echo $booking['id']; ?></span>
                                    <span class="booking-status status-<?php echo $booking['status']; ?>">
                                        <?php echo ucfirst($booking['status']); ?>
                                    </span>
                                </div>
                                <div class="booking-details">
                                    <div class="booking-detail">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <span><?php echo htmlspecialchars($booking['pickup_address']); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-flag-checkered"></i>
                                        <span><?php echo htmlspecialchars($booking['dropoff_address']); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-dollar-sign"></i>
                                        <span>$<?php echo number_format($booking['estimated_fare'], 2); ?></span>
                                    </div>
                                    <div class="booking-detail">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($booking['passenger_name']); ?></span>
                                    </div>
                                </div>
                                
                                <!-- Passenger Location Tracking -->
                                <div class="passenger-tracking" style="margin-top: 15px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                                    <h5 style="margin: 0 0 10px 0; color: #007bff;">
                                        <i class="fas fa-map"></i> Passenger Location & Route
                                    </h5>
                                    <div id="passengerMap_<?php echo $booking['id']; ?>" style="height: 250px; border-radius: 8px; margin-bottom: 10px;"></div>
                                    <div id="passengerETA_<?php echo $booking['id']; ?>" style="font-size: 0.9rem; color: #666;">
                                        <i class="fas fa-clock"></i> Calculating route...
                                    </div>
                                </div>
                                
                                <?php if ($booking['status'] === 'accepted'): ?>
                                    <div class="booking-actions">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="update_ride_status" value="1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="status" value="in_progress">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-play"></i> Start Ride
                                            </button>
                                        </form>
                                    </div>
                                <?php elseif ($booking['status'] === 'in_progress'): ?>
                                    <div class="booking-actions">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="update_ride_status" value="1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" class="btn btn-success">
                                                <i class="fas fa-check"></i> Complete Ride
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Leaflet JS for OpenStreetMap -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
        let map;
        let driverMarker;
        let locationUpdateInterval;
        let bookingMarkers = [];
        let isAvailable = <?php echo $isAvailable ? 'true' : 'false'; ?>;
        let currentDriverLocation = null;

        // Initialize map
        function initDriverMap() {
            // Initialize map centered on Philippines
            map = L.map('driverMap').setView([12.8797, 121.7740], 13);

            // Add OpenStreetMap tiles (free)
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 18
            }).addTo(map);

            // Custom driver icon
            const driverIcon = L.divIcon({
                html: '<div style="background: #007bff; color: white; border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);"><i class="fas fa-car" style="font-size: 16px;"></i></div>',
                iconSize: [40, 40],
                className: 'custom-div-icon'
            });

            // Get initial driver location
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(function(position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    currentDriverLocation = {lat: lat, lng: lng};
                    
                    // Set driver marker
                    driverMarker = L.marker([lat, lng], {icon: driverIcon}).addTo(map);
                    driverMarker.bindPopup('<b>Your Current Location</b>').openPopup();
                    
                    // Center map on driver
                    map.setView([lat, lng], 15);
                    
                    // Start location tracking
                    startLocationTracking();
                    
                    // Update database with initial location
                    updateDriverLocation(lat, lng);
                }, function(error) {
                    console.error('Error getting location:', error);
                    // Fallback to default location (Manila)
                    const fallbackLat = 14.5995;
                    const fallbackLng = 120.9842;
                    currentDriverLocation = {lat: fallbackLat, lng: fallbackLng};
                    driverMarker = L.marker([fallbackLat, fallbackLng], {icon: driverIcon}).addTo(map);
                    map.setView([fallbackLat, fallbackLng], 13);
                });
            }

            // Center on driver button
            document.getElementById('centerOnDriver').addEventListener('click', function() {
                if (currentDriverLocation) {
                    map.setView([currentDriverLocation.lat, currentDriverLocation.lng], 16);
                }
            });

            // Show nearby requests button
            document.getElementById('showNearbyRequests').addEventListener('click', function() {
                showNearbyBookingRequests();
            });
        }

        // Start real-time location tracking
        function startLocationTracking() {
            if (!isAvailable) return;
            
            locationUpdateInterval = setInterval(function() {
                if (navigator.geolocation && isAvailable) {
                    navigator.geolocation.getCurrentPosition(function(position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        
                        currentDriverLocation = {lat: lat, lng: lng};
                        
                        // Update marker position
                        if (driverMarker) {
                            driverMarker.setLatLng([lat, lng]);
                        }
                        
                        // Update database
                        updateDriverLocation(lat, lng);
                        
                        // Check for nearby bookings
                        checkNearbyBookings(lat, lng);
                    }, function(error) {
                        console.error('Location update error:', error);
                    });
                }
            }, 5000); // Update every 5 seconds
        }

        // Update driver location in database
        function updateDriverLocation(lat, lng) {
            fetch('update_location.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    latitude: lat,
                    longitude: lng
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    console.log('Location updated successfully');
                }
            })
            .catch(error => {
                console.error('Error updating location:', error);
            });
        }

        // Check for nearby bookings
        function checkNearbyBookings(driverLat, driverLng) {
            <?php if (!empty($pendingBookings)): ?>
            const pendingBookings = <?php echo json_encode($pendingBookings); ?>;
            
            pendingBookings.forEach(function(booking) {
                if (booking.pickup_latitude && booking.pickup_longitude) {
                    const distance = calculateDistance(
                        driverLat, driverLng,
                        parseFloat(booking.pickup_latitude),
                        parseFloat(booking.pickup_longitude)
                    );
                    
                    // Show bookings within 5km
                    if (distance <= 5) {
                        showBookingOnMap(booking, distance);
                    }
                }
            });
            <?php endif; ?>
        }

        // Show booking on map
        function showBookingOnMap(booking, distance) {
            const bookingIcon = L.divIcon({
                html: '<div style="background: #28a745; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">₱</div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            const marker = L.marker([booking.pickup_latitude, booking.pickup_longitude], {icon: bookingIcon})
                .addTo(map)
                .bindPopup(`
                    <div style="padding: 10px;">
                        <h4 style="margin: 0 0 10px 0; color: #28a745;">New Booking Request</h4>
                        <p style="margin: 5px 0;"><strong>Passenger:</strong> ${booking.passenger_name}</p>
                        <p style="margin: 5px 0;"><strong>Fare:</strong> ₱${parseFloat(booking.estimated_fare).toFixed(2)}</p>
                        <p style="margin: 5px 0;"><strong>Distance:</strong> ${distance.toFixed(1)} km away</p>
                        <p style="margin: 5px 0;"><strong>Pickup:</strong> ${booking.pickup_address}</p>
                        <button onclick="acceptBooking(${booking.id})" style="background: #28a745; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; margin-top: 10px;">
                            Accept Booking
                        </button>
                    </div>
                `);
            
            bookingMarkers.push(marker);
        }

        // Accept booking function
        function acceptBooking(bookingId) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="accept_booking" value="1">
                <input type="hidden" name="booking_id" value="${bookingId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Show nearby booking requests
        function showNearbyBookingRequests() {
            // Clear existing booking markers
            bookingMarkers.forEach(marker => map.removeLayer(marker));
            bookingMarkers = [];
            
            if (currentDriverLocation) {
                checkNearbyBookings(currentDriverLocation.lat, currentDriverLocation.lng);
            }
        }

        // Calculate distance between two points
        function calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371; // Radius of the Earth in km
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                    Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                    Math.sin(dLon/2) * Math.sin(dLon/2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return R * c;
        }

        // Stop location tracking when going offline
        function stopLocationTracking() {
            if (locationUpdateInterval) {
                clearInterval(locationUpdateInterval);
                locationUpdateInterval = null;
            }
        }

        // Check availability status changes
        function checkAvailabilityStatus() {
            const statusText = document.getElementById('statusText');
            if (statusText) {
                const currentStatus = statusText.textContent.trim();
                const newAvailable = currentStatus === 'Available';
                
                if (newAvailable !== isAvailable) {
                    isAvailable = newAvailable;
                    if (isAvailable) {
                        startLocationTracking();
                    } else {
                        stopLocationTracking();
                    }
                }
            }
        }

        // Initialize passenger tracking maps for active bookings
        function initPassengerTrackingMaps() {
            <?php if (!empty($activeBookings)): ?>
            const activeBookings = <?php echo json_encode($activeBookings); ?>;
            
            activeBookings.forEach(function(booking) {
                const mapId = 'passengerMap_' + booking.id;
                const etaId = 'passengerETA_' + booking.id;
                
                if (document.getElementById(mapId)) {
                    initPassengerTrackingMap(booking, mapId, etaId);
                }
            });
            <?php endif; ?>
        }

        // Initialize individual passenger tracking map
        function initPassengerTrackingMap(booking, mapId, etaId) {
            // Create small map for this booking
            const bookingMap = L.map(mapId).setView([booking.pickup_latitude, booking.pickup_longitude], 15);

            // Add OpenStreetMap tiles
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 18
            }).addTo(bookingMap);

            // Custom icons
            const driverIcon = L.divIcon({
                html: '<div style="background: #007bff; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);"><i class="fas fa-car" style="font-size: 12px;"></i></div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            const pickupIcon = L.divIcon({
                html: '<div style="background: #28a745; color: white; border-radius: 50%; width: 25px; height: 25px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">P</div>',
                iconSize: [25, 25],
                className: 'custom-div-icon'
            });

            const dropoffIcon = L.divIcon({
                html: '<div style="background: #dc3545; color: white; border-radius: 50%; width: 25px; height: 25px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">D</div>',
                iconSize: [25, 25],
                className: 'custom-div-icon'
            });

            // Add markers
            const pickupMarker = L.marker([booking.pickup_latitude, booking.pickup_longitude], {icon: pickupIcon})
                .addTo(bookingMap)
                .bindPopup('<b>Pickup Location</b>');

            const dropoffMarker = L.marker([booking.dropoff_latitude, booking.dropoff_longitude], {icon: dropoffIcon})
                .addTo(bookingMap)
                .bindPopup('<b>Dropoff Location</b>');

            // Add driver marker
            let driverMarker;
            if (currentDriverLocation) {
                driverMarker = L.marker([currentDriverLocation.lat, currentDriverLocation.lng], {icon: driverIcon})
                    .addTo(bookingMap)
                    .bindPopup('<b>Your Location</b>');
            }

            // Draw route
            const routeLine = L.polyline([
                [booking.pickup_latitude, booking.pickup_longitude],
                [booking.dropoff_latitude, booking.dropoff_longitude]
            ], {
                color: '#007bff',
                weight: 3,
                opacity: 0.7,
                dashArray: '5, 5'
            }).addTo(bookingMap);

            // Fit map to show route
            const group = new L.featureGroup([pickupMarker, dropoffMarker]);
            if (driverMarker) {
                group.addLayer(driverMarker);
            }
            bookingMap.fitBounds(group.getBounds().pad(0.2));

            // Update driver location on main map updates
            updatePassengerMapDriverLocation(bookingMap, driverMarker, booking, etaId);

            // Store reference for updates
            window.passengerMaps = window.passengerMaps || {};
            window.passengerMaps[booking.id] = {
                map: bookingMap,
                driverMarker: driverMarker,
                pickupMarker: pickupMarker,
                dropoffMarker: dropoffMarker,
                routeLine: routeLine,
                booking: booking,
                etaId: etaId
            };
        }

        // Update passenger map driver location
        function updatePassengerMapDriverLocation(bookingMap, driverMarker, booking, etaId) {
            if (!currentDriverLocation) return;

            if (driverMarker) {
                driverMarker.setLatLng([currentDriverLocation.lat, currentDriverLocation.lng]);
            }

            // Update ETA
            if (booking.status === 'accepted') {
                const distance = calculateDistance(
                    currentDriverLocation.lat, currentDriverLocation.lng,
                    parseFloat(booking.pickup_latitude),
                    parseFloat(booking.pickup_longitude)
                );
                
                const avgSpeed = 30; // km/h
                const etaMinutes = Math.round((distance / avgSpeed) * 60);
                
                const etaElement = document.getElementById(etaId);
                if (etaElement) {
                    if (etaMinutes <= 1) {
                        etaElement.innerHTML = '<i class="fas fa-clock"></i> Arriving at pickup now!';
                    } else {
                        etaElement.innerHTML = `<i class="fas fa-clock"></i> ${etaMinutes} minutes to pickup (${distance.toFixed(1)} km)`;
                    }
                }
            } else if (booking.status === 'in_progress') {
                const distance = calculateDistance(
                    currentDriverLocation.lat, currentDriverLocation.lng,
                    parseFloat(booking.dropoff_latitude),
                    parseFloat(booking.dropoff_longitude)
                );
                
                const avgSpeed = 30; // km/h
                const etaMinutes = Math.round((distance / avgSpeed) * 60);
                
                const etaElement = document.getElementById(etaId);
                if (etaElement) {
                    if (etaMinutes <= 1) {
                        etaElement.innerHTML = '<i class="fas fa-flag-checkered"></i> Arriving at destination now!';
                    } else {
                        etaElement.innerHTML = `<i class="fas fa-flag-checkered"></i> ${etaMinutes} minutes to destination (${distance.toFixed(1)} km remaining)`;
                    }
                }
            }
        }

        // Update all passenger tracking maps
        function updateAllPassengerMaps() {
            if (!window.passengerMaps) return;

            Object.keys(window.passengerMaps).forEach(bookingId => {
                const mapData = window.passengerMaps[bookingId];
                updatePassengerMapDriverLocation(
                    mapData.map, 
                    mapData.driverMarker, 
                    mapData.booking, 
                    mapData.etaId
                );
            });
        }

        // Initialize map on page load
        document.addEventListener('DOMContentLoaded', function() {
            initDriverMap();
            initPassengerTrackingMaps();
            
            // Check availability status every 2 seconds
            setInterval(checkAvailabilityStatus, 2000);
            
            // Update passenger maps when driver location updates
            setInterval(updateAllPassengerMaps, 5000);
        });

        // Cleanup on page unload
        window.addEventListener('beforeunload', function() {
            stopLocationTracking();
        });
    </script>
</body>
</html>
