import zipfile, xml.etree.ElementTree as ET, json, re

xlsx = r'c:\xampp\htdocs\Pet project, Webdev\Adoptly_Pets_Categorized.xlsx'
ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}

with zipfile.ZipFile(xlsx, 'r') as z:
    root = ET.fromstring(z.read('xl/worksheets/sheet2.xml'))

rows = []
for row in root.findall('.//s:row', ns):
    vals = []
    for c in row.findall('s:c', ns):
        t_attr = c.attrib.get('t', '')
        if t_attr == 'inlineStr':
            texts = [t.text or '' for t in c.iter('{http://schemas.openxmlformats.org/spreadsheetml/2006/main}t')]
            vals.append(''.join(texts))
        else:
            v = c.find('s:v', ns)
            vals.append(v.text if v is not None and v.text is not None else '')
    if any(x != '' for x in vals):
        rows.append(vals)

header = rows[2]
print("Header:", header)
excel_pets = {}
for r in rows[3:]:
    num, name, ptype, breed, age, stage, size, color = r[:8]
    excel_pets[name.lower()] = {
        'name': name, 'type': ptype, 'breed': breed,
        'age': age, 'stage': stage, 'size': size, 'color': color
    }

print(f"Total Excel pets: {len(excel_pets)}")

# Compare against Html/Browse_page.html FALLBACK_PETS
with open('Html/Browse_page.html', 'r', encoding='utf-8') as f:
    bh = f.read()
m = re.search(r'window\.FALLBACK_PETS\s*=\s*(\[.*?\]);', bh)
fb_pets = json.loads(m.group(1))
print(f"Total Browse_page.html FALLBACK_PETS: {len(fb_pets)}")

diffs_fb = []
for p in fb_pets:
    k = p['name'].lower()
    if k not in excel_pets:
        diffs_fb.append(f"MISSING IN EXCEL: {p['name']}")
        continue
    ex = excel_pets[k]
    d = []
    if p['type'].lower() != ex['type'].lower(): d.append(f"type: {p['type']} vs {ex['type']}")
    if p['breed'] != ex['breed']: d.append(f"breed: {p['breed']} vs {ex['breed']}")
    if p['age'] != ex['age']: d.append(f"age: {p['age']} vs {ex['age']}")
    if p['size'].lower() != ex['size'].lower(): d.append(f"size: {p['size']} vs {ex['size']}")
    if p['color'].lower() != ex['color'].lower(): d.append(f"color: {p['color']} vs {ex['color']}")
    if d:
        diffs_fb.append(f"{p['name']}: " + ", ".join(d))

print(f"FALLBACK_PETS diffs ({len(diffs_fb)}):", diffs_fb[:20])

# Compare against Html/index.html #browse cards
with open('Html/index.html', 'r', encoding='utf-8') as f:
    idx_html = f.read()

articles = re.findall(r'<article data-species="([^"]+)"[\s\S]*?<h3[^>]*>([^<]+)</h3>[\s\S]*?🐾</span>\s*([^<]+)</p>[\s\S]*?<span>🎂\s*([^<]+)</span>\s*<span>([^<]+)</span>', idx_html)
print(f"\nHtml/index.html cards: {len(articles)}")
for sp, name, breed_text, age_text, gender_text in articles:
    k = name.strip().lower()
    ex = excel_pets.get(k)
    if not ex:
        print(f"  [NOT IN EXCEL] {name.strip()} (species={sp}, breed={breed_text.strip()}, age={age_text.strip()})")
    else:
        print(f"  [IN EXCEL] {name.strip():12} | HTML: sp={sp}, breed={breed_text.strip()}, age={age_text.strip()} || EXCEL: type={ex['type']}, breed={ex['breed']}, age={ex['age']}, stage={ex['stage']}, size={ex['size']}, color={ex['color']}")
