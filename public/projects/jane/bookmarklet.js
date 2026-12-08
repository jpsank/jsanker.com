// The "Update store links" bookmark. Run on Jane's Marketplace profile: it scrolls through her listings
// (Facebook only keeps the ones near the screen loaded), collects each one's link and title, and hands them
// to the store's links page, which it opens in a new tab. links.php turns this file into the bookmark and
// fills in __ORIGIN__. Nothing is sent anywhere except that tab, and only when she clicks Save there.
(async () => {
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
  // On her own profile the listings scroll inside a pop-up; for anyone else, the page itself scrolls.
  if (!scopes().length) {
    alert('Couldn’t find your listings on this page. Open your Marketplace profile, then click the bookmark again.');
    tab && tab.close();
    return;
  }
  const first = scopes()[0].querySelector(ITEM);
  let box = null;
  for (let el = first && first.parentElement; el && el !== document.body; el = el.parentElement) {
    const o = getComputedStyle(el).overflowY;
    if ((o === 'auto' || o === 'scroll') && el.scrollHeight > el.clientHeight + 10) { box = el; break; }
  }
  const scroller = box || document.scrollingElement;
  const view = () => (box ? box.clientHeight : window.innerHeight);
  const send = (done) => {
    try {
      tab.postMessage({ type: 'jane-listings', done, listings: [...found].map(([id, title]) => ({ id, title })) }, ORIGIN);
    } catch (e) { /* tab closed */ }
  };
  scroller.scrollTop = 0;
  let quiet = 0;
  for (let step = 0; quiet < 5 && step < 300; step++) { // stops at the end, or after ~6 minutes at most
    const before = found.size;
    collect();
    scroller.scrollTop += view() * 0.8;
    await new Promise((r) => setTimeout(r, 1300));
    const atEnd = scroller.scrollTop + view() >= scroller.scrollHeight - 5;
    quiet = found.size === before && atEnd ? quiet + 1 : 0;
    send(false);
  }
  collect();
  send(true);
})();
