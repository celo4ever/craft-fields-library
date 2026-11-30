<?php

use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\model\FormSlot;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\packages\PackageModel;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Render/support.php';

// A form's place in an imported component, marked after the import (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md
// §2): overrides.json's model.form names a container, and the build adds the form node there, its prop and its field.
// The fixtures carry no corrections, so their goldens and the bench stay as Figma declares them.

// Pre:  $place is start or end, or null for no correction
// Post: returns the area-footer fixture's modules' output with its form placed in 'content' at $place
function fl_fs_footer(?string $place): array
{
    [$handle, $name] = fl_fg_fixture_case('area-footer');

    return fl_fg_run('area-footer', $handle, $name, null, $place === null ? [] : ['model' => ['form' => ['node' => 'content', 'place' => $place]]]);
}

describe('a form placed in an imported component', function () {
    it('gives the content a form prop under a node of its own, and the field fl_form', function () {
        $content = fl_fs_footer('start')['content'];

        expect($content['form'])->toEqual(['in' => 'content', 'place' => 'start', 'id' => 'form'])
            ->and($content['props']['form'])->toEqual(['kind' => 'form', 'label' => 'Form', 'handle' => 'form', 'node' => 'form', 'placeholder' => ''])
            ->and(array_values(array_filter($content['contentModel']['fields'], static fn (array $f): bool => $f['kit'] === 'form')))->toBe([
                ['field' => PackageModel::KIT['form'], 'handle' => 'form', 'kit' => 'form', 'label' => 'Form'],
            ])
            ->and(PackageModel::KIT['form'])->toBe('fl_form')
            ->and($content['issues'])->not->toContain(fn ($i) => $i['code'] === 'model.form.node');
    });

    it('puts the form field where the form shows, among the fields in document order', function (string $node, string $place, array $handles) {
        [$handle, $name] = fl_fg_fixture_case('area-footer');
        $content = fl_fg_run('area-footer', $handle, $name, null, ['model' => ['form' => ['node' => $node, 'place' => $place]]])['content'];

        expect(array_column($content['contentModel']['fields'], 'handle'))->toBe($handles);
    })->with([
        'the start of the content' => ['content', 'start', ['form', 'fl_area_footer_links', 'logo', 'copyright', 'year', 'rights']],
        'the end of the content' => ['content', 'end', ['fl_area_footer_links', 'logo', 'copyright', 'year', 'rights', 'form']],
        'the start of the credits, after the links' => ['credits', 'start', ['fl_area_footer_links', 'form', 'logo', 'copyright', 'year', 'rights']],
        'the end of the text, before the rights' => ['text', 'end', ['fl_area_footer_links', 'logo', 'copyright', 'year', 'form', 'rights']],
    ]);

    it('builds the form node first or last in its container, the form prop with its form sample, and the field', function (string $place) {
        $package = fl_fs_footer($place)['package'];
        $manifest = (string) $package['component.php'];
        $template = (string) $package['templates/default.twig'];
        $model = json_decode((string) $package['content-model.json'], true, 512, JSON_THROW_ON_ERROR);
        $include = "{% include '_fl/_fragments/form.twig' with {c: c, fl: fl, meta: meta, s: s, id: 'form', form: p.form} only %}";
        $lines = array_values(array_filter(array_map('trim', explode("\n", $template))));
        $at = array_search($include, $lines, true);

        expect($template)->toContain($include)
            ->and($manifest)->toContain("'type' => 'form'")
            ->and($manifest)->toContain("'source' => 'form'")
            // The form sample, which the prop previews and the form node is.
            ->and($manifest)->toContain("'kind' => 'form'")
            ->and(substr_count($manifest, "'sample' => 'form'"))->toBe(2)
            ->and(array_column($model['fields'], 'field', 'handle'))->toHaveKey('form')
            ->and(array_column($model['fields'], 'field', 'handle')['form'])->toBe('fl_form')
            // The include sits right after the content's opening tag, or right before its closing one.
            ->and($place === 'start' ? str_contains($lines[$at - 1], "fl.attrs(c, 'content')") : str_contains($lines[$at - 1], "fl.attrs(c, 'credits')") === false)->toBeTrue();
    })->with(['start', 'end']);

    it('previews the forms plugin\'s first form in the form node, first in the content', function () {
        [$handle, , $system] = fl_fg_fixture_case('area-footer');
        $html = fl_fg_preview($handle, fl_fs_footer('start')['package'], [], fl_fg_system($system)['registry']);
        $x = fl_rd_dom($html);
        $content = $x->query('//*[@data-fl-node="content"]')->item(0);
        $first = null;
        foreach ($content?->childNodes ?? [] as $child) {
            if ($child instanceof DOMElement) {
                $first = $child;
                break;
            }
        }

        expect($first?->getAttribute('data-fl-node'))->toBe('form')
            ->and($x->query('//*[@data-fl-node="form"]/form[@data-form="contact"][@data-inline]')->length)->toBe(1);
    });

    it('leaves the component as Figma declares it without the correction', function () {
        $run = fl_fs_footer(null);

        expect($run['content'])->not->toHaveKey('form')
            ->and($run['content']['props'])->not->toHaveKey('form')
            ->and((string) $run['package']['templates/default.twig'])->not->toContain('form.twig');
    });

    it('places no form, with model.form.node, where the place is no container outside the lists', function (string $node) {
        [$handle, $name] = fl_fg_fixture_case('area-footer');
        $content = fl_fg_run('area-footer', $handle, $name, null, ['model' => ['form' => ['node' => $node]]])['content'];
        $codes = array_column($content['issues'], 'code');

        expect($content)->not->toHaveKey('form')
            ->and($content['props'])->not->toHaveKey('form')
            ->and($codes)->toContain('model.form.node');
    })->with(['a text' => 'copyright', 'no such node' => 'nowhere', 'a list item' => 'textLink']);

    it('takes an id and a handle no node or field of the component has', function () {
        // The footer with its «year» text as node «form»: the form node takes another id.
        $structure = fl_fs_footer(null)['structure'];
        foreach ($structure['nodes'] as $i => $node) {
            $structure['nodes'][$i]['children'] = array_map(static fn (string $child): string => $child === 'year' ? 'form' : $child, $node['children']);
            if ($node['id'] === 'year') {
                $structure['nodes'][$i]['id'] = 'form';
                $structure['nodes'][$i]['label'] = 'Form';
            }
        }
        $content = (new Modeler())->model($structure, ['form' => ['node' => 'content', 'place' => 'end']]);

        $handles = array_column($content['contentModel']['fields'], 'handle');

        expect($content['props'])->toHaveKey('form')
            ->and($content['form']['id'])->toBe('form2')
            ->and($content['props']['form2']['kind'])->toBe('form')
            ->and($handles)->toBe(array_values(array_unique($handles)))
            ->and($content['form']['place'])->toBe('end');
    });
});

describe("figma/plan's tree", function () {
    $formLine = 'form <div> form → form field “Form” (form), placed after the import';

    it('shows no form without the correction', function () use ($formLine) {
        $run = fl_fs_footer(null);

        expect(FigmaController::planTree($run['structure'], $run['content']))->not->toContain(fn (string $line): bool => str_contains($line, $formLine));
    });

    it('shows the form where Build places it, the rest of the tree as without it', function (string $node, string $place, ?string $after, int $indent) use ($formLine) {
        [$handle, $name] = fl_fg_fixture_case('area-footer');
        $run = fl_fg_run('area-footer', $handle, $name, null, ['model' => ['form' => ['node' => $node, 'place' => $place]]]);
        $plain = fl_fs_footer(null);
        $lines = FigmaController::planTree($run['structure'], $run['content']);
        $at = array_search(str_repeat(' ', $indent) . $formLine, $lines, true);

        expect($at)->toBeInt()
            ->and($after === null ? $at === count($lines) - 1 : str_starts_with(trim($lines[$at - 1]), $after))->toBeTrue()
            ->and(array_values(array_filter($lines, static fn (string $line): bool => !str_contains($line, $formLine))))->toBe(FigmaController::planTree($plain['structure'], $plain['content']));
    })->with([
        'the start of the content' => ['content', 'start', 'content <div>', 6],
        'the end of the content, last' => ['content', 'end', null, 6],
        'the start of the credits' => ['credits', 'start', 'credits <div>', 8],
    ]);
});

describe('FormSlot::places', function () {
    it('lists the containers outside every list, in document order, and no list item or text', function () {
        expect(FormSlot::places(fl_fs_footer(null)['structure']['nodes']))->toBe(['section', 'content', 'links', 'credits', 'text']);
    });
});

describe('FormSlot::override', function () {
    it('writes model.form into a package with no corrections', function () {
        expect(FormSlot::override([], 'content', 'start'))->toBe([
            'schema' => Pipeline::OVERRIDES_SCHEMA,
            'model' => ['form' => ['node' => 'content', 'place' => 'start']],
        ]);
    });

    it('keeps every other correction, and replaces the form\'s place', function () {
        $before = [
            'schema' => Pipeline::OVERRIDES_SCHEMA,
            'interpret' => ['nodes' => ['1:2' => ['tag' => 'h2']]],
            'model' => ['props' => ['title' => ['label' => 'Headline']], 'form' => ['node' => 'content', 'place' => 'start']],
        ];

        expect(FormSlot::override($before, 'credits', 'end'))->toBe([
            'schema' => Pipeline::OVERRIDES_SCHEMA,
            'interpret' => ['nodes' => ['1:2' => ['tag' => 'h2']]],
            'model' => ['props' => ['title' => ['label' => 'Headline']], 'form' => ['node' => 'credits', 'place' => 'end']],
        ]);
    });

    it('takes the form out, and an emptied model section with it', function () {
        $only = ['schema' => Pipeline::OVERRIDES_SCHEMA, 'model' => ['form' => ['node' => 'content', 'place' => 'end']]];
        $more = ['schema' => Pipeline::OVERRIDES_SCHEMA, 'model' => ['props' => ['x' => ['label' => 'X']], 'form' => ['node' => 'content', 'place' => 'end']]];

        expect(FormSlot::override($only, null))->toBe(['schema' => Pipeline::OVERRIDES_SCHEMA])
            ->and(FormSlot::override($more, null))->toBe(['schema' => Pipeline::OVERRIDES_SCHEMA, 'model' => ['props' => ['x' => ['label' => 'X']]]]);
    });
});
