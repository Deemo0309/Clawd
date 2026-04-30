<?php
require_once '../../lib/base.php';
require_login();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../../login.php");
    exit();
}

$page_title = 'Product Reporting';

$error = '';
$columns = [];
$stats = [
    'total_products' => 0,
    'active_products' => 0,
    'disabled_products' => 0,
    'on_sale_products' => 0,
    'out_of_stock' => 0,
    'low_stock' => 0,
    'avg_price' => 0
];

$categoryLabels = [];
$categoryCounts = [];

$stockCategoryLabels = [];
$stockCategoryTotals = [];

$topViewed = [];
$topSales = [];
$topSalesChartLabels = [];
$topSalesChartValues = [];

$quick_range = $_GET['quick_range'] ?? '';
$month_from = $_GET['month_from'] ?? '';
$month_to = $_GET['month_to'] ?? '';

if ($quick_range !== '') {
    $today = new DateTime();

    switch ($quick_range) {
        case '1_month':
            $start = (clone $today)->modify('first day of this month');
            $month_from = $start->format('Y-m');
            $month_to = $today->format('Y-m');
            break;

        case '3_months':
            $start = (clone $today)->modify('first day of -2 months');
            $month_from = $start->format('Y-m');
            $month_to = $today->format('Y-m');
            break;

        case '6_months':
            $start = (clone $today)->modify('first day of -5 months');
            $month_from = $start->format('Y-m');
            $month_to = $today->format('Y-m');
            break;

        case '1_year':
            $start = (clone $today)->modify('first day of -11 months');
            $month_from = $start->format('Y-m');
            $month_to = $today->format('Y-m');
            break;
    }
}

function hasColumn(array $columns, string $name): bool {
    return in_array($name, $columns, true);
}

function buildMonthRange(?string $from, ?string $to): array {
    $dateFrom = null;
    $dateTo = null;
    $label = 'All Time';

    if (!empty($from) && preg_match('/^\d{4}-\d{2}$/', $from)) {
        $dateFrom = $from . '-01 00:00:00';
    }

    if (!empty($to) && preg_match('/^\d{4}-\d{2}$/', $to)) {
        $toDate = DateTime::createFromFormat('Y-m-d H:i:s', $to . '-01 00:00:00');
        if ($toDate) {
            $toDate->modify('first day of next month');
            $dateTo = $toDate->format('Y-m-d H:i:s');
        }
    }

    if ($dateFrom && $dateTo) {
        $label = date('M Y', strtotime($dateFrom)) . ' - ' . date('M Y', strtotime($to . '-01'));
    } elseif ($dateFrom) {
        $label = 'From ' . date('M Y', strtotime($dateFrom));
    } elseif ($dateTo) {
        $label = 'Up to ' . date('M Y', strtotime($to . '-01'));
    }

    return [$dateFrom, $dateTo, $label];
}

[$salesDateFrom, $salesDateTo, $salesRangeLabel] = buildMonthRange($month_from, $month_to);

try {
    $stmtCols = $pdo->query("SHOW COLUMNS FROM product");
    $rawCols = $stmtCols->fetchAll(PDO::FETCH_ASSOC);
    $columns = array_map(fn($c) => $c['Field'], $rawCols);

    // Product summary
    $stats['total_products'] = (int)$pdo->query("SELECT COUNT(*) FROM product")->fetchColumn();

    if (hasColumn($columns, 'status')) {
        $stats['active_products'] = (int)$pdo->query("SELECT COUNT(*) FROM product WHERE status = 'active'")->fetchColumn();
        $stats['disabled_products'] = (int)$pdo->query("SELECT COUNT(*) FROM product WHERE status = 'disabled'")->fetchColumn();
    }

    if (hasColumn($columns, 'on_sale')) {
        $stats['on_sale_products'] = (int)$pdo->query("SELECT COUNT(*) FROM product WHERE on_sale = 1")->fetchColumn();
    }

    if (hasColumn($columns, 'stock')) {
        $stats['out_of_stock'] = (int)$pdo->query("SELECT COUNT(*) FROM product WHERE stock <= 0")->fetchColumn();
        $stats['low_stock'] = (int)$pdo->query("SELECT COUNT(*) FROM product WHERE stock > 0 AND stock <= 10")->fetchColumn();
    }

    if (hasColumn($columns, 'price')) {
        $avg = $pdo->query("SELECT AVG(price) FROM product")->fetchColumn();
        $stats['avg_price'] = $avg ? (float)$avg : 0;
    }

    // Products by category
    if (hasColumn($columns, 'category')) {
        $stmt = $pdo->query("
            SELECT category, COUNT(*) AS total
            FROM product
            GROUP BY category
            ORDER BY total DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $categoryLabels[] = $row['category'] ?: 'Unknown';
            $categoryCounts[] = (int)$row['total'];
        }
    }

    // Stock by category
    if (hasColumn($columns, 'category') && hasColumn($columns, 'stock')) {
        $stmt = $pdo->query("
            SELECT category, SUM(stock) AS total_stock
            FROM product
            GROUP BY category
            ORDER BY total_stock DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $stockCategoryLabels[] = $row['category'] ?: 'Unknown';
            $stockCategoryTotals[] = (int)$row['total_stock'];
        }
    }

    // Top viewed products from product table
    if (hasColumn($columns, 'product_name') && hasColumn($columns, 'views')) {
        $stmt = $pdo->query("
            SELECT product_name, views
            FROM product
            ORDER BY views DESC
            LIMIT 5
        ");
        $topViewed = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Top sales by selected timeline from orders + order_details
    $topSalesSql = "
        SELECT 
            od.product_name,
            SUM(od.quantity) AS total_sold,
            SUM(od.quantity * od.price) AS total_revenue
        FROM order_details od
        JOIN orders o ON od.order_id = o.id
        WHERE (
            o.payment_status = 'Paid'
            OR o.status IN ('Processing', 'Shipped')
        )
    ";

    $topSalesParams = [];

    if ($salesDateFrom) {
        $topSalesSql .= " AND o.created_at >= ? ";
        $topSalesParams[] = $salesDateFrom;
    }

    if ($salesDateTo) {
        $topSalesSql .= " AND o.created_at < ? ";
        $topSalesParams[] = $salesDateTo;
    }

    $topSalesSql .= "
        GROUP BY od.product_name
        ORDER BY total_sold DESC, total_revenue DESC
        LIMIT 5
    ";

    $stmtTopSales = $pdo->prepare($topSalesSql);
    $stmtTopSales->execute($topSalesParams);
    $topSales = $stmtTopSales->fetchAll(PDO::FETCH_ASSOC);

    foreach ($topSales as $item) {
        $topSalesChartLabels[] = $item['product_name'];
        $topSalesChartValues[] = (int)$item['total_sold'];
    }

} catch (PDOException $e) {
    $error = $e->getMessage();
}

include '../_head_panel.php';
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
        <h2 style="margin:0;">Product Reporting</h2>

        <a href="manage_product.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Manage Product
        </a>
    </div>
</div>

<?php if ($error): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #f2b2b2;background:#fff1f1;">
        <div class="card-body" style="color:#b42318;">
            <?= htmlspecialchars($error) ?>
        </div>
    </div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:20px;">
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Total Products</div><div style="font-size:28px;font-weight:800;color:#6b2c00;"><?= $stats['total_products'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Active Products</div><div style="font-size:28px;font-weight:800;color:#1b7f46;"><?= $stats['active_products'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Disabled Products</div><div style="font-size:28px;font-weight:800;color:#c62828;"><?= $stats['disabled_products'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">On Sale Products</div><div style="font-size:28px;font-weight:800;color:#b26a00;"><?= $stats['on_sale_products'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Out of Stock</div><div style="font-size:28px;font-weight:800;color:#c62828;"><?= $stats['out_of_stock'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Low Stock</div><div style="font-size:28px;font-weight:800;color:#b26a00;"><?= $stats['low_stock'] ?></div></div></div>
    <div class="card"><div class="card-body"><div style="font-size:13px;color:#7a6a5d;">Average Price</div><div style="font-size:28px;font-weight:800;color:#6b2c00;">RM <?= number_format($stats['avg_price'], 2) ?></div></div></div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
    <div class="card">
        <div class="card-header">
            <h2 style="margin:0;">Products by Category</h2>
        </div>
        <div class="card-body">
            <canvas id="categoryChart" height="140"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 style="margin:0;">Stock by Category</h2>
        </div>
        <div class="card-body">
            <canvas id="stockChart" height="140"></canvas>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;">
    <div class="card">
        <div class="card-header">
            <h2 style="margin:0;">Top Viewed Products</h2>
        </div>
        <div class="card-body">
            <?php if (!empty($topViewed)): ?>
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f9f5f1;border-bottom:1px solid #e8d8c8;">
                            <th style="padding:12px;text-align:left;">Product</th>
                            <th style="padding:12px;text-align:right;">Views</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topViewed as $item): ?>
                            <tr style="border-bottom:1px solid #f1e7dd;">
                                <td style="padding:12px;"><?= htmlspecialchars($item['product_name']) ?></td>
                                <td style="padding:12px;text-align:right;font-weight:700;"><?= (int)$item['views'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="color:#777;">No views data available.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 style="margin:0;">Top Selling Products</h2>
        </div>

        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin-bottom:16px;">
                <div>
                    <label style="display:block;font-size:13px;color:#7a6a5d;margin-bottom:6px;">From Month</label>
                    <input
                        type="month"
                        name="month_from"
                        value="<?= htmlspecialchars($month_from) ?>"
                        style="padding:10px 12px;border-radius:10px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;">
                </div>

                <div>
                    <label style="display:block;font-size:13px;color:#7a6a5d;margin-bottom:6px;">To Month</label>
                    <input
                        type="month"
                        name="month_to"
                        value="<?= htmlspecialchars($month_to) ?>"
                        style="padding:10px 12px;border-radius:10px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;">
                </div>

                <button type="submit" class="btn btn-primary">Apply</button>

                <a href="product_reporting.php?quick_range=1_month" class="btn btn-secondary">1 Month</a>
                <a href="product_reporting.php?quick_range=3_months" class="btn btn-secondary">3 Months</a>
                <a href="product_reporting.php?quick_range=6_months" class="btn btn-secondary">6 Months</a>
                <a href="product_reporting.php?quick_range=1_year" class="btn btn-secondary">1 Year</a>
                <a href="product_reporting.php" class="btn btn-secondary">All Time</a>
            </form>

            <p style="margin:0 0 14px;color:#7a6a5d;font-size:14px;">
                Showing top sales for: <strong><?= htmlspecialchars($salesRangeLabel) ?></strong>
            </p>

            <?php if (!empty($topSales)): ?>
                <table style="width:100%;border-collapse:collapse;margin-bottom:18px;">
                    <thead>
                        <tr style="background:#f9f5f1;border-bottom:1px solid #e8d8c8;">
                            <th style="padding:12px;text-align:left;">Product</th>
                            <th style="padding:12px;text-align:right;">Units Sold</th>
                            <th style="padding:12px;text-align:right;">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topSales as $item): ?>
                            <tr style="border-bottom:1px solid #f1e7dd;">
                                <td style="padding:12px;"><?= htmlspecialchars($item['product_name']) ?></td>
                                <td style="padding:12px;text-align:right;font-weight:700;"><?= (int)$item['total_sold'] ?></td>
                                <td style="padding:12px;text-align:right;font-weight:700;">RM <?= number_format((float)$item['total_revenue'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <canvas id="topSalesChart" height="150"></canvas>
            <?php else: ?>
                <div style="color:#777;">No sales data available for this timeline.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const categoryLabels = <?= json_encode($categoryLabels) ?>;
    const categoryCounts = <?= json_encode($categoryCounts) ?>;

    const stockCategoryLabels = <?= json_encode($stockCategoryLabels) ?>;
    const stockCategoryTotals = <?= json_encode($stockCategoryTotals) ?>;

    const topSalesChartLabels = <?= json_encode($topSalesChartLabels) ?>;
    const topSalesChartValues = <?= json_encode($topSalesChartValues) ?>;

    const categoryChartEl = document.getElementById('categoryChart');
    if (categoryChartEl && categoryLabels.length > 0) {
        new Chart(categoryChartEl, {
            type: 'bar',
            data: {
                labels: categoryLabels,
                datasets: [{
                    label: 'Products',
                    data: categoryCounts,
                    backgroundColor: 'rgba(107, 44, 0, 0.75)',
                    borderColor: 'rgba(107, 44, 0, 1)',
                    borderWidth: 1,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        ticks: { color: '#7a6a5d' },
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#7a6a5d', stepSize: 1 },
                        grid: { color: '#eee4d8' }
                    }
                }
            }
        });
    }

    const stockChartEl = document.getElementById('stockChart');
    if (stockChartEl && stockCategoryLabels.length > 0) {
        new Chart(stockChartEl, {
            type: 'doughnut',
            data: {
                labels: stockCategoryLabels,
                datasets: [{
                    data: stockCategoryTotals,
                    backgroundColor: [
                        'rgba(107, 44, 0, 0.80)',
                        'rgba(139, 69, 19, 0.80)',
                        'rgba(176, 137, 104, 0.80)',
                        'rgba(201, 155, 116, 0.80)',
                        'rgba(92, 51, 23, 0.80)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        labels: { color: '#5f4634' }
                    }
                }
            }
        });
    }

    const topSalesChartEl = document.getElementById('topSalesChart');
    if (topSalesChartEl && topSalesChartLabels.length > 0) {
        new Chart(topSalesChartEl, {
            type: 'bar',
            data: {
                labels: topSalesChartLabels,
                datasets: [{
                    label: 'Units Sold',
                    data: topSalesChartValues,
                    backgroundColor: 'rgba(139, 69, 19, 0.78)',
                    borderColor: 'rgba(107, 44, 0, 1)',
                    borderWidth: 1,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        ticks: { color: '#7a6a5d' },
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#7a6a5d', stepSize: 1 },
                        grid: { color: '#eee4d8' }
                    }
                }
            }
        });
    }
});
</script>

<?php include '../_foot_panel.php'; ?>