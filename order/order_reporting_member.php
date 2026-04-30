<?php
session_start();
require_once "../dbconnect.php";

if (isset($pdo) && !isset($conn)) { $conn = $pdo; }

if (!isset($_SESSION['user_id'])) {
    header("Location: ../security/login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// 2. Determine View (Daily, Weekly, Monthly)
$view = $_GET['view'] ?? 'monthly';

$labels = [];          
$timelinePaid = [];    
$sql_start_date = "";
$viewTitle = "";

if ($view === 'daily') {
    // TODAY
    $today = date('Y-m-d');
    for ($i = 0; $i < 24; $i++) {
        $hour = str_pad($i, 2, '0', STR_PAD_LEFT);
        $dateKey = $today . ' ' . $hour; 
        $label = $hour . ':00';
        $labels[$dateKey] = $label;
        $timelinePaid[$label] = 0;
    }
    $sql_start_date = $today . ' 00:00:00';
    $viewTitle = "Today (" . date('d M Y') . ")";
    
} elseif ($view === 'weekly') {
    // THIS WEEK
    $dt = new DateTime();
    $dt->setISODate((int)$dt->format('o'), (int)$dt->format('W'), 1); 
    $sql_start_date = $dt->format('Y-m-d 00:00:00');
    $viewTitle = "This Week";
    
    for ($i = 0; $i < 7; $i++) {
        $dateKey = $dt->format('Y-m-d');
        $label = $dt->format('D');
        $labels[$dateKey] = $label;
        $timelinePaid[$label] = 0;
        $dt->modify('+1 day');
    }
    
} else {
    // THIS MONTH
    $view = 'monthly';
    $start_day = strtotime(date('Y-m-01'));
    $end_day = strtotime(date('Y-m-t')); 
    
    while ($start_day <= $end_day) {
        $dateKey = date('Y-m-d', $start_day);
        $label = date('j', $start_day); 
        $labels[$dateKey] = $label;
        $timelinePaid[$label] = 0;
        $start_day = strtotime('+1 day', $start_day);
    }
    $sql_start_date = date('Y-m-01 00:00:00');
    $viewTitle = "This Month (" . date('F Y') . ")";
}

// Initialize the 5 Official Statuses
$statusData = [
    'Pending' => 0, 
    'Processing' => 0, 
    'Shipped' => 0, 
    'Received' => 0, 
    'Cancelled' => 0
];

try {
    // FETCH PERSONAL ORDERS FOR TIMELINE
    $sql = "SELECT total_price, status, payment_status, created_at 
            FROM orders 
            WHERE created_at >= :start_date AND status != 'Cancelled' AND user_id = :user_id";
            
    $stmt = $conn->prepare($sql);
    $stmt->bindValue(':start_date', $sql_start_date);
    $stmt->bindValue(':user_id', $user_id);
    $stmt->execute();
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $createdAt = new DateTime($row['created_at']);
        
        $key = '';
        if ($view === 'daily') {
            $key = $createdAt->format('Y-m-d H');
        } else {
            $key = $createdAt->format('Y-m-d');
        }
        
        if (isset($labels[$key])) {
            $label = $labels[$key];
            $amount = (float)$row['total_price'];
            if ($row['payment_status'] === 'Paid') {
                $timelinePaid[$label] += $amount;
            }
        }
    }

    // FETCH PERSONAL STATUS COUNT
    $sqlStatus = "SELECT status, COUNT(*) as count FROM orders WHERE created_at >= :start_date AND user_id = :user_id GROUP BY status";
    $stmtStatus = $conn->prepare($sqlStatus);
    $stmtStatus->bindValue(':start_date', $sql_start_date);
    $stmtStatus->bindValue(':user_id', $user_id);
    $stmtStatus->execute();
    
    while ($row = $stmtStatus->fetch(PDO::FETCH_ASSOC)) {
        $dbStatus = $row['status'];
        if (isset($statusData[$dbStatus])) {
            $statusData[$dbStatus] = (int)$row['count'];
        }
    }

} catch (PDOException $e) {
    die("Reporting Error: " . $e->getMessage());
}

$totalPaid = array_sum($timelinePaid);

$chartLabelsJson = json_encode(array_values($labels));
$chartPaidJson = json_encode(array_values($timelinePaid));

// Encode exact order of the 5 statuses for the pie chart
$chartStatusValuesJson = json_encode([
    $statusData['Pending'], 
    $statusData['Processing'], 
    $statusData['Shipped'], 
    $statusData['Received'], 
    $statusData['Cancelled']
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Spending Report</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { margin: 0; font-family: 'Segoe UI', sans-serif; background: #f6f2ee; color: #222; }
        .container { max-width: 1100px; margin: 40px auto; padding: 0 20px 40px; }
        .member-card { background: #fff; padding: 40px; border-radius: 18px; margin-bottom: 25px; box-shadow: 0 8px 24px rgba(0,0,0,0.06); }
        .member-title { font-size: 28px; font-weight: 700; color: #6b2c00; margin: 0 0 20px; }
        .edit-btn { display: inline-block; background: #6b2c00; color: #fff; text-decoration: none; padding: 10px 16px; border-radius: 10px; font-weight: 600; transition: 0.2s; cursor: pointer; border: none; }
        .edit-btn:hover { background: #4e1f00; }
        
        .member-time-btn { padding: 10px 25px; border-radius: 10px; background-color: #f0e6de; color: #6b2c00; text-decoration: none; font-weight: 700; font-size: 14px; transition: 0.2s ease; border: 1px solid #eee1d6; }
        .member-time-btn.active { background-color: #6b2c00; color: #fff; }
        .member-time-btn:hover:not(.active) { background-color: #e5d5c9; }

        .member-box { background: #f9f6f3; padding: 20px; border-radius: 14px; border: 1px solid #eee1d6; text-align: center; }
        .member-box-title { font-size: 12px; color: #888; text-transform: uppercase; margin-bottom: 8px; font-weight: 700; }
        .member-box-val { font-size: 26px; font-weight: 800; color: #6b2c00; }
    </style>
</head>
<body>

<div class="container">

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 30px;">
        <h2 class="member-title" style="margin: 0;">
            <i class="fas fa-chart-pie"></i> My Spending Report
        </h2>
        <div style="display: flex; gap: 10px;">
            <button onclick="downloadPDF()" class="edit-btn"><i class="fas fa-file-pdf"></i> Export PDF</button>
            <a href="../profile.php" class="member-time-btn">Back to Profile</a>
        </div>
    </div>

    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 30px;">
        <a href="order_reporting_member.php?view=daily" class="member-time-btn <?= $view === 'daily' ? 'active' : '' ?>">Today</a>
        <a href="order_reporting_member.php?view=weekly" class="member-time-btn <?= $view === 'weekly' ? 'active' : '' ?>">This Week</a>
        <a href="order_reporting_member.php?view=monthly" class="member-time-btn <?= $view === 'monthly' ? 'active' : '' ?>">This Month</a>
    </div>

    <div id="statement-doc" class="member-card">
        <div style="border-bottom: 2px solid #6b2c00; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: flex-end;">
            <div>
                <h1 class="member-title" style="margin-bottom: 5px;">Statement of Account</h1>
                <div style="color: #888; font-size: 15px;">FurniHome Official Record</div>
            </div>
            <div style="text-align: right; color: #666; font-size: 14px; line-height: 1.6;">
                <div><strong>Period:</strong> <?= $viewTitle ?></div>
                <div><strong>Generated:</strong> <?= date('d M Y, h:i A') ?></div>
            </div>
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 40px; margin-bottom: 40px;">
            
            <div style="flex: 1; min-width: 300px;">
                <h3 style="color: #6b2c00; margin-top: 0; margin-bottom: 20px;">Financial Overview</h3>
                <div style="display: grid; grid-template-columns: 1fr; gap: 15px;">
                    <div class="member-box">
                        <div class="member-box-title">Confirmed Paid</div>
                        <div class="member-box-val">RM <?= number_format($totalPaid, 2) ?></div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="member-box">
                            <div class="member-box-title">Total Orders Placed</div>
                            <div class="member-box-val"><?= array_sum($statusData) ?></div>
                        </div>
                        <div class="member-box">
                            <div class="member-box-title">Orders Cancelled</div>
                            <div class="member-box-val" style="color: #991b1b;"><?= $statusData['Cancelled'] ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="flex: 1; min-width: 300px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #faf7f4; border: 1px solid #eee1d6; border-radius: 14px; padding: 20px;">
                <h3 style="color: #6b2c00; margin-top: 0; margin-bottom: 15px; font-size: 16px;">Order Status Distribution</h3>
                <div style="position: relative; width: 100%; max-width: 250px; height: 200px;">
                    <canvas id="memberPieChart"></canvas>
                </div>
            </div>

        </div>

        <h3 style="color: #6b2c00; margin-bottom: 15px;">Spending Timeline</h3>
        <div style="background: #faf7f4; border: 1px solid #eee1d6; border-radius: 14px; padding: 20px;">
            <div style="position: relative; width: 100%; height: 300px;">
                <canvas id="memberTimelineChart"></canvas>
            </div>
        </div>
        
        <div style="margin-top: 40px; text-align: center; font-size: 12px; color: #999;">
            This is a computer-generated statement and requires no signature.
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // 1. Pie Chart
    const ctxMemberPie = document.getElementById('memberPieChart').getContext('2d');
    new Chart(ctxMemberPie, {
        type: 'pie',
        data: {
            labels: ['Pending', 'Processing', 'Shipped', 'Received', 'Cancelled'],
            datasets: [{
                data: <?= $chartStatusValuesJson ?>,
                // Using shades of brown and beige to match the profile theme
                backgroundColor: ['#e2c8a0', '#c2976b', '#9b6238', '#6b2c00', '#e5b0a3'],
                borderWidth: 2, borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            plugins: { legend: { position: 'right', labels: { padding: 10, color: '#666', font: { family: "'Segoe UI', sans-serif", size: 12 } } } }
        }
    });

    // 2. Timeline Bar Chart 
    const ctxTimeline = document.getElementById('memberTimelineChart').getContext('2d');
    new Chart(ctxTimeline, {
        type: 'bar',
        data: {
            labels: <?= $chartLabelsJson ?>,
            datasets: [{
                label: 'Spending (RM)',
                data: <?= $chartPaidJson ?>,
                backgroundColor: '#6b2c00',
                borderRadius: 4,
                borderWidth: 0
            }]
        },
        options: {
            responsive: true, 
            maintainAspectRatio: false, 
            animation: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'RM ' + context.parsed.y.toLocaleString();
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: '#666', font: { family: "'Segoe UI', sans-serif" } }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: '#eee1d6' },
                    ticks: {
                        color: '#666',
                        font: { family: "'Segoe UI', sans-serif" },
                        callback: function(value) { return 'RM ' + value.toLocaleString(); }
                    }
                }
            }
        }
    });
});

function downloadPDF() {
    const element = document.getElementById('statement-doc');
    const opt = {
        margin:       0.5,
        filename:     'FurniHome_Statement_<?= date('Ymd') ?>.pdf',
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true },
        jsPDF:        { unit: 'in', format: 'letter', orientation: 'portrait' }
    };
    html2pdf().set(opt).from(element).save();
}
</script>

</body>
</html>