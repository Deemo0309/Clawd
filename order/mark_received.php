<?php
session_start();
require_once 'order_base.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../profile.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member';
$order_id = $_POST['order_id'] ?? '';

if (empty($order_id)) {
    die("Invalid Order ID.");
}

// Fetch the order safely
if ($role === 'Admin') {
    // Admins can update any order
    $stmt = $_db->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
} else {
    // Members can only update their own orders
    $stmt = $_db->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
    $stmt->execute([$order_id, $user_id]);
}

$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Process the update if the order is currently "Shipped"
if ($order && $order['status'] === 'Shipped') {
    
    $updateStmt = $_db->prepare("UPDATE orders SET status = 'Received' WHERE id = ?");
    $updateStmt->execute([$order_id]);

    $msg = urlencode("Order " . htmlspecialchars($order_id) . " successfully marked as Received!");
} else {
    $msg = urlencode("Unable to update order status. It may have already been updated.");
}

// Smart Redirect (Sends them back to wherever they clicked the button)
if (strpos($_SERVER['HTTP_REFERER'] ?? '', 'profile.php') !== false) {
    header("Location: ../profile.php?msg=" . $msg);
} else {
    header("Location: order_list.php?msg=" . $msg);
}
exit();
?>