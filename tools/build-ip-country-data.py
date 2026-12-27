#!/usr/bin/env python3
"""Build the compact IP-to-country tables used to suggest a website language.

Source: https://github.com/sapics/ip-location-db, "user-country" (PDDL 1.0, no attribution required).
Only countries listed in data/language/countries.json are kept; every other address means "unknown".

Usage:
  curl -LO https://github.com/sapics/ip-location-db/releases/download/latest/user-country-ipv4.csv
  curl -LO https://github.com/sapics/ip-location-db/releases/download/latest/user-country-ipv6.csv
  python3 tools/build-ip-country-data.py user-country-ipv4.csv user-country-ipv6.csv

Format of ipv4.bin / ipv6.bin: "TCIP" + format 1 + key bytes + country count + the two-letter codes,
then sorted records: range start (4 or 6 bytes, big endian) + country index (0 = unknown). IPv6 uses the first 48 bits.
"""
import csv, ipaddress, json, pathlib, sys

TARGET = pathlib.Path(__file__).resolve().parent.parent / 'wp-content/plugins/timonconfigs-core/data/language'


def build(source: str, key_bytes: int, countries: list[str]) -> bytes:
    index = {code: number for number, code in enumerate(countries, 1)}
    shift = 0 if key_bytes == 4 else 80
    points = []
    with open(source, newline='', encoding='ascii') as handle:
        for start, end, code in csv.reader(handle):
            first = int(ipaddress.ip_address(start)) >> shift
            last = int(ipaddress.ip_address(end)) >> shift
            points.append((first, last, index.get(code, 0)))
    points.sort()
    records, position = [], 0

    def add(start: int, country: int) -> None:
        if records and records[-1][0] == start:
            records.pop()
        if (records[-1][1] if records else 0) != country:
            records.append((start, country))

    for first, last, country in points:
        if first < position:  # Several ranges inside one /48: keep the first.
            first = position
        if last < first:
            continue
        if first > position:
            add(position, 0)
        add(first, country)
        position = last + 1
    if position < 1 << (key_bytes * 8):
        add(position, 0)
    header = b'TCIP' + bytes([1, key_bytes, len(countries)]) + ''.join(countries).encode()
    return header + b''.join(start.to_bytes(key_bytes, 'big') + bytes([country]) for start, country in records)


if __name__ == '__main__':
    codes = sorted(json.loads((TARGET / 'countries.json').read_text()))
    for name, source, size in (('ipv4', sys.argv[1], 4), ('ipv6', sys.argv[2], 6)):
        data = build(source, size, codes)
        (TARGET / f'{name}.bin').write_bytes(data)
        print(name, len(data), 'bytes')
