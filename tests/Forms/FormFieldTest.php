<?php

use craft\base\Field;
use celo4ever\fieldslibrary\fields\FormField;
use celo4ever\fieldslibrary\render\views\FormView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayFormProvider;
use yii\db\Schema;

// The form a block shows (docs/internal/integrations/FORMS-PLUGINS.md §18.5): FormField stores a forms plugin's form handle,
// and FormView renders it through the plugin's adapter, or previews the neutral sample.

describe('FormField', function () {
    it('stores a form handle as a short string, or nothing', function () {
        $field = new FormField(['handle' => 'fl_form', 'name' => 'Form']);

        expect(FormField::dbType())->toBe(Schema::TYPE_STRING)
            ->and(FormField::phpType())->toBe('string|null')
            ->and($field->normalizeValue('contact', null))->toBe('contact')
            ->and($field->normalizeValue('', null))->toBeNull()
            ->and($field->normalizeValue(null, null))->toBeNull();
    });

    it('offers a blank choice, then the forms by title', function () {
        $missing = static fn (string $handle): string => "Missing {$handle}";

        expect(FormField::options(['contact' => 'Contact', 'newsletter' => 'Newsletter'], 'contact', 'Select', $missing))->toBe([
            ['label' => 'Select', 'value' => ''],
            ['label' => 'Contact', 'value' => 'contact'],
            ['label' => 'Newsletter', 'value' => 'newsletter'],
        ]);
    });

    it('keeps a stored handle no form has, so saving the entry does not drop it', function () {
        $missing = static fn (string $handle): string => "Missing {$handle}";

        expect(FormField::options(['contact' => 'Contact'], 'gone', 'Select', $missing))->toBe([
            ['label' => 'Select', 'value' => ''],
            ['label' => 'Contact', 'value' => 'contact'],
            ['label' => 'Missing gone', 'value' => 'gone'],
        ])->and(FormField::options([], null, 'Select', $missing))->toBe([['label' => 'Select', 'value' => '']]);
    });

    it('renders its input through the Craft 5 inputHtml() hook, leaving getInputHtml() and its event to Field', function () {
        $input = new ReflectionMethod(FormField::class, 'inputHtml');

        expect($input->getDeclaringClass()->getName())->toBe(FormField::class)
            ->and($input->isProtected())->toBeTrue()
            ->and((new ReflectionMethod(FormField::class, 'getInputHtml'))->getDeclaringClass()->getName())->toBe(Field::class);
    });
});

describe('FormView', function () {
    it('is nothing without a handle or without a forms plugin', function () {
        expect(FormView::site(null, new ArrayFormProvider()))->toBeNull()
            ->and(FormView::site('', new ArrayFormProvider()))->toBeNull()
            ->and(FormView::site('contact', null))->toBeNull();
    });

    it('renders its form once, only when asked, and nothing for a handle the plugin has no form for', function () {
        $forms = new ArrayFormProvider();
        $view = FormView::site('contact', $forms);
        $gone = FormView::site('gone', $forms);

        expect($forms->rendered)->toBe([])
            ->and($view?->handle())->toBe('contact')
            ->and($view?->isSample())->toBeFalse()
            ->and((string) $view?->html())->toBe('<form data-form="contact"></form>')
            ->and((string) $view?->html())->toBe('<form data-form="contact"></form>')
            ->and((string) $gone?->html())->toBe('')
            ->and($forms->rendered)->toBe(['contact', 'gone']);
    });

    it('previews the plugin\'s first form, carrying its stylesheets, and the neutral drawing without a plugin or a form', function () {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $preview = FormView::preview($forms);

        expect($preview->handle())->toBe('contact')
            ->and($preview->isSample())->toBeFalse()
            ->and((string) $preview->html())->toBe('<form data-form="contact" data-inline=""></form>')
            ->and($forms->rendered)->toBe(['contact inline'])
            ->and(FormView::preview(null)->isSample())->toBeTrue()
            ->and(FormView::preview(new ArrayFormProvider([]))->isSample())->toBeTrue();
    });

    it('previews a neutral form drawing, which renders no plugin form', function () {
        $sample = FormView::sample();
        $svg = rawurldecode(substr($sample->sampleSrc(), strlen('data:image/svg+xml,')));

        expect($sample->isSample())->toBeTrue()
            ->and($sample->handle())->toBeNull()
            ->and((string) $sample->html())->toBe('')
            ->and($svg)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg" width="' . FormView::SAMPLE_WIDTH . '" height="' . FormView::SAMPLE_HEIGHT . '"');
    });
});
