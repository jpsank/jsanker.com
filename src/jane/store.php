<?php
declare(strict_types=1);

namespace Jane;

require_once __DIR__ . '/../layout.php';
require_once __DIR__ . '/Inventory.php';
require_once __DIR__ . '/Listings.php';
require_once __DIR__ . '/Photos.php';
require_once __DIR__ . '/Export.php';

const STORE_NAME = 'NWA Luxury Resale';
const STORE_TAGLINE = 'Gently used furniture, home decor, clothing, puzzles and more.';
/** Her Marketplace profile lists every active listing with photos (the masthead button). */
const FB_PROFILE = 'https://www.facebook.com/marketplace/profile/1353821996/';

function money(?float $p): string
{
    if ($p === null) {
        return 'Ask for price';
    }
    return '$' . number_format($p, fmod($p, 1.0) === 0.0 ? 0 : 2);
}

/** Everything the page and the refresh endpoint share: the cards, and a fingerprint of what's in them. */
function render(array $inv): array
{
    $html = '';
    foreach ($inv['items'] as $it) {
        $search = strtolower(implode(' ', [$it['title'], $it['brand'], $it['category'], $it['description']]));
        $html .= '<article class="card" data-category="' . e($it['category']) . '" data-quality="' . e($it['quality'])
               . '" data-price="' . e($it['price'] ?? '') . '" data-order="' . e($it['id']) . '" data-search="' . e($search) . '">';
        $photos = $it['photos'] ?? [];
        if ($photos) {
            $html .= '<button type="button" class="photo" data-photos="' . e(implode(' ', $photos)) . '" aria-label="Photos of '
                   . e($it['title']) . '"><img src="photo.php?id=' . e($photos[0]) . '" alt="" loading="lazy" decoding="async">'
                   . (count($photos) > 1 ? '<span class="more">' . count($photos) . ' photos</span>' : '') . '</button>';
        }
        $html .= '<p class="cat">' . e($it['category']);
        if ($it['quality'] !== '') {
            $html .= ' <span class="quality q-' . e(strtolower(preg_replace('/[^a-z]+/i', '-', $it['quality']))) . '">'
                   . e($it['quality']) . '</span>';
        }
        $html .= '</p>';
        $html .= '<h2>' . e($it['title']) . '</h2>';
        if ($it['brand'] !== '' && stripos($it['title'], $it['brand']) === false) {
            $html .= '<p class="brand">' . e($it['brand']) . '</p>';
        }
        if ($it['description'] !== '') {
            $html .= '<p class="desc">' . e($it['description']) . '</p>';
        }
        if ($it['dimensions'] !== '') {
            $html .= '<p class="dims">' . e($it['dimensions']) . '</p>';
        }
        $html .= '<div class="foot"><p class="price">' . e(money($it['price'])) . '</p>';
        // No button without its own listing: the masthead already links to her whole profile.
        if ($it['link'] !== '') {
            $html .= '<a class="fb" href="' . e($it['link']) . '" target="_blank" rel="noopener">View on Facebook</a>';
        }
        $html .= '</div></article>';
    }
    return [
        'html'    => $html,
        'count'   => count($inv['items']),
        'version' => substr(sha1($html), 0, 12),
        'updated' => $inv['fetched_at'],
        'stale'   => $inv['stale'],
    ];
}
