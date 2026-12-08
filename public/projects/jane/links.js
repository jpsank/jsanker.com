// Receives listings from the "Update store links" bookmark (running on Facebook) and saves them with the password.
(() => {
  const status = document.getElementById('status');
  const form = document.getElementById('save');
  const result = document.getElementById('result');
  let listings = [];
  let saved = false;

  window.addEventListener('message', (e) => {
    if (!/^https:\/\/([a-z0-9-]+\.)?facebook\.com$/.test(e.origin) || e.source !== window.opener) return;
    const d = e.data;
    if (!d || d.type !== 'jane-listings' || !Array.isArray(d.listings)) return;
    if (saved) return;
    listings = d.listings;
    document.getElementById('receive').hidden = false;
    status.textContent = `Found ${listings.length} of your listings so far. Go back to the Facebook tab and scroll `
      + 'slowly to the bottom of your listings, then come back here and save.';
    form.hidden = listings.length === 0;
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    result.textContent = 'Saving…';
    try {
      const res = await fetch('links.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ password: document.getElementById('password').value, listings }),
      });
      const data = await res.json();
      if (!res.ok) {
        result.textContent = data.error || 'Something went wrong. Please try again.';
        return;
      }
      saved = true;
      form.hidden = true;
      status.textContent = `Saved ${listings.length} listings. You can close this tab.`;
      result.textContent = `The store now has ${data.saved} listings. ${data.linked} of its ${data.items} items link straight to their listing; the rest link to your profile.`;
    } catch {
      result.textContent = 'Couldn’t reach the store. Check the connection and try again.';
    }
  });
})();
