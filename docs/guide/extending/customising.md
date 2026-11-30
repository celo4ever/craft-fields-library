# Customising a component in code

Sometimes a preset isn't enough, and you need to change a component's markup. For example, you might add a note under a heading or a badge on each card, or need a different structure altogether. You can do that in your site's code, at four levels, and still see what each plugin update changes in the parts you replaced.

If you'd rather have Claude Code make the change, say what you want and that it should keep working when the plugin updates. Its `fields-library-component` skill picks the lightest level below that does it. It needs the plugin's skills in your project, which the `skills/install` command adds, as [Set up once](../figma/setup.md#in-the-project) describes. For the wrap example on this page, ask:

```prompt
Add a numbered label inside each column of the Columns component, and keep the change working when the plugin updates.
```

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`.

## Choose the lightest level

Each level changes more than the one before it, and keeps fewer of the plugin's updates. So take the lightest one that does the job.

| Level | What you change | How | What updates still reach it |
|---|---|---|---|
| Preset | The look, with its colours, spacing, visibility and extra classes | The [editor](../presets/editor.md) | All of them |
| Wrap | Markup before, after or inside the original's own | `components/wrap` | All of them, while the places it fills exist |
| Eject | All the markup of one variant | `components/eject` | Its `component.php` and presets, not the template |
| Fork | The whole component, with its `component.php`, templates and presets | `components/fork` | None, but `components/check` says what changed |

An import's source is its Figma design, so correct the design and import it again before you reach for code. Wrap and eject work on an import too, and detaching it is the import's fork.

Whichever level you take, the Tailwind classes you write reach the site's CSS when you run `npm run build`.

## Wrap

A wrap keeps the original template and adds your markup in the places its variant declares:

- The `before` and `after` blocks are the first and the last thing inside the block's outer element.
- The `item` block is inside each repeated element of a list, such as a card, a column or a logo. There, the `item` variable is the list's item and `loop` is Twig's loop.

Every module, the Section and the Footer have `before` and `after`, and those that show one list of items also have `item`, except Hero carousel, whose slides are only images, Testimonials › Scroll, which renders its list twice, in two moving rows, and Pricing › Comparison, whose plans are the columns of one table. The Nav and the style components (Button style, Link style, Testimonials card, Rich text) have none, so eject them instead.

1. Write the wrap with the `components/wrap` command. For example, to wrap the Columns component:

   ```bash
   php craft fields-library/components/wrap columns
   ```

   It prints the file it wrote:

   ```text
   Wrapped columns · default: /var/www/html/templates/_fl/columns/templates/default.twig
   ```

   For a component with several variants, name the variant after the handle, as in `components/wrap feature grid`.

2. Edit the file. Each block starts as `{{ parent() }}`, the original's own content, so the component renders as before until you add to it. For example, this wrap adds a note at the start of the block and a numbered label inside each column:

   ```twig
   {% extends '_fl-original/columns/templates/default.twig' %}

   {% block before %}{{ parent() }}<p class="text-sm">Prices include VAT</p>{% endblock %}
   {% block item %}{{ parent() }}<span class="text-sm">Plan {{ loop.index }}</span>{% endblock %}
   ```

Here's how it works. A file at `templates/_fl/<component>/templates/<variant>.twig` replaces that variant's template, and the `_fl-original/` path always names the template it replaces, so your file can extend it. A block receives the original's variables, including the content in the `p` variable. A template that extends another follows two rules. It has no markup outside its blocks, and it never puts a block inside an `if` or a `for`. Put the condition inside the block instead.

## Eject

The `components/eject` command copies a variant's template into your site, for you to edit as you like. For example, to eject the CTA:

```bash
php craft fields-library/components/eject cta
```

It prints the file it wrote:

```text
Ejected cta · default: /var/www/html/templates/_fl/cta/templates/default.twig
```

The copy opens with a comment saying where it came from, and the original it copied is kept in `fields-library/originals/cta/`, so you can compare them later. Keep the `fl.attrs(c, '<id>')` call on every element, because the editor selects and styles elements through it. A component of your own and a fork have no eject, so edit their templates directly.

## Fork

The `components/fork` command copies the whole component, with its manifest, templates and presets, into `fields-library/components/`, where your copy takes the library's place. Its originals are kept in `fields-library/originals/`. For example, to fork the FAQs component:

```bash
php craft fields-library/components/fork faqs
```

Pages and stored presets keep working, because the handle, the entry type and the presets' identities stay the same. The `php craft fields-library/presets/install --dry-run` command lists the fork's presets as `unchanged`. Its fields stay the library's, so the `components/migration` and `components/remove` commands refuse a fork. To check your edits, run the `components/validate` command:

```bash
php craft fields-library/components/validate faqs
```

The `components/fork` command refuses an import, and a component whose templates your site already replaces in `templates/_fl/`.

A fork keeps each prop's `node` key, which names the elements the site checks before it reads that prop. While a preset hides them all, the site skips reading the prop. If your fork renders a prop somewhere else, update its `node` or remove it, or the site may skip content your template shows. A wrap or an eject needs no care, because where your site replaces a template, every prop is read.

## Detach an import

When you want to keep an import and edit its files yourself, detach it with the `figma/detach` command:

```bash
php craft fields-library/figma/detach <handle>
```

After you confirm, the import becomes a component of your own. The importer stops rebuilding it, and its files are yours to edit. The command deletes its `figma.lock.json` and `overrides.json` files, rewrites the header comments of its files, records where it came from in `figma.origin.json`, and removes the link to its review page from the Figma design. **Fields Library › Presets** still lists it under **Imported**, marked **Detached**. Its fields, presets and migration stay. After a change to its fields, write the next migration with the `components/migration` command. The `figma/detach` command refuses while the import's Brand isn't the active one, so load that Brand first with the `fields-library/brand/load` command.

> [!WARNING]
> Detaching can't be undone. To start over, import the design again under another handle.

## Keep up with updates

When the plugin updates a component you've customised, you need to know what changed in the part you replaced. The `components/check` command lists every customised component, then what needs a look:

```bash
php craft fields-library/components/check
```

On a site with a wrap, an eject, a fork, a detached import and a component of its own, it prints:

```text
columns: wrapped (default)
  _fl/columns/templates/default.twig fills blocks its original does not declare: extra (declared: before, after, item).
cta: ejected (default)
  The original of _fl/cta/templates/default.twig changed since it was ejected.
    diff -u fields-library/originals/cta/templates/default.twig plugins/fields-library/src/components/cta/templates/default.twig
  _fl/cta/templates/default.twig renders no imageCol of its original: the editor cannot select them.
faqs: fork
home-pricing: detached
key-figures: own
3 thing(s) to look at.
```

- **An original changed** since you copied it. Run the `diff -u` line from your project root to see what the plugin changed, and bring it into your copy.
- **A wrap fills a block** its original no longer declares.
- **A copy lost an element** of its original, which the editor can no longer select.
- **A site template has no record** of its original, because it was written by hand. Make it a wrap, or eject the original again.

With nothing to look at, it ends with `nothing to look at.` and succeeds. Otherwise it fails, so it can run in CI. To check one component alone, add its handle. The Control Panel shows the same thing. Each component's card and preset grid are marked **Own**, **Fork**, **Ejected**, **Wrapped**, **Override**, **Detached** or **Original changed**, and the editor says when a site template or a fork renders the preset you're editing.

## Go back

To go back, delete what the command wrote:

- `templates/_fl/<component>/` for a wrap or an eject
- `fields-library/components/<component>/` for a fork
- `fields-library/originals/<component>/` for an eject or a fork

> [!WARNING]
> Your changes to the component are deleted with these folders. Keep a copy first if you might want them back.

The original renders again. To start a copy over from a newer original, go back, then eject or fork again.
