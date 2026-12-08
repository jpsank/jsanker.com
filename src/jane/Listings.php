<?php
declare(strict_types=1);

namespace Jane;

/**
 * Links sheet items to their Marketplace listings by title, so Jane doesn't have to paste links into the sheet.
 *
 * The listings come from data/jane/listings.json (made by scripts/jane-listings.py from a saved copy of her
 * profile). Titles are compared as sets of words, ignoring filler like "NIB", "Pair" or "- LuxuryFurnitureResale".
 * A match must be close, and sizes and model numbers must not disagree (a 12" bowl is not the 15" one), because a
 * card that opens the wrong listing is worse than one that opens her profile.
 */
final class Listings
{
    private const MIN_SCORE = 0.7;
    /** A word in this many titles or fewer is a name ("Beecroft", "Araglin"), not a description. */
    private const RARE = 2;
    private const FILLER = ['pair', 'new', 'nib', 'nwt', 'luxuryfurnitureresale', 'christmas', 'is', 'coming', 'the',
        'and', 'with', 'w', 'of', 'a', 'rare', 'discontinued', 'for', 'in', 'by', 'set', 'brand', 'unused', 'condition',
        'sealed', 'tag', 'tags', 'box', 'excellent', 'like', 'various', 'sold', 'separately', 'off', 'retail'];

    /** @param list<array<string, mixed>> $items  items without a link of their own get the best listing's link */
    public static function attach(array $items): array
    {
        $listings = self::load();
        if (!$listings) {
            return $items;
        }
        // Rare words (model names like "Beecroft" or "Wallace") decide a match; common ones ("chair", "white") barely do.
        $df = [];
        // Each distinct title counts once, so her duplicate rows (4 identical goblets) don't make a name look common.
        $titles = array_unique(array_merge(array_column($listings, 'title'), array_column($items, 'title')));
        $docs = array_map(static fn($t) => self::words($t), $titles);
        foreach ($docs as $doc) {
            foreach ($doc as $w) {
                $df[$w] = ($df[$w] ?? 0) + 1;
            }
        }
        $weight = static fn(string $w): float => log(1 + count($docs) / ($df[$w] ?? 1));
        $rare = static fn(string $w): bool => ($df[$w] ?? 0) <= self::RARE && !ctype_digit($w);

        $used = [];
        foreach ($items as &$it) {
            if ($it['link'] !== '') {
                continue;
            }
            $words = self::words($it['title']);
            $best = null;
            foreach ($listings as $l) {
                $s = self::score($words, $l['words'], $weight, $rare);
                // On a tie (two identical rugs listed twice), prefer a listing no other card has taken yet.
                if ($s >= self::MIN_SCORE && ($best === null || $s > $best[0]
                        || ($s === $best[0] && ($used[$l['id']] ?? 0) < ($used[$best[1]] ?? 0)))) {
                    $best = [$s, $l['id']];
                }
            }
            if ($best !== null) {
                $it['link'] = 'https://www.facebook.com/marketplace/item/' . $best[1] . '/';
                $used[$best[1]] = ($used[$best[1]] ?? 0) + 1;
            }
        }
        return $items;
    }

    /**
     * The current listings: the last set saved with the "Update store links" bookmark (kept in the data volume),
     * or the copy in the repository until the first save.
     * @return list<array{id: string, title: string, words: list<string>}>
     */
    private static function load(): array
    {
        static $cache = null;
        if ($cache === null) {
            $file = data_dir('jane') . '/listings.json';
            if (!is_file($file)) {
                $file = APP_ROOT . '/data/jane/listings.json';
            }
            $raw = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
            $cache = [];
            foreach (self::clean(is_array($raw) ? $raw : []) as $l) {
                $cache[] = $l + ['words' => self::words($l['title'])];
            }
        }
        return $cache;
    }

    /**
     * Replaces the listings with a fresh set (from the bookmark). Returns how many were kept.
     * @param list<mixed> $listings  [{id, title}, ...]
     */
    public static function save(array $listings): int
    {
        $clean = self::clean($listings);
        $file = data_dir('jane') . '/listings.json';
        file_put_contents($file . '.tmp', json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($file . '.tmp', $file);
        @unlink(data_dir('jane') . '/inventory.json'); // so the store picks them up on the next request
        return count($clean);
    }

    /** @return list<array{id: string, title: string}> valid listings only: numeric IDs, short plain titles */
    private static function clean(array $raw): array
    {
        $out = [];
        foreach (array_slice($raw, 0, 2000) as $l) {
            $id = is_array($l) ? (string) ($l['id'] ?? '') : '';
            $title = is_array($l) && is_string($l['title'] ?? null) ? trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $l['title'])) : '';
            if (preg_match('/^\d{6,20}$/', $id) && $title !== '' && mb_strlen($title) <= 300) {
                $out[$id] = ['id' => $id, 'title' => $title];
            }
        }
        return array_values($out);
    }

    /** Her shorthand, spelled out: folder names say "PB" and "Anthro" where the sheet says the full brand. */
    private const SHORTHAND = ['pb' => ['pottery', 'barn'], 'anthro' => ['anthropologie'], 'ws' => ['william', 'sonoma'],
        'qt' => ['quart']];

    /**
     * A title as a set of words: lower case, singular, shorthand spelled out, filler dropped.
     * @return list<string>
     */
    public static function words(string $title): array
    {
        // Asides in parentheses ("($698 x 4 = $2,792)") are her notes, not part of the name.
        $t = str_replace('restoration hardware', 'rh', strtolower(preg_replace('/\([^)]*\)/', ' ', $title)));
        $t = preg_replace('/\d+\s*%/', ' ', $t); // "50% off retail" is a discount, not a size
        $t = preg_replace('/(\d)([a-z])/', '$1 $2', $t); // "5.5qt" -> "5.5 qt"
        preg_match_all('/[a-z0-9]+/', $t, $m);
        $out = [];
        foreach ($m[0] as $w) {
            if (in_array($w, self::FILLER, true)) {
                continue; // before trimming an s, which would turn "various" into "variou"
            }
            if (strlen($w) > 3 && str_ends_with($w, 's') && !ctype_digit($w)) {
                $w = substr($w, 0, -1); // chairs -> chair
            }
            foreach (self::SHORTHAND[$w] ?? [$w] as $x) {
                if (!in_array($x, self::FILLER, true)) {
                    $out[$x] = true;
                }
            }
        }
        return array_map('strval', array_keys($out)); // PHP turns keys like "12" into ints
    }

    /**
     * 0..1: how much the two titles share, each word counted by its weight (rarer words count more);
     * 0 when each names a number, or a rare word, that the other lacks.
     */
    public static function score(array $a, array $b, callable $weight, callable $rare): float
    {
        if (!$a || !$b) {
            return 0.0;
        }
        // A typo ("Lamo" for "Lamp"): one letter off, same start, and the other title lacks the word itself.
        $onlyB = array_diff($b, $a);
        foreach (array_diff($a, $b) as $k => $w) {
            foreach ($onlyB as $v) {
                if (strlen($w) >= 4 && strlen($v) >= 4 && !ctype_digit($w) && substr($w, 0, 2) === substr($v, 0, 2)
                        && levenshtein($w, $v) === 1) {
                    $a[$k] = $v;
                    break;
                }
            }
        }
        $a = array_values(array_unique($a));
        // Each side naming something the other doesn't ("Beecroft" vs "Wallace") means different items.
        if (array_filter(array_diff($a, $b), $rare) && array_filter(array_diff($b, $a), $rare)) {
            return 0.0;
        }
        $na = array_filter($a, 'ctype_digit');
        $nb = array_filter($b, 'ctype_digit');
        if (array_diff($na, $nb) && array_diff($nb, $na)) {
            return 0.0;
        }
        $sum = static fn(array $ws): float => array_sum(array_map($weight, $ws));
        $shared = count(array_intersect($a, $b));
        $dice = 2 * $sum(array_intersect($a, $b)) / ($sum($a) + $sum($b));
        // A short title wholly inside a longer one ("Villa Park Side Table") counts as a match too.
        $short = min(count($a), count($b));
        $inside = $short >= 3 && $shared === $short ? 0.9 : 0.0;
        return max($dice, $inside);
    }
}
