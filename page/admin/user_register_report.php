<?php
require_once '../../lib/base.php';

// Verify admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../../security/login.php");
    exit();
}

$page_title = 'User Registration Report';

$view = $_GET['view'] ?? 'monthly';

$labels = [];
$data = [];
$title = '';
$sql = '';
$params = [];

try {
    if ($view === 'daily') {
        // Daily (Last 30 Days)
        for ($i = 29; $i >= 0; $i--) {
            $dateKey = date('Y-m-d', strtotime("-$i days"));
            $labels[$dateKey] = date('M d', strtotime("-$i days"));
            $data[$dateKey] = 0;
        }
        $title = 'Daily Registrations (Last 30 Days)';
        $sql = "SELECT DATE(created_at) as dt, COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at)";
        
    } elseif ($view === 'custom') {
        // Custom Date Range
        $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
        $end_date = $_GET['end_date'] ?? date('Y-m-d');
        
        if (strtotime($start_date) > strtotime($end_date)) {
            $temp = $start_date;
            $start_date = $end_date;
            $end_date = $temp;
        }
        
        $begin = new DateTime($start_date);
        $end = new DateTime($end_date);
        $end->modify('+1 day'); // Include end date in period
        $period = new DatePeriod($begin, new DateInterval('P1D'), $end);
        
        foreach ($period as $dt) {
            $dateKey = $dt->format('Y-m-d');
            $labels[$dateKey] = $dt->format('M d, Y');
            $data[$dateKey] = 0;
        }
        
        $title = "Custom Range: " . date('M d, Y', strtotime($start_date)) . " - " . date('M d, Y', strtotime($end_date));
        $sql = "SELECT DATE(created_at) as dt, COUNT(*) as count FROM users WHERE DATE(created_at) >= :start_date AND DATE(created_at) <= :end_date GROUP BY DATE(created_at)";
        $params = [':start_date' => $start_date, ':end_date' => $end_date];
        
    } elseif ($view === 'yearly') {
        // Yearly (Last 3 Years)
        for ($i = 0; $i <= 2; $i++) {
            $year = date('Y', strtotime("-$i years"));
            $labels[$year] = $year;
            $data[$year] = 0;
        }
        $title = 'Yearly Registrations (Last 3 Years)';
        $sql = "SELECT YEAR(created_at) as dt, COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 2 YEAR) GROUP BY YEAR(created_at)";
        
    } elseif ($view === 'all_time') {
        // All Time by Year
        $title = 'All Time Registrations (By Year)';
        $sql = "SELECT YEAR(created_at) as dt, COUNT(*) as count FROM users GROUP BY YEAR(created_at) ORDER BY YEAR(created_at) DESC";
        
    } else {
        // Monthly (Last 12 Months)
        $view = 'monthly';
        for ($i = 11; $i >= 0; $i--) {
            $dateKey = date('Y-m', strtotime("-$i months"));
            $labels[$dateKey] = date('M Y', strtotime("-$i months"));
            $data[$dateKey] = 0;
        }
        $title = 'Monthly Registrations (Last 12 Months)';
        $sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') as dt, COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH) GROUP BY DATE_FORMAT(created_at, '%Y-%m')";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($view === 'all_time') {
        foreach ($results as $row) {
            $dt = $row['dt'] ?: date('Y');
            $labels[$dt] = $dt;
            $data[$dt] = (int)$row['count'];
        }
        if (empty($labels)) {
            $labels[date('Y')] = date('Y');
            $data[date('Y')] = 0;
        }
    } else {
        foreach ($results as $row) {
            $dt = $row['dt'];
            if (isset($data[$dt])) {
                $data[$dt] = (int)$row['count'];
            }
        }
    }

    // Get Active vs Inactive/Blocked Users
    $statusSql = "SELECT status, COUNT(*) as count FROM users GROUP BY status";
    $statusStmt = $pdo->prepare($statusSql);
    $statusStmt->execute();
    $statusResults = $statusStmt->fetchAll(PDO::FETCH_ASSOC);

    $statusDataArr = [
        'Active' => 0,
        'Inactive / Blocked' => 0
    ];

    foreach ($statusResults as $row) {
        $st = strtolower($row['status']);
        if ($st === 'active') {
            $statusDataArr['Active'] += (int)$row['count'];
        } else {
            $statusDataArr['Inactive / Blocked'] += (int)$row['count'];
        }
    }

    $pieLabels = json_encode(array_keys($statusDataArr));
    $pieData = json_encode(array_values($statusDataArr));
} catch (PDOException $e) {
    $error = $e->getMessage();
}

$totalUsers = array_sum($data);
$chartLabels = json_encode(array_values($labels));
$chartData = json_encode(array_values($data));

include '../_head_panel.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="card" style="margin-bottom: 20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
        <h2 style="margin:0;"><i class="fa-solid fa-chart-column"></i> <?= htmlspecialchars($page_title) ?></h2>
        <a href="list.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Members
        </a>
    </div>
</div>

<?php if (isset($error)): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #f2b2b2;background:#fff1f1;">
        <div class="card-body" style="color:#b42318;">
            Error: <?= htmlspecialchars($error) ?>
        </div>
    </div>
<?php endif; ?>

<div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: <?= $view === 'custom' ? '15px' : '30px' ?>;">
    <a href="?view=daily" class="btn <?= $view === 'daily' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius: 30px; padding: 10px 25px;">Daily (30 Days)</a>
    <a href="?view=monthly" class="btn <?= $view === 'monthly' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius: 30px; padding: 10px 25px;">Monthly (12 Months)</a>
    <a href="?view=yearly" class="btn <?= $view === 'yearly' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius: 30px; padding: 10px 25px;">Yearly (3 Years)</a>
    <a href="?view=all_time" class="btn <?= $view === 'all_time' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius: 30px; padding: 10px 25px;">All Time</a>
    <a href="?view=custom" class="btn <?= $view === 'custom' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius: 30px; padding: 10px 25px;">Custom Range</a>
</div>

<?php if ($view === 'custom'): ?>
<div style="display: flex; justify-content: center; margin-bottom: 30px;">
    <form method="GET" style="display: flex; gap: 10px; align-items: center; background: #f8fafc; padding: 15px 25px; border-radius: 30px; border: 1px solid #e2e8f0; flex-wrap: wrap;">
        <input type="hidden" name="view" value="custom">
        <label style="font-weight: 600; color: #475569;">From:</label>
        <input type="date" name="start_date" value="<?= htmlspecialchars($_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'))) ?>" max="<?= date('Y-m-d') ?>" style="padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 8px; outline: none; font-family: inherit;">
        <label style="font-weight: 600; color: #475569;">To:</label>
        <input type="date" name="end_date" value="<?= htmlspecialchars($_GET['end_date'] ?? date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>" style="padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 8px; outline: none; font-family: inherit;">
        <button type="submit" class="btn btn-primary" style="border-radius: 20px; padding: 8px 20px;">Filter</button>
    </form>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom: 20px;">
    <div class="card-header">
        <h3 style="margin:0;"><?= htmlspecialchars($title) ?></h3>
    </div>
    <div class="card-body">
        <div style="text-align:center; margin-bottom: 30px; padding: 20px; background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; width: fit-content; margin-left: auto; margin-right: auto;">
            <div style="font-size: 14px; color: #64748b; font-weight: bold; text-transform: uppercase; margin-bottom: 8px;">Total Registrations</div>
            <div style="font-size: 38px; font-weight: 800; color: #0ea5e9;"><?= $totalUsers ?></div>
        </div>
        
        <div style="position: relative; height: 350px; width: 100%;">
            <canvas id="registrationChart"></canvas>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom: 20px;">
    <div class="card-header">
        <h3 style="margin:0;">User Status Breakdown</h3>
    </div>
    <div class="card-body" style="display: flex; flex-direction: column; align-items: center; justify-content: center;">
        <div style="position: relative; height: 300px; width: 100%; max-width: 400px;">
            <canvas id="statusPieChart"></canvas>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('registrationChart').getContext('2d');
    new Chart(ctx, {
        type: '<?= $view === 'all_time' || $view === 'yearly' ? 'bar' : 'line' ?>',
        data: {
            labels: <?= $chartLabels ?>,
            datasets: [{
                label: 'New Users',
                data: <?= $chartData ?>,
                backgroundColor: 'rgba(14, 165, 233, 0.2)',
                borderColor: 'rgba(14, 165, 233, 1)',
                borderWidth: 2,
                pointBackgroundColor: 'rgba(14, 165, 233, 1)',
                fill: true,
                tension: 0.3,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y + ' User(s)';
                        }
                    }
                }
            }
        }
    });

    const ctxPie = document.getElementById('statusPieChart').getContext('2d');
    new Chart(ctxPie, {
        type: 'pie',
        data: {
            labels: <?= $pieLabels ?>,
            datasets: [{
                data: <?= $pieData ?>,
                backgroundColor: ['#10b981', '#ef4444'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let value = context.raw;
                            let total = context.dataset.data.reduce((a, b) => a + b, 0);
                            let percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                            return ' ' + context.label + ': ' + value + ' user(s) (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
});
</script>

<?php include '../_foot_panel.php'; ?>