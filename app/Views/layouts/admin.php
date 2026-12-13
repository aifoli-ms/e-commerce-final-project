<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the admin view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this layouts view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Wrap admin pages with the shared header, sidebar, notices, and footer.
 use App\Core\{Session,View};
$adminPath = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
$hasSidebar = !empty($adminSidebar) && $adminPath !== '/admin/login';
$groups = [
    'Overview'=>['/admin'=>'Dashboard'],
    'Store management'=>['/admin/products'=>'Products','/admin/categories'=>'Categories','/admin/inventory'=>'Inventory'],
    'Sales management'=>['/admin/orders'=>'Orders','/admin/payments'=>'Payments','/admin/customers'=>'Customers','/admin/reviews'=>'Reviews','/admin/reports'=>'Sales reports'],
    'Website management'=>['/admin/delivery-zones'=>'Delivery zones','/admin/delivery-locations'=>'Delivery locations','/admin/settings'=>'Business settings'],
    'Account'=>['/admin/password'=>'Change password'],
];
?>
<!doctype html>
<html lang="en"><head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::escape($title) ?></title><link rel="stylesheet" href="/assets/css/app.css">
<script src="/assets/js/account.js" defer></script>
<script src="/assets/js/navigation.js" defer></script>
    </head>
    <body class="admin-shell"><a class="skip-link" href="#main">Skip to content</a>
        <header class="site-header admin-header">
            <?php if ($hasSidebar): ?>
                <button type="button" class="secondary admin-menu-toggle" aria-controls="admin-navigation" aria-expanded="true" data-admin-menu hidden><span class="menu-icon" aria-hidden="true"></span><span class="sr-only">Administration menu</span></button>
            <?php endif; ?>
            <a class="brand" href="/admin">Delish <span>Administration</span></a>
            <a class="button secondary admin-storefront-link" href="/">View storefront</a>
        </header>
        <div class="admin-workspace">
            <?php if ($hasSidebar): ?>
                <aside class="admin-sidebar" id="admin-navigation">
                    <nav aria-label="Administration">
                        <?php foreach ($groups as $group=>$links): ?>
                            <p><?= $group ?></p>
                            <?php foreach ($links as $url=>$label): ?>
                                <a href="<?= $url ?>" <?= ($adminPath===$url || ($url!=='/admin' && str_starts_with($adminPath,$url.'/'))) ? 'aria-current="page"' : '' ?>><?= $label ?></a>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </nav>
                    <form action="/actions/admin_logout_action.php" method="post">
                        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                        <button class="secondary">Sign out</button>
                    </form>
                </aside>
            <?php endif; ?>
            <main id="main" tabindex="-1">
                <?php if ($notice=Session::notice()): ?>
                    <p role="status" class="status-notice"><?= View::escape($notice) ?></p>
                <?php endif; ?><?= $content ?></main>
        </div>
    </body>
</html>
