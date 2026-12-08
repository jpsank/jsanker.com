<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../src/jane/store.php';

// One item photo, resized by Google and cached here. Only photos shown on a listed item are served, so this can't
// be used to read anything else in her Drive folder.
$id = (string) ($_GET['id'] ?? '');
$size = (int) ($_GET['s'] ?? 480) > 480 ? 1200 : 480;

$known = false;
if (preg_match('/^[A-Za-z0-9_-]{10,80}$/', $id)) {
    foreach (Jane\Inventory::load()['items'] as $it) {
        if (in_array($id, $it['photos'] ?? [], true)) {
            $known = true;
            break;
        }
    }
}
if (!$known) {
    http_response_code(404);
    exit;
}
$img = Jane\Photos::image($id, $size);
if ($img === null) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $img[1]);
header('Cache-Control: public, max-age=2592000'); // a photo's ID always means the same photo
header('X-Content-Type-Options: nosniff');
echo $img[0];
