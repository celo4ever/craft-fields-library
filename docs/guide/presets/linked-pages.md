# Linked pages

A linked page follows a page template. Its Sections and blocks are the template's, each on the template's preset, and its editors write the content, such as texts, images and links. When you change the template, every page that follows it changes too. So a team can keep its landing pages consistent and still let editors fill them in.

[Page templates](templates.md) explains how to make a template.

## Link a page

You need the permission **Link pages to templates** to link pages. Admins have it, and on Craft Pro you can give it to a user group under **Settings › Users**.

There are three ways to link a page:

- **New page from template.** On a saved template's page, this makes a page that follows the template, with an empty Section and block for each of the template's. It opens in the entry editor, where you write its title and content, then enable and save it.
- **Link.** A page's **Template** field, right under its title, lists the templates with the same Sections and blocks in the same order. Choose one and click **Link to this template**.
- **Make a template from this page.** In the same field, this saves the page's Sections and presets as a new template and links the page to it. It's the way to make an existing page, such as your home page, follow a template. Disabled Sections and blocks stay out of the template, and a page that has some stays free, with a notice: delete or enable them, then link it with **Link to this template**.

A page with a draft can't be linked, detached or made into a template. Save or discard the draft first.

## What a linked page shows

The page's **Template** field names the template it follows.

![A linked page in the entry editor: its Template field reads "Linked to Landing", and its Sections are the template's](../images/templates-linked-page.png)

On a page that follows a template:

- each Section and block shows its preset as "From the template", with **Edit preset** to change it on that page;
- there's no way to add, move, delete or duplicate a Section or a block;
- the site renders each block with the template's preset.

The template's page lists the pages that follow it, each a link to its entry: the first 50, then how many more.

## Change the template

A template passes its changes on to the pages that follow it, as soon as you save it:

- **A preset you change** changes on every page.
- **A Section or block you add** appears on every page, empty and in its place, ready for content.
- **One you move** moves on every page.
- **One you remove** goes from every page, unless a page holds content in it.

If a page holds content in a Section or block you removed, the template isn't saved. The message names the pages and the Sections or blocks, so you can remove that content or detach those pages first. A block moved to another Section, or put on another component, counts as removed and added, since its content can't move with it.

While a page that follows the template has a draft, or one of its Sections or blocks has one, the template's Sections and blocks can't change. Save or discard those drafts first.

## Detach a page

**Detach from the template**, in the page's **Template** field, frees the page. It keeps its look, and its Sections and presets become its own again. A template's later changes no longer reach it.

You can't delete a template that pages follow. Detach those pages first, and the template's page names them.

## Linked pages in production

Templates deploy with Project Config. When a deploy changes a template, `php craft up` passes the change on to the pages that follow it in that environment, as a save does in development.

The same checks run before anything changes. If a page there holds content in a Section or block the deploy removes, or follows a template the deploy deletes, `craft up` stops and changes nothing. It prints the reason:

```text
error: Pages hold content in the Sections or blocks this change removes: Fixture: Linked (Section 2). Remove that content, or detach those pages, first.
```

Remove that content or detach those pages in that environment, then run `php craft up` again. A draft made there before the change can't be applied afterwards. It says to discard it and edit the page again.
