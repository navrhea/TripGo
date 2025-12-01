<?php
require_once '../config/database.php';
require_once '../config/session.php';

requirePassenger();

$currentUser = getCurrentUser();
$pdo = getConnection();

$error = '';
$success = '';

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pickup_address = trim($_POST['pickup_address']);
    $dropoff_address = trim($_POST['dropoff_address']);
    $pickup_latitude = $_POST['pickup_latitude'];
    $pickup_longitude = $_POST['pickup_longitude'];
    $dropoff_latitude = $_POST['dropoff_latitude'];
    $dropoff_longitude = $_POST['dropoff_longitude'];
    $estimated_fare = $_POST['estimated_fare'];
    $distance_km = $_POST['distance_km'];
    
    if (empty($pickup_address) || empty($dropoff_address)) {
        $error = 'Please enter both pickup and dropoff addresses.';
    } else {
        try {
            // Create new booking
            $stmt = $pdo->prepare("
                INSERT INTO bookings (passenger_id, pickup_address, dropoff_address, pickup_latitude, pickup_longitude, dropoff_latitude, dropoff_longitude, estimated_fare, distance_km) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $currentUser['id'],
                $pickup_address,
                $dropoff_address,
                $pickup_latitude,
                $pickup_longitude,
                $dropoff_latitude,
                $dropoff_longitude,
                $estimated_fare,
                $distance_km
            ]);
            
            $success = 'Booking created successfully! We are finding you a driver...';
            
            // Clear form data
            $_POST = array();
        } catch (Exception $e) {
            $error = 'Failed to create booking. Please try again.';
        }
    }
}

// Get system settings for fare calculation
$stmt = $pdo->prepare("SELECT setting_key, setting_value FROM system_settings");
$stmt->execute();
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Ride - TripGO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Leaflet CSS for OpenStreetMap -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        #map { 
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
        .location-marker {
            background: var(--primary-color);
            border: 3px solid white;
            border-radius: 50%;
            width: 12px;
            height: 12px;
        }
        .route-info {
            background: var(--bg-primary);
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
            border-left: 4px solid var(--primary-color);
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
                    <a href="booking.php">Book Ride</a>
                    <a href="history.php">History</a>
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
            <!-- Booking Form -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-map-marker-alt"></i> Book Your Ride
                    </h2>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="bookingForm">
                    <!-- Map Container -->
                    <div class="form-group">
                        <label>Select Locations on Map</label>
                        <div id="map"></div>
                        <div style="margin-top: 10px; display: flex; gap: 15px; flex-wrap: wrap;">
                            <button type="button" id="getCurrentLocation" class="btn btn-secondary" style="font-size: 14px;">
                                <i class="fas fa-location-arrow"></i> Use Current Location
                            </button>
                            <button type="button" id="clearMarkers" class="btn btn-secondary" style="font-size: 14px;">
                                <i class="fas fa-times"></i> Clear Markers
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pickup_address">Pickup Location</label>
                            <div style="position: relative;">
                                <input type="text" id="pickup_address" name="pickup_address" required 
                                       placeholder="Enter address or click on map" 
                                       value="<?php echo isset($_POST['pickup_address']) ? htmlspecialchars($_POST['pickup_address']) : ''; ?>">
                                <button type="button" id="pickupSearchBtn" class="btn btn-secondary" style="position: absolute; right: 5px; top: 50%; transform: translateY(-50%); padding: 8px 12px;">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                            <div id="pickupAddressDisplay" style="margin-top: 5px; font-size: 0.85rem; color: #666;"></div>
                        </div>
                        
                        <div class="form-group">
                            <label for="dropoff_address">Dropoff Location</label>
                            <div style="position: relative;">
                                <input type="text" id="dropoff_address" name="dropoff_address" required 
                                       placeholder="Enter address or click on map"
                                   value="<?php echo isset($_POST['dropoff_address']) ? htmlspecialchars($_POST['dropoff_address']) : ''; ?>">
                                <button type="button" id="dropoffSearchBtn" class="btn btn-secondary" style="position: absolute; right: 5px; top: 50%; transform: translateY(-50%); padding: 8px 12px;">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                            <div id="dropoffAddressDisplay" style="margin-top: 5px; font-size: 0.85rem; color: #666;"></div>
                        </div>
                    </div>
                    
                    <!-- Hidden fields for coordinates -->
                    <input type="hidden" id="pickup_latitude" name="pickup_latitude">
                    <input type="hidden" id="pickup_longitude" name="pickup_longitude">
                    <input type="hidden" id="dropoff_latitude" name="dropoff_latitude">
                    <input type="hidden" id="dropoff_longitude" name="dropoff_longitude">
                    <input type="hidden" id="distance_km" name="distance_km">
                    <input type="hidden" id="estimated_fare" name="estimated_fare">
                    
                    <div class="form-group">
                        <button type="button" id="calculateFare" class="btn btn-secondary">
                            <i class="fas fa-calculator"></i> Calculate Fare
                        </button>
                    </div>
                    
                    <div id="fareEstimate" style="display: none; padding: 20px; background: #f8f9fa; border-radius: 10px; margin-bottom: 20px;">
                        <h4>Fare Estimate</h4>
                        <div id="fareDetails"></div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-full" id="submitBooking" disabled>
                        <i class="fas fa-car"></i> Book Ride
                    </button>
                </form>
            </div>
            
            <!-- Map -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-map"></i> Route Map
                    </h3>
                </div>
                <div id="map" class="map-container">
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #666;">
                        <div style="text-align: center;">
                            <i class="fas fa-map-marked-alt" style="font-size: 3rem; margin-bottom: 20px; opacity: 0.5;"></i>
                            <p>Map will be displayed here</p>
                            <p style="font-size: 0.9rem; opacity: 0.7;">Enter pickup and dropoff locations to see the route</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Fare Information -->
        <div class="card" style="margin-top: 30px;">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-info-circle"></i> Fare Information
                </h3>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                <div style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-dollar-sign" style="font-size: 2rem; color: #667eea; margin-bottom: 10px;"></i>
                    <h4>Base Fare</h4>
                    <p style="font-size: 1.2rem; font-weight: 600;">₱<?php echo $settings['base_fare']; ?></p>
                </div>
                <div style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-route" style="font-size: 2rem; color: #28a745; margin-bottom: 10px;"></i>
                    <h4>Per KM</h4>
                    <p style="font-size: 1.2rem; font-weight: 600;">₱<?php echo $settings['per_km_rate']; ?></p>
                </div>
                <div style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-clock" style="font-size: 2rem; color: #ffc107; margin-bottom: 10px;"></i>
                    <h4>Per Minute</h4>
                    <p style="font-size: 1.2rem; font-weight: 600;">₱<?php echo $settings['per_minute_rate']; ?></p>
                </div>
                <div style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-shield-alt" style="font-size: 2rem; color: #dc3545; margin-bottom: 10px;"></i>
                    <h4>Minimum Fare</h4>
                    <p style="font-size: 1.2rem; font-weight: 600;">₱<?php echo $settings['minimum_fare']; ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Leaflet JS for OpenStreetMap -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
        let map;
        let pickupMarker;
        let dropoffMarker;
        let routeControl;
        let currentLocationMarker;
        let pickupCoords = null;
        let dropoffCoords = null;

        // Initialize map
        function initMap() {
            // Initialize map centered on Philippines
            map = L.map('map').setView([12.8797, 121.7740], 6);

            // Add OpenStreetMap tiles (free)
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 18
            }).addTo(map);

            // Custom icons
            const pickupIcon = L.divIcon({
                html: '<div style="background: #28a745; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">P</div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            const dropoffIcon = L.divIcon({
                html: '<div style="background: #dc3545; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">D</div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            const currentLocationIcon = L.divIcon({
                html: '<div style="background: #007bff; color: white; border-radius: 50%; width: 20px; height: 20px; display: flex; align-items: center; justify-content: center; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);"><i class="fas fa-location-arrow" style="font-size: 10px;"></i></div>',
                iconSize: [20, 20],
                className: 'custom-div-icon'
            });

            // Map click event for setting pickup/dropoff
            let clickMode = 'pickup';
            map.on('click', function(e) {
                if (clickMode === 'pickup') {
                    setPickupLocation(e.latlng.lat, e.latlng.lng);
                    clickMode = 'dropoff';
                } else {
                    setDropoffLocation(e.latlng.lat, e.latlng.lng);
                    clickMode = 'pickup';
                }
            });

            // Get current location button
            document.getElementById('getCurrentLocation').addEventListener('click', function() {
                if (navigator.geolocation) {
                    navigator.geolocation.getCurrentPosition(function(position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        
                        // Set current location marker
                        if (currentLocationMarker) {
                            map.removeLayer(currentLocationMarker);
                        }
                        currentLocationMarker = L.marker([lat, lng], {icon: currentLocationIcon}).addTo(map);
                        
                        // Center map on current location
                        map.setView([lat, lng], 15);
                        
                        // Set as pickup location
                        setPickupLocation(lat, lng);
                    }, function(error) {
                        alert('Unable to get your location. Please enable location services.');
                    });
                } else {
                    alert('Geolocation is not supported by your browser.');
                }
            });

            // Clear markers button
            document.getElementById('clearMarkers').addEventListener('click', function() {
                clearAllMarkers();
            });
        }

        function setPickupLocation(lat, lng, address = null) {
            // Remove existing pickup marker
            if (pickupMarker) {
                map.removeLayer(pickupMarker);
            }

            // Add new pickup marker
            const pickupIcon = L.divIcon({
                html: '<div style="background: #28a745; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">P</div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            pickupMarker = L.marker([lat, lng], {icon: pickupIcon}).addTo(map);
            pickupCoords = {lat: lat, lng: lng};

            // Update form fields
            document.getElementById('pickup_latitude').value = lat;
            document.getElementById('pickup_longitude').value = lng;
            
            // Get human-readable address if not provided
            if (!address) {
                reverseGeocode(lat, lng, function(result) {
                    if (result) {
                        document.getElementById('pickup_address').value = result.display_name;
                        document.getElementById('pickupAddressDisplay').textContent = result.display_name;
                    } else {
                        document.getElementById('pickup_address').value = `Lat: ${lat.toFixed(6)}, Lng: ${lng.toFixed(6)}`;
                        document.getElementById('pickupAddressDisplay').textContent = 'Coordinates only';
                    }
                });
            } else {
                document.getElementById('pickup_address').value = address;
                document.getElementById('pickupAddressDisplay').textContent = address;
            }

            // Draw route if dropoff is set
            if (dropoffCoords) {
                drawRoute();
            }
        }

        function setDropoffLocation(lat, lng, address = null) {
            // Remove existing dropoff marker
            if (dropoffMarker) {
                map.removeLayer(dropoffMarker);
            }

            // Add new dropoff marker
            const dropoffIcon = L.divIcon({
                html: '<div style="background: #dc3545; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">D</div>',
                iconSize: [30, 30],
                className: 'custom-div-icon'
            });

            dropoffMarker = L.marker([lat, lng], {icon: dropoffIcon}).addTo(map);
            dropoffCoords = {lat: lat, lng: lng};

            // Update form fields
            document.getElementById('dropoff_latitude').value = lat;
            document.getElementById('dropoff_longitude').value = lng;
            
            // Get human-readable address if not provided
            if (!address) {
                reverseGeocode(lat, lng, function(result) {
                    if (result) {
                        document.getElementById('dropoff_address').value = result.display_name;
                        document.getElementById('dropoffAddressDisplay').textContent = result.display_name;
                    } else {
                        document.getElementById('dropoff_address').value = `Lat: ${lat.toFixed(6)}, Lng: ${lng.toFixed(6)}`;
                        document.getElementById('dropoffAddressDisplay').textContent = 'Coordinates only';
                    }
                });
            } else {
                document.getElementById('dropoff_address').value = address;
                document.getElementById('dropoffAddressDisplay').textContent = address;
            }

            // Draw route if pickup is set
            if (pickupCoords) {
                drawRoute();
            }
        }

        // Geocoding functions
        function geocodeAddress(address, callback) {
            fetch('../api/geocoding.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=geocode&address=' + encodeURIComponent(address)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    callback(data.data);
                } else {
                    callback(null);
                }
            })
            .catch(error => {
                console.error('Geocoding error:', error);
                callback(null);
            });
        }

        function reverseGeocode(lat, lng, callback) {
            fetch('../api/geocoding.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=reverse_geocode&latitude=' + lat + '&longitude=' + lng
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    callback(data.data);
                } else {
                    callback(null);
                }
            })
            .catch(error => {
                console.error('Reverse geocoding error:', error);
                callback(null);
            });
        }

        // Address search functionality
        function setupAddressSearch() {
            // Pickup address search
            document.getElementById('pickupSearchBtn').addEventListener('click', function() {
                const address = document.getElementById('pickup_address').value;
                if (address.trim()) {
                    geocodeAddress(address, function(result) {
                        if (result) {
                            map.setView([result.latitude, result.longitude], 16);
                            setPickupLocation(result.latitude, result.longitude, result.display_name);
                        } else {
                            alert('Address not found. Please try a different address or click on the map.');
                        }
                    });
                }
            });

            // Dropoff address search
            document.getElementById('dropoffSearchBtn').addEventListener('click', function() {
                const address = document.getElementById('dropoff_address').value;
                if (address.trim()) {
                    geocodeAddress(address, function(result) {
                        if (result) {
                            map.setView([result.latitude, result.longitude], 16);
                            setDropoffLocation(result.latitude, result.longitude, result.display_name);
                        } else {
                            alert('Address not found. Please try a different address or click on the map.');
                        }
                    });
                }
            });

            // Enter key support for address inputs
            document.getElementById('pickup_address').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    document.getElementById('pickupSearchBtn').click();
                }
            });

            document.getElementById('dropoff_address').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    document.getElementById('dropoffSearchBtn').click();
                }
            });
        }

        function drawRoute() {
            // Remove existing route
            if (routeControl) {
                map.removeControl(routeControl);
            }

            // Calculate distance and draw simple line
            const distance = calculateDistance(
                pickupCoords.lat, pickupCoords.lng,
                dropoffCoords.lat, dropoffCoords.lng
            );

            // Draw straight line between points (simplified route)
            const routeLine = L.polyline([
                [pickupCoords.lat, pickupCoords.lng],
                [dropoffCoords.lat, dropoffCoords.lng]
            ], {
                color: '#007bff',
                weight: 4,
                opacity: 0.7,
                dashArray: '10, 10'
            }).addTo(map);

            // Update distance and calculate fare
            document.getElementById('distance_km').value = distance.toFixed(2);
            calculateFare(distance);
        }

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

        function calculateFare(distance) {
            // Calculate fare using your settings
            const baseFare = 40; // Base fare
            const perKmRate = 15; // Per km rate
            const perMinuteRate = 5; // Per minute rate
            const minimumFare = 50; // Minimum fare
            
            // Estimate duration (roughly 3 minutes per km in city traffic)
            const duration = distance * 3;
            
            const distanceFare = distance * perKmRate;
            const timeFare = duration * perMinuteRate;
            const totalFare = Math.max(baseFare + distanceFare + timeFare, minimumFare);
            
            // Update hidden field
            document.getElementById('estimated_fare').value = totalFare.toFixed(2);
            
            // Show fare estimate
            document.getElementById('fareDetails').innerHTML = `
                <div class="route-info">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <strong>Distance:</strong> ${distance.toFixed(2)} km
                        </div>
                        <div>
                            <strong>Estimated Duration:</strong> ${Math.round(duration)} minutes
                        </div>
                    </div>
                    <div style="border-top: 2px solid var(--border-color); padding-top: 15px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                            <span>Base Fare:</span>
                            <span>₱${baseFare.toFixed(2)}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                            <span>Distance (${distance.toFixed(2)} km × ₱${perKmRate}):</span>
                            <span>₱${distanceFare.toFixed(2)}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                            <span>Time (${Math.round(duration)} min × ₱${perMinuteRate}):</span>
                            <span>₱${timeFare.toFixed(2)}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-weight: 600; font-size: 1.1rem; border-top: 1px solid var(--border-color); padding-top: 10px; color: var(--primary-color);">
                            <span>Total Fare:</span>
                            <span>₱${totalFare.toFixed(2)}</span>
                        </div>
                    </div>
                </div>
            `;
            
            document.getElementById('fareEstimate').style.display = 'block';
            document.getElementById('submitBooking').disabled = false;
        }

        function clearAllMarkers() {
            if (pickupMarker) {
                map.removeLayer(pickupMarker);
                pickupMarker = null;
            }
            if (dropoffMarker) {
                map.removeLayer(dropoffMarker);
                dropoffMarker = null;
            }
            if (routeControl) {
                map.removeControl(routeControl);
                routeControl = null;
            }
            
            // Clear form fields
            document.getElementById('pickup_address').value = '';
            document.getElementById('dropoff_address').value = '';
            document.getElementById('pickup_latitude').value = '';
            document.getElementById('pickup_longitude').value = '';
            document.getElementById('dropoff_latitude').value = '';
            document.getElementById('dropoff_longitude').value = '';
            document.getElementById('distance_km').value = '';
            document.getElementById('estimated_fare').value = '';
            
            // Clear address displays
            document.getElementById('pickupAddressDisplay').textContent = '';
            document.getElementById('dropoffAddressDisplay').textContent = '';
            
            // Hide fare estimate
            document.getElementById('fareEstimate').style.display = 'none';
            document.getElementById('submitBooking').disabled = true;
            
            pickupCoords = null;
            dropoffCoords = null;
        }

        // Initialize map on page load
        document.addEventListener('DOMContentLoaded', function() {
            initMap();
            setupAddressSearch();
        });
    </script>
</body>
</html>
