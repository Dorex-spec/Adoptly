import zipfile, xml.etree.ElementTree as ET

xlsx = r'c:\xampp\htdocs\Pet project, Webdev\Adoptly_Pets_Categorized.xlsx'
ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}

with zipfile.ZipFile(xlsx, 'r') as z:
    print("Files inside xlsx:", z.namelist())
    shared = []
    if 'xl/sharedStrings.xml' in z.namelist():
        sroot = ET.fromstring(z.read('xl/sharedStrings.xml'))
        for si in sroot.findall('s:si', ns):
            texts = [t.text or '' for t in si.iter('{http://schemas.openxmlformats.org/spreadsheetml/2006/main}t')]
            shared.append(''.join(texts))
    print(f"Shared strings count: {len(shared)}")

    wb = ET.fromstring(z.read('xl/workbook.xml'))
    sheets = []
    for sh in wb.findall('.//s:sheet', ns):
        sheets.append((sh.attrib.get('name'), sh.attrib.get('sheetId')))
    print("Sheets in workbook:", sheets)

    # Read each sheet
    sheet_files = sorted([n for n in z.namelist() if n.startswith('xl/worksheets/sheet') and n.endswith('.xml')])
    for sf in sheet_files:
        print(f"\n=== {sf} ===")
        root = ET.fromstring(z.read(sf))
        rows = []
        for row in root.findall('.//s:row', ns):
            vals = []
            for c in row.findall('s:c', ns):
                t_attr = c.attrib.get('t', '')
                if t_attr == 's':
                    v = c.find('s:v', ns)
                    idx = int(v.text) if v is not None and v.text is not None else -1
                    vals.append(shared[idx] if 0 <= idx < len(shared) else '')
                elif t_attr == 'inlineStr':
                    texts = [t.text or '' for t in c.iter('{http://schemas.openxmlformats.org/spreadsheetml/2006/main}t')]
                    vals.append(''.join(texts))
                else:
                    v = c.find('s:v', ns)
                    vals.append(v.text if v is not None and v.text is not None else '')
            if any(x != '' for x in vals):
                rows.append(vals)
        print(f"Non-empty rows: {len(rows)}")
        for i, r in enumerate(rows[:15]):
            print(f"  Row {i}: {r}")
