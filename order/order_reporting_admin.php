<?php
require_once 'order_base.php';

// Check Login & Admin Role
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../security/login.php");
    exit();
}

// Determine View (Daily, Weekly, Monthly)
$view = $_GET['view'] ?? 'monthly';

$labels = [];          
$timelinePaid = [];    
$timelinePending = []; 
$sql_start_date = "";
$viewTitle = "";

if ($view === 'daily') {
    for ($i = 6; $i >= 0; $i--) {
        $dateKey = date('Y-m-d', strtotime("-$i days"));
        $label = date('M d', strtotime("-$i days"));
        $labels[$dateKey] = $label;
        $timelinePaid[$label] = 0;
        $timelinePending[$label] = 0;
    }
    $sql_start_date = date('Y-m-d 00:00:00', strtotime("-6 days"));
    $viewTitle = "Daily (Last 7 Days)";
    
} elseif ($view === 'weekly') {
    $today = new DateTime();
    $today->modify('sunday this week'); 
    for ($i = 4; $i >= 0; $i--) {
        $end = clone $today;
        $end->modify("-$i weeks");
        $start = clone $end;
        $start->modify('-6 days'); 
        $key = $start->format('o-W'); 
        $label = $start->format('M d') . ' to ' . $end->format('M d');
        $labels[$key] = $label;
        $timelinePaid[$label] = 0;
        $timelinePending[$label] = 0;
    }
    $sql_start_date = (clone $today)->modify('-4 weeks')->modify('-6 days')->format('Y-m-d 00:00:00');
    $viewTitle = "Weekly (Last 5 Weeks)";
    
} else {
    $view = 'monthly';
    for ($i = 2; $i >= 0; $i--) {
        $dateKey = date('Y-m', strtotime("-$i months"));
        $label = strtoupper(date('Y M', strtotime("-$i months"))); 
        $labels[$dateKey] = $label;
        $timelinePaid[$label] = 0;
        $timelinePending[$label] = 0;
    }
    $sql_start_date = date('Y-m-01 00:00:00', strtotime("-2 months"));
    $viewTitle = "Per Month (Last 3 Months)";
}

$statusData = ['Pending' => 0, 'Processing' => 0, 'Shipped' => 0, 'Received' => 0, 'Cancelled' => 0];
$totalPickup = 0;
$totalDelivery = 0;

// FOR CANCELLATION BAR CHART
$cancelReasons = [];
$cancelCounts = [];

try {
    $page_title = "Admin: Order Revenue Report";

    // FETCH ALL ORDERS
    $sql = "SELECT * FROM orders WHERE created_at >= :start_date AND status != 'Cancelled'";
    $stmt = $_db->prepare($sql);
    $stmt->bindValue(':start_date', $sql_start_date);
    $stmt->execute();
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $createdAt = new DateTime($row['created_at']);
        $key = ($view === 'weekly') ? $createdAt->format('o-W') : ($view === 'monthly' ? $createdAt->format('Y-m') : $createdAt->format('Y-m-d'));
        
        $amount = (float)$row['total_price'];

        if (isset($labels[$key])) {
            $label = $labels[$key];
            if ($row['payment_status'] === 'Paid') {
                $timelinePaid[$label] += $amount;
            } elseif ($row['payment_status'] === 'Pending') {
                $timelinePending[$label] += $amount;
            }
        }

        if ($row['payment_status'] === 'Paid') {
            $addr = strtolower(trim((string)($row['address'] ?? $row['shipping_address'] ?? '')));
            if (strpos($addr, 'pickup') !== false) {
                $totalPickup += $amount;
            } else {
                $totalDelivery += $amount;
            }
        }
    }

    // FETCH GLOBAL STATUS
    $sqlStatus = "SELECT status, COUNT(*) as count FROM orders WHERE created_at >= :start_date GROUP BY status";
    $stmtStatus = $_db->prepare($sqlStatus);
    $stmtStatus->bindValue(':start_date', $sql_start_date);
    $stmtStatus->execute();
    
    while ($row = $stmtStatus->fetch(PDO::FETCH_ASSOC)) {
        if (isset($statusData[$row['status']])) {
            $statusData[$row['status']] = (int)$row['count'];
        }
    }

    // FETCH CANCELLATION REASONS FOR BAR CHART
    $sqlCancel = "SELECT cancel_reason, COUNT(*) as count FROM orders WHERE status = 'Cancelled' AND created_at >= :start_date GROUP BY cancel_reason";
    $stmtCancel = $_db->prepare($sqlCancel);
    $stmtCancel->bindValue(':start_date', $sql_start_date);
    $stmtCancel->execute();
    
    while ($row = $stmtCancel->fetch(PDO::FETCH_ASSOC)) {
        $reason = !empty($row['cancel_reason']) ? $row['cancel_reason'] : 'Unspecified Reason';
        $cancelReasons[] = $reason;
        $cancelCounts[] = (int)$row['count'];
    }

} catch (PDOException $e) {
    die("Reporting Error: " . $e->getMessage());
}

$totalPaid = array_sum($timelinePaid);
$totalPending = array_sum($timelinePending);

$chartLabelsJson = json_encode(array_values($labels));
$chartPaidJson = json_encode(array_values($timelinePaid));
$chartPendingJson = json_encode(array_values($timelinePending));
$chartStatusValuesJson = json_encode([$statusData['Pending'], $statusData['Processing'], $statusData['Shipped'], $statusData['Received'], $statusData['Cancelled']]);

$cancelReasonsJson = json_encode($cancelReasons);
$cancelCountsJson = json_encode($cancelCounts);

include '_head_panel.php'; 
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    .time-btn { padding: 10px 25px; border-radius: 30px; background-color: #6c757d; color: white; text-decoration: none; font-weight: 700; font-size: 14px; transition: 0.3s ease; border: none; }
    .time-btn.active { background-color: #0ea5e9; box-shadow: 0 4px 10px rgba(14, 165, 233, 0.3); }
    .time-btn:hover:not(.active) { background-color: #5a6268; color: white; }
    .admin-header { background-color: #f97316; color: white; text-align: center; padding: 16px; border-radius: 8px 8px 0 0; margin-top: 30px; }
    .admin-header h3 { margin: 0; font-size: 20px; font-weight: 700; }
    .admin-body { background: white; border: 1px solid #e2e8f0; border-top: none; border-radius: 0 0 8px 8px; padding: 40px 30px; margin-bottom: 40px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
    .metric-box { border: 1px solid #e2e8f0; border-radius: 12px; padding: 25px 20px; text-align: center; flex: 1; min-width: 200px; background: #fff; }
    .metric-title { font-size: 12px; color: #64748b; font-weight: 700; margin-bottom: 12px; text-transform: uppercase; }
    .metric-value { font-size: 32px; font-weight: 800; }
</style>

<div class="card" style="margin-bottom: 20px; border: none; box-shadow: none; background: transparent;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <h2 style="margin: 0; font-weight: 800; color: #111;">
            <i class="fas fa-chart-line"></i> <?= htmlspecialchars($page_title) ?>
        </h2>
        <a href="order_list.php" class="btn btn-secondary" style="padding: 10px 20px; font-weight: bold; border-radius: 6px;">Back to Orders</a>
    </div>
</div>

<div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 30px;">
    <a href="order_reporting_admin.php?view=daily" class="time-btn <?= $view === 'daily' ? 'active' : '' ?>">Per Day</a>
    <a href="order_reporting_admin.php?view=weekly" class="time-btn <?= $view === 'weekly' ? 'active' : '' ?>">Per Week</a>
    <a href="order_reporting_admin.php?view=monthly" class="time-btn <?= $view === 'monthly' ? 'active' : '' ?>">Per Month</a>
</div>

<div>
    <div class="admin-header">
        <h3>Revenue Analysis: <?= $viewTitle ?></h3>
    </div>
    <div class="admin-body">
        
        <div style="display: flex; justify-content: center; gap: 20px; margin-bottom: 40px; flex-wrap: wrap;">
            <div class="metric-box">
                <div class="metric-title">Confirmed (Paid)</div>
                <div class="metric-value" style="color: #16a34a;">RM <?= number_format($totalPaid, 2) ?></div>
            </div>
            <div class="metric-box">
                <div class="metric-title">Pending (Waiting)</div>
                <div class="metric-value" style="color: #eab308;">RM <?= number_format($totalPending, 2) ?></div>
            </div>
            <div class="metric-box" style="border-color: #e9d5ff; background: #faf5ff;">
                <div class="metric-title" style="color: #6d28d9;">Paid Pickup Rev.</div>
                <div class="metric-value" style="color: #8b5cf6;">RM <?= number_format($totalPickup, 2) ?></div>
            </div>
            <div class="metric-box" style="border-color: #bae6fd; background: #f0f9ff;">
                <div class="metric-title" style="color: #0369a1;">Paid Delivery Rev.</div>
                <div class="metric-value" style="color: #0ea5e9;">RM <?= number_format($totalDelivery, 2) ?></div>
            </div>
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: center; width: 100%;">
            <div style="flex: 2; min-width: 500px;">
                <div style="position: relative; height: 300px; width: 100%;">
                    <canvas id="timelineChart"></canvas>
                </div>
            </div>
            <div style="flex: 1; min-width: 300px; text-align: center; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 25px 20px;">
                <h4 style="color: #64748b; margin-top: 0; margin-bottom: 20px; font-weight: 700; font-size: 14px; text-transform: uppercase;">Paid Fulfillment Method</h4>
                <div style="position: relative; height: 230px; width: 100%; display: flex; justify-content: center;">
                    <canvas id="fulfillmentChart"></canvas>
                </div>
            </div>
        </div>

    </div>
</div>

<div>
    <div class="admin-header" style="background-color: #0ea5e9;">
        <h3>Order Status Breakdown: <?= $viewTitle ?></h3>
    </div>
    <div class="admin-body">
        <div style="display: flex; justify-content: center; gap: 40px; margin-bottom: 40px; flex-wrap: wrap;">
            <div style="text-align: center; min-width: 100px;">
                <div style="font-size: 14px; color: #64748b; font-weight: bold; margin-bottom: 8px;">Pending</div>
                <div style="font-size: 38px; font-weight: 800; color: #94a3b8;"><?= $statusData['Pending'] ?></div>
            </div>
            <div style="text-align: center; min-width: 100px;">
                <div style="font-size: 14px; color: #64748b; font-weight: bold; margin-bottom: 8px;">Processing</div>
                <div style="font-size: 38px; font-weight: 800; color: #f97316;"><?= $statusData['Processing'] ?></div>
            </div>
            <div style="text-align: center; min-width: 100px;">
                <div style="font-size: 14px; color: #64748b; font-weight: bold; margin-bottom: 8px;">Shipped</div>
                <div style="font-size: 38px; font-weight: 800; color: #8b5cf6;"><?= $statusData['Shipped'] ?></div>
            </div>
            <div style="text-align: center; min-width: 100px;">
                <div style="font-size: 14px; color: #64748b; font-weight: bold; margin-bottom: 8px;">Received</div>
                <div style="font-size: 38px; font-weight: 800; color: #10b981;"><?= $statusData['Received'] ?></div>
            </div>
            <div style="text-align: center; min-width: 100px;">
                <div style="font-size: 14px; color: #64748b; font-weight: bold; margin-bottom: 8px;">Cancelled</div>
                <div style="font-size: 38px; font-weight: 800; color: #ef4444;"><?= $statusData['Cancelled'] ?></div>
            </div>
        </div>
        <div style="display: flex; justify-content: center; width: 100%;">
            <div style="width: 100%; max-width: 400px;"><canvas id="statusChart" height="280"></canvas></div>
        </div>
    </div>
</div>

<div>
    <div class="admin-header" style="background-color: #ef4444;">
        <h3>Cancellation Reasons Analysis: <?= $viewTitle ?></h3>
    </div>
    <div class="admin-body">
        <?php if (empty($cancelReasons)): ?>
            <div style="text-align: center; padding: 40px; color: #94a3b8;">
                <i class="fas fa-check-circle" style="font-size: 40px; margin-bottom: 15px; color: #cbd5e1;"></i>
                <p style="font-size: 1.1em; margin: 0;">No cancellations recorded during this period.</p>
            </div>
        <?php else: ?>
            <div style="position: relative; height: 350px; width: 100%; max-width: 800px; margin: 0 auto;">
                <canvas id="cancelChart"></canvas>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    const ctxTimeline = document.getElementById('timelineChart').getContext('2d');
    new Chart(ctxTimeline, {
        type: 'bar',
        data: {
            labels: <?= $chartLabelsJson ?>,
            datasets: [
                { label: 'Confirmed (Paid)', data: <?= $chartPaidJson ?>, backgroundColor: '#34d399', borderWidth: 0, borderRadius: 2 },
                { label: 'Pending (Waiting)', data: <?= $chartPendingJson ?>, backgroundColor: '#fbbf24', borderWidth: 0, borderRadius: 2 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' }, tooltip: { mode: 'index', intersect: false } },
            scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } }
        }
    });

    const ctxFulfill = document.getElementById('fulfillmentChart').getContext('2d');
    new Chart(ctxFulfill, {
        type: 'doughnut',
        data: {
            labels: ['Store Pickup', 'Delivery'],
            datasets: [{
                data: [<?= $totalPickup ?>, <?= $totalDelivery ?>],
                backgroundColor: ['#8b5cf6', '#0ea5e9'],
                borderWidth: 2, borderColor: '#ffffff'
            }]
        },
        options: { 
            responsive: true, maintainAspectRatio: false, cutout: '65%',
            plugins: {
                legend: { position: 'bottom' },
                tooltip: { callbacks: { label: function(context) { return 'RM ' + context.parsed.toLocaleString(); } } }
            }
        }
    });

    const ctxStatus = document.getElementById('statusChart').getContext('2d');
    new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Processing', 'Shipped', 'Received', 'Cancelled'],
            datasets: [{
                data: <?= $chartStatusValuesJson ?>,
                backgroundColor: ['#94a3b8', '#f97316', '#8b5cf6', '#10b981', '#ef4444'],
                borderWidth: 2, borderColor: '#ffffff'
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: '65%' }
    });

    <?php if (!empty($cancelReasons)): ?>
    const ctxCancel = document.getElementById('cancelChart').getContext('2d');
    new Chart(ctxCancel, {
        type: 'bar',
        data: {
            labels: <?= $cancelReasonsJson ?>,
            datasets: [{
                label: 'Number of Cancellations',
                data: <?= $cancelCountsJson ?>,
                backgroundColor: '#fca5a5',
                borderColor: '#ef4444',
                borderWidth: 1,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, ticks: { stepSize: 1 } }
            }
        }
    });
    <?php endif; ?>
});
</script>

<?php include '_foot_panel.php'; ?>