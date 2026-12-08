#!/usr/bin/env python3
"""Collect Jane's Marketplace listing links from a saved copy of her Marketplace profile.

Facebook can't be read by the server, so the links come from pages saved in a browser. Her profile only
shows some listings at a time, so open it and save several times while scrolling down (Safari: File >
Save As > Web Archive), e.g. Facebook 1, Facebook 2, ... Then pass all of them at once:

    python3 scripts/jane-listings.py ~/Desktop/Facebook*.webarchive

data/jane/listings.json becomes exactly the listings in those saves. Renewing or relisting gives a listing
a new link and the old one stops working, so links are replaced rather than collected over time.
Add --add to merge a save into the current list instead (to catch a few listings a round missed).
Only each listing's ID and title are kept; the store matches them to her sheet by title.
"""
import html
import json
import plistlib
import re
import sys
from pathlib import Path

OUT = Path(__file__).resolve().parent.parent / 'data' / 'jane' / 'listings.json'
ANCHOR = re.compile(
    r'<a [^>]*href="(?:https://www\.facebook\.com)?/marketplace/item/(\d+)/?[^"]*"[^>]*>(.*?)</a>', re.S)


def page_html(path: Path) -> str:
    raw = path.read_bytes()
    if path.suffix == '.webarchive':
        return plistlib.loads(raw)['WebMainResource']['WebResourceData'].decode('utf-8', 'replace')
    return raw.decode('utf-8', 'replace')


def listings(page: str) -> dict[str, str]:
    """Listing ID -> title, from the profile grid, where each card reads: price(s), title, place."""
    found = {}
    for m in ANCHOR.finditer(page):
        lines = [html.unescape(t).strip() for t in re.sub(r'<[^>]+>', '\n', m.group(2)).split('\n')]
        lines = [t for t in lines if t]
        prices = 0
        while prices < len(lines) and lines[prices].startswith('$'):
            prices += 1
        if prices and prices < len(lines):  # notifications and other links have no price first
            found[m.group(1)] = lines[prices]
    return found


def main() -> None:
    args = sys.argv[1:]
    add = '--add' in args
    files = [Path(a).expanduser() for a in args if a != '--add']
    if not files:
        sys.exit(__doc__)
    found: dict[str, str] = {}
    for f in files:
        page = listings(page_html(f))
        print(f'{f.name}: {len(page)} listings')
        found |= page
    old = {l['id']: l['title'] for l in json.loads(OUT.read_text())} if OUT.exists() else {}
    result = old | found if add else found
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps([{'id': i, 'title': t} for i, t in sorted(result.items(), key=lambda x: x[1])],
                              indent=1, ensure_ascii=False) + '\n')
    gone = len(set(old) - set(result))
    print(f'{len(result)} listings saved to {OUT} ({len(set(result) - set(old))} new, {gone} dropped)')


if __name__ == '__main__':
    main()
