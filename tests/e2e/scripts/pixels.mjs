// How two captures compare, pixel by pixel: the one comparison look-diff.mjs and animation-bench.mjs share.

// Pre:  page is an open page; a and b are PNG images (their bytes); tolerance is how far a channel may differ (0-255)
//       and the pixel still count as the same (0: exact; a few units let anti-aliasing through)
// Post: returns the number of pixels whose colour differs by more than tolerance in any channel, or -1 when the images
//       differ in size
export async function pixelsApart(page, a, b, tolerance = 0) {
  const [ua, ub] = [a, b].map((png) => `data:image/png;base64,${Buffer.from(png).toString('base64')}`);
  return page.evaluate(async ([srcA, srcB, tol]) => {
    const load = (src) => new Promise((resolve) => { const i = new Image(); i.onload = () => resolve(i); i.src = src; });
    const [ia, ib] = await Promise.all([load(srcA), load(srcB)]);
    if (ia.width !== ib.width || ia.height !== ib.height) return -1;
    const data = (img) => {
      const c = new OffscreenCanvas(img.width, img.height);
      const ctx = c.getContext('2d');
      ctx.drawImage(img, 0, 0);
      return ctx.getImageData(0, 0, img.width, img.height).data;
    };
    const [da, db] = [data(ia), data(ib)];
    let n = 0;
    for (let i = 0; i < da.length; i += 4) {
      if (Math.abs(da[i] - db[i]) > tol || Math.abs(da[i + 1] - db[i + 1]) > tol || Math.abs(da[i + 2] - db[i + 2]) > tol || Math.abs(da[i + 3] - db[i + 3]) > tol) n++;
    }
    return n;
  }, [ua, ub, tolerance]);
}
