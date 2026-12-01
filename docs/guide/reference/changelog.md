# Changelog

This page lists what each version of Fields Library brings. [Backward compatibility](compatibility.md) explains what a patch, a minor and a major version may change, so you know what an update can do before you run it.

## 1.0.0 — 2026-12-01

The first public version.

- **A library of 24 components with 90 presets.** Editors add blocks such as a Hero, Features, Pricing or a Table of contents, and choose a preset for each, which decides its look. [The components](../components/overview.md) shows each one with its presets.
- **The preset editor.** Every value a component renders is editable, at five screen sizes, with hover and the other states, per-element visibility and a live preview, alone or with the page around it. [The editor](../presets/editor.md) explains it.
- **The Brand.** Colours, fonts, the type scale, spacing, corners, text marks and motions are set once and every preset reads them, and a contrast check flags texts below WCAG AA. [Colours](../brand/colours.md) starts the Brand section.
- **Page templates.** A template is a page of Sections and blocks, each on a preset, and a page can follow one, so its editors fill content while the template keeps its structure. [Page templates](../presets/templates.md) and [Linked pages](../presets/linked-pages.md) explain them.
- **Components of your own.** Build one in the editor, element by element, or in code, and customise a library component's template when a preset is not enough. [Build a component in the editor](../extending/structure-mode.md) starts there.
- **The Figma importer.** Claude Code imports a Figma component as a block with its fields and presets, checks it against the design and brings it to a review line. [Import from Figma](../figma/overview.md) explains it.
- **Motion and animations.** Elements can fade, rise or wiggle as they load, scroll into view or are hovered, and a block can show an animated scene from Claude Design. Strips, carousels, videos and scenes that keep moving have a pause control, and nothing moves for a visitor who asks for reduced motion. [Motion](../presets/motion.md) explains it.
- **Forms and SEO.** The Form block shows a Formie form in the Brand's look, and SEOmatic keeps every SEO feature. [Formie](../integrations/formie.md) and [SEOmatic](../integrations/seomatic.md) explain how they work together.
- **Accessibility.** Every shipped preset meets WCAG 2.2 AA as axe measures it, and tabs, accordions, carousels, popups and the menu follow the WAI-ARIA patterns.
- **Deploying.** Presets, templates and the Brand travel in Project Config with your deploys, and `craft up` upgrades stored data on every environment. [Deploying](../getting-started/deploying.md) explains it.
- **Backward compatibility and licensing.** Updates keep what your site builds on, as [Backward compatibility](compatibility.md) promises, and a production site without a valid licence keeps working while its design tools are read-only.
