"""Compare two tall screenshots band by band: for each band of the first, the best vertical shift (±N px) in the second, and the pixels still differing there.
Usage: banddiff.py <orig.png> <copy.png> [band=200] [shift=4]"""
import sys
sys.path.insert(0, __file__.rsplit('/', 1)[0])
from pngdiff import load
a, b = sys.argv[1], sys.argv[2]
band = int(sys.argv[3]) if len(sys.argv) > 3 else 200
S = int(sys.argv[4]) if len(sys.argv) > 4 else 4
w1, h1, b1, r1 = load(a); w2, h2, b2, r2 = load(b)
# Flattened on white: a REST render is transparent where a frame paints no fill, and transparent reads as black.
L = lambda r, bpp, w: [sum(r[x*bpp:x*bpp+3]) if bpp == 3 else round(sum(r[x*4:x*4+3]) * r[x*4+3] / 255 + 765 * (1 - r[x*4+3] / 255)) for x in range(w)]
A = [L(r, b1, w1) for r in r1]; B = [L(r, b2, w2) for r in r2]
w = min(w1, w2)
prev = 0
for y0 in range(0, h1, band):
    best = None
    for dy in sorted(range(prev - S, prev + S + 1), key=lambda d: abs(d - prev)):
        n = 0
        for y in range(y0, min(y0 + band, h1)):
            yy = y + dy
            if not 0 <= yy < h2: n += w; continue
            ra, rb = A[y], B[yy]
            n += sum(1 for x in range(0, w, 2) if abs(ra[x] - rb[x]) > 72)
        if best is None or n < best[0]: best = (n, dy)
    prev = best[1]
    flag = '' if best[0] < 50 else '  <<'
    print(f'y {y0:5d}: shift {best[1]:+d}  diff {best[0]}{flag}')
