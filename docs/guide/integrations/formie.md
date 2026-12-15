# Formie

A contact form on a page or a newsletter in the footer are Formie forms, shown by Fields Library and styled with presets like any other block.

The two plugins split the work. [Formie](https://plugins.craftcms.com/formie) owns the form itself, with its fields and rows, its validation and messages, its submissions, spam protection and notifications. Fields Library puts the form on the page and gives it its look.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`, `ddev composer` and `ddev npm`.

## Set Formie up

1. Install it:

   ```bash
   composer require verbb/formie
   php craft plugin/install formie
   ```

   Craft stores a plugin's licence key in Project Config, so enter an environment variable in its licence field to keep the key out of git.
2. Add a `config/formie.php` file that turns its cascade layers on:

   ```php
   <?php
   return [
       'useCssLayers' => true,
   ];
   ```

   Without it, Formie's styles load outside any cascade layer, and unlayered CSS always wins over layered CSS. The next step would then have nothing to rank Formie's styles against, and a preset's classes would never win over Formie's own look.
3. Build again with `npm run build`, then run the `php craft fields-library/css/verify` command. The build writes the `src/css/_fl-layers.css` file, which ranks Formie's styles below Tailwind's classes, so a preset's classes win over Formie's own look. The `app.css` file that the `php craft fields-library/install/frontend` command writes imports that file first. If your `app.css` is your own, add `@import "./_fl-layers.css";` before Tailwind. While the order is wrong, the `css/verify` command fails and names the layer.
4. Make the form in **Formie › Forms › New form**. In Formie's builder, you choose which fields share a row, the submit button's label and its **Submit Button Placement** (the end of the last row, for a newsletter on one line), the messages and the notifications. A new form sends no email until you add a notification.

> [!TIP]
> For a form below the first screen, such as a footer newsletter, set **Submission Method** to **Ajax (Client-side)** in the builder's **Behaviour** settings. After a page reload, Formie opens the page at its top, and the visitor never sees the success message.

## Add a form to a page

1. Open the page in **Entries** and, under **Sections**, open a section or add one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Form**.
3. Write a **Title** and a **Description** if the form needs them.
4. In **Form**, pick one of Formie's forms.
5. In **Preset**, choose **Stacked**, the title above the form, or **Split**, the title beside it from desktop width (1024 px). Then click **Save**.

The block keeps the form's handle, so it still finds the form after you move your forms to another environment with Formie's export and import.

To put a newsletter in the footer, go to **Globals › Library · Footer** and choose a footer preset with a form. Those are the presets under **With form**, which are **Newsletter column**, **Newsletter top** and **Newsletter band**. Then write its **Form title** and **Form text**, and pick the form in its **Form** field. A footer preset without a form never shows it, and if no form is picked, the form box shows only its texts. A form whose submit button ends its last row shows on one line from 640 px, with the button level with its field. Keep in mind that a form in the footer loads Formie's script and styles on every page.

## What the preset styles

Open the preset in **Fields Library › Presets › Form**, or a Footer preset under **With form**. The form is an element of the tree, and each of its parts is an element you style like any other:

![The Stacked Form preset with its Text field selected, showing the form's parts in the tree, Formie's Contact form in the preview, and the Focus, Error and Disabled tabs](../images/formie-editor.png)

| Element | What it is |
|---|---|
| **Sample drawing** | The drawing the preview shows in place of a form when the site has none yet |
| **Success message**, **Error message** | The message after a submit, when it's saved or has errors |
| **Rows**, **Row**, **Field** | The gaps between rows, between a row's fields, and inside a field |
| **Label**, **Required mark**, **Instructions**, **Field error** | A field's texts |
| **Text field**, **Text area**, **Select** | The controls, with their type, colours, padding, border, radius, shadow, placeholder colour and, on a text area, its resize handle |
| **Options**, **Option** | The choices of a checkbox, radio or agree field, whose box Formie still renders |
| **Row buttons** | The buttons when they end the last row |
| **Buttons**, **Submit** | The buttons below the rows. **Submit** takes a button style |

A part the preset leaves unstyled keeps Formie's look. The shipped presets give the parts the Brand's spacing and type, put the controls on white with the Brand's medium radius, and give **Submit** the **Primary** button style, so the form's button matches your site's other buttons. They leave the colours of borders, labels, required marks, errors and messages to Formie, which takes them from your Brand and shows errors in its own red.

In **Preview content**, you choose the form that the preview and the thumbnails show. It's either **First form**, which is Formie's first by title, or one you pick. This choice never reaches the site.

## Focus, errors and disabled

A form's controls have more tabs next to **Base** and **Hover**. They're **Focus** and **Disabled**, which buttons and links have too, and **Error**. Each one shows only on an element that can take it, and changes its colours, shadow, opacity and outline.

Every part inside a field can follow its field, when you choose **Its field** under **Activates on**. For example, a label can change colour while its field has the focus or an error. A control can also follow **This element**, which is its own focus or error.

An **Option**, the text of a checkbox, radio or agree field, has **Focus** › **Its control**: its look while its checkbox or radio has the keyboard focus, or while a link in its text has it. Formie hides the real checkbox or radio and draws its box beside the text, so the option shows the focus for it. The shipped presets draw the focus ring there, which stays in a system's high-contrast mode. The preview can't show this look: try it on a page with the Tab key.

The preview shows every other state. **Focus** shows the fields focused, and **Error** shows the form's real errors, as does selecting **Field error** or **Error message**. Selecting **Success message** shows the form as sent. Nothing is sent or saved.

## The Brand on Formie's look

Every form the Form module or the footer shows is styled with your Brand, and there's nothing to set in Formie. The form gets the principal font and body size, the primary and neutral colours (Formie's primary colour is your primary buttons'), the radii, field edges in neutral 500, and a two-colour focus ring that stands out on a light or a dark background. A Brand change reaches the forms the same way it reaches every block.

To change what Formie draws its own controls with, such as a checked box's tick, the focus ring or the field edges, select the **Form** element in the preset and open **Form theme**. There you set the form's accent and its hover, field edge, focus ring, headings, text, muted text, links, button text, corners and text style. Each value starts as the Brand's and applies to every part the preset leaves unstyled, so a form with no theme of its own looks as described above. Keep the field edge and the focus ring at 3:1 against the background (WCAG 1.4.11 and 2.4.11).

A form inside a Section band, or inside a box with its own **Background tone**, follows that background. Its titles, texts and links take the colours the band gives every text, while Formie's white fields keep the page's. The error and success colours stay Formie's, because the Brand has none, but on a grey, dark or Brand background the errors take a shade of Formie's red that stays readable there. A form your own templates render outside the module keeps Formie's own look.

## Missing forms

- **Without Formie**, the block shows its title and description, and no form. Its **Form** field says that no forms plugin is enabled, and keeps the form it held, so saving the entry loses nothing.
- **A form deleted in Formie** shows nothing either. In the field, it's marked **Form not found**.

## Add a form to an imported component

A component imported from Figma has no form until you give it a place, once, after the import:

1. In the component's preset editor, select the element that should hold the form, and in its **Form** section click **At the start** or **At the end**. This needs an admin, where the `allowAdminChanges` setting is on.

   From the console, the `figma/form` command does the same. By default, it places the form at the end. To place it at the start, add the `--place=start` option:

   ```bash
   php craft fields-library/figma/form <handle> <element> --place=start
   ```

   If you leave `<element>` out, the command lists the elements that can hold a form.
2. Back up the database with `php craft db/backup`, then apply the migration this writes, with `php craft up` or in **Utilities › Migrations**. Reload the editor.
3. Pick the form in the block's new **Form** field, or the global's.

Its parts are styled as above. A new import keeps the place. To take the form out, click **Remove the form**, or add the command's `--remove` option.

## Test a form

- **"Submission saved." isn't proof.** Formie turns down a submission sent faster than its **Minimum Submit Time** (3 seconds, in Formie's **Spam Protection** settings), and still shows the success message. Wait a moment before sending, then look in **Formie › Submissions**.
- **Notifications wait in Craft's queue.** To send them, run `php craft queue/run` or load a Control Panel page.
- **The Phone Number field** adds about 207 KB to the page, for its country list and number checks. Use a plain text field when you don't need them.
