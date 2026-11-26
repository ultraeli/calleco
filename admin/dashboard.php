<?php
session_start();
date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/navigation.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ================= helpers ================= */
function dashboard_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function dashboard_money($value): string
{
    return '₱' . number_format((float) $value, 2);
}

function dash_rows(mysqli $conn, string $sql, bool &$ok): array
{
    try {
        $result = $conn->query($sql);
        if ($result instanceof mysqli_result) {
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $result->free();
            return $rows;
        }
    } catch (Throwable $e) {
        // fall through
    }
    $ok = false;
    return [];
}

function dash_cond(string $alias, string $from, string $to): string
{
    $next = date('Y-m-d', strtotime($to . ' +1 day'));
    return "$alias.sale_date >= '$from 00:00:00' AND $alias.sale_date < '$next 00:00:00'";
}

function dash_valid_date($s): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

function dash_delta($cur, $prev): ?float
{
    return ((float) $prev) > 0 ? (((float) $cur - (float) $prev) / (float) $prev) * 100 : null;
}

function dash_delta_html(?float $d): string
{
    if ($d === null) {
        return '<span class="delta flat">No previous data</span>';
    }
    $cls = $d >= 0 ? 'up' : 'down';
    $arrow = $d >= 0 ? '▲' : '▼';
    return '<span class="delta ' . $cls . '">' . $arrow . ' ' . number_format(abs($d), 1) . '% vs previous period</span>';
}

function dash_pts_html(float $cur, float $prev, bool $hasPrev): string
{
    if (!$hasPrev) {
        return '<span class="delta flat">No previous data</span>';
    }
    $d = $cur - $prev;
    $cls = $d >= 0 ? 'up' : 'down';
    $arrow = $d >= 0 ? '▲' : '▼';
    return '<span class="delta ' . $cls . '">' . $arrow . ' ' . number_format(abs($d), 1) . ' pts vs previous period</span>';
}

function dash_card(string $label, string $value, string $noteHtml): void
{
    echo '<article class="metric"><span class="metric-label">' . dashboard_escape($label)
        . '</span><strong class="metric-value">' . dashboard_escape($value)
        . '</strong><span class="metric-note">' . $noteHtml . '</span></article>';
}

function dash_progress(string $label, float $value, float $target, string $note = ''): void
{
    $ratio = $target > 0 ? $value / $target * 100 : 0;
    echo '<div class="goal"><div class="goal-head"><strong>' . dashboard_escape($label) . '</strong><span>'
        . dashboard_money($value) . ' of ' . dashboard_money($target) . ' (' . number_format($ratio, 0) . '%)</span></div>'
        . '<div class="product-track"><div class="product-fill" style="width: ' . round(min(100, $ratio), 1) . '%"></div></div>'
        . ($note !== '' ? '<small class="goal-note">' . dashboard_escape($note) . '</small>' : '') . '</div>';
}

function dash_share_list(array $items, string $empty): void
{
    if (!$items) {
        echo '<p class="empty">' . dashboard_escape($empty) . '</p>';
        return;
    }
    foreach ($items as $i) {
        echo '<div class="product"><div class="product-name">' . dashboard_escape($i['name'])
            . '<span class="product-category">' . dashboard_escape($i['sub']) . '</span></div>'
            . '<div class="product-track"><div class="product-fill" style="width: ' . round($i['pct'], 1) . '%"></div></div>'
            . '<div class="product-stat">' . dashboard_escape($i['stat']) . '</div></div>';
    }
}

function dash_period_stats(mysqli $conn, string $from, string $to, bool &$ok): array
{
    $w = dash_cond('s', $from, $to);
    $a = dash_rows($conn,
        "SELECT COALESCE(SUM(s.total_amount), 0) AS revenue, COUNT(*) AS orders
         FROM sales s WHERE s.status = 'completed' AND $w", $ok)[0] ?? [];
    $b = dash_rows($conn,
        "SELECT COALESCE(SUM(si.quantity), 0) AS units,
                COALESCE(SUM(si.quantity * (si.unit_price - p.cost_price)), 0) AS profit
         FROM sale_items si
         INNER JOIN sales s ON s.sale_id = si.sale_id
         INNER JOIN products p ON p.product_id = si.product_id
         WHERE s.status = 'completed' AND $w", $ok)[0] ?? [];
    $revenue = (float) ($a['revenue'] ?? 0);
    $orders = (int) ($a['orders'] ?? 0);
    $units = (int) ($b['units'] ?? 0);
    $profit = (float) ($b['profit'] ?? 0);
    return [
        'revenue' => $revenue,
        'orders'  => $orders,
        'aov'     => $orders > 0 ? $revenue / $orders : 0,
        'units'   => $units,
        'profit'  => $profit,
        'margin'  => $revenue > 0 ? $profit / $revenue * 100 : 0,
        'ipo'     => $orders > 0 ? $units / $orders : 0,
    ];
}

/* ================= date range ================= */
$todayStr = date('Y-m-d');
$range = $_GET['range'] ?? '30';
if (!in_array($range, ['7', '30', '90', 'month', 'custom'], true)) {
    $range = '30';
}
$to = $todayStr;
$from = $todayStr;
if ($range === 'custom') {
    $f = dash_valid_date($_GET['from'] ?? '');
    $t = dash_valid_date($_GET['to'] ?? '');
    if ($f && $t) {
        if ($f > $t) { [$f, $t] = [$t, $f]; }
        if ($t > $todayStr) { $t = $todayStr; }
        if ($f > $t) { $f = $t; }
        if ((strtotime($t) - strtotime($f)) / 86400 > 179) {
            $f = date('Y-m-d', strtotime("$t -179 day"));
        }
        $from = $f;
        $to = $t;
    } else {
        $range = '30';
    }
}
if ($range !== 'custom') {
    $from = $range === 'month' ? date('Y-m-01') : date('Y-m-d', strtotime('-' . ((int) $range - 1) . ' day'));
}
$days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
$prevTo = date('Y-m-d', strtotime("$from -1 day"));
$prevFrom = date('Y-m-d', strtotime("$prevTo -" . ($days - 1) . ' day'));
$qs = http_build_query($range === 'custom' ? ['range' => 'custom', 'from' => $from, 'to' => $to] : ['range' => $range]);
$rangeOptions = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'month' => 'This month'];

/* ================= save targets ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_targets' && !$conn->connect_error) {
    if (hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $dailyT = filter_var($_POST['daily_target'] ?? '', FILTER_VALIDATE_FLOAT);
        $monthlyT = filter_var($_POST['monthly_target'] ?? '', FILTER_VALIDATE_FLOAT);
        if ($dailyT !== false && $monthlyT !== false && $dailyT >= 0 && $monthlyT >= 0) {
            $stmt = $conn->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach (['daily_target' => $dailyT, 'monthly_target' => $monthlyT] as $k => $v) {
                $val = (string) $v;
                $stmt->bind_param('ss', $k, $val);
                $stmt->execute();
            }
            $stmt->close();
        }
    }
    header('Location: dashboard.php?' . $qs);
    exit;
}
/* ================= expenses (add / delete) ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['add_expense', 'delete_expense'], true) && !$conn->connect_error) {
    if (hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        try {
            if ($_POST['action'] === 'add_expense') {
                $cat = mb_substr(trim($_POST['category'] ?? ''), 0, 50);
                $desc = mb_substr(trim($_POST['description'] ?? ''), 0, 150);
                $amt = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
                $freq = ($_POST['frequency'] ?? '') === 'monthly' ? 'monthly' : 'one-time';
                $edate = dash_valid_date($_POST['expense_date'] ?? '') ?? date('Y-m-d');
                if ($cat !== '' && $amt !== false && $amt > 0) {
                    $stmt = $conn->prepare('INSERT INTO expenses (expense_date, category, description, amount, frequency) VALUES (?, ?, ?, ?, ?)');
                    $stmt->bind_param('sssds', $edate, $cat, $desc, $amt, $freq);
                    $stmt->execute();
                }
            } else {
                $eid = filter_var($_POST['expense_id'] ?? '', FILTER_VALIDATE_INT);
                if ($eid !== false) {
                    $stmt = $conn->prepare('DELETE FROM expenses WHERE expense_id = ?');
                    $stmt->bind_param('i', $eid);
                    $stmt->execute();
                }
            }
        } catch (Throwable $e) {
            // ignore; the table is checked when the page loads
        }
    }
    header('Location: dashboard.php?' . $qs . '#expenses');
    exit;
}
/* ================= CSV export ================= */
if (($_GET['export'] ?? '') === 'csv' && !$conn->connect_error) {
    $okx = true;
    $exportRows = dash_rows($conn,
        "SELECT s.sale_id, s.sale_date, COALESCE(u.username, 'Unassigned') AS cashier, s.payment_method, s.status, s.total_amount,
                (SELECT GROUP_CONCAT(CONCAT(p.product_name, ' x', si.quantity) SEPARATOR '; ')
                 FROM sale_items si INNER JOIN products p ON p.product_id = si.product_id
                 WHERE si.sale_id = s.sale_id) AS items
         FROM sales s
         LEFT JOIN users u ON u.uid = s.user_id
         WHERE " . dash_cond('s', $from, $to) . '
         ORDER BY s.sale_date DESC, s.sale_id DESC', $okx);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="calle-sales-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Sale ID', 'Date', 'Cashier', 'Payment', 'Status', 'Total (PHP)', 'Items'], ',', '"', '\\');
    foreach ($exportRows as $r) {
        fputcsv($out, [$r['sale_id'], $r['sale_date'], $r['cashier'], $r['payment_method'], $r['status'], $r['total_amount'], $r['items']], ',', '"', '\\');
    }
    fclose($out);
    exit;
}

/* ================= data ================= */
$error = '';
$ok = true;
$zero = ['revenue' => 0, 'orders' => 0, 'aov' => 0, 'units' => 0, 'profit' => 0, 'margin' => 0, 'ipo' => 0];
$cur = $zero;
$prev = $zero;
$voids = 0;
$voidRate = 0;
$trendLabels = $trendCur = $trendPrev = [];
$payRows = $catRows = $prodRows = $cashRows = $pairRows = $recentSales = [];
$heat = [];
$hMin = 23;
$hMax = 0;
$heatMax = 0;
$best = null;
$dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$targets = ['daily_target' => 3000.0, 'monthly_target' => 90000.0];
$todayRev = 0;
$todayOrders = 0;
$mtd = 0;
$forecast = 0;
$inv = ['stock_cost' => 0, 'stock_retail' => 0, 'low' => 0, 'dead' => 0, 'dead_value' => 0];
$restock = [];
$dead = [];
$topProfit = [];
$lowMargin = [];

if ($conn->connect_error) {
    $error = 'The analytics database is unavailable.';
} else {
    $wCur = dash_cond('s', $from, $to);
    $cur = dash_period_stats($conn, $from, $to, $ok);
    $prev = dash_period_stats($conn, $prevFrom, $prevTo, $ok);

    // Voids
    $row = dash_rows($conn, "SELECT COUNT(*) AS c FROM sales s WHERE s.status = 'voided' AND $wCur", $ok)[0] ?? ['c' => 0];
    $voids = (int) $row['c'];
    $voidRate = ($cur['orders'] + $voids) > 0 ? $voids / ($cur['orders'] + $voids) * 100 : 0;

    // Settings
    foreach (dash_rows($conn, 'SELECT setting_key, setting_value FROM settings', $ok) as $r) {
        if (isset($targets[$r['setting_key']])) {
            $targets[$r['setting_key']] = (float) $r['setting_value'];
        }
    }

    // Daily trend (current + previous period)
    $dayMap = [];
    $nextTo = date('Y-m-d', strtotime("$to +1 day"));
    foreach (dash_rows($conn,
        "SELECT DATE(s.sale_date) AS d, SUM(s.total_amount) AS revenue
         FROM sales s
         WHERE s.status = 'completed' AND s.sale_date >= '$prevFrom 00:00:00' AND s.sale_date < '$nextTo 00:00:00'
         GROUP BY DATE(s.sale_date)", $ok) as $r) {
        $dayMap[$r['d']] = (float) $r['revenue'];
    }
    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime("$from +$i day"));
        $pd = date('Y-m-d', strtotime("$prevFrom +$i day"));
        $trendLabels[] = date('M j', strtotime($d));
        $trendCur[] = round($dayMap[$d] ?? 0, 2);
        $trendPrev[] = round($dayMap[$pd] ?? 0, 2);
    }

    // Payment methods
    $payRows = dash_rows($conn,
        "SELECT s.payment_method, COUNT(*) AS orders, SUM(s.total_amount) AS revenue
         FROM sales s WHERE s.status = 'completed' AND $wCur
         GROUP BY s.payment_method ORDER BY revenue DESC", $ok);

    // Categories
    $catRows = dash_rows($conn,
        "SELECT p.category, SUM(si.quantity) AS units, SUM(si.quantity * si.unit_price) AS revenue,
                SUM(si.quantity * (si.unit_price - p.cost_price)) AS profit
         FROM sale_items si
         INNER JOIN sales s ON s.sale_id = si.sale_id
         INNER JOIN products p ON p.product_id = si.product_id
         WHERE s.status = 'completed' AND $wCur
         GROUP BY p.category ORDER BY revenue DESC", $ok);

    // Products (revenue, profit, margin)
    $prodRows = dash_rows($conn,
        "SELECT p.product_name, p.category, SUM(si.quantity) AS units,
                SUM(si.quantity * si.unit_price) AS revenue,
                SUM(si.quantity * (si.unit_price - p.cost_price)) AS profit
         FROM sale_items si
         INNER JOIN sales s ON s.sale_id = si.sale_id
         INNER JOIN products p ON p.product_id = si.product_id
         WHERE s.status = 'completed' AND $wCur
         GROUP BY p.product_id, p.product_name, p.category
         ORDER BY revenue DESC", $ok);
    foreach ($prodRows as &$pr) {
        $pr['margin'] = (float) $pr['revenue'] > 0 ? (float) $pr['profit'] / (float) $pr['revenue'] * 100 : 0;
    }
    unset($pr);
    $topProfit = $prodRows;
    usort($topProfit, fn($a, $b) => (float) $b['profit'] <=> (float) $a['profit']);
    $topProfit = array_slice($topProfit, 0, 8);
    $lowMargin = $prodRows;
    usort($lowMargin, fn($a, $b) => $a['margin'] <=> $b['margin']);
    $lowMargin = array_slice($lowMargin, 0, 5);

    // Heatmap (weekday x hour)
    $dowOrder = [2, 3, 4, 5, 6, 7, 1];
    foreach (dash_rows($conn,
        "SELECT DAYOFWEEK(s.sale_date) AS dow, HOUR(s.sale_date) AS hr, COUNT(*) AS orders
         FROM sales s WHERE s.status = 'completed' AND $wCur
         GROUP BY DAYOFWEEK(s.sale_date), HOUR(s.sale_date)", $ok) as $r) {
        $idx = array_search((int) $r['dow'], $dowOrder, true);
        $hr = (int) $r['hr'];
        $n = (int) $r['orders'];
        $heat[$idx][$hr] = $n;
        $hMin = min($hMin, $hr);
        $hMax = max($hMax, $hr);
        if ($n > $heatMax) {
            $heatMax = $n;
            $best = [$idx, $hr];
        }
    }

    // Cashiers
    $cashRows = dash_rows($conn,
        "SELECT COALESCE(u.username, 'Unassigned') AS cashier, COUNT(*) AS orders, SUM(s.total_amount) AS revenue
         FROM sales s LEFT JOIN users u ON u.uid = s.user_id
         WHERE s.status = 'completed' AND $wCur
         GROUP BY COALESCE(u.username, 'Unassigned') ORDER BY revenue DESC", $ok);

    // Basket analysis: products bought together
    $pairRows = dash_rows($conn,
        "SELECT CONCAT(p1.product_name, ' (', p1.category, ')') AS a,
                CONCAT(p2.product_name, ' (', p2.category, ')') AS b,
                COUNT(*) AS times
         FROM sale_items i1
         INNER JOIN sale_items i2 ON i2.sale_id = i1.sale_id AND i1.product_id < i2.product_id
         INNER JOIN sales s ON s.sale_id = i1.sale_id
         INNER JOIN products p1 ON p1.product_id = i1.product_id
         INNER JOIN products p2 ON p2.product_id = i2.product_id
         WHERE s.status = 'completed' AND $wCur
         GROUP BY i1.product_id, i2.product_id, p1.product_name, p1.category, p2.product_name, p2.category
         ORDER BY times DESC LIMIT 8", $ok);

    // Targets + forecast
    $row = dash_rows($conn, "SELECT COALESCE(SUM(s.total_amount), 0) AS r, COUNT(*) AS c FROM sales s WHERE s.status = 'completed' AND " . dash_cond('s', $todayStr, $todayStr), $ok)[0] ?? null;
    if ($row) {
        $todayRev = (float) $row['r'];
        $todayOrders = (int) $row['c'];
    }
    $row = dash_rows($conn, "SELECT COALESCE(SUM(s.total_amount), 0) AS r FROM sales s WHERE s.status = 'completed' AND " . dash_cond('s', date('Y-m-01'), $todayStr), $ok)[0] ?? null;
    $mtd = $row ? (float) $row['r'] : 0;
    $row = dash_rows($conn, "SELECT COALESCE(SUM(s.total_amount), 0) AS r FROM sales s WHERE s.status = 'completed' AND " . dash_cond('s', date('Y-m-d', strtotime('-13 day')), $todayStr), $ok)[0] ?? null;
    $avg14 = $row ? (float) $row['r'] / 14 : 0;
    $remaining = (int) date('t') - (int) date('j');
    $forecast = $mtd + $avg14 * $remaining;

    // Inventory analytics (uses the last 30 days of sales speed)
    $since = date('Y-m-d', strtotime('-29 day'));
    $invRows = dash_rows($conn,
        "SELECT p.product_name, p.category, p.unit_price, p.cost_price, p.stock_quantity, p.reorder_level,
                COALESCE(x.sold, 0) AS sold30
         FROM products p
         LEFT JOIN (
            SELECT si.product_id, SUM(si.quantity) AS sold
            FROM sale_items si INNER JOIN sales s ON s.sale_id = si.sale_id
            WHERE s.status = 'completed' AND " . dash_cond('s', $since, $todayStr) . "
            GROUP BY si.product_id
         ) x ON x.product_id = p.product_id", $ok);
    foreach ($invRows as $r) {
        $stock = (int) $r['stock_quantity'];
        $reorder = (int) $r['reorder_level'];
        $sold = (int) $r['sold30'];
        $rate = $sold / 30;
        $daysLeft = $rate > 0 ? $stock / $rate : null;
        $inv['stock_cost'] += $stock * (float) $r['cost_price'];
        $inv['stock_retail'] += $stock * (float) $r['unit_price'];
        $isLow = $stock <= $reorder;
        if ($isLow) {
            $inv['low']++;
        }
        if ($isLow || ($daysLeft !== null && $daysLeft <= 7)) {
            $goal = max((int) ceil($rate * 14), $reorder * 2);
            $restock[] = ['name' => $r['product_name'], 'category' => $r['category'], 'stock' => $stock,
                          'days' => $daysLeft, 'suggest' => max(0, $goal - $stock)];
        }
        if ($sold === 0 && $stock > 0) {
            $value = $stock * (float) $r['cost_price'];
            $dead[] = ['name' => $r['product_name'], 'category' => $r['category'], 'stock' => $stock, 'value' => $value];
            $inv['dead']++;
            $inv['dead_value'] += $value;
        }
    }
    usort($restock, fn($a, $b) => ($a['days'] ?? 9999) <=> ($b['days'] ?? 9999));
    $restock = array_slice($restock, 0, 10);
    usort($dead, fn($a, $b) => $b['value'] <=> $a['value']);
    $dead = array_slice($dead, 0, 8);

    // Recent sales
    $recentSales = dash_rows($conn,
        "SELECT s.sale_id, s.sale_date, s.total_amount, s.payment_method, COALESCE(u.username, 'Unassigned') AS cashier
         FROM sales s LEFT JOIN users u ON u.uid = s.user_id
         WHERE s.status = 'completed'
         ORDER BY s.sale_date DESC, s.sale_id DESC LIMIT 8", $ok);

    if (!$ok) {
        $error = 'Some analytics could not load. Run the SQL setup (status, voided_at, is_sample, user_id columns and settings table) in calledb.';
    }
}
/* ================= ingredient analytics ================= */
$ing = ['count' => 0, 'low' => 0, 'value' => 0.0, 'used_cost' => 0.0];
$ingUse = [];
$ingLow = [];
$dishCost = [];
if (!$conn->connect_error) {
    $okI = true;
    $ingRows = dash_rows($conn,
        "SELECT i.ingredient_name, i.unit, i.stock_quantity, i.reorder_level, i.cost_per_unit, COALESCE(u.used, 0) AS used
         FROM ingredients i
         LEFT JOIN (
            SELECT r.ingredient_id, SUM(si.quantity * r.quantity) AS used
            FROM sale_items si
            INNER JOIN sales s ON s.sale_id = si.sale_id
            INNER JOIN recipes r ON r.product_id = si.product_id
            WHERE s.status = 'completed' AND $wCur
            GROUP BY r.ingredient_id
         ) u ON u.ingredient_id = i.ingredient_id", $okI);

    foreach ($ingRows as $r) {
        $stock = (float) $r['stock_quantity'];
        $reorder = (float) $r['reorder_level'];
        $used = (float) $r['used'];
        $unitCost = (float) $r['cost_per_unit'];
        $rate = $days > 0 ? $used / $days : 0;
        $left = $rate > 0 ? $stock / $rate : null;
        $isLow = $stock <= $reorder;

        $ing['count']++;
        $ing['value'] += $stock * $unitCost;
        $ing['used_cost'] += $used * $unitCost;
        if ($isLow) {
            $ing['low']++;
        }
        $ingUse[] = ['name' => $r['ingredient_name'], 'unit' => $r['unit'], 'used' => $used, 'cost' => $used * $unitCost];
        if ($isLow || ($left !== null && $left <= 7)) {
            $ingLow[] = ['name' => $r['ingredient_name'], 'unit' => $r['unit'], 'stock' => $stock, 'reorder' => $reorder, 'left' => $left, 'low' => $isLow];
        }
    }
    usort($ingUse, fn($a, $b) => $b['cost'] <=> $a['cost']);
    $ingUse = array_slice($ingUse, 0, 8);
    usort($ingLow, fn($a, $b) => ($a['left'] ?? 9999) <=> ($b['left'] ?? 9999));
    $ingLow = array_slice($ingLow, 0, 10);

    foreach (dash_rows($conn,
        "SELECT p.product_name, p.category, p.unit_price, SUM(r.quantity * i.cost_per_unit) AS recipe_cost
         FROM products p
         INNER JOIN recipes r ON r.product_id = p.product_id
         INNER JOIN ingredients i ON i.ingredient_id = r.ingredient_id
         GROUP BY p.product_id, p.product_name, p.category, p.unit_price", $okI) as $r) {
        $price = (float) $r['unit_price'];
        $cost = (float) $r['recipe_cost'];
        $dishCost[] = ['name' => $r['product_name'], 'category' => $r['category'], 'price' => $price, 'cost' => $cost,
                       'margin' => $price > 0 ? ($price - $cost) / $price * 100 : 0];
    }
    usort($dishCost, fn($a, $b) => $a['margin'] <=> $b['margin']);
    $dishCost = array_slice($dishCost, 0, 10);

    if (!$okI && $error === '') {
        $error = 'Ingredient tables not found. Run the ingredients SQL setup in calledb.';
    }
}
$foodCostPct = $cur['revenue'] > 0 ? $ing['used_cost'] / $cur['revenue'] * 100 : 0;
/* ================= insights + chart data ================= */
$hasPrev = $prev['revenue'] > 0;
$insights = [];
if ($cur['orders'] > 0) {
    $d = dash_delta($cur['revenue'], $prev['revenue']);
    if ($d !== null) {
        $insights[] = 'Revenue is ' . ($d >= 0 ? 'up ' : 'down ') . number_format(abs($d), 1) . '% compared with the previous period.';
    }
    if ($best) {
        $insights[] = 'Busiest time: ' . $dayNames[$best[0]] . 's around ' . date('g A', mktime($best[1], 0, 0)) . ' (' . $heatMax . ' orders in one slot).';
    }
    if ($prodRows) {
        $insights[] = 'Best seller by revenue: ' . $prodRows[0]['product_name'] . ' (' . $prodRows[0]['category'] . ') with ' . dashboard_money($prodRows[0]['revenue']) . '.';
    }
    $bestCat = null;
    foreach ($catRows as $c) {
        $m = (float) $c['revenue'] > 0 ? (float) $c['profit'] / (float) $c['revenue'] * 100 : 0;
        if ($bestCat === null || $m > $bestCat[1]) {
            $bestCat = [$c['category'], $m];
        }
    }
    if ($bestCat) {
        $insights[] = 'Highest-margin category: ' . $bestCat[0] . ' at ' . number_format($bestCat[1], 1) . '% margin.';
    }
    if ($inv['dead'] > 0) {
        $insights[] = $inv['dead'] . ' product(s) had no sales in 30 days, tying up ' . dashboard_money($inv['dead_value']) . ' in stock.';
    }
}
/* ================= expenses, menu engineering, void log, alerts ================= */
function dash_exp_sql(string $from, string $to, int $days): string
{
    return "CASE WHEN frequency = 'monthly'
                 THEN (CASE WHEN expense_date <= '$to' THEN amount * 12 / 365 * $days ELSE 0 END)
                 ELSE (CASE WHEN expense_date BETWEEN '$from' AND '$to' THEN amount ELSE 0 END) END";
}

$expTotal = 0.0;
$expPrev = 0.0;
$expByCat = [];
$expList = [];
$netProfit = 0.0;
$netPrev = 0.0;
$netMargin = 0.0;
$breakEven = null;
$avgDaily = $days > 0 ? $cur['revenue'] / $days : 0;
$menuEng = [];
$meChart = ['Star' => [], 'Plowhorse' => [], 'Puzzle' => [], 'Dog' => []];
$meCounts = ['Star' => 0, 'Plowhorse' => 0, 'Puzzle' => 0, 'Dog' => 0];
$voidLog = [];
$voidAmount = 0.0;
$alerts = [];

if (!$conn->connect_error) {
    // ---- Expenses, net profit, break-even ----
    $okE = true;
    $exprCur = dash_exp_sql($from, $to, $days);
    $exprPrev = dash_exp_sql($prevFrom, $prevTo, $days);
    $expTotal = (float) (dash_rows($conn, "SELECT COALESCE(SUM($exprCur), 0) AS t FROM expenses", $okE)[0]['t'] ?? 0);
    $expPrev = (float) (dash_rows($conn, "SELECT COALESCE(SUM($exprPrev), 0) AS t FROM expenses", $okE)[0]['t'] ?? 0);
    $expByCat = dash_rows($conn, "SELECT category, SUM($exprCur) AS total FROM expenses GROUP BY category HAVING total > 0 ORDER BY total DESC", $okE);
    $expList = dash_rows($conn, 'SELECT expense_id, expense_date, category, description, amount, frequency FROM expenses ORDER BY expense_date DESC, expense_id DESC LIMIT 15', $okE);
    $netProfit = $cur['profit'] - $expTotal;
    $netPrev = $prev['profit'] - $expPrev;
    $netMargin = $cur['revenue'] > 0 ? $netProfit / $cur['revenue'] * 100 : 0;
    if ($cur['margin'] > 0 && $expTotal > 0) {
        $breakEven = ($expTotal / $days) / ($cur['margin'] / 100);
    }

    // ---- Menu engineering (popularity vs profit per unit) ----
    $okM = true;
    $meRows = dash_rows($conn,
        "SELECT p.product_name, p.category, p.unit_price, p.cost_price, COALESCE(x.units, 0) AS units
         FROM products p
         LEFT JOIN (
            SELECT si.product_id, SUM(si.quantity) AS units
            FROM sale_items si INNER JOIN sales s ON s.sale_id = si.sale_id
            WHERE s.status = 'completed' AND $wCur
            GROUP BY si.product_id
         ) x ON x.product_id = p.product_id", $okM);
    $totalUnits = 0;
    $totalCm = 0.0;
    foreach ($meRows as $r) {
        $u = (int) $r['units'];
        $totalUnits += $u;
        $totalCm += $u * ((float) $r['unit_price'] - (float) $r['cost_price']);
    }
    if ($meRows && $totalUnits > 0) {
        $popCut = 0.7 * $totalUnits / count($meRows);
        $cmCut = $totalCm / $totalUnits;
        $actions = [
            'Star'      => 'Keep and promote',
            'Plowhorse' => 'Popular but low profit: raise price or cut cost',
            'Puzzle'    => 'Profitable but rarely ordered: promote it',
            'Dog'       => 'Low sales and profit: rework or consider removing',
        ];
        $rank = ['Star' => 1, 'Plowhorse' => 2, 'Puzzle' => 3, 'Dog' => 4];
        foreach ($meRows as $r) {
            $u = (int) $r['units'];
            $cm = (float) $r['unit_price'] - (float) $r['cost_price'];
            $popular = $u >= $popCut;
            $profitable = $cm >= $cmCut;
            $cls = $popular ? ($profitable ? 'Star' : 'Plowhorse') : ($profitable ? 'Puzzle' : 'Dog');
            $meCounts[$cls]++;
            $label = $r['product_name'] . ' (' . $r['category'] . ')';
            $meChart[$cls][] = ['x' => $u, 'y' => round($cm, 2), 'name' => $label];
            $menuEng[] = ['name' => $label, 'units' => $u, 'cm' => $cm, 'class' => $cls, 'action' => $actions[$cls]];
        }
        usort($menuEng, fn($a, $b) => [$rank[$a['class']], $b['units']] <=> [$rank[$b['class']], $a['units']]);
    }

    // ---- Void audit log ----
    $okV = true;
    $voidLog = dash_rows($conn,
        "SELECT s.sale_id, s.sale_date, s.voided_at, s.total_amount,
                COALESCE(c.username, 'Unassigned') AS cashier,
                COALESCE(v.username, 'Unknown') AS voided_by_name,
                COALESCE(s.void_reason, '') AS reason
         FROM sales s
         LEFT JOIN users c ON c.uid = s.user_id
         LEFT JOIN users v ON v.uid = s.voided_by
         WHERE s.status = 'voided' AND $wCur
         ORDER BY COALESCE(s.voided_at, s.sale_date) DESC LIMIT 15", $okV);
    $voidAmount = (float) (dash_rows($conn, "SELECT COALESCE(SUM(s.total_amount), 0) AS t FROM sales s WHERE s.status = 'voided' AND $wCur", $okV)[0]['t'] ?? 0);

    if ($error === '') {
        if (!$okE) {
            $error = 'Expenses table not found. Run the expenses SQL in calledb.';
        } elseif (!$okV) {
            $error = 'Void log columns not found. Run the voided_by / void_reason SQL in calledb.';
        }
    }

    // ---- Alerts ----
    $dRev = dash_delta($cur['revenue'], $prev['revenue']);
    if ($expTotal > 0 && $netProfit < 0) {
        $alerts[] = ['danger', 'Net loss: expenses exceed gross profit by ' . dashboard_money(abs($netProfit)) . ' in this period.'];
    }
    if ($voidRate > 5) {
        $alerts[] = ['danger', 'Void rate is ' . number_format($voidRate, 1) . '% (' . $voids . ' voided sales). Review the void log below.'];
    }
    if ($inv['low'] > 0) {
        $alerts[] = ['warn', $inv['low'] . ' product(s) are at or below their reorder level.'];
    }
    if ($ing['low'] > 0) {
        $alerts[] = ['warn', $ing['low'] . ' ingredient(s) are at or below their reorder level.'];
    }
    if ($dRev !== null && $dRev <= -10) {
        $alerts[] = ['warn', 'Revenue is down ' . number_format(abs($dRev), 1) . '% compared with the previous period.'];
    }
    if ($targets['monthly_target'] > 0 && $forecast < $targets['monthly_target']) {
        $alerts[] = ['warn', 'Projected month-end sales (' . dashboard_money($forecast) . ') are below your monthly target (' . dashboard_money($targets['monthly_target']) . ').'];
    }
    if ($breakEven !== null && $avgDaily < $breakEven) {
        $alerts[] = ['warn', 'Average daily sales (' . dashboard_money($avgDaily) . ') are below the break-even point (' . dashboard_money($breakEven) . ').'];
    }
    if ($todayOrders === 0 && (int) date('G') >= 12) {
        $alerts[] = ['info', 'No sales recorded yet today.'];
    }
    if ($inv['dead'] > 0) {
        $alerts[] = ['info', $inv['dead'] . ' product(s) had no sales in 30 days (' . dashboard_money($inv['dead_value']) . ' of stock tied up).'];
    }
}
$alertLabels = ['danger' => 'Critical', 'warn' => 'Warning', 'info' => 'Notice'];
$chartData = [
    'trend'    => ['labels' => $trendLabels, 'current' => $trendCur, 'previous' => $trendPrev],
    'payment'  => ['labels' => array_column($payRows, 'payment_method'), 'data' => array_map(fn($r) => (float) $r['revenue'], $payRows)],
    'products' => [
        'labels' => array_map(fn($r) => $r['product_name'] . ' (' . $r['category'] . ')', array_slice($prodRows, 0, 6)),
        'data'   => array_map(fn($r) => (float) $r['revenue'], array_slice($prodRows, 0, 6)),
    ],
    'category' => [
        'labels'  => array_column($catRows, 'category'),
        'revenue' => array_map(fn($r) => (float) $r['revenue'], $catRows),
        'profit'  => array_map(fn($r) => (float) $r['profit'], $catRows),
    ],
];

$username = (string) ($_SESSION['username'] ?? '');
$rangeLabel = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));
$prevLabel = date('M j', strtotime($prevFrom)) . ' – ' . date('M j, Y', strtotime($prevTo));
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Business Analytics | Calle Co.</title>
        <link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__ . '/dashboard.css') ?>">
        <link rel="stylesheet" href="navigation.css?v=<?= filemtime(__DIR__ . '/navigation.css') ?>">
    </head>
    <body>
        <?php render_navigation('dashboard'); ?>
        <aside class="dashboard-sidebar" aria-label="Dashboard sections">
            <h2>Sections</h2>
            <nav>
                <a href="#overview" class="active">Overview</a>
                <a href="#profitability">Sales</a>
                <a href="#inventory">Inventory</a>
                <a href="#raw-materials">Raw Materials</a>
                <a href="#menu-engineering">Menu Engineering</a>
                <a href="#void-audit">Void Audit</a>
            </nav>
        </aside>
        <main>
            <section class="intro" id="overview">
                <div><h2>DASHBOARD<!--<?= dashboard_escape($username) ?></h2><p>Showing <?= dashboard_escape($rangeLabel) ?> · compared with <?= dashboard_escape($prevLabel) ?>--> </p></div> 
                <span class="range"><?= $days ?> day<?= $days === 1 ? '' : 's' ?></span>
            </section>

            <form class="toolbar" method="get" action="dashboard.php">
                <?php foreach ($rangeOptions as $key => $label): ?>
                    <a class="chip<?= $range === (string) $key ? ' active' : '' ?>" href="dashboard.php?range=<?= $key ?>"><?= dashboard_escape($label) ?></a>
                <?php endforeach; ?>
                <span class="custom-range">
                    <input type="hidden" name="range" value="custom">
                    <input type="date" name="from" value="<?= dashboard_escape($from) ?>" max="<?= $todayStr ?>" required>
                    <span>to</span>
                    <input type="date" name="to" value="<?= dashboard_escape($to) ?>" max="<?= $todayStr ?>" required>
                    <button type="submit" class="chip<?= $range === 'custom' ? ' active' : '' ?>">Apply</button>
                </span>
                <span class="toolbar-actions">
                    <a class="tool-btn" href="dashboard.php?<?= dashboard_escape($qs) ?>&export=csv">Download CSV</a>
                    <button type="button" class="tool-btn" onclick="window.print()">Print report</button>
                </span>
            </form>

            <?php if ($error !== ''): ?><p class="notice" role="alert"><?= dashboard_escape($error) ?></p><?php endif; ?>
                        <?php if ($alerts): ?>
            <button type="button" class="alert-bell" id="alert-bell" aria-label="Show alerts">🔔 <span id="alert-count"><?= count($alerts) ?></span></button>
            <div class="toast-stack" id="toast-stack" aria-live="polite">
                <?php foreach ($alerts as $a): ?>
                    <div class="toast <?= dashboard_escape($a[0]) ?>" data-type="<?= dashboard_escape($a[0]) ?>" role="alert">
                        <div class="toast-body"><strong><?= dashboard_escape($alertLabels[$a[0]]) ?></strong><span><?= dashboard_escape($a[1]) ?></span></div>
                        <button type="button" class="toast-close" aria-label="Dismiss">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <script>
                (function () {
                    const stack = document.getElementById('toast-stack');
                    const bell = document.getElementById('alert-bell');
                    const count = document.getElementById('alert-count');
                    const toasts = Array.from(stack.querySelectorAll('.toast'));
                    const autoClose = { danger: 0, warn: 15000, info: 8000 }; // 0 = stays until closed

                    function updateCount() {
                        count.textContent = toasts.filter(t => !t.classList.contains('gone')).length;
                    }
                    function dismiss(t) {
                        t.classList.remove('show');
                        setTimeout(() => { t.classList.add('gone'); updateCount(); }, 300);
                    }
                    toasts.forEach((t, i) => {
                        setTimeout(() => t.classList.add('show'), 200 * i);
                        t.querySelector('.toast-close').addEventListener('click', () => dismiss(t));
                        const ms = autoClose[t.dataset.type] || 0;
                        if (ms > 0) { setTimeout(() => dismiss(t), ms + 200 * i); }
                    });
                    bell.addEventListener('click', () => {
                        toasts.forEach((t, i) => {
                            t.classList.remove('gone');
                            setTimeout(() => t.classList.add('show'), 100 * i);
                        });
                        updateCount();
                    });
                })();
            </script>
            <?php endif; ?>
            <section class="metric-grid" aria-label="Business overview">
                <?php
                dash_card('Total revenue', dashboard_money($cur['revenue']), dash_delta_html(dash_delta($cur['revenue'], $prev['revenue'])));
                dash_card('Orders', number_format($cur['orders']), dash_delta_html(dash_delta($cur['orders'], $prev['orders'])));
                dash_card('Average order value', dashboard_money($cur['aov']), dash_delta_html(dash_delta($cur['aov'], $prev['aov'])));
                dash_card('Units sold', number_format($cur['units']), dash_delta_html(dash_delta($cur['units'], $prev['units'])));
                dash_card('Gross profit', dashboard_money($cur['profit']), dash_delta_html(dash_delta($cur['profit'], $prev['profit'])));
                dash_card('Profit margin', number_format($cur['margin'], 1) . '%', dash_pts_html($cur['margin'], $prev['margin'], $hasPrev));
                dash_card('Items per order', number_format($cur['ipo'], 2), dash_delta_html(dash_delta($cur['ipo'], $prev['ipo'])));
                dash_card('Voided sales', number_format($voids), '<span class="delta flat">' . number_format($voidRate, 1) . '% void rate</span>');
                ?>
            </section>
            <h3 class="section-title" id="profitability">PROFITABILITY &amp; BREAK-EVEN</h3>
            <section class="metric-grid" aria-label="Profitability">
                <?php
                dash_card('Operating expenses', dashboard_money($expTotal), '<span class="delta flat">Previous period: ' . dashboard_escape(dashboard_money($expPrev)) . '</span>');
                dash_card('Net profit', dashboard_money($netProfit), dash_delta_html(dash_delta($netProfit, $netPrev)));
                dash_card('Net margin', number_format($netMargin, 1) . '%', '<span class="delta flat">Gross margin ' . number_format($cur['margin'], 1) . '%</span>');
                dash_card('Break-even sales / day', $breakEven === null ? 'N/A' : dashboard_money($breakEven),
                    $breakEven === null ? 'Needs sales and expenses'
                        : '<span class="delta ' . ($avgDaily >= $breakEven ? 'up' : 'down') . '">Avg ' . dashboard_escape(dashboard_money($avgDaily)) . '/day · ' . ($avgDaily >= $breakEven ? 'above' : 'below') . ' break-even</span>');
                ?>
            </section>

            <div class="analytics-grid equal" id="expenses">
                <section class="panel"><h3>EXPENSES BY CATEGORY</h3>
                    <?php
                    $expItems = [];
                    $expMax = $expByCat ? max(1, (float) $expByCat[0]['total']) : 1;
                    foreach ($expByCat as $r) {
                        $share = $expTotal > 0 ? (float) $r['total'] / $expTotal * 100 : 0;
                        $expItems[] = ['name' => $r['category'], 'sub' => number_format($share, 1) . '% of expenses',
                                       'pct' => (float) $r['total'] / $expMax * 100, 'stat' => dashboard_money($r['total'])];
                    }
                    dash_share_list($expItems, 'No expenses in this period. Add some on the right.');
                    ?>
                    <p class="note-line" style="margin-top:1rem;">Monthly expenses are spread evenly per day. One-time expenses count on their date.</p>
                </section>
                <section class="panel"><h3>MANAGE EXPENSES</h3>
                    <form class="targets-form" method="post" action="dashboard.php?<?= dashboard_escape($qs) ?>">
                        <input type="hidden" name="csrf_token" value="<?= dashboard_escape($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="add_expense">
                        <label>Category<input type="text" name="category" list="exp-cats" required placeholder="Rent" maxlength="50"></label>
                        <datalist id="exp-cats"><option value="Rent"><option value="Utilities"><option value="Wages"><option value="Supplies"><option value="Marketing"><option value="Equipment"><option value="Repairs"><option value="Other"></datalist>
                        <label>Description<input type="text" name="description" maxlength="150" placeholder="optional"></label>
                        <label>Amount (₱)<input type="number" name="amount" min="0.01" step="0.01" required></label>
                        <label>Type<select name="frequency"><option value="monthly">Monthly (recurring)</option><option value="one-time">One-time</option></select></label>
                        <label>Date / start date<input type="date" name="expense_date" value="<?= $todayStr ?>" required></label>
                        <button type="submit" class="tool-btn">Add expense</button>
                    </form>
                    <div class="table-wrap scroll-y"><table><thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Amount</th><th>Type</th><th></th></tr></thead><tbody>
                        <?php if ($expList): foreach ($expList as $r): ?><tr>
                            <td><?= dashboard_escape(date('M j, Y', strtotime($r['expense_date']))) ?></td>
                            <td><?= dashboard_escape($r['category']) ?></td>
                            <td><?= dashboard_escape($r['description']) ?></td>
                            <td class="amount"><?= dashboard_money($r['amount']) ?></td>
                            <td><?= $r['frequency'] === 'monthly' ? 'Monthly' : 'One-time' ?></td>
                            <td>
                                <form method="post" action="dashboard.php?<?= dashboard_escape($qs) ?>" onsubmit="return confirm('Delete this expense?');">
                                    <input type="hidden" name="csrf_token" value="<?= dashboard_escape($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="delete_expense">
                                    <input type="hidden" name="expense_id" value="<?= (int) $r['expense_id'] ?>">
                                    <button type="submit" class="tool-btn">Delete</button>
                                </form>
                            </td>
                        </tr><?php endforeach; else: ?><tr><td class="empty" colspan="6">No expenses recorded yet.</td></tr><?php endif; ?>
                    </tbody></table></div>
                </section>
            </div>
            <?php if ($insights): ?>
            <section class="panel spaced"><h3>KEY INSIGHTS</h3><ul class="insight-list">
                <?php foreach ($insights as $line): ?><li><?= dashboard_escape($line) ?></li><?php endforeach; ?>
            </ul></section>
            <?php endif; ?>

            <section class="panel spaced" id="sales-targets"><h3>SALES TARGETS &amp; FORECAST</h3>
                <?php
                dash_progress('Today', $todayRev, $targets['daily_target'], number_format($todayOrders) . ' orders so far today');
                dash_progress('This month (so far)', $mtd, $targets['monthly_target'], 'Day ' . date('j') . ' of ' . date('t'));
                dash_progress('Projected month-end', $forecast, $targets['monthly_target'], 'Forecast = month-to-date sales + your last 14-day daily average for the remaining days.');
                ?>
                <form class="targets-form" method="post" action="dashboard.php?<?= dashboard_escape($qs) ?>">
                    <input type="hidden" name="csrf_token" value="<?= dashboard_escape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_targets">
                    <label>Daily target (₱)<input type="number" name="daily_target" min="0" step="1" value="<?= dashboard_escape($targets['daily_target']) ?>" required></label>
                    <label>Monthly target (₱)<input type="number" name="monthly_target" min="0" step="1" value="<?= dashboard_escape($targets['monthly_target']) ?>" required></label>
                    <button type="submit" class="tool-btn">Save targets</button>
                </form>
            </section>

            <div class="analytics-grid" id="sales-analytics">
                <section class="panel"><h3>REVENUE TREND VS PREVIOUS PERIOD</h3><div class="chart-box"><canvas id="trendChart"></canvas></div></section>
                <section class="panel"><h3>PAYMENT METHODS</h3><div class="chart-box"><canvas id="paymentChart"></canvas></div></section>
            </div>

            <div class="analytics-grid equal">
                <section class="panel"><h3>TOP PRODUCTS BY REVENUE</h3><div class="chart-box"><canvas id="productChart"></canvas></div></section>
                <section class="panel"><h3>REVENUE VS PROFIT BY CATEGORY</h3><div class="chart-box"><canvas id="categoryChart"></canvas></div></section>
            </div>

            <section class="panel spaced"><h3>SALES HEATMAP <i>(ORDERS BY WEEKDAY AND HOUR)</i></h3>
                <?php if ($heat): ?>
                <div class="table-wrap"><table class="heat"><thead><tr><th></th>
                    <?php for ($h = $hMin; $h <= $hMax; $h++): ?><th><?= date('ga', mktime($h, 0, 0)) ?></th><?php endfor; ?>
                </tr></thead><tbody>
                    <?php foreach ($dayNames as $i => $name): ?><tr><th><?= $name ?></th>
                        <?php for ($h = $hMin; $h <= $hMax; $h++): $n = $heat[$i][$h] ?? 0; $a = $heatMax > 0 ? 0.06 + 0.94 * ($n / $heatMax) : 0.06; ?>
                            <td style="background: rgba(34,88,52,<?= round($a, 2) ?>); color: <?= $a > 0.5 ? '#ffffff' : '#225834' ?>" title="<?= $name ?> <?= date('g A', mktime($h, 0, 0)) ?>: <?= $n ?> orders"><?= $n > 0 ? $n : '' ?></td>
                        <?php endfor; ?></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
                <?php else: ?><p class="empty">No sales in this period.</p><?php endif; ?>
            </section>

            <div class="analytics-grid equal">
                <section class="panel"><h3>MOST PROFITABLE PRODUCTS</h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>Units</th><th>Profit</th><th>Margin</th></tr></thead><tbody>
                    <?php if ($topProfit): foreach ($topProfit as $r): ?><tr><td><?= dashboard_escape($r['product_name']) ?> <small>(<?= dashboard_escape($r['category']) ?>)</small></td><td><?= number_format((int) $r['units']) ?></td><td class="amount"><?= dashboard_money($r['profit']) ?></td><td><?= number_format($r['margin'], 1) ?>%</td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="4">No data.</td></tr><?php endif; ?>
                </tbody></table></div></section>
                <section class="panel"><h3>LOWEST MARGIN PRODUCTS</h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>Units</th><th>Revenue</th><th>Margin</th></tr></thead><tbody>
                    <?php if ($lowMargin): foreach ($lowMargin as $r): ?><tr><td><?= dashboard_escape($r['product_name']) ?> <small>(<?= dashboard_escape($r['category']) ?>)</small></td><td><?= number_format((int) $r['units']) ?></td><td><?= dashboard_money($r['revenue']) ?></td><td class="amount"><?= number_format($r['margin'], 1) ?>%</td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="4">No data.</td></tr><?php endif; ?>
                </tbody></table></div></section>
            </div>

            <div class="analytics-grid equal">
                <section class="panel"><h3>BOUGHT TOGETHER <i>(BASKET ANALYSIS)</i></h3><div class="table-wrap"><table><thead><tr><th>Product pair</th><th>Orders</th></tr></thead><tbody>
                    <?php if ($pairRows): foreach ($pairRows as $r): ?><tr><td><?= dashboard_escape($r['a']) ?> + <?= dashboard_escape($r['b']) ?></td><td class="amount"><?= number_format((int) $r['times']) ?></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="2">Not enough multi-item orders yet.</td></tr><?php endif; ?>
                </tbody></table></div></section>
                <section class="panel"><h3>SALES BY CASHIER</h3>
                    <?php
                    $cashItems = [];
                    $cashMax = $cashRows ? max(1, (float) $cashRows[0]['revenue']) : 1;
                    foreach ($cashRows as $r) {
                        $share = $cur['revenue'] > 0 ? (float) $r['revenue'] / $cur['revenue'] * 100 : 0;
                        $cashItems[] = ['name' => $r['cashier'], 'sub' => number_format((int) $r['orders']) . ' orders · ' . number_format($share, 1) . '%',
                                        'pct' => (float) $r['revenue'] / $cashMax * 100, 'stat' => dashboard_money($r['revenue'])];
                    }
                    dash_share_list($cashItems, 'No cashier data in this period.');
                    ?>
                </section>
            </div>

            <h3 class="section-title" id="inventory">INVENTORY ANALYTICS</h3>
            <section class="metric-grid" aria-label="Inventory overview">
                <?php
                dash_card('Stock value (cost)', dashboard_money($inv['stock_cost']), 'Capital tied up in stock');
                dash_card('Stock value (retail)', dashboard_money($inv['stock_retail']), 'If everything sells at menu price');
                dash_card('Low-stock items', number_format($inv['low']), 'At or below reorder level');
                dash_card('Dead stock', number_format($inv['dead']), dashboard_escape(dashboard_money($inv['dead_value'])) . ' with no sales in 30 days');
                ?>
            </section>

            <div class="analytics-grid equal">
                <section class="panel"><h3>SUGGESTED RESTOCK LIST</h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>In stock</th><th>Days left</th><th>Order qty</th></tr></thead><tbody>
                    <?php if ($restock): foreach ($restock as $r): ?><tr><td><?= dashboard_escape($r['name']) ?> <small>(<?= dashboard_escape($r['category']) ?>)</small></td><td><?= number_format($r['stock']) ?></td><td><?= $r['days'] === null ? 'No recent sales' : number_format($r['days'], 1) ?></td><td class="amount"><?= number_format($r['suggest']) ?></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="4">Nothing needs restocking right now.</td></tr><?php endif; ?>
                </tbody></table></div></section>
                <section class="panel"><h3>DEAD STOCK <i>(NO SALES IN 30 DAYS)</i></h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>In stock</th><th>Cost tied up</th></tr></thead><tbody>
                    <?php if ($dead): foreach ($dead as $r): ?><tr><td><?= dashboard_escape($r['name']) ?> <small>(<?= dashboard_escape($r['category']) ?>)</small></td><td><?= number_format($r['stock']) ?></td><td class="amount"><?= dashboard_money($r['value']) ?></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="3">Every product has sold in the last 30 days.</td></tr><?php endif; ?>
                </tbody></table></div></section>
            </div>

            <h3 class="section-title" id="raw-materials">RAW MATERIALS</h3>
            <section class="metric-grid" aria-label="Ingredient overview">
                <?php
                dash_card('Ingredient types', number_format($ing['count']), 'Tracked raw materials');
                dash_card('Low ingredients', number_format($ing['low']), 'At or below reorder level');
                dash_card('Raw material value', dashboard_money($ing['value']), 'Cost of ingredients on hand');
                dash_card('Food cost %', number_format($foodCostPct, 1) . '%', dashboard_escape(dashboard_money($ing['used_cost'])) . ' of ingredients used in this period');
                ?>
            </section>

            <div class="analytics-grid equal">
                <section class="panel"><h3>MOST-USED INGREDIENTS <i>(BY COST)</i></h3>
                    <?php
                    $useItems = [];
                    $useMax = $ingUse ? max(1, $ingUse[0]['cost']) : 1;
                    foreach ($ingUse as $r) {
                        if ($r['used'] <= 0) { continue; }
                        $useItems[] = ['name' => $r['name'], 'sub' => number_format($r['used'], 0) . ' ' . $r['unit'] . ' used',
                                       'pct' => $r['cost'] / $useMax * 100, 'stat' => dashboard_money($r['cost'])];
                    }
                    dash_share_list($useItems, 'No ingredient usage in this period. Add recipes on the Ingredients page.');
                    ?>
                </section>
                <section class="panel"><h3>INGREDIENTS TO REORDER</h3><div class="table-wrap"><table><thead><tr><th>Ingredient</th><th>In stock</th><th>Reorder at</th><th>Days left</th><th>Status</th></tr></thead><tbody>
                    <?php if ($ingLow): foreach ($ingLow as $r): ?><tr><td><?= dashboard_escape($r['name']) ?></td><td><?= number_format($r['stock'], 0) ?> <?= dashboard_escape($r['unit']) ?></td><td><?= number_format($r['reorder'], 0) ?></td><td><?= $r['left'] === null ? 'No usage' : number_format($r['left'], 1) ?></td><td><span class="badge"><?= $r['low'] ? 'Reorder now' : 'Running low' ?></span></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="5">All ingredients are well stocked.</td></tr><?php endif; ?>
                </tbody></table></div></section>
            </div>

            <section class="panel spaced"><h3>DISH COST VS SELLING PRICE <i>(LOWEST MARGIN FIRST)</i></h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>Selling price</th><th>Ingredient cost</th><th>Margin</th></tr></thead><tbody>
                <?php if ($dishCost): foreach ($dishCost as $r): ?><tr><td><?= dashboard_escape($r['name']) ?> <small>(<?= dashboard_escape($r['category']) ?>)</small></td><td><?= dashboard_money($r['price']) ?></td><td><?= dashboard_money($r['cost']) ?></td><td class="amount"><?= number_format($r['margin'], 1) ?>%</td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="4">No recipes yet.</td></tr><?php endif; ?>
            </tbody></table></div></section>

            <h3 class="section-title" id="menu-engineering">MENU ENGINEERING</h3>
            <div class="analytics-grid equal">
                <section class="panel"><h3>POPULARITY VS PROFIT PER ITEM</h3>
                    <div class="chart-box"><canvas id="meChart"></canvas></div>
                    <p class="note-line" style="margin-top:.8rem;">Popular = sells at least 70% of the average item. Profitable = profit per unit at or above the menu average.</p>
                </section>
                <section class="panel"><h3>WHAT EACH GROUP MEANS</h3>
                    <?php
                    $meInfo = [
                        'Star'      => 'Popular and profitable. Keep and promote.',
                        'Plowhorse' => 'Popular but low profit. Raise the price or cut the cost.',
                        'Puzzle'    => 'Profitable but rarely ordered. Promote it.',
                        'Dog'       => 'Low sales and low profit. Rework or consider removing.',
                    ];
                    foreach ($meInfo as $k => $text): ?>
                        <div class="me-row"><span class="me-badge me-<?= strtolower($k) ?>"><?= $k ?></span><span><strong><?= (int) $meCounts[$k] ?> items</strong> · <?= dashboard_escape($text) ?></span></div>
                    <?php endforeach; ?>
                </section>
            </div>

            <section class="panel spaced"><h3>MENU ENGINEERING DETAILS</h3><div class="table-wrap scroll-y"><table><thead><tr><th>Item</th><th>Units sold</th><th>Profit / unit</th><th>Class</th><th>Suggested action</th></tr></thead><tbody>
                <?php if ($menuEng): foreach ($menuEng as $r): ?><tr><td><?= dashboard_escape($r['name']) ?></td><td><?= number_format($r['units']) ?></td><td><?= dashboard_money($r['cm']) ?></td><td><span class="me-badge me-<?= strtolower($r['class']) ?>"><?= dashboard_escape($r['class']) ?></span></td><td><?= dashboard_escape($r['action']) ?></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="5">No sales in this period.</td></tr><?php endif; ?>
            </tbody></table></div></section>

            <h3 class="section-title" id="void-audit">VOID AUDIT LOG</h3>
            <section class="panel spaced"><h3>VOIDED SALES (<?= number_format($voids) ?> · <?= dashboard_money($voidAmount) ?> · <?= number_format($voidRate, 1) ?>% void rate)</h3><div class="table-wrap scroll-y"><table><thead><tr><th>Sale</th><th>Sold on</th><th>Voided on</th><th>Cashier</th><th>Voided by</th><th>Reason</th><th>Amount</th></tr></thead><tbody>
                <?php if ($voidLog): foreach ($voidLog as $r): ?><tr>
                    <td>#<?= dashboard_escape($r['sale_id']) ?></td>
                    <td><?= dashboard_escape(date('M j, Y g:i A', strtotime($r['sale_date']))) ?></td>
                    <td><?= $r['voided_at'] ? dashboard_escape(date('M j, Y g:i A', strtotime($r['voided_at']))) : '-' ?></td>
                    <td><?= dashboard_escape($r['cashier']) ?></td>
                    <td><?= dashboard_escape($r['voided_by_name']) ?></td>
                    <td><?= $r['reason'] !== '' ? dashboard_escape($r['reason']) : '<em>No reason given</em>' ?></td>
                    <td class="amount"><?= dashboard_money($r['total_amount']) ?></td>
                </tr><?php endforeach; else: ?><tr><td class="empty" colspan="7">No voided sales in this period.</td></tr><?php endif; ?>
            </tbody></table></div></section>

            <section class="panel spaced" id="recent-sales"><h3>RECENT SALES</h3><div class="table-wrap"><table><thead><tr><th>Sale ID</th><th>Date</th><th>Cashier</th><th>Payment method</th><th>Total</th></tr></thead><tbody>
                <?php if ($recentSales): foreach ($recentSales as $sale): ?><tr><td>#<?= dashboard_escape($sale['sale_id']) ?></td><td><?= dashboard_escape(date('M j, Y g:i A', strtotime($sale['sale_date']))) ?></td><td><?= dashboard_escape($sale['cashier']) ?></td><td><?= dashboard_escape($sale['payment_method']) ?></td><td class="amount"><?= dashboard_money($sale['total_amount']) ?></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="5">No sales recorded yet.</td></tr><?php endif; ?>
            </tbody></table></div></section>
        </main>

        <script>
            (function () {
                const links = Array.from(document.querySelectorAll('.dashboard-sidebar a'));
                const sections = links.map(link => document.querySelector(link.getAttribute('href'))).filter(Boolean);

                function setActive(id) {
                    links.forEach(link => {
                        link.classList.toggle('active', link.getAttribute('href') === '#' + id);
                    });
                }

                links.forEach(link => {
                    link.addEventListener('click', () => setActive(link.getAttribute('href').slice(1)));
                });

                if ('IntersectionObserver' in window) {
                    const observer = new IntersectionObserver(entries => {
                        const visible = entries
                            .filter(entry => entry.isIntersecting)
                            .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
                        if (visible) setActive(visible.target.id);
                    }, { rootMargin: '-120px 0px -55% 0px', threshold: [0.05, 0.25, 0.5] });
                    sections.forEach(section => observer.observe(section));
                }
            })();
        </script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
        <script>
            const D = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            if (typeof Chart === 'undefined') {
                document.querySelectorAll('.chart-box').forEach(b => {
                    b.innerHTML = '<p class="empty">Charts need an internet connection to load Chart.js.</p>';
                });
            } else {
                const peso = v => '₱' + Number(v).toLocaleString('en-PH', { maximumFractionDigits: 0 });
                const palette = ['#225834', '#3b7456', '#6fa585', '#a9cbb5', '#f2c94c', '#c97b4a', '#7a8b99'];
                Chart.defaults.font.family = 'Montserrat, -apple-system, "Segoe UI", sans-serif';
                Chart.defaults.color = '#225834';
                const money = { callbacks: { label: c => ' ' + (c.dataset.label ? c.dataset.label + ': ' : (c.label ? c.label + ': ' : '')) + peso(c.parsed.y ?? c.parsed.x ?? c.parsed) } };

                new Chart(document.getElementById('trendChart'), {
                    type: 'line',
                    data: {
                        labels: D.trend.labels,
                        datasets: [
                            { label: 'This period', data: D.trend.current, borderColor: '#225834', backgroundColor: 'rgba(34,88,52,.12)', fill: true, tension: .3, pointRadius: 2 },
                            { label: 'Previous period', data: D.trend.previous, borderColor: '#9aa5a0', borderDash: [6, 4], fill: false, tension: .3, pointRadius: 0 }
                        ]
                    },
                    options: {
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        scales: { y: { beginAtZero: true, ticks: { callback: peso } }, x: { ticks: { maxTicksLimit: 10 } } },
                        plugins: { tooltip: money, legend: { position: 'bottom' } }
                    }
                });

                new Chart(document.getElementById('paymentChart'), {
                    type: 'doughnut',
                    data: { labels: D.payment.labels, datasets: [{ data: D.payment.data, backgroundColor: palette, borderColor: '#ffffff', borderWidth: 2 }] },
                    options: {
                        maintainAspectRatio: false, cutout: '62%',
                        plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: c => ' ' + c.label + ': ' + peso(c.parsed) } } }
                    }
                });

                new Chart(document.getElementById('productChart'), {
                    type: 'bar',
                    data: { labels: D.products.labels, datasets: [{ label: 'Revenue', data: D.products.data, backgroundColor: '#225834', borderRadius: 4 }] },
                    options: {
                        indexAxis: 'y', maintainAspectRatio: false,
                        scales: { x: { beginAtZero: true, ticks: { callback: peso } } },
                        plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ' + peso(c.parsed.x) } } }
                    }
                });

                new Chart(document.getElementById('categoryChart'), {
                    type: 'bar',
                    data: {
                        labels: D.category.labels,
                        datasets: [
                            { label: 'Revenue', data: D.category.revenue, backgroundColor: '#225834', borderRadius: 4 },
                            { label: 'Profit', data: D.category.profit, backgroundColor: '#f2c94c', borderRadius: 4 }
                        ]
                    },
                    options: {
                        maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true, ticks: { callback: peso } }, x: { ticks: { maxRotation: 40, minRotation: 0 } } },
                        plugins: { legend: { position: 'bottom' }, tooltip: money }
                    }
                });
            }
        </script>
                <script>
            (function () {
                if (typeof Chart === 'undefined' || !document.getElementById('meChart')) { return; }
                const ME = <?= json_encode($meChart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                const colors = { Star: '#225834', Plowhorse: '#f2c94c', Puzzle: '#6fa585', Dog: '#b42318' };
                new Chart(document.getElementById('meChart'), {
                    type: 'scatter',
                    data: { datasets: Object.keys(ME).map(k => ({ label: k, data: ME[k], backgroundColor: colors[k], pointRadius: 6, pointHoverRadius: 8 })) },
                    options: {
                        maintainAspectRatio: false,
                        scales: {
                            x: { beginAtZero: true, title: { display: true, text: 'Units sold' } },
                            y: { beginAtZero: true, title: { display: true, text: 'Profit per unit (₱)' } }
                        },
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: { callbacks: { label: c => ' ' + c.raw.name + ': ' + c.raw.x + ' sold, ₱' + c.raw.y + ' profit each' } }
                        }
                    }
                });
            })();
        </script>
        <?php render_footer(); ?>
    </body>
</html>