<?php
declare(strict_types=1);

namespace Jane;

use RuntimeException;
use ZipArchive;

/**
 * Facebook Marketplace's bulk upload file (Facebook's own template, up to 50 listings per file), filled in from
 * her sheet: the items marked Sell that aren't on Facebook yet ("Listed?" is N). Only fields the store already
 * shows go in: title, price, a condition, the description with brand and size, and a category from Facebook's list.
 */
final class Export
{
    public const PER_FILE = 50;
    private const TEMPLATE = __DIR__ . '/marketplace-template.xlsx';
    private const CONDITIONS = ['New', 'Used - Like New', 'Used - Good', 'Used - Fair'];

    /**
     * Facebook category for the first pattern that fits her Item column and title (values are from the template's
     * own list, which the upload checks against). No match leaves the category blank; it's optional.
     */
    private const CATEGORIES = [
        '/puzzle/'                         => 'Toys & Games//Puzzles//Jigsaw Puzzles',
        '/\brugs?\b/'                      => 'Home & Kitchen//Home Decor//Rugs & Carpets//Area Rugs',
        '/candle ?holder|candlestick/'     => 'Home & Kitchen//Home Decor//Home Fragrances//Candle Holders',
        '/\bcandles?\b/'                   => 'Home & Kitchen//Home Decor//Home Fragrances//Candles',
        '/knobs?\b|\bpulls\b/'             => 'Tools & Home Improvement//Building Supplies & Hardware//Cabinets & Cabinet Hardware//Cabinet Knobs & Pulls',
        '/mirror/'                         => 'Home & Kitchen//Home Decor//Decorative Accents//Mirrors',
        '/\bvases?\b/'                     => 'Home & Kitchen//Home Decor//Decorative Accents//Vases',
        '/basket/'                         => 'Home & Kitchen//Home Decor//Decorative Accents//Baskets',
        '/curtain|drape/'                  => 'Home & Kitchen//Home Decor//Window Decor & Hardware//Curtains & Drapes',
        '/\bart\b|canvas|painting|print/'  => 'Home & Kitchen//Home Decor//Decorative Accents//Posters & Prints',
        '/bed ?frame/'                     => 'Home & Kitchen//Furniture//Beds & Bed Frames',
        '/frame/'                          => 'Home & Kitchen//Home Decor//Decorative Accents//Frames',
        '/pillow/'                         => 'Home & Kitchen//Bedding//Throw Pillows',
        '/sheet set|\bsheets\b/'           => 'Home & Kitchen//Bedding//Bed Sheets & Pillowcases',
        '/comforter/'                      => 'Home & Kitchen//Bedding//Comforters',
        '/duvet/'                          => 'Home & Kitchen//Bedding//Duvet Covers',
        '/throw|blanket/'                  => 'Home & Kitchen//Bedding//Blankets & Throws',
        '/chandelier|light fixture|pendant/' => 'Home & Kitchen//Lamps & Lighting//Chandeliers',
        '/lamp shade/'                     => 'Home & Kitchen//Lamps & Lighting//Lamp Shades',
        '/\blamps?\b/'                     => 'Home & Kitchen//Lamps & Lighting//Lamps',
        '/microwave/'                      => 'Home & Kitchen//Major Appliances//Microwave Ovens',
        '/mixer|blender/'                  => 'Home & Kitchen//Kitchen & Dining//Small Kitchen Appliances//Mixers & Blenders',
        '/coffee (maker|grinder)|espresso/' => 'Home & Kitchen//Kitchen & Dining//Small Kitchen Appliances//Coffee Makers & Espresso Machines',
        '/dutch oven/'                     => 'Home & Kitchen//Kitchen & Dining//Cookware//Dutch Ovens',
        '/grill pan|skillet|frying pan/'   => 'Home & Kitchen//Kitchen & Dining//Cookware//Skillets & Frying Pans',
        '/goblet|wine|champagne|flute/'    => 'Home & Kitchen//Kitchen & Dining//Drinkware//Wine & Champagne Glasses',
        '/tumbler|old fashioned|\bdof\b|\bdouble\b/' => 'Home & Kitchen//Kitchen & Dining//Drinkware//Tumblers',
        '/\bmugs?\b/'                      => 'Home & Kitchen//Kitchen & Dining//Drinkware//Mugs',
        '/\bcups?\b|teacup|saucer/'        => 'Home & Kitchen//Kitchen & Dining//Drinkware//Coffee & Tea Cups',
        '/pitcher/'                        => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Pitchers',
        '/platter|\btray\b/'               => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Platters & Trays',
        '/serving bowl/'                   => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Serving Bowls',
        '/\bbowls?\b/'                     => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Bowls',
        '/\bplates?\b/'                    => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Plates',
        '/dish set|dinnerware|\bdishes\b/' => 'Home & Kitchen//Kitchen & Dining//Dinnerware//Dinnerware Sets',
        '/radio/'                          => 'Electronics//Home Audio & Video//Radios',
        '/soundbar|speaker/'               => 'Electronics//Home Audio & Video//Speakers & Subwoofers',
        '/\btv\b|television/'              => 'Electronics//Home Audio & Video//TVs',
        '/bookcase|bookshel/'              => 'Home & Kitchen//Furniture//Bookcases',
        '/dining chair|counter stool|bar stool/' => 'Home & Kitchen//Furniture//Dining Room Furniture//Dining Chairs',
        '/office chair/'                   => 'Home & Kitchen//Furniture//Office Furniture//Office Chairs',
        '/ottoman|footstool/'              => 'Home & Kitchen//Furniture//Living Room Furniture//Ottomans & Footstools',
        '/armchair|\bchairs?\b/'           => 'Home & Kitchen//Furniture//Living Room Furniture//Living Room Chairs',
        '/dining table/'                   => 'Home & Kitchen//Furniture//Dining Room Furniture//Dining Tables',
        '/coffee table/'                   => 'Home & Kitchen//Furniture//Living Room Furniture//Coffee Tables',
        '/side table|end table/'           => 'Home & Kitchen//Furniture//Living Room Furniture//End & Side Tables',
        '/console/'                        => 'Home & Kitchen//Furniture//Living Room Furniture//Console Tables',
        '/cabinet|hutch/'                  => 'Home & Kitchen//Furniture//Dining Room Furniture//Cabinets & Hutches',
        '/sofa|loveseat|sectional/'        => 'Home & Kitchen//Furniture//Living Room Furniture//Sofas, Loveseats & Sectionals',
    ];

    /**
     * The items to list, as Facebook rows, plus the ones left out: no price yet, or already on Facebook (the store
     * matched a listing to it) even though the sheet says N, which would otherwise make a duplicate listing.
     * @param list<array<string, mixed>> $items  from Inventory::load()
     * @return array{rows: list<array{title: string, price: int, condition: string, description: string, category: string}>, skipped: list<string>, listed: list<string>}
     */
    public static function plan(array $items): array
    {
        $rows = [];
        $skipped = [];
        $listed = [];
        foreach ($items as $it) {
            if (strtolower(trim((string) ($it['listed'] ?? ''))) !== 'n') {
                continue; // already on Facebook (or not marked either way)
            }
            if ($it['link'] !== '') {
                $listed[] = $it['title'];
                continue;
            }
            if ($it['price'] === null || round((float) $it['price']) < 1) {
                $skipped[] = $it['title'];
                continue;
            }
            $rows[] = [
                'title'       => mb_substr($it['title'], 0, 150),
                'price'       => (int) round((float) $it['price']),
                'condition'   => self::condition($it),
                'description' => mb_substr(self::description($it), 0, 5000),
                'category'    => self::category($it),
            ];
        }
        return ['rows' => $rows, 'skipped' => $skipped, 'listed' => $listed];
    }

    /** The filled-in template for one batch of up to 50 rows, as .xlsx bytes. */
    public static function xlsx(array $rows): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'fb');
        if ($tmp === false || !copy(self::TEMPLATE, $tmp)) {
            throw new RuntimeException('Could not copy the Marketplace template');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('Could not open the Marketplace template');
            }
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            // Rows 1-4 are Facebook's title, instructions and headers; row 5 is their example, replaced by hers.
            $xml = '';
            foreach (array_values($rows) as $i => $row) {
                $r = $i + 5;
                $xml .= '<row r="' . $r . '" spans="1:9">'
                    . self::cell("A$r", $row['title'])
                    . '<c r="B' . $r . '"><v>' . $row['price'] . '</v></c>'
                    . self::cell("C$r", $row['condition'])
                    . self::cell("D$r", $row['description'])
                    . ($row['category'] !== '' ? self::cell("E$r", $row['category']) : '')
                    . '</row>';
            }
            $sheet = preg_replace('~<row r="5".*?</row>~s', str_replace(['\\', '$'], ['\\\\', '\\$'], $xml), $sheet, 1, $n);
            if ($n !== 1) {
                throw new RuntimeException('The Marketplace template has changed shape');
            }
            $sheet = preg_replace('~<dimension ref="[^"]*"/>~', '<dimension ref="A1:I' . max(5, count($rows) + 4) . '"/>', $sheet, 1);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
            $zip->close();
            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private static function cell(string $ref, string $text): string
    {
        // Plain text written in place; characters Excel can't hold (control codes) are dropped.
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
        return '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
            . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    /** Her "Condition" column if she adds one; otherwise "New" when the title says so, else "Used - Like New". */
    private static function condition(array $it): string
    {
        foreach (self::CONDITIONS as $c) {
            if (strcasecmp(trim((string) ($it['condition'] ?? '')), $c) === 0) {
                return $c;
            }
        }
        return preg_match('/\b(nib|nwt|new|sealed|unused)\b/i', $it['title']) ? 'New' : 'Used - Like New';
    }

    private static function description(array $it): string
    {
        $lines = array_filter([
            trim((string) $it['description']),
            $it['brand'] !== '' ? 'Brand: ' . $it['brand'] : '',
            $it['dimensions'] !== '' ? 'Dimensions: ' . $it['dimensions'] : '',
        ], static fn($s) => $s !== '');
        return implode("\n", $lines) ?: $it['title'];
    }

    private static function category(array $it): string
    {
        $text = strtolower($it['category'] . ' ' . $it['title']);
        foreach (self::CATEGORIES as $pattern => $category) {
            if (preg_match($pattern, $text)) {
                return $category;
            }
        }
        return '';
    }
}
