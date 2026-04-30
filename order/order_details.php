<?php
require_once 'order_base.php';

// Check Login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member';
$order_id = $_GET['id'] ?? null;

if (!$order_id) {
    header("Location: order_list.php");
    exit;
}

// ============================================================================
//                          Handle Form Submissions
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Admin updates status
    if ($action === 'update_status' && $role === 'Admin') {
        $status = $_POST['status'] ?? '';
        $payment_status = $_POST['payment_status'] ?? '';
        
        $stmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ? WHERE id = ?");
        $stmt->execute([$status, $payment_status, $order_id]);
        
        header("Location: order_details.php?id=$order_id&msg=" . urlencode("Status updated successfully!"));
        exit;
    }

    // Admin updates structured shipping address AND recipient name
    if ($action === 'update_address' && $role === 'Admin') {
        $r_name   = trim($_POST['r_name'] ?? '');
        $r_apt    = trim($_POST['r_apt'] ?? '');
        $r_street = trim($_POST['r_street'] ?? '');
        $r_city   = trim($_POST['r_city'] ?? '');
        $r_state  = trim($_POST['r_state'] ?? '');
        $r_zip    = trim($_POST['r_zip'] ?? '');

        // Combine only the location parts into the master address string
        $new_address = "";
        if (!empty($r_apt)) {
            $new_address .= $r_apt . " ";
        }
        $new_address .= $r_street . "\n" . $r_city . ", " . $r_state . " " . $r_zip;

        // Save the Recipient Name AND the Shipping Address to the database
        if (!empty($r_name) && !empty($r_street)) {
            $stmt = $pdo->prepare("UPDATE orders SET recipient_name = ?, shipping_address = ?, address = ? WHERE id = ?");
            $stmt->execute([$r_name, $new_address, $new_address, $order_id]); 
            
            header("Location: order_details.php?id=$order_id&msg=" . urlencode("Shipping details & Recipient Name updated successfully!"));
            exit;
        }
    }

    // Member cancels order
    if ($action === 'cancel_order' && $role === 'Member') {
        $stmt = $pdo->prepare("UPDATE orders SET status = 'Cancelled' WHERE id = ? AND user_id = ? AND status = 'Pending'");
        $stmt->execute([$order_id, $user_id]);
        header("Location: order_details.php?id=$order_id");
        exit;
    }

    // Real-Time Chat Message
    if ($action === 'send_message') {
        $message_text = trim($_POST['message_text'] ?? '');
        if ($message_text !== '') {
            $stmt = $pdo->prepare("INSERT INTO messages (order_id, sender_id, message_text) VALUES (?, ?, ?)");
            $stmt->execute([$order_id, $user_id, $message_text]);
        }
        header("Location: order_details.php?id=$order_id");
        exit;
    }
}

// ============================================================================
//                                 Fetch Data
// ============================================================================
$stmt = $pdo->prepare("SELECT o.*, u.first_name, u.last_name FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_OBJ);

if (!$order || ($role !== 'Admin' && $order->user_id != $user_id)) {
    header("Location: order_list.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM order_details WHERE order_id = ?");
$stmt->execute([$order_id]);
$details = $stmt->fetchAll(PDO::FETCH_OBJ);

$stmt = $pdo->prepare("SELECT m.*, u.first_name, u.role FROM messages m JOIN users u ON m.sender_id = u.id WHERE m.order_id = ? ORDER BY m.created_at ASC");
$stmt->execute([$order_id]);
$messages = $stmt->fetchAll(PDO::FETCH_OBJ);

// Format names & addresses
$is_pickup = (strpos(strtolower($order->shipping_address ?? $order->address ?? ''), 'pickup') !== false);
$display_address = $is_pickup ? "Lot 123, Jalan Perindustrian, 47500 Subang Jaya, Selangor" : htmlspecialchars($order->shipping_address ?? $order->address ?? 'No address provided');

// GRAB THE RECIPIENT NAME (Fallback to account name if empty)
$display_recipient = !empty($order->recipient_name) ? htmlspecialchars($order->recipient_name) : htmlspecialchars($order->first_name . ' ' . $order->last_name);

$fulfillment_badge = $is_pickup 
    ? '<span style="background: #fde68a; color: #b45309; padding: 4px 10px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-left: 12px; display: inline-flex; align-items: center;"><i class="fas fa-store" style="margin-right: 6px;"></i> Store Pickup</span>' 
    : '<span style="background: #e0f2fe; color: #0369a1; padding: 4px 10px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-left: 12px; display: inline-flex; align-items: center;"><i class="fas fa-truck" style="margin-right: 6px;"></i> Home Delivery</span>';

$page_title = 'Order Details #' . htmlspecialchars($order->id);
include '_head_panel.php';
?>

<?php if (isset($_GET['msg'])): ?>
    <div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #bbf7d0; font-weight: bold;">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom: 20px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
        <h2 style="margin: 0; display: flex; align-items: center; color: white;">Order #<?= htmlspecialchars($order->id) ?> Details <?= $fulfillment_badge ?></h2>
        
        <div style="display: flex; gap: 15px; align-items: center;">
            <?php if (($order->payment_status ?? '') === 'Paid'): ?>
                <a href="receipt.php?id=<?= urlencode($order->id) ?>" target="_blank" style="background: #111827; color: white; text-decoration: none; padding: 6px 15px; border-radius: 6px; font-size: 13px; font-weight: bold; display: flex; align-items: center; gap: 6px; transition: 0.2s;">
                    <i class="fas fa-file-invoice"></i> E-Receipt
                </a>
            <?php endif; ?>
            <a href="order_list.php" style="background: #ffffff; color: #ea580c; text-decoration: none; padding: 6px 15px; border-radius: 6px; font-size: 13px; font-weight: bold; display: flex; align-items: center; gap: 6px; box-shadow: 0 2px 5px rgba(0,0,0,0.15); transition: 0.2s;">
                <i class="fas fa-arrow-left"></i> Back to Orders
            </a>
        </div>
    </div>
    
    <div class="card-body">
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 20px;">
            
            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <h4 style="margin-top: 0; color: #334155;"><i class="fas fa-user"></i> Customer Information</h4>
                <p><strong>Account Name:</strong> <?= htmlspecialchars($order->first_name . ' ' . $order->last_name) ?></p>
                <p><strong>Date:</strong> <?= date('d M Y, h:i A', strtotime($order->created_at)) ?></p>
                
                <hr style="border: 0; border-top: 1px dashed #cbd5e1; margin: 10px 0;">
                
                <p><strong>Recipient Name:</strong><br> <?= $display_recipient ?></p>
                <p style="margin-top: 8px;"><strong>Destination:</strong><br> <?= nl2br($display_address) ?></p>
            </div>
            
            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <h4 style="margin-top: 0; color: #334155;"><i class="fas fa-box"></i> Order Status</h4>
                <p><strong>Status:</strong> <span style="color: #0ea5e9; font-weight: bold;"><?= htmlspecialchars($order->status) ?></span></p>
                <p><strong>Total:</strong> <span style="font-size: 1.2em; font-weight: bold; color: #16a34a;">RM <?= number_format($order->total_price, 2) ?></span></p>
                
                <?php if ($role === 'Member' && $order->status === 'Pending'): ?>
                    <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this order?');" style="margin-top: 10px;">
                        <input type="hidden" name="action" value="cancel_order">
                        <button type="submit" style="background: #ef4444; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer;">Cancel Order</button>
                    </form>
                <?php endif; ?>
            </div>

            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <h4 style="margin-top: 0; color: #334155;"><i class="fas fa-credit-card"></i> Payment Details</h4>
                <p><strong>Status:</strong> <?= htmlspecialchars($order->payment_status ?? 'Pending') ?></p>
                <p><strong>Method:</strong> <?= htmlspecialchars($order->payment_method ?? 'Stripe Secure Checkout') ?></p>
                
                <?php if (!empty($order->card_last4)): ?>
                    <p style="margin: 8px 0;">
                        <strong>Card:</strong> <span style="font-family: monospace; font-size: 15px; letter-spacing: 1px;">**** <?= htmlspecialchars($order->card_last4) ?></span>
                        <span style="text-transform: uppercase; font-size: 11px; background: #cbd5e1; padding: 2px 6px; border-radius: 4px; color: #0f172a; font-weight: bold; margin-left: 5px;"><?= htmlspecialchars($order->card_brand ?? 'CARD') ?></span>
                    </p>
                <?php endif; ?>
                
                <p style="font-size: 12px; color: #64748b; margin-top: 10px; word-break: break-all;">
                    <strong>Transaction ID:</strong><br><?= htmlspecialchars($order->stripe_session_id ?? 'N/A') ?>
                </p>
            </div>

        </div>

        <?php if ($role === 'Admin'): ?>
            <div style="background: #fffbeb; padding: 20px; border: 1px solid #fde68a; border-radius: 8px; margin-bottom: 20px;">
                
                <h4 style="margin-top: 0; color: #d97706;">Admin Controls: Update Status</h4>
                <form method="POST" style="display: flex; gap: 15px; align-items: flex-end; margin-bottom: 20px;">
                    <input type="hidden" name="action" value="update_status">
                    <div>
                        <label style="display: block; font-size: 14px; margin-bottom: 5px;">Order Status</label>
                        <select name="status" style="padding: 8px; border-radius: 4px; border: 1px solid #ccc;">
                            <option value="Pending" <?= $order->status == 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Processing" <?= $order->status == 'Processing' ? 'selected' : '' ?>>Processing</option>
                            <option value="Shipped" <?= $order->status == 'Shipped' ? 'selected' : '' ?>>Shipped</option>
                            <option value="Received" <?= $order->status == 'Received' ? 'selected' : '' ?>>Received</option>
                            <option value="Cancelled" <?= $order->status == 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 14px; margin-bottom: 5px;">Payment Status</label>
                        <select name="payment_status" style="padding: 8px; border-radius: 4px; border: 1px solid #ccc;">
                            <option value="Pending" <?= ($order->payment_status ?? 'Pending') == 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Paid" <?= ($order->payment_status ?? '') == 'Paid' ? 'selected' : '' ?>>Paid</option>
                            <option value="Failed" <?= ($order->payment_status ?? '') == 'Failed' ? 'selected' : '' ?>>Failed</option>
                            <option value="Refunded" <?= ($order->payment_status ?? '') == 'Refunded' ? 'selected' : '' ?>>Refunded</option>
                        </select>
                    </div>
                    <button type="submit" style="background: #d97706; color: white; border: none; padding: 9px 15px; border-radius: 4px; cursor: pointer;">Save Updates</button>
                </form>

                <hr style="border: none; border-top: 1px dashed #fcd34d; margin: 20px 0;">

                <h4 style="margin-top: 0; color: #d97706;">Admin Controls: Edit Structured Address</h4>
                <?php if ($is_pickup): ?>
                    <p style="font-size: 13px; color: #92400e; margin: 0;"><i>This is a Store Pickup order. Address editing is disabled.</i></p>
                <?php else: ?>
                    <p style="font-size: 12px; color: #666; margin-bottom: 10px;"><strong>Current Formatted Output:</strong><br><?= $display_recipient ?><br><?= nl2br(htmlspecialchars($order->shipping_address ?? $order->address ?? '')) ?></p>
                    
                    <form method="POST" style="background: #fff; padding: 15px; border-radius: 6px; border: 1px solid #fcd34d;">
                        <input type="hidden" name="action" value="update_address">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                            
                            <div>
                                <label style="display: block; font-size: 12px; margin-bottom: 4px;">Recipient Name</label>
                                <input type="text" name="r_name" value="<?= $display_recipient ?>" required style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 12px; margin-bottom: 4px;">Apt, Suite, Unit (Optional)</label>
                                <input type="text" name="r_apt" placeholder="Apt 4B" style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <label style="display: block; font-size: 12px; margin-bottom: 4px;">Street Address</label>
                                <input type="text" name="r_street" required placeholder="123 Main St" style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 12px; margin-bottom: 4px;">City</label>
                                <input type="text" name="r_city" required placeholder="Kuala Lumpur" style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <div>
                                    <label style="display: block; font-size: 12px; margin-bottom: 4px;">State</label>
                                    <input type="text" name="r_state" required placeholder="e.g. Selangor" style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                                </div>
                                <div>
                                    <label style="display: block; font-size: 12px; margin-bottom: 4px;">ZIP Code</label>
                                    <input type="text" name="r_zip" required style="width: 100%; padding: 6px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                                </div>
                            </div>
                        </div>
                        <button type="submit" onclick="return confirm('Overwrite shipping address and recipient name with these details?');" style="background: #d97706; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; width: 100%;">Update Formatted Address</button>
                    </form>
                <?php endif; ?>

            </div>
        <?php endif; ?>

        <h3 style="margin-bottom: 10px;">Items Ordered</h3>
        <table style="width: 100%; border-collapse: collapse; text-align: left; margin-bottom: 30px;">
            <tr style="background-color: #f1f5f9; border-bottom: 2px solid #cbd5e1;">
                <th style="padding: 10px;">Product</th>
                <th style="padding: 10px;">Quantity</th>
                <th style="padding: 10px;">Price</th>
                <th style="padding: 10px;">Subtotal</th>
            </tr>
            <?php foreach ($details as $d): ?>
            <tr style="border-bottom: 1px solid #e2e8f0;">
                <td style="padding: 10px;"><?= htmlspecialchars($d->product_name) ?></td>
                <td style="padding: 10px;"><?= htmlspecialchars($d->quantity) ?></td>
                <td style="padding: 10px;">RM <?= number_format($d->price, 2) ?></td>
                <td style="padding: 10px;">RM <?= number_format($d->quantity * $d->price, 2) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 style="margin: 0;">Order Support Chat</h3>
    </div>
    <div class="card-body">
        <div style="height: 300px; overflow-y: auto; background: #f8fafc; padding: 15px; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 15px;">
            <?php if (empty($messages)): ?>
                <p style="text-align: center; color: #94a3b8; margin-top: 100px;">No messages yet. Send a message to start chatting.</p>
            <?php else: ?>
                <?php foreach ($messages as $m): 
                    $is_me = ($m->sender_id == $user_id);
                    $align = $is_me ? 'text-align: right;' : 'text-align: left;';
                    $bg = $is_me ? 'background: #0ea5e9; color: white;' : 'background: #e2e8f0; color: #333;';
                ?>
                    <div style="<?= $align ?> margin-bottom: 15px;">
                        <span style="font-size: 12px; color: #64748b; margin-bottom: 4px; display: block;">
                            <?= htmlspecialchars($m->first_name) ?> <?= $m->role === 'Admin' ? '<span style="color:red;">(Admin)</span>' : '' ?> - <?= date('h:i A', strtotime($m->created_at)) ?>
                        </span>
                        <div style="display: inline-block; padding: 10px 15px; border-radius: 15px; <?= $bg ?> max-width: 70%; text-align: left;">
                            <?= nl2br(htmlspecialchars($m->message_text)) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <form method="POST" style="display: flex; gap: 10px;">
            <input type="hidden" name="action" value="send_message">
            <input type="text" name="message_text" placeholder="Type your message here..." required style="flex-grow: 1; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
            <button type="submit" style="background: #16a34a; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer;">Send</button>
        </form>
    </div>
</div>

<?php include '_foot_panel.php'; ?>