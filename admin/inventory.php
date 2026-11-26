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

function inv_escape($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

if (!$conn->connect_error) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            $error = 'Session expired. Please try again.';
                } elseif ($action === 'create_product') {
            $name = trim($_POST['product_name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $price = filter_var($_POST['unit_price'] ?? '', FILTER_VALIDATE_FLOAT);
            $cost = filter_var($_POST['cost_price'] ?? '', FILTER_VALIDATE_FLOAT);
            $stock = filter_var($_POST['stock_quantity'] ?? '', FILTER_VALIDATE_INT);
            $reorder = filter_var($_POST['reorder_level'] ?? '', FILTER_VALIDATE_INT);

            if ($name === '' || $category === '' || $price === false || $cost === false || $stock === false || $reorder === false) {
                $error = 'Provide valid values for all fields.';
            } else {
                $stmt = $conn->prepare('INSERT INTO products (product_name, category, unit_price, cost_price, stock_quantity, reorder_level) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ssddii', $name, $category, $price, $cost, $stock, $reorder);
                $stmt->execute();
                $stmt->close();
                header('Location: inventory.php?success=created');
                exit;
            }
        } elseif ($action === 'update_product') {
            $pId = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
            $name = trim($_POST['product_name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $price = filter_var($_POST['unit_price'] ?? '', FILTER_VALIDATE_FLOAT);
            $stock = filter_var($_POST['stock_quantity'] ?? '', FILTER_VALIDATE_INT);
            $reorder = filter_var($_POST['reorder_level'] ?? '', FILTER_VALIDATE_INT);

            if ($pId === false || $name === '' || $category === '' || $price === false || $stock === false || $reorder === false) {
                $error = 'Invalid input for updating product.';
            } else {
                $stmt = $conn->prepare('UPDATE products SET product_name = ?, category = ?, unit_price = ?, stock_quantity = ?, reorder_level = ? WHERE product_id = ?');
                $stmt->bind_param('ssdiii', $name, $category, $price, $stock, $reorder, $pId);
                $stmt->execute();
                $stmt->close();
                header('Location: inventory.php?success=updated');
                exit;
            }
        } elseif ($action === 'delete_product') {
            $pId = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
            if ($pId !== false) {
                $stmt = $conn->prepare('DELETE FROM products WHERE product_id = ?');
                $stmt->bind_param('i', $pId);
                $stmt->execute();
                $stmt->close();
                header('Location: inventory.php?success=deleted');
                exit;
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management | CALLE Co.</title>
    <link rel="stylesheet" href="inventory.css?v=<?= file_exists(__DIR__ . '/inventory.css') ? filemtime(__DIR__ . '/inventory.css') : time() ?>">
    <link rel="stylesheet" href="navigation.css?v=<?= file_exists(__DIR__ . '/navigation.css') ? filemtime(__DIR__ . '/navigation.css') : time() ?>">
</head>
<body>
<?php render_navigation('inventory'); ?>
<main>
    <section class="intro">
        <div>
            <h2>INVENTORY MANAGEMENT</h2>
            <p>Add new products, edit pricing, update stock levels, or remove items.</p>
        </div>
    </section>

    <?php if ($error !== ''): ?><p class="notice" role="alert"><?= inv_escape($error) ?></p><?php endif; ?>
    <?php if ($success === 'created'): ?><p class="notice success">Product created successfully!</p>
    <?php elseif ($success === 'updated'): ?><p class="notice success">Product details updated in database!</p>
    <?php elseif ($success === 'deleted'): ?><p class="notice success">Product deleted from database!</p><?php endif; ?>

    <div class="layout inventory-layout">
        <section class="panel">
            <h2>Add New Product</h2>
            <form method="post" action="inventory.php">
                <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="create_product">
                
                <label for="product_name">Product Name</label>
                <input type="text" id="product_name" name="product_name" required placeholder="e.g. Taro Milk Tea">
                
                <label for="category">Category</label>
                <input type="text" id="category" name="category" required placeholder="e.g. Milk Tea, Snacks">
                
                <label for="unit_price">Price (₱)</label>
                <input type="number" step="0.01" id="unit_price" name="unit_price" required placeholder="0.00">

                <label for="cost_price">Cost Price (₱)</label>
                <input type="number" step="0.01" id="cost_price" name="cost_price" min="0" required placeholder="0.00">
                
                <label for="stock_quantity">Initial Stock</label>
                <input type="number" id="stock_quantity" name="stock_quantity" min="0" required placeholder="0">
                
                <label for="reorder_level">Reorder Alert Level</label>
                <input type="number" id="reorder_level" name="reorder_level" min="0" required placeholder="5">
                
                <button type="submit" class="submit-btn" style="margin-top:1.2rem;">Add Product</button>
            </form>
        </section>

        <section class="panel">
            <h2>Product Catalog & Database Editor</h2>
            
            <div class="filter-bar">
                <input type="text" id="inv-search" placeholder="🔍 Search inventory item...">
                <select id="inv-category-filter">
                    <option value="ALL">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= inv_escape($cat) ?>"><?= inv_escape($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-grid-container" id="inventory-grid">
                <?php foreach ($products as $product): ?>
                    <div class="inventory-card" 
                         data-name="<?= inv_escape(strtolower($product['product_name'])) ?>" 
                         data-category="<?= inv_escape($product['category']) ?>">
                        <form method="post" action="inventory.php">
                            <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="update_product">
                            <input type="hidden" name="product_id" value="<?= inv_escape($product['product_id']) ?>">
                            
                            <div class="inv-grid-2">
                                <div>
                                    <label>Product Name</label>
                                    <input type="text" name="product_name" value="<?= inv_escape($product['product_name']) ?>" required>
                                </div>
                                <div>
                                    <label>Category</label>
                                    <input type="text" name="category" value="<?= inv_escape($product['category']) ?>" required>
                                </div>
                            </div>

                            <div class="inv-grid-3" style="margin-top:.5rem;">
                                <div>
                                    <label>Price (₱)</label>
                                    <input type="number" step="0.01" name="unit_price" value="<?= inv_escape($product['unit_price']) ?>" required>
                                </div>
                                <div>
                                    <label>Stock Qty</label>
                                    <input type="number" name="stock_quantity" min="0" value="<?= inv_escape($product['stock_quantity']) ?>" required>
                                </div>
                                <div>
                                    <label>Reorder Level</label>
                                    <input type="number" name="reorder_level" min="0" value="<?= inv_escape($product['reorder_level']) ?>" required>
                                </div>
                            </div>

                            <div class="inv-actions" style="margin-top:.8rem;">
                                <button type="submit" class="btn-save">Save Changes</button>
                            </div>
                        </form>

                        <form method="post" action="inventory.php" onsubmit="return confirm('Delete <?= inv_escape($product['product_name']) ?> from database?');">
                            <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="delete_product">
                            <input type="hidden" name="product_id" value="<?= inv_escape($product['product_id']) ?>">
                            <button type="submit" class="btn-delete">Delete Product</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</main>
<script>
    const invSearch = document.querySelector('#inv-search');
    const invCategoryFilter = document.querySelector('#inv-category-filter');
    const invCards = document.querySelectorAll('.inventory-card');

    function filterInventory() {
        const searchTerm = invSearch.value.toLowerCase().trim();
        const selectedCategory = invCategoryFilter.value;

        invCards.forEach(card => {
            const matchesSearch = card.dataset.name.includes(searchTerm);
            const matchesCategory = selectedCategory === 'ALL' || card.dataset.category === selectedCategory;

            if (matchesSearch && matchesCategory) {
                card.style.display = 'block';
            } else {
                card.style.display = 'none';
            }
        });
    }

    invSearch.addEventListener('input', filterInventory);
    invCategoryFilter.addEventListener('change', filterInventory);
</script>
<?php render_footer(); ?>
</body>
</html>