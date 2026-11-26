<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/navigation.php';
$error = '';
$success = $_GET['success'] ?? '';
$statusFilter = $_GET['status'] ?? 'all';
$paymentFilter = $_GET['payment'] ?? 'all';
$sortFilter = $_GET['sort'] ?? 'newest';

if (!in_array($statusFilter, ['all', 'completed', 'voided'], true)) {
    $statusFilter = 'all';
}
if (!in_array($sortFilter, ['newest', 'oldest', 'highest', 'lowest'], true)) {
    $sortFilter = 'newest';
}
$paymentOptions = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function trans_escape($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function trans_money($val): string {
    return '₱' . number_format((float) $val, 2);
}

if (!$conn->connect_error) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void_sale') {
        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            $error = 'Session expired.';
        } else {
            $saleId = filter_var($_POST['sale_id'] ?? '', FILTER_VALIDATE_INT);
            if ($saleId !== false) {
                $conn->begin_transaction();
                try {
                    $chk = $conn->prepare('SELECT status, is_sample FROM sales WHERE sale_id = ? FOR UPDATE');
                    $chk->bind_param('i', $saleId);
                    $chk->execute();
                    $saleRow = $chk->get_result()->fetch_assoc();
                    if (!$saleRow || $saleRow['status'] !== 'completed') {
                        throw new RuntimeException('This sale was already voided or does not exist.');
                    }

                    // Sample (fake) sales never deducted stock, so they must not restore it either
                    if ((int) $saleRow['is_sample'] === 0) {
                        $itemsStmt = $conn->prepare('SELECT product_id, quantity FROM sale_items WHERE sale_id = ?');
                        $itemsStmt->bind_param('i', $saleId);
                        $itemsStmt->execute();
                        $voidItems = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

                        $updateStock = $conn->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE product_id = ?');
                        $recipeStmt = $conn->prepare('SELECT ingredient_id, quantity FROM recipes WHERE product_id = ?');
                        $restoreIng = $conn->prepare('UPDATE ingredients SET stock_quantity = stock_quantity + ? WHERE ingredient_id = ?');

                        foreach ($voidItems as $item) {
                            $updateStock->bind_param('ii', $item['quantity'], $item['product_id']);
                            $updateStock->execute();

                            $recipeStmt->bind_param('i', $item['product_id']);
                            $recipeStmt->execute();
                            foreach ($recipeStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $line) {
                                $amount = (float) $line['quantity'] * (int) $item['quantity'];
                                $restoreIng->bind_param('di', $amount, $line['ingredient_id']);
                                $restoreIng->execute();
                            }
                        }
                    }

                    $voidSale = $conn->prepare("UPDATE sales SET status = 'voided', voided_at = NOW(), voided_by = ?, void_reason = ? WHERE sale_id = ?");
                    $voidedBy = (int) $_SESSION['user_id'];
                    $reason = mb_substr(trim($_POST['void_reason'] ?? ''), 0, 150);
                    $voidSale->bind_param('isi', $voidedBy, $reason, $saleId);
                    $voidSale->execute();

                    $conn->commit();
                    $filterQuery = http_build_query([
                        'success' => 'voided',
                        'status' => in_array($_GET['status'] ?? 'all', ['all', 'completed', 'voided'], true) ? $_GET['status'] : 'all',
                        'payment' => $_GET['payment'] ?? 'all',
                        'sort' => in_array($_GET['sort'] ?? 'newest', ['newest', 'oldest', 'highest', 'lowest'], true) ? $_GET['sort'] : 'newest',
                    ]);
                    header('Location: transactions.php?' . $filterQuery);
                    exit;
                } catch (Throwable $ex) {
                    $conn->rollback();
                    $error = $ex->getMessage();
                }
            }
        }
    }

    $userMap = [];
    $userRes = $conn->query('SELECT * FROM users');
    if ($userRes) {
        while ($u = $userRes->fetch_assoc()) {
           $uId = $u['uid'] ?? $u['user_id'] ?? $u['id'] ?? null;
            if ($uId !== null) {
                $userMap[$uId] = $u['username'] ?? 'Staff';
            }
        }
    }

    $sales = [];
    $salesQuery = "SELECT * FROM sales ORDER BY sale_date DESC";
    $res = $conn->query($salesQuery);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $saleId = (int)$row['sale_id'];
            
            $sellerId = $row['user_id'] ?? null;
            $row['username'] = ($sellerId && isset($userMap[$sellerId])) ? $userMap[$sellerId] : 'Staff';

            $itemsQuery = $conn->query("SELECT si.quantity, si.unit_price, p.product_name 
                                        FROM sale_items si 
                                        LEFT JOIN products p ON si.product_id = p.product_id 
                                        WHERE si.sale_id = {$saleId}");
            $row['items'] = [];
            if ($itemsQuery) {
                while ($item = $itemsQuery->fetch_assoc()) {
                    $row['items'][] = $item;
                }
            }
            $sales[] = $row;
        }
    }

    $paymentOptions = [];
    foreach ($sales as $sale) {
        $paymentName = trim((string) ($sale['payment_method'] ?? ''));
        if ($paymentName !== '') {
            $paymentOptions[$paymentName] = $paymentName;
        }
    }
    ksort($paymentOptions, SORT_NATURAL | SORT_FLAG_CASE);

    if (!isset($paymentOptions[$paymentFilter]) && $paymentFilter !== 'all') {
        $paymentFilter = 'all';
    }

    $sales = array_values(array_filter($sales, function ($sale) use ($statusFilter, $paymentFilter): bool {
        $status = $sale['status'] ?? 'completed';
        $statusMatches = $statusFilter === 'all' || $status === $statusFilter;
        $paymentMatches = $paymentFilter === 'all'
            || (string) ($sale['payment_method'] ?? '') === $paymentFilter;
        return $statusMatches && $paymentMatches;
    }));

    usort($sales, function ($a, $b) use ($sortFilter): int {
        if ($sortFilter === 'highest') {
            return (float) $b['total_amount'] <=> (float) $a['total_amount'];
        }
        if ($sortFilter === 'lowest') {
            return (float) $a['total_amount'] <=> (float) $b['total_amount'];
        }
        if ($sortFilter === 'oldest') {
            return strtotime((string) $a['sale_date']) <=> strtotime((string) $b['sale_date']);
        }
        return strtotime((string) $b['sale_date']) <=> strtotime((string) $a['sale_date']);
    });
} else {
    $error = 'Database connection error.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History | CALLE Co.</title>
    <link rel="stylesheet" href="transactions.css?v=<?= file_exists(__DIR__ . '/transactions.css') ? filemtime(__DIR__ . '/transactions.css') : time() ?>">
    <link rel="stylesheet" href="navigation.css?v=<?= file_exists(__DIR__ . '/navigation.css') ? filemtime(__DIR__ . '/navigation.css') : time() ?>">
</head>
<body>
<?php render_navigation('transactions'); ?>
<main>
    <section class="intro">
        <div>
            <h2>TRANSACTION HISTORY</h2>
            <p>View sales history, cashiers, or void transactions to automatically restore stock.</p>
        </div>
    </section>

    <?php if ($error !== ''): ?><p class="notice" role="alert"><?= trans_escape($error) ?></p><?php endif; ?>
    <?php if ($success === 'voided'): ?><p class="notice success">Transaction voided and stock restored!</p><?php endif; ?>

    <section class="panel">
        <form class="transaction-filters" method="get" action="transactions.php">
            <label for="status-filter">Status
                <select id="status-filter" name="status">
                    <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All transactions</option>
                    <option value="completed"<?= $statusFilter === 'completed' ? ' selected' : '' ?>>Completed only</option>
                    <option value="voided"<?= $statusFilter === 'voided' ? ' selected' : '' ?>>Voided only</option>
                </select>
            </label>
            <label for="payment-filter">Payment
                <select id="payment-filter" name="payment">
                    <option value="all"<?= $paymentFilter === 'all' ? ' selected' : '' ?>>All payment options</option>
                    <?php foreach ($paymentOptions as $option): ?>
                        <option value="<?= trans_escape($option) ?>"<?= $paymentFilter === $option ? ' selected' : '' ?>><?= trans_escape($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label for="sort-filter">Total
                <select id="sort-filter" name="sort">
                    <option value="newest"<?= $sortFilter === 'newest' ? ' selected' : '' ?>>Newest first</option>
                    <option value="oldest"<?= $sortFilter === 'oldest' ? ' selected' : '' ?>>Oldest first</option>
                    <option value="highest"<?= $sortFilter === 'highest' ? ' selected' : '' ?>>Highest total</option>
                    <option value="lowest"<?= $sortFilter === 'lowest' ? ' selected' : '' ?>>Lowest total</option>
                </select>
            </label>
            <button type="submit" class="filter-submit">Apply filters</button>
            <a class="filter-reset" href="transactions.php">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Sale ID</th>
                        <th>Date & Time</th>
                        <th>Cashier</th>
                        <th>Items Purchased</th>
                        <th>Payment</th>
                        <th>Total</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($sales): ?>
                        <?php foreach ($sales as $sale): ?>
                            <tr>
                                <td>#<?= trans_escape($sale['sale_id']) ?></td>
                                <td><?= trans_escape(date('M j, Y g:i A', strtotime($sale['sale_date']))) ?></td>
                                <td><?= trans_escape($sale['username']) ?></td>
                                <td>
                                    <?php foreach ($sale['items'] as $item): ?>
                                        <div><?= trans_escape($item['product_name'] ?? 'Item') ?> x <?= (int)$item['quantity'] ?> (<?= trans_money($item['unit_price']) ?>)</div>
                                    <?php endforeach; ?>
                                </td>
                                <td><?= trans_escape($sale['payment_method']) ?></td>
                                <td class="amount"><?= trans_money($sale['total_amount']) ?></td>
                                <td>
                                    <?php if (($sale['status'] ?? 'completed') === 'voided'): ?>
                                        <span class="badge-void">Voided</span>
                                    <?php else: ?>
                                    <form method="post" action="transactions.php?<?= trans_escape(http_build_query(['status' => $statusFilter, 'payment' => $paymentFilter, 'sort' => $sortFilter])) ?>" onsubmit="var r = prompt('Reason for voiding Sale #<?= trans_escape($sale['sale_id']) ?>? (optional)', ''); if (r === null) { return false; } this.elements['void_reason'].value = r; return true;">
                                        <input type="hidden" name="csrf_token" value="<?= trans_escape($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="void_sale">
                                        <input type="hidden" name="sale_id" value="<?= trans_escape($sale['sale_id']) ?>">
                                        <input type="hidden" name="void_reason" value="">
                                        <button type="submit" class="btn-delete">Void Sale</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="muted">No sales recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php render_footer(); ?>
</body>
</html>