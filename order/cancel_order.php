<?php
session_start();

// Use specific order folder's base connection file
require_once 'order_base.php'; 

// Check Login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member';

// Verify it's a POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $order_id = trim($_POST['order_id'] ?? '');
    $cancel_reason = trim($_POST['cancel_reason'] ?? 'No reason provided');

    if (empty($order_id)) {
        die("Invalid Order ID.");
    }

    // Verify the order using $_db instead of $conn
    if ($role === 'Admin') {
        $stmt = $_db->prepare("SELECT id, status FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
    } else {
        $stmt = $_db->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ?");
        $stmt->execute([$order_id, $user_id]);
    }
    
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    // Only allow cancellation if it hasn't shipped yet
    if ($order && in_array($order['status'], ['Pending', 'Processing'])) {
        
        // Update the order to Cancelled and save the reason using $_db
        $updateStmt = $_db->prepare("UPDATE orders SET status = 'Cancelled', cancel_reason = ? WHERE id = ?");
        $updateStmt->execute([$cancel_reason, $order_id]);

        // Redirect back to the correct page
        if ($role === 'Admin') {
            header("Location: order_list.php?tab=cancelled&msg=" . urlencode("Order " . $order_id . " cancelled successfully."));
        } else {
            header("Location: ../profile.php?filter=Cancelled&msg=" . urlencode("Order " . $order_id . " cancelled successfully."));
        }
        exit();
        
    } else {
        // Order is either already shipped, cancelled, or doesn't belong to them
        if ($role === 'Admin') {
            header("Location: order_list.php?msg=" . urlencode("Order cannot be cancelled at this stage."));
        } else {
            header("Location: ../profile.php?msg=" . urlencode("Order cannot be cancelled at this stage."));
        }
        exit();
    }
} else {
    // If someone tries to load this page directly
    header("Location: ../profile.php");
    exit();
}
?>