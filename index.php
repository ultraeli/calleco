<?php
$baseUrl = '/calleco';
session_start();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/admin/navigation.php';
require_once __DIR__ . '/admin/db.php';

function landing_period_stats(mysqli $conn, string $from, string $to): array
{
    $salesQuery = $conn->prepare(
        "SELECT COALESCE(SUM(total_amount), 0) AS revenue, COUNT(*) AS orders
         FROM sales
         WHERE status = 'completed' AND sale_date >= ? AND sale_date < ?"
    );
    if (!$salesQuery) {
        throw new RuntimeException('Unable to prepare sales summary.');
    }

    $salesQuery->bind_param('ss', $from, $to);
    $salesQuery->execute();
    $sales = $salesQuery->get_result()->fetch_assoc();
    $salesQuery->close();

    $profitQuery = $conn->prepare(
        "SELECT COALESCE(SUM(si.quantity * (si.unit_price - p.cost_price)), 0) AS profit
         FROM sale_items si
         INNER JOIN sales s ON s.sale_id = si.sale_id
         INNER JOIN products p ON p.product_id = si.product_id
         WHERE s.status = 'completed' AND s.sale_date >= ? AND s.sale_date < ?"
    );
    if (!$profitQuery) {
        throw new RuntimeException('Unable to prepare profit summary.');
    }

    $profitQuery->bind_param('ss', $from, $to);
    $profitQuery->execute();
    $profit = $profitQuery->get_result()->fetch_assoc();
    $profitQuery->close();

    $revenue = (float) ($sales['revenue'] ?? 0);
    $grossProfit = (float) ($profit['profit'] ?? 0);
    return [
        'revenue' => $revenue,
        'orders' => (int) ($sales['orders'] ?? 0),
        'profit' => $grossProfit,
        'margin' => $revenue > 0 ? $grossProfit / $revenue * 100 : 0,
    ];
}

function landing_delta(float $current, float $previous, bool $percentagePoints = false): string
{
    if ($previous == 0.0) {
        return $current == 0.0 ? 'No previous data' : 'New this period';
    }

    $change = $percentagePoints
        ? $current - $previous
        : (($current - $previous) / abs($previous)) * 100;
    $arrow = $change >= 0 ? '▲' : '▼';
    $value = number_format(abs($change), 1) . ($percentagePoints ? ' pts' : '%');
    return $arrow . ' ' . $value . ' vs previous 30 days';
}

$today = date('Y-m-d');
$currentFrom = date('Y-m-d', strtotime('-29 days', strtotime($today)));
$currentTo = date('Y-m-d', strtotime('+1 day', strtotime($today)));
$previousFrom = date('Y-m-d', strtotime('-59 days', strtotime($today)));
$previousTo = $currentFrom;
$currentStats = null;
$previousStats = null;
$previewError = '';

if ($conn->connect_error) {
    $previewError = 'Live sales data is currently unavailable.';
} else {
    try {
        $conn->set_charset('utf8mb4');
        $currentStats = landing_period_stats($conn, $currentFrom . ' 00:00:00', $currentTo . ' 00:00:00');
        $previousStats = landing_period_stats($conn, $previousFrom . ' 00:00:00', $previousTo . ' 00:00:00');
    } catch (Throwable $exception) {
        $currentStats = null;
        $previousStats = null;
        $previewError = 'Live sales data is currently unavailable.';
    } finally {
        $conn->close();
    }
}

$formatLandingMoney = static function (float $amount): string {
    return '₱' . number_format($amount, 2);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CALLE Co. | Business Analytics</title>
    <meta name="description" content="A simple business dashboard for sales, inventory, ingredients and daily reports.">
    <link rel="stylesheet" href="<?= $baseUrl ?>/landing.css?v=<?= filemtime(__DIR__ . '/landing.css') ?>">
    <link rel="stylesheet" href="<?= $baseUrl ?>/admin/navigation.css?v=<?= filemtime(__DIR__ . '/admin/navigation.css') ?>">
</head>
<body>
    <?php render_navigation('home', true); ?>

    <main>
        <section class="hero">
            <div class="container hero-grid">
                <div class="hero-copy">
                    <h1>Every cup.<br>Every peso.<br><em>One view.</em></h1>
                    <p class="hero-lead">CALLE Co. Business Analytics brings the register, the stockroom and the books together — so the team can keep making affordable, perfect cups while the numbers take care of themselves.</p>
                    <div class="hero-actions">
                        <a class="button button-light" href="<?= $baseUrl ?>/admin/login.php"><span aria-hidden="true">▣</span> Staff sign in</a>
                        <a class="button button-outline" href="#features">See what's inside <span aria-hidden="true">→</span></a>
                    </div>
                </div>
                <div class="hero-visual" aria-label="CALLE Co. drink">
                    <img class="hero-placeholder" src="<?= $baseUrl ?>/assets/img/coffee1.jpg" alt="A CALLE Co. milk tea drink">
                    <div class="circle-copy">
                        <h2>Affordable perfection in every cup.</h2>
                        <p>Embrace our budget-friendly beverages.</p>
                    </div>
                    <div class="profit-card">
                        <small>GROSS PROFIT · 30 DAYS</small>
                        <strong><?= $currentStats !== null ? htmlspecialchars($formatLandingMoney($currentStats['profit']), ENT_QUOTES, 'UTF-8') : 'Unavailable' ?></strong>
                        <span><?= $currentStats !== null ? htmlspecialchars(landing_delta($currentStats['profit'], $previousStats['profit']), ENT_QUOTES, 'UTF-8') : 'Live sales data unavailable' ?></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="dashboard-preview" id="dashboard">
            <div class="container">
                <div class="preview-panel">
                    <div class="preview-heading">
                        <div>
                            <p class="eyebrow">A LOOK AT THE DASHBOARD</p>
                            <h2>Here's how the last 30 days look.</h2>
                        </div>
                        <span class="range-chip"><?= date('M j', strtotime($currentFrom)) ?>–<?= date('M j, Y', strtotime($today)) ?></span>
                    </div>
                    <?php if ($previewError !== ''): ?>
                        <p class="preview-error" role="status"><?= htmlspecialchars($previewError, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <div class="metric-grid">
                        <article class="metric-card">
                            <p>Total revenue</p>
                            <strong><?= $currentStats !== null ? htmlspecialchars($formatLandingMoney($currentStats['revenue']), ENT_QUOTES, 'UTF-8') : 'Unavailable' ?></strong>
                            <small><?= $currentStats !== null ? htmlspecialchars(landing_delta($currentStats['revenue'], $previousStats['revenue']), ENT_QUOTES, 'UTF-8') : 'Live sales data unavailable' ?></small>
                        </article>
                        <article class="metric-card">
                            <p>Orders</p>
                            <strong><?= $currentStats !== null ? number_format($currentStats['orders']) : 'Unavailable' ?></strong>
                            <small><?= $currentStats !== null ? htmlspecialchars(landing_delta((float) $currentStats['orders'], (float) $previousStats['orders']), ENT_QUOTES, 'UTF-8') : 'Live sales data unavailable' ?></small>
                        </article>
                        <article class="metric-card">
                            <p>Gross profit</p>
                            <strong><?= $currentStats !== null ? htmlspecialchars($formatLandingMoney($currentStats['profit']), ENT_QUOTES, 'UTF-8') : 'Unavailable' ?></strong>
                            <small><?= $currentStats !== null ? htmlspecialchars(landing_delta($currentStats['profit'], $previousStats['profit']), ENT_QUOTES, 'UTF-8') : 'Live sales data unavailable' ?></small>
                        </article>
                        <article class="metric-card">
                            <p>Profit margin</p>
                            <strong><?= $currentStats !== null ? number_format($currentStats['margin'], 1) . '%' : 'Unavailable' ?></strong>
                            <small><?= $currentStats !== null ? htmlspecialchars(landing_delta($currentStats['margin'], $previousStats['margin'], true), ENT_QUOTES, 'UTF-8') : 'Live sales data unavailable' ?></small>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <section class="features-section" id="features">
            <div class="container">
                <p class="eyebrow">WHAT'S INSIDE</p>
                <h2>Everything the branch<br>runs on, in one place.</h2>
                <div class="feature-grid">
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">▥</span>
                        <h3>Dashboard</h3>
                        <p>Revenue, orders, average order value and margin for any date range, compared with the period before.</p>
                        <a href="<?= $baseUrl ?>/admin/dashboard.php">Open dashboard <span>→</span></a>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">▣</span>
                        <h3>Point of Sale</h3>
                        <p>Ring up drinks quickly at the counter. Every sale lands in the numbers right away.</p>
                        <a href="<?= $baseUrl ?>/admin/pos.php">Open register <span>→</span></a>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">◇</span>
                        <h3>Inventory</h3>
                        <p>Know what's on the shelf — cups, lids, straws and sealing film — before you run out mid-rush.</p>
                        <a href="<?= $baseUrl ?>/admin/inventory.php">Manage inventory <span>→</span></a>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">⌘</span>
                        <h3>Ingredients</h3>
                        <p>Track tea, milk, syrups and pearls so recipes stay consistent and costs stay honest.</p>
                        <a href="<?= $baseUrl ?>/admin/ingredients.php">Manage ingredients <span>→</span></a>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">▤</span>
                        <h3>Transactions</h3>
                        <p>A clean record of every order, including voided sales, ready to review anytime.</p>
                        <a href="<?= $baseUrl ?>/admin/transactions.php">View transactions <span>→</span></a>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">↓</span>
                        <h3>Reports</h3>
                        <p>Download a CSV or print a report for the owner's meeting in one click.</p>
                        <a href="<?= $baseUrl ?>/admin/dashboard.php?export=csv">Download CSV <span>→</span></a>
                    </article>
                </div>
            </div>
        </section>

        <section class="profit-section">
            <div class="container profit-grid">
                <div>
                    <p class="eyebrow">PROFITABILITY &amp; BREAK-EVEN</p>
                    <h2>Know where every<br>peso goes.</h2>
                    <p class="profit-copy">Log rent, wages, utilities and one-time repairs. The dashboard turns them into net profit, net margin and the daily sales you need to break even.</p>
                    <div class="profit-metrics">
                        <div><small>BREAK-EVEN / DAY</small><strong>₱2,472.95</strong></div>
                        <div><small>NET MARGIN</small><strong>11.0%</strong></div>
                    </div>
                </div>
                <div class="expenses-card">
                    <div class="expenses-heading">
                        <h3>Expenses by category</h3>
        
                    </div>
                    <div class="expense-row">
                        <div><strong>Wages</strong><small>46.4% of expenses</small></div>
                        <span class="expense-bar"><i style="--width: 78%"></i></span>
                        <b>₱17,753.42</b>
                    </div>
                    <div class="expense-row">
                        <div><strong>Rent</strong><small>20.8% of expenses</small></div>
                        <span class="expense-bar"><i style="--width: 35%"></i></span>
                        <b>₱7,890.41</b>
                    </div>
                    <div class="expense-row">
                        <div><strong>Equipment</strong><small>11.8% of expenses</small></div>
                        <span class="expense-bar"><i style="--width: 23%"></i></span>
                        <b>₱4,500.00</b>
                    </div>
                    <div class="expense-row">
                        <div><strong>Utilities</strong><small>9% of expenses</small></div>
                        <span class="expense-bar"><i style="--width: 16%"></i></span>
                        <b>₱3,452.05</b>
                    </div>
                </div>
            </div>
        </section>

        <section class="how-section" id="how-it-works">
            <div class="container how-grid">
                <img class="counter-placeholder" src="<?= $baseUrl ?>/assets/img/coffee2.jpg" alt="The CALLE Co. counter and team">
                <div class="how-copy">
                    <p class="eyebrow">HOW A SHIFT WORKS</p>
                    <h2>Built for the counter,<br>not the office.</h2>
                    <ol>
                        <li><span>01</span><div><h3>Open the register</h3><p>Sign in at the start of the shift and take orders from the Point of Sale screen.</p></div></li>
                        <li><span>02</span><div><h3>Keep stock in check</h3><p>Update inventory and ingredients as deliveries arrive and supplies get used.</p></div></li>
                        <li><span>03</span><div><h3>Read the day</h3><p>Close out with the dashboard: sales, expenses, net profit and whether you passed break-even.</p></div></li>
                    </ol>
                </div>
            </div>
        </section>

        <section class="cta-section" id="visit">
            <div class="container">
                <div class="cta-card">
                    <div>
                        <h2>Ready for today's shift?</h2>
                        <p>Sign in with your staff account to open the register, update stock or check the numbers.</p>
                        <a class="button button-dark" href="<?= $baseUrl ?>/admin/login.php"> Staff sign in</a>
                    </div>
                    <img class="cta-logo" src="<?= $baseUrl ?>/admin/calleco-logo.png" alt="CALLE Co. logo">
                </div>
            </div>
        </section>
    </main>

    <?php render_footer(true); ?>

</body>
</html>
