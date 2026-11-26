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

function ing_escape($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function ing_num($v): string
{
    return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
}

function ing_money($v): string
{
    return '₱' . number_format((float) $v, 2);
}

$selected = filter_var($_GET['product'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$ingredients = [];
$products = [];
$recipeLines = [];

if ($conn->connect_error) {
    $error = 'Database connection error.';
} else {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $back = filter_var($_POST['product'] ?? '', FILTER_VALIDATE_INT);
            $backQs = $back ? '&product=' . $back : '';

            if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
                $error = 'Session expired. Please try again.';
            } elseif ($action === 'add_ingredient' || $action === 'update_ingredient') {
                $id = filter_var($_POST['ingredient_id'] ?? '', FILTER_VALIDATE_INT);
                $name = trim($_POST['ingredient_name'] ?? '');
                $unit = trim($_POST['unit'] ?? '');
                $stock = filter_var($_POST['stock_quantity'] ?? '', FILTER_VALIDATE_FLOAT);
                $reorder = filter_var($_POST['reorder_level'] ?? '', FILTER_VALIDATE_FLOAT);
                $cost = filter_var($_POST['cost_per_unit'] ?? '', FILTER_VALIDATE_FLOAT);

                if ($name === '' || $unit === '' || $stock === false || $reorder === false || $cost === false
                    || $stock < 0 || $reorder < 0 || $cost < 0 || ($action === 'update_ingredient' && $id === false)) {
                    $error = 'Provide valid values for all ingredient fields.';
                } elseif ($action === 'add_ingredient') {
                    $stmt = $conn->prepare('INSERT INTO ingredients (ingredient_name, unit, stock_quantity, reorder_level, cost_per_unit) VALUES (?, ?, ?, ?, ?)');
                    $stmt->bind_param('ssddd', $name, $unit, $stock, $reorder, $cost);
                    $stmt->execute();
                    header('Location: ingredients.php?success=created' . $backQs);
                    exit;
                } else {
                    $stmt = $conn->prepare('UPDATE ingredients SET ingredient_name = ?, unit = ?, stock_quantity = ?, reorder_level = ?, cost_per_unit = ? WHERE ingredient_id = ?');
                    $stmt->bind_param('ssdddi', $name, $unit, $stock, $reorder, $cost, $id);
                    $stmt->execute();
                    header('Location: ingredients.php?success=updated' . $backQs);
                    exit;
                }
            } elseif ($action === 'delete_ingredient') {
                $id = filter_var($_POST['ingredient_id'] ?? '', FILTER_VALIDATE_INT);
                if ($id !== false) {
                    try {
                        $stmt = $conn->prepare('DELETE FROM ingredients WHERE ingredient_id = ?');
                        $stmt->bind_param('i', $id);
                        $stmt->execute();
                        header('Location: ingredients.php?success=deleted' . $backQs);
                        exit;
                    } catch (Throwable $e) {
                        $error = 'This ingredient is used in a recipe. Remove it from the recipes first.';
                    }
                }
            } elseif ($action === 'add_recipe_line') {
                $pid = filter_var($_POST['product'] ?? '', FILTER_VALIDATE_INT);
                $iid = filter_var($_POST['ingredient_id'] ?? '', FILTER_VALIDATE_INT);
                $qty = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_FLOAT);
                if ($pid === false || $iid === false || $qty === false || $qty <= 0) {
                    $error = 'Choose an ingredient and a quantity greater than zero.';
                } else {
                    $stmt = $conn->prepare('INSERT INTO recipes (product_id, ingredient_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)');
                    $stmt->bind_param('iid', $pid, $iid, $qty);
                    $stmt->execute();
                    header('Location: ingredients.php?success=recipe' . $backQs);
                    exit;
                }
            } elseif ($action === 'remove_recipe_line') {
                $rid = filter_var($_POST['recipe_id'] ?? '', FILTER_VALIDATE_INT);
                if ($rid !== false) {
                    $stmt = $conn->prepare('DELETE FROM recipes WHERE recipe_id = ?');
                    $stmt->bind_param('i', $rid);
                    $stmt->execute();
                    header('Location: ingredients.php?success=recipe' . $backQs);
                    exit;
                }
            }
        }

        $res = $conn->query('SELECT * FROM ingredients ORDER BY ingredient_name');
        $ingredients = $res->fetch_all(MYSQLI_ASSOC);
        $res = $conn->query('SELECT product_id, product_name, category, unit_price FROM products ORDER BY category, product_name');
        $products = $res->fetch_all(MYSQLI_ASSOC);

        if ($selected) {
            $stmt = $conn->prepare('SELECT r.recipe_id, i.ingredient_name, i.unit, i.cost_per_unit, r.quantity
                                    FROM recipes r INNER JOIN ingredients i ON i.ingredient_id = r.ingredient_id
                                    WHERE r.product_id = ? ORDER BY i.ingredient_name');
            $stmt->bind_param('i', $selected);
            $stmt->execute();
            $recipeLines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Throwable $e) {
        $error = $error !== '' ? $error : 'Could not save or load. Make sure you ran the ingredients SQL setup (and the name is not a duplicate).';
    }
}

$selectedProduct = null;
foreach ($products as $p) {
    if ((int) $p['product_id'] === $selected) {
        $selectedProduct = $p;
    }
}
$recipeCost = 0.0;
foreach ($recipeLines as $l) {
    $recipeCost += (float) $l['quantity'] * (float) $l['cost_per_unit'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ingredients | CALLE Co.</title>
    <link rel="stylesheet" href="inventory.css?v=<?= filemtime(__DIR__ . '/inventory.css') ?>">
    <link rel="stylesheet" href="navigation.css?v=<?= filemtime(__DIR__ . '/navigation.css') ?>">
</head>
<body>
<?php render_navigation('ingredients'); ?>
<main>
    <section class="intro">
        <div>
            <h2>INGREDIENT TRACKING</h2>
            <p>Track raw materials (milk, flour, chicken...) and define the recipe of each menu item. Sales deduct ingredients automatically.</p>
        </div>
    </section>

    <?php if ($error !== ''): ?><p class="notice" role="alert"><?= ing_escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="notice success">Saved successfully!</p><?php endif; ?>

    <div class="layout inventory-layout">
        <section class="panel">
            <h2>Add Ingredient</h2>
            <form method="post" action="ingredients.php">
                <input type="hidden" name="csrf_token" value="<?= ing_escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add_ingredient">
                <input type="hidden" name="product" value="<?= $selected ?>">

                <label for="ingredient_name">Ingredient name</label>
                <input type="text" id="ingredient_name" name="ingredient_name" required placeholder="e.g. Fresh Milk">

                <label for="unit">Unit</label>
                <input type="text" id="unit" name="unit" list="units" required placeholder="ml, g, pcs">
                <datalist id="units"><option value="ml"><option value="g"><option value="pcs"></datalist>

                <label for="stock_quantity">Current stock</label>
                <input type="number" step="0.01" min="0" id="stock_quantity" name="stock_quantity" required placeholder="0">

                <label for="reorder_level">Reorder alert level</label>
                <input type="number" step="0.01" min="0" id="reorder_level" name="reorder_level" required placeholder="0">

                <label for="cost_per_unit">Cost per unit (₱)</label>
                <input type="number" step="0.0001" min="0" id="cost_per_unit" name="cost_per_unit" required placeholder="0.08">

                <button type="submit" class="submit-btn">Add Ingredient</button>
            </form>
        </section>

        <section class="panel">
            <h2>Raw Materials Stock</h2>
            <p class="muted">Edit the stock number whenever you buy or count ingredients, then Save.</p>
            <input type="text" id="ing-search" placeholder="🔍 Search ingredient..." style="margin-top:1rem;">
            <div class="inventory-grid-container">
                <?php foreach ($ingredients as $ing): ?>
                    <div class="inventory-card" data-name="<?= ing_escape(strtolower($ing['ingredient_name'])) ?>">
                        <form method="post" action="ingredients.php">
                            <input type="hidden" name="csrf_token" value="<?= ing_escape($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="update_ingredient">
                            <input type="hidden" name="ingredient_id" value="<?= ing_escape($ing['ingredient_id']) ?>">
                            <input type="hidden" name="product" value="<?= $selected ?>">
                            <?php if ((float) $ing['stock_quantity'] <= (float) $ing['reorder_level']): ?><span class="badge">Low stock</span><?php endif; ?>
                            <div class="inv-grid-2">
                                <div><label>Name</label><input type="text" name="ingredient_name" value="<?= ing_escape($ing['ingredient_name']) ?>" required></div>
                                <div><label>Unit</label><input type="text" name="unit" value="<?= ing_escape($ing['unit']) ?>" required></div>
                            </div>
                            <div class="inv-grid-3">
                                <div><label>Stock</label><input type="number" step="0.01" min="0" name="stock_quantity" value="<?= ing_num($ing['stock_quantity']) ?>" required></div>
                                <div><label>Reorder</label><input type="number" step="0.01" min="0" name="reorder_level" value="<?= ing_num($ing['reorder_level']) ?>" required></div>
                                <div><label>₱ / unit</label><input type="number" step="0.0001" min="0" name="cost_per_unit" value="<?= ing_escape($ing['cost_per_unit']) ?>" required></div>
                            </div>
                            <div style="margin-top:.8rem;"><button type="submit" class="btn-save">Save Changes</button></div>
                        </form>
                        <form method="post" action="ingredients.php" onsubmit="return confirm('Delete <?= ing_escape($ing['ingredient_name']) ?>?');">
                            <input type="hidden" name="csrf_token" value="<?= ing_escape($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="delete_ingredient">
                            <input type="hidden" name="ingredient_id" value="<?= ing_escape($ing['ingredient_id']) ?>">
                            <input type="hidden" name="product" value="<?= $selected ?>">
                            <button type="submit" class="btn-delete">Delete</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <section class="panel" id="recipes" style="margin-top:1.5rem;">
        <h2>Recipes (ingredients per serving)</h2>
        <p class="muted">Pick a product and list what goes into ONE serving.</p>
        <form method="get" action="ingredients.php#recipes">
            <label for="product">Product</label>
            <select id="product" name="product" onchange="this.form.submit()">
                <option value="">Select a product...</option>
                <?php foreach ($products as $p): ?>
                    <option value="<?= (int) $p['product_id'] ?>"<?= (int) $p['product_id'] === $selected ? ' selected' : '' ?>><?= ing_escape($p['category'] . ' — ' . $p['product_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ($selectedProduct): ?>
            <div class="table-wrap" style="margin-top:1rem;"><table>
                <thead><tr><th>Ingredient</th><th>Qty per serving</th><th>Cost</th><th></th></tr></thead>
                <tbody>
                <?php if ($recipeLines): foreach ($recipeLines as $l): ?>
                    <tr>
                        <td><?= ing_escape($l['ingredient_name']) ?></td>
                        <td><?= ing_num($l['quantity']) ?> <?= ing_escape($l['unit']) ?></td>
                        <td><?= ing_money((float) $l['quantity'] * (float) $l['cost_per_unit']) ?></td>
                        <td>
                            <form method="post" action="ingredients.php">
                                <input type="hidden" name="csrf_token" value="<?= ing_escape($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="remove_recipe_line">
                                <input type="hidden" name="recipe_id" value="<?= (int) $l['recipe_id'] ?>">
                                <input type="hidden" name="product" value="<?= $selected ?>">
                                <button type="submit" class="btn-delete">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="4" class="muted">No recipe yet. Sales of this product will not deduct ingredients.</td></tr>
                <?php endif; ?>
                </tbody>
            </table></div>

            <p><strong>Ingredient cost per serving: <?= ing_money($recipeCost) ?></strong> ·
               Selling price: <?= ing_money($selectedProduct['unit_price']) ?> ·
               Margin: <?= (float) $selectedProduct['unit_price'] > 0 ? number_format(((float) $selectedProduct['unit_price'] - $recipeCost) / (float) $selectedProduct['unit_price'] * 100, 1) : '0.0' ?>%</p>

            <form method="post" action="ingredients.php" class="recipe-add">
                <input type="hidden" name="csrf_token" value="<?= ing_escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add_recipe_line">
                <input type="hidden" name="product" value="<?= $selected ?>">
                <div>
                    <label for="r_ing">Ingredient</label>
                    <select id="r_ing" name="ingredient_id" required>
                        <?php foreach ($ingredients as $ing): ?>
                            <option value="<?= (int) $ing['ingredient_id'] ?>"><?= ing_escape($ing['ingredient_name'] . ' (' . $ing['unit'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="r_qty">Quantity per serving</label>
                    <input type="number" id="r_qty" name="quantity" step="0.001" min="0.001" required placeholder="0">
                </div>
                <button type="submit" class="btn-save">Add / Update</button>
            </form>
        <?php endif; ?>
    </section>
</main>
<script>
    const ingSearch = document.querySelector('#ing-search');
    const ingCards = document.querySelectorAll('.inventory-card');

    ingSearch.addEventListener('input', () => {
        const term = ingSearch.value.toLowerCase().trim();
        ingCards.forEach(card => {
            card.style.display = card.dataset.name.includes(term) ? '' : 'none';
        });
    });
</script>
<?php render_footer(); ?>
</body>
</html>