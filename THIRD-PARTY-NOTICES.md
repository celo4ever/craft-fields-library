# Third-party notices

Fields Library is commercial software under the Craft License ([LICENSE.md](LICENSE.md)). It carries a few open-source
packages and loads some files from the internet. This file lists them with their licences.

## Carried in the plugin

| Package | Version | Licence | Where |
|---|---|---|---|
| Vue (`@vue/reactivity`, `@vue/runtime-core`, `@vue/runtime-dom`, `@vue/shared`) | 3.5.46 | MIT | built into the control panel's editor, `src/assetbundles/editor/` |
| Pinia | 4.1.0 | MIT | built into the editor |
| axe-core | 4.14.1 | MPL-2.0 | `src/assetbundles/editor/assets/axe.min.js`, unmodified, for the Brand page's contrast check |
| Tailwind CSS's browser build (`@tailwindcss/browser`) | 4.3.5 | MIT | `src/assetbundles/editor/assets/tailwindcss-browser.js`, unmodified, which the preset editor's preview loads to style a preset's classes before the site's build has them |
| @capsizecss/metrics | 4.5.0 | MIT | its font metrics, as data, in `src/brand/font-metrics.json`, for the Brand fonts' fallbacks |
| bootstrap-icons | 1.13.2 | MIT | the social networks' icons, as data, in `src/social/networks.json`, which a footer draws for a social link; the testimonial cards' quote (`quote`) and stars (`star-fill`), in `src/components/testimonials-card/templates/` |

The licence of each package built into the editor, Vue, Pinia and axe-core, is in
[`src/assetbundles/editor/LICENSES.md`](src/assetbundles/editor/LICENSES.md), which the editor's build writes.

axe-core is © Deque Systems, Inc., under the Mozilla Public License 2.0. Its source code is at
<https://github.com/dequelabs/axe-core/tree/v4.14.1>.

The font metrics come from @capsizecss/metrics (<https://github.com/seek-oss/capsize>), under this licence:

```
MIT License

Copyright (c) 2021 SEEK

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

The preview's Tailwind browser build comes from @tailwindcss/browser (<https://github.com/tailwindlabs/tailwindcss>), under this licence:

```
MIT License

Copyright (c) Tailwind Labs, Inc.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

The social networks' icons and the testimonial cards' quote and stars come from bootstrap-icons (<https://github.com/twbs/icons>), under this licence:

```
The MIT License (MIT)

Copyright (c) 2019-2024 The Bootstrap Authors

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

## Loaded from the internet

| What | Licence | Where |
|---|---|---|
| The Brand's Google fonts, from fonts.googleapis.com | each font's own (SIL Open Font License for most) | the site's pages and the control panel, when the Brand uses a Google font |
