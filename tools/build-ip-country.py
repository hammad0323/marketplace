#!/usr/bin/env python3
"""
Build the compact IP → country files used by app/includes/currency.php.

Source: the public-domain (CC0) "geo-whois-asn-country" lists from the
ip-location-db project (npm: @ip-location-db/geo-whois-asn-country).

    npm pack @ip-location-db/geo-whois-asn-country
    tar -xzf ip-location-db-geo-whois-asn-country-*.tgz
    python3 tools/build-ip-country.py package/

Output (sorted fixed-size records, binary-searched by PHP):
    app/data/ip-country-v4.bin   4-byte range start + 2-byte country
    app/data/ip-country-v6.bin   8-byte range start (first 64 bits) + 2-byte country
A range with country "--" marks addresses not covered by the list.
Refresh every few months to keep it accurate.
"""
import csv, ipaddress, os, sys

src = sys.argv[1] if len(sys.argv) > 1 else 'package'
out = os.path.join(os.path.dirname(__file__), '..', 'app', 'data')
os.makedirs(out, exist_ok=True)

def build(csv_name, bits, keybytes, out_name):
    rows = []
    with open(os.path.join(src, csv_name), newline='') as f:
        for a, b, cc in csv.reader(f):
            start, end = int(a), int(b)
            shift = bits - keybytes * 8
            rows.append((start >> shift, end >> shift, cc.strip().upper()[:2] or '--'))
    rows.sort()
    recs, prev_end, maxkey = [], -1, (1 << (keybytes * 8)) - 1
    for s, e, cc in rows:
        if s > prev_end + 1:
            recs.append((prev_end + 1, '--'))      # gap = unknown
        if s <= prev_end:                           # overlap after truncation: skip covered part
            if e <= prev_end:
                continue
            s = prev_end + 1
        if not recs or recs[-1][1] != cc:
            recs.append((s, cc))
        prev_end = e
    if prev_end < maxkey:
        recs.append((prev_end + 1, '--'))
    with open(os.path.join(out, out_name), 'wb') as f:
        for s, cc in recs:
            f.write(s.to_bytes(keybytes, 'big') + cc.encode('ascii'))
    print(out_name, len(recs), 'ranges', os.path.getsize(os.path.join(out, out_name)), 'bytes')

build('geo-whois-asn-country-ipv4-num.csv', 32, 4, 'ip-country-v4.bin')
build('geo-whois-asn-country-ipv6-num.csv', 128, 8, 'ip-country-v6.bin')
with open(os.path.join(out, 'IP-COUNTRY-SOURCE.txt'), 'w') as f:
    f.write('IP to country data: geo-whois-asn-country from https://github.com/sapics/ip-location-db\n'
            'License: CC0 1.0 (public domain). Built with tools/build-ip-country.py.\n')
