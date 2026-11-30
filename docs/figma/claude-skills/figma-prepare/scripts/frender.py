"""Render Figma nodes to PNG through the REST images API (read-only), at scale 1.

The token is never printed. It comes from the FIGMA_TOKEN environment variable, else from the first .env
holding FIGMA_TOKEN found from the current directory upwards, else from --env <path>.

Usage: frender.py [--env <path>] <fileKey> <outdir> <prefix> <nodeId> [<nodeId> ...]
       → <outdir>/<prefix>-<nodeId with ':' as '-'>.png
Pass node ids as separate arguments (zsh does not split an unquoted $VAR)."""
import json, os, re, sys, urllib.error, urllib.parse, urllib.request

args = sys.argv[1:]
env_path = None
if args[:1] == ['--env']:
    env_path, args = args[1], args[2:]


def token():
    if os.environ.get('FIGMA_TOKEN'):
        return os.environ['FIGMA_TOKEN']
    paths = [env_path] if env_path else []
    d = os.getcwd()
    while True:
        paths.append(os.path.join(d, '.env'))
        if os.path.dirname(d) == d:
            break
        d = os.path.dirname(d)
    for p in paths:
        if p and os.path.isfile(p):
            m = re.search(r'^FIGMA_TOKEN=["\']?([^"\'\n]+)', open(p).read(), re.M)
            if m:
                return m.group(1)
    sys.exit('No FIGMA_TOKEN: set it in the environment or pass --env <path to .env>.')


key, outdir, prefix, ids = args[0], args[1], args[2], args[3:]
os.makedirs(outdir, exist_ok=True)
url = f'https://api.figma.com/v1/images/{key}?format=png&scale=1&ids=' + urllib.parse.quote(','.join(ids), safe=':,')
try:
    data = json.load(urllib.request.urlopen(urllib.request.Request(url, headers={'X-Figma-Token': token()}), timeout=180))
except urllib.error.HTTPError as e:
    sys.exit(f'HTTP {e.code}: {e.read()[:300]!r}')
for nid, src in data.get('images', {}).items():
    path = os.path.join(outdir, f"{prefix}-{nid.replace(':', '-')}.png")
    if src is None:
        print(nid, 'no image')
        continue
    urllib.request.urlretrieve(src, path)
    print(nid, '→', path)
if data.get('err'):
    print('error:', data['err'])
