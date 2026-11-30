// Fields Library's guard for the site build (Vite). Vite resolves every url() of the site's CSS on the build host and
// inlines or emits the file it names, so a class compiled from scanned text, or a declaration of the brand CSS, that
// names another file (the site's .env) would publish it in web/dist. Whatever names the file and however it
// resolves, what the build publishes says what it read: an inlined file's data: URI carries the type of its
// extension, an emitted one keeps its extension. Plain ES module with no package imports.

// The build's own output, and what a stylesheet may carry: images and fonts. The build's JS is always its chunks, so
// a JS file among its assets is one a url() named, and a source map belongs to a file the build made.
const CODE = /\.(?:css|map)$/i;
const SCRIPT = /\.m?js$/i;
const MEDIA = /\.(?:avif|bmp|gif|ico|jpe?g|png|svg|webp|eot|otf|ttf|woff2?)$/i;
const DATA_TYPE = /url\(\s*['"]?data:([^;,'")\s]*)/gi;

/**
 * @pre Used as a plugin of the site's Vite build.
 * @post The build fails before it writes anything, naming the file, when a CSS file of its bundle inlines a data:
 *       URI whose type is not an image or a font, or the bundle holds a file that is not the build's JS chunks, its
 *       CSS or the source maps of what it made, its manifest, an image or a font.
 * @returns {import('vite').Plugin}
 */
export function publishedAssets() {
  let manifest = null;

  return {
    name: 'fields-library:published-assets',
    apply: 'build',
    enforce: 'post',
    configResolved(config) {
      const option = config.build.manifest;
      manifest = option === true ? '.vite/manifest.json' : typeof option === 'string' ? option : null;
    },
    generateBundle(_options, bundle) {
      for (const file of Object.values(bundle)) {
        if (file.type === 'chunk' || file.fileName === manifest) {
          continue;
        }
        const source = file.originalFileNames?.length ? ` (from ${file.originalFileNames.join(', ')})` : '';
        if (SCRIPT.test(file.fileName)) {
          this.error(`${file.fileName}${source} is a JS file a url() of the CSS emitted: the build's own JS is its chunks, and the site build publishes nothing else.`);
        }
        if (file.fileName.endsWith('.map') && !(file.fileName.slice(0, -4) in bundle)) {
          this.error(`${file.fileName} is a source map of nothing the build made: a url() of the CSS names another file, and the site build publishes nothing else.`);
        }
        if (!CODE.test(file.fileName) && !MEDIA.test(file.fileName)) {
          this.error(`${file.fileName}${source} is no image or font: a url() of the CSS names another file, and the site build publishes nothing else.`);
        }
        if (file.fileName.endsWith('.css')) {
          const css = typeof file.source === 'string' ? file.source : new TextDecoder().decode(file.source);
          for (const [, type] of css.matchAll(DATA_TYPE)) {
            if (!/^(?:image|font)\//i.test(type)) {
              this.error(`${file.fileName} inlines a ${type || 'typeless'} data: URI: a url() of the CSS names a file that is no image or font, and the site build publishes nothing else.`);
            }
          }
        }
      }
    },
  };
}
