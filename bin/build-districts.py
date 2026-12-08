#!/usr/bin/env python3
"""
Adds the CBS district ("d": 1..7) to every locality in data/cities.json.

Input : bin/districts-cbs.json  { cbs_locality_code: district }  (from api.cbs.gov.il/Dictionary/geo/localities)
        bin/streets-raw.json  (data.gov.il streets: locality name + CBS locality code)
Usage : python3 bin/build-districts.py   (run from the plugin dir)
"""
import json

dist = {int(k): v for k, v in json.load(open('bin/districts-cbs.json')).items()}
raw = json.load(open('bin/streets-raw.json'))
code = {}
for r in raw:
    code.setdefault(r['שם_ישוב'], r['סמל_ישוב'])
cities = json.load(open('data/cities.json'))
n = 0
for c in cities:
    d = dist.get(code.get(c['n']))
    if d:
        c['d'] = d
        n += 1
    else:
        c.pop('d', None)
json.dump(cities, open('data/cities.json', 'w'), ensure_ascii=False, separators=(',', ':'))
print(n, 'of', len(cities), 'localities have a district')
