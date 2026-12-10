<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../src/jane/store.php';

use const Jane\STORE_NAME;

/*
 * Updating the store's Marketplace links. The "Update store links" bookmark collects her listings on Facebook
 * and opens this page with them; she saves them here with the password (JANE_ADMIN_PASSWORD in .env).
 * Saving replaces the previous set, so renewed listings never leave dead links behind.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    send_security_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $reply = static function (int $status, array $body): never {
        http_response_code($status);
        echo json_encode($body);
        exit;
    };
    if (!rate_limit('jane-links', 20, 3600)) {
        $reply(429, ['error' => 'Too many tries. Please wait an hour and try again.']);
    }
    $in = json_decode((string) file_get_contents('php://input', length: 2_000_000), true);
    $expected = (string) getenv('JANE_ADMIN_PASSWORD');
    if ($expected === '' || !is_array($in) || !hash_equals($expected, (string) ($in['password'] ?? ''))) {
        $reply(403, ['error' => 'That password isn’t right.']);
    }
    $listings = is_array($in['listings'] ?? null) ? $in['listings'] : [];
    if (count($listings) < 1) {
        $reply(400, ['error' => 'No listings came through from Facebook.']);
    }
    $saved = Jane\Listings::save($listings);
    $items = Jane\Inventory::load()['items'];
    $linked = count(array_filter($items, static fn($it) => str_contains($it['link'], '/marketplace/item/')));
    $reply(200, ['saved' => $saved, 'linked' => $linked, 'items' => count($items)]);
}

$origin = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'jsanker.com');
$code = str_replace('__ORIGIN__', $origin, (string) file_get_contents(__DIR__ . '/bookmarklet.js'));
$bookmarklet = 'javascript:' . rawurlencode($code);
$receiving = isset($_GET['receive']);
$plan = Jane\Export::plan(Jane\Inventory::load(wait: true)['items']);
$parts = (int) ceil(count($plan['rows']) / Jane\Export::PER_FILE);

send_security_headers();
// The bookmark opens this page from Facebook and sends it the listings through that link between the tabs.
// The site-wide same-origin-allow-popups would cut it, so this one page allows it.
header('Cross-Origin-Opener-Policy: unsafe-none');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Store tools — <?= e(STORE_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('/projects/jane/jane.css')) ?>">
</head>
<body class="links-page">
<main class="links">
  <h1>Update store links</h1>

  <section id="receive" <?= $receiving ? '' : 'hidden' ?>>
    <p id="status" class="status-line" aria-live="polite">Waiting for your listings from Facebook… keep the Facebook tab open.</p>
    <form id="save" hidden>
      <label for="password">Password</label>
      <input type="password" id="password" name="password" autocomplete="current-password" required>
      <button type="submit" class="fb">Save to the store</button>
    </form>
    <p id="result" aria-live="polite"></p>
  </section>

  <section>
    <h2>How it works</h2>
    <ol>
      <li><strong>Once:</strong> drag this button to your browser’s bookmarks bar:
        <a class="fb bookmarklet" href="<?= e($bookmarklet) ?>">Update store links</a>
        <span class="muted">(If you don’t see the bookmarks bar: Safari ⌘⇧B, Chrome ⌘⇧B.)</span></li>
      <li>Open your <a href="https://www.facebook.com/marketplace/profile/1353821996/" target="_blank" rel="noopener">Marketplace profile</a> on Facebook and click the bookmark.</li>
      <li>A tab opens here. Go back to Facebook and scroll slowly down to the bottom of your listings; this tab counts them as they appear. Then come back, type the password and click <em>Save</em>.</li>
    </ol>
    <p class="muted">Run it after listing or renewing things. Each save replaces the store’s links with your current listings.</p>
  </section>

  <section id="upload-file">
    <h2>List new items on Facebook</h2>
    <?php if ($plan['rows']): ?>
      <p><?= count($plan['rows']) ?> item<?= count($plan['rows']) === 1 ? '' : 's' ?> in your sheet <?= count($plan['rows']) === 1 ? 'is' : 'are' ?> marked Sell with <em>Listed?</em> = N.
        This makes Facebook’s bulk upload file from them, filled in from your sheet.</p>
      <p>
        <?php for ($i = 1; $i <= $parts; $i++): ?>
          <a class="fb" href="export.php?part=<?= $i ?>" download>Download upload file<?= $parts > 1 ? " $i of $parts" : '' ?></a>
        <?php endfor; ?>
      </p>
      <ol>
        <li>Open the file and check it. Condition is “New” when the title says New, NIB or NWT, otherwise “Used - Like New”; change any that aren’t right (or add a <em>Condition</em> column to your sheet). Categories are a best guess and can be changed or left blank.</li>
        <li>On Facebook Marketplace, choose to create multiple listings at once (the same place you got the template), and upload the file<?= $parts > 1 ? 's one at a time (Facebook takes 50 per file)' : '' ?>.</li>
        <li>Add photos to each listing on Facebook, then set <em>Listed?</em> to Y in your sheet and run the bookmark above so the store links to them.</li>
      </ol>
    <?php else: ?>
      <p>Nothing to list right now: no items in your sheet are marked Sell with <em>Listed?</em> = N and a price.</p>
    <?php endif; ?>
    <?php if ($plan['listed']): ?>
      <p class="muted">Left out because they’re already on Facebook (the store found their listing), though your sheet says N — you may want to set them to Y: <?= e(implode('; ', $plan['listed'])) ?>.</p>
    <?php endif; ?>
    <?php if ($plan['skipped']): ?>
      <p class="muted">Left out until they have a price: <?= e(implode('; ', $plan['skipped'])) ?>.</p>
    <?php endif; ?>
    <p><a href="./">← Back to the store</a></p>
  </section>
</main>
<script src="<?= e(asset('/projects/jane/links.js')) ?>"></script>
</body>
</html>
