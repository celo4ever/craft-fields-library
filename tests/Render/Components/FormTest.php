<?php

use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\render\views\FormView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayFormProvider;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The Form template (src/components/form/templates/default.twig) and its form fragment: the forms plugin's form in the
// 'form' node on the site, nothing at all without one, and in the preview the preset's form sample, else the plugin's
// first form, or the neutral sample without one (docs/internal/integrations/FORMS-PLUGINS.md §18.5).

describe('form · default on the site', function () {
    it('renders the chosen form through the forms plugin inside the form node, after the titles', function () {
        $forms = new ArrayFormProvider();
        $x = fl_rd_dom((string) RenderHarness::make(['forms' => $forms])->engine->renderBlock(fl_form_block()));
        $layout = '/html/body/div[@id="r"]/div/div';

        expect($x->query($layout . '/div[1]//h2')->item(0)?->textContent)->toBe('Contact.')
            ->and($x->query($layout . '/div[1]//div/p')->item(0)?->textContent)->toBe('Write to us.')
            ->and($x->query($layout . '/div[2]/form[@data-form="contact"]')->length)->toBe(1)
            ->and($forms->rendered)->toBe(['contact'])
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('renders no form node, and keeps the titles, for a handle the plugin has no form for or for no form', function (?string $handle) {
        $forms = new ArrayFormProvider();
        $x = fl_rd_dom((string) RenderHarness::make(['forms' => $forms])->engine->renderBlock(fl_form_block($handle)));

        expect($x->query('//form')->length)->toBe(0)
            ->and($x->query('/html/body/div[@id="r"]/div/div/div')->length)->toBe(1)
            ->and($x->query('//h2')->item(0)?->textContent)->toBe('Contact.')
            ->and($forms->rendered)->toBe($handle === null ? [] : [$handle]);
    })->with(['unknown handle' => 'gone', 'no form' => null]);

    it('asks the forms plugin for nothing when the form node is hidden on every breakpoint', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $settings = fl_rd_hidden($h->presets->byHandle('form', 'stacked')->settings, 'form');
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $settings]));

        expect($x->query('//form')->length)->toBe(0)
            ->and($forms->rendered)->toBe([]);
    });
});

describe('form · default in preview mode', function () {
    it('previews the forms plugin\'s first form in the form node, its stylesheets carried in the markup', function (string $handle) {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $h = RenderHarness::make(['forms' => $forms]);
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', $h->presets->byHandle('form', $handle), ['mode' => 'preview']));

        expect($x->query('//div[@data-fl-node="form"]/form[@data-form="contact"][@data-inline]')->length)->toBe(1)
            ->and($x->query('//h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Get in touch')
            ->and($forms->rendered)->toBe(['contact inline']);
    })->with(['stacked', 'split']);

    it('previews the form its form sample names, and the first form for a handle the plugin has no form for', function (string $sample, string $shown) {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $h = RenderHarness::make(['forms' => $forms]);
        $settings = ['samples' => ['form' => $sample]] + $h->presets->byHandle('form', 'stacked')->settings;
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));

        expect($x->query('//div[@data-fl-node="form"]/form[@data-form="' . $shown . '"][@data-inline]')->length)->toBe(1)
            ->and($forms->rendered)->toBe(["{$shown} inline"]);
    })->with(['a form' => ['newsletter', 'newsletter'], 'a form gone' => ['gone', 'contact']]);

    it('renders the block\'s form on the site, never the form sample', function () {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $h = RenderHarness::make(['forms' => $forms]);
        $settings = ['samples' => ['form' => 'newsletter']] + $h->presets->byHandle('form', 'stacked')->settings;
        $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $settings]);

        expect($forms->rendered)->toBe(['contact']);
    });

    it('previews the neutral sample outside the CP and the console, whatever the forms plugin holds or the sample names: a public preview shows no form anyone can send (SECURITY-REVIEW-2026-11.md, site note 4)', function () {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $h = RenderHarness::make(['forms' => $forms, 'previewForms' => false]);
        $named = ['samples' => ['form' => 'newsletter']] + $h->presets->byHandle('form', 'stacked')->settings;
        $default = fl_rd_dom((string) $h->engine->renderPreset('form', $h->presets->byHandle('form', 'stacked'), ['mode' => 'preview']));
        $sampled = fl_rd_dom((string) $h->engine->renderPreset('form', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $named]));
        $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $named]);

        expect($default->query('//div[@data-fl-node="form"]/img')->item(0)?->getAttribute('src'))->toBe(FormView::sample()->sampleSrc())
            ->and($default->query('//form')->length)->toBe(0)
            ->and($sampled->query('//form')->length)->toBe(0)
            ->and($forms->rendered)->toBe(['contact']);
    });

    it('previews the neutral sample in the form node when the forms plugin has no form', function () {
        $forms = new ArrayFormProvider([]);
        $h = RenderHarness::make(['forms' => $forms]);
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', $h->presets->byHandle('form', 'stacked'), ['mode' => 'preview']));
        $img = $x->query('//div[@data-fl-node="form"]/img')->item(0);

        expect($img?->getAttribute('src'))->toBe(FormView::sample()->sampleSrc())
            ->and($img?->getAttribute('alt'))->toBe('')
            ->and($x->query('//form')->length)->toBe(0)
            ->and($forms->rendered)->toBe([]);
    });
});

describe('form · the parts the forms plugin draws', function () {
    it('gives the plugin no part on the site while the preset styles none, so the form renders as the plugin draws it', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => fl_form_bare($h->presets->byHandle('form', 'stacked')->settings)]);

        expect($forms->parts)->toBe([[]]);
    });

    it('gives the plugin a styled part\'s classes on the site, and no hooks', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $settings = fl_form_bare($h->presets->byHandle('form', 'stacked')->settings);
        $settings['nodes']['form.label'] = ['style' => ['fontWeight' => 'bold']];
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $settings]));

        expect($forms->parts[0])->toBe(['label' => ['classes' => 'font-bold', 'attributes' => []]])
            ->and($x->query('//form/label[@data-part="label"][@class="font-bold"]')->length)->toBe(1)
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('gives every part the editor\'s hooks in the preview, each a server node', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $h->engine->renderPreset('form', $h->presets->byHandle('form', 'stacked'), ['mode' => 'preview']);
        $hooks = static fn (string $part): array => ['classes' => '', 'attributes' => ['data-fl-node' => "form.{$part}", 'data-fl-static' => '', 'data-fl-server' => true]];

        expect(array_keys($forms->parts[0]))->toBe(FormProvider::PARTS)
            ->and($forms->parts[0]['error'])->toBe($hooks('error'))
            ->and($forms->parts[0]['label']['attributes'])->toBe($hooks('label')['attributes'])
            ->and($forms->parts[0]['submit']['attributes'])->toBe($hooks('submit')['attributes']);
    });

    it('ships Stacked and Split with the parts in the Brand\'s type, spacing and controls, the library\'s button, and the plugin\'s state colours', function (string $handle) {
        $nodes = RenderHarness::make()->presets->byHandle('form', $handle)->settings['nodes'];
        $parts = array_filter($nodes, static fn (string $id): bool => str_starts_with($id, 'form.'), ARRAY_FILTER_USE_KEY);
        $colours = static fn (string $id): array => array_intersect_key($parts[$id]['style'] ?? [], array_flip(['textColor', 'borderColor', 'bgColor', 'outlineColor', 'boxShadow']));

        expect(array_keys($parts))->toBe(['form.sample', 'form.rows', 'form.row', 'form.field', 'form.label', 'form.instructions', 'form.input', 'form.textarea', 'form.select', 'form.options', 'form.option', 'form.submit'])
            // A submit ending the last row is lined up with its field by the runtime under any Brand (HOOKS.md §12),
            // so the preset gives it no offset of its own.
            ->and($parts['form.input']['style']['placeholderColor'])->toBe('neutral-500')
            ->and($parts['form.submit'])->toBe(['ref' => RenderHarness::make()->presets->byHandle('button-style', 'primary')->uid])
            // D2 (docs/integrations/FORMS-PRESET-LOOK.md): the label, the borders, the errors and the messages keep the
            // forms plugin's colours, which turn red on an error.
            ->and(array_filter(array_map(static fn (string $id): array => array_intersect_key($parts[$id]['style'] ?? [], ['borderColor' => true]), array_keys($parts))))->toBe([])
            ->and($colours('form.label'))->toBe([])
            ->and(array_intersect_key($parts, array_flip(['form.required', 'form.error', 'form.success', 'form.failure'])))->toBe([]);
    })->with(['stacked', 'split']);
});

describe('form · the states the preview shows it in', function () {
    it('previews the form with its errors or its success message while its preview state is on', function (string $state, string $sample) {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $x = fl_rd_dom((string) $h->engine->renderPreset('form', $h->presets->byHandle('form', 'stacked'), ['mode' => 'preview', 'states' => [$state]]));

        expect($forms->samples)->toBe([$sample])
            ->and($x->query('//form[@data-form="contact"][@data-sample="' . $sample . '"]')->length)->toBe(1);
    })->with([
        'errors' => ['formInvalid', FormProvider::SAMPLE_INVALID],
        'sent' => ['formSent', FormProvider::SAMPLE_SENT],
    ]);

    it('previews the form as the plugin draws it without a state, and never asks for a sample on the site', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $h->engine->renderPreset('form', $h->presets->byHandle('form', 'stacked'), ['mode' => 'preview']);
        $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $h->presets->byHandle('form', 'stacked')->settings, 'states' => ['formInvalid']]);

        expect($forms->samples)->toBe([null, null]);
    });

    it('declares the two preview states, each revealed by selecting what it shows', function () {
        expect(RenderHarness::library()->get('form')->editor()['previewStates'])->toBe([
            ['key' => 'formInvalid', 'label' => 'Form errors', 'reveals' => ['form.error', 'form.failure'], 'states' => ['invalid', 'fieldInvalid']],
            ['key' => 'formSent', 'label' => 'Form sent', 'reveals' => ['form.success'], 'states' => []],
        ]);
    });
});
