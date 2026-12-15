<?php

use celo4ever\fieldslibrary\forms\FormieProvider;
use celo4ever\fieldslibrary\forms\FormieTheme;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand on Formie's theme (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §1): FormieTheme maps Formie's theme
// variables to the Brand's. Neither side's names are an API of ours: if a Formie update renamed a variable, the map
// would set one nobody reads and the form would quietly lose the Brand, so these tests pin both sides against what is
// installed and what brand/export writes.

// Pre:  verbb/formie is installed (a dev dependency of the plugin)
// Post: returns Formie's theme stylesheet
function fl_formie_theme_css(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/vendor/verbb/formie/src/web/assets/frontend/dist/css/formie-theme.css');
}

// Pre:  none
// Post: returns the theme config every render passes: the Brand's variables on the form, the inline submit's hook, and
//       the mark on each checkbox's, radio's and agree field's own control, which its option's Option focus follows
function fl_ft_config(): array
{
    return [
        'form' => ['cssVars' => FormieTheme::cssVars()],
        'rowSubmitButton' => ['data-fl-form-inline' => true],
        'checkboxes' => ['fieldInput' => ['data-fl-choice' => true]],
        'radioButtons' => ['fieldInput' => ['data-fl-choice' => true]],
        'agree' => ['fieldInput' => ['data-fl-choice' => true]],
    ];
}

describe('FormieTheme', function () {
    it('sets only variables that Formie\'s installed theme declares or reads', function () {
        $css = fl_formie_theme_css();
        $unknown = array_filter(array_keys(FormieTheme::cssVars()), static fn (string $name): bool => !str_contains($css, "{$name}:") && !str_contains($css, "var({$name}"));

        expect($css)->not->toBe('')
            ->and($unknown)->toBe([]);
    });

    it('points every value at Brand variables that brand/export always writes, or at the ink tokens the plugin\'s CSS does, and copies no colour', function () {
        $brand = BrandHarness::siteCss() . file_get_contents(dirname(__DIR__, 2) . '/resources/css/grounds.css');
        $values = implode(' ', FormieTheme::cssVars());
        preg_match_all('/var\((--fl-[a-z0-9-]+)\)|var\((--fl-[a-z0-9-]+),/', $values, $m);
        $used = array_values(array_unique(array_filter([...$m[1], ...$m[2]])));
        // A form theme's variable is the preset's, set on the form's wrapper only when it sets one (P15).
        $theme = array_values(array_filter($used, static fn (string $name): bool => str_starts_with($name, '--fl-form-')));
        $missing = array_filter($used, static fn (string $name): bool => !str_starts_with($name, '--fl-form-') && !str_contains($brand, "{$name}:"));

        expect($used)->toContain('--fl-text-body-md-family', '--fl-text-body-md', '--fl-primary-500', '--fl-neutral-900', '--fl-radius-md')
            ->and($missing)->toBe([])
            ->and($theme)->toContain('--fl-form-accent', '--fl-form-edge', '--fl-form-focus', '--fl-form-radius', '--fl-form-font')
            // Each falls back to the Brand's value, so a form whose preset sets no theme draws as before 2.19.0.
            ->and($values)->not->toMatch('/var\(--fl-form-[a-z-]+\)/')
            ->and($values)->not->toMatch('/#[0-9a-f]{3,8}\b/i');
    });

    it('gives the form the library\'s primary button colour, its primary and neutral scales and its radii', function () {
        $vars = FormieTheme::cssVars();

        expect($vars['--formie-color-primary'])->toBe('var(--fl-form-accent, var(--fl-primary-500))')
            ->and($vars['--formie-color-primary-hover'])->toBe('var(--fl-form-accent-hover, var(--fl-primary-600))')
            ->and($vars['--formie-primary-950'])->toBe('var(--fl-primary-900)')
            ->and($vars['--formie-neutral-50'])->toBe('var(--fl-neutral-50)')
            ->and($vars['--formie-radius-md'])->toBe('var(--fl-form-radius, var(--fl-radius-md))')
            // The body text style's family, which draws with whichever of the Brand's fonts that style names.
            ->and($vars['--formie-font-family'])->toBe('var(--fl-form-font, var(--fl-text-body-md-family))')
            ->and($vars['--formie-body-size'])->toBe('var(--fl-form-size, var(--fl-text-body-md))')
            ->and(array_filter(array_keys($vars), static fn (string $name): bool => preg_match('/^--formie-(color-)?(danger|success)\b/', $name) === 1))->toBe([]);
    });

    it('gives the controls an edge and focus rings of 3:1 on any background: neutral 500, and a light ring then a strong one', function () {
        $vars = FormieTheme::cssVars();
        $ring = static fn (string $color): string => "0 0 0 2px var(--fl-neutral-50), 0 0 0 4px {$color}";

        $focus = 'var(--fl-form-focus, var(--fl-primary-500))';

        expect($vars['--formie-color-border-control'])->toBe('var(--fl-form-edge, var(--fl-neutral-500))')
            ->and($vars['--formie-color-focus-ring'])->toBe($focus)
            ->and($vars['--formie-shadow-focus'])->toBe($ring($focus))
            ->and($vars['--formie-button-shadow-focus'])->toBe($ring($focus))
            ->and($vars['--formie-button-primary-shadow-focus'])->toBe($ring($focus))
            // An invalid control keeps the forms plugin's danger colour.
            ->and($vars['--formie-shadow-danger-focus'])->toBe($ring('var(--formie-color-danger)'));
    });
});

describe('FormieTheme::styles', function () {
    // Pre:  none
    // Post: returns styles()'s rules, selector => [variable or property => value], in order
    function fl_formie_styles(): array
    {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', preg_replace('/@layer [a-z-]+ \{/', '', FormieTheme::styles()), $m, PREG_SET_ORDER);
        $rules = [];
        foreach ($m as [, $selector, $body]) {
            preg_match_all('/([a-z-]+)\s*:\s*([^;]+);/', $body, $d);
            $rules[trim($selector)] = array_combine($d[1], array_map('trim', $d[2]));
        }

        return $rules;
    }

    it('names only classes Formie\'s installed theme styles, and sets only variables it declares or reads, or the ink tokens', function () {
        $css = fl_formie_theme_css();
        preg_match_all('/\.(formie-[a-z-]+|ts-wrapper)/', FormieTheme::styles(), $classes);
        $set = array_merge(...array_map('array_keys', array_values(fl_formie_styles())));
        $foreign = array_filter(array_unique($set), static fn (string $name): bool => str_starts_with($name, '--formie-') ? !str_contains($css, "{$name}:") && !str_contains($css, "var({$name}") : !in_array($name, ['color', 'align-items', 'justify-content', 'padding-top'], true) && !str_starts_with($name, '--fl-ink-'));

        expect(array_filter(array_unique($classes[1]), static fn (string $class): bool => !str_contains($css, ".{$class}")))->toBe([])
            ->and($foreign)->toBe([]);
    });

    it('keeps the page\'s texts, errors and links on Formie\'s light surfaces, as Formie draws them with the Brand', function () {
        $surfaces = array_values(array_filter(fl_formie_styles(), static fn (string $selector): bool => str_contains($selector, '.ts-wrapper'), ARRAY_FILTER_USE_KEY))[0];
        $css = fl_formie_theme_css();

        expect($surfaces)->toBe([
            '--formie-color-heading' => 'var(--fl-neutral-900)',
            '--formie-color-text' => 'var(--fl-neutral-700)',
            '--formie-color-text-muted' => 'var(--fl-neutral-600)',
            '--formie-color-danger' => 'var(--formie-danger-600)',
            '--formie-color-danger-dark' => 'var(--formie-danger-900)',
            '--fl-ink-accent' => 'var(--fl-primary-500)',
            '--fl-ink-accent-strong' => 'var(--fl-primary-600)',
        ])->and($css)->toContain('--formie-color-heading:var(--formie-neutral-900)', '--formie-color-text:var(--formie-neutral-700)', '--formie-color-text-muted:var(--formie-neutral-600)', '--formie-color-danger:var(--formie-danger-600)', '--formie-color-danger-dark:var(--formie-danger-900)')
            ->and(FormieTheme::cssVars())->toMatchArray(['--formie-color-primary' => 'var(--fl-form-accent, var(--fl-primary-500))', '--formie-color-primary-hover' => 'var(--fl-form-accent-hover, var(--fl-primary-600))']);
    });

    // Pre:  none
    // Post: returns the body of styles()'s @layer formie-theme block, its braces matched
    function fl_formie_layer(): string
    {
        $css = FormieTheme::styles();
        $start = strpos($css, '@layer formie-theme {');
        expect($start)->not->toBeFalse();
        $open = strpos($css, '{', (int) $start);
        for ($depth = 0, $at = (int) $open; $at < strlen($css); $at++) {
            $depth += $css[$at] === '{' ? 1 : ($css[$at] === '}' ? -1 : 0);
            if ($depth === 0) {
                return substr($css, (int) $open + 1, $at - (int) $open - 1);
            }
        }

        return '';
    }

    it('lines a placed inline submit up with its field in Formie\'s layer, from its breakpoint, over its own bottom alignment', function () {
        $rules = fl_formie_styles();

        expect(fl_formie_layer())->toMatch('/@media \(width >= 40rem\) \{\s*\.formie-form \.formie-row\[data-formie-row-submit-inline\]:has\(> \[data-fl-form-inline="placed"\]\) \{[^}]*\}\s*\.formie-form \.formie-row\[data-formie-row-submit-inline\] > \[data-fl-form-inline="placed"\] \{[^}]*\}\s*\}/')
            ->and($rules['.formie-form .formie-row[data-formie-row-submit-inline]:has(> [data-fl-form-inline="placed"])'])->toBe(['align-items' => 'flex-start'])
            ->and($rules['.formie-form .formie-row[data-formie-row-submit-inline] > [data-fl-form-inline="placed"]'])->toBe(['justify-content' => 'flex-start', 'padding-top' => 'var(--fl-form-inline-offset)'])
            // Formie draws the inline row stretched and its submit at the bottom, from the same breakpoint.
            ->and(fl_formie_theme_css())->toContain('@media (width>=40rem){.formie-row[data-formie-row-submit-inline]{align-items:stretch', '.formie-row[data-formie-row-submit-inline]>.formie-row-submit{flex-direction:column;justify-content:flex-end');
    });

    it('gives a field its text in Formie\'s layer, so a preset\'s colour wins, and a link the ink accent', function () {
        $styles = FormieTheme::styles();

        expect(fl_formie_layer())->toContain('.formie-form :is(.formie-input, .formie-textarea, .formie-select) { color: var(--formie-color-text); }')
            ->and(fl_formie_styles()['.formie-form :is(a, .formie-link, .formie-address-location)'])->toBe(['--formie-color-primary' => 'var(--fl-form-link, var(--fl-ink-accent))', '--formie-color-primary-hover' => 'var(--fl-form-link-hover, var(--fl-ink-accent-strong))'])
            // Formie 4.0.5 writes the rule .formie-form a, 4.0.7 :where(.formie-form) a.
            ->and(fl_formie_theme_css())->toMatch('/(?::where\(\.formie-form\)|\.formie-form) a,\.formie-link,\.formie-address-location\{color:var\(--formie-color-primary\)/');
    });

    it('gives the errors a red of AA on each tone, and the page tone Formie\'s own', function () {
        $rules = fl_formie_styles();
        $css = fl_formie_theme_css();

        expect($rules['.fl-ground-tinted .formie-form, [class*="fl-ground-"] .fl-ground-tinted .formie-form'])->toBe(['--formie-color-danger' => 'var(--formie-danger-700)'])
            ->and($rules['.fl-ground-dark .formie-form, [class*="fl-ground-"] .fl-ground-dark .formie-form'])->toMatchArray(['--formie-color-danger' => 'var(--formie-danger-300)', '--formie-color-danger-dark' => 'var(--formie-danger-200)'])
            ->and($rules['.fl-ground-brand .formie-form, [class*="fl-ground-"] .fl-ground-brand .formie-form'])->toMatchArray(['--formie-color-danger' => 'var(--formie-danger-100)', '--formie-color-danger-dark' => 'var(--formie-danger-50)'])
            ->and($rules['.fl-ground-page .formie-form, [class*="fl-ground-"] .fl-ground-page .formie-form'])->toMatchArray(['--formie-color-danger' => 'var(--formie-danger-600)', '--formie-color-danger-dark' => 'var(--formie-danger-900)'])
            ->and(array_key_last($rules))->toBe('.fl-ground-page .formie-form, [class*="fl-ground-"] .fl-ground-page .formie-form');
    });

    it('lets the closest Background tone win: each tone\'s rule also reads inside another tone, one class more specific', function () {
        foreach (array_keys(fl_formie_styles()) as $selector) {
            if (str_contains($selector, '.fl-ground-')) {
                [$alone, $nested] = array_map('trim', explode(', [', $selector, 2));
                expect('[' . $nested)->toBe('[class*="fl-ground-"] ' . $alone, $selector);
            }
        }
    });

    it('gives a dark or Brand band\'s survey rows, ranked items and ghost hover the band\'s surface, and the page tone Formie\'s own', function () {
        $rules = fl_formie_styles();
        $css = fl_formie_theme_css();
        $surfaces = ['--formie-button-ghost-background-hover', '--formie-survey-likert-option-background', '--formie-survey-likert-option-background-alt', '--formie-survey-rank-item-background'];

        expect($rules[':is(.fl-ground-dark, .fl-ground-brand) .formie-form, [class*="fl-ground-"] :is(.fl-ground-dark, .fl-ground-brand) .formie-form'])->toBe(array_combine($surfaces, ['var(--fl-ink-surface)', 'var(--fl-ink-surface)', 'transparent', 'var(--fl-ink-surface)']))
            ->and(array_intersect_key($rules['.fl-ground-page .formie-form, [class*="fl-ground-"] .fl-ground-page .formie-form'], array_flip($surfaces)))->toBe(array_combine($surfaces, ['var(--formie-neutral-100)', 'var(--formie-color-surface-muted)', 'var(--formie-color-surface)', 'var(--formie-color-surface)']))
            ->and($css)->toContain('--formie-button-ghost-background-hover:var(--formie-neutral-100)', 'var(--formie-survey-likert-option-background,var(--formie-color-surface-muted))', 'var(--formie-survey-likert-option-background-alt,var(--formie-color-surface))', 'var(--formie-survey-rank-item-background,var(--formie-color-surface))');
    });
});

describe('FormieProvider::renderOptions', function () {
    it('keeps the page\'s heading on Formie\'s default and secondary buttons, which paint its light surface, and the ink accent on its link buttons', function () {
        $vars = FormieTheme::cssVars();
        $css = fl_formie_theme_css();

        expect($vars)->toMatchArray([
            '--formie-button-text-color' => 'var(--fl-form-button-text, var(--fl-neutral-900))',
            '--formie-button-secondary-text-color' => 'var(--fl-form-button-text, var(--fl-neutral-900))',
            '--formie-button-link-text-color' => 'var(--fl-form-link, var(--fl-ink-accent))',
            '--formie-button-link-text-color-hover' => 'var(--fl-form-link-hover, var(--fl-ink-accent-strong))',
        ])->and($css)->toContain('--formie-button-text-color:var(--formie-color-heading)', '--formie-button-secondary-text-color:var(--formie-color-heading)', '--formie-button-link-text-color:var(--formie-color-primary)', '--formie-button-link-text-color-hover:var(--formie-color-primary-hover)');
    });

    it('colours the form\'s titles and texts with the ink tokens, so a form follows a Section band; on the page they are Formie\'s stops', function () {
        $vars = FormieTheme::cssVars();
        $css = fl_formie_theme_css();

        expect($vars['--formie-color-heading'])->toBe('var(--fl-form-heading, var(--fl-ink-strong))')
            ->and($vars['--formie-color-text'])->toBe('var(--fl-form-text, var(--fl-ink-body))')
            ->and($vars['--formie-color-text-muted'])->toBe('var(--fl-form-muted, var(--fl-ink-soft))')
            ->and($css)->toContain('--formie-color-heading:var(--formie-neutral-900)', '--formie-color-text:var(--formie-neutral-700)', '--formie-color-text-muted:var(--formie-neutral-600)');
    });

    it('passes the Brand as the form slot\'s cssVars on every render, the inline submit\'s hook and each choice\'s mark', function () {
        expect(FormieProvider::renderOptions(false))->toBe(['themeConfig' => fl_ft_config()]);
    });

    it('carries the stylesheets beside the form and no script for the preview', function () {
        expect(FormieProvider::renderOptions(true))->toBe([
            'themeConfig' => fl_ft_config(),
            'outputCssLocation' => 'inside-form',
            'outputJs' => false,
        ]);
    });
});

describe('the form theme (P15)', function () {
    it('lets a preset set, on the form\'s wrapper, every colour, corner and type the forms plugin draws its own controls with', function () {
        require_once dirname(__DIR__) . '/Manifest/support.php';
        $groups = fl_mf_library()->get('form')->allowedGroups('default', 'form');
        $compiler = new \celo4ever\fieldslibrary\controls\Compiler(fl_mf_registry());

        expect($groups)->toContain('formAccent', 'formAccentHover', 'formEdge', 'formFocus', 'formHeading', 'formText', 'formMuted', 'formLink', 'formLinkHover', 'formButtonText', 'formRadius', 'formTextStyle')
            ->and(fl_mf_library()->get('form')->allowedGroups('default', 'form.input'))->not->toContain('formAccent')
            ->and(explode(' ', $compiler->compileNode(['style' => ['formAccent' => 'secondary-500', 'formEdge' => 'ink-muted', 'formRadius' => 'full', 'formTextStyle' => 'body-sm']])))->toEqualCanonicalizing([
                '[--fl-form-accent:var(--fl-secondary-500)]', '[--fl-form-edge:var(--fl-ink-muted)]', '[--fl-form-radius:9999px]',
                '[--fl-form-font:var(--fl-text-body-sm-family)]', '[--fl-form-size:var(--fl-text-body-sm)]',
            ]);
    });

    it('reads each value of the theme in the adapter, the one variable each sets', function () {
        $values = implode(' ', FormieTheme::cssVars()) . FormieTheme::styles();
        $registry = fl_mf_registry();
        $set = [];
        foreach (array_filter($registry->order(), static fn (string $g): bool => str_starts_with($g, 'form')) as $group) {
            foreach ($registry->group($group)['values'] as $value) {
                preg_match_all('/\[(--fl-form-[a-z-]+):/', $value['class'], $m);
                array_push($set, ...$m[1]);
            }
        }
        $set = array_values(array_unique($set));

        expect($set)->toHaveCount(13)
            ->and(array_filter($set, static fn (string $name): bool => !str_contains($values, "var({$name},")))->toBe([]);
    });
});
