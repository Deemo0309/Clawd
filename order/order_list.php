<?php
require_once 'order_base.php';
//-----------------------------------------------------------------------------

if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php"); 
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'Member';

$search = $_GET['search'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$sort_order = isset($_GET['sort']) && $_GET['sort'] === 'asc' ? 'ASC' : 'DESC';
$active_tab = $_GET['tab'] ?? 'all';
$fulfillment = $_GET['fulfillment'] ?? 'all'; 

$status_filter = '';
switch ($active_tab) {
    case 'pending': $status_filter = " AND o.status = 'Pending'"; break;
    case 'processing': $status_filter = " AND o.status = 'Processing'"; break;
    case 'shipped': $status_filter = " AND o.status = 'Shipped'"; break;
    case 'received': $status_filter = " AND o.status = 'Received'"; break;
    case 'cancelled': $status_filter = " AND o.status = 'Cancelled'"; break;
}

// APPLY FULFILLMENT FILTER (FIXED: Removed the 'o.address' column)
if ($fulfillment === 'pickup') {
    $status_filter .= " AND o.shipping_address LIKE '%pickup%'";
} elseif ($fulfillment === 'delivery') {
    $status_filter .= " AND o.shipping_address NOT LIKE '%pickup%'";
}

if ($role === 'Admin') {
    $search_query = "";
    $params = [];

    if (!empty($search)) {
        $search_query = " AND (o.id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
        $search_param = "%$search%";
        array_push($params, $search_param, $search_param, $search_param);
    }

    $sql = "SELECT o.*, u.first_name, u.last_name 
            FROM orders o JOIN users u ON o.user_id = u.id 
            WHERE 1=1 $search_query $status_filter";
    
    if (!empty($start_date)) { $sql .= " AND DATE(o.created_at) >= ?"; $params[] = $start_date; }
    if (!empty($end_date)) { $sql .= " AND DATE(o.created_at) <= ?"; $params[] = $end_date; }

    $sql .= " ORDER BY o.created_at $sort_order";
    
    $stmt = $_db->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_OBJ);
    $page_title = 'Order Listing';
    
} else {
    $search_query = "";
    $params = [$user_id];

    if (!empty($search)) {
        $search_query = " AND o.id LIKE ?"; 
        $params[] = "%$search%";
    }

    $sql = "SELECT o.* FROM orders o WHERE o.user_id = ? $search_query $status_filter";
            
    if (!empty($start_date)) { $sql .= " AND DATE(o.created_at) >= ?"; $params[] = $start_date; }
    if (!empty($end_date)) { $sql .= " AND DATE(o.created_at) <= ?"; $params[] = $end_date; }

    $sql .= " ORDER BY o.created_at $sort_order";
            
    $stmt = $_db->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_OBJ);
    $page_title = 'Member: My Order History';
}

include '_head_panel.php'; 
?>

<?php if (isset($_GET['msg'])): ?>
    <div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #bbf7d0; font-weight: bold;">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom: 20px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
    <div class="card-body" style="padding: 15px; display: flex; flex-direction: column; gap: 15px;">
        <form method="GET" style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($active_tab) ?>">
            
            <div style="flex-grow: 1; min-width: 200px;">
                <label style="font-size: 12px; color: #64748b; font-weight: bold;">Search</label>
                <div style="display: flex; align-items: center; border: 1px solid #e2e8f0; border-radius: 4px; padding: 0 10px; background: white;">
                    <i class="fas fa-search" style="color: #cbd5e1;"></i>
                    <input type="text" name="search" placeholder="Search ID..." value="<?= htmlspecialchars($search) ?>" style="flex-grow: 1; padding: 10px; border: none; outline: none;">
                </div>
            </div>

            <div>
                <label style="font-size: 12px; color: #64748b; font-weight: bold;">Fulfillment Type</label>
                <select name="fulfillment" style="padding: 9px; border: 1px solid #e2e8f0; border-radius: 4px; outline: none; display: block;">
                    <option value="all" <?= $fulfillment === 'all' ? 'selected' : '' ?>>All Types</option>
                    <option value="delivery" <?= $fulfillment === 'delivery' ? 'selected' : '' ?>>Home Delivery</option>
                    <option value="pickup" <?= $fulfillment === 'pickup' ? 'selected' : '' ?>>Store Pickup</option>
                </select>
            </div>

            <div>
                <label style="font-size: 12px; color: #64748b; font-weight: bold;">Start Date</label>
                <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" style="padding: 9px; border: 1px solid #e2e8f0; border-radius: 4px; outline: none; display: block;">
            </div>
            <div>
                <label style="font-size: 12px; color: #64748b; font-weight: bold;">End Date</label>
                <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" style="padding: 9px; border: 1px solid #e2e8f0; border-radius: 4px; outline: none; display: block;">
            </div>
            <div>
                <label style="font-size: 12px; color: #64748b; font-weight: bold;">Sort</label>
                <select name="sort" style="padding: 9px; border: 1px solid #e2e8f0; border-radius: 4px; outline: none; display: block;">
                    <option value="desc" <?= $sort_order === 'DESC' ? 'selected' : '' ?>>Newest</option>
                    <option value="asc" <?= $sort_order === 'ASC' ? 'selected' : '' ?>>Oldest</option>
                </select>
            </div>
            <div style="display: flex; gap: 5px;">
                <button type="submit" style="background: #0ea5e9; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: bold;">Filter</button>
                <a href="order_list.php" style="background: #e2e8f0; color: #475569; text-decoration: none; padding: 10px 15px; border-radius: 6px; font-weight: bold;">Reset</a>
            </div>
        </form>
        <div style="text-align: right;">
            <a href="<?= $role === 'Admin' ? 'order_reporting_admin.php' : 'order_reporting_member.php' ?>" style="background: #f97316; color: white; border: none; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; display: inline-block; box-shadow: 0 2px 4px rgba(249, 115, 22, 0.2);">
                <i class="fas fa-chart-pie" style="margin-right: 5px;"></i> <?= $role === 'Admin' ? 'View Revenue Report' : 'View My Spending Report' ?>
            </a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header" style="padding: 0; background: white; border-bottom: 1px solid #e2e8f0; overflow-x: auto;">
        <div style="display: flex; list-style: none; margin: 0; padding: 0; font-size: 1.1em; min-width: 600px;">
            <?php 
            $tabs = ['all' => 'All', 'pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'received' => 'Received', 'cancelled' => 'Cancelled'];
            foreach ($tabs as $tab_id => $tab_label): 
                $active = ($active_tab === $tab_id);
                $color = $active ? '#f97316' : '#64748b'; 
                $border = $active ? '3px solid #f97316' : '3px solid transparent';
            ?>
                <a href="order_list.php?tab=<?= $tab_id ?>&fulfillment=<?= urlencode($fulfillment) ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" style="text-decoration: none; padding: 15px 30px; color: <?= $color ?>; border-bottom: <?= $border ?>; font-weight: <?= $active ? 'bold' : 'normal' ?>; transition: 0.2s; white-space: nowrap;">
                    <?= htmlspecialchars($tab_label) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    
    <div class="card-body">

        <?php if ($role === 'Admin'): ?>
        <form action="batch_process.php" method="POST">
            <div style="background: #f8fafc; padding: 12px 15px; border-bottom: 1px solid #e2e8f0; display: flex; gap: 10px; align-items: center;">
                <strong style="color: #475569; font-size: 14px;"><i class="fas fa-layer-group"></i> Bulk Actions:</strong>
                <select name="bulk_action" style="padding: 6px; border-radius: 4px; border: 1px solid #ccc; outline: none; font-size: 13px;">
                    <option value="">-- Choose Status Update --</option>
                    <option value="mark_processing">Mark as Processing</option>
                    <option value="mark_shipped">Mark as Shipped</option>
                    <option value="mark_cancelled">Mark as Cancelled</option>
                </select>
                <button type="submit" onclick="return confirm('Are you sure you want to apply this status to all selected orders?');" style="background: #0f172a; color: white; border: none; padding: 7px 15px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 13px;">Apply</button>
            </div>
        <?php endif; ?>
        <table style="width: 100%; border-collapse: collapse; text-align: left;">
            <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                
                <?php if ($role === 'Admin'): ?>
                    <th style="padding: 15px; width: 40px;">
                        <input type="checkbox" id="selectAll" onclick="toggleAll(this)" style="cursor: pointer; transform: scale(1.2);">
                    </th>
                <?php endif; ?>

                <th style="padding: 15px;">Order ID</th>
                <?php if ($role === 'Admin'): ?><th style="padding: 15px;">Customer</th><?php endif; ?>
                <th style="padding: 15px;">Date & Type</th>
                <th style="padding: 15px;">Total Price</th>
                <th style="padding: 15px;">Status</th>
                <th style="padding: 15px; text-align: right;">Action</th>
            </tr>
            <?php foreach ($orders as $o): 
                // FIXED: Removed the 'address' fallback here as well
                $is_pickup = (strpos(strtolower($o->shipping_address ?? ''), 'pickup') !== false);
            ?>
            <tr style="border-bottom: 1px solid #e2e8f0;">
                
                <?php if ($role === 'Admin'): ?>
                    <td style="padding: 15px;">
                        <input type="checkbox" name="order_ids[]" value="<?= htmlspecialchars($o->id) ?>" class="order-checkbox" style="cursor: pointer; transform: scale(1.2);">
                    </td>
                <?php endif; ?>

                <td style="padding: 15px; color: #0ea5e9; font-weight: bold;"><?= htmlspecialchars($o->id) ?></td>
                <?php if ($role === 'Admin'): ?>
                    <td style="padding: 15px;"><?= htmlspecialchars($o->first_name . ' ' . $o->last_name) ?></td>
                <?php endif; ?>
                <td style="padding: 15px;">
                    <?= date('d M Y, h:i A', strtotime($o->created_at)) ?><br>
                    <span style="font-size:12px; color:#64748b; font-weight:bold;">
                        <?= $is_pickup ? '<i class="fas fa-store"></i> Store Pickup' : '<i class="fas fa-truck"></i> Home Delivery' ?>
                    </span>
                </td>
                <td style="padding: 15px; font-weight: bold;">RM <?= number_format($o->total_price, 2) ?></td>
                <td style="padding: 15px;">
                    <strong><?= htmlspecialchars($o->status) ?></strong>
                    <?php if ($o->status === 'Cancelled' && !empty($o->cancel_reason)): ?>
                        <div style="font-size: 0.85em; color: #dc2626; margin-top: 4px; max-width: 200px;"><strong>Reason:</strong> <?= htmlspecialchars($o->cancel_reason) ?></div>
                    <?php endif; ?>
                </td>
                <td style="padding: 15px; text-align: right;">
                    <div style="display: flex; gap: 5px; justify-content: flex-end; align-items: center; flex-wrap: wrap;">
                        
                        <?php if ($role === 'Member' && $o->status === 'Pending' && !empty($o->stripe_session_id)): ?>
                            <a href="../resume_payment.php?session_id=<?= urlencode($o->stripe_session_id) ?>" style="background: #16a34a; color: white; text-decoration: none; padding: 6px 12px; border-radius: 4px; font-weight: bold; font-size: 13px;">Pay Now</a>
                        <?php endif; ?>

                        <?php if ($o->status === 'Shipped'): ?>
                            <?php if ($role === 'Admin' && $is_pickup): ?>
                                <button type="button" onclick="confirmReceived('<?= htmlspecialchars($o->id) ?>')" class="btn" style="background: #10b981; border: none; color: white; padding: 6px 12px; font-size: 13px; border-radius: 4px; cursor: pointer; font-weight: bold;">Mark Collected</button>
                            <?php elseif ($role === 'Member' && !$is_pickup): ?>
                                <button type="button" onclick="confirmReceived('<?= htmlspecialchars($o->id) ?>')" class="btn" style="background: #10b981; border: none; color: white; padding: 6px 12px; font-size: 13px; border-radius: 4px; cursor: pointer; font-weight: bold;">Order Received</button>
                            <?php endif; ?>
                        <?php endif; ?>

                        <a href="order_details.php?id=<?= urlencode($o->id) ?>" class="btn btn-primary" style="padding: 6px 12px; font-size: 13px;">Details</a>
                        
                        <?php if ($o->status === 'Processing' || $o->status === 'Shipped' || $o->status === 'Received'): ?>
                            <button type="button" onclick="openTrackingModal('<?= urlencode($o->id) ?>')" class="btn btn-success" style="padding: 6px 12px; font-size: 13px; background: #0ea5e9; border: none; color: white; cursor: pointer; border-radius: 4px;">Track</button>
                        <?php endif; ?>

                        <?php if ($role === 'Member' && ($o->status === 'Pending' || $o->status === 'Processing')): ?>
                            <button type="button" onclick="alert('Open order details to cancel.');" style="background: #ef4444; color: white; border: none; padding: 6px 10px; border-radius: 4px; cursor: pointer; font-size: 12px; font-weight: bold;">Cancel</button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        
        <?php if ($role === 'Admin'): ?>
        </form>
        <?php endif; ?>
        <?php if (empty($orders)): ?>
            <div style="padding: 60px 20px; text-align: center; color: #64748b;">
                <i class="fas fa-box-open" style="font-size: 40px; margin-bottom: 15px; color: #cbd5e1;"></i>
                <p style="font-size: 1.1em; margin: 0;">No orders found matching your search or filters.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<form id="markReceivedForm" action="mark_received.php" method="POST" style="display: none;">
    <input type="hidden" name="order_id" id="receivedOrderId" value="">
</form>

<div id="trackingModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="position: relative; width: 90%; max-width: 600px;">
        <button type="button" onclick="closeTrackingModal()" style="position: absolute; top: -15px; right: -15px; background: white; color: #111; border: none; border-radius: 50%; width: 36px; height: 36px; font-size: 24px; line-height: 1; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.2); z-index: 10; display: flex; align-items: center; justify-content: center; transition: 0.2s;">
            &times;
        </button>
        <div style="width: 100%; height: 85vh; border-radius: 20px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,0.3); background: #fff;">
            <iframe id="trackingIframe" src="" style="width: 100%; height: 100%; border: none;"></iframe>
        </div>
    </div>
</div>

<script>
// Select All Checkboxes
function toggleAll(source) {
    let checkboxes = document.querySelectorAll('.order-checkbox');
    for(let i=0; i<checkboxes.length; i++) {
        checkboxes[i].checked = source.checked;
    }
}

// Mark Received Form Submission Fix
function confirmReceived(orderId) {
    if(confirm('Are you sure you want to mark this order as Received/Collected?')) {
        document.getElementById('receivedOrderId').value = orderId;
        document.getElementById('markReceivedForm').submit();
    }
}

function openTrackingModal(orderId) {
    document.getElementById('trackingIframe').src = 'tracking.php?id=' + orderId + '&nomenu=1';
    document.getElementById('trackingModal').style.display = 'flex';
    document.body.style.overflow = 'hidden'; 
}
function closeTrackingModal() {
    document.getElementById('trackingModal').style.display = 'none';
    document.getElementById('trackingIframe').src = ''; 
    document.body.style.overflow = 'auto'; 
}
</script>

<?php include '_foot_panel.php'; ?>