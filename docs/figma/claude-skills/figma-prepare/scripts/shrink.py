"""Downscale a PNG by an integer factor (box average, alpha flattened on white).
Usage: shrink.py <in.png> <out.png> <factor>"""
import struct, sys, zlib
sys.path.insert(0, __file__.rsplit('/', 1)[0])
from pngdiff import load

src, dst, k = sys.argv[1], sys.argv[2], int(sys.argv[3])
w, h, bpp, rows = load(src)
W, H = w // k, h // k
out = []
for Y in range(H):
    line = bytearray()
    for X in range(W):
        acc = [0, 0, 0]
        for dy in range(k):
            r = rows[Y * k + dy]
            for dx in range(k):
                p = r[(X * k + dx) * bpp:(X * k + dx) * bpp + bpp]
                a = p[3] / 255 if bpp == 4 else 1
                for c in range(3):
                    acc[c] += p[c] * a + 255 * (1 - a)
        line += bytes(round(v / (k * k)) for v in acc)
    out.append(line)
raw = b''.join(b'\x00' + bytes(r) for r in out)
def chunk(t, d): return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
open(dst, 'wb').write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', W, H, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw, 6)) + chunk(b'IEND', b''))
print(dst, W, H)
