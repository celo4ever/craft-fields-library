<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * What a project needs before the importer can turn a Figma component into a page block, checked in the order an
 * import meets it (figma/doctor): the Figma token and, for one file, its access; the Brand's Figma foundations; the
 * file's button and link styles; admin changes; the folders a build writes; the import line; the site's CSS; and what
 * Verify renders and measures with. Each check is ok, missing (the import cannot go on until it is fixed) or warning (a part of the work
 * that needs it), with the commands or the action that fix it. Pure: the console gathers the facts.
 *
 * @internal
 */
final class Doctor
{
    public const OK = 'ok';

    public const MISSING = 'missing';

    public const WARNING = 'warning';

    /** The Node version Verify's scripts need (top-level await, createRequire, the Tailwind and Playwright packages). */
    public const NODE_MAJOR = 20;

    // Pre:  $facts holds token (bool), file (null without a source, else {fileKey, name|null, refusal|null}),
    //       foundations ({fileKey, fileName} of the Brand's Figma foundations, or null), styles (the file keys map.json
    //       holds button or link styles of), stylesPending (file key => the names of its map.json styles whose preset
    //       the site does not store), adminChanges (bool), folders (path => writable), line (bool), css
    //       {sources, brand, build: bool}, node (its version, or null), tailwind (bool) and playwright (bool: the site's
    //       node_modules holds @playwright/test, which Verify measures with)
    // Post: returns one {check, status, detail, fix} per check, in order, fix a list of commands or actions
    public static function checks(array $facts): array
    {
        $file = $facts['file'];
        $craft = ImportSteps::CRAFT;
        $checks = [];
        $add = static function (string $check, string $status, string $detail, array $fix = []) use (&$checks): void {
            $checks[] = ['check' => $check, 'status' => $status, 'detail' => $detail, 'fix' => $fix];
        };

        if (!$facts['token']) {
            $add('Figma token', self::MISSING, 'FIGMA_TOKEN is not set.', ["Add FIGMA_TOKEN to the project's .env: a Figma personal access token with file_content:read (the import line's Figma channel also takes file_comments:read and :write, file_dev_resources:read and :write, webhooks:read and :write)."]);
        } elseif ($file !== null && $file['refusal'] !== null) {
            $add('Figma token', self::MISSING, $file['refusal'], ['Use a token of an account that can open the file, with the scope Figma names.']);
        } else {
            $add('Figma token', self::OK, $file === null ? 'FIGMA_TOKEN is set.' : 'FIGMA_TOKEN opens ' . self::fileLabel($file) . '.');
        }

        $foundations = $facts['foundations'];
        $export = ["Export the file's variables and text styles to fields-library/figma/foundations.json (the figma-prepare skill does it through the Figma MCP).", "{$craft} fields-library/figma/foundations", "{$craft} fields-library/brand/export"];
        if ($foundations === null) {
            $add('Brand foundations', self::MISSING, "The Brand has no Figma foundations: the importer reads a file's colours, spacing and texts only through them.", $export);
        } elseif ($file !== null && $foundations['fileKey'] !== $file['fileKey']) {
            $add('Brand foundations', self::MISSING, "The Brand's foundations are of {$foundations['fileName']} ({$foundations['fileKey']}), not of " . self::fileLabel($file) . '.', [...$export, "Or load that design system's saved Brand: {$craft} fields-library/brand/load fields-library/brands/<system>.json"]);
        } else {
            $add('Brand foundations', self::OK, "The Brand's foundations are of {$foundations['fileName']} ({$foundations['fileKey']}).");
        }

        $styles = ["Pull each button or link set: {$craft} fields-library/figma/pull <set url> --handle=<set>", "{$craft} fields-library/figma/styles <set>", "{$craft} fields-library/presets/import fields-library/figma/styles/<set>.json"];
        if ($file === null) {
            $add('Button and link styles', $facts['styles'] === [] ? self::WARNING : self::OK, $facts['styles'] === [] ? 'No Figma file has its button or link styles imported.' : 'Imported for ' . count($facts['styles']) . ' Figma file(s): ' . implode(', ', $facts['styles']) . '.', $facts['styles'] === [] ? $styles : []);
        } elseif (!in_array($file['fileKey'], $facts['styles'], true)) {
            $add('Button and link styles', self::WARNING, 'No button or link set of ' . self::fileLabel($file) . ' is imported: a component that uses one stops at contract.button.', $styles);
        } elseif (($pending = $facts['stylesPending'][$file['fileKey']] ?? []) !== []) {
            $names = count($pending) === 1 ? $pending[0] : implode(', ', array_slice($pending, 0, -1)) . ' and ' . $pending[count($pending) - 1];
            $add('Button and link styles', self::WARNING, "{$names} of " . self::fileLabel($file) . ' are in map.json but not imported, so a component that uses one draws the default style instead.', ["{$craft} fields-library/presets/import fields-library/figma/styles/<set>.json, after vendor/bin/figma-verify <set> holds"]);
        } else {
            $add('Button and link styles', self::OK, 'The button and link styles of ' . self::fileLabel($file) . ' are imported.');
        }

        $add('Admin changes', $facts['adminChanges'] ? self::OK : self::MISSING, $facts['adminChanges'] ? 'Admin changes are allowed: an install can write Project Config.' : 'Admin changes are not allowed here: an install writes Project Config.', $facts['adminChanges'] ? [] : ['Import and install in the environment where allowAdminChanges is on (dev), then deploy Project Config.']);

        $blocked = array_keys(array_filter($facts['folders'], static fn (bool $writable): bool => !$writable));
        $add('Folders', $blocked === [] ? self::OK : self::MISSING, $blocked === [] ? 'The components and migrations folders can be written.' : 'These cannot be written: ' . implode(', ', $blocked) . '.', $blocked === [] ? [] : ['Make them writable by the user Craft runs as.']);

        $add('Import line', $facts['line'] ? self::OK : self::WARNING, $facts['line'] ? 'The import line is installed (the CP review of each import).' : "The import line's tables are missing: imports work, their CP review does not.", $facts['line'] ? [] : ["{$craft} up"]);

        $css = $facts['css'];
        if (!$css['sources'] || !$css['brand']) {
            $add('Site CSS', self::MISSING, "The site's generated CSS files are missing (" . implode(', ', array_keys(array_filter(['_fl-sources.css' => !$css['sources'], '_fl-brand.css' => !$css['brand']]))) . ').', ["{$craft} fields-library/brand/export", "{$craft} fields-library/css/export", "{$craft} fields-library/install/frontend   # the site's CSS entry that imports them, or what its own lacks"]);
        } else {
            $add('Site CSS', $css['build'] ? self::OK : self::WARNING, $css['build'] ? "The site's CSS is generated and built." : "The site's CSS is generated but not built: css/verify reads the build.", $css['build'] ? [] : ["npm run build   # the site's front-end build"]);
        }

        $nodeOk = $facts['node'] !== null && (int) ltrim($facts['node'], 'v') >= self::NODE_MAJOR;
        $verify = match (true) {
            !$nodeOk => [self::WARNING, 'Verify (vendor/bin/figma-verify) needs Node ' . self::NODE_MAJOR . ' or later here' . ($facts['node'] === null ? '; none is on the PATH.' : "; this is {$facts['node']}."), ['Install Node ' . self::NODE_MAJOR . ' or later where Craft runs.']],
            !$facts['tailwind'] => [self::WARNING, "Verify compiles a render's CSS with the site's Tailwind, which node_modules lacks.", ['npm install   # the site has tailwindcss and @tailwindcss/vite (or @tailwindcss/node) among its devDependencies']],
            // The browser itself cannot be seen from here: Playwright installs it on the machine that measures.
            !$facts['playwright'] => [self::WARNING, "Verify renders an import but cannot measure it: the site's node_modules lacks @playwright/test.", ['npm install --save-dev @playwright/test   # where the site runs npm (ddev npm in a DDEV project)', 'npx playwright install chromium   # on the machine that runs vendor/bin/figma-verify: the host, not a container']],
            default => [self::OK, "Node {$facts['node']}, the site's Tailwind and Playwright can render and measure for Verify.", []],
        };
        $add('Verify', ...$verify);

        return $checks;
    }

    // Pre:  $checks are checks()'s
    // Post: returns whether an import can go on: no check is missing
    public static function ready(array $checks): bool
    {
        return !in_array(self::MISSING, array_column($checks, 'status'), true);
    }

    // Pre:  $file is a facts file
    // Post: returns its name, as one line (a file's editors name it), and key, or its key alone
    private static function fileLabel(array $file): string
    {
        return ($file['name'] ?? null) !== null ? Naming::line((string) $file['name']) . " ({$file['fileKey']})" : $file['fileKey'];
    }
}
