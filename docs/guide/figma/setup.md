# Set up once

Claude Code does the work of an import, but it needs a few things in place first. It needs access to Figma, the plugin's instructions, and a way to measure what it builds. You set these up once per project, and connect each Figma file once. After that, importing a component is a request to Claude Code.

## In the project

1. **Create a Figma token.** In Figma, open your account's settings, then **Security**, and generate a personal access token. Choose its scopes by what you plan to do:

   | Scope | Needed for |
   |---|---|
   | `file_content:read` | Importing, and checking a file for changes. Always. |
   | `file_comments:read`, `file_comments:write` | Sending a review's problems to Figma as a comment. |
   | `file_dev_resources:read`, `file_dev_resources:write` | Linking an approved import to its review page in Figma. |
   | `webhooks:read`, `webhooks:write` | Letting Figma tell the site when a design changes. |

   Add it to your project's `.env` file as `FIGMA_TOKEN`. A token lasts 90 days at most, and its scopes can't be changed later, so when one is missing, create a new token. Claude Code reads the token through the importer and never prints it.

2. **Connect Figma's MCP server to Claude Code.** Claude Code reads a file's variables and text styles through it, because Figma's REST API shares them only on its Enterprise plan. To install Figma's plugin for Claude Code, run:

   ```bash
   claude plugin install figma@claude-plugins-official
   ```

   You can add the server by hand instead. Either way, sign in to Figma afterwards from Claude Code's `/mcp` menu. [Figma's guide](https://help.figma.com/hc/en-us/articles/39888612464151-Claude-Code-and-Figma-Set-up-the-MCP-server) explains each step.

3. **Install the plugin's skills.** They're the instructions Claude Code follows to prepare a Figma file and to import from it. Install them with the `skills/install` command:

   ```bash
   php craft fields-library/skills/install
   ```

   They're installed in `.claude/skills/`. Commit that folder, so every developer of the project has them.

4. **Add the CMS connector.** It lets Claude Code read an import's review and fix its presets after you've reviewed it. Add it with Claude Code's `mcp add` command:

   ```bash
   claude mcp add --scope project fields-library -- php craft fields-library/mcp
   ```

   In a DDEV project, end the command with `-- ddev craft fields-library/mcp` instead. The command writes the `.mcp.json` file, which you commit too.

5. **Add Playwright,** the browser Claude Code measures each import with. These two commands install it and its Chromium:

   ```bash
   npm install --save-dev @playwright/test
   npx playwright install chromium
   ```

   In a DDEV project, run the first one as `ddev npm install --save-dev @playwright/test`, and the second on your own machine.

You can ask Claude Code to run the commands of steps 3 to 5 for you:

```prompt
Install Fields Library's skills, add its CMS connector and add Playwright to this project, as steps 3 to 5 of its Set up once page say.
```

The connector then starts the next time you open `claude` in the project, once you approve it. The token and the sign-in to Figma stay with you, because they're your accounts.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`.

## For each Figma file

A component in Figma doesn't hold its own colours and type. It points to the file's variables and text styles, and its buttons are instances of the file's Button and Text link sets. So before the first import from a file, the site learns those once. Give Claude Code the file's link:

```prompt
Connect this Figma file to the site: <figma link>
```

Claude Code then:

1. **Checks the project** against the file, and tells you what's missing.
2. **Exports the file's foundations** through Figma's MCP server, and loads them into the Brand under their Figma names. The foundations are the file's colours, spacing, radii, text styles, text marks and content width. They become the Brand's, so the library's blocks use the file's fonts, sizes and colours too. When the file is loaded again later, it's compared with the Brand row by row. What you changed in the Brand is kept, and you're asked where both changed.
3. **Imports the Button and Text link sets** as style presets, one preset per style, so every button of every later import points to one of them. It measures each style against its variant in Figma before installing it.
4. **Builds the site's CSS** and checks the project again.

It backs up the database before it writes, and Claude Code asks you before any command your permission settings don't allow. When a set breaks one of the importer's rules, such as an underline drawn as a text decoration, it stops and tells you what to fix in Figma.

Connecting imports no component. If your link points at one, Claude Code connects the file first and asks before importing it, and it lists the file's other components as what you can ask for next.

Then look at the result yourself. The file's page in **Fields Library › Imports** lists each new preset under **Styles**, and **Fields Library › Presets › Button style** and **Link style** show them after the library's, under **Imported · <file name>**. Compare each with its variant in Figma, looking at its size, label, colours and hover. Every button of every import uses them, so a difference here shows up everywhere.

The next component of this file starts at [Import a component](importing.md). If the file is another design system, with its own Brand, tell Claude Code, because each system keeps its own Brand and style presets. [Changing an import later](updating.md#work-with-a-second-design-system) has the steps for a second design system.

[Importing by hand](by-hand.md#connect-the-figma-file-first) shows every command of this step, with its output.
