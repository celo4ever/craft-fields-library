<?php

use celo4ever\fieldslibrary\animation\Snippet;
use celo4ever\fieldslibrary\fields\AnimationField;

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
require_once dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/Craft.php';

// A block's animation (fl_animation, docs/specs/ANIMATIONS.md): a scene pasted from a design tool, stored only as the
// sanitizer writes it, its colours each with the Brand colour that stands in for it.

// Pre:  none
// Post: returns a field instance
function fl_an_field(): AnimationField
{
    return new AnimationField(['handle' => 'animation', 'name' => 'Animation']);
}

const FL_AN_PASTE = '<div class="dot" onclick="x()"></div><style>:root { --ink: #2E55F5; --soft: #E2E8FF; } .dot { background: var(--ink); border-color: var(--soft); animation: pulse 2s infinite; } @keyframes pulse { 50% { opacity: .4; } }</style>';

describe('AnimationField', function () {
    it('reads what the input posts: the paste sanitized, each colour\'s Brand choice and the description', function () {
        $value = fl_an_field()->normalizeValue(['paste' => FL_AN_PASTE, 'label' => 'A dot that pulses', 'colors' => ['--ink' => 'primary-600', '--soft' => '']], null);

        expect($value)->toMatchArray(['schema' => Snippet::SCHEMA, 'html' => '<div class="dot"></div>', 'label' => 'A dot that pulses'])
            ->and($value['css'])->toContain('@keyframes pulse {')
            ->and($value['colors'])->toBe([
                ['var' => '--ink', 'value' => '#2E55F5', 'brand' => 'primary-600'],
                ['var' => '--soft', 'value' => '#E2E8FF', 'brand' => null],
            ]);
    });

    it('reads a stored value back the same, as JSON or decoded, and stores it as it reads it', function () {
        $field = fl_an_field();
        $value = $field->normalizeValue(['paste' => FL_AN_PASTE, 'colors' => ['--ink' => 'primary-600']], null);

        expect($field->normalizeValue(json_encode($value), null))->toBe($value)
            ->and($field->normalizeValue($value, null))->toBe($value)
            ->and($field->serializeValue($value, null))->toBe($value);
    });

    it('holds nothing for an empty paste, one that keeps no element, or a value it cannot read', function (mixed $raw) {
        expect(fl_an_field()->normalizeValue($raw, null))->toBeNull();
    })->with([
        'nothing' => [null],
        'an empty string' => [''],
        'broken JSON' => ['{not json'],
        'a blank paste' => [['paste' => '   ']],
        'a script alone' => [['paste' => '<script>x()</script>']],
        'HTML that is no text' => [['html' => 3]],
        'a number' => [42],
    ]);

    it('gives the input its paste as the sanitizer wrote it, and its data', function () {
        $value = fl_an_field()->normalizeValue(['paste' => FL_AN_PASTE, 'label' => 'A dot', 'colors' => ['--ink' => 'primary-600']], null);
        $data = AnimationField::inputData($value, [['slug' => 'primary-600', 'label' => '600', 'hex' => '#4f46e5', 'group' => 'Primary']], 'https://cp.test/admin/fields-library/api/animation/parse', 'token', ['paste' => 'Paste']);

        expect(AnimationField::pasteOf($value))->toBe($value['html'] . "\n<style>\n" . $value['css'] . "\n</style>")
            ->and(AnimationField::pasteOf(null))->toBe('')
            ->and($data)->toMatchArray([
                'value' => $value,
                'paste' => AnimationField::pasteOf($value),
                'capsuleCss' => Snippet::CAPSULE_CSS,
                'sceneClass' => 'fl-scene',
                'urls' => ['parse' => 'https://cp.test/admin/fields-library/api/animation/parse'],
                'csrfToken' => 'token',
                'labels' => ['paste' => 'Paste'],
            ])
            ->and($data['brandColors'][0]['slug'])->toBe('primary-600');
    });

    it('has a sentence for each code of the report, in its order', function () {
        preg_match('/\'issues\' => \[(.*?)\n {16}\],/s', (string) file_get_contents(dirname(__DIR__, 2) . '/src/fields/AnimationField.php'), $block);
        preg_match_all('/^\s+\'([a-z-]+)\' => \$t\(/m', $block[1] ?? '', $codes);

        expect($codes[1])->toBe(Snippet::ISSUES);
    });

    it('trims a paste of the CSS its scene does not use, and reads a stored value without trimming it again', function () {
        $field = fl_an_field();
        $pasted = $field->normalizeValue(['paste' => '<div class="a"></div><style>.gone { color: red; } .a { gap: 1px; }</style>'], null);
        $stored = $field->normalizeValue(['schema' => Snippet::SCHEMA, 'html' => '<div class="a"></div>', 'css' => ".gone { color: red; }\n.a { gap: 1px; }", 'colors' => [], 'label' => ''], null);

        expect($pasted['css'])->toBe('.a { gap: 1px; }')
            ->and($stored['css'])->toBe(".gone { color: red; }\n.a { gap: 1px; }");
    });

    it('is found by its description', function () {
        $field = fl_an_field();
        $value = $field->normalizeValue(['paste' => FL_AN_PASTE, 'label' => 'A dot that pulses'], null);
        $search = new ReflectionMethod($field, 'searchKeywords');

        expect($search->invoke($field, $value, (new ReflectionClass(craft\elements\Entry::class))->newInstanceWithoutConstructor()))->toBe('A dot that pulses')
            ->and($search->invoke($field, null, (new ReflectionClass(craft\elements\Entry::class))->newInstanceWithoutConstructor()))->toBe('');
    });
});
