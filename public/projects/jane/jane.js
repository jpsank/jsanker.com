// Search, filter and sort the cards in place, and swap in fresh ones when the inventory changes.
(() => {
  const grid = document.getElementById('grid');
  if (!grid) return;
  const q = document.getElementById('q');
  const category = document.getElementById('category');
  const sort = document.getElementById('sort');
  const count = document.getElementById('count');
  const none = document.getElementById('none');
  const updated = document.getElementById('updated');
  const form = document.querySelector('form.controls');
  const REFRESH_MS = 60_000;
  const CATCH_UP_MS = 6_000;

  function apply() {
    const words = q.value.toLowerCase().split(/\s+/).filter(Boolean);
    const cat = category.value;
    const quals = [...document.querySelectorAll('input[name=quality]:checked')].map((c) => c.value);
    const cards = [...grid.children];
    let shown = 0;
    for (const c of cards) {
      const ok = (!cat || c.dataset.category === cat)
        && (!quals.length || quals.includes(c.dataset.quality))
        && words.every((w) => c.dataset.search.includes(w));
      c.hidden = !ok;
      if (ok) shown++;
    }
    const price = (c, dir) => (c.dataset.price === '' ? (dir > 0 ? Infinity : -Infinity) : +c.dataset.price);
    const by = {
      order: (a, b) => a.dataset.order - b.dataset.order,
      'price-asc': (a, b) => price(a, 1) - price(b, 1),
      'price-desc': (a, b) => price(b, -1) - price(a, -1),
    }[sort.value];
    // Move cards only when the order changes: moving them mid-click (search losing focus) swallows the click.
    const sorted = [...cards].sort(by);
    if (sorted.some((c, i) => c !== cards[i])) sorted.forEach((c) => grid.appendChild(c));
    count.textContent = shown;
    document.getElementById('noun').textContent = shown === 1 ? 'item' : 'items';
    none.hidden = shown > 0;
  }

  function showUpdated(ts) {
    const mins = Math.round((Date.now() / 1000 - ts) / 60);
    updated.textContent = mins < 1 ? '· updated just now' : `· updated ${mins} min ago`;
  }

  // `again`: if what came back was an old copy, the server is fetching a new one, so look once more shortly.
  async function refresh(again) {
    if (document.hidden) return;
    try {
      const res = await fetch('cards.php', { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data.version !== grid.dataset.version) {
        grid.innerHTML = data.html;
        grid.dataset.version = data.version;
        apply();
      }
      updated.dataset.updated = data.updated;
      if (data.stale && again) setTimeout(() => refresh(false), CATCH_UP_MS);
    } catch { /* offline: keep what's shown */ }
    showUpdated(+updated.dataset.updated);
  }

  // Photo viewer: click a card's photo to page through all of that item's photos.
  const gallery = document.getElementById('gallery');
  const galleryImg = document.getElementById('gallery-img');
  const galleryPos = document.getElementById('gallery-pos');
  let photos = [];
  let at = 0;
  const big = (id) => `photo.php?id=${encodeURIComponent(id)}&s=1200`;
  const small = (id) => `photo.php?id=${encodeURIComponent(id)}`;
  function show(i) {
    at = (i + photos.length) % photos.length;
    const id = photos[at];
    const sharp = new Image();
    sharp.src = big(id);
    if (sharp.complete && sharp.naturalWidth) {
      gallery.classList.remove('loading');
      galleryImg.src = sharp.src;
    } else {
      // Blank the previous photo right away (a spinner shows instead), so it's clear the button worked. The
      // card-sized copy appears first, then the sharp one when it arrives.
      gallery.classList.add('loading');
      galleryImg.src = small(id);
      sharp.onload = () => { if (photos[at] === id) galleryImg.src = sharp.src; };
    }
    // Fetch the neighbours ahead of time so paging is instant, small copies first.
    if (photos.length > 1) {
      const near = [photos[(at + 1) % photos.length], photos[(at - 1 + photos.length) % photos.length]];
      near.forEach((n) => { new Image().src = small(n); });
      near.forEach((n) => { new Image().src = big(n); });
    }
    galleryPos.textContent = `${at + 1} of ${photos.length}`;
    document.getElementById('gallery-prev').hidden = document.getElementById('gallery-next').hidden = photos.length < 2;
  }
  ['load', 'error'].forEach((type) => galleryImg.addEventListener(type, () => gallery.classList.remove('loading')));
  grid.addEventListener('click', (e) => {
    const btn = e.target.closest('button.photo');
    if (!btn) return;
    photos = btn.dataset.photos.split(' ');
    galleryImg.alt = btn.getAttribute('aria-label');
    show(0);
    gallery.showModal();
  });
  document.getElementById('gallery-prev').addEventListener('click', () => show(at - 1));
  document.getElementById('gallery-next').addEventListener('click', () => show(at + 1));
  document.getElementById('gallery-close').addEventListener('click', () => gallery.close());
  // Close on a click anywhere off the photo and the buttons. The img box is bigger than the picture in it
  // (object-fit: contain), so work out where the picture actually is.
  gallery.addEventListener('click', (e) => {
    if (e.target.closest('.gallery-bar')) return;
    if (e.target === galleryImg) {
      if (gallery.classList.contains('loading')) return;
      const r = galleryImg.getBoundingClientRect();
      const { naturalWidth: w, naturalHeight: h } = galleryImg;
      const scale = Math.min(r.width / w, r.height / h);
      if (Math.abs(e.clientX - r.left - r.width / 2) <= w * scale / 2
          && Math.abs(e.clientY - r.top - r.height / 2) <= h * scale / 2) return;
    }
    gallery.close();
  });
  gallery.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft') show(at - 1);
    if (e.key === 'ArrowRight') show(at + 1);
  });

  form.addEventListener('submit', (e) => e.preventDefault());
  form.addEventListener('input', apply);
  form.addEventListener('change', apply);
  document.addEventListener('visibilitychange', () => refresh(true));
  setInterval(() => refresh(true), REFRESH_MS);
  if (Date.now() / 1000 - updated.dataset.updated > 60) setTimeout(() => refresh(false), CATCH_UP_MS);
  showUpdated(+updated.dataset.updated);
  apply();
})();
