<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/layout.php';

page_start([
    'home'        => true,
    'description' => 'Julian Sanker — Yale CS graduate from Northwest Arkansas. Software, AI, computational biology.',
    'styles'      => ['/life/life.css'],
    'scripts'     => ['/home.js', '/life/life.js'],
]);
?>
<div class="hero">
  <canvas id="fidget" class="fidget" role="img" aria-label="A fidget spinner. Drag across it to spin."></canvas>
  <h1>Julian Sanker</h1>
</div>

<img class="portrait" src="/img/me.jpeg" alt="Portrait photo" width="144" height="144">

<p>I was born in Santa Monica and grew up in Northwest Arkansas. I graduated in May 2025 with a BS in Computer
Science from Yale University. Check out my <a href="/resume.pdf">resume</a>.</p>

<p>I enjoy creating software, particularly websites and useful apps. I'm looking for jobs in software
engineering, artificial intelligence, and computational biology.</p>

<p>I also enjoy nature, and I'm interested in creating models of living organisms using
neural networks and evolutionary algorithms.
Check out my <a href="https://nn.cs.utexas.edu/downloads/papers/stanley.ec02.pdf">favorite paper</a>.
In Conway's Game of <span class="nowrap">Life<a class="icon-link"
  href="https://en.wikipedia.org/wiki/Conway%27s_Game_of_Life" aria-label="Conway's Game of Life on Wikipedia"
  title="Conway's Game of Life on Wikipedia"><?= icon('external') ?></a>,</span>
complex systems emerge from simple rules:</p>

<div class="life">
  <div class="life-view">
    <canvas id="life-canvas" width="160" height="100" role="img"
            aria-label="Conway's Game of Life. Click or drag to toggle cells."></canvas>
    <div class="life-zoom">
      <button type="button" id="life-zoom-in" aria-label="Zoom in" title="Zoom in">+</button>
      <button type="button" id="life-zoom-out" aria-label="Zoom out" title="Zoom out">−</button>
    </div>
  </div>
  <p id="life-status" class="life-status muted small">Loading a pattern…</p>
  <p class="life-controls small">
    <button type="button" id="life-play">pause</button>
    <button type="button" id="life-random">new pattern</button>
    <button type="button" id="life-clear">clear</button>
    <span class="life-mode" role="group" aria-label="What dragging on the grid does">
      <span class="muted">drag to</span>
      <span class="segments">
        <button type="button" data-mode="scroll" hidden>scroll</button>
        <button type="button" data-mode="draw">draw</button>
        <button type="button" data-mode="move">move</button>
      </span>
    </span>
    <span class="life-speed">
      <label for="life-speed">speed</label>
      <input type="range" id="life-speed" min="1" max="60" value="15">
    </span>
  </p>
</div>

<h2>Colophon</h2>
<p>This site and most of the projects listed have been hosted on a Raspberry Pi 4B since November 2026.
Previously, the PHP and Flask projects were hosted at puffyboa.xyz on an older Pi starting in 2018, and the React
site was hosted in the cloud from 2022 on. In 2026 I used AI to port both sites into this one.</p>
<p>AI was used in the creation of this site. The design was loosely inspired by
<a href="https://lkellar.org">lkellar.org</a>.</p>
<?php page_end();
