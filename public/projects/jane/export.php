<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../src/jane/store.php';

/*
 * Downloads Facebook Marketplace's bulk upload file, filled in with the items in her sheet that are marked Sell
 * but not yet listed (Listed? = N). Facebook takes up to 50 listings per file, so ?part=2, 3... has the rest.
 * The page that offers it is links.php.
 */
$plan = Jane\Export::plan(Jane\Inventory::load(wait: true)['items']);
$parts = max(1, (int) ceil(count($plan['rows']) / Jane\Export::PER_FILE));
$part = int_param($_GET['part'] ?? 1, $parts) ?? 1;
if (!$plan['rows']) {
    abort(404, 'Nothing to list: no items in the sheet are marked Sell with Listed? = N and a price.');
}
$rows = array_slice($plan['rows'], ($part - 1) * Jane\Export::PER_FILE, Jane\Export::PER_FILE);
$xlsx = Jane\Export::xlsx($rows);

send_security_headers();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Marketplace upload ' . date('Y-m-d')
    . ($parts > 1 ? " part $part of $parts" : '') . '.xlsx"');
header('Content-Length: ' . strlen($xlsx));
header('Cache-Control: no-store');
echo $xlsx;
