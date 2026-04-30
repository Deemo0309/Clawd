<?php
session_start();
require_once "../../dbconnect.php"; 

if (isset($pdo) && !isset($conn)) {
    $conn = $pdo;
}

// Security Check
if (!isset($_SESSION['user_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'Guest')) {
    header("Location: ../../security/login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$orderId = $_GET['id'] ?? null;

if (!$orderId) {
    header("Location: profile.php?error=" . urlencode("Invalid Order ID."));
    exit();
}

// ==========================================
// HANDLE FORM SUBMISSIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Handle Chat Submission
    if ($action === 'send_message') {
        $message_text = trim($_POST['message_text'] ?? '');
        if ($message_text !== '') {
            $stmt = $conn->prepare("INSERT INTO messages (order_id, sender_id, message_text) VALUES (?, ?, ?)");
            $stmt->execute([$orderId, $userId, $message_text]);
        }
        header("Location: order_details_member.php?id=" . urlencode($orderId));
        exit();
    }
}

// ==========================================
// FETCH THE ORDER (SECURELY)
// ==========================================
// Joined with users table to get the fallback first_name/last_name
$stmt = $conn->prepare("
    SELECT o.*, u.first_name, u.last_name 
    FROM orders o 
    JOIN users u ON o.user_id = u.id 
    WHERE o.id = ? AND o.user_id = ?
");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header("Location: profile.php?error=" . urlencode("Order not found or access denied."));
    exit();
}

// FETCH ORDER ITEMS
$detailStmt = $conn->prepare("SELECT * FROM order_details WHERE order_id = ? ORDER BY id ASC");
$detailStmt->execute([$orderId]);
$details = $detailStmt->fetchAll(PDO::FETCH_ASSOC);

// FETCH CHAT MESSAGES
$msgStmt = $conn->prepare("
    SELECT m.*, u.first_name, u.role 
    FROM messages m 
    JOIN users u ON m.sender_id = u.id 
    WHERE m.order_id = ? 
    ORDER BY m.created_at ASC
");
$msgStmt->execute([$orderId]);
$messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);

// HEADER COUNTS
$stmtW = $conn->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
$stmtW->execute([$userId]);
$wishlistCount = (int) $stmtW->fetchColumn();

$cart = $_SESSION['cart'] ?? [];
$cartItemCount = 0;
foreach ($cart as $item) {
    $cartItemCount += is_array($item) ? (int)($item['qty'] ?? 1) : (int)($item['qty'] ?? 1);
}

// Calculations
$total = (float)($order['total_price'] ?? $order['total_amount'] ?? 0);
$is_pickup = (strpos(strtolower($order['address'] ?? $order['shipping_address'] ?? ''), 'pickup') !== false);
$display_recipient = !empty($order['recipient_name']) ? htmlspecialchars($order['recipient_name']) : htmlspecialchars($order['first_name'] . ' ' . $order['last_name']);

function getStatusBadge($status) {
    $status = strtolower(trim((string)$status));
    if ($status === 'pending') return '<span class="status-badge" style="background:#fff3cd; color:#856404;">Pending</span>';
    if ($status === 'processing') return '<span class="status-badge" style="background:#d1ecf1; color:#0c5460;">Processing</span>';
    if ($status === 'shipped') return '<span class="status-badge" style="background:#cfe2ff; color:#084298;">Shipped</span>';
    if ($status === 'received' || $status === 'delivered') return '<span class="status-badge" style="background:#d4edda; color:#155724;">Received</span>';
    if ($status === 'cancelled') return '<span class="status-badge" style="background:#f8d7da; color:#721c24;">Cancelled</span>';
    return '<span class="status-badge" style="background:#e9ecef; color:#333;">' . htmlspecialchars($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Order Details #<?= htmlspecialchars($orderId) ?> - FurniHome</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
    body { margin: 0; font-family: 'Segoe UI', sans-serif; background: #f6f2ee; color: #222; }
    
    .header { position: sticky; top: 0; z-index: 1000; background: #ffffff; display: flex; align-items: center; justify-content: space-between; padding: 0.8rem 3rem; border-bottom: 1px solid #eee; }
    .logo { display: flex; align-items: center; gap: 12px; font-size: 26px; font-weight: 800; color: #111; text-decoration: none; }
    .logo i { color: #6b2c00; font-size: 30px; }
    .header-icons { display: flex; align-items: center; gap: 1.8rem; }
    .header-nav-item { display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #333; font-size: 13px; font-weight: 500; gap: 4px; position: relative; transition: 0.2s; }
    .header-nav-item i { font-size: 22px; color: #333; }
    .header-nav-item:hover, .header-nav-item:hover i { color: #6b2c00; }
    .badge-ui { position: absolute; top: -5px; right: -5px; background: #e53935; color: #fff; font-size: 10px; width: 18px; height: 18px; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-weight: 900; border: 2px solid #fff; }
    .cart-btn-ui { display: flex; align-items: center; gap: 10px; background: #6b2c00; color: #fff; padding: 10px 22px; border-radius: 10px; text-decoration: none; font-weight: 700; font-size: 16px; transition: 0.2s; position: relative; }
    .cart-btn-ui:hover { background: #4a1f00; }

    .container { max-width: 900px; margin: 40px auto; padding: 0 20px; }
    .page-title { font-size: 28px; font-weight: 800; color: #6b2c00; margin: 0 0 20px 0; display: flex; align-items: center; gap: 10px; }
    .card { background: #fff; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 6px 18px rgba(0,0,0,0.04); border: 1px solid #f0e6de; }
    
    .status-badge { padding: 6px 14px; border-radius: 30px; font-size: 14px; font-weight: bold; }
    
    .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; }
    .info-box { background: #faf7f4; border: 1px solid #eee1d6; border-radius: 12px; padding: 18px; }
    .info-box h4 { margin: 0 0 10px 0; color: #6b2c00; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; }
    .info-box p { margin: 5px 0; font-size: 15px; color: #444; }

    .items-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    .items-table th { text-align: left; padding: 12px; background: #faf7f4; border-bottom: 2px solid #eee1d6; color: #888; font-size: 13px; text-transform: uppercase; }
    .items-table td { padding: 15px 12px; border-bottom: 1px solid #eee; vertical-align: middle; }
    .item-name { font-weight: 700; font-size: 16px; color: #111; }
    .item-meta { font-size: 13px; color: #777; margin-top: 4px; }
    .items-table td.right, .items-table th.right { text-align: right; }

    .action-bar { display: flex; gap: 15px; flex-wrap: wrap; margin-top: 20px; align-items: center; }
    .btn { padding: 12px 20px; border-radius: 10px; font-weight: bold; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; border: none; font-size: 14px; transition: 0.2s; }
    .btn-back { background: #e2e8f0; color: #475569; }
    .btn-back:hover { background: #cbd5e1; }
    .btn-primary { background: #6b2c00; color: #fff; }
    .btn-primary:hover { background: #4a1f00; }
    .btn-secondary { background: #fff; border: 1px solid #ddd; color: #333; }
    .btn-secondary:hover { background: #f3f4f6; }
    .btn-danger { background: #ef4444; color: #fff; }
    .btn-danger:hover { background: #dc2626; }
    .btn-dark { background: #111827; color: #fff; }
    .btn-dark:hover { background: #000; }
    .btn-track { background: #f0e6de; color: #6b2c00; border: 1px solid #eee1d6; }
    .btn-track:hover { background: #e5d5c9; }

    @media (max-width: 768px) {
        .info-grid { grid-template-columns: 1fr; }
        .action-bar { flex-direction: column; }
        .btn { width: 100%; justify-content: center; }
    }
</style>
</head>
<body>

<header class="header">
  <a href="../../main.php" class="logo"><i class="fa-solid fa-house"></i> FurniHome</a>
  <div class="header-icons">
    <a href="my_rewards.php" class="header-nav-item"><i class="fa-solid fa-gift"></i><span>Rewards</span></a>
    <a href="wishlist.php" class="header-nav-item">
        <i class="fa-solid fa-heart"></i><span>Wishlist</span>
        <?php if($wishlistCount>0):?><span class="badge-ui"><?= $wishlistCount ?></span><?php endif;?>
    </a>
    <a href="cart.php" class="cart-btn-ui">
        <i class="fa-solid fa-cart-shopping"></i><span>Cart</span>
        <?php if($cartItemCount>0):?><span class="badge-ui"><?= $cartItemCount ?></span><?php endif;?>
    </a>
  </div>
</header>

<div class="container">

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
        <h1 class="page-title">Order #<?= htmlspecialchars($order['id']) ?></h1>
        <a href="../../profile.php" class="btn btn-back"><i class="fas fa-arrow-left"></i> Back to Profile</a>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 10px; margin-bottom: 20px; border: 1px solid #bbf7d0; font-weight: bold;">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <div class="card info-grid">
        
        <div class="info-box">
            <h4>Order Summary</h4>
            <p><strong>Date Placed:</strong> <?= date('d M Y, h:i A', strtotime($order['created_at'] ?? $order['date'] ?? 'now')) ?></p>
            <p style="margin-top: 15px; display: flex; align-items: center; gap: 10px;">
                <strong>Order Status:</strong> <?= getStatusBadge($order['status'] ?? 'Pending') ?>
            </p>
            <p><strong>Total Paid:</strong> <span style="color: #16a34a; font-weight: bold; font-size: 1.1em;">RM <?= number_format($total, 2) ?></span></p>
        </div>

        <div class="info-box">
            <h4>Fulfillment Details</h4>
            <?php if ($is_pickup): ?>
                <p style="color: #b45309; font-weight: bold; margin-bottom: 8px;"><i class="fas fa-store"></i> Store Pickup</p>
                <p><strong>Collection Point:</strong><br>Lot 123, Jalan Perindustrian,<br>47500 Subang Jaya, Selangor</p>
            <?php else: ?>
                <p style="color: #0369a1; font-weight: bold; margin-bottom: 8px;"><i class="fas fa-truck"></i> Home Delivery</p>
                <p><strong>Recipient:</strong><br><?= $display_recipient ?></p>
                <p style="margin-top: 8px;"><strong>Shipping Address:</strong><br><?= nl2br(htmlspecialchars($order['address'] ?? $order['shipping_address'] ?? 'No address provided')) ?></p>
            <?php endif; ?>
        </div>

        <div class="info-box">
            <h4><i class="fas fa-credit-card"></i> Payment Details</h4>
            <p><strong>Method:</strong> <?= htmlspecialchars($order['payment_method'] ?? 'Stripe Secure Checkout') ?></p>
            
            <?php if (!empty($order['card_last4'])): ?>
                <p style="margin: 10px 0;">
                    <strong>Card Used:</strong> <br>
                    <span style="font-family: monospace; font-size: 16px; letter-spacing: 1px;">**** **** **** <?= htmlspecialchars($order['card_last4']) ?></span> 
                    <span style="text-transform: uppercase; font-size: 11px; background: #e2e8f0; padding: 2px 6px; border-radius: 4px; color: #333; font-weight: bold; margin-left: 5px;"><?= htmlspecialchars($order['card_brand'] ?? 'CARD') ?></span>
                </p>
            <?php endif; ?>
            
            <p style="font-size: 12px; color: #777; margin-top: 10px; word-break: break-all;">
                <strong>Ref ID:</strong> <?= htmlspecialchars($order['stripe_session_id'] ?? 'N/A') ?>
            </p>
            <p><strong>Status:</strong> <?= htmlspecialchars($order['payment_status'] ?? 'Pending') ?></p>
        </div>

    </div>

    <div class="card">
        <h3 style="margin-top: 0; color: #111;">Items Ordered</h3>
        <?php if (empty($details)): ?>
            <p style="color: #777;">No items found for this order.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table class="items-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="right">Qty</th>
                            <th class="right">Unit Price</th>
                            <th class="right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($details as $item): 
                            $qty = (int)($item['quantity'] ?? 0);
                            $price = (float)($item['price'] ?? 0);
                        ?>
                        <tr>
                            <td>
                                <div class="item-name"><?= htmlspecialchars($item['product_name'] ?? 'Product') ?></div>
                                <div class="item-meta">Color: <?= htmlspecialchars($item['color'] ?? 'Default') ?></div>
                            </td>
                            <td class="right"><?= $qty ?></td>
                            <td class="right">RM <?= number_format($price, 2) ?></td>
                            <td class="right" style="font-weight: bold; color: #6b2c00;">RM <?= number_format($qty * $price, 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 style="margin-top: 0; color: #111;">Order Support Chat</h3>
        <p style="font-size: 13px; color: #666; margin-bottom: 15px;">Need help with this specific order? Chat directly with our support team here.</p>
        
        <div style="height: 350px; overflow-y: auto; background: #faf7f4; padding: 15px; border: 1px solid #eee1d6; border-radius: 12px; margin-bottom: 15px;">
            <?php if (empty($messages)): ?>
                <p style="text-align: center; color: #999; margin-top: 120px;">No messages yet. Say hello to our support team!</p>
            <?php else: ?>
                <?php foreach ($messages as $m): 
                    $is_me = ($m['sender_id'] == $userId);
                    $align = $is_me ? 'text-align: right;' : 'text-align: left;';
                    $bg = $is_me ? 'background: #6b2c00; color: white;' : 'background: #e2e8f0; color: #333;';
                    $senderName = $is_me ? 'You' : htmlspecialchars($m['first_name']) . ($m['role'] === 'Admin' ? ' <span style="color:#ef4444; font-weight:bold;">(Admin)</span>' : '');
                ?>
                    <div style="<?= $align ?> margin-bottom: 15px;">
                        <span style="font-size: 12px; color: #888; margin-bottom: 4px; display: block;">
                            <?= $senderName ?> - <?= date('h:i A', strtotime($m['created_at'])) ?>
                        </span>
                        <div style="display: inline-block; padding: 10px 15px; border-radius: 15px; <?= $bg ?> max-width: 75%; text-align: left; font-size: 15px; line-height: 1.4;">
                            <?= nl2br(htmlspecialchars($m['message_text'])) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <form method="POST" style="display: flex; gap: 10px;">
            <input type="hidden" name="action" value="send_message">
            <input type="text" name="message_text" placeholder="Type your message to support..." required style="flex-grow: 1; padding: 14px; border: 1px solid #ddd; border-radius: 10px; outline: none; font-size: 15px;">
            <button type="submit" class="btn btn-primary" style="border-radius: 10px;">
                <i class="fas fa-paper-plane"></i> Send
            </button>
        </form>
    </div>

    <div class="card action-bar">
        
        <?php if ($order['status'] === 'Pending' && !empty($order['stripe_session_id'])): ?>
            <a href="../../resume_payment.php?session_id=<?= urlencode($order['stripe_session_id']) ?>" class="btn btn-primary" style="background: #16a34a;">
                <i class="fas fa-credit-card"></i> Pay Now
            </a>
        <?php endif; ?>

        <?php if (($order['payment_status'] ?? '') === 'Paid' || $order['status'] !== 'Pending'): ?>
            <a href="../../order/receipt.php?id=<?= urlencode($order['id']) ?>" target="_blank" class="btn btn-dark">
                <i class="fas fa-file-pdf"></i> Download E-Receipt
            </a>
        <?php endif; ?>

        <?php if (in_array($order['status'], ['Processing', 'Shipped', 'Received', 'Delivered'])): ?>
            <button type="button" onclick="openTrackingModal('<?= urlencode($order['id']) ?>')" class="btn btn-track">
                <i class="fas fa-truck-fast"></i> Track Order
            </button>
        <?php endif; ?>

        <?php if ($order['status'] === 'Shipped' && !$is_pickup): ?>
            <form action="../../order/mark_received.php" method="POST" style="margin: 0;">
                <input type="hidden" name="order_id" value="<?= htmlspecialchars($order['id']) ?>">
                <button type="submit" onclick="return confirm('Confirm you have safely received this delivery?');" class="btn" style="background: #10b981; color: white;">
                    <i class="fas fa-box-open"></i> Confirm Received
                </button>
            </form>
        <?php endif; ?>

        <?php if (in_array($order['status'], ['Pending', 'Processing'])): ?>
            <div style="margin-left: auto; display: flex; gap: 10px; align-items: center; border-left: 2px solid #eee; padding-left: 15px;">
                <form action="../../order/cancel_order.php" method="POST" style="margin: 0; display: flex; gap: 10px;" onsubmit="return confirm('Are you sure you want to cancel this order? This action cannot be undone.');">
                    <input type="hidden" name="order_id" value="<?= htmlspecialchars($order['id']) ?>">
                    <select name="cancel_reason" required style="padding: 10px; border-radius: 8px; border: 1px solid #ccc; font-size: 13px; outline: none;">
                        <option value="" disabled selected>Select Cancel Reason...</option>
                        <option value="Changed my mind">Changed my mind</option>
                        <option value="Found a better price elsewhere">Found a better price elsewhere</option>
                        <option value="Ordered the wrong item">Ordered the wrong item</option>
                        <option value="Other">Other</option>
                    </select>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-times-circle"></i> Cancel
                    </button>
                </form>
            </div>
        <?php endif; ?>

    </div>
</div>

<div id="trackingModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="position: relative; width: 90%; max-width: 600px;">
        <button onclick="closeTrackingModal()" style="position: absolute; top: -15px; right: -15px; background: white; color: #111; border: none; border-radius: 50%; width: 36px; height: 36px; font-size: 24px; line-height: 1; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.2); z-index: 10; display: flex; align-items: center; justify-content: center; transition: 0.2s;">
            &times;
        </button>
        <div style="width: 100%; height: 85vh; border-radius: 20px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,0.3); background: #fff;">
            <iframe id="trackingIframe" src="" style="width: 100%; height: 100%; border: none;"></iframe>
        </div>
    </div>
</div>

<script>
    function openTrackingModal(orderId) {
        document.getElementById('trackingIframe').src = '../../order/tracking.php?id=' + orderId + '&nomenu=1';
        document.getElementById('trackingModal').style.display = 'flex';
        document.body.style.overflow = 'hidden'; 
    }
                            
    function closeTrackingModal() {
        document.getElementById('trackingModal').style.display = 'none';
        document.getElementById('trackingIframe').src = ''; 
        document.body.style.overflow = 'auto'; 
    }
</script>

</body>
</html>