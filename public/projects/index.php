<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/layout.php';

page_start([
    'title'       => 'Projects',
    'description' => 'Research write-ups, and personal projects from high school, ported and still running.',
    'crumbs'      => [['home', '/'], ['projects', null]],
]);
?>
<h1>Projects</h1>
<h2>Recent work</h2>
<ul class="plain">
  <li><a href="https://nwaluxuryresale.com/">NWA Luxury Resale</a> — A great place to buy household items from my mom.</li>
  <li><a href="/projects/yellowstone/">Yellowstone</a> — An ecosystem simulation where grazers and wolves each evolve their own neural network.</li>
  <li><a href="/projects/protop/">ProTop</a> — A protein database aggregator and annotation workspace, a Yale team project from 2023.</li>
  <li><a href="/projects/riboswitches/">Riboswitches</a> — Search results from my 2023 Breaker Lab research on sodium-binding RNA.</li>
</ul>

<h2>High school</h2>
<ul class="plain">
  <li><a href="/projects/chemcalc/">ChemCalc</a> — Calculate thermodynamic properties of chemical equations and molecules (AP Chem).</li>
  <li><a href="/openchat/">OpenChat</a> — A new Reddit-like social media site, the successor to the previous Classic OpenChat.</li>
  <li><a href="/projects/openchat/">OpenChat Classic</a> — The old open ledger for posting anonymous public messages.</li>
  <li><a href="/projects/apedia/">APedia</a> — Crowd-sourced Q and A for AP classes.</li>
  <li><a href="/projects/speedreed/">Speedreed</a> — Browse and read a collection of my favorite books with speed.</li>
  <li><a href="/projects/wireworld/">WireWorld</a> — My implementation of the popular Turing-complete cellular automaton to simulate electronic logic elements.</li>
  <li><a href="/projects/audiovisual/">Audiovisual.js</a> — Simplified web version of my <a href="https://github.com/jpsank/audiovisual_v3">audiovisual</a> project to visualize your music files with particle animations.</li>
  <li><a href="https://crimemap.app/">Crime Map</a> — Interactive map of 911 dispatches to inform Fayetteville residents of danger nearby, written by Lucas Kellar and me for the 2019 JB Hunt Hackathon.</li>
  <li><a href="/projects/hha-grades/">HHA Grades</a> — Easy grade checker for Haas Hall scholars, now running on made-up data.</li>
  <li><a href="/projects/umusic/">uMusic</a> — Ad-free player for top-chart songs, now with fictional tracks made in your browser.</li>
  <li><a href="/projects/coronariskmap/">CoronaRiskMap</a> — COVID-19 cases per intensive-care bed for each US state, frozen at July 2020.</li>
  <li><a href="/projects/lucas-gifs/">Lucas Gifs</a> — Something (terrible) from middle school.</li>
</ul>
<?php page_end();
