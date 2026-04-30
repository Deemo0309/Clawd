<?php
require_once 'order_base.php';

// Standard login check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member'; // Get user role
$order_id = $_GET['id'] ?? null;

if (!$order_id) {
    header("Location: ../profile.php");
    exit;
}

// Fetch the order safely (Admin can view any order, Member only theirs)
if ($role === 'Admin') {
    $stmt = $_db->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
} else {
    $stmt = $_db->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
    $stmt->execute([$order_id, $user_id]);
}
$order = $stmt->fetch(PDO::FETCH_OBJ);

if (!$order) {
    header("Location: ../profile.php");
    exit;
}

// Determine tracking step
$status = $order->status;
$step = 1; 
if ($status == 'Processing') $step = 2;
if ($status == 'Shipped') $step = 3;
if ($status == 'Received' || $status == 'Delivered') $step = 4;
if ($status == 'Cancelled') $step = 0; 

// 4. Store Pickup vs Delivery Logic
$is_pickup = (strpos(strtolower($order->shipping_address), 'pickup') !== false);
$address = $order->address ?? $order->shipping_address ?? 'Kuala Lumpur, Malaysia';

// ==========================================
// MAP PIN LOGIC
// ==========================================
// Officially set to the Subang Jaya Warehouse
$store_location = "Lot 123, Jalan Perindustrian, 47500 Subang Jaya, Selangor"; 
$map_query = $is_pickup ? $store_location : $address;

// Base Date
$orderDate = date('M d, Y', strtotime($order->created_at));

// Set dynamic labels based on Fulfillment Type
$step3_label = $is_pickup ? 'Ready for Pickup' : 'In Transit With Carrier';
$step3_desc  = $is_pickup ? 'FurniHome Warehouse HQ' : 'Handed over to logistics';

$step4_label = $is_pickup ? 'Picked Up' : 'Delivered To Destination';
$step4_desc  = $is_pickup ? 'Collected by Customer' : htmlspecialchars($address);

// UI Colors
$activeColor = "#4f46e5"; // Indigo Blue
$inactiveColor = "#e5e7eb"; // Light Grey

// Check if we should hide the back button (for Admin Modal)
$is_modal = isset($_GET['nomenu']) && $_GET['nomenu'] == '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Track Order #<?= htmlspecialchars($order->id) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        /* Change background and margins dynamically if in modal */
        body { margin: 0; font-family: 'Segoe UI', sans-serif; background: <?= $is_modal ? '#ffffff' : '#f6f2ee' ?>; color: #222; }
        .container { max-width: 600px; margin: <?= $is_modal ? '0 auto' : '40px auto' ?>; padding: <?= $is_modal ? '0' : '0 20px' ?>; }
        
        .tracking-card { 
            background: #fff; 
            border-radius: <?= $is_modal ? '0' : '24px' ?>; 
            box-shadow: <?= $is_modal ? 'none' : '0 10px 30px rgba(0,0,0,0.08)' ?>; 
            overflow: hidden;
            padding-bottom: 30px;
        }

        /* Map Section */
        .map-container {
            width: 100%;
            height: 250px;
            background: #e5e7eb;
            position: relative;
        }
        .map-container iframe {
            width: 100%;
            height: 100%;
            border: none;
        }

        /* Header Details */
        .tracking-header { padding: 30px 30px 10px 30px; }
        .tracking-header h2 { margin: 0 0 5px 0; font-size: 22px; color: #111827; }
        .tracking-header p { margin: 0; color: #6b7280; font-size: 14px; }
        
        .fulfillment-badge { 
            display: inline-block; padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: bold; 
            background: #f3f4f6; color: #374151; margin-top: 15px; border: 1px solid #e5e7eb;
        }

        /* Timeline Section */
        .timeline-container { padding: 20px 30px; }
        .timeline-item { display: flex; margin-bottom: 0; position: relative; }
        .timeline-indicator { width: 24px; display: flex; flex-direction: column; align-items: center; margin-right: 20px; }
        .dot { width: 12px; height: 12px; border-radius: 50%; z-index: 2; background-color: <?= $inactiveColor ?>; margin-top: 4px; }
        .dot.active { background-color: <?= $activeColor ?>; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.2); }
        .line { flex-grow: 1; width: 0px; border-left: 2px dashed <?= $inactiveColor ?>; margin-top: 8px; margin-bottom: -4px; z-index: 1; min-height: 40px; }
        .line.active { border-left: 2px dashed <?= $activeColor ?>; }
        .timeline-item:last-child .line { display: none; }

        /* Timeline Content */
        .timeline-content { flex-grow: 1; padding-bottom: 30px; }
        .timeline-title { font-size: 11px; color: #9ca3af; text-transform: uppercase; font-weight: 700; margin-bottom: 4px; letter-spacing: 0.5px; }
        .timeline-title.active-text { color: <?= $activeColor ?>; }
        .timeline-desc { font-size: 15px; color: #111827; font-weight: 600; }
        .timeline-date { font-size: 13px; color: #4b5563; font-weight: 600; text-align: right; white-space: nowrap; margin-left: 15px; padding-top: 2px; }

        /* Cancelled State */
        .cancelled-box { margin: 20px 30px; padding: 25px; background: #fef2f2; border: 2px dashed #f87171; color: #dc2626; border-radius: 12px; text-align: center; }

        .btn-back { display: block; text-align: center; margin: 30px auto 0; background: #f3f4f6; color: #374151; text-decoration: none; padding: 14px 30px; font-weight: 600; border-radius: 12px; transition: 0.2s; width: fit-content; }
        .btn-back:hover { background: #e5e7eb; }
    </style>
</head>
<body>

<div class="container">
    <div class="tracking-card">
        
        <div class="map-container">
            <iframe 
                src="https://maps.google.com/maps?q=<?= urlencode($map_query) ?>&t=&z=15&ie=UTF8&iwloc=&output=embed" 
                allowfullscreen>
            </iframe>
        </div>

        <div class="tracking-header">
            <h2>Order Tracking</h2>
            <p>ID: <?= htmlspecialchars($order->id) ?></p>
            <div class="fulfillment-badge">
                <i class="<?= $is_pickup ? 'fas fa-store' : 'fas fa-truck' ?>"></i> 
                <?= $is_pickup ? 'Store Pickup' : 'Home Delivery' ?>
            </div>
        </div>

        <?php if ($step === 0): ?>
            <div class="cancelled-box">
                <i class="fas fa-times-circle" style="font-size: 40px; margin-bottom: 10px;"></i>
                <h3 style="margin: 0 0 5px;">Order Cancelled</h3>
                <p style="margin: 0; font-size: 14px;">This order has been cancelled.</p>
            </div>
        <?php else: ?>
            <div class="timeline-container">
                
                <div class="timeline-item">
                    <div class="timeline-indicator">
                        <div class="dot <?= $step >= 1 ? 'active' : 'inactive' ?>"></div>
                        <div class="line <?= $step >= 2 ? 'active' : 'inactive' ?>"></div>
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title <?= $step === 1 ? 'active-text' : '' ?>">Order Confirmed</div>
                        <div class="timeline-desc">System Verified</div>
                    </div>
                    <div class="timeline-date"><?= $step >= 1 ? $orderDate : '--' ?></div>
                </div>

                <div class="timeline-item">
                    <div class="timeline-indicator">
                        <div class="dot <?= $step >= 2 ? 'active' : 'inactive' ?>"></div>
                        <div class="line <?= $step >= 3 ? 'active' : 'inactive' ?>"></div>
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title <?= $step === 2 ? 'active-text' : '' ?>">Processing Order</div>
                        <div class="timeline-desc">FurniHome Warehouse</div>
                    </div>
                    <div class="timeline-date"><?= $step >= 2 ? $orderDate : '--' ?></div>
                </div>

                <div class="timeline-item">
                    <div class="timeline-indicator">
                        <div class="dot <?= $step >= 3 ? 'active' : 'inactive' ?>"></div>
                        <div class="line <?= $step >= 4 ? 'active' : 'inactive' ?>"></div>
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title <?= $step === 3 ? 'active-text' : '' ?>"><?= $step3_label ?></div>
                        <div class="timeline-desc"><?= $step3_desc ?></div>
                    </div>
                    <div class="timeline-date"><?= $step >= 3 ? $orderDate : '--' ?></div>
                </div>

                <div class="timeline-item">
                    <div class="timeline-indicator">
                        <div class="dot <?= $step >= 4 ? 'active' : 'inactive' ?>"></div>
                        <div class="line inactive"></div> 
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title <?= $step === 4 ? 'active-text' : '' ?>"><?= $step4_label ?></div>
                        <div class="timeline-desc"><?= $step4_desc ?></div>
                    </div>
                    <div class="timeline-date"><?= $step >= 4 ? $orderDate : '--' ?></div>
                </div>

            </div>
        <?php endif; ?>

    </div>
    
    <?php if (!$is_modal): ?>
        <a href="../profile.php" class="btn-back"><i class="fas fa-arrow-left" style="margin-right: 5px;"></i> Back to Profile</a>
    <?php endif; ?>
</div>

</body>
</html>