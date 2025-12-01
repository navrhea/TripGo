// TripGO GPS Tracking System
class GPSTracker {
    constructor() {
        this.watchId = null;
        this.currentPosition = null;
        this.isTracking = false;
        this.updateInterval = 5000; // 5 seconds
        this.accuracyThreshold = 100; // 100 meters
    }

    // Initialize GPS tracking
    init() {
        if (!navigator.geolocation) {
            console.error('Geolocation is not supported by this browser.');
            return false;
        }

        this.requestLocationPermission();
        return true;
    }

    // Request location permission
    requestLocationPermission() {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                console.log('Location permission granted');
                this.currentPosition = position;
                this.startTracking();
            },
            (error) => {
                console.error('Location permission denied:', error);
                this.showLocationError(error);
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 300000 // 5 minutes
            }
        );
    }

    // Start GPS tracking
    startTracking() {
        if (this.isTracking) return;

        this.isTracking = true;
        this.watchId = navigator.geolocation.watchPosition(
            (position) => {
                this.updateLocation(position);
            },
            (error) => {
                console.error('GPS tracking error:', error);
                this.handleTrackingError(error);
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 10000
            }
        );

        console.log('GPS tracking started');
    }

    // Stop GPS tracking
    stopTracking() {
        if (this.watchId) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
        }
        this.isTracking = false;
        console.log('GPS tracking stopped');
    }

    // Update location
    updateLocation(position) {
        const newPosition = {
            latitude: position.coords.latitude,
            longitude: position.coords.longitude,
            accuracy: position.coords.accuracy,
            timestamp: new Date().toISOString(),
            speed: position.coords.speed || 0,
            heading: position.coords.heading || 0
        };

        // Check if position has changed significantly
        if (this.isSignificantChange(newPosition)) {
            this.currentPosition = newPosition;
            this.sendLocationUpdate(newPosition);
            this.updateUI(newPosition);
        }
    }

    // Check if position change is significant
    isSignificantChange(newPosition) {
        if (!this.currentPosition) return true;

        const distance = this.calculateDistance(
            this.currentPosition.latitude,
            this.currentPosition.longitude,
            newPosition.latitude,
            newPosition.longitude
        );

        return distance > 10; // 10 meters threshold
    }

    // Calculate distance between two points
    calculateDistance(lat1, lon1, lat2, lon2) {
        const R = 6371e3; // Earth's radius in meters
        const φ1 = lat1 * Math.PI / 180;
        const φ2 = lat2 * Math.PI / 180;
        const Δφ = (lat2 - lat1) * Math.PI / 180;
        const Δλ = (lon2 - lon1) * Math.PI / 180;

        const a = Math.sin(Δφ/2) * Math.sin(Δφ/2) +
                Math.cos(φ1) * Math.cos(φ2) *
                Math.sin(Δλ/2) * Math.sin(Δλ/2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));

        return R * c;
    }

    // Send location update to server
    sendLocationUpdate(position) {
        // Send to server via AJAX
        fetch('api/update-location.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                latitude: position.latitude,
                longitude: position.longitude,
                accuracy: position.accuracy,
                timestamp: position.timestamp,
                speed: position.speed,
                heading: position.heading
            })
        })
        .then(response => response.json())
        .then(data => {
            console.log('Location updated:', data);
        })
        .catch(error => {
            console.error('Error updating location:', error);
        });
    }

    // Update UI with current location
    updateUI(position) {
        const locationElement = document.getElementById('current-location');
        if (locationElement) {
            locationElement.innerHTML = `
                <div class="location-info">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>Lat: ${position.latitude.toFixed(6)}</span>
                    <span>Lng: ${position.longitude.toFixed(6)}</span>
                    <span>Accuracy: ${Math.round(position.accuracy)}m</span>
                </div>
            `;
        }

        // Update map if available
        this.updateMap(position);
    }

    // Update map with current location
    updateMap(position) {
        if (window.map && window.marker) {
            const latLng = new google.maps.LatLng(position.latitude, position.longitude);
            window.marker.setPosition(latLng);
            window.map.setCenter(latLng);
        }
    }

    // Handle tracking errors
    handleTrackingError(error) {
        let message = 'GPS tracking error: ';
        switch(error.code) {
            case error.PERMISSION_DENIED:
                message += 'Location access denied by user.';
                break;
            case error.POSITION_UNAVAILABLE:
                message += 'Location information unavailable.';
                break;
            case error.TIMEOUT:
                message += 'Location request timed out.';
                break;
            default:
                message += 'Unknown error occurred.';
                break;
        }
        
        console.error(message);
        this.showNotification(message, 'error');
    }

    // Show location error
    showLocationError(error) {
        const message = 'Location access is required for ride tracking. Please enable location services.';
        this.showNotification(message, 'warning');
    }

    // Show notification
    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.innerHTML = `
            <i class="fas fa-${type === 'error' ? 'exclamation-circle' : type === 'warning' ? 'exclamation-triangle' : 'info-circle'}"></i>
            <span>${message}</span>
        `;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.remove();
        }, 5000);
    }

    // Get current position
    getCurrentPosition() {
        return this.currentPosition;
    }

    // Check if tracking is active
    isActive() {
        return this.isTracking;
    }
}

// Initialize GPS tracking when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    window.gpsTracker = new GPSTracker();
    
    // Auto-start tracking if on driver dashboard
    if (window.location.pathname.includes('driver/dashboard.php')) {
        window.gpsTracker.init();
    }
});

// Export for use in other scripts
window.GPSTracker = GPSTracker;
