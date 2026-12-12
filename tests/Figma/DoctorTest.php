<?php

use celo4ever\fieldslibrary\figma\Doctor;
use celo4ever\fieldslibrary\figma\ImportSteps;

// What a project needs before the importer can turn a Figma component into a page block (figma/doctor), and the one
// sequence every place prints (ImportSteps): each check ok, missing or a warning, with what fixes it.

// Pre:  $changes override the facts of a project ready to import from file Area1
// Post: returns check => {status, detail, fix} of Doctor::checks()
function fl_dr_checks(array $changes = []): array
{
    $facts = $changes + [
        'token' => true,
        'file' => ['fileKey' => 'Area1', 'name' => 'Area', 'refusal' => null],
        'foundations' => ['fileKey' => 'Area1', 'fileName' => 'Area'],
        'styles' => ['Area1'],
        'stylesPending' => [],
        'adminChanges' => true,
        'folders' => ['/site/fields-library/components' => true, '/site/migrations' => true],
        'line' => true,
        'css' => ['sources' => true, 'brand' => true, 'build' => true],
        'node' => 'v26.12.1',
        'tailwind' => true,
        'playwright' => true,
    ];

    return array_column(Doctor::checks($facts), null, 'check');
}

it('finds a project ready to import from a file whose foundations and styles it has', function () {
    $checks = fl_dr_checks();

    expect(array_keys($checks))->toBe(['Figma token', 'Brand foundations', 'Button and link styles', 'Admin changes', 'Folders', 'Import line', 'Site CSS', 'Verify'])
        ->and(array_unique(array_column($checks, 'status')))->toBe([Doctor::OK])
        ->and($checks['Figma token']['detail'])->toBe('FIGMA_TOKEN opens Area (Area1).')
        ->and(Doctor::ready(array_values($checks)))->toBeTrue();
});

it('stops an import at what is missing, each with what fixes it', function () {
    $checks = fl_dr_checks([
        'token' => false,
        'foundations' => ['fileKey' => 'Ilum1', 'fileName' => 'Ilumnia'],
        'adminChanges' => false,
        'folders' => ['/site/migrations' => false],
        'css' => ['sources' => false, 'brand' => true, 'build' => false],
    ]);

    expect($checks['Figma token']['status'])->toBe(Doctor::MISSING)
        ->and($checks['Figma token']['fix'][0])->toContain('file_content:read')
        ->and($checks['Brand foundations']['status'])->toBe(Doctor::MISSING)
        ->and($checks['Brand foundations']['detail'])->toBe("The Brand's foundations are of Ilumnia (Ilum1), not of Area (Area1).")
        ->and($checks['Brand foundations']['fix'])->toContain('php craft fields-library/figma/foundations')
        ->and($checks['Admin changes']['status'])->toBe(Doctor::MISSING)
        ->and($checks['Folders']['detail'])->toBe('These cannot be written: /site/migrations.')
        ->and($checks['Site CSS']['detail'])->toBe("The site's generated CSS files are missing (_fl-sources.css).")
        ->and(Doctor::ready(array_values($checks)))->toBeFalse();
});

it('names Figma\'s refusal, and warns of what only part of the work needs', function () {
    $checks = fl_dr_checks([
        'file' => ['fileKey' => 'Area1', 'name' => null, 'refusal' => 'Figma refused it (403): the token lacks the scope file_content:read.'],
        'styles' => [],
        'line' => false,
        'node' => 'v18.20.0',
    ]);

    expect($checks['Figma token']['detail'])->toBe('Figma refused it (403): the token lacks the scope file_content:read.')
        ->and($checks['Button and link styles']['status'])->toBe(Doctor::WARNING)
        ->and($checks['Button and link styles']['fix'][1])->toBe('php craft fields-library/figma/styles <set>')
        ->and($checks['Import line'])->toBe(['check' => 'Import line', 'status' => Doctor::WARNING, 'detail' => "The import line's tables are missing: imports work, their CP review does not.", 'fix' => ['php craft up']])
        ->and($checks['Verify']['detail'])->toBe('Verify (vendor/bin/figma-verify) needs Node 20 or later here; this is v18.20.0.');
});

it('warns that Verify renders but cannot measure without the project\'s Playwright, with the two commands that add it (#168)', function () {
    $checks = fl_dr_checks(['playwright' => false]);

    expect($checks['Verify']['status'])->toBe(Doctor::WARNING)
        ->and($checks['Verify']['detail'])->toBe("Verify renders an import but cannot measure it: the site's node_modules lacks @playwright/test.")
        ->and($checks['Verify']['fix'])->toBe([
            'npm install --save-dev @playwright/test   # where the site runs npm (ddev npm in a DDEV project)',
            'npx playwright install chromium   # on the machine that runs vendor/bin/figma-verify: the host, not a container',
        ])
        ->and(fl_dr_checks()['Verify']['detail'])->toBe("Node v26.12.1, the site's Tailwind and Playwright can render and measure for Verify.")
        ->and(Doctor::ready(array_values($checks)))->toBeTrue();
});

it('warns of the styles map.json maps that the site never imported, naming them, with the import that adds them', function () {
    $checks = fl_dr_checks(['stylesPending' => ['Area1' => ['Button · Filled', 'Button · Outline']]]);

    expect($checks['Button and link styles']['status'])->toBe(Doctor::WARNING)
        ->and($checks['Button and link styles']['detail'])->toBe('Button · Filled and Button · Outline of Area (Area1) are in map.json but not imported, so a component that uses one draws the default style instead.')
        ->and($checks['Button and link styles']['fix'])->toBe([ImportSteps::CRAFT . ' fields-library/presets/import fields-library/figma/styles/<set>.json, after vendor/bin/figma-verify <set> holds']);
});

it('checks the project alone, without a file, listing the files whose styles it has', function () {
    $checks = fl_dr_checks(['file' => null, 'styles' => ['Area1', 'Ilum1']]);

    expect($checks['Figma token']['detail'])->toBe('FIGMA_TOKEN is set.')
        ->and($checks['Brand foundations']['status'])->toBe(Doctor::OK)
        ->and($checks['Button and link styles']['detail'])->toBe('Imported for 2 Figma file(s): Area1, Ilum1.')
        ->and(fl_dr_checks(['file' => null, 'foundations' => null])['Brand foundations']['status'])->toBe(Doctor::MISSING);
});

it('writes one import sequence: check, import, then install, the front end last', function () {
    expect(ImportSteps::sequence('Area1', '61:1035', 'area-cta'))->toBe([
        'php craft fields-library/figma/doctor Area1/61:1035',
        'php craft fields-library/figma/import Area1/61:1035 --handle=area-cta',
        'php craft db/backup',
        'php craft up',
        'php craft project-config/diff',
        'php craft fields-library/css/export',
        "npm run build   # the site's front-end build",
        'php craft fields-library/css/verify',
    ])
        ->and(ImportSteps::installable())->toBe(array_slice(ImportSteps::install(), 0, 4))
        ->and(ImportSteps::installable()[3])->toBe('php craft fields-library/css/export');
});

it('names the step after a pull: a button or link set becomes style presets, any other set is planned', function () {
    expect(ImportSteps::afterPull('button', 'CMS: button'))->toBe('php craft fields-library/figma/styles button')
        ->and(ImportSteps::afterPull('text-link', "A text link.\nCMS: link"))->toBe('php craft fields-library/figma/styles text-link')
        ->and(ImportSteps::afterPull('home-hero', null))->toBe('php craft fields-library/figma/plan home-hero')
        ->and(ImportSteps::afterPull('footer', 'CMS: global'))->toBe('php craft fields-library/figma/plan footer');
});

// Every command a message, a report or a generated file tells a reader to run is spelled as ImportSteps::CRAFT
// spells it: a translation key or a sprintf format cannot interpolate the constant, so the strings hold its text.
it('spells every command its strings tell a reader to run with ImportSteps::CRAFT\'s prefix', function () {
    $bare = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
                && preg_match('/(?<![a-z\/{.-])(?<!php )(?<!ddev )craft (?:fields-library\/|up\b)/', $token[1]) === 1) {
                $bare[] = substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1) . ':' . $token[2];
            }
        }
    }

    expect(ImportSteps::CRAFT)->toBe('php craft')
        ->and($bare)->toBe([], 'a command spelled «craft …» where the plugin writes «php craft …»');
});

it('names the step after a plan: what the design still lacks when it has an error, else the build', function () {
    expect(ImportSteps::afterPlan('pricing', true))->toBe('php craft fields-library/figma/prepare pricing')
        ->and(ImportSteps::afterPlan('home-hero', false))->toBe('php craft fields-library/figma/build home-hero --dry-run');
});
