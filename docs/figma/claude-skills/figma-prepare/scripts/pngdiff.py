"""Compare two PNG screenshots: count differing pixels (max channel delta > 24) and their bounding box.
Usage: pngdiff.py <a.png>,<b.png> [<c.png>,<d.png> ...]  (pure Python, no dependencies; RGB or RGBA PNGs)"""
import struct, sys, zlib

def load(path):
    data = open(path, 'rb').read()
    assert data[:8] == b'\x89PNG\r\n\x1a\n', path
    i, idat = 8, b''
    while i < len(data):
        n = struct.unpack('>I', data[i:i + 4])[0]; t = data[i + 4:i + 8]; c = data[i + 8:i + 8 + n]
        if t == b'IHDR':
            w, h, _, ct = struct.unpack('>IIBB', c[:10])
        if t == b'IDAT':
            idat += c
        i += 12 + n
    raw = zlib.decompress(idat); bpp = {2: 3, 6: 4}[ct]; stride = w * bpp
    rows, prev, k = [], bytearray(stride), 0
    for _ in range(h):
        f = raw[k]; k += 1; line = bytearray(raw[k:k + stride]); k += stride
        for x in range(stride):
            a = line[x - bpp] if x >= bpp else 0; b = prev[x]; c = prev[x - bpp] if x >= bpp else 0
            if f == 1: line[x] = (line[x] + a) & 255
            elif f == 2: line[x] = (line[x] + b) & 255
            elif f == 3: line[x] = (line[x] + ((a + b) >> 1)) & 255
            elif f == 4:
                pa, pb, pc = abs(b - c), abs(a - c), abs(a + b - 2 * c)
                line[x] = (line[x] + (a if pa <= pb and pa <= pc else (b if pb <= pc else c))) & 255
        rows.append(line); prev = line
    return w, h, bpp, rows

def diff(a, b):
    w1, h1, b1, r1 = load(a); w2, h2, b2, r2 = load(b)
    if (w1, h1) != (w2, h2):
        return f'size differs {w1}x{h1} vs {w2}x{h2}'
    xs, ys = [], []
    for y in range(h1):
        for x in range(w1):
            p, q = r1[y][x * b1:x * b1 + 3], r2[y][x * b2:x * b2 + 3]
            if max(abs(p[i] - q[i]) for i in range(3)) > 24:
                xs.append(x); ys.append(y)
    if not xs:
        return 'identical'
    return f'{len(xs)} px differ ({100 * len(xs) / (w1 * h1):.3f}%), box x {min(xs)}-{max(xs)} y {min(ys)}-{max(ys)}'

if __name__ == '__main__':
    for pair in sys.argv[1:]:
        a, b = pair.split(',')
        print(pair, '→', diff(a, b))
