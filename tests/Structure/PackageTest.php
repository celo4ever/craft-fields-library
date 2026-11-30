<?php

use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructurePackage;
use celo4ever\fieldslibrary\packages\structure\TemplateWriter;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// A structure package as a whole (docs/specs/STRUCTURE-MODE.md §4.3): its files equal the fixture's goldens
// (FL_UPDATE_GOLDENS=1 rewrites them), it passes the package validator, renders in the preview and on the site, and its
// template writes no look of its own (P15).

require_once __DIR__ . '/support.php';
require_once __DIR__ . '/../Packages/support.php';
require_once __DIR__ . '/../Looks/support.php';

// Pre:  $case names a fixture
// Post: returns its package's files
function fl_sp_files(string $case): array
{
    return StructurePackage::files(StructureDocument::read(fl_sd_fixture($case)), RenderHarness::registry());
}

it('writes the files of its golden, and no other', function (string $case) {
    $files = fl_sp_files($case);
    $expected = FL_STRUCTURE_FIXTURES . "/{$case}/expected";
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        if (is_dir($expected)) {
            fl_sd_remove($expected, FL_STRUCTURE_FIXTURES . "/{$case}", 'expected');
        }
        foreach ($files as $path => $bytes) {
            @mkdir(dirname("{$expected}/{$path}"), 0775, true);
            file_put_contents("{$expected}/{$path}", $bytes);
        }
    }
    $golden = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($expected, FilesystemIterator::SKIP_DOTS)) as $file) {
        $golden[substr($file->getPathname(), strlen($expected) + 1)] = (string) file_get_contents($file->getPathname());
    }
    ksort($golden);
    ksort($files);

    expect($files)->toBe($golden);
})->with(fl_sd_cases());

it('passes the package validator', function (string $case) {
    $dir = fl_pk_write(StructureDocument::read(fl_sd_fixture($case))['handle'], fl_sp_files($case));

    expect(fl_pk_check($dir))->toBe([]);
    fl_pk_remove($dir);
})->with(fl_sd_cases());

it('renders in the preview with its labels as placeholders and each element hooked, and on the site without hooks', function () {
    $dir = fl_pk_write('pricing-cards', fl_sp_files('list'));
    $preview = fl_pk_render($dir);
    $site = fl_pk_render($dir, RenderEngine::MODE_SITE);

    expect($preview)->toContain('Title</h2>')
        ->and(substr_count($preview, 'Plan name</p>'))->toBe(3)
        ->and($preview)->toContain('data-fl-node="plans"')
        ->and($preview)->toContain('data-fl-node="plan"')
        ->and($site)->not->toContain('data-fl-node');
    fl_pk_remove($dir);
});

it('renders a box as its tag, an image\'s box and a button through their fragments', function () {
    $boxes = fl_pk_write('nested-boxes', fl_sp_files('boxes'));
    $image = fl_pk_write('image-block', fl_sp_files('image'));
    $button = fl_pk_write('button-block', fl_sp_files('button'));

    expect(fl_pk_render($boxes))->toStartWith('<section ')
        ->and(fl_pk_render($boxes))->toContain('<header ')
        ->and(fl_pk_render($image))->toContain('data-fl-node="visual"')
        ->and(fl_pk_render($button))->toContain('Call to action');
    array_map('fl_pk_remove', [$boxes, $image, $button]);
});

it('writes templates with no look of their own: every element through fl.attrs()', function () {
    $paths = glob(FL_STRUCTURE_FIXTURES . '/*/expected/templates/default.twig') ?: [];

    expect($paths)->not->toBe([])
        ->and(fl_p15_template_looks($paths, FL_STRUCTURE_FIXTURES . '/'))->toBe([]);
});

it('writes into its template only the ids it generated and its own tags, never a label', function () {
    $template = TemplateWriter::template(StructureDocument::read(fl_sd_fixture('list')));

    expect($template)->not->toContain('Plan name')
        ->and($template)->not->toContain('Pricing cards')
        ->and($template)->toContain("{% for item in p.plans %}")
        ->and($template)->toContain("item.planName")
        ->and($template)->toContain("{% include '_fl/_fragments/button.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'planButton', link: item.planButton} only %}");
});

it('tells, as a package problem, a file that differs from what its structure.json writes', function () {
    $dir = fl_pk_write('pricing-cards', fl_sp_files('list'));
    $clean = fl_pk_check($dir);
    file_put_contents("{$dir}/templates/default.twig", file_get_contents("{$dir}/templates/default.twig") . "<p>by hand</p>\n");
    $problems = fl_pk_check($dir);

    expect($clean)->toBe([])
        ->and(array_column($problems, 'code'))->toBe(['structure.drift'])
        ->and($problems[0]['path'])->toBe('templates/default.twig');
    fl_pk_remove($dir);
});


it('gives each of two lists its own layout element uid', function () {
    $document = fl_sd_fixture('list');
    $steps = $document['root']['children'][1];
    $steps['id'] = 'steps';
    $steps['label'] = 'Steps';
    $steps['item'] = ['id' => 'step', 'kind' => 'box', 'tag' => 'div', 'label' => 'Step', 'children' => [['id' => 'stepName', 'kind' => 'text', 'tag' => 'p', 'label' => 'Step name']]];
    $document['root']['children'][] = $steps;
    $model = \celo4ever\fieldslibrary\packages\PackageModel::complete('pricing-cards', \celo4ever\fieldslibrary\packages\structure\ContentModelWriter::model(StructureDocument::read($document)));
    $lists = array_values(array_filter($model['fields'], static fn (array $field): bool => $field['kit'] === 'list'));

    expect($lists)->toHaveCount(2)
        ->and($lists[0]['uid'])->not->toBe($lists[1]['uid']);
});
