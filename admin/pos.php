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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function pos_escape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function pos_money($value): string {
    return '₱' . number_format((float) $value, 2);
}

if (!$conn->connect_error) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            $error = 'Session expired. Please try again.';
        } else {
            $paymentMethod = trim($_POST['payment_method'] ?? '');
            $quantities = $_POST['quantity'] ?? [];
            $items = [];
            $total = 0;
            $validPaymentMethods = ['Cash', 'GCash', 'Card'];

            if (!in_array($paymentMethod, $validPaymentMethods, true)) {
                $error = 'Choose a valid payment method.';
            } else {

                foreach ($quantities as $productId => $quantity) {
                    $pId = filter_var($productId, FILTER_VALIDATE_INT);
                    $qty = filter_var($quantity, FILTER_VALIDATE_INT);
                    if ($pId !== false && $pId > 0 && $qty !== false && $qty > 0) {
                        $items[$pId] = $qty;
                    }
                }

                if (empty($items)) {
                    $error = 'Add at least one item to complete the sale.';
                } else {
                                        $conn->begin_transaction();
                    try {
                        $productStmt = $conn->prepare('SELECT product_name, unit_price, stock_quantity FROM products WHERE product_id = ? FOR UPDATE');

                        $hasUserId = false;
                        $colCheck = $conn->query("SHOW COLUMNS FROM sales LIKE 'user_id'");
                        if ($colCheck && $colCheck->num_rows > 0) {
                            $hasUserId = true;
                        }

                        if ($hasUserId) {
                            $insertSale = $conn->prepare('INSERT INTO sales (user_id, total_amount, payment_method) VALUES (?, ?, ?)');
                        } else {
                            $insertSale = $conn->prepare('INSERT INTO sales (total_amount, payment_method) VALUES (?, ?)');
                        }

                        $insertItem = $conn->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
                        $updateStock = $conn->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE product_id = ?');

                        foreach ($items as $pId => $qty) {
                            $productStmt->bind_param('i', $pId);
                            $productStmt->execute();
                            $prod = $productStmt->get_result()->fetch_assoc();
                            if (!$prod || (int) $prod['stock_quantity'] < $qty) {
                                throw new RuntimeException('Insufficient stock for ' . ($prod['product_name'] ?? 'product'));
                            }
                            $total += (float) $prod['unit_price'] * $qty;
                        }

                        // ---- work out and check the raw ingredients this order needs ----
                        $need = [];
                        $ingNames = [];
                        $recipeStmt = $conn->prepare('SELECT r.ingredient_id, r.quantity, i.ingredient_name FROM recipes r INNER JOIN ingredients i ON i.ingredient_id = r.ingredient_id WHERE r.product_id = ?');
                        foreach ($items as $pId => $qty) {
                            $recipeStmt->bind_param('i', $pId);
                            $recipeStmt->execute();
                            $lines = $recipeStmt->get_result();
                            while ($line = $lines->fetch_assoc()) {
                                $iid = (int) $line['ingredient_id'];
                                $need[$iid] = ($need[$iid] ?? 0) + (float) $line['quantity'] * $qty;
                                $ingNames[$iid] = $line['ingredient_name'];
                            }
                        }
                        ksort($need);
                        if ($need) {
                            $ingStmt = $conn->prepare('SELECT stock_quantity FROM ingredients WHERE ingredient_id = ? FOR UPDATE');
                            foreach ($need as $iid => $amount) {
                                $ingStmt->bind_param('i', $iid);
                                $ingStmt->execute();
                                $ingRow = $ingStmt->get_result()->fetch_assoc();
                                if (!$ingRow || (float) $ingRow['stock_quantity'] < $amount) {
                                    throw new RuntimeException('Not enough ' . $ingNames[$iid] . ' in stock for this order.');
                                }
                            }
                            $useIng = $conn->prepare('UPDATE ingredients SET stock_quantity = stock_quantity - ? WHERE ingredient_id = ?');
                            foreach ($need as $iid => $amount) {
                                $useIng->bind_param('di', $amount, $iid);
                                $useIng->execute();
                            }
                        }
                        // ---- end ingredients ----

                        if ($hasUserId) {
                            $userId = $_SESSION['user_id'];
                            $insertSale->bind_param('ids', $userId, $total, $paymentMethod);
                        } else {
                            $insertSale->bind_param('ds', $total, $paymentMethod);
                        }
                        $insertSale->execute();
                        $saleId = $conn->insert_id;

                        foreach ($items as $pId => $qty) {
                            $productStmt->bind_param('i', $pId);
                            $productStmt->execute();
                            $prod = $productStmt->get_result()->fetch_assoc();
                            $unitPrice = (float) $prod['unit_price'];

                            $insertItem->bind_param('iiid', $saleId, $pId, $qty, $unitPrice);
                            $insertItem->execute();

                            $updateStock->bind_param('ii', $qty, $pId);
                            $updateStock->execute();
                        }
                        $conn->commit();
                        header('Location: pos.php?success=sale');
                        exit;
                    } catch (Throwable $ex) {
                        $conn->rollback();
                        $error = $ex->getMessage();
                    }
                }
            }
        }   
     }
    $products = [];
    $categories = [];
    $res = $conn->query('SELECT product_id, product_name, category, unit_price, stock_quantity, reorder_level FROM products ORDER BY category, product_name');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $products[] = $row;
            if (!in_array($row['category'], $categories, true)) {
                $categories[] = $row['category'];
            }
        }
    }
} else {
    $error = 'Database connection error.';
}

$username = (string) ($_SESSION['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale | CALLE Co.</title>
    <link rel="stylesheet" href="pos.css?v=<?= file_exists(__DIR__ . '/pos.css') ? filemtime(__DIR__ . '/pos.css') : time() ?>">
    <link rel="stylesheet" href="navigation.css?v=<?= file_exists(__DIR__ . '/navigation.css') ? filemtime(__DIR__ . '/navigation.css') : time() ?>">
</head>
<body>
<?php render_navigation('pos'); ?>
<main>
    <section class="intro">
        <div>
            <h2>POS</h2>
            <p>Welcome, <?= pos_escape($username) ?>. Select items to perform transactions.</p>
        </div>
        <a class="nav-link" href="transactions.php">View History</a>
    </section>

    <?php if ($error !== ''): ?><p class="notice" role="alert"><?= pos_escape($error) ?></p><?php endif; ?>
    <?php if ($success === 'sale'): ?><p class="notice success" role="status">Sale recorded and inventory updated!</p><?php endif; ?>

    <div class="layout pos-layout">
        <section class="panel menu-panel">
            <h2>Menu</h2>
            <p class="muted">Search products or filter by category.</p>

            <div class="filter-bar">
                <input type="text" id="pos-search" placeholder="🔍 Search menu item...">
                <select id="pos-category-filter">
                    <option value="ALL">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= pos_escape($cat) ?>"><?= pos_escape($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="menu-grid" id="menu-grid">
                <?php foreach ($products as $product): ?>
                    <article class="menu-item<?= (int) $product['stock_quantity'] <= (int) $product['reorder_level'] ? ' low' : '' ?>" 
                             data-name="<?= pos_escape(strtolower($product['product_name'])) ?>" 
                             data-category="<?= pos_escape($product['category']) ?>">
                        <span class="category"><?= pos_escape($product['category']) ?></span>
                        <h3><?= pos_escape($product['product_name']) ?></h3>
                        <span class="price"><?= pos_money($product['unit_price']) ?></span>
                        <span class="stock"><?= number_format((int) $product['stock_quantity']) ?> in stock</span>
                        <input class="qty" id="qty-<?= pos_escape($product['product_id']) ?>" type="number" min="0" max="<?= pos_escape($product['stock_quantity']) ?>" data-id="<?= pos_escape($product['product_id']) ?>" data-name="<?= pos_escape($product['product_name']) ?>" data-price="<?= pos_escape($product['unit_price']) ?>" placeholder="Add quantity">
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel sale-checkout-panel">
            <h2>Current sale & Checkout</h2>
            <p class="muted">Quantities update dynamically as you type.</p>
            
            <form method="post" action="pos.php" id="sale-form">
                <input type="hidden" name="csrf_token" value="<?= pos_escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="checkout">
                
                <div id="cart-lines">
                    <p class="muted">No items selected.</p>
                </div>

                <div class="total">
                    <span>Total</span>
                    <span id="total">₱0.00</span>
                </div>

                <div class="checkout-controls">
                    <label for="payment_method">Payment method</label>
                    <select id="payment_method" name="payment_method" required>
                        <option value="">Select method</option>
                        <option>Cash</option>
                        <option>GCash</option>
                        <option>Card</option>
                    </select>
                    <button type="submit" class="submit-btn">Complete sale</button>
                </div>
            </form>
        </section>
    </div>
</main>
<script>
    const quantityInputs = document.querySelectorAll('.qty');
    const cartLines = document.querySelector('#cart-lines');
    const totalElement = document.querySelector('#total');
    
    const searchInput = document.querySelector('#pos-search');
    const categoryFilter = document.querySelector('#pos-category-filter');
    const menuItems = document.querySelectorAll('.menu-item');

    function filterMenu() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const selectedCategory = categoryFilter.value;

        menuItems.forEach(item => {
            const matchesSearch = item.dataset.name.includes(searchTerm);
            const matchesCategory = selectedCategory === 'ALL' || item.dataset.category === selectedCategory;

            if (matchesSearch && matchesCategory) {
                item.style.display = 'flex';
            } else {
                item.style.display = 'none';
            }
        });
    }

    searchInput.addEventListener('input', filterMenu);
    categoryFilter.addEventListener('change', filterMenu);

    function removeFromCart(id) {
        const input = document.querySelector(`#qty-${id}`);
        if (input) {
            input.value = '';
            renderCart();
        }
    }

    function renderCart() {
        let total = 0;
        let html = '';

        quantityInputs.forEach((input) => {
            const quantity = Number.parseInt(input.value, 10) || 0;
            if (quantity < 1) return;
            const price = Number.parseFloat(input.dataset.price);
            total += price * quantity;
            html += `<div class="cart-line">
                <div class="cart-item-info">
                    <span>${input.dataset.name} x ${quantity}</span>
                    <small>₱${(price * quantity).toFixed(2)}</small>
                </div>
                <button type="button" class="cart-remove-btn" onclick="removeFromCart(${input.dataset.id})">Remove</button>
                <input type="hidden" name="quantity[${input.dataset.id}]" value="${quantity}">
            </div>`;
        });

        cartLines.innerHTML = html || '<p class="muted">No items selected.</p>';
        totalElement.textContent = `₱${total.toFixed(2)}`;
    }

    quantityInputs.forEach((input) => {
        input.addEventListener('input', (e) => {
            renderCart();

            const itemCard = e.target.closest('.menu-item');
            if (itemCard && e.target.value > 0) {
                itemCard.style.transform = 'scale(0.98)';
                setTimeout(() => {
                    itemCard.style.transform = '';
                }, 120);
            }
        });
    });
</script>
    <?php render_footer(); ?>
</body>
</html>