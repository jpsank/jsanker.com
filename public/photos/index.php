<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/layout.php';

// name => caption (captions carried over from the old carousel). Each photo is img/photos/<name>.webp (up to 1400px
// wide) plus <name>-700.webp for small screens, saved without the camera's metadata, which includes GPS:
//   cwebp -q 78 -metadata icc -resize 1400 0 photo.jpg -o name.webp      (1200 for portrait; then 700 for -700)
$photos = [
    'lake'      => 'Lake Fayetteville, Arkansas',
    'cat'       => 'Johnson, Arkansas',
    'blessings' => 'Johnson, Arkansas',
    'doorway'   => 'Johnson, Arkansas',
    'car'       => 'Fayetteville, Arkansas',
    'deer'      => 'Fayetteville, Arkansas',
    'fence1'    => 'Fayetteville, Arkansas',
    'log'       => 'Lake Fayetteville, Arkansas',
    'fence2'    => 'Fayetteville, Arkansas',
    'twilight'  => 'Fayetteville, Arkansas',
    'hha'       => 'Haas Hall Academy, Fayetteville, Arkansas',
    'IMG_8387'   => 'Northwest Arkansas',
];

page_start([
    'title'       => 'Photos',
    'description' => 'Photos from Northwest Arkansas.',
    'crumbs'      => [['home', '/'], ['photos', null]],
]);
?>
<h1>Photos</h1>
<?php $first = true; foreach ($photos as $name => $caption):
    [$w, $h] = getimagesize(__DIR__ . '/../img/photos/' . $name . '.webp'); ?>
<figure>
  <?php // width and height reserve each photo's space, so "lazy" can hold back the ones further down ?>
  <img src="/img/photos/<?= e($name) ?>.webp" srcset="/img/photos/<?= e($name) ?>-700.webp 700w, /img/photos/<?= e($name) ?>.webp <?= $w ?>w"
       sizes="(min-width: 42rem) 600px, calc(100vw - 3rem)" width="<?= $w ?>" height="<?= $h ?>" alt="<?= e($caption) ?>"
       <?= $first ? 'fetchpriority="high"' : 'loading="lazy" decoding="async"' ?>>
  <figcaption><?= e($caption) ?></figcaption>
</figure>
<?php $first = false; endforeach;
page_end();
