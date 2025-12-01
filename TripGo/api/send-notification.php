<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/database.php';
require_once '../config/session.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit();
}

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$currentUser = getCurrentUser();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit();
}

$userId = $input['user_id'] ?? '';
$title = $input['title'] ?? '';
$body = $input['body'] ?? '';
$data = $input['data'] ?? [];

try {
    $pdo = getConnection();
    
    // Get user's push subscriptions
    $stmt = $pdo->prepare("
        SELECT endpoint, p256dh_key, auth_key 
        FROM push_subscriptions 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $subscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($subscriptions)) {
        throw new Exception('No push subscriptions found for user');
    }
    
    // Send notification to each subscription
    $successCount = 0;
    $totalCount = count($subscriptions);
    
    foreach ($subscriptions as $subscription) {
        if (sendPushNotification($subscription, $title, $body, $data)) {
            $successCount++;
        }
    }
    
    // Log notification
    $stmt = $pdo->prepare("
        INSERT INTO notification_logs (user_id, title, body, data, sent_count, total_count, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $userId,
        $title,
        $body,
        json_encode($data),
        $successCount,
        $totalCount
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => "Notification sent to $successCount of $totalCount subscriptions",
        'sent_count' => $successCount,
        'total_count' => $totalCount
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Notification sending failed',
        'message' => $e->getMessage()
    ]);
}

// Function to send push notification
function sendPushNotification($subscription, $title, $body, $data = []) {
    // In a real implementation, you would use a library like web-push
    // For demo purposes, we'll simulate the notification
    
    $payload = json_encode([
        'title' => $title,
        'body' => $body,
        'data' => $data,
        'icon' => '/assets/icons/icon-192x192.png',
        'badge' => '/assets/icons/icon-72x72.png',
        'timestamp' => time()
    ]);
    
    // Simulate sending notification
    error_log("Push notification sent to: " . $subscription['endpoint']);
    error_log("Payload: " . $payload);
    
    return true;
}
?>
