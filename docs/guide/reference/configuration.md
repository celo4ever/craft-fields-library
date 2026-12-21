# Configuration settings

Fields Library has four settings. The header and footer every page shows and its site-wide popups are chosen in the Control Panel. The other two live in your project's `config/fields-library.php` file, the way any other Craft plugin's settings do.

## The header, footer and popups

The **Fields Library › Settings** page is for admins, and it's also under **Settings › Plugins**. It has two dropdowns, **Header** and **Footer**, and the **Site-wide popups** switch. Each one lists the global components in **Globals** by their names there, and **None**. The components are the library's, **Library · Header** and **Library · Footer**, and every header or footer imported from Figma, such as **Home · Nav**. The library's header and footer are the default.

The choice is saved in Project Config, so you make it in your development environment and it travels with your next deploy, like your presets. Where the `allowAdminChanges` setting is off, the page shows the choice without letting anyone change it. A page template can still show another header or footer on its page, or none. [Twig functions](twig.md#fl-siteglobals) shows how, with the `fl.siteGlobals()` function.

If you remove the component a dropdown names, the site shows no header (or footer) there, and the page marks the choice as missing until you choose another.

While **Site-wide popups** is on, as it is by default, every page holds the popups of **Library · Popups** in **Globals**: each one a section on a Popup preset, opened by a link to its anchor or by its preset's trigger, and the cursor label, a section on the Cursor label preset. A page template can still leave them out on its page. [Twig functions](twig.md#fl-sitepopups) shows how, with the `fl.sitePopups()` function.

## The config file

| Setting | Type | Default | What it controls |
|---|---|---|---|
| `componentsPath` | string | `@root/fields-library/components` | The folder where your project's own component packages live, which are the components you made with the `fields-library/components/create` command and the components imported from Figma. It has one sub-folder per component, each with its manifest, templates and presets. It accepts a Craft alias. |
| `globals` | array | `{nav: 'nav', footer: 'footer'}` | The header and footer every page shows, which the settings page chooses. Set here, it wins over the page, which then shows them locked. Give each slot the handle of a global component, the library's or one imported from Figma, such as `'home-nav'`, or `false` for none. A slot you leave out keeps its default. The starter's layout reads it through the `fl.siteGlobals()` function. |
| `sitePopups` | boolean | `true` | Whether every page holds the site-wide popups of **Library · Popups**, and the cursor label it holds, which the settings page's switch chooses. Set here, it wins over the page, which then shows the switch locked. The starter's layout prints them through the `fl.sitePopups()` function. |
| `importerQa` | boolean | `false` | Whether the import review line offers "In the importer" as a place to fix a problem, besides Figma and the preset editor. This is a tool for the plugin's own makers while they test designs. Leave it off, so a problem is always fixed in Figma or in the preset editor. |

Like any Craft plugin's config file, this one can return different values per environment. For example, this file turns the `importerQa` setting on in the `dev` environment only:

```php
<?php

return [
    '*' => [
        'importerQa' => false,
    ],
    'dev' => [
        'importerQa' => true,
    ],
];
```

A setting left out of the file keeps its default. For the `globals` and `sitePopups` settings, that's the settings page's choice. Each of the two that the file sets is locked on the page on its own.
