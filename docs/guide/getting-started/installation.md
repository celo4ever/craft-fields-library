# Installation

To run Fields Library, a Craft CMS site needs the plugin, a front end that loads its styles and scripts, and a build of your site's CSS. Once they're in place, you put your first block, a Hero, on the home page.

## Requirements

- Craft CMS 5.11 or later
- PHP 8.4 or later
- Node.js 20.19 or 22.12 or later, for the front-end build with Vite and Tailwind CSS 4
- Optional: [CKEditor](https://plugins.craftcms.com/ckeditor) 5 for formatted text and the Brand's text marks, [Formie](https://plugins.craftcms.com/formie) 4 for forms, [SEOmatic](https://plugins.craftcms.com/seomatic) 5 for SEO

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`, `ddev composer` and `ddev npm`.

## 1. Install the plugins

Fields Library isn't in the Plugin Store yet, so you add its GitHub repository to your project and require it from there. Require the [Vite plugin for Craft](https://plugins.craftcms.com/vite) with it, because it loads your site's build into its pages:

```bash
composer config repositories.fields-library vcs https://github.com/celo4ever/craft-fields-library
composer require celo4ever/craft-fields-library:dev-main nystudio107/craft-vite
```

The first time, Composer asks for a GitHub token from an account that can read the repository.

The plugin creates an assets volume for images, so tell it in `.env` where uploads go:

```dotenv
LOCAL_ASSETS_URL="@web/uploads"
LOCAL_ASSETS_PATH="@webroot/uploads"
```

Then install the plugins:

```bash
php craft plugin/install vite
php craft plugin/install fields-library
```

If you want formatted text, install [CKEditor for Craft](https://plugins.craftcms.com/ckeditor) first, with `composer require craftcms/ckeditor` and then `php craft plugin/install ckeditor`. The rich text and the titles then take bold, italic, links and the Brand's text marks. Without it, they're plain text, and their paragraphs and line breaks show on the site. If you add CKEditor later, the `fields-library/install/ckeditor` command writes the migration that gives those fields CKEditor and keeps what editors wrote. Run `php craft up` after it, here and on every other environment.

Installing Fields Library sets up everything a page builder needs:

- an assets volume;
- the page builder's 74 fields and 32 entry types;
- the Header, Footer, Company and Popups globals, for the nav, the footer, your logo and the popups every page holds;
- a **Home** page, a **Pages** section for the site's other pages (About, Services, Contact, nested as you like) and a **Posts** channel;
- the 90 presets.

It never changes anything your site already has, so it's safe on an existing site. If something goes missing later, the `fields-library/install` command runs the same setup again and adds only what's missing. The `fields-library/install/plan` command shows what it would do, without writing anything.

## 2. Write the front end

The blocks are styled with Tailwind CSS classes, so your site needs a front-end build, in which Vite and Tailwind CSS 4 compile its CSS and JavaScript. You don't have to set that up by hand. The `install/frontend` command writes the files that connect your site to the plugin, and `npm install` installs their packages:

```bash
php craft fields-library/install/frontend
npm install
```

The command writes these files:

| File | What it is |
|---|---|
| `package.json` | The packages and the build script |
| `vite.config.js`, `config/vite.php` | The build, and where Craft finds it |
| `src/css/app.css`, `src/js/app.js` | The CSS and JavaScript entries, with Tailwind, the Brand, and the blocks' menus, tabs and carousels |
| `templates/_layout.twig` | The page shell, with the fonts, the favicon, the build, the nav, the footer and the site-wide popups |
| `templates/_page.twig`, `templates/_post.twig` | The Home page and every page of the Pages section, made of blocks, and a post of the Posts channel, with its body in the Brand's styles for long text |

> [!TIP]
> The command never changes a file your site already has. It checks that file instead, and tells you what the plugin needs from it, such as a line to add or an npm command to run. Add the `--dry-run` option to see that list without writing anything.

These files build for production. If you'd rather work with Vite's dev server, the [Vite plugin's documentation](https://nystudio107.com/docs/vite/) explains how.

## 3. Build

The build compiles your site's CSS and JavaScript. Before Vite runs, it asks Craft for your Brand and your presets, so run it where `php craft` works (in DDEV, `ddev npm run build`). Then run the `css/verify` command:

```bash
npm run build
php craft fields-library/css/verify
```

The build writes the Brand's CSS variables and the list of classes your presets use into `src/css/`. Commit those files with your site. The `css/verify` command checks that every one of those classes made it into the built CSS, so no block shows up unstyled.

## 4. Make your first page

1. In the Control Panel, go to **Entries** and open **Home**.
2. Under **Sections**, click **New section**. A section is a band of the page, and it opens in a panel beside the page. Its **Preset** sets the space above it, and it reads **Default · Space above** until you pick another.
3. Open the section's **Modules** tab, click **New entry** and choose **Hero**. Write its title.
4. Choose the Hero's look in its **Preset** field (**Split**, **Centered** or **Full Screen**). Click **Create entry**, which closes the section's panel, then **Save**.

![Choosing the Hero's preset in the Home entry: Default · Split, then Split, Centered and Full Screen, each with its thumbnail](../images/content-editors-picker.png)

Open your site to see the page. The logo, the menu and the footer every page shows are filled in under **Globals**, in **Library · Company**, **Library · Header** and **Library · Footer**.

## Next

- [Concepts](concepts.md) explains what sections, modules, presets and the Brand are.
- [Deploying](deploying.md) shows how your work reaches production.
