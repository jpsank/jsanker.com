<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * "/path/file.css" -> "/path/file.css?v=<mtime>" for files in public/, so browsers (and the 1-hour static
 * cache) pick up a changed file immediately instead of running stale JS against new HTML.
 */
function asset(string $path): string
{
    $file = __DIR__ . '/../public' . parse_url($path, PHP_URL_PATH);
    $mtime = @filemtime($file);
    return $mtime ? $path . (str_contains($path, '?') ? '&' : '?') . 'v=' . $mtime : $path;
}

/** A small inline icon in the text's color (shapes from Bootstrap Icons, MIT). Decorative: label the link. */
function icon(string $name): string
{
    static $paths = [
        'mail'     => 'M.05 3.555A2 2 0 0 1 2 2h12a2 2 0 0 1 1.95 1.555L8 8.414zM0 4.697v7.104l5.803-3.558zM6.761 8.83l-6.57 4.027A2 2 0 0 0 2 14h12a2 2 0 0 0 1.808-1.144l-6.57-4.027L8 9.586zm3.436-.586L16 11.801V4.697z',
        'github'   => 'M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8',
        'linkedin' => 'M0 1.146C0 .513.526 0 1.175 0h13.65C15.474 0 16 .513 16 1.146v13.708c0 .633-.526 1.146-1.175 1.146H1.175C.526 16 0 15.487 0 14.854zm4.943 12.248V6.169H2.542v7.225zm-1.2-8.212c.837 0 1.358-.554 1.358-1.248-.015-.709-.52-1.248-1.342-1.248S2.4 3.226 2.4 3.934c0 .694.521 1.248 1.327 1.248zm4.908 8.212V9.359c0-.216.016-.432.08-.586.173-.431.568-.878 1.232-.878.869 0 1.216.662 1.216 1.634v3.865h2.401V9.25c0-2.22-1.184-3.252-2.764-3.252-1.274 0-1.845.7-2.165 1.193v.025h-.016l.016-.025V6.169h-2.4c.03.678 0 7.225 0 7.225z',
        'external' => 'M8.636 3.5a.5.5 0 0 0-.5-.5H1.5A1.5 1.5 0 0 0 0 4.5v10A1.5 1.5 0 0 0 1.5 16h10a1.5 1.5 0 0 0 1.5-1.5V7.864a.5.5 0 0 0-1 0V14.5a.5.5 0 0 1-.5.5h-10a.5.5 0 0 1-.5-.5v-10a.5.5 0 0 1 .5-.5h6.636a.5.5 0 0 0 .5-.5M16 .5a.5.5 0 0 0-.5-.5h-5a.5.5 0 0 0 0 1h3.793L6.146 9.146a.5.5 0 1 0 .708.708L15 1.707V5.5a.5.5 0 0 0 1 0z',
    ];
    return '<svg class="icon" viewBox="0 0 16 16" aria-hidden="true"><path d="' . $paths[$name] . '"/></svg>';
}

/**
 * Site chrome. Every page is   page_start([...]);  ...content...  page_end();
 *
 * Options:
 *   title        page title (site name is appended)
 *   description  <meta description>
 *   crumbs       [[label, url], ...] shown under the header, e.g. projects / ChemCalc
 *   styles       extra stylesheet paths
 *   scripts      extra scripts: 'path.js' or ['src' => 'path.js', 'module' => true]
 *   preload      module URLs the page's scripts will import, fetched right away instead of one step at a time
 *   preconnect   other origins the page will fetch data from, connected to early
 *   home         true = the home page: the header shows only the nav (the page's own h1 carries the name)
 *   bare         true = no header/footer (full-screen toys like WireWorld)
 *   legacy       true = original puffyboa.xyz look: loads /assets/legacy/shared.css and prints the
 *                original breadcrumb bar from `crumbs` (jsanker.com / Projects / Project / Page); no new site chrome.
 *                The page prints its own original markup and passes its original CSS via `styles`.
 *                Add `nobar => true` to omit the breadcrumb bar (standalone originals).
 */
function page_start(array $o = []): void
{
    $legacy = !empty($o['legacy']);
    $title = isset($o['title'])
        ? $o['title'] . ($legacy ? ' - jsanker.com' : ' — Julian Sanker')
        : 'Julian Sanker';
    $desc  = $o['description'] ?? 'Julian Sanker — software, AI, and computational biology.';
    $GLOBALS['__page_scripts'] = $o['scripts'] ?? [];
    // legacy pages render their own original markup: no new site header/footer
    $GLOBALS['__page_bare'] = !empty($o['bare']) || $legacy;

    send_security_headers();
    header('Content-Type: text/html; charset=utf-8');

    echo "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n";
    echo "<meta charset=\"utf-8\">\n";
    echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
    echo '<title>' . e($title) . "</title>\n";
    echo '<meta name="description" content="' . e($desc) . "\">\n";
    if ($legacy) {
        // The original puffyboa.xyz look: its shared.css + the project's own stylesheet.
        echo "<link rel=\"shortcut icon\" href=\"/assets/legacy/favicon.png\">\n";
        echo "<link rel=\"stylesheet\" type=\"text/css\" href=\"" . e(asset('/assets/legacy/shared.css')) . "\">\n";
    } else {
        echo "<link rel=\"icon\" href=\"/favicon.ico\">\n";
        echo "<link rel=\"stylesheet\" href=\"" . e(asset('/assets/site.css')) . "\">\n";
    }
    foreach ($o['styles'] ?? [] as $css) {
        echo '<link rel="stylesheet" type="text/css" href="' . e(asset($css)) . "\">\n";
    }
    foreach ($o['preconnect'] ?? [] as $origin) {
        echo '<link rel="preconnect" href="' . e($origin) . "\" crossorigin>\n";
    }
    foreach ($o['preload'] ?? [] as $module) {
        echo '<link rel="modulepreload" href="' . e($module) . "\">\n";   // not asset(): must match the import exactly
    }
    echo '</head><body' . (!empty($o['bare']) && !$legacy ? ' class="bare"' : '') . ">\n";

    if ($legacy && empty($o['nobar'])) {
        // The original "puffyboa.xyz / Project / Page" breadcrumb bar, now pointing home to jsanker.com.
        // (Standalone originals such as HHA Grades and uMusic pass 'nobar' => true to leave it out.)
        echo '<div class="back-to-home"><a href="/">jsanker.com</a><a href="/projects/">Projects</a>';
        foreach ($o['crumbs'] ?? [] as [$label, $url]) {
            echo '<a href="' . e((string) $url) . '">' . e($label) . '</a>';
        }
        echo "</div>\n";
    }

    if ($GLOBALS['__page_bare']) {
        return;
    }

    $home = !empty($o['home']);
    echo '<header class="site' . ($home ? ' home' : '') . '">';
    if (!$home) {
        echo '<a class="name" href="/">Julian Sanker</a>';
    }
    echo '<nav aria-label="Main">';
    foreach ([['/projects/', 'projects'], ['/blog/', 'blog'], ['/photos/', 'photos']] as [$href, $label]) {
        echo '<a href="' . e($href) . '">' . e($label) . '</a>';
    }
    echo "</nav></header>\n";

    if (!empty($o['crumbs'])) {
        echo '<p class="crumbs">';
        $parts = [];
        foreach ($o['crumbs'] as [$label, $url]) {
            $parts[] = $url === null ? e($label) : '<a href="' . e($url) . '">' . e($label) . '</a>';
        }
        echo implode(' / ', $parts) . "</p>\n";
    }
    echo "<main>\n";
}

function page_end(): void
{
    if (!$GLOBALS['__page_bare']) {
        echo "</main>\n<footer class=\"site\">";
        echo '<a class="plain" href="mailto:julian@sankergroup.org">' . icon('mail') . 'julian@sankergroup.org</a> · ';
        echo '<a class="iconed" href="https://github.com/jpsank" aria-label="GitHub: jpsank">' . icon('github') . '<span>jpsank</span></a> · ';
        echo '<a class="iconed" href="https://www.linkedin.com/in/juliansanker" aria-label="LinkedIn: juliansanker">'
            . icon('linkedin') . '<span>juliansanker</span></a>';
        echo "</footer>\n";
    }
    foreach ($GLOBALS['__page_scripts'] as $s) {
        $src = is_array($s) ? $s['src'] : $s;
        $mod = is_array($s) && !empty($s['module']) ? ' type="module"' : '';
        echo '<script' . $mod . ' src="' . e(asset($src)) . '"></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}
