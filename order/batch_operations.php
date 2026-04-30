<?php
session_start();
require_once 'order_base.php';

// Bulletproof DB Connection mapping
if (isset($_db) && !isset($pdo)) { $pdo = $_db; }

//-----------------------------------------------------------------------------
// Security: Only Admins can access this page
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../index.php");
    exit();
}

$success_count = 0;
$error_count = 0;
$message = '';
$msg_color = '#16a34a'; // Green for success

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['batch_file'])) {
    $file = $_FILES['batch_file'];
    $batch_type = $_POST['batch_type'] ?? ''; 
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // STRICTLY ALLOW CSV ONLY
        if ($ext === 'csv') {
            $handle = fopen($file['tmp_name'], "r");
            
            if ($handle !== FALSE) {
                
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    
                    // ==============================================================
                    //                       BATCH INSERTION
                    // ==============================================================
                    if ($batch_type === 'insert' && count($data) >= 9) {
                        $order_id         = trim($data[0]);
                        $user_id          = trim($data[1]);
                        $recipient_name   = trim($data[2]);
                        $shipping_address = trim($data[3]);
                        $status           = trim($data[4]);
                        $payment_status   = trim($data[5]);
                        $product_id       = trim($data[6]);
                        $quantity         = (int)trim($data[7]);
                        $color            = trim($data[8]);
                        
                        if (!empty($order_id) && is_numeric($user_id) && is_numeric($product_id) && $quantity > 0) {
                            
                            $stmtProd = $pdo->prepare("SELECT product_name, price FROM product WHERE id = ?");
                            $stmtProd->execute([$product_id]);
                            $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);

                            if ($prod) {
                                $price = (float)$prod['price'];
                                $line_total = $price * $quantity;

                                $stmtCheck = $pdo->prepare("SELECT id FROM orders WHERE id = ?");
                                $stmtCheck->execute([$order_id]);
                                
                                if (!$stmtCheck->fetch()) {
                                    $stmtOrder = $pdo->prepare("
                                        INSERT INTO orders (id, user_id, recipient_name, total_price, created_at, status, payment_status, shipping_address) 
                                        VALUES (?, ?, ?, ?, NOW(), ?, ?, ?)
                                    ");
                                    $stmtOrder->execute([$order_id, $user_id, $recipient_name, 0, $status, $payment_status, $shipping_address]);
                                }

                                $stmtDetail = $pdo->prepare("INSERT INTO order_details (order_id, product_name, quantity, price, color) VALUES (?, ?, ?, ?, ?)");
                                $stmtDetail->execute([$order_id, $prod['product_name'], $quantity, $price, $color]);

                                $pdo->prepare("UPDATE orders SET total_price = total_price + ? WHERE id = ?")->execute([$line_total, $order_id]);
                                $pdo->prepare("UPDATE product SET stock = stock - ?, sales = COALESCE(sales, 0) + ? WHERE id = ?")->execute([$quantity, $quantity, $product_id]);

                                $success_count++;
                            } else {
                                $error_count++; 
                            }
                        } else {
                            $error_count++; 
                        }
                    }
                    
                    // ==============================================================
                    //                         BATCH UPDATE
                    // ==============================================================
                    elseif ($batch_type === 'update' && count($data) >= 6) {
                        $update_order_id  = trim($data[0]);
                        $user_id          = trim($data[1]);
                        $recipient_name   = trim($data[2]);
                        $shipping_address = trim($data[3]);
                        $new_status       = trim($data[4]);
                        $payment_status   = trim($data[5]);
                        
                        if (!empty($update_order_id)) {
                            $stmt = $pdo->prepare("
                                UPDATE orders 
                                SET user_id = ?, recipient_name = ?, shipping_address = ?, status = ?, payment_status = ? 
                                WHERE id = ?
                            ");
                            $stmt->execute([$user_id, $recipient_name, $shipping_address, $new_status, $payment_status, $update_order_id]);
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                    }
                    
                    // ==============================================================
                    //                         BATCH DELETE
                    // ==============================================================
                    elseif ($batch_type === 'delete' && count($data) >= 1) {
                        $delete_order_id = trim($data[0]);
                        
                        if (!empty($delete_order_id)) {
                            $pdo->prepare("DELETE FROM order_details WHERE order_id = ?")->execute([$delete_order_id]);
                            $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$delete_order_id]);
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                    } else {
                        $error_count++; 
                    }
                }
                fclose($handle);
                
                $message = "Batch $batch_type complete! $success_count row(s) processed successfully, $error_count failed.";
                if ($error_count > 0) $msg_color = '#d97706'; 
                
            } else {
                $message = 'Could not read the uploaded file.';
                $msg_color = '#dc2626';
            }
        } else {
            $message = 'Invalid file type. Please upload a .csv file.';
            $msg_color = '#dc2626';
        }
    } else {
        $message = 'Error uploading file.';
        $msg_color = '#dc2626';
    }
}

//-----------------------------------------------------------------------------
$page_title = 'Admin: Batch Operations';
include '_head_panel.php';
?>

<?php if (!empty($message)): ?>
    <div style="background: <?= $msg_color ?>; color: white; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-weight: bold;">
        <i class="fas fa-info-circle"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom: 20px; border: none; box-shadow: none; background: transparent;">
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <h2 style="margin: 0; font-weight: 800; color: #111;">
            <i class="fas fa-layer-group"></i> <?= htmlspecialchars($page_title) ?>
        </h2>
        <a href="order_list.php" class="btn btn-secondary" style="padding: 10px 20px; font-weight: bold; border-radius: 6px; background: #e2e8f0; color: #475569; text-decoration: none;">&larr; Back to Order List</a>
    </div>
</div>

<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: stretch;">

    <div style="background: #f0f9ff; padding: 25px; border-radius: 12px; border: 1px solid #bae6fd; flex: 1; min-width: 300px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); display: flex; flex-direction: column;">
        <h3 style="margin-top: 0; color: #0284c7; display: flex; align-items: center; gap: 8px;"><i class="fas fa-file-import"></i> 1. Batch Insert Orders</h3>
        <p style="font-size: 14px; color: #475569; margin-bottom: 15px;">Upload a CSV to generate full orders including line items. Group multiple items under the same Order ID.<br><br><strong>Required Format per row (9 columns):</strong><br><code style="background:#fff; padding:4px 8px; border-radius:4px; color:#c2410c; display:inline-block; margin-top:5px; border: 1px solid #e2e8f0; line-height:1.6; word-break: break-word;">order_id, user_id, recipient_name, shipping_address, status, payment_status, product_id, quantity, color</code></p>
        <form method="POST" enctype="multipart/form-data" style="margin-top: auto;">
            <input type="hidden" name="batch_type" value="insert">
            <input type="file" name="batch_file" accept=".csv" required style="margin-bottom: 15px; width: 100%; padding: 10px; background: #fff; border-radius: 6px; border: 1px solid #cbd5e1; box-sizing: border-box;">
            <button type="submit" style="padding: 12px; background: #0ea5e9; color: white; font-weight:bold; border: none; border-radius: 6px; cursor: pointer; width: 100%; transition:0.2s;">Upload & Insert</button>
        </form>
    </div>

    <div style="background: #fff7ed; padding: 25px; border-radius: 12px; border: 1px solid #fed7aa; flex: 1; min-width: 300px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); display: flex; flex-direction: column;">
        <h3 style="margin-top: 0; color: #ea580c; display: flex; align-items: center; gap: 8px;"><i class="fas fa-file-signature"></i> 2. Batch Update Orders</h3>
        <p style="font-size: 14px; color: #475569; margin-bottom: 15px;">Upload a CSV to rapidly update Addresses, Names, and Statuses. <i>(Note: Product changes are ignored to protect inventory sync)</i>.<br><br><strong>Required Format per row (6 columns):</strong><br><code style="background:#fff; padding:4px 8px; border-radius:4px; color:#c2410c; display:inline-block; margin-top:5px; border: 1px solid #e2e8f0; line-height:1.6; word-break: break-word;">order_id, user_id, recipient_name, shipping_address, status, payment_status</code></p>
        <form method="POST" enctype="multipart/form-data" style="margin-top: auto;">
            <input type="hidden" name="batch_type" value="update">
            <input type="file" name="batch_file" accept=".csv" required style="margin-bottom: 15px; width: 100%; padding: 10px; background: #fff; border-radius: 6px; border: 1px solid #cbd5e1; box-sizing: border-box;">
            <button type="submit" style="padding: 12px; background: #f97316; color: white; font-weight:bold; border: none; border-radius: 6px; cursor: pointer; width: 100%; transition:0.2s;">Upload & Update</button>
        </form>
    </div>

    <div style="background: #fef2f2; padding: 25px; border-radius: 12px; border: 1px solid #fecaca; flex: 1; min-width: 300px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); display: flex; flex-direction: column;">
        <h3 style="margin-top: 0; color: #dc2626; display: flex; align-items: center; gap: 8px;"><i class="fas fa-trash-alt"></i> 3. Batch Delete Orders</h3>
        <p style="font-size: 14px; color: #475569; margin-bottom: 15px;">Upload a CSV of Order IDs to quickly remove multiple orders at once. Associated line items will also be deleted.<br><br><strong>Required Format per row (1 column):</strong><br><code style="background:#fff; padding:4px 8px; border-radius:4px; color:#c2410c; display:inline-block; margin-top:5px; border: 1px solid #e2e8f0; line-height:1.6; word-break: break-word;">order_id</code></p>
        <form method="POST" enctype="multipart/form-data" onsubmit="return confirm('WARNING: This will permanently delete these orders. Continue?');" style="margin-top: auto;">
            <input type="hidden" name="batch_type" value="delete">
            <input type="file" name="batch_file" accept=".csv" required style="margin-bottom: 15px; width: 100%; padding: 10px; background: #fff; border-radius: 6px; border: 1px solid #cbd5e1; box-sizing: border-box;">
            <button type="submit" style="padding: 12px; background: #ef4444; color: white; font-weight:bold; border: none; border-radius: 6px; cursor: pointer; width: 100%; transition:0.2s;">Upload & Delete</button>
        </form>
    </div>

</div>

<?php include '_foot_panel.php'; ?>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        setTimeout(function() {
            if (typeof $ !== 'undefined') {
                $('input[name="batch_file"]').off('change');
                
                $('input[name="batch_file"]').on('change', function(e) {
                    e.stopPropagation(); 
                    
                    var fileName = $(this).val();
                    if (fileName) {
                        var ext = fileName.split('.').pop().toLowerCase();
                        if (ext !== 'csv') {
                            if (typeof Swal !== 'undefined') {
                                Swal.fire('Invalid File Type', 'Please upload a valid .csv file for batch operations.', 'error');
                            } else {
                                alert('Invalid File Type. Please upload a .csv file.');
                            }
                            $(this).val(''); 
                        }
                    }
                });
            }
        }, 500); 
    });
</script>