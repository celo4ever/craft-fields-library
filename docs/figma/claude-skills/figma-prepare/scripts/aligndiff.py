"""Compare a screenshot with a region of another: orig[x, y] against copy[x + ox + dx, y + dy] over the shared box.
Prints the differing pixel count (max channel delta > 24) at dx = dy = 0 and at the best shift within ±2 px.
Usage: aligndiff.py <orig.png> <copy.png> <ox> [<oy>]"""
import sys
sys.path.insert(0, __file__.rsplit('/', 1)[0])
from pngdiff import load

a, b, ox = sys.argv[1], sys.argv[2], int(sys.argv[3])
oy = int(sys.argv[4]) if len(sys.argv) > 4 else 0
w1, h1, b1, r1 = load(a); w2, h2, b2, r2 = load(b)
P = lambda r, bpp, x, y: r[y][x * bpp:x * bpp + 3]

def count(dx, dy, box=False):
    n, xs, ys = 0, [], []
    for y in range(2, h1 - 2):
        yy = y + oy + dy
        if not 0 <= yy < h2: continue
        for x in range(2, w1 - 2):
            xx = x + ox + dx
            if not 0 <= xx < w2: continue
            p, q = P(r1, b1, x, y), P(r2, b2, xx, yy)
            if max(abs(p[i] - q[i]) for i in range(3)) > 24:
                n += 1
                if box: xs.append(x); ys.append(y)
    return (n, (min(xs), max(xs), min(ys), max(ys)) if xs else None) if box else n

base = count(0, 0, True)
best = min((count(dx, dy), dx, dy) for dx in range(-2, 3) for dy in range(-2, 3))
print(f'{a.rsplit("/", 1)[-1]} {w1}x{h1} vs {w2}x{h2} @{ox},{oy}: {base[0]} px ({100 * base[0] / (w1 * h1):.3f}%) box {base[1]}; best {best[0]} px at dx {best[1]} dy {best[2]}')
