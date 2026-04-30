<?php
session_start();
require_once 'order_base.php';

// Only Admins can do batch operations
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../security/login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_ids = $_POST['order_ids'] ?? [];
    $bulk_action = $_POST['bulk_action'] ?? '';

    // If they didn't select any checkboxes or forgot to pick an action
    if (empty($order_ids)) {
        header("Location: order_list.php?msg=" . urlencode("No orders selected!"));
        exit();
    }
    if (empty($bulk_action)) {
        header("Location: order_list.php?msg=" . urlencode("Please select an action to apply."));
        exit();
    }

    // Determine what status we are setting based on the dropdown choice
    $new_status = '';
    if ($bulk_action === 'mark_processing') $new_status = 'Processing';
    if ($bulk_action === 'mark_shipped') $new_status = 'Shipped';
    if ($bulk_action === 'mark_cancelled') $new_status = 'Cancelled';

    if ($new_status !== '') {
        // Build the query to update multiple IDs at once safely
        // This creates something like: UPDATE orders SET status = 'Shipped' WHERE id IN (?, ?, ?)
        $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
        
        $sql = "UPDATE orders SET status = ? WHERE id IN ($placeholders)";
        
        // Put the status first, then merge the array of IDs
        $params = array_merge([$new_status], $order_ids);
        
        $stmt = $_db->prepare($sql);
        $stmt->execute($params);

        $count = count($order_ids);
        header("Location: order_list.php?msg=" . urlencode("Successfully updated $count orders to $new_status!"));
        exit();
    }
}

header("Location: order_list.php");
exit();
?>