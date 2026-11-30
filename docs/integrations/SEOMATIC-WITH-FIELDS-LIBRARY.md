# SEOmatic with Fields Library

SEO belongs to SEOmatic. Fields Library prints no SEO tag of its own and leaves the page's head to SEOmatic. A Fields Library site is ready for it: install SEOmatic, configure it as on any Craft site, and nothing of ours gets in its way.

This guide is for whoever sets up the site. The full study of SEOmatic, with its sources, is `SEOMATIC.md` beside it.

## 1. What Fields Library does for SEOmatic

- **Pages have a title.** The page entry type `fl_engine_module` has a title field. SEOmatic's default SEO title is the entry's title, and its WebPage name and breadcrumbs use it too.
- **One `<title>`.** The site layout prints its own `<title>` and description only when SEOmatic is absent (`{% if seomatic is not defined %}`), so with SEOmatic the title is SEOmatic's alone.
- **Nothing to turn off.** Our templates print no meta description, Open Graph, Twitter card, JSON-LD, robots, canonical or sitemap, and they use no `{% cache %}` tag, which SEOmatic cannot work through.
- **The preset editor's preview stays clean.** SEOmatic adds nothing to it.
- **Our install never carries another plugin's field.** When a site adds SEOmatic's SEO Settings field to our page entry types, that field stays the site's. Fields Library's own install bundle holds only Craft's and its own field types, so a new site without SEOmatic installs as before.

## 2. Setting SEOmatic up on a Fields Library site

1. **Install it.** Run `composer require nystudio107/craft-seomatic`, then `php craft plugin/install seomatic`.
   - Tested with SEOmatic 5.1.22, Craft 5.11.5.1 and PHP 8.5.
   - Craft stores a plugin's license key in Project Config. Keep it out of git with an environment variable, which the plugin's license field in Settings → Plugins accepts.
2. **Give the pages an SEO tab.** Add SEOmatic's SEO Settings field to the page entry types (`fl_engine_module`, and `fl_post` for posts) in a tab of its own.
   - Enable the General tab with the fields your editors need.
   - Field changes go through a migration. This site's `migrations/m261030_000002_seo_tab.php` is an example: all twelve General fields, and the X (Twitter), Facebook and Sitemap tabs left off.
3. **Content SEO, for each page section.**
   - **Title:** keep the default, From Field → Title.
   - **Description and image:** the editor writes them in the SEO tab, and Global SEO gives the fallback.
   - **Why not SEOmatic's automatic sources:** a page's content sits in nested blocks (page → sections → modules), and those sources do not reach it. The text pickers offer only Title and the whole Sections Matrix, the image pickers nothing, and a summary of the Sections Matrix skips the heroes, CTAs and section titles, which sit in Content Blocks inside its entries.
4. **Global SEO.** Set a fallback description and image, and the site name's position.
5. **Site Settings.** Fill the identity in SEOmatic: Organization or LocalBusiness, name, logo, address and social profiles.
   - The `fl_company` global stays for the site's own templates (the footer's logo and social links).
   - The two records are kept apart by choice (owner, 2026-10-30).
6. **Sections that must not be indexed** (test or demo pages): in their Content SEO, set Robots to exactly `none` and turn the sitemap off.
   - SEOmatic's sitemap code leaves out a section whose robots value is exactly `none` or `noindex` (`SEOMATIC.md` P5, read in its source). A combined value such as `noindex,nofollow` was not tested, so use `none`.
7. **Environments.** Outside the `live` environment SEOmatic keeps the site out of search by itself: `robots: none`, an `X-Robots-Tag` header, a robots.txt that disallows everything, no canonical and no tracking scripts.
   - Do not add a `web/robots.txt`: a real file takes the place of SEOmatic's.

## 3. What it costs

On this site SEOmatic adds 7 database statements to each page (measured on 2026-10-30 with `P-performance`). Server time, page weight, LCP and CLS barely move.

## 4. Verified on the reference site (2026-10-30)

| Check | Result |
|---|---|
| SEOmatic 5.1.22 installs on Craft 5.11.5.1 and PHP 8.5 | no error, no Twig deprecation |
| `<title>` per page | one: «base-project \| ENGINE» (prefixed with 🚧 in dev) |
| JSON-LD `WebPage` name and breadcrumbs | named after each page |
| Without SEOmatic (plugin disabled) | the layout's own `<title>` returns; no stray tag |
| The pages' `<main>` | byte-identical before and after |
| A page's edit screen | Title, then the SEO tab with the twelve General fields; no console error |
| The preset editor's preview frame | no SEOmatic tag |
| Demo sections with robots `none` and the sitemap off | out of the sitemap index |
| `fields-library/install/plan`, `presets/install --dry-run`, `css/export --dry-run` | clean |
| The install bundle | page title in, SEOmatic's field out, no empty tab (`tests/Install/ContentModelTest.php`) |
| Pest, the read-only browser suite and `P-performance` | pass |
