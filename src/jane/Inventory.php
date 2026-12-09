<?php
declare(strict_types=1);

namespace Jane;

use RuntimeException;

/**
 * Jane's inventory, read from her Google Sheet with a read-only service account.
 *
 * Configuration (environment, never in the repository):
 *   GOOGLE_SA_JSON_B64  base64 of the service account's JSON key; the sheet is shared with it as Viewer
 *   JANE_SHEET_ID       the spreadsheet's ID (the long part of its URL)
 *
 * Only whitelisted columns ever leave this class. What she paid, mark-downs, sale prices and notes stay in
 * the sheet: items() builds each public item field by field instead of passing rows through.
 *
 * The sheet is fetched at most once a minute and cached in the data volume. If Google can't be reached,
 * the last good copy is served, so the store stays up.
 */
final class Inventory
{
    private const TAB = 'Data';
    private const TTL = 60;
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly https://www.googleapis.com/auth/drive.readonly';

    /** @return array{items: list<array<string, mixed>>, fetched_at: int, stale: bool} */
    public static function load(): array
    {
        $file = data_dir('jane') . '/inventory.json';
        $cached = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($cached) && time() - (int) $cached['fetched_at'] < self::TTL) {
            return $cached + ['stale' => false];
        }

        // One request refreshes; anyone arriving meanwhile gets the previous copy.
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_array($cached)) {
                return $cached + ['stale' => false];
            }
            if ($lock !== false) {
                flock($lock, LOCK_EX);
            }
        }
        try {
            $fresh = ['items' => self::items(self::fetchRows()), 'fetched_at' => time()];
            file_put_contents($file . '.tmp', json_encode($fresh, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            rename($file . '.tmp', $file);
            return $fresh + ['stale' => false];
        } catch (\Throwable $t) {
            error_log('Jane inventory: ' . $t->getMessage());
            if (is_array($cached)) {
                return $cached + ['stale' => true];
            }
            throw $t;
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Turns sheet rows into public items: marked Sell, not sold, and only the columns a buyer should see.
     *
     * @param list<list<string>> $rows
     * @return list<array<string, mixed>>
     */
    public static function items(array $rows): array
    {
        // The header row is the first one with both "Item" and "Keep/Sell" (rows above it are titles).
        $head = null;
        foreach ($rows as $r => $row) {
            $names = array_map(static fn($c) => strtolower(trim((string) $c)), $row);
            if (in_array('item', $names, true) && in_array('keep/sell', $names, true)) {
                $head = $r;
                break;
            }
        }
        if ($head === null) {
            throw new RuntimeException('No header row with "Item" and "Keep/Sell" in the ' . self::TAB . ' tab');
        }
        $col = [];
        foreach ($rows[$head] as $i => $name) {
            $key = strtolower(trim((string) $name));
            if ($key !== '' && !isset($col[$key])) {
                $col[$key] = $i;
            }
        }
        // A column for the Marketplace listing, if she adds one: "Link", "URL", "Facebook", "Marketplace"...
        $linkCol = null;
        foreach ($col as $key => $i) {
            if (preg_match('/link|url|facebook|marketplace/', $key)) {
                $linkCol = $i;
                break;
            }
        }
        $get = static function (array $row, ?string $key) use ($col): string {
            $i = $key === null ? null : ($col[$key] ?? null);
            return $i === null ? '' : trim((string) ($row[$i] ?? ''));
        };

        $items = [];
        foreach (array_slice($rows, $head + 1, null, true) as $r => $row) {
            $title = $get($row, 'item description');
            if ($title === '') {
                continue;
            }
            // For sale means "Sell" in Keep/Sell (anything else, like Jane, Dan, New or Sold, is not), with no sale recorded.
            if (strtolower($get($row, 'keep/sell')) !== 'sell' || $get($row, 'sold') !== '') {
                continue;
            }
            $price = (float) preg_replace('/[^0-9.]/', '', $get($row, 'price'));
            $link = $linkCol === null ? '' : trim((string) ($row[$linkCol] ?? ''));
            $items[] = [
                'id'          => $r + 1, // the sheet's row number
                'category'    => $get($row, 'item'),
                'title'       => $title,
                'brand'       => $get($row, 'brand'),
                'quality'     => $get($row, 'quality'),
                'dimensions'  => $get($row, 'dimensions'),
                'description' => $get($row, 'description'),
                'price'       => $price > 0 ? $price : null,
                'link'        => preg_match('~^https://(www\.|m\.|web\.)?facebook\.com/~i', $link) ? $link : '',
                'listed'      => $get($row, 'listed?'),   // Y/N: for the Marketplace upload file (Export)
                'condition'   => $get($row, 'condition'), // optional column for that file
            ];
        }
        return Photos::attach(Listings::attach($items));
    }

    /** @return list<list<string>> */
    private static function fetchRows(): array
    {
        $id = getenv('JANE_SHEET_ID') ?: '';
        if (!preg_match('/^[A-Za-z0-9_-]{20,}$/', $id)) {
            throw new RuntimeException('JANE_SHEET_ID is not set');
        }
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $id . '/values/' . rawurlencode(self::TAB)
             . '?valueRenderOption=FORMATTED_VALUE';
        $res = self::http($url, ['Authorization: Bearer ' . self::token()]);
        return $res['values'] ?? [];
    }

    /** A short-lived access token, signed with the service account's key and cached until it nearly expires. */
    public static function token(): string
    {
        $file = data_dir('jane') . '/token-v2.json'; // v2: the scope gained Drive, so older tokens can't be reused
        $t = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($t) && ($t['expires'] ?? 0) > time() + 60) {
            return (string) $t['token'];
        }
        $key = json_decode((string) base64_decode(getenv('GOOGLE_SA_JSON_B64') ?: '', true), true);
        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('GOOGLE_SA_JSON_B64 is not set to a service account key');
        }
        $b64 = static fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
            'iss' => $key['client_email'], 'scope' => self::SCOPE,
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
        ]));
        if (!openssl_sign($unsigned, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the token request');
        }
        $res = self::http('https://oauth2.googleapis.com/token', [], http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $unsigned . '.' . $b64($sig),
        ]));
        if (empty($res['access_token'])) {
            throw new RuntimeException('Google returned no access token');
        }
        file_put_contents($file, json_encode(['token' => $res['access_token'], 'expires' => $now + (int) ($res['expires_in'] ?? 3600)]));
        chmod($file, 0600);
        return (string) $res['access_token'];
    }

    /** @return array<string, mixed> */
    public static function http(string $url, array $headers, ?string $post = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($body === false || $code !== 200) {
            throw new RuntimeException('Google request failed (' . $code . '): ' . substr((string) $body, 0, 200));
        }
        return json_decode((string) $body, true) ?: [];
    }
}
