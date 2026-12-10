<?php
declare(strict_types=1);

/**
 * Speedreed — read a book one word at a time.
 *
 * Hardening over the original:
 *   - the set of readable books is built from scandir() of data/speedreed/texts
 *     (names restricted to [A-Za-z0-9_]); the request's `file` value is only ever
 *     compared against that list, never used to build a path
 *   - `file` must be a plain string of the form folder:file.txt; arrays, missing
 *     or extra parts, null bytes and over-long values are rejected
 *   - at most MAX_BYTES of a book is read
 *   - every printed value goes through e()
 *
 * Private shelf (?shelf): the owner's own copies of books that can't be published here. It exists only when
 * SPEEDREED_PASSWORD is set, and asks for it once per device. Its books are .txt files in Author folders in the
 * data volume (data_dir('speedreed')), copied there by hand and never committed to the repository.
 */

require_once __DIR__ . '/../../../src/layout.php';

const MAX_BYTES = 2_000_000;
const MAX_PARAM = 200;

/** @return array<string, list<string>> folder => [file.txt, ...], sorted */
function listTexts(string $root): array
{
    $texts = [];
    $folders = is_dir($root) ? (scandir($root) ?: []) : [];
    foreach ($folders as $folder) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $folder) || !is_dir("$root/$folder")) {
            continue;
        }
        foreach (scandir("$root/$folder") ?: [] as $file) {
            if (preg_match('/^[A-Za-z0-9_]+\.txt$/', $file) && is_file("$root/$folder/$file")) {
                $texts[$folder][] = $file;
            }
        }
    }
    return $texts;
}

$password = (string) (getenv('SPEEDREED_PASSWORD') ?: '');
$shelf = $password !== '' && isset($_GET['shelf']);
$unlocked = false;
$error = '';

if ($shelf) {
    // A year-long cookie proves this device has typed the password; changing the password revokes them all.
    $proof = hash_hmac('sha256', $password, app_secret());
    $unlocked = is_string($_COOKIE['sr_shelf'] ?? null) && hash_equals($proof, $_COOKIE['sr_shelf']);
    header('Cache-Control: no-store');

    if (!$unlocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!rate_limit('speedreed-shelf', 10, 900) || !rate_limit('speedreed-shelf-all', 200, 3600, true)) {
            $error = 'Too many tries. Wait a few minutes.';
        } elseif (is_string($_POST['password'] ?? null) && hash_equals($password, $_POST['password'])) {
            setcookie('sr_shelf', $proof, ['expires' => time() + 31_536_000, 'path' => '/projects/speedreed/',
                'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
            redirect('/projects/speedreed/?shelf');
        } else {
            $error = 'Wrong password.';
        }
    }
}

// The shelf shows only the private books, and nothing at all until the password has been given.
$textRoot = $shelf ? ($unlocked ? data_dir('speedreed') : null) : APP_ROOT . '/data/speedreed/texts';
$texts = $textRoot === null ? [] : listTexts($textRoot);
$bookLink = $shelf ? '?shelf&file=' : '?file=';

$requested = $_GET['file'] ?? null;
$library = $requested === null || $requested === '';
$book = null;   // [folder, file]
$bookText = null;

if (!$library) {
    if (is_string($requested) && strlen($requested) <= MAX_PARAM) {
        // Match against the allow-list; the matching entry (not the request) supplies the path.
        foreach ($texts as $folder => $files) {
            foreach ($files as $file) {
                if (hash_equals("$folder:$file", $requested)) {
                    $book = [$folder, $file];
                    break 2;
                }
            }
        }
    }
    if ($book !== null) {
        $raw = file_get_contents("$textRoot/{$book[0]}/{$book[1]}", false, null, 0, MAX_BYTES);
        if ($raw !== false) {
            if (!mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');   // older .txt files
            }
            $bookText = str_replace(["\r\n", "\r"], "\n", $raw);
        }
    }
    if ($bookText === null) {
        http_response_code(404);
    }
}

page_start([
    'legacy'      => true,
    'title'       => 'Speedreed',
    'description' => 'Browse and read a collection of my favorite books with speed',
    'crumbs'      => [['Speedreed', '/projects/speedreed/']],
    'styles'      => ['/projects/speedreed/style.css'],
    'scripts'     => ['/projects/speedreed/script.js'],
]);
?>

    <div class="jumbo">
        <h1>Speedreed</h1>
    </div>

    <div id="main">
<?php if ($shelf && !$unlocked): ?>
        <form method='post' action='?shelf' class='shelf-form'>
            <label>Password <input type='password' name='password' autocomplete='current-password' required></label>
            <button type='submit'>open</button>
<?php if ($error !== ''): ?>
            <p class='shelf-error'><?= e($error) ?></p>
<?php endif; ?>
        </form>
<?php elseif ($library): ?>
        <div id='library'>
<?php foreach ($texts as $folder => $files): ?>
            <div class='author'><h3><?= e(str_replace('_', ' ', $folder)) ?></h3>
<?php foreach ($files as $file): ?>
                <p><a href='<?= $bookLink ?><?= e(rawurlencode("$folder:$file")) ?>'><?= e(ucwords(str_replace('_', ' ', substr($file, 0, -4)))) ?></a></p>
<?php endforeach; ?>
            </div>
<?php endforeach; ?>
        </div>
<?php if (!$shelf): ?>
        <p class="note">Only public-domain books (from Project Gutenberg) are on the shelf here; the other books from the original library are left out for copyright reasons.</p>
<?php if ($password !== ''): ?>
        <p class="note"><a href="?shelf">my shelf</a></p>
<?php endif; ?>
<?php endif; ?>
<?php elseif ($bookText !== null): ?>
        <div id='controls' hidden>
            <button type='button' id='sr-back'>&larr; back</button>
            <button type='button' id='sr-pause'>pause</button>
            <button type='button' id='sr-restart'>start over</button>
        </div>
        <div id='text'>
<?php
    $lines = explode("\n", e($bookText));
    foreach ($lines as $l => $line) {
        echo "<div class='line' id='$l'>";
        foreach (preg_split('/\s+/', $line) ?: [] as $word) {
            echo "<p class='word'>" . $word . "</p>";
        }
        echo "</div>\n";
    }
?>
        </div>
<?php else: ?>
        <div id='text'>File not found.</div>
<?php endif; ?>
    </div>
<?php page_end();
