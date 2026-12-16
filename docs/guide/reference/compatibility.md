# Backward compatibility

Fields Library promises that an update never breaks what your site builds on, unless its major version changes. This page says what that promise covers, so you know which parts of the plugin you can rely on in your templates, your code and your files, and which may change in any release.

## What each version may change

Fields Library follows [Semantic Versioning](https://semver.org). A version number has three parts, such as 1.2.1, and the part that changes tells you what the update may do:

- **A patch**, such as 1.2.0 to 1.2.1, only fixes bugs.
- **A minor version**, such as 1.2 to 1.3, adds features without breaking anything you already use.
- **A major version**, such as 1.x to 2.0, may remove or change something public. It comes with an upgrade guide that says what changed and what to do.

For example, a minor version may add an option to a console command or a new `fl.*` function, but it never removes an option, renames a function or changes what a function returns.

When something public is due to go, it's *deprecated* first. It keeps working until the next major version, and each time your site uses it, Craft's deprecation warnings log it under **Utilities › Deprecation Warnings**, with what to use instead. So you can find and replace every use before you update to the major version that removes it.

A patch never raises the versions of Craft or PHP the plugin needs. A minor version may raise them, and its changelog entry says so.

## Your stored data

An update carries your data forward on every environment, including those where the `allowAdminChanges` setting is off. That data is your presets, your Brand, your page templates and the content of your pages. The plugin's migrations rewrite whatever an update changes, so `craft up` brings a production site to the new version with no step of yours.

A file one version exports can be read by every later version of the same major. That covers preset files, page template files, Brand files and component packages, so you can import a preset file from 1.0 into 1.4, for example.

## Your licence

Fields Library is free to try in development, like every paid Craft plugin, and needs a licence on a production site. On a production domain without a valid licence, Craft shows its licensing notice, and the plugin's design tools are read-only, with a link to buy a licence. The design tools are the preset editor, the Brand, page templates and imports.

Your site keeps rendering and your editors keep editing content, so a missing licence never takes a page down. Commands and deploys keep running too, so `craft up` brings an update in as usual.

## What is public

These parts of the plugin are covered by the promise:

- **Twig functions.** The `fl.*` functions, their arguments and what they return. [Twig functions](twig.md) lists them.
- **Console commands.** Every `fields-library/*` command, its actions and its options. [Console commands](commands.md) lists them.
- **Configuration.** The keys of `config/fields-library.php`. [Configuration settings](configuration.md) lists them.
- **The component event.** `Components::EVENT_REGISTER_COMPONENTS` and its `RegisterComponentsEvent`, which register components from your code.
- **Field types.** `PresetField`, `AnchorField`, `AnimationField`, `FormField`, `TemplateField`, `VideoLinkField` and `EntriesSourceDropdownField`. Your Project Config stores these class names, so they never change within a major version, and neither does what their fields store.
- **The plugin.** Its handle, `fields-library`, its class, `BaseFields`, and its settings.
- **Component packages.** The files of a component of your own: `component.php`, its templates, its `presets/*.json` files, `content-model.json` and `structure.json`. [A component of your own](../extending/own-component.md) describes them.
- **Template overrides.** A template at `templates/_fl/<component>/templates/<variant>.twig`, the `_fl-original` path it extends, the blocks each variant declares, and the variables a template receives: `c`, `p`, `t`, `o`, `r`, `s`, `fl` and `meta`. [Customising a component in code](../extending/customising.md) describes them.
- **Components.** Each component's handle, variants, element ids and props, because a preset file and a template override name them.
- **File formats.** Preset files, page template files, Brand files and component packages, as described above.
- **The front-end runtime.** Its `init` function, which your site's script calls, and the `data-fl-*` hooks it reads and sets. [Front-end runtime hooks](runtime.md) lists them.
- **The Brand's CSS.** The `--fl-*` variables and the `fl-text-*`, `fl-ground-*` and `fl-mark-*` classes, which your own templates and CSS may use.

## What may change in any version

Everything else is internal, and a minor version or a patch may change it:

- every PHP class marked `@internal`, which is every class not listed above;
- the Control Panel's pages and the JSON API behind them, under `fields-library/api/`;
- the editor's code;
- how Project Config and the database store presets, templates and the Brand;
- the classes a preset compiles to, and what your build generates for them: `_fl-safelist.txt`, `_fl-layers.css` and `_fl-sources.css`, with the variants the plugin adds to your CSS, such as `fl-focus-visible-within`;
- the import review line and the Figma importer's working files in `storage/`.

If your code needs something internal, open an issue to ask for it to be made public instead of relying on it.

## How the promise is kept

The plugin's tests hold every public part to the list above:

- a test fails when a class under `src/` is neither public nor marked `@internal`;
- another pins the whole public surface, so a change to any public signature, command option, element id or file format fails it. That change is then released only in a version that allows it.

Before each release, a database from every published version is upgraded by the new one and checked, so an update has already been run on real data before it reaches yours.
