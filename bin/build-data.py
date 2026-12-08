#!/usr/bin/env python3
"""
Build the address data shipped with eshkolit.

Input : a streets file from data.gov.il ("רחובות בישראל"), either
        - the { city: [streets] } JSON that ILGen saves (uploads/ilgen/addresses.json), or
        - the raw CSV / datastore JSON downloaded from data.gov.il.
Output: data/cities.json            [{ "i": id, "n": name, "a": [aliases], "w": weight }]
        data/streets/<id>.json      [street, street, ...]

Usage : python3 bin/build-data.py <input> [<plugin dir>]
"""
import csv
import json
import os
import re
import sys

# Rough populations (thousands) so that big cities rank first in suggestions.
POPULATION = {
    'ירושלים': 1000, 'תל אביב - יפו': 475, 'חיפה': 290, 'ראשון לציון': 260, 'פתח תקווה': 260,
    'אשדוד': 230, 'נתניה': 230, 'באר שבע': 215, 'בני ברק': 215, 'חולון': 200,
    'רמת גן': 170, 'אשקלון': 155, 'רחובות': 150, 'בית שמש': 150, 'בת ים': 130,
    'כפר סבא': 110, 'הרצליה': 110, 'חדרה': 105, 'מודיעין-מכבים-רעות': 100, 'לוד': 85,
    'נצרת': 80, 'רמלה': 80, 'רעננה': 80, 'רהט': 80, 'ראש העין': 75,
    'הוד השרון': 65, 'גבעתיים': 60, 'קרית גת': 60, 'נהריה': 60, 'עפולה': 60,
    'אום אל-פחם': 60, 'קרית אתא': 60, 'אילת': 55, 'יבנה': 55, 'קרית ביאליק': 45,
    'קרית מוצקין': 45, 'קרית ים': 40, 'קרית שמונה': 23, 'קרית אונו': 40, 'אור יהודה': 37,
    'נס ציונה': 50, 'טבריה': 50, 'דימונה': 35, 'צפת': 38, 'עכו': 50, 'כרמיאל': 55,
    'גבעת שמואל': 30, 'יהוד-מונוסון': 32, 'אלעד': 50, 'ביתר עילית': 65, 'מודיעין עילית': 85,
    'נוף הגליל': 45, 'אופקים': 37, 'שדרות': 35, 'נתיבות': 45, 'זכרון יעקב': 25,
}

# How people actually type city names. Keys are the official CBS names.
ALIASES = {
    'תל אביב - יפו': ['ת"א', 'תא', 'תל אביב', 'תל-אביב', 'תל אביב יפו', 'יפו', 'Tel Aviv', 'Tel Aviv-Yafo', 'TLV'],
    'ירושלים': ['Jerusalem', 'י-ם', 'ירושליים'],
    'חיפה': ['Haifa'],
    'פתח תקווה': ['פ"ת', 'פת', 'פתח תקוה', 'פתח-תקווה', 'Petah Tikva'],
    'ראשון לציון': ['ראשלצ', 'ראשל"צ', 'ראשון', 'Rishon LeZion', 'Rishon'],
    'באר שבע': ['ב"ש', 'בש', 'באר-שבע', 'Beer Sheva', "Be'er Sheva"],
    'בני ברק': ['ב"ב', 'בב', 'Bnei Brak'],
    'רמת גן': ['ר"ג', 'רג', 'רמת-גן', 'Ramat Gan'],
    'בת ים': ['בת-ים', 'Bat Yam'],
    'נתניה': ['Netanya'],
    'אשדוד': ['Ashdod'],
    'חולון': ['Holon'],
    'אשקלון': ['Ashkelon'],
    'רחובות': ['Rehovot'],
    'הרצליה': ['Herzliya'],
    'כפר סבא': ['כ"ס', 'כפר-סבא', 'Kfar Saba'],
    'רעננה': ['Raanana'],
    'מודיעין-מכבים-רעות': ['מודיעין', 'Modiin'],
    'הוד השרון': ['הוד-השרון', 'Hod Hasharon'],
    'גבעתיים': ['Givatayim'],
    'קרית גת': ['ק. גת', 'קרית-גת', 'Kiryat Gat'],
    'קרית אתא': ['ק. אתא', 'Kiryat Ata'],
    'קרית אונו': ['ק. אונו', 'Kiryat Ono'],
    'אילת': ['Eilat'],
    'נס ציונה': ['נס-ציונה', 'Ness Ziona'],
    'ראש העין': ['Rosh HaAyin'],
    'בית שמש': ['Beit Shemesh'],
    'אור יהודה': ['Or Yehuda'],
    'יהוד-מונוסון': ['יהוד', 'Yehud'],
    'נוף הגליל': ['נצרת עילית'],
}


def load(path):
    if path.endswith('.csv'):
        with open(path, encoding='utf-8-sig') as f:
            rows = list(csv.DictReader(f))
    else:
        data = json.load(open(path, encoding='utf-8'))
        if isinstance(data, dict) and 'result' in data:
            rows = data['result']['records']
        elif isinstance(data, dict):  # ILGen format {city: [streets]}
            return {c: list(s) for c, s in data.items()}
        else:
            rows = data
    out = {}
    for r in rows:
        keys = {k.strip().replace('_', ' '): v for k, v in r.items()}
        city = re.sub(r'\s+', ' ', (keys.get('שם ישוב') or '').strip())
        street = re.sub(r'\s+', ' ', (keys.get('שם רחוב') or '').strip())
        if not city:
            continue
        out.setdefault(city, set())  # every locality, even villages without a street list
        if street and street != city:
            out[city].add(street)
    return {c: sorted(s) for c, s in out.items()}


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    src = sys.argv[1]
    plugin = sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    data = load(src)

    out_dir = os.path.join(plugin, 'data')
    streets_dir = os.path.join(out_dir, 'streets')
    os.makedirs(streets_dir, exist_ok=True)

    cities = []
    for i, name in enumerate(sorted(data), start=1):
        streets = sorted(set(data[name]))
        weight = POPULATION.get(name, round(len(streets) / 100, 2))
        cities.append({'i': i, 'n': name, 'a': ALIASES.get(name, []), 'w': weight})
        with open(os.path.join(streets_dir, f'{i}.json'), 'w', encoding='utf-8') as f:
            json.dump(streets, f, ensure_ascii=False, separators=(',', ':'))

    missing = [k for k in ALIASES if k not in data]
    with open(os.path.join(out_dir, 'cities.json'), 'w', encoding='utf-8') as f:
        json.dump(cities, f, ensure_ascii=False, separators=(',', ':'))
    print(f'{len(cities)} localities, {sum(len(v) for v in data.values())} streets written to {out_dir}')
    if missing:
        print('WARNING: aliases for unknown cities:', ', '.join(missing))


if __name__ == '__main__':
    main()
