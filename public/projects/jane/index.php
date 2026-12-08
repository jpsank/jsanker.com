<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../src/jane/store.php';

use function Jane\render;
use const Jane\STORE_NAME;
use const Jane\STORE_TAGLINE;
use const Jane\FB_PROFILE;

try {
    $inv = Jane\Inventory::load();
    $view = render($inv);
} catch (Throwable $t) {
    error_log('Jane store: ' . $t->getMessage());
    $view = null;
}

$categories = [];
$qualities = [];
foreach ($view === null ? [] : $inv['items'] as $it) {
    if ($it['category'] !== '') { $categories[$it['category']] = ($categories[$it['category']] ?? 0) + 1; }
    if ($it['quality'] !== '') { $qualities[$it['quality']] = true; }
}
ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

send_security_headers();
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(STORE_NAME) ?></title>
<meta name="description" content="<?= e(STORE_TAGLINE) ?>">
<link rel="stylesheet" href="<?= e(asset('/projects/jane/jane.css')) ?>">
</head>
<body>
<header class="masthead">
  <h1><?= e(STORE_NAME) ?></h1>
  <p class="tagline"><?= e(STORE_TAGLINE) ?></p>
  <p class="how">Every piece is listed on Facebook Marketplace. See photos there, and message to ask a question or arrange pickup.</p>
  <p><a class="fb" href="<?= e(FB_PROFILE) ?>" target="_blank" rel="noopener">All listings on Facebook Marketplace</a></p>
</header>

<?php if ($view === null): ?>
<main><p class="empty">The store is being restocked. Please check back in a few minutes.</p></main>
<?php else: ?>
<form class="controls" role="search">
  <input type="search" id="q" placeholder="Search items, brands…" aria-label="Search" autocomplete="off">
  <select id="category" aria-label="Category">
    <option value="">All categories</option>
    <?php foreach ($categories as $c => $n): ?>
    <option value="<?= e($c) ?>"><?= e($c) ?> (<?= $n ?>)</option>
    <?php endforeach; ?>
  </select>
  <select id="sort" aria-label="Sort">
    <option value="order">Featured</option>
    <option value="price-asc">Price: low to high</option>
    <option value="price-desc">Price: high to low</option>
  </select>
  <?php if ($qualities): ?>
  <fieldset class="qualities"><legend class="sr">Quality</legend>
    <?php foreach (['Luxury', 'Rare/Discontinued', 'Premium'] as $q): if (!isset($qualities[$q])) continue; ?>
    <label><input type="checkbox" name="quality" value="<?= e($q) ?>"> <?= e($q) ?></label>
    <?php endforeach; ?>
  </fieldset>
  <?php endif; ?>
</form>

<main>
  <p class="status" aria-live="polite"><span id="count"><?= $view['count'] ?></span> <span id="noun"><?= $view['count'] === 1 ? 'item' : 'items' ?></span>
    <span id="updated" class="muted" data-updated="<?= $view['updated'] ?>"></span></p>
  <div id="grid" class="grid" data-version="<?= e($view['version']) ?>"><?= $view['html'] ?></div>
  <p id="none" class="empty" hidden>Nothing matches. Try a different search or category.</p>
</main>
<?php endif; ?>

<dialog id="gallery" class="gallery" aria-label="Photos">
  <img id="gallery-img" alt="">
  <p class="gallery-bar">
    <button type="button" id="gallery-prev" aria-label="Previous photo">‹</button>
    <span id="gallery-pos"></span>
    <button type="button" id="gallery-next" aria-label="Next photo">›</button>
    <button type="button" id="gallery-close" aria-label="Close">Close</button>
  </p>
</dialog>

<footer class="foot-note">Inventory updates live as items are listed and sold. · <a href="links.php">Update store links</a></footer>
<script src="<?= e(asset('/projects/jane/jane.js')) ?>"></script>
</body>
</html>
