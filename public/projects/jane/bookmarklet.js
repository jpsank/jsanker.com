// The "Update store links" bookmark. Run on Jane's Marketplace profile: while she scrolls through her listings
// (Facebook only keeps the ones near the screen loaded), it notes each one's link and title as it appears and
// hands them to the store's links page, which it opens in a new tab. It never scrolls or clicks by itself.
// links.php turns this file into the bookmark and fills in __ORIGIN__. The listings go only to that tab,
// and reach the store only when she clicks Save there.
(() => {
  const ORIGIN = '__ORIGIN__';
  if (!/(^|\.)facebook\.com$/.test(location.hostname)) {
    alert('Open your Marketplace profile on Facebook first, then click this bookmark.');
    return;
  }
  // Opened right away, while the click still counts, so the browser doesn't block it as a pop-up.
  const tab = window.open(ORIGIN + '/projects/jane/links.php?receive=1', 'jane-store-links');
  const ITEM = 'a[href*="/marketplace/item/"]';
  // Only her own listings: the pop-up her profile opens in, or else the section headed "... listings".
  // Marketplace pages also show other sellers ("Today's picks"), which must not end up in the store.
  const scopes = () => {
    const dialogs = [...document.querySelectorAll('[role="dialog"]')].filter((d) => d.querySelector(ITEM));
    if (dialogs.length) return dialogs;
    const out = [];
    for (const h of document.querySelectorAll('h1,h2,h3,[role="heading"]')) {
      if (!/listings\s*$/i.test(h.innerText.trim())) continue;
      for (let el = h.parentElement, i = 0; el && i < 14; el = el.parentElement, i++) {
        if (el.querySelector(ITEM)) { out.push(el); break; }
      }
    }
    return out;
  };
  const found = new Map();
  const collect = () => {
    for (const a of scopes().flatMap((s) => [...s.querySelectorAll(ITEM)])) {
      const m = a.href.match(/\/marketplace\/item\/(\d+)/);
      if (!m) continue;
      // A listing card reads: price (and old price), title, place. Other links (notifications) have no price.
      const lines = a.innerText.split('\n').map((s) => s.trim()).filter(Boolean);
      let p = 0;
      while (p < lines.length && lines[p].startsWith('$')) p++;
      if (p > 0 && p < lines.length) found.set(m[1], lines[p]);
    }
  };
  const send = () => {
    tab.postMessage({ type: 'jane-listings', listings: [...found].map(([id, title]) => ({ id, title })) }, ORIGIN);
  };
  // Keeps watching while she scrolls, until the store tab is closed (after saving) or 20 minutes pass.
  const started = Date.now();
  const timer = setInterval(() => {
    if (!tab || tab.closed || Date.now() - started > 20 * 60 * 1000) {
      clearInterval(timer);
      return;
    }
    collect();
    try { send(); } catch (e) { clearInterval(timer); }
  }, 1000);
})();
