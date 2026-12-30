<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\DisplayBuilder;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// The registry's editor display metadata (docs/specs/P4-CONTRACTS.md §3.1): built from src/controls/display/
// plus what the classes state, exported in schemas/controls.json and api/controls, and kept out of the
// registry hash so stored presets are never restamped.

// The registry hash of the current control sources (I3b: custom values and stretch, schemas/controls.json; the footer
// root's layout groups since 2026-11-16; the Brand text style in textStyle and the overrides in textSize since plugin
// schema 2.16.0; the stuck states and the top inset below the header since 2026-11-25; a scene's Animation plays since
// 2026-11-29; a transition's classes under motion-safe: since 2026-12-13; a box shadow drawn at once under the
// keyboard focus, as the media ring's band, since 1.12.0; Focus over an image, a control's ring over a picture, since
// the state shipped; With a background video, a block's room for its video's pause control, since that state shipped;
// a motion played With the scroll, its timing shown only on a clock, a Section's Color from the Section before and a
// carousel viewport's Cursor label, since 1.13.0): building with or without display gives it.
const FL_DT_HASH = '062f0297911ebb4ed8b7f8e157b506abf23bc573';

// Pre:  none
// Post: returns the plugin root
function fl_dt_root(): string
{
    return dirname(__DIR__, 2);
}

// Pre:  $tokenSets defaults to TokenSets::defaults()
// Post: returns the real registry built from src/controls with display
function fl_dt_registry(?array $tokenSets = null): Registry
{
    return RegistryBuilder::build(RegistryBuilder::loadSources(fl_dt_root() . '/src/controls'), $tokenSets ?? TokenSets::defaults());
}

// Pre:  none
// Post: returns the real registry's display
function fl_dt_display(): array
{
    static $display = null;

    return $display ??= fl_dt_registry()->display();
}

// Pre:  $fn throws \UnexpectedValueException
// Post: returns its message, or '' when it throws none
function fl_dt_error(callable $fn): string
{
    try {
        $fn();
    } catch (\UnexpectedValueException $e) {
        return $e->getMessage();
    }

    return '';
}

describe('hash and export', function () {
    it('keeps the registry hash: display is not hashed', function () {
        $sources = RegistryBuilder::loadSources(fl_dt_root() . '/src/controls');
        $withoutDisplay = $sources;
        unset($withoutDisplay['display']);

        expect(array_keys($sources))->toContain('display')
            ->and(fl_dt_registry()->hash())->toBe(FL_DT_HASH)
            ->and(RegistryBuilder::build($withoutDisplay, TokenSets::defaults())->hash())->toBe(FL_DT_HASH)
            ->and(RegistryBuilder::build($withoutDisplay, TokenSets::defaults())->display())->toBeNull();
    });

    it('writes schemas/controls.json (core) and schemas/controls-display.json (display) compactly, hash unchanged', function () {
        $committedCore = file_get_contents(fl_dt_root() . '/schemas/controls.json');
        $committedDisplay = file_get_contents(fl_dt_root() . '/schemas/controls-display.json');
        $coreData = json_decode($committedCore, true, flags: JSON_THROW_ON_ERROR);
        $displayData = json_decode($committedDisplay, true, flags: JSON_THROW_ON_ERROR);

        expect($committedCore)->toBe(fl_dt_registry()->toCoreJson())
            ->and($committedDisplay)->toBe(fl_dt_registry()->toDisplayJson())
            ->and($coreData['hash'])->toBe(FL_DT_HASH)
            ->and($coreData)->not->toHaveKey('display')
            ->and(array_keys($displayData))->toBe(['bgSlots', 'breakpoints', 'groups', 'sectionLayout', 'sectionOverrides', 'stateSections', 'stateTriggers', 'values']);
    });

    it('hashes the canonical JSON without hash and display', function () {
        $object = json_decode(fl_dt_registry()->toJson());
        unset($object->hash, $object->display);

        expect(sha1(json_encode($object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))->toBe(FL_DT_HASH);
    });

    it('round-trips display through fromArray() and validates the hash with it present', function () {
        $registry = fl_dt_registry();
        $loaded = Registry::fromArray(json_decode($registry->toJson(), true));

        expect($loaded->toJson())->toBe($registry->toJson())
            ->and($loaded->hash())->toBe(FL_DT_HASH)
            ->and($loaded->display())->toBe($registry->display());
    });

    it('serves display in toJsonValue() (api/controls) but keeps it out of the compile fixture', function () {
        $fixture = json_decode(file_get_contents(fl_dt_root() . '/tests/fixtures/compile-vocabulary.json'), true);

        expect(property_exists(fl_dt_registry()->toJsonValue(), 'display'))->toBeTrue()
            ->and(property_exists(fl_dt_registry()->toJsonValue(false), 'display'))->toBeFalse()
            ->and($fixture['registry'])->not->toHaveKey('display')
            ->and($fixture['registry']['hash'])->toBe(FL_DT_HASH);
    });

    it('builds display for brand extra colours too, with swatches, while their tokens change the hash', function () {
        $registry = fl_dt_registry(TokenSets::fromBrand(BrandModel::fromConfig(['colors' => ['extra' => ['u' => ['slug' => 'acme', 'name' => 'Acme', 'hex' => '#336699']]]])));
        $value = $registry->display()['values']['bgColor']['acme-500'];

        expect($registry->hash())->not->toBe(FL_DT_HASH)
            ->and($value)->toEqual(['provenance' => 'token', 'swatch' => 'var(--fl-acme-500)']);
    });
});

describe('breakpoints and groups', function () {
    it('gives every breakpoint its min-width and a preview width in its own range (REG4, P8)', function () {
        expect(fl_dt_display()['breakpoints'])->toBe([
            'base' => ['minWidth' => 0, 'previewWidth' => 390],
            'sm' => ['minWidth' => 640, 'previewWidth' => 640],
            'md' => ['minWidth' => 768, 'previewWidth' => 768],
            'lg' => ['minWidth' => 1024, 'previewWidth' => 1024],
            'xl' => ['minWidth' => 1280, 'previewWidth' => 1440],
        ]);
    });

    it('takes a group\'s fallback, buttons, tags and advanced flag, and refuses each malformed (the panel review, 2026-11-28)', function () {
        $display = fl_dt_display()['groups'];
        expect($display['formText']['fallback'])->toBe('ink-body')
            ->and($display['opacity']['buttons'])->toBe(['0', '25', '50', '75', '100']);

        foreach ([
            ['formText', 'fallback', 'nowhere'],
            ['opacity', 'buttons', ['0', '33']],
            ['opacity', 'tags', ['Div']],
            ['opacity', 'advanced', false],
        ] as [$group, $key, $value]) {
            $sources = RegistryBuilder::loadSources(fl_dt_root() . '/src/controls');
            $sources['display']['groups'][$group][$key] = $value;
            expect(fn () => RegistryBuilder::build($sources, TokenSets::defaults()))->toThrow(\UnexpectedValueException::class, "registry.display.groups.{$group}.{$key}");
        }
    });

    it('gives a size, a flex basis, Row spacing and the insets px, a negative inset its length, and the form theme its names (2026-11-28)', function () {
        $values = fl_dt_display()['values'];
        foreach (['size', 'flexBasis', 'spaceX', 'insetAll', 'insetX', 'insetY', 'top', 'right', 'bottom', 'left'] as $group) {
            expect($values[$group]['4']['px'] ?? null)->toBe(16, $group)
                ->and($values[$group]['md']['var'] ?? null)->toBe('--fl-spacing-md', $group);
        }
        expect(DisplayBuilder::px('-top-4'))->toBe(16)
            ->and($values['formTextStyle']['body-md'])->toMatchArray(['label' => 'Body', 'var' => '--fl-text-body-md'])
            ->and($values['formTextStyle']['body-md']['preview']['fontSize'] ?? null)->toBe('var(--fl-text-body-md)')
            ->and($values['formRadius']['md'])->toMatchArray(['label' => 'Medium', 'var' => '--fl-radius-md'])
            ->and($values['formRadius']['none']['preview'] ?? null)->toBe(['borderRadius' => '0']);
    });

    it('lays out Typography, Border and Effects by intent with headed runs, and refuses a layout that misses a group (2026-11-28)', function () {
        $display = fl_dt_registry()->display();
        expect($display['sectionLayout']['typography']['subheadings'])->toBe(['textDecoration' => 'Underline', 'textWrap' => 'Text flow', 'listStyleType' => 'Lists'])
            ->and($display['sectionLayout']['effects']['order'])->not->toContain('willChange')
            ->and($display['groups']['willChange']['advanced'] ?? null)->toBeTrue()
            ->and($display['groups']['alignItems']['crossAxis'] ?? null)->toBe('self')
            ->and($display['groups']['alignSelf']['crossAxis'] ?? null)->toBe('parent');

        $root = fl_dt_root() . '/src/controls';
        foreach ([
            'registry.display.sectionLayout.typography.order' => static function (array &$s): void { $s['display']['sectionLayout']['typography']['order'] = array_values(array_diff($s['display']['sectionLayout']['typography']['order'], ['indent'])); },
            'registry.display.sectionLayout.nowhere' => static function (array &$s): void { $s['display']['sectionLayout']['nowhere'] = ['order' => [], 'subheadings' => []]; },
            'registry.display.sectionLayout.border.subheadings.textColor' => static function (array &$s): void { $s['display']['sectionLayout']['border']['subheadings']['textColor'] = 'Colour'; },
            'registry.display.groups.alignItems.crossAxis' => static function (array &$s): void { $s['display']['groups']['alignItems']['crossAxis'] = 'main'; },
        ] as $path => $break) {
            $sources = RegistryBuilder::loadSources($root);
            $break($sources);
            expect(fn () => RegistryBuilder::build($sources, TokenSets::defaults()))->toThrow(\UnexpectedValueException::class, $path);
        }
    });

    it('refuses a preview width outside its breakpoint range', function () {
        $sources = RegistryBuilder::loadSources(fl_dt_root() . '/src/controls');
        $sources['display']['breakpoints']['lg']['previewWidth'] = 1280;

        expect(fn () => RegistryBuilder::build($sources, TokenSets::defaults()))->toThrow(\UnexpectedValueException::class, 'registry.display.breakpoints.lg.previewWidth');
    });

    it('gives every group a widget, the registry\'s unless display names another, and a label', function () {
        $registry = fl_dt_registry();
        $groups = fl_dt_display()['groups'];
        $authored = require fl_dt_root() . '/src/controls/display/groups.php';

        expect(array_keys($groups))->toBe($registry->order())
            ->and($groups['textSize']['widget'])->toBe('select')
            ->and($groups['fontWeight']['widget'])->toBe('segmented');
        foreach ($groups as $name => $group) {
            expect(DisplayBuilder::WIDGETS)->toContain($group['widget'])
                ->and($group['widget'])->toBe($authored[$name]['widget'] ?? $registry->group($name)['widget'])
                ->and($group['label'])->toBe($registry->group($name)['label']);
        }
    });

    it('ports v1 FOCAL_GRID as the objectPosition grid and adds help texts', function () {
        $groups = fl_dt_display()['groups'];

        expect($groups['objectPosition']['grid'])->toBe([['top-left', 'top', 'top-right'], ['left', 'center', 'right'], ['bottom-left', 'bottom', 'bottom-right']])
            ->and($groups['spaceY']['help'])->toContain('Gap')
            ->and($groups['textColor'])->not->toHaveKey('help');
    });

    it('makes clearing containerDisplay clear its dependents, and no other group (E41, Q12)', function () {
        $flagged = array_keys(array_filter(fl_dt_display()['groups'], static fn (array $group): bool => ($group['clearsDependents'] ?? false) === true));

        expect($flagged)->toBe(['containerDisplay']);
    });

    it('places both background-image slots in Background, the hover one in the Hover tab (E57, P7)', function () {
        expect(fl_dt_display()['bgSlots'])->toBe(['image' => ['section' => 'background', 'state' => null], 'hover' => ['section' => 'background', 'state' => 'hover']]);
    });

    it('keeps the hover animation and transition sections in the Hover tab only (P7), and times the active look (J6)', function () {
        expect(fl_dt_display()['stateSections'])->toBe(['hover' => ['hover-effect', 'transition'], 'itemHover' => ['transition'], 'groupHover' => ['transition'], 'styleHover' => ['transition'], 'siblingHover' => ['transition'], 'active' => ['transition'], 'activeTab' => ['transition'], 'focus' => ['transition'], 'itemFocus' => ['transition'], 'styleFocus' => ['transition'], 'focusInside' => ['transition'], 'fieldFocus' => ['transition'], 'pressed' => ['transition'], 'expanded' => ['transition'], 'inExpanded' => ['transition'], 'closed' => ['transition'], 'starting' => ['transition'], 'paused' => ['transition'], 'inPaused' => ['transition'], 'scrolled' => ['transition'], 'scrollHidden' => ['transition'], 'inScrolled' => ['transition'], 'stuck' => ['transition'], 'inStuck' => ['transition'], 'ended' => ['transition'], 'inEnded' => ['transition'], 'current' => ['transition']])
            ->and(fl_dt_display()['stateTriggers'])->toBe([
                'hover' => ['tab' => 'hover', 'label' => 'This element'],
                'itemHover' => ['tab' => 'hover', 'label' => 'The item'],
                'groupHover' => ['tab' => 'hover', 'label' => 'The component'],
                'styleHover' => ['tab' => 'hover', 'label' => 'The {root}'],
                'active' => ['tab' => 'active', 'label' => 'This element'],
                'activeTab' => ['tab' => 'active', 'label' => 'Its tab'],
                'focus' => ['tab' => 'focus', 'label' => 'This element'],
                'itemFocus' => ['tab' => 'focus', 'label' => 'The item'],
                'styleFocus' => ['tab' => 'focus', 'label' => 'The {root}'],
                'focusInside' => ['tab' => 'focus', 'label' => 'Something inside'],
                'fieldFocus' => ['tab' => 'focus', 'label' => 'Its field'],
                'optionFocus' => ['tab' => 'focus', 'label' => 'Its control'],
                'mediaFocus' => ['tab' => 'focus', 'label' => 'Over an image'],
                'invalid' => ['tab' => 'invalid', 'label' => 'This element'],
                'fieldInvalid' => ['tab' => 'invalid', 'label' => 'Its field'],
                'disabled' => ['tab' => 'disabled', 'label' => 'This element'],
                'pressed' => ['tab' => 'pressed', 'label' => 'This element'],
                'even' => ['tab' => 'even', 'label' => 'This element'],
                'inEven' => ['tab' => 'even', 'label' => 'Its item'],
                'expanded' => ['tab' => 'expanded', 'label' => 'This element'],
                'inExpanded' => ['tab' => 'expanded', 'label' => 'Its toggle'],
                'paused' => ['tab' => 'paused', 'label' => 'This element'],
                'inPaused' => ['tab' => 'paused', 'label' => 'Its control'],
                'scrolled' => ['tab' => 'scrolled', 'label' => 'This element'],
                'inScrolled' => ['tab' => 'scrolled', 'label' => 'Its header'],
                'stuck' => ['tab' => 'stuck', 'label' => 'This element'],
                'inStuck' => ['tab' => 'stuck', 'label' => 'Its sticky container'],
                'ended' => ['tab' => 'ended', 'label' => 'This element'],
                'inEnded' => ['tab' => 'ended', 'label' => 'Its countdown'],
            ]);
    });

    it('shows the background image settings only on nodes with an image (P7)', function () {
        $flagged = array_keys(array_filter(fl_dt_display()['groups'], static fn (array $group): bool => ($group['requiresBg'] ?? false) === true));

        expect($flagged)->toBe(['bgSize', 'bgPosition', 'bgRepeat']);
    });

    it('gives every group taking custom values the input of its kind, and no other group (I3b)', function () {
        $registry = fl_dt_registry();
        $inputs = array_filter(array_map(static fn (array $group): ?array => $group['custom'] ?? null, fl_dt_display()['groups']));
        $length = ['kind' => 'length', 'unit' => 'px', 'step' => 1, 'min' => 0];

        expect(array_keys($inputs))->toBe(array_values(array_filter($registry->order(), static fn (string $name): bool => $registry->customKind($name) !== null)))
            ->and($inputs['imageWidth'])->toBe($length)
            ->and($inputs['borderRadiusTopLeft'])->toBe($length)
            ->and($inputs['textSize'])->toBe($length)
            ->and($inputs['lineHeight'])->toBe(['kind' => 'ratio', 'unit' => '', 'step' => 0.05, 'min' => 0])
            ->and($inputs['letterSpacing'])->toBe(['kind' => 'em', 'unit' => 'em', 'step' => 0.01])
            ->and($inputs['paddingAll'])->toBe($length)
            ->and($inputs['gapX'])->toBe($length)
            ->and($inputs['aspectRatio'])->toBe(['kind' => 'ratio', 'unit' => '', 'step' => 0.05, 'min' => 0])
            ->and($inputs['textScale'])->toBe(['kind' => 'cqw', 'unit' => 'cqw', 'step' => 0.01, 'min' => 0])
            ->and($inputs['borderWidth'])->toBe($length)
            ->and($inputs['borderWidthBottom'])->toBe($length)
            ->and($inputs['bgColor'])->toBe(['kind' => 'gradient'])
            ->and($inputs['boxShadow'])->toBe(['kind' => 'shadow'])
            // A background's square tile, in px.
            ->and($inputs['bgSize'])->toBe($length)
            ->and($inputs['stroke'])->toBe(['kind' => 'stroke'])
            ->and($inputs['outlineWidth'])->toBe($length)
            ->and($inputs['outlineInset'])->toBe($length)
            ->and($inputs['translateX'])->toBe(['kind' => 'offset', 'unit' => 'px', 'step' => 1])
            ->and($inputs['translateY'])->toBe(['kind' => 'offset', 'unit' => 'px', 'step' => 1])
            ->and($inputs['opacity'])->toBe(['kind' => 'percent', 'unit' => '%', 'step' => 1, 'min' => 0, 'max' => 100])
            ->and($inputs['blur'])->toBe($length)
            ->and($inputs['backdropBlur'])->toBe($length)
            // A saturation goes past 100 %: only an opacity, which CSS clamps there, stops at it.
            ->and($inputs['backdropSaturate'])->toBe(['kind' => 'percent', 'unit' => '%', 'step' => 1, 'min' => 0])
            // A zoom past its steps, such as a hover's 101.8 %.
            ->and($inputs['scale'])->toBe(['kind' => 'percent', 'unit' => '%', 'step' => 1, 'min' => 0])
            ->and($inputs['transitionDuration'])->toBe(['kind' => 'ms', 'unit' => 'ms', 'step' => 1, 'min' => 0])
            ->and($inputs['fadeLeft'])->toBe($length)
            ->and($inputs['fadeRight'])->toBe($length)
            // An inset takes a length either way in px, or a share of the parent in % (P15).
            ->and($inputs['top'])->toBe(['kind' => 'place', 'unit' => 'px', 'step' => 1])
            ->and($inputs['insetAll'])->toBe(['kind' => 'place', 'unit' => 'px', 'step' => 1])
            ->and($inputs['spaceX'])->toBe(['kind' => 'offset', 'unit' => 'px', 'step' => 1])
            // 2026-11-28: a motion's timing and a transition's delay take an exact duration, as the transition's own does.
            ->and($inputs['motionDuration'])->toBe(['kind' => 'ms', 'unit' => 'ms', 'step' => 1, 'min' => 0])
            ->and($inputs['motionDelay'])->toBe(['kind' => 'ms', 'unit' => 'ms', 'step' => 1, 'min' => 0])
            ->and($inputs['transitionDelay'])->toBe(['kind' => 'ms', 'unit' => 'ms', 'step' => 1, 'min' => 0])
            ->and(count($inputs))->toBe(70);
    });

    it('encodes the v1 border-in-Button rule as section overrides (E21)', function () {
        $overrides = fl_dt_display()['sectionOverrides'];
        $registry = fl_dt_registry();

        expect($overrides)->toHaveCount(57)
            ->and(array_unique(array_column($overrides, 'section')))->toBe(['button'])
            ->and(array_values(array_unique(array_column($overrides, 'profile'))))->toBe(['button', 'tag:a', 'tag:button'])
            ->and(array_values(array_unique(array_column($overrides, 'group'))))->toBe([
                'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
                'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
                'borderStyle', 'borderColor', 'outlineWidth', 'outlineInset', 'outlineColor', 'outlineStyle', 'stroke',
            ]);
        foreach ($registry->profiles() as $profile => $groups) {
            $isButton = in_array($profile, ['button', 'tag:a', 'tag:button'], true);
            expect(in_array($profile, array_column($overrides, 'profile'), true))->toBe($isButton, $profile);
        }
    });
});

describe('values', function () {
    it('has an entry for every value of every group', function () {
        $registry = fl_dt_registry();
        foreach ($registry->order() as $name) {
            expect(array_map('strval', array_keys(fl_dt_display()['values'][$name])))->toBe(array_column($registry->group($name)['values'], 'value'), $name);
        }
    });

    it('marks a Brand spacing or radius beyond the library\'s scale as the design\'s own, so it is listed with the numbers (BRAND-TOKENS.md phase 6)', function () {
        $model = BrandModel::defaults();
        $model['spacing'][] = ['slug' => 'space-24', 'value' => '24px', 'name' => 'space/24'];
        $model['radius'][] = ['slug' => 'radius-10', 'value' => '10px', 'name' => 'radius/10'];
        $model['radius'][] = ['slug' => 'xl', 'value' => '16px', 'name' => 'xl'];
        $values = fl_dt_registry(TokenSets::fromBrand($model))->display()['values'];

        expect($values['paddingY']['space-24']['provenance'])->toBe('design')
            ->and($values['gap']['space-24']['provenance'])->toBe('design')
            ->and($values['paddingY']['md']['provenance'])->toBe('token')
            ->and($values['borderRadius']['radius-10']['provenance'])->toBe('design')
            ->and($values['borderRadiusTopLeft']['radius-10']['provenance'])->toBe('design')
            ->and($values['borderRadius']['lg']['provenance'])->toBe('token')
            ->and($values['borderRadius']['xl']['provenance'])->toBe('token');
    });

    it('records provenance on groups that mix sources (REG3)', function () {
        $values = fl_dt_display()['values'];

        expect($values['paddingY']['md']['provenance'])->toBe('token')
            ->and($values['paddingY']['section']['provenance'])->toBe('section')
            ->and($values['maxWidth']['section']['provenance'])->toBe('section')
            ->and($values['paddingY']['4']['provenance'])->toBe('scale')
            ->and($values['marginTop']['auto']['provenance'])->toBe('literal')
            ->and($values['textColor']['primary-500']['provenance'])->toBe('token')
            ->and($values['textColor']['amber-400']['provenance'])->toBe('literal')
            ->and($values['fontWeight']['bold'])->not->toHaveKey('provenance');
    });

    it('derives swatches for every colour value: brand vars, literals (v1 STATIC_VALUE_COLORS), opacity and gradients (REG1)', function () {
        $values = fl_dt_display()['values'];
        foreach (['textColor', 'textDecorationColor', 'bgColor', 'borderColor', 'outlineColor', 'underlineColor'] as $group) {
            foreach ($values[$group] as $key => $value) {
                expect(array_key_exists('swatch', $value))->toBeTrue("{$group}.{$key}");
            }
        }

        expect($values['textColor']['white']['swatch'])->toBe('#ffffff')
            ->and($values['textColor']['black']['swatch'])->toBe('#000000')
            ->and($values['textColor']['amber-400']['swatch'])->toBe('oklch(82.8% 0.189 84.429)')
            ->and($values['textColor']['neutral-300']['swatch'])->toBe('var(--fl-neutral-300)')
            ->and($values['textColor']['white/60']['swatch'])->toBe('color-mix(in oklab, #ffffff 60%, transparent)')
            ->and($values['borderColor']['neutral-400/30']['swatch'])->toBe('color-mix(in oklab, var(--fl-neutral-400) 30%, transparent)')
            ->and($values['bgColor']['transparent'])->toEqual(['label' => 'Transparent', 'icon' => 'transparent', 'provenance' => 'literal', 'swatch' => 'transparent'])
            ->and($values['bgColor'])->not->toHaveKeys(['gradient-neutral', 'gradient-overlay'])
            ->and($values['underlineColor']['primary-50']['swatch'])->toBe('var(--fl-primary-50)');
    });

    it('gives px to fixed spacing, size and border steps, and the brand var to token steps', function () {
        $values = fl_dt_display()['values'];

        expect($values['gap']['4'])->toEqual(['provenance' => 'scale', 'px' => 16])
            ->and($values['paddingAll']['px']['px'])->toBe(1)
            ->and($values['paddingAll']['0.5']['px'])->toBe(2)
            ->and($values['marginY']['26px']['px'])->toBe(26)
            ->and($values['marginLeft']['50%'])->toBe(['provenance' => 'literal'])
            ->and($values['imageHeight']['600px']['px'])->toBe(600)
            ->and($values['imageWidth']['1/2'])->toBe(['label' => '50%'])
            ->and($values['maxWidth']['7xl']['px'])->toBe(1280)
            ->and($values['borderWidth']['thin'])->toEqual(['label' => '1px', 'px' => 1])
            ->and($values['borderWidth']['none']['px'])->toBe(0)
            ->and($values['textSize']['text-base']['px'])->toBe(16)
            ->and($values['gap']['md']['var'])->toBe('--fl-spacing-md')
            ->and($values['paddingX']['section']['var'])->toBe('--fl-section-px')
            ->and($values['maxWidth']['section']['var'])->toBe('--fl-section-max')
            ->and($values['textSize']['h1--base']['var'])->toBe('--fl-text-h1--base')
            ->and($values['textStyle']['h1']['var'] ?? null)->toBe('--fl-text-h1')
            ->and($values['borderRadius']['lg']['var'])->toBe('--fl-radius-lg')
            ->and($values['spaceY']['-px'])->not->toHaveKey('var')
            // A text style's line height or letter spacing at one breakpoint reads its variable through Tailwind's
            // shorthand, whose value the editor shows beside it (2026-11-28).
            ->and(DisplayBuilder::cssVar('leading-(--fl-leading-h1--base)'))->toBe('--fl-leading-h1--base')
            ->and(DisplayBuilder::cssVar('tracking-(--fl-tracking-h1--lg)'))->toBe('--fl-tracking-h1--lg');
    });

    it('ports v1 ALIGN_ICONS and ENTRY_DISPLAY_LABELS, with stretch after the item alignments (I3c)', function () {
        $values = fl_dt_display()['values'];
        // Justify fills every line, as stretch fills the cross axis; between spreads the content.
        expect(array_column($values['textAlign'], 'icon'))->toBe(['align-left', 'align-center', 'align-right', 'align-stretch'])
            ->and(array_column($values['contentAlign'], 'icon'))->toBe(['align-left', 'align-center', 'align-right', 'justify-between']);
        foreach (['alignItems', 'alignSelf'] as $group) {
            expect(array_column($values[$group], 'icon'))->toBe(['align-left', 'align-center', 'align-right', 'align-stretch'], $group)
                ->and($values[$group]['stretch']['label'])->toBe('Stretch');
        }

        expect($values['borderWidth']['medium']['label'])->toBe('2px')
            ->and($values['buttonWidth']['auto']['label'])->toBe('Auto')
            ->and($values['buttonWidth']['full']['label'])->toBe('Full')
            ->and($values['flexDirection']['column']['icon'])->toBe('direction-column')
            ->and($values['borderWidthTop']['thin']['label'])->toBe('1px');
    });

    it('previews weights, text styles, sizes and radii; a button\'s variant and size are no group since 2.19.0', function () {
        $values = fl_dt_display()['values'];

        expect($values)->not->toHaveKeys(['buttonVariant', 'buttonSize'])
            ->and($values['fontWeight']['semibold']['preview'])->toBe(['fontWeight' => '600'])
            ->and($values['textStyle']['h2']['preview'])->toBe(['fontFamily' => 'var(--fl-text-h2-family)', 'fontSize' => 'var(--fl-text-h2)', 'fontWeight' => 'var(--fl-text-h2-weight)'])
            ->and($values['textSize']['h2--base']['preview'])->toBe(['fontSize' => 'var(--fl-text-h2--base)'])
            ->and($values['textSize']['text-sm']['preview'])->toBe(['fontSize' => '14px'])
            ->and($values['borderRadius']['full']['preview'])->toBe(['borderRadius' => '9999px']);
    });

    it('names each Brand size, line height and letter spacing by its text style and breakpoint, so the editor groups them', function () {
        $model = BrandModel::defaults();
        foreach ($model['textStyles'] as $i => $style) {
            if ($style['slug'] === 'h1') {
                $model['textStyles'][$i]['sizes'] = ['base' => 40, 'lg' => 56];
                $model['textStyles'][$i]['lineHeights'] = ['base' => 1.2, 'lg' => 1.1];
            }
        }
        $values = fl_dt_registry(TokenSets::fromBrand($model))->display()['values'];
        $export = fl_dt_display()['values'];

        expect($export['textSize']['h2--base'])->toMatchArray(['label' => 'Heading 2 · base', 'group' => 'Heading 2', 'breakpoint' => 'base'])
            ->and($export['textSize']['text-sm'])->not->toHaveKeys(['group', 'breakpoint'])
            ->and($values['textSize']['h1--lg'])->toMatchArray(['label' => 'Heading 1 · lg', 'group' => 'Heading 1', 'breakpoint' => 'lg'])
            ->and($values['lineHeight']['h1--lg'])->toMatchArray(['group' => 'Heading 1', 'breakpoint' => 'lg'])
            ->and($values['lineHeight']['tight'])->not->toHaveKeys(['group', 'breakpoint']);
    });
});

describe('validation', function () {
    it('rejects authored display data for unknown groups, values or keys', function () {
        $sources = RegistryBuilder::loadSources(fl_dt_root() . '/src/controls');
        $build = static function (array $display) use ($sources): void {
            RegistryBuilder::build(['display' => $display + $sources['display']] + $sources, TokenSets::defaults());
        };

        expect(fl_dt_error(fn () => $build(['groups' => ['nope' => ['help' => 'x']]])))->toContain("unknown group 'nope'")
            ->and(fl_dt_error(fn () => $build(['values' => ['textAlign' => ['spread' => ['label' => 'S']]]])))->toContain("unknown value 'spread'")
            ->and(fl_dt_error(fn () => $build(['values' => ['textAlign' => ['left' => ['px' => 4]]]])))->toContain('unknown keys [px]')
            ->and(fl_dt_error(fn () => $build(['groups' => ['textAlign' => ['widget' => 'dial']]])))->toContain("unknown widget \"dial\"")
            ->and(fl_dt_error(fn () => $build(['sectionOverrides' => [['profile' => 'link', 'group' => 'buttonVariant', 'section' => 'button']]])))->toContain('not a group of profile')
            ->and(fl_dt_error(fn () => $build(['breakpoints' => ['base' => ['minWidth' => 0, 'previewWidth' => 390]]])))->toContain('must be keyed by every breakpoint')
            ->and(fl_dt_error(fn () => $build(['groups' => ['objectPosition' => ['grid' => [['top', 'top']]]]])))->toContain('distinct value key')
            ->and(fl_dt_error(fn () => $build(['groups' => ['textColor' => ['clearsDependents' => true]]])))->toContain("no group's visibleWhen tests it with 'self'")
            ->and(fl_dt_error(fn () => $build(['groups' => ['containerDisplay' => ['clearsDependents' => 1]]])))->toContain('must be true when present')
            ->and(fl_dt_error(fn () => $build(['bgSlots' => ['image' => ['section' => 'background', 'state' => null]]])))->toContain('must be keyed by every background slot')
            ->and(fl_dt_error(fn () => $build(['bgSlots' => ['image' => ['section' => 'nowhere', 'state' => null], 'hover' => ['section' => 'background', 'state' => 'hover']]])))->toContain('unknown section "nowhere"')
            ->and(fl_dt_error(fn () => $build(['bgSlots' => ['image' => ['section' => 'background', 'state' => 'nope'], 'hover' => ['section' => 'background', 'state' => 'hover']]])))->toContain('must be null or a state key')
            ->and(fl_dt_error(fn () => $build(['stateSections' => ['hover' => ['nowhere']]])))->toContain('unknown section "nowhere"')
            ->and(fl_dt_error(fn () => $build(['stateSections' => ['nope' => ['transition']]])))->toContain('unknown state "nope"')
            ->and(fl_dt_error(fn () => $build(['groups' => ['bgSize' => ['requiresBg' => 1]]])))->toContain('must be true when present')
            ->and(fl_dt_error(fn () => $build(['groups' => ['imageWidth' => ['custom' => ['kind' => 'length', 'unit' => 'rem', 'step' => 1]]]])))->toContain('unknown keys [custom]');
    });

    it('rejects a malformed display in fromArray()', function () {
        $data = json_decode(fl_dt_registry()->toJson(), true);
        $bad = static function (callable $change) use ($data): string {
            $copy = $data;
            $change($copy);

            return fl_dt_error(fn () => Registry::fromArray($copy));
        };

        expect($bad(function (array &$d) { $d['display']['values']['gap']['4']['provenance'] = 'magic'; }))->toContain('unknown provenance')
            ->and($bad(function (array &$d) { $d['display']['values']['gap']['4']['px'] = -1; }))->toContain('non-negative number')
            ->and($bad(function (array &$d) { unset($d['display']['groups']['gap']); }))->toContain('every registry group')
            ->and($bad(function (array &$d) { $d['display']['values']['fontWeight']['bold']['preview'] = ['font-weight' => '700']; }))->toContain('camelCase')
            ->and($bad(function (array &$d) { $d['display']['extra'] = []; }))->toContain('registry.display')
            ->and($bad(function (array &$d) { $d['display']['bgSlots']['hover'] = ['section' => 'hover', 'label' => 'x']; }))->toContain('unknown keys [label]')
            ->and($bad(function (array &$d) { $d['display']['groups']['imageWidth']['custom']['step'] = 0.5; }))->toContain('registry.display.groups.imageWidth.custom: must be')
            ->and($bad(function (array &$d) { unset($d['display']['groups']['lineHeight']['custom']); }))->toContain('registry.display.groups.lineHeight.custom')
            ->and($bad(function (array &$d) { $d['display']['groups']['marginAll']['custom'] = ['kind' => 'length', 'unit' => 'px', 'step' => 1, 'min' => 0]; }))->toContain('must be absent');
    });
});
