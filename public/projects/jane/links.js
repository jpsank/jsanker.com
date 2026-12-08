// Receives listings from the "Update store links" bookmark (running on Facebook) and saves them with the password.
(() => {
  const status = document.getElementById('status');
  const form = document.getElementById('save');
  const result = document.getElementById('result');
  let listings = [];

  window.addEventListener('message', (e) => {
    if (!/^https:\/\/([a-z0-9-]+\.)?facebook\.com$/.test(e.origin) || e.source !== window.opener) return;
    const d = e.data;
    if (!d || d.type !== 'jane-listings' || !Array.isArray(d.listings)) return;
    listings = d.listings;
    document.getElementById('receive').hidden = false;
    if (d.done) {
      status.textContent = listings.length
        ? `Found ${listings.length} listings on Facebook. Save them to update the store’s links.`
        : 'No listings were found. Make sure your Marketplace profile was open, then try the bookmark again.';
      form.hidden = listings.length === 0;
      if (listings.length) document.getElementById('password').focus();
    } else {
      status.textContent = `Collecting listings from Facebook… ${listings.length} so far. Keep the Facebook tab open.`;
    }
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
      form.hidden = true;
      status.textContent = 'Saved.';
      result.textContent = `The store now has ${data.saved} listings. ${data.linked} of its ${data.items} items link straight to their listing; the rest link to your profile.`;
    } catch {
      result.textContent = 'Couldn’t reach the store. Check the connection and try again.';
    }
  });
})();
