<?php
session_start();
date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$products = $conn->query('SELECT product_id, unit_price FROM products')->fetch_all(MYSQLI_ASSOC);
if (!$products) {
    exit('No products found. Import menu_seed.sql first.');
}

if (($_GET['go'] ?? '') !== '1') {
    echo '<p>This adds several hundred sample sales over the last 90 days (flagged is_sample = 1).</p>'
       . '<p><a href="seed_sales.php?go=1">Generate sample sales</a> (run it once only)</p>';
    exit;
}

$uids = array_column($conn->query('SELECT uid FROM users')->fetch_all(MYSQLI_ASSOC), 'uid');
if (!$uids) {
    $uids = [(int) $_SESSION['user_id']];
}

$hourWeights = [9 => 2, 10 => 4, 11 => 6, 12 => 10, 13 => 9, 14 => 6, 15 => 7, 16 => 8, 17 => 11, 18 => 12, 19 => 9, 20 => 5, 21 => 3];
$hourPool = [];
foreach ($hourWeights as $h => $w) {
    for ($i = 0; $i < $w; $i++) {
        $hourPool[] = $h;
    }
}
$payPool = array_merge(array_fill(0, 45, 'Cash'), array_fill(0, 40, 'GCash'), array_fill(0, 15, 'Card'));
$n = count($products);

$conn->begin_transaction();
try {
    $insSale = $conn->prepare("INSERT INTO sales (user_id, sale_date, total_amount, payment_method, status, is_sample) VALUES (?, ?, ?, ?, 'completed', 1)");
    $insItem = $conn->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
    $count = 0;

    for ($back = 90; $back >= 1; $back--) {
        $day = strtotime("-$back day");
        $orders = ((int) date('N', $day) >= 6) ? mt_rand(10, 18) : mt_rand(5, 11);

        for ($o = 0; $o < $orders; $o++) {
            $when = date('Y-m-d', $day) . ' ' . sprintf('%02d:%02d:%02d', $hourPool[array_rand($hourPool)], mt_rand(0, 59), mt_rand(0, 59));
            $lines = [];
            $total = 0.0;
            $k = mt_rand(1, 4);
            for ($j = 0; $j < $k; $j++) {
                $idx = min($n - 1, (int) floor($n * pow(mt_rand() / mt_getrandmax(), 1.5)));
                $p = $products[$idx];
                $qty = mt_rand(1, 2);
                $pid = (int) $p['product_id'];
                if (!isset($lines[$pid])) {
                    $lines[$pid] = ['qty' => 0, 'price' => (float) $p['unit_price']];
                }
                $lines[$pid]['qty'] += $qty;
                $total += $qty * (float) $p['unit_price'];
            }

            $uid = (int) $uids[array_rand($uids)];
            $pay = $payPool[array_rand($payPool)];
            $insSale->bind_param('isds', $uid, $when, $total, $pay);
            $insSale->execute();
            $saleId = $conn->insert_id;

            foreach ($lines as $pid => $l) {
                $qty = $l['qty'];
                $price = $l['price'];
                $insItem->bind_param('iiid', $saleId, $pid, $qty, $price);
                $insItem->execute();
            }
            $count++;
        }
    }
    $conn->commit();
    echo "<p>Done. Added $count sample sales.</p><p><a href='dashboard.php'>Open the dashboard</a></p>"
       . "<p>To remove them later, run: <code>DELETE FROM sales WHERE is_sample = 1;</code><br>Delete this seed_sales.php file when you're done.</p>";
} catch (Throwable $e) {
    $conn->rollback();
    echo 'Failed: ' . htmlspecialchars($e->getMessage());
}