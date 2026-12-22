# Concepts

Fields Library is built on a handful of ideas, and once they're clear, the rest of the guide reads easily. They all serve one split. Editors decide what a page says, and whoever designs the presets decides how it looks.

## Components and presets

A *component* is a kind of block, such as Hero or FAQs. It defines the fields an editor fills in and the templates that render them.

A *preset* is a saved look of a component, its layout and its style at every screen size. Hero ships with three presets, Split, Centered and Full Screen. You change them, or make as many more as you need, in **Fields Library › Presets**. Every block that uses a preset follows it, so changing a preset changes every page that uses it.

The split matters because it keeps two jobs apart. Editors decide what a block says and which look it takes, and whoever designs the presets decides what each look is.

## How a page is built

A page is a stack of *sections*. A section is a band of the page with its own spacing, title and background. Inside a section go *modules*, such as a Hero, Features or a CTA. A page with two sections is built like this:

```text
Page
└─ Sections
   ├─ Section       its preset: spacing, title, background
   │  └─ Modules    Hero, Features, CTA…, each with its content and its preset
   └─ Section
      └─ Modules
```

Each section and each module is a *block*. It holds its own content and the preset it uses, chosen in its **Preset** field.

A section on a **Popup** preset takes no place in the page. It opens over it instead, from a link to its anchor or by its own trigger, such as a delay.

![The Home entry: a section, its Modules tab and the Hero's preset field open, Default · Split first](../images/content-editors-picker.png)

A block whose **Preset** you leave empty reads **Default · <name>**. It uses its component's default preset, so it always looks finished, and a missing preset never hides a block's content.

## Globals

The Nav and the Footer are *globals*, which every page shows. Their content is in **Globals**:

- **Library · Header**: the nav's links and its call-to-action button;
- **Library · Footer**: a short description, columns of links and more links, and, for the presets that show them, an image and a form with its title and text;
- **Library · Company**: your logo, favicon, name, contact details and social links;
- **Library · Popups**: the popups every page holds, and the cursor label shown over a carousel or a card linked as a whole, while **Site-wide popups** is on in **Fields Library › Settings**.

A header or footer imported from Figma is listed after them, under its design system's name, such as **Home · Nav**. You choose which header and footer every page shows in **Fields Library › Settings**, and [Configuration](../reference/configuration.md) describes that page.

Their look is a Nav or a Footer preset, like any other block.

## Style presets

Buttons, links and testimonial cards appear in many components. Their look is a *style preset* of its own, which is a Button style, a Link style or a Testimonials card. For example, a button in a Hero points to a button style, and a button that names none uses the default, Primary. A long text, such as a post's body, takes the look of its paragraphs, headings and lists from a fourth style, Rich text.

Changing the Primary button style changes every Primary button on the site.

## Page templates

A *page template* is a page made of Sections and their blocks, each on a preset, with no content. You see the whole page before anyone fills it in. A page can follow a template, and is then a *linked page*. Its Sections and presets are the template's, its editors write the content, and a change to the template reaches every page that follows it. [Page templates](../presets/templates.md) and [Linked pages](../presets/linked-pages.md) explain both.

## The Brand

The *Brand* is the site's colours, fonts, type scale, spacing, corner radius and motions, set in **Fields Library › Brand**. Each colour becomes a scale of ten shades. Presets use the Brand's values rather than fixed ones, so a new primary colour changes every block that uses it. When you import from Figma, the file's colours, text styles, spacing and radii are loaded into the Brand under the file's names, so imported blocks and the library's blocks render with the same values, and a change on the Brand page moves both.

## Imports

An *import* is a component the importer made from a Figma design. Its fields, its template and its presets all come from the design, rather than from the library. Once installed, an import works like any library component, and it's listed in **Fields Library › Imports**, under the Figma file it came from. [How importing works](../figma/overview.md) explains the whole process.

## Where things are stored

| What | Where |
|---|---|
| The content of a page | The page's entry, with its sections and their modules |
| Presets, page templates and the Brand | Project Config, under `config/project/fieldsLibrary/` |
| Components of your own and imports | Your project's `fields-library/components/` |

Because presets live in Project Config, they deploy with your fields and sections, as [Deploying](deploying.md) explains.
