# SEOmatic

Fields Library builds pages. It doesn't do SEO, and it doesn't try to. On a site that needs SEO, SEOmatic does that job, and the two work side by side without stepping on each other.

## Who does what

[SEOmatic](https://plugins.craftcms.com/seomatic) owns your site's SEO, which covers the page title, the meta description, social sharing cards, structured data, robots, canonical URLs and sitemaps. Fields Library builds the pages and prints none of those tags, so there's nothing to turn off.

What Fields Library does is make sure SEOmatic has what it needs:

- **Every page has a title.** The **Page** entry type has a **Title** field. SEOmatic's default SEO title is the entry's title, and its breadcrumbs and structured data name the page after it.
- **No template caching.** The library's templates use no `{% cache %}` tag, which SEOmatic can't work through.
- **The preset editor's preview stays clean.** SEOmatic adds nothing to it.
- **Your SEO field is yours.** Fields Library's own setup holds only Craft's fields and its own, so a site without SEOmatic installs as before, and the SEO field you add to its entry types stays your site's own.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft` and `ddev composer`.

## One title per page

SEOmatic prints the page's `<title>` itself, so a layout that prints its own ends up with two. Print yours only when SEOmatic isn't installed:

```twig
{% if seomatic is not defined %}
  <title>{% block title %}{{ siteName }}{% endblock %}</title>
{% endif %}
```

The `templates/_layout.twig` file that the `php craft fields-library/install/frontend` command writes prints a `<title>` of its own, so wrap it as above when you add SEOmatic. If SEOmatic is ever turned off, the layout's own title comes back.

## Set SEOmatic up

1. Install it:

   ```bash
   composer require nystudio107/craft-seomatic
   php craft plugin/install seomatic
   ```

   Craft stores a plugin's licence key in Project Config. To keep it out of git, enter an environment variable in the plugin's licence field in **Settings › Plugins**.
2. Give your pages an SEO tab. Create a field of SEOmatic's **SEO Settings** type, turn on its **General** tab with the fields your editors need, and add it in a tab of its own to the **Page** and **Post** entry types (**Settings › Entry Types**).
3. In SEOmatic's **Content SEO**, for each section (**Home**, **Pages**, **Posts** and your own):
   - **Title:** keep the default, **From Field** › **Title**.
   - **Description and image:** editors write them in the page's SEO tab. **Global SEO** gives the fallback.
4. In **Global SEO**, set a fallback description and image, and where the site name goes in the title.
5. In **Site Settings**, fill in who you are. That's whether you're an Organization or a LocalBusiness, and your name, logo, address and social profiles.

> [!NOTE]
> Don't point SEOmatic's automatic description or image at a page's content, because a page's text and images sit in its sections and modules, nested blocks those sources can't reach. They offer only the title and the whole **Sections** field, and a summary of **Sections** leaves out every hero, CTA and section title.

**Library · Company** is separate from SEOmatic's Site Settings. It gives the footer its logo, contact details and social links, and every page its favicon, through the `fl.favicon()` function in your layout. SEOmatic prints no favicon, so the two don't collide. SEOmatic doesn't read the Company global, and Fields Library doesn't read SEOmatic's Site Settings, so fill in both.

## Keep pages out of search

- **A section that must not be indexed**, such as a test or demo page, needs **Robots** set to exactly `none` in its **Content SEO**, and its sitemap turned off. SEOmatic leaves a section whose robots value is exactly `none` or `noindex` out of the sitemap. A combined value such as `noindex, nofollow` wasn't tested, so use `none`.
- **Environments other than production** stay out of search by themselves. Outside its `live` environment, SEOmatic sets robots to `none`, sends an `X-Robots-Tag` header, serves a robots.txt that disallows everything, and leaves out the canonical URL and tracking scripts. Unless you set the environment in SEOmatic, it works it out from the `CRAFT_ENVIRONMENT` variable, where `production` means `live` and `dev` means `local`.
- **Don't add a `web/robots.txt`.** A real file replaces the one SEOmatic serves.

## Check it works

| Check | What you should see |
|---|---|
| A page's source | One `<title>`, built from the entry's title |
| A page's edit screen | **Title**, and your SEO tab |
| A section set to `none` | Missing from the sitemap index |
| SEOmatic turned off | Your layout's own `<title>` back, and no SEO tag left behind |

SEOmatic costs little here. On the plugin's reference site it added 7 database queries to each page, and server time, page weight and loading barely moved.
