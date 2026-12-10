// The clips are videos that should behave like GIFs: each starts (and only then downloads) as it nears the screen and
// pauses once it is well away. Visitors who prefer reduced motion get a still frame, click to play/stop. The page ships
// with the browser's own controls, so the clips still work without this script, or where autoplay is refused.
(function () {
  var clips = document.querySelectorAll('video');
  var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!still && !window.IntersectionObserver) return;

  function play(clip) {
    var started = clip.play();
    if (started) started.catch(function (e) { if (e.name === 'NotAllowedError') clip.controls = true; });
  }

  var watcher = still ? null : new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) play(entry.target); else entry.target.pause();
    });
  }, { rootMargin: '400px 0px' });

  Array.prototype.forEach.call(clips, function (clip) {
    clip.controls = false;
    clip.muted = true;
    if (!still) { watcher.observe(clip); return; }
    function toggle() { if (clip.paused) play(clip); else clip.pause(); }
    clip.classList.add('still');
    clip.setAttribute('role', 'button');
    clip.tabIndex = 0;
    clip.title = 'Click to play or stop';
    clip.addEventListener('click', toggle);
    clip.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); }
    });
  });
})();
