# Introduction

Fields Library lets you build Craft CMS pages from ready-made blocks and style every block visually, without writing CSS. Editors put pages together from blocks, you decide how each block looks, and new blocks can come straight from your designers' Figma files.

![The preset editor: the Hero's elements on the left, the live preview in the middle, the style panel on the right](../images/readme-editor.png)

## Who does what

- **Developers** install the library, design the presets and set the Brand, which holds the colours, fonts and spacing of the whole site.
- **Content editors** build pages from blocks, write their content and pick a preset for each block.
- **Designers** draw new blocks in Figma, and the importer turns them into blocks of the site, with their presets.

## What you get

- **24 components and 90 presets.** Seventeen modules go inside the sections you stack on a page. They're Hero, Hero carousel, CTA, Columns, Content, Entries, Features, Carousel, FAQs, Brands, Testimonials, Form, Tabs, Pricing, Timeline, Countdown and Table of contents. A section can also open over the page as a popup. The Nav and the Footer show on every page, and buttons, links, testimonial cards and long texts share their look through style presets.
- **A visual editor.** Select any element of a block and set its layout, spacing, colours, type, borders and effects for each screen size. Hide it where it doesn't fit, make it react on hover, and see every change live.
- **Page templates.** Put presets together into a page and see the whole page before anyone writes a word. Link pages to a template, and their editors write only the content, while a change to the template reaches every page.
- **A Brand for the whole site.** Colour scales, fonts, a type scale, spacing, corner radius and the motions an element can play. Every preset uses them.
- **An importer for Figma, driven by Claude Code.** Give Claude Code a component's Figma link, and it turns it into a new block of your site, measured against the design and installed. You answer what the design doesn't say, then review the block in the Control Panel and approve it.
- **Ready for production.** Presets and the Brand deploy with Project Config, production stays read-only, and every shipped preset meets WCAG 2.2 AA with the default Brand.

## Where to start

- [Installation](installation.md) takes you from adding the plugin to a Craft site to your first page.
- [Concepts](concepts.md) explains how components, presets, blocks and the Brand fit together.
- [Deploying](deploying.md) shows how your presets and Brand reach production.
