<?php

function render_navigation(string $section, bool $publicPage = false): void
{
    if ($publicPage) {
        $links = [
            'features' => ['label' => 'Features', 'href' => '#features'],
            'dashboard' => ['label' => 'Dashboard', 'href' => '/calleco/admin/dashboard.php'],
            'how-it-works' => ['label' => 'How it works', 'href' => '#how-it-works'],
            'visit' => ['label' => 'Visit', 'href' => '#visit'],
        ];
        ?>
        <header class="site-header" id="top">
            <div class="header-inner">
                <a class="site-brand" href="#top" aria-label="CALLE Co. home">
                    <span class="site-logo"><img src="/calleco/admin/calleco-logo.png" alt="CALLE Co. logo"></span>
                    <span class="site-name">
                        <strong>CALLE Co.</strong>
                        <small>Business Analytics</small>
                    </span>
                </a>
                <nav class="site-nav" aria-label="Main navigation">
                    <?php foreach ($links as $key => $link): ?>
                        <a href="<?= htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8') ?>"<?= $section === $key ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endforeach; ?>
                </nav>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a class="site-signout" href="/calleco/admin/logout.php">Sign out</a>
                <?php else: ?>
                    <a class="site-signout" href="/calleco/admin/login.php">Sign in</a>
                <?php endif; ?>
            </div>
        </header>
        <?php
        return;
    }

    $homeLink = isset($_SESSION['user_id'])
        ? ['label' => 'Home', 'href' => '../index.php', 'section' => 'home']
        : ['label' => 'Login', 'href' => 'login.php', 'section' => 'login'];

    $links = [
        'home' => $homeLink,
        'dashboard' => ['label' => 'Dashboard', 'href' => 'dashboard.php'],
        'pos' => ['label' => 'Point of Sale', 'href' => 'pos.php'],
        'inventory' => ['label' => 'Inventory', 'href' => 'inventory.php'],
        'ingredients' => ['label' => 'Ingredients', 'href' => 'ingredients.php'],
        'transactions' => ['label' => 'Transactions', 'href' => 'transactions.php'],
    ];
    ?>
    <header class="site-header">
        <div class="header-inner">
            <a class="site-brand" href="<?= isset($_SESSION['user_id']) ? '../index.php' : 'login.php' ?>">
                <span class="site-logo"><img src="calleco-logo.png" alt="CALLE Co. logo"></span>
                <span class="site-name">
                    <strong>CALLE Co.</strong>
                    <small>Business Analytics</small>
                </span>
            </a>
            <nav class="site-nav" aria-label="Main navigation">
                <?php foreach ($links as $key => $link): ?>
                    <a href="<?= htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8') ?>"<?= $section === ($link['section'] ?? $key) ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a class="site-signout" href="logout.php">Sign out</a>
            <?php endif; ?>
        </div>
    </header>
    <?php
}

function render_footer(bool $publicPage = false): void
{
    $baseUrl = '/calleco';
    ?>
    <footer class="site-footer">
        <div class="footer-grid">
            <div>
                <a class="site-brand" href="<?= $publicPage ? '#top' : $baseUrl . '/index.php' ?>" aria-label="CALLE Co. home">
                    <span class="site-logo"><img src="<?= $baseUrl ?>/admin/calleco-logo.png" alt="CALLE Co. logo"></span>
                    <span class="site-name">
                        <strong>CALLE Co.</strong>
                        <small>Business Analytics</small>
                    </span>
                </a>
                <address>32 Del Carmen St., Jaro<br>Iloilo City, Philippines</address>
            </div>
            <div>
                <h3>Pages</h3>
                <?php if ($publicPage): ?>
                    <a href="#features">Features</a>
                    <a href="<?= $baseUrl ?>/admin/dashboard.php">Dashboard</a>
                    <a href="#how-it-works">How it works</a>
                    <a href="#visit">Visit</a>
                <?php else: ?>
                    <a href="<?= $baseUrl ?>/admin/dashboard.php">Dashboard</a>
                    <a href="<?= $baseUrl ?>/admin/pos.php">Point of Sale</a>
                    <a href="<?= $baseUrl ?>/admin/inventory.php">Inventory</a>
                    <a href="<?= $baseUrl ?>/admin/transactions.php">Transactions</a>
                <?php endif; ?>
            </div>
            <div>
                <h3>Staff</h3>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?= $baseUrl ?>/admin/logout.php">Sign out</a>
                <?php else: ?>
                    <a href="<?= $baseUrl ?>/admin/login.php">Sign in</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> CALLE Co. Business Analytics &middot; Jaro, Iloilo City Branch</span>
        </div>
    </footer>
    <?php
}