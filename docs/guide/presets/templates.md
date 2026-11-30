# Page templates

A preset's editor shows one block alone. How blocks sit together, the space between Sections and where a band's background starts, shows only on a page. A page template lets you put presets together and see the whole page before anyone fills one in.

## What a template is

A template is a page made of Sections and their blocks, each on a preset: a Section on **Space above** holding a Hero on **Split**, then a Section on **Wave band** holding Features and a CTA. It holds no content, so its blocks show their presets' sample content, as the presets grid does.

You'll find your templates under **Fields Library › Templates**. Each card shows its page's miniature and how many Sections and blocks it holds. **New template** starts one.

## Compose a template

Give the template a name. Its handle follows the name until you change it.

![A template's page: its Sections and blocks on the left, each with its preset, and its whole page previewed on the right](../images/templates-editor.png)

- **Add a Section** adds a Section at the end, on the Section's default preset.
- **Add a block** opens the modules to choose from, each with a sketch of its block. The block starts on its component's default preset.
- Each Section and block has a menu with its presets. Choose another to change it.
- **↑** and **↓** move a Section or a block, and **✕** removes it. With the keyboard, **Alt+↑** and **Alt+↓** move the row you're in.

**Undo** and **Redo** step through your changes, and **Save** stores the template. The shortcuts are the editor's: **⌘Z**, **⇧⌘Z** and **⌘S**, or **Ctrl** on Windows. If you leave with unsaved changes, the browser asks first.

## See the whole page

The preview on the right shows the template as a page renders it:

- the site's header and footer, the ones **Fields Library › Settings** chooses;
- each Section with its real spacing, background and dividers;
- each block from its preset, with sample content.

It renders again a moment after each change. **Desktop**, **Tablet** and **Phone** show it at 1280, 768 and 390 pixels.

The template uses your stored presets. So when you change a preset in its editor, the template shows the change the next time you open it.

## Edit a preset in context

A gap between two Sections shows only with both on the page. So the preset editor can also open on a page, which renders around your block while the block changes as you edit its preset.

![The preset editor in context: the bar names the page, and the preview shows the whole page scrolled to the edited block](../images/templates-context.png)

You can open it from three places:

- **A template's page.** Each Section and block has **Edit preset**. Save the template first, since the editor opens on the saved one.
- **The preset editor.** **View in context** lists the templates and pages that use the preset.
- **An entry.** A block's **Edit preset** opens its preset on that entry's page.

The preview shows the whole page: the site's header, every Section and the footer, scrolled to your block. The bar above it names the page, and **Show the preset alone** takes you back to the preset by itself.

- The block you're editing shows each change as you make it.
- Other blocks on the same preset show your changes a moment later, because you're editing them too.
- Every other block shows as it is saved. Click one to see which preset it uses, then click **Edit it here** to edit that preset on the same page.

On a real page, every block shows its own content, so you see real text lengths. The page renders as it was last saved, so changes in an entry's draft show once you save the entry.

Nothing on the page changes until you save the preset. When you do, every block that uses it changes, on every page.

## Keep pages on a template

A page can follow a template, so its Sections and presets stay the template's and its editors write only the content. When you change the template, every page that follows it changes too. [Linked pages](linked-pages.md) explains how to link a page and what a change to the template does to it.

## Templates and other environments

Templates live in Project Config, like presets. You make them in your development environment, and they reach production with the rest of your configuration. Where admin changes are off, the Templates page shows them read-only. [Deploying](../getting-started/deploying.md) explains what a deploy does to the pages that follow a template.

A preset that a template uses can't be deleted: the presets grid and its delete dialog name the template. You can also list, export and import templates on the console. See [Page templates](../reference/commands.md#page-templates) in the command reference.
