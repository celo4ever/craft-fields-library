<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandMarks;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\TextMarks;

// The Brand's text marks (docs/figma/TEXT-MARKS.md, docs/specs/BRAND-TOKENS.md §2): the Brand page's and a Figma file's
// in one list of one shape, drawn through the Brand's variables. tests/Brand/fixtures/brand-marks-model.json and
// brand-marks.css hold four marks of the Brand's own.

// Pre:  none
// Post: returns the twin fixture's model: this site's Brand with its gradient on, a second font (Playfair Display,
//       secondary) and four marks
function fl_bm_model(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/fixtures/brand-marks-model.json'), true, 512, JSON_THROW_ON_ERROR);
}

describe('BrandMarks', function () {
    it('stores each mark by uid with its position and only what it sets, and reads it back in order', function () {
        $marks = fl_bm_model()['marks'];
        $config = BrandMarks::toConfig($marks);

        expect($config['bbbbbbbb-0000-4000-8000-000000000001'])->toBe(['name' => 'Accent', 'slug' => 'accent', 'sortOrder' => 0, 'color' => 'primary-600', 'weight' => 600])
            ->and($config['bbbbbbbb-0000-4000-8000-000000000003'])->toBe(['name' => 'Serif', 'slug' => 'serif', 'sortOrder' => 2, 'font' => 'secondary', 'italic' => true])
            ->and(BrandMarks::fromConfig(array_reverse($config, true)))->toBe($marks)
            ->and(BrandModel::fromConfig(BrandModel::toConfig(fl_bm_model()))['marks'])->toBe($marks)
            ->and(BrandMarks::fromConfig(null))->toBe([]);
    });

    it('draws each mark through the Brand\'s variables, only what it sets, as the TS twin does', function () {
        expect(BrandMarks::css(fl_bm_model()) . "\n")->toBe(file_get_contents(__DIR__ . '/fixtures/brand-marks.css'))
            ->and(BrandMarks::css(BrandModel::defaults()))->toBe('');
    });

    it('draws each mark in the editor with its colours as hex and its font\'s family', function () {
        expect(explode("\n", BrandMarks::editorCss(fl_bm_model())))->toBe([
            '.ck-content .fl-mark-accent { color: #3600d9; font-weight: 600; }',
            '.ck-content .fl-mark-glow { background-image: linear-gradient(90deg, #4000ff, #000000); -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent; color: transparent; }',
            ".ck-content .fl-mark-serif { font-family: 'Playfair Display', 'Playfair Display Fallback', sans-serif; font-style: italic; }",
            '.ck-content .fl-mark-caps { color: #8a8478; text-transform: uppercase; text-decoration-line: underline; }',
        ]);
    });

    it('refuses to draw a mark the Brand cannot draw, which a Brand that was not validated could hold', function () {
        $off = fl_bm_model();
        $off['gradient']['enabled'] = false;
        $model = fl_bm_model();
        $model['marks'][0]['color'] = 'sand-500';
        $slug = fl_bm_model();
        $slug['marks'][0]['slug'] = 'a;b';
        $font = fl_bm_model();
        $font['marks'][2]['font'] = 'mono';
        $groupOff = fl_bm_model();
        $groupOff['colorGroups'][2]['enabled'] = false;

        expect(fn () => BrandMarks::css($off))->toThrow(InvalidArgumentException::class, 'gradient')
            ->and(fn () => BrandMarks::css($model))->toThrow(InvalidArgumentException::class, 'sand-500')
            ->and(fn () => BrandMarks::css($slug))->toThrow(InvalidArgumentException::class, 'slug')
            ->and(fn () => BrandMarks::css($font))->toThrow(InvalidArgumentException::class, 'font')
            // Caps is a stop of neutral, which the CSS does not draw while it is off.
            ->and(fn () => BrandMarks::css($groupOff))->toThrow(InvalidArgumentException::class, 'neutral-500');
    });

    it('writes the marks after the text styles\' utilities, under their comment, and nothing for a Brand without marks', function () {
        $css = BrandCss::build(fl_bm_model());

        expect($css)->toContain("/* brand text marks: one class each, on the words an editor marks (docs/figma/TEXT-MARKS.md) */\n.fl-mark-accent {")
            ->and(BrandCss::build(BrandModel::defaults()))->not->toContain('text marks');
    });
});

describe('a mark a Figma file brings', function () {
    // Pre:  $marks are marks, each the properties it sets beside its uid, slug and name
    // Post: returns the twin fixture's model with a named colour «ink» (--fl-c-ink) and those marks only
    $model = static function (array $marks): array {
        $model = fl_bm_model();
        $model['colors'][] = ['slug' => 'ink', 'group' => null, 'hex' => '#051b1d', 'name' => 'Ink'];
        $model['marks'] = array_map(static fn (array $mark): array => ['uid' => $mark['uid'], 'name' => $mark['name'], 'slug' => $mark['slug']] + array_replace(BrandMarks::blank(), array_diff_key($mark, ['uid' => true, 'name' => true, 'slug' => true])), $marks);

        return $model;
    };

    it('draws a fill below full opacity, a gradient of the Brand\'s colours (a named one by its own variable) and a stop of none, upright and its size a text style\'s', function () use ($model) {
        $css = BrandMarks::css($model([
            ['uid' => 'u1', 'name' => 'Soft', 'slug' => 'soft', 'fill' => ['color' => 'primary-600', 'opacity' => 0.4], 'italic' => false, 'letterSpacing' => 0.1, 'size' => 'h1'],
            ['uid' => 'u2', 'name' => 'Glow', 'slug' => 'glow', 'fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'ink', 'opacity' => 1, 'position' => 0], ['color' => null, 'opacity' => 1, 'position' => 100]]]]],
        ]));

        expect($css)->toBe(implode("\n", [
            '.fl-mark-soft {',
            '  color: color-mix(in srgb, var(--fl-primary-600) 40%, transparent);',
            '  font-style: normal;',
            '  letter-spacing: 0.1em;',
            '  font-size: var(--fl-text-h1);',
            '}',
            '',
            '.fl-mark-glow {',
            '  background-image: linear-gradient(90deg, var(--fl-c-ink) 0%, transparent 100%);',
            '  -webkit-background-clip: text;',
            '  background-clip: text;',
            '  -webkit-text-fill-color: transparent;',
            '  color: transparent;',
            '}',
        ]));
    });

    it('gives each mark a specimen for a page without the Brand\'s variables: its colours as hex, its font\'s family and its size at base', function () use ($model) {
        $marked = $model([['uid' => 'u1', 'name' => 'Accent', 'slug' => 'accent', 'color' => 'ink', 'font' => 'secondary', 'weight' => 700, 'italic' => true, 'size' => 'h1', 'case' => 'uppercase', 'decoration' => 'underline']]);

        expect(BrandMarks::specimens($marked))->toBe(['accent' => ['name' => 'Accent', 'css' => "color: #051b1d; font-family: 'Playfair Display', 'Playfair Display Fallback', sans-serif; font-weight: 700; font-style: italic; text-transform: uppercase; text-decoration-line: underline; font-size: 56px;"]])
            // The editor's fields keep their own size.
            ->and(BrandMarks::editorCss($marked))->toBe(".ck-content .fl-mark-accent { color: #051b1d; font-family: 'Playfair Display', 'Playfair Display Fallback', sans-serif; font-weight: 700; font-style: italic; text-transform: uppercase; text-decoration-line: underline; }")
            ->and(BrandMarks::specimens(BrandModel::defaults()))->toBe([]);
    });

    it('paints with white or black, the keywords a Figma file\'s white and black load as: their variables in the CSS, their hex for a page without them', function () use ($model) {
        $marked = $model([
            ['uid' => 'u1', 'name' => 'Light', 'slug' => 'light', 'color' => 'white'],
            ['uid' => 'u2', 'name' => 'Shade', 'slug' => 'shade', 'fill' => ['color' => 'black', 'opacity' => 0.5]],
        ]);

        expect(BrandMarks::css($marked))->toBe(implode("\n", ['.fl-mark-light {', '  color: var(--fl-white);', '}', '', '.fl-mark-shade {', '  color: color-mix(in srgb, var(--fl-black) 50%, transparent);', '}']))
            ->and(BrandMarks::editorCss($marked))->toBe(".ck-content .fl-mark-light { color: #ffffff; }\n.ck-content .fl-mark-shade { color: color-mix(in srgb, #000000 50%, transparent); }")
            ->and(BrandMarks::specimens($marked)['light']['css'])->toBe('color: #ffffff;');
    });

    it('refuses to draw a fill of a colour the CSS does not draw and a size of no text style', function () use ($model) {
        expect(fn () => BrandMarks::css($model([['uid' => 'u1', 'name' => 'Soft', 'slug' => 'soft', 'fill' => ['color' => 'gone', 'opacity' => 0.5]]])))->toThrow(InvalidArgumentException::class, 'gone')
            ->and(fn () => BrandMarks::css($model([['uid' => 'u1', 'name' => 'Big', 'slug' => 'big', 'size' => 'huge']])))->toThrow(InvalidArgumentException::class, 'size');
    });

    it('stores italic upright as false and the text\'s own as nothing, and reads them back', function () use ($model) {
        $marks = $model([['uid' => 'u1', 'name' => 'Upright', 'slug' => 'upright', 'color' => 'ink', 'italic' => false], ['uid' => 'u2', 'name' => 'Own', 'slug' => 'own', 'color' => 'ink']])['marks'];
        $config = BrandMarks::toConfig($marks);

        expect($config['u1'])->toBe(['name' => 'Upright', 'slug' => 'upright', 'sortOrder' => 0, 'color' => 'ink', 'italic' => false])
            ->and($config['u2'])->toBe(['name' => 'Own', 'slug' => 'own', 'sortOrder' => 1, 'color' => 'ink'])
            ->and(BrandMarks::fromConfig($config))->toBe($marks);
    });
});

describe('every mark of a Brand', function () {
    it('lists the marks of its one list in order, a Figma file\'s with the Brand\'s own, for the «Styles» menu and the purifier', function () {
        $model = fl_bm_model();
        $model['marks'][] = ['uid' => 'bbbbbbbb-0000-4000-8000-000000000005', 'name' => 'Accent gradient', 'slug' => 'accent-gradient'] + array_replace(BrandMarks::blank(), ['name' => 'Accent gradient', 'color' => 'gradient']);
        // A figma section is no part of the model any more: a mark of one is listed only once loaded.
        $model['figma'] = ['marks' => [['slug' => 'ignored', 'name' => 'Ignored']]];

        expect(TextMarks::all($model))->toBe([
            ['slug' => 'accent', 'name' => 'Accent'],
            ['slug' => 'glow', 'name' => 'Glow'],
            ['slug' => 'serif', 'name' => 'Serif'],
            ['slug' => 'caps', 'name' => 'Caps'],
            ['slug' => 'accent-gradient', 'name' => 'Accent gradient'],
        ])->and(TextMarks::all(BrandModel::defaults()))->toBe([]);
    });
});

describe('a Brand file\'s changes', function () {
    it('names the marks a file adds, removes and changes, a renamed one by its kept class', function () {
        $current = fl_bm_model();
        $next = fl_bm_model();
        $next['marks'][0]['name'] = 'Strong accent';
        array_splice($next['marks'], 1, 1);
        $next['marks'][] = ['uid' => 'bbbbbbbb-0000-4000-8000-000000000009', 'name' => 'Quiet', 'slug' => 'quiet', 'color' => 'neutral-400', 'weight' => null, 'italic' => false, 'font' => null, 'decoration' => null, 'case' => null];

        expect(BrandFile::changes($current, $next))->toBe([
            'Text marks added: Quiet (quiet)',
            'Text marks removed: Glow (glow)',
            'Text marks changed: Strong accent (accent)',
        ])->and(BrandFile::changes($current, fl_bm_model()))->toBe([]);
    });
});
