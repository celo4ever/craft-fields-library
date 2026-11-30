"""Packs blocks of live-page-extract.mjs's tree with live-page-build.js into one use_figma script (references/live-page.md).

Usage: live-page-pack.py <out dir> <width> <page id> <version frame id> <Font Size mode> <block indexes, e.g. 0,1,2> [names]
Writes <out dir>/code-<width>-<indexes>.js and prints its length: keep it under use_figma's 50,000 characters.
"""
import json, os, re, sys
from collections import Counter
L, W, page, wrapper, mode = sys.argv[1:6]
idx = [int(x) for x in sys.argv[6].split(',')]
d = json.load(open(f'{L}/tree-{W}.json'))
NAMES = sys.argv[7].split(',') if len(sys.argv) > 7 else [f'Block {s["i"] + 1}' for s in d['sections']]
fonts = Counter()
def count(n):
    if n.get('t') == 't' and n.get('ff'): fonts[n['ff']] += 1
    for k in n.get('k', []): count(k)
for s in d['sections']: count(s['tree'])
FONT = fonts.most_common(1)[0][0] if fonts else 'Inter'
def slim(n):
    n.pop('n', None)
    for k, v in (('abs', False), ('it', False), ('u', False), ('ff', FONT), ('tt', 'none'), ('wrap', False), ('cgap', 0), ('al', 'start'), ('al', 'left')):
        if n.get(k) == v: n.pop(k)
    if 'sh' in n and not re.search(r'rgba?\([^)]*,\s*(0?\.\d*[1-9]|1)\)|rgb\(', n['sh']): n.pop('sh')
    if not n.get('abs'):
        n.pop('x', None); n.pop('y', None)
    if n.get('t') == 'v': n['svg'] = re.sub(r'>\s+<', '><', re.sub(r'\s+', ' ', n['svg'])).replace(' aria-hidden="true"', '')
    if n.get('t') == 't':
        n['runs'] = [r for r in n.get('runs', []) if r.get('cls') and 'fl-mark-' in r['cls'] or (r.get('c') and n.get('c') and r['c'] != n['c']) or r.get('wt') != n.get('wt') or r.get('fs') != n.get('fs')]
        for r in n['runs']:
            for k in ('it', 'u'): r.pop(k, None)
            if r.get('fs') == n.get('fs'): r.pop('fs', None)
            if r.get('cls') and 'fl-mark-' not in r['cls']: r.pop('cls')
        if not n['runs']: n.pop('runs')
    for k in n.get('k', []): slim(k)
    return n
spec = {'page': page, 'wrapper': wrapper, 'mode': mode, 'font': FONT, 'sections': [{'name': NAMES[i], 'tree': slim(d['sections'][i]['tree'])} for i in idx]}
code = 'const SPEC = ' + json.dumps(spec, separators=(',', ':'), ensure_ascii=False) + ';\n' + open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'live-page-build.js')).read()
open(f'{L}/code-{W}-{sys.argv[6].replace(",", "_")}.js', 'w').write(code)
print(len(code))
