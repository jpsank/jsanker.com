#!/usr/bin/env python3
"""Collect Jane's Marketplace listing links from a saved copy of her Marketplace profile.

Facebook can't be read by the server, so the links come from a page saved in a browser: open her
profile, scroll until every listing has loaded, and save it (Safari: File > Save As > Web Archive;
Chrome: Webpage, Complete or HTML Only). Then:

    python3 scripts/jane-listings.py ~/Desktop/Facebook.webarchive

Listings are merged into data/jane/listings.json (a partly scrolled page never drops links found
earlier). Only each listing's ID and title are kept; the store matches them to her sheet by title.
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
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    new = listings(page_html(Path(sys.argv[1]).expanduser()))
    old = {l['id']: l['title'] for l in json.loads(OUT.read_text())} if OUT.exists() else {}
    merged = old | new
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps([{'id': i, 'title': t} for i, t in sorted(merged.items(), key=lambda x: x[1])],
                              indent=1, ensure_ascii=False) + '\n')
    print(f'{len(new)} listings on the page, {len(set(new) - set(old))} new; {len(merged)} saved to {OUT}')


if __name__ == '__main__':
    main()
