import zipfile, xml.etree.ElementTree as ET
from collections import defaultdict

xlsx = r'c:\xampp\htdocs\Pet project, Webdev\Adoptly_Pets_Categorized.xlsx'
ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}

with zipfile.ZipFile(xlsx, 'r') as z:
    root = ET.fromstring(z.read('xl/worksheets/sheet2.xml'))

rows = []
for row in root.findall('.//s:row', ns):
    vals = []
    for c in row.findall('s:c', ns):
        if c.attrib.get('t', '') == 'inlineStr':
            vals.append(''.join(t.text or '' for t in c.iter('{http://schemas.openxmlformats.org/spreadsheetml/2006/main}t')))
        else:
            v = c.find('s:v', ns)
            vals.append(v.text if v is not None and v.text is not None else '')
    if any(x != '' for x in vals):
        rows.append(vals)

pets = rows[3:]
print(f"Total pets in sheet2: {len(pets)}")

by_type = defaultdict(list)
breeds_by_type = defaultdict(set)
ages = set()
stages = set()
sizes = set()
colors = set()

for num, name, ptype, breed, age, stage, size, color in pets:
    by_type[ptype].append((name, breed, age, stage, size, color))
    breeds_by_type[ptype].add(breed)
    ages.add(age)
    stages.add(stage)
    sizes.add(size)
    colors.add(color)

for ptype in sorted(by_type.keys()):
    print(f"\n{ptype} ({len(by_type[ptype])}):")
    print("  Breeds:", sorted(breeds_by_type[ptype]))

print("\nDistinct Ages:", sorted(ages))
print("Distinct Life Stages:", sorted(stages))
print("Distinct Sizes:", sorted(sizes))
print("Distinct Colors:", sorted(colors))
