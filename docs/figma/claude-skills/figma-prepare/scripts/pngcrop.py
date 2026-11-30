"""Write a PNG with the same box cropped from two screenshots, stacked (top: first, bottom: second), and list diff clusters by row band.
Usage: pngcrop.py <a.png> <b.png> <out.png> <x0> <y0> <x1> <y1>"""
import struct, sys, zlib
sys.path.insert(0, __file__.rsplit('/', 1)[0])
from pngdiff import load

def save(path, w, h, rows):
    raw = b''.join(b'\x00' + bytes(r) for r in rows)
    def chunk(t, d): return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    open(path, 'wb').write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw, 9)) + chunk(b'IEND', b''))

a, b, out, x0, y0, x1, y1 = sys.argv[1], sys.argv[2], sys.argv[3], *map(int, sys.argv[4:8])
w1, h1, b1, r1 = load(a); w2, h2, b2, r2 = load(b)
rows = []
for r, bpp in ((r1, b1), (r2, b2)):
    for y in range(y0, y1):
        line = bytearray()
        for x in range(x0, x1):
            line += r[y][x * bpp:x * bpp + 3]
        rows.append(line)
save(out, x1 - x0, 2 * (y1 - y0), rows)
bands = {}
for y in range(h1):
    for x in range(w1):
        p, q = r1[y][x * b1:x * b1 + 3], r2[y][x * b2:x * b2 + 3]
        if max(abs(p[i] - q[i]) for i in range(3)) > 24:
            bands.setdefault(y // 20 * 20, []).append(x)
for y in sorted(bands):
    xs = bands[y]; print(f'y {y}-{y + 19}: {len(xs)} px, x {min(xs)}-{max(xs)}')
