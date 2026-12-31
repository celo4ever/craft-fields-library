# Installation

To run Fields Library, a Craft CMS site needs the plugin, a front end that loads its styles and scripts, and a build of your site's CSS. Once they're in place, you put your first block, a Hero, on the home page.

## Requirements

- Craft CMS 5.12.3 or later
- PHP 8.3 or later
- Node.js 20.19 or 22.12 or later, for the front-end build with Vite and Tailwind CSS 4
- Optional: [CKEditor](https://plugins.craftcms.com/ckeditor) 5 for formatted text and the Brand's text marks, [Formie](https://plugins.craftcms.com/formie) 4 for forms, [SEOmatic](https://plugins.craftcms.com/seomatic) 5 for SEO
- Recommended: PHP's Imagick extension, which Craft then uses for images. With it, the text and fine lines of a screenshot keep their colour in the site's WebP images. With GD, Craft's other image library, they come out slightly softer.

The preset editor's preview loads its Tailwind compiler from the plugin itself, so it draws a preset's looks without internet access. Only a Brand's Google fonts come from Google.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`, `ddev composer` and `ddev npm`.

## 1. Install the plugins

Require Fields Library and the [Vite plugin for Craft](https://plugins.craftcms.com/vite), which loads your site's build into its pages:

```bash
composer require celo4ever/craft-fields-library nystudio107/craft-vite -w
```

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

You can install both from the Control Panel's **Plugin Store** instead, once the `.env` lines are in place: **Install** on Vite, then **Try** on Fields Library, which is free in development.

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
| `vite.config.js`, `config/vite.php` | The build and the dev server, and where Craft finds them |
| `.ddev/config.vite.yaml` | With DDEV only: the dev server, started with the project |
| `src/css/app.css`, `src/js/app.js` | The CSS and JavaScript entries, with Tailwind, the Brand, and the blocks' menus, tabs and carousels |
| `templates/_layout.twig` | The page shell, with the fonts, the favicon, the build, the nav, the footer and the site-wide popups |
| `templates/_page.twig`, `templates/_post.twig` | The Home page and every page of the Pages section, made of blocks, and a post of the Posts channel, with its body in the Brand's styles for long text |

The `install/frontend` command also exports your initial `_fl-brand.css`, `_fl-layers.css`, `_fl-sources.css` and `_fl-safelist.txt` files into `src/css/` when the plugin is installed, so your first `npm run build` or `npm run dev` works right away.

> [!TIP]
> The command never changes a file your site already has. It checks that file instead, and tells you what the plugin needs from it, such as a line to add or an npm command to run. Add the `--dry-run` option to see that list without writing anything.

These files build for production. While you build the site, work with the dev server instead, as below.

### Develop with the dev server

With Vite's dev server running, the site loads its CSS and JavaScript from it, and you never need `npm run build` while you work. The starter's `vite.config.js` adds the plugin's `fieldsLibraryDev()`: whenever you save a preset, the Brand or a page template, or an import changes, it exports them again for the site's CSS and reloads the page. Save, and the new value shows.

The `install/frontend` command sets it up:

- **With DDEV**, it also writes `.ddev/config.vite.yaml`, which starts the dev server with the project. After `npm install`, run `ddev restart` once. The dev server then runs in DDEV's web container, where `php craft` reaches your site, as the exports need.
- **Without DDEV**, run `npm run dev`, and set `VITE_DEV_SERVER=true` in your `.env` file while it runs.

`config/vite.php` uses the dev server in development only, and only while `VITE_DEV_SERVER` is true, so a page never waits for a server that isn't there. Whenever the dev server stops, the site loads the built files.

To set it up on a site that already has these files, add what the command lists for each one, as the starter's files have them:

1. In `config/vite.php`, use the dev server in development. Under DDEV, its address follows the page's scheme (https on port 3001, http on 3000), so an https page never loads http files:

   ```php
   <?php
   use craft\helpers\App;

   $host = parse_url((string) App::env('DDEV_PRIMARY_URL'), PHP_URL_HOST);
   $https = ($_SERVER['HTTPS'] ?? 'off') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

   return [
       'useDevServer' => App::env('CRAFT_ENVIRONMENT') === 'dev' && App::parseBooleanEnv('$VITE_DEV_SERVER') === true,
       'manifestPath' => '@webroot/dist/manifest.json',
       'devServerPublic' => $host ? ($https ? "https://{$host}:3001" : "http://{$host}:3000") : 'http://localhost:3000',
       'serverPublic' => '@web/dist',
       'devServerInternal' => 'http://localhost:3000',
       'checkDevServer' => true,
   ];
   ```

2. In `vite.config.js`, add `...fieldsLibrary()` and `server: fieldsLibraryServer()`. The single helper guards production CSS assets, runs the Brand and preset exports during `npm run dev`, and exposes the dev server on port 3000 (3001 for HTTPS under DDEV):

   ```js
   import { fieldsLibrary, fieldsLibraryServer } from './vendor/celo4ever/craft-fields-library/resources/build/vite-plugin.js';

   export default defineConfig(({ command }) => ({
     base: command === 'serve' ? '' : '/dist/',
     plugins: [tailwindcss(), ...fieldsLibrary()],
     // build: as the starter has it
     server: fieldsLibraryServer(),
   }));
   ```

   *(Sites already importing `publishedAssets()` and `fieldsLibraryDev()` separately continue to work unchanged.)*

3. With DDEV, open the port, start the dev server with the project and turn it on, in `.ddev/config.vite.yaml`, then run `ddev restart`:

   ```yaml
   web_extra_exposed_ports:
     - name: vite
       container_port: 3000
       http_port: 3000
       https_port: 3001
   web_extra_daemons:
     - name: vite
       command: npm run dev
       directory: /var/www/html
   web_environment:
     - VITE_DEV_SERVER=true
   ```

4. In your layout, load the stylesheet before the script while the dev server runs, as the starter's `_layout.twig` does. The dev server's JavaScript adds the CSS only once it runs, so without this line the page shows unstyled for a moment on every load:

   ```twig
   {% if craft.vite.devServerRunning() %}<link rel="stylesheet" href="{{ craft.vite.asset('src/css/app.css') }}">{% endif %}
   {{ craft.vite.script('src/js/app.js', false) }}
   ```

Presets that reach you through git, after a `git pull`, show once you run `php craft up`: the dev server exports them as soon as Craft applies them.

Production doesn't change: your deploy runs `npm run build`, and `fieldsLibraryDev()` takes no part in it.

## 3. Build

The build compiles your site's CSS and JavaScript. Before Vite runs, it asks Craft for your Brand and your presets, so run it where `php craft` works (in DDEV, `ddev npm run build`). Then run the `css/verify` command:

```bash
npm run build
php craft fields-library/css/verify
```

The build writes the Brand's CSS variables and the list of classes your presets use into `src/css/`. Commit those files with your site. The `css/verify` command checks that every one of those classes made it into the built CSS, so no block shows up unstyled.

Some hosts build your site before its database can be reached, in a build step of their own. There, build with `npm run build:deploy`, which runs Vite alone on the files you committed. Run `npm run build` in development first, so those files match your presets.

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
