<?php
require_once 'order_base.php';

// Bulletproof DB Connection mapping
if (isset($_db) && !isset($pdo)) { $pdo = $_db; }

// Check Login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member';

// Grab Order ID
$order_id = $_GET['id'] ?? null;
if (!$order_id) {
    die("Invalid Order ID.");
}

// Fetch Order & Customer Details
$stmt = $pdo->prepare("SELECT o.*, u.first_name, u.last_name, u.email, u.contact_number 
                       FROM orders o 
                       JOIN users u ON o.user_id = u.id 
                       WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_OBJ);

// Security: Ensure order exists and belongs to the user (unless Admin)
if (!$order || ($role !== 'Admin' && $order->user_id != $user_id)) {
    die("Order not found or access denied.");
}

// Fetch Order Items
$stmt = $pdo->prepare("SELECT * FROM order_details WHERE order_id = ?");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll(PDO::FETCH_OBJ);

// Fulfillment Logic
$is_pickup = (strpos(strtolower($order->address ?? $order->shipping_address ?? ''), 'pickup') !== false);
$address = $is_pickup ? "Lot 123, Jalan Perindustrian, 47500 Subang Jaya, Selangor" : ($order->address ?? $order->shipping_address ?? 'No address provided');

// Calculate Subtotal dynamically from items
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += ($item->quantity * $item->price);
}

// Safely pull specific fees if they exist in your DB, otherwise calculate based on checkout rules
$shipping = isset($order->shipping_fee) ? (float)$order->shipping_fee : ($is_pickup ? 0 : 15.00);
$tax = isset($order->tax) ? (float)$order->tax : ($subtotal * 0.06);
$discount = isset($order->discount_value) ? (float)$order->discount_value : 0;
$final_total = (float)$order->total_price;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt - Order #<?= htmlspecialchars($order->id) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { margin: 0; font-family: 'Segoe UI', sans-serif; background: #f6f2ee; color: #333; padding-top: 30px;}
        
        .receipt-container { 
            max-width: 800px; 
            margin: 0 auto 40px auto; 
            background: #fff; 
            padding: 50px; 
            border-radius: 8px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
        }
        
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #eee1d6; padding-bottom: 20px; margin-bottom: 30px; }
        .logo { font-size: 28px; font-weight: 900; color: #6b2c00; display: flex; align-items: center; gap: 10px; }
        .receipt-title { text-align: right; }
        .receipt-title h1 { margin: 0; font-size: 36px; color: #111; letter-spacing: 1px; text-transform: uppercase; }
        .receipt-title p { margin: 5px 0 0; color: #666; font-weight: bold; }

        .info-section { display: flex; justify-content: space-between; margin-bottom: 40px; }
        .info-block { flex: 1; }
        .info-block h3 { margin: 0 0 10px; color: #6b2c00; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; }
        .info-block p { margin: 4px 0; font-size: 15px; color: #444; }

        .table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .table th { background: #faf7f4; padding: 12px 15px; text-align: left; font-size: 13px; text-transform: uppercase; color: #888; border-bottom: 2px solid #eee1d6; }
        .table td { padding: 15px; border-bottom: 1px solid #eee; font-size: 15px; }
        .table th.right, .table td.right { text-align: right; }

        .totals { width: 50%; margin-left: auto; border-top: 2px solid #eee1d6; padding-top: 15px; }
        .total-row { display: flex; justify-content: space-between; padding: 6px 0; font-size: 15px; color: #555; }
        .total-row.grand { font-size: 20px; font-weight: 900; color: #6b2c00; border-top: 2px solid #eee1d6; padding-top: 15px; margin-top: 10px; }
        .total-row.discount { color: #dc2626; }

        .footer { text-align: center; margin-top: 50px; padding-top: 20px; border-top: 1px solid #eee; color: #888; font-size: 14px; }

        /* --- NEW MODERN PRINT BUTTON --- */
        .action-bar { text-align: center; margin-bottom: 30px; padding: 20px; max-width: 800px; margin-left: auto; margin-right: auto; background: #fff; border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); display: flex; justify-content: center; align-items: center; }
        .btn-print { background: linear-gradient(135deg, #111827, #374151); color: white; border: none; padding: 15px 35px; border-radius: 30px; font-size: 16px; font-weight: bold; cursor: pointer; transition: 0.3s ease; box-shadow: 0 8px 20px rgba(17, 24, 39, 0.2); display: inline-flex; align-items: center; gap: 10px; letter-spacing: 0.5px; }
        .btn-print:hover { transform: translateY(-3px); box-shadow: 0 12px 25px rgba(17, 24, 39, 0.35); background: linear-gradient(135deg, #000000, #1f2937); }
        .btn-print i { font-size: 18px; }

        /* Hide buttons and background when printing to PDF! */
        @media print {
            body { background: white; padding-top: 0; }
            .receipt-container { box-shadow: none; margin: 0; padding: 0; max-width: 100%; }
            .action-bar { display: none !important; }
        }
    </style>
</head>
<body>

<div class="action-bar">
    <button onclick="window.print()" class="btn-print"><i class="fas fa-file-pdf"></i> Download as PDF / Print</button>
</div>

<div class="receipt-container">
    
    <div class="header">
        <div class="logo">
            <i class="fa-solid fa-house"></i> FurniHome
        </div>
        <div class="receipt-title">
            <h1>E-Receipt</h1>
            <p>Order #<?= htmlspecialchars($order->id) ?></p>
        </div>
    </div>

    <div class="info-section">
        <div class="info-block">
            <h3>Billed To</h3>
            <p><strong><?= htmlspecialchars($order->first_name . ' ' . $order->last_name) ?></strong></p>
            <p><?= htmlspecialchars($order->email) ?></p>
            <p><?= htmlspecialchars($order->contact_number) ?></p>
        </div>
        
        <div class="info-block" style="text-align: right;">
            <h3>Order Details</h3>
            <p><strong>Date:</strong> <?= date('d M Y, h:i A', strtotime($order->created_at)) ?></p>
            <p><strong>Payment Status:</strong> <?= htmlspecialchars($order->payment_status ?? 'Paid') ?></p>
            <p><strong>Fulfillment:</strong> <?= $is_pickup ? 'Store Pickup' : 'Home Delivery' ?></p>
        </div>
    </div>

    <div class="info-block" style="margin-bottom: 30px; background: #faf7f4; padding: 15px; border-radius: 8px; border: 1px solid #eee1d6;">
        <h3 style="margin-top: 0;">Destination / Address</h3>
        <p style="margin-bottom: 0;"><?= $address ?></p>
    </div>

    <table class="table">
        <thead>
            <tr>
                <th>Item Description</th>
                <th class="right">Qty</th>
                <th class="right">Unit Price</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($item->product_name) ?></strong><br>
                    <span style="font-size: 13px; color: #888;">Color: <?= htmlspecialchars($item->color ?? 'Default') ?></span>
                </td>
                <td class="right"><?= htmlspecialchars($item->quantity) ?></td>
                <td class="right">RM <?= number_format($item->price, 2) ?></td>
                <td class="right">RM <?= number_format($item->quantity * $item->price, 2) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="totals">
        <div class="total-row">
            <span>Subtotal</span>
            <span>RM <?= number_format($subtotal, 2) ?></span>
        </div>
        <div class="total-row">
            <span>Tax (6%)</span>
            <span>RM <?= number_format($tax, 2) ?></span>
        </div>
        <div class="total-row">
            <span>Shipping / Logistics</span>
            <span>RM <?= number_format($shipping, 2) ?></span>
        </div>
        
        <?php if ($discount > 0): ?>
        <div class="total-row discount">
            <span>Discount Applied</span>
            <span>- RM <?= number_format($discount, 2) ?></span>
        </div>
        <?php endif; ?>

        <div class="total-row grand">
            <span>Total Paid</span>
            <span>RM <?= number_format($final_total, 2) ?></span>
        </div>
    </div>

    <div class="footer">
        <p><strong>Thank you for shopping with FurniHome!</strong></p>
        <p>If you have any questions about this receipt, please contact our support team.</p>
    </div>

</div>

</body>
</html>