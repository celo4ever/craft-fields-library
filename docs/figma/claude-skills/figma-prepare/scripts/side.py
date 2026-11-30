"""Place PNGs side by side on a grey canvas (alpha flattened on white), top-aligned with a 24 px gap.
Usage: side.py <out.png> <a.png> <b.png> [...]"""
import struct, sys, zlib
sys.path.insert(0, __file__.rsplit('/', 1)[0])
from pngdiff import load

out, paths = sys.argv[1], sys.argv[2:]
imgs = [load(p) for p in paths]
gap = 24
W = sum(i[0] for i in imgs) + gap * (len(imgs) + 1)
H = max(i[1] for i in imgs) + 2 * gap
canvas = [bytearray([226, 229, 233] * W) for _ in range(H)]
x0 = gap
for w, h, bpp, rows in imgs:
    for y in range(h):
        line = canvas[y + gap]
        for x in range(w):
            p = rows[y][x * bpp:x * bpp + bpp]
            a = p[3] / 255 if bpp == 4 else 1
            for c in range(3):
                line[(x0 + x) * 3 + c] = round(p[c] * a + 255 * (1 - a))
    x0 += w + gap
raw = b''.join(b'\x00' + bytes(r) for r in canvas)
def chunk(t, d): return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
open(out, 'wb').write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', W, H, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw, 6)) + chunk(b'IEND', b''))
print(out, W, H)
