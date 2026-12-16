<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\InvalidSettingsException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once __DIR__ . '/support.php';

// SettingsValidator (docs/specs/P2-CONTRACTS.md §1.4, §2) against a small component over the mini registry
// (every settings section in play), plus the Hero over the real registry.

const FL_SVT_UID_A = '36fd3b19-95b4-4041-814d-a095ba8dc454';
const FL_SVT_UID_B = '6f998853-57e6-5d3e-92a0-c28f6597ec38';

// Pre:  none
// Post: returns the 'card' test component: section 'panel' (background) > h2 'title', a 'cta' button
//       (styleRef), a p 'note'; toggles cta (true) and badge (false); option openMode;
//       refs card; samples photo and logo
function fl_svt_component(): ComponentDefinition
{
    static $definition = null;

    return $definition ??= (new ManifestLoader())->fromArray([
        'handle' => 'card',
        'name' => 'Card',
        'category' => 'modules',
        'settingsVersion' => 1,
        'props' => ['body' => ['type' => 'text', 'placeholder' => 'Body'], 'cardField' => ['type' => 'custom', 'placeholder' => null, 'sample' => 'photo']],
        'toggles' => ['cta' => ['label' => 'Show CTA'], 'badge' => ['label' => 'Show badge', 'default' => false]],
        'options' => ['openMode' => ['label' => 'Open mode', 'values' => [['value' => 'hover', 'label' => 'Hover'], ['value' => 'click', 'label' => 'Click']], 'default' => 'click']],
        'refs' => ['card' => ['label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'cardField']],
        'samples' => ['photo' => ['label' => 'Photo'], 'logo' => ['label' => 'Logo']],
        'variants' => [
            'default' => ['label' => 'Card', 'nodes' => [
                ['id' => 'panel', 'label' => 'Panel', 'tag' => 'section', 'background' => true, 'children' => [
                    ['id' => 'title', 'label' => 'Title', 'tag' => 'h2'],
                    ['use' => 'button', 'id' => 'cta'],
                    ['id' => 'note', 'label' => 'Note', 'tag' => 'p'],
                ]],
            ]],
            'compact' => ['label' => 'Compact', 'nodes' => [['id' => 'panel', 'label' => 'Panel', 'tag' => 'div']]],
        ],
    ], fl_mf_mini_registry());
}

// Pre:  none
// Post: returns the validation of $settings for the card component's $variant
function fl_svt_validate(array $settings, string $variant = 'default'): \celo4ever\fieldslibrary\manifest\ValidationResult
{
    return SettingsValidator::validate(fl_svt_component(), $variant, $settings, fl_mf_mini_registry());
}

// Pre:  none
// Post: returns the 'path code' keys of validating $settings
function fl_svt_errors(array $settings, string $variant = 'default'): array
{
    return array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", fl_svt_validate($settings, $variant)->errors());
}

// Pre:  none
// Post: returns the canonical settings of $settings (they must validate)
function fl_svt_canonical(array $settings, string $variant = 'default'): array
{
    return SettingsValidator::canonicalize(fl_svt_component(), $variant, $settings, fl_mf_mini_registry());
}

const FL_SVT_DEFAULTS = ['toggles' => ['cta' => true, 'badge' => false], 'options' => ['openMode' => 'click'], 'refs' => [], 'samples' => []];

describe('canonical form (§2)', function () {
    it('turns empty settings into the five sections with toggle and option defaults', function () {
        $result = fl_svt_validate([]);

        expect($result->ok())->toBeTrue()
            ->and($result->errors())->toBe([])
            ->and($result->normalized())->toBe(['nodes' => []] + FL_SVT_DEFAULTS);
    });

    it('orders sections, nodes (tree order), node keys, style groups and map keys canonically', function () {
        $canonical = fl_svt_canonical([
            'samples' => ['logo' => FL_SVT_UID_B, 'photo' => FL_SVT_UID_A],
            'nodes' => [
                'note' => ['extra' => 'italic', 'style' => ['paddingX' => '2', 'textSize' => ['md' => 'xl', 'base' => 'sm']]],
                'panel' => ['bg' => ['hover' => FL_SVT_UID_B, 'image' => FL_SVT_UID_A], 'style' => ['bgColor' => 'black', 'gap' => '4']],
                'cta' => ['ref' => FL_SVT_UID_A, 'style' => ['textColor' => ['hover' => 'black', 'base' => 'white']]],
            ],
            'toggles' => ['badge' => true],
        ]);

        expect(json_encode($canonical))->toBe(json_encode([
            'nodes' => [
                'panel' => ['style' => ['bgColor' => 'black', 'gap' => '4'], 'bg' => ['image' => FL_SVT_UID_A, 'hover' => FL_SVT_UID_B]],
                'cta' => ['style' => ['textColor' => ['base' => 'white', 'hover' => 'black']], 'ref' => FL_SVT_UID_A],
                'note' => ['style' => ['textSize' => ['base' => 'sm', 'md' => 'xl'], 'paddingX' => '2'], 'extra' => 'italic'],
            ],
            'toggles' => ['cta' => true, 'badge' => true],
            'options' => ['openMode' => 'click'],
            'refs' => [],
            'samples' => ['photo' => FL_SVT_UID_A, 'logo' => FL_SVT_UID_B],
        ]));
    });

    it('omits unset values and nodes with nothing set', function () {
        expect(fl_svt_canonical(['nodes' => [
            'panel' => ['style' => [], 'extra' => '', 'ref' => null, 'bg' => ['image' => null, 'hover' => '']],
            'title' => ['style' => ['textSize' => ['base' => null, 'md' => '']], 'extra' => " \t\n"],
            'note' => ['style' => ['textSize' => ['base' => 'lg']]],
        ], 'refs' => ['card' => null], 'samples' => ['photo' => '']]))->toBe(['nodes' => ['note' => ['style' => ['textSize' => 'lg']]]] + FL_SVT_DEFAULTS);
    });

    it('keeps both bg slots once one is set, and collapses extra whitespace', function () {
        expect(fl_svt_canonical(['nodes' => ['panel' => ['bg' => ['hover' => FL_SVT_UID_B], 'extra' => "  shadow-lg\t ring-1\n"]]])['nodes'])
            ->toBe(['panel' => ['extra' => 'shadow-lg ring-1', 'bg' => ['image' => null, 'hover' => FL_SVT_UID_B]]]);
    });

    it('fills a null toggle or option with its default and keeps given values', function () {
        expect(fl_svt_canonical(['toggles' => ['cta' => null, 'badge' => true], 'options' => ['openMode' => null]]))
            ->toMatchArray(['toggles' => ['cta' => true, 'badge' => true], 'options' => ['openMode' => 'click']])
            ->and(fl_svt_canonical(['toggles' => ['cta' => false], 'options' => ['openMode' => 'hover']]))
            ->toMatchArray(['toggles' => ['cta' => false, 'badge' => false], 'options' => ['openMode' => 'hover']]);
    });

    it('is idempotent', function () {
        $once = fl_svt_canonical(['nodes' => ['note' => ['style' => ['textSize' => ['md' => 'xl', 'base' => 'sm']], 'extra' => ' a  b ']], 'refs' => ['card' => FL_SVT_UID_A]]);

        expect(json_encode(fl_svt_canonical($once)))->toBe(json_encode($once));
    });

    it('validates per variant', function () {
        expect(fl_svt_errors(['nodes' => ['title' => ['style' => ['textSize' => 'sm']]]], 'compact'))->toBe(['nodes.title unknown_node'])
            ->and(fl_svt_errors([], 'wide'))->toBe(['variant unknown_variant']);
    });

    it('produces settings the P1 compiler compiles', function () {
        $nodes = fl_svt_canonical(['nodes' => ['panel' => ['style' => ['gap' => '4'], 'bg' => ['image' => FL_SVT_UID_A], 'extra' => 'isolate']]])['nodes'];

        expect((new Compiler(fl_mf_mini_registry()))->compileNode($nodes['panel']))->toBe('gap-4 bg-[image:var(--fl-bg)] isolate');
    });
});

describe('errors', function () {
    it('reports unknown and malformed sections', function () {
        expect(fl_svt_errors(['nodes' => ['a', 'b'], 'toggles' => 'on', 'options' => [1], 'refs' => 'x', 'samples' => false, 'style' => []]))->toBe([
            'style unknown_key', 'nodes invalid_type', 'toggles invalid_type', 'options invalid_type', 'refs invalid_type', 'samples invalid_type',
        ]);
    });

    it('reports unknown nodes, malformed nodes and unknown node keys', function () {
        expect(fl_svt_errors(['nodes' => ['ghost' => [], 'title' => 'h2', 'note' => ['classes' => 'x', 'style' => 'big']]]))->toBe([
            'nodes.ghost unknown_node', 'nodes.title invalid_type', 'nodes.note.classes unknown_key', 'nodes.note.style invalid_type',
        ]);
    });

    it('reports every offending style group: unknown, disallowed (even when null) and invalid values', function () {
        expect(fl_svt_errors(['nodes' => ['title' => ['style' => [
            'shadow' => 'lg',
            'gap' => null,
            'textSize' => 'huge',
            'textColor' => ['hover' => 'pink'],
        ]], 'note' => ['style' => ['textSize' => ['lg' => 'sm'], 'paddingX' => 4]]]]))->toBe([
            'nodes.title.style.shadow unknown_group',
            'nodes.title.style.gap disallowed_group',
            'nodes.title.style.textSize invalid_value',
            'nodes.title.style.textColor.hover invalid_value',
            'nodes.note.style.textSize.lg invalid_value',
            'nodes.note.style.paddingX invalid_value',
        ]);
    });

    it('names, apart from its errors, the value the registry lacks wherever a group fails on one', function () {
        $result = fl_svt_validate(['nodes' => ['title' => ['style' => ['shadow' => 'lg', 'textSize' => 'huge', 'textColor' => ['hover' => 'pink']]], 'note' => ['style' => ['paddingX' => 4]]]]);

        expect($result->unknownValues())->toBe(['nodes.title.style.textSize' => 'huge', 'nodes.title.style.textColor.hover' => 'pink'])
            ->and(array_unique(array_map(static fn (array $e): string => implode(' ', array_keys($e)), $result->errors())))->toBe(['path code message'])
            ->and(fl_svt_validate([])->unknownValues())->toBe([]);
    });

    it('allows ref only on styleRef nodes and bg only on background nodes', function () {
        expect(fl_svt_errors(['nodes' => [
            'panel' => ['ref' => FL_SVT_UID_A],
            'title' => ['bg' => ['image' => FL_SVT_UID_A]],
            'cta' => ['ref' => FL_SVT_UID_B, 'bg' => ['hover' => FL_SVT_UID_A]],
            'note' => ['ref' => '', 'bg' => ['image' => null, 'hover' => null]],
        ]]))->toBe([
            'nodes.panel.ref ref_not_allowed',
            'nodes.title.bg bg_not_allowed',
            'nodes.cta.bg bg_not_allowed',
        ]);
    });

    it('reports malformed extra, ref and bg values', function () {
        expect(fl_svt_errors(['nodes' => [
            'panel' => ['extra' => ['a'], 'bg' => ['image' => 'asset-12', 'hover' => 12, 'focus' => FL_SVT_UID_A]],
            'cta' => ['ref' => 'button:3'],
            'note' => ['ref' => 7, 'bg' => 'cover'],
        ]]))->toBe([
            'nodes.panel.extra invalid_type',
            'nodes.panel.bg.focus unknown_key',
            'nodes.panel.bg.image invalid_value',
            'nodes.panel.bg.hover invalid_type',
            'nodes.cta.ref invalid_value',
            'nodes.note.ref invalid_type',
            'nodes.note.bg invalid_type',
        ]);
    });

    it('refuses an extra token that names a file, which the site build would publish', function () {
        $errors = fl_svt_validate(['nodes' => [
            'panel' => ['extra' => 'shadow-lg bg-[url(../../.env)]'],
            'title' => ['extra' => '[background:URL(/x.png)]'],
            'note' => ['extra' => 'bg-[image-set("a.png"_1x)]'],
        ]])->errors();

        expect(array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", $errors))->toBe(['nodes.panel.extra invalid_value', 'nodes.title.extra invalid_value', 'nodes.note.extra invalid_value'])
            ->and($errors[0]['message'])->toBe("'bg-[url(../../.env)]' names a file: a class token takes no url() or image-set(); a node's background image is its preset's image.")
            ->and(fl_svt_errors(['nodes' => ['panel' => ['extra' => 'shadow-lg bg-[linear-gradient(red,blue)] [mask-image:linear-gradient(black,transparent)]']]]))->toBe([]);
    });

    it('refuses an extra token with a CSS escape, which the site build decodes into a url() (SECURITY-REVIEW-2026-11.md F3)', function () {
        $escaped = ['bg-[\\75rl(../../.env)]', 'bg-[u\\rl(/x.png)]', 'bg-[ur\\6c(/x)]', 'bg-[\\000075rl(/x)]', 'bg-[\\69mage-set("a.png"_1x)]'];
        $errors = fl_svt_validate(['nodes' => ['panel' => ['extra' => implode(' ', $escaped)]]])->errors();

        expect(count($errors))->toBe(count($escaped))
            ->and(array_unique(array_column($errors, 'code')))->toBe(['invalid_value'])
            ->and($errors[0]['message'])->toContain('CSS escape');
    });

    it('refuses an extra token that writes an at-rule or names a font file, which preset files from another site could carry', function () {
        $errors = fl_svt_validate(['nodes' => ['panel' => ['extra' => '[@import_"../../.env"]:flex [@font-face]:block [src:src(x.woff2)]']]])->errors();

        expect(array_column($errors, 'code'))->toBe(['invalid_value', 'invalid_value', 'invalid_value'])
            ->and($errors[0]['message'])->toContain('at-rule');
    });

    it('reports unknown and malformed toggles, options, refs and samples', function () {
        expect(fl_svt_errors([
            'toggles' => ['cta' => 'yes', 'buttons' => true, 'badge' => 1],
            'options' => ['openMode' => 'tap', 'closeMode' => 'click'],
            'refs' => ['card' => 'dark', 'layout' => FL_SVT_UID_A],
            'samples' => ['photo' => FL_SVT_UID_A, 'visual' => FL_SVT_UID_A, 'logo' => ['uid' => FL_SVT_UID_B]],
        ]))->toBe([
            'toggles.cta invalid_type',
            'toggles.buttons unknown_toggle',
            'toggles.badge invalid_type',
            'options.openMode invalid_value',
            'options.closeMode unknown_option',
            'refs.card invalid_value',
            'refs.layout unknown_ref',
            'samples.visual unknown_sample',
            'samples.logo invalid_type',
        ]);
    });

    it('takes a form sample as a form handle and an asset sample as a uid', function () {
        $definition = (new ManifestLoader())->fromArray(fl_mf_manifest([
            'props' => ['form' => ['type' => 'form', 'placeholder' => '', 'sample' => 'form'], 'photo' => ['type' => 'asset', 'sample' => 'photo']],
            'samples' => ['photo' => ['label' => 'Photo'], 'form' => ['label' => 'Form', 'kind' => 'form']],
        ]), fl_mf_mini_registry());
        $validate = static fn (array $samples): \celo4ever\fieldslibrary\manifest\ValidationResult => SettingsValidator::validate($definition, 'default', ['samples' => $samples], fl_mf_mini_registry());
        $codes = static fn (array $samples): array => array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", $validate($samples)->errors());

        expect($validate(['form' => 'newsletter', 'photo' => FL_SVT_UID_A])->normalized()['samples'])->toBe(['photo' => FL_SVT_UID_A, 'form' => 'newsletter'])
            ->and($codes(['form' => 'contact-form_2', 'photo' => '']))->toBe([])
            ->and($codes(['form' => 'two words', 'photo' => 'newsletter']))->toBe(['samples.form invalid_value', 'samples.photo invalid_value'])
            ->and($codes(['form' => 7]))->toBe(['samples.form invalid_type'])
            ->and($validate(['form' => 'two words'])->errors()[0]['message'])->toBe("'two words' is not a form handle.");
    });

    it('returns no normalized settings when there is an error', function () {
        $result = fl_svt_validate(['toggles' => ['ghost' => true]]);

        expect($result->ok())->toBeFalse()
            ->and($result->normalized())->toBeNull()
            ->and($result->errors()[0])->toBe(['path' => 'toggles.ghost', 'code' => 'unknown_toggle', 'message' => "No toggle 'ghost'."]);
    });

    it('makes canonicalize() throw the validation errors', function () {
        try {
            fl_svt_canonical(['nodes' => ['ghost' => []]]);
            $this->fail('Expected an InvalidSettingsException.');
        } catch (InvalidSettingsException $e) {
            expect($e->errors())->toBe([['path' => 'nodes.ghost', 'code' => 'unknown_node', 'message' => "Variant 'default' has no node 'ghost'."]])
                ->and($e->getMessage())->toContain("Settings for 'card' (default) are invalid");
        }
    });

    it('works when called on an instance too', function () {
        expect((new SettingsValidator())->validate(fl_svt_component(), 'default', [], fl_mf_mini_registry())->ok())->toBeTrue();
    });
});

describe('Hero over the real registry', function () {
    it('validates a Split-like preset and canonicalizes it, the image column hidden on mobile only', function () {
        $hero = fl_mf_library()->get('hero');
        $result = SettingsValidator::validate($hero, 'default', [
            'nodes' => [
                'imageCol' => ['style' => ['visibility' => ['base' => 'hidden', 'sm' => 'hidden', 'md' => 'visible', 'lg' => 'visible']]],
                'button' => ['ref' => FL_SVT_UID_A, 'style' => ['buttonWidth' => 'auto', 'contentAlign' => 'start']],
                'heading.title' => ['style' => ['textStyle' => ['base' => 'h2', 'lg' => 'h1'], 'fontWeight' => 'bold']],
                'section' => ['style' => ['paddingY' => 'section']],
            ],
            'samples' => ['visual' => FL_SVT_UID_B],
        ], fl_mf_registry());

        expect($result->errors())->toBe([])
            ->and(array_keys($result->normalized()['nodes']))->toBe(['section', 'heading.title', 'button', 'imageCol'])
            ->and($result->normalized()['nodes']['imageCol'])->toBe(['style' => ['visibility' => ['base' => 'hidden', 'md' => 'visible']]])
            ->and($result->normalized()['toggles'])->toBe([])
            ->and(SettingsValidator::validate($hero, 'default', ['toggles' => ['image' => false]], fl_mf_registry())->errors()[0]['code'])->toBe('unknown_toggle');
    });

    it('stores a gradient on bgColor in canonical form, per breakpoint, and refuses one with a raw colour', function () {
        $hero = fl_mf_library()->get('hero');
        $gradient = static fn (string $angle, string $at): string => "linear-gradient({$angle}deg,var(--fl-c-navy)_{$at}%,transparent_100%)";
        $result = SettingsValidator::validate($hero, 'default', ['nodes' => [
            'section' => ['style' => ['bgColor' => ['base' => $gradient('180.0', '0.0'), 'lg' => $gradient('090', '12.50')]]],
        ]], fl_mf_registry());
        $raw = SettingsValidator::validate($hero, 'default', ['nodes' => [
            'section' => ['style' => ['bgColor' => 'linear-gradient(90deg,#051b1d_0%,transparent_100%)']],
        ]], fl_mf_registry());

        expect($result->errors())->toBe([])
            ->and($result->normalized()['nodes']['section']['style']['bgColor'])->toBe(['base' => $gradient('180', '0'), 'lg' => $gradient('90', '12.5')])
            ->and(array_column($raw->errors(), 'path'))->toBe(['nodes.section.style.bgColor']);
    });

    it('refuses a group the node does not allow and a background image', function () {
        $hero = fl_mf_library()->get('hero');
        $errors = SettingsValidator::validate($hero, 'default', ['nodes' => [
            'image' => ['style' => ['fontWeight' => 'bold']],
            'section' => ['bg' => ['image' => FL_SVT_UID_A]],
            'heading.title' => ['ref' => FL_SVT_UID_A],
        ]], fl_mf_registry())->errors();

        expect(array_column($errors, 'code', 'path'))->toBe([
            'nodes.image.style.fontWeight' => 'disallowed_group',
            'nodes.section.bg' => 'bg_not_allowed',
            'nodes.heading.title.ref' => 'ref_not_allowed',
        ]);
    });
});
