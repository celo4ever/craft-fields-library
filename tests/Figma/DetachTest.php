<?php

use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\build\Detach;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;

require_once __DIR__ . '/support.php';

// figma/detach makes an import the site's own: the headers Build wrote over its manifest and template, which say to
// correct it through overrides.json and rebuild, say where it came from instead; the rest of each file is unchanged.

it('rewrites the headers Build wrote over a manifest and a template, and nothing else of them', function () {
    $dir = fl_fg_fixture('area-cta') . '/expected/package/area-cta';
    $php = (string) file_get_contents("{$dir}/component.php");
    $twig = (string) file_get_contents("{$dir}/templates/default.twig");
    $source = ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'nodeId' => '61:1035'];
    $manifest = Detach::manifest($php, 'area-cta', $source, '2026-11-04');
    $template = Detach::template($twig, 'area-cta', $source, '2026-11-04');

    expect($manifest)->toStartWith("<?php\n\n// area-cta: a component of this site, imported from Figma (file KrkP1G5sLn8BNfmwEgMTyo node 61:1035)")
        ->and($manifest)->toContain('detached from its import on 2026-11-04 with `php craft fields-library/figma/detach area-cta`')
        ->and($manifest)->not->toContain('overrides.json')
        ->and(substr($manifest, strpos($manifest, "\nreturn [")))->toBe(substr($php, strpos($php, "\nreturn [")))
        ->and($template)->toStartWith("{#-\n  area-cta · default. Imported from Figma (file KrkP1G5sLn8BNfmwEgMTyo node 61:1035) and detached")
        ->and($template)->not->toContain('figma/build area-cta')
        ->and(substr($template, strpos($template, '  Context:')))->toBe(substr($twig, strpos($twig, '  Context:')));
});

it('leaves a header someone already rewrote as it is', function () {
    $php = "<?php\n\n// My own words about this component.\nreturn [];\n";
    $twig = "{#-\n  My own template.\n-#}\n<div></div>\n";

    expect(Detach::manifest($php, 'x', [], '2026-11-04'))->toBe($php)
        ->and(Detach::template($twig, 'x', [], '2026-11-04'))->toBe($twig);
});

it('records where a detached import came from: its Figma file, its node and the day it was detached', function () {
    $source = ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'Area', 'nodeId' => '61:1035', 'rootName' => 'CTA', 'lastModified' => '2026-10-21T18:49:26Z', 'fingerprint' => null];

    expect(Detach::origin('area-cta', $source, '2026-11-04'))->toBe([
        'schema' => Detach::ORIGIN_SCHEMA,
        'handle' => 'area-cta',
        'source' => ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'Area', 'nodeId' => '61:1035'],
        'detachedAt' => '2026-11-04',
    ]);
});

it('detaches a package on disk: its headers rewritten, its origin recorded, its lock and overrides deleted', function () {
    $dir = fl_fg_temp() . '/area-cta';
    $package = fl_fg_fixture('area-cta') . '/expected/package/area-cta';
    mkdir("{$dir}/templates", 0775, true);
    copy("{$package}/component.php", "{$dir}/component.php");
    copy("{$package}/templates/default.twig", "{$dir}/templates/default.twig");
    file_put_contents("{$dir}/" . ImportCatalog::LOCK, '{}');
    file_put_contents("{$dir}/overrides.json", '{}');
    $source = ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'Area', 'nodeId' => '61:1035'];

    $deleted = Detach::apply($dir, 'area-cta', $source, '2026-11-04');

    expect($deleted)->toBe([ImportCatalog::LOCK, 'overrides.json'])
        ->and(is_file("{$dir}/" . ImportCatalog::LOCK))->toBeFalse()
        ->and(is_file("{$dir}/overrides.json"))->toBeFalse()
        ->and(Artifact::read("{$dir}/" . ImportCatalog::ORIGIN, Detach::ORIGIN_SCHEMA))->toEqual(Detach::origin('area-cta', $source, '2026-11-04'))
        ->and((string) file_get_contents("{$dir}/component.php"))->toContain('detached from its import on 2026-11-04')
        ->and(str_replace("\n  ", ' ', (string) file_get_contents("{$dir}/templates/default.twig")))->toContain('and detached from its import on 2026-11-04');
});

it('refuses to detach an import whose lock gives no Figma file to record, naming why', function () {
    $warning = "The Figma lock /site/home-pricing/figma.lock.json cannot be read, so 'home-pricing' is not listed as an import: Syntax error";

    expect(FigmaController::detachRefusal('home-pricing', ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'X', 'nodeId' => '98:113'], []))->toBeNull()
        ->and(FigmaController::detachRefusal('home-pricing', null, [$warning, "… 'other' …"]))->toBe("The lock of 'home-pricing' gives no Figma file to record, so detaching it would lose where it came from: {$warning} Fix it first.")
        ->and(FigmaController::detachRefusal('home-pricing', null, []))->toContain('its manifest does not load.');
});
