<?php
declare(strict_types=1);

namespace Jane;

/**
 * Item photos from Jane's photo folder, which her laptop syncs to Google Drive and shares with the service account.
 *
 * She files photos as she likes (Category / Brand / short name, e.g. "Waterford Crystal/Goblets"). A folder of
 * photos belongs to a sheet item when every word of the folder's own name, and at least one word of a folder above
 * it (usually the brand), are in the item's description: "Rachel Ashwell/Blue Chairs" goes with "Rachel Ashwell
 * Couture Duchess Chair Pavillion Blue Velvet". Category words like Household or Clothing don't count. When several
 * folders fit, the one naming more of the item wins.
 *
 * Only images that belong to a listed item are ever served (see photo.php); receipts and other files in the folder
 * are never exposed. The folder index is refreshed every few minutes.
 */
final class Photos
{
    private const TTL = 300;
    private const MAX_PER_ITEM = 12;
    private const CATEGORY_WORDS = ['household', 'dishe', 'dish', 'clothing', 'clothe', 'jane', 'boy', 'misc', 'to',
        'file', 'other', 'kitchen', 'accessorie', 'accessory', 'men', 'women', 'size', 'jewelry'];
    /** Colors and sizes describe a folder but can't identify an item on their own ("Black Size Medium"). */
    private const DESCRIBING_WORDS = ['black', 'white', 'grey', 'gray', 'blue', 'navy', 'red', 'green', 'pink', 'yellow',
        'orange', 'purple', 'brown', 'tan', 'beige', 'ivory', 'cream', 'gold', 'silver', 'brass', 'clear', 'natural',
        'light', 'dark', 'multi', 'small', 'medium', 'large', 'xl', 'xs', 'xxl', 'petite', 'tall', 'long', 'short',
        'one', 'two', 'piece'];

    /** @param list<array<string, mixed>> $items */
    public static function attach(array $items): array
    {
        try {
            $folders = self::index();
        } catch (\Throwable $t) {
            error_log('Jane photos: ' . $t->getMessage());
            $folders = [];
        }
        foreach ($items as &$it) {
            $it['photos'] = [];
            $words = Listings::words($it['title'] . ' ' . $it['brand']);
            $brand = Listings::words($it['brand']);
            $best = null;
            foreach ($folders as $f) {
                $leaf = array_diff($f['leaf'], self::CATEGORY_WORDS);
                // Words of the folders above, other than ones the folder's own name already says.
                $above = array_diff($f['above'], self::CATEGORY_WORDS, $leaf);
                // The folder's own name must say what the item is (not just "Le Creuset" or "Black Size Medium"),
                // and all of it must be in the description.
                if (!array_diff($leaf, self::DESCRIBING_WORDS, $brand) || array_diff($leaf, $words)) {
                    continue;
                }
                $hits = count($leaf) + count(array_intersect($above, $words));
                if ($hits < 2 || ($above && !array_intersect($above, $words))) {
                    continue;
                }
                $key = [$hits, count($f['photos'])];
                if ($best === null || $key > $best[0]) {
                    $best = [$key, $f['photos']];
                }
            }
            if ($best !== null) {
                $it['photos'] = array_slice($best[1], 0, self::MAX_PER_ITEM);
            }
        }
        return $items;
    }

    /**
     * Folders that directly hold photos, with their own name's words and the words of the folders above them.
     * @return list<array{leaf: list<string>, above: list<string>, photos: list<string>}>
     */
    private static function index(): array
    {
        $root = getenv('JANE_PHOTOS_FOLDER_ID') ?: '';
        if (!preg_match('/^[A-Za-z0-9_-]{10,}$/', $root)) {
            return [];
        }
        $file = data_dir('jane') . '/photos-index.json';
        $cached = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($cached) && time() - (int) $cached['fetched_at'] < self::TTL) {
            return $cached['folders'];
        }
        try {
            $files = self::listAll();
        } catch (\Throwable $t) {
            if (is_array($cached)) {
                error_log('Jane photos (using last index): ' . $t->getMessage());
                return $cached['folders'];
            }
            throw $t;
        }

        $byId = [];
        foreach ($files as $f) {
            $byId[$f['id']] = $f;
        }
        $pathOf = static function (string $id) use ($byId, $root): ?array {
            $names = [];
            for ($depth = 0; $id !== $root; $depth++) {
                if ($depth > 20 || !isset($byId[$id])) {
                    return null; // not inside her photo folder
                }
                array_unshift($names, $byId[$id]['name']);
                $id = $byId[$id]['parents'][0] ?? '';
            }
            return $names;
        };
        $photos = [];
        foreach ($files as $f) {
            if (str_starts_with($f['mimeType'], 'image/') && isset($f['parents'][0])) {
                $photos[$f['parents'][0]][$f['name'] . "\0" . $f['id']] = $f['id'];
            }
        }
        $folders = [];
        foreach ($photos as $folderId => $list) {
            $path = $pathOf((string) $folderId);
            if (!$path) {
                continue;
            }
            ksort($list, SORT_NATURAL | SORT_FLAG_CASE); // IMG_6626 before IMG_6627
            $leaf = array_pop($path);
            $folders[] = [
                'leaf'   => Listings::words($leaf),
                'above'  => Listings::words(implode(' ', $path)),
                'photos' => array_values($list),
            ];
        }
        file_put_contents($file . '.tmp', json_encode(['fetched_at' => time(), 'folders' => $folders]));
        rename($file . '.tmp', $file);
        return $folders;
    }

    /** @return list<array{id: string, name: string, mimeType: string, parents?: list<string>}> */
    private static function listAll(): array
    {
        $files = [];
        $page = '';
        do {
            $url = 'https://www.googleapis.com/drive/v3/files?' . http_build_query([
                'q'         => 'trashed = false',
                'fields'    => 'nextPageToken,files(id,name,mimeType,parents)',
                'pageSize'  => 1000,
                'pageToken' => $page,
            ]);
            $res = Inventory::http($url, ['Authorization: Bearer ' . Inventory::token()]);
            array_push($files, ...($res['files'] ?? []));
            $page = (string) ($res['nextPageToken'] ?? '');
        } while ($page !== '');
        return $files;
    }

    /** WebP quality: about a third the size of Google's JPEGs with no difference you can see at these sizes. */
    private const QUALITY = [480 => 70, 1200 => 65];

    /**
     * A resized, recompressed copy of one photo, cached on disk. Returns [bytes, content type], or null if it isn't
     * a photo.
     * @return array{0: string, 1: string}|null
     */
    public static function image(string $id, int $size): ?array
    {
        $file = data_dir('jane/photos') . '/' . $id . '-' . $size . '.webp';
        if (is_file($file)) {
            return [(string) file_get_contents($file), 'image/webp'];
        }
        $auth = ['Authorization: Bearer ' . Inventory::token()];
        $meta = Inventory::http('https://www.googleapis.com/drive/v3/files/' . rawurlencode($id)
            . '?fields=mimeType,thumbnailLink', $auth);
        if (!str_starts_with((string) ($meta['mimeType'] ?? ''), 'image/') || empty($meta['thumbnailLink'])) {
            return null;
        }
        // Drive's thumbnails are already turned upright and can be asked for at any size ("=s220" -> "=s1200").
        $url = preg_replace('/=s\d+$/', '', (string) $meta['thumbnailLink']) . '=s' . $size;
        foreach ([[], $auth] as $headers) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => Inventory::timeLeftMs(),
                CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => $headers]);
            $bytes = curl_exec($ch);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            if ($bytes === false || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200 || !str_starts_with($type, 'image/')) {
                continue;
            }
            $img = @imagecreatefromstring($bytes);
            if ($img === false) {
                return [$bytes, $type]; // not something GD reads: pass it through rather than fail
            }
            ob_start();
            imagewebp($img, null, self::QUALITY[$size] ?? 75);
            $webp = (string) ob_get_clean();
            file_put_contents($file, $webp);
            return [$webp, 'image/webp'];
        }
        throw new \RuntimeException('Could not fetch photo ' . $id);
    }
}
