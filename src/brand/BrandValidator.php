<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\helpers\Slug;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * Validates a posted Brand model (schema 2, docs/specs/BRAND-TOKENS.md §2) and normalizes it: hex colours lowercase with
 * '#', every library name present (BrandNames), each slug kebab-case and once in its list, a colour group's ten stops
 * there, a text style's font one of the Brand's, text mark slugs assigned (kept for an existing uid, made unique for a
 * new one), font asset ids turned into uids. Errors carry the dotted path 'brand.<field>' the page maps to its inputs.
 * The design audits stay advisory and are not checked here.
 *
 * @internal
 */
final class BrandValidator
{
    public const MAX_STRING = 255;

    public const W_FONT_FILE_MISSING = 'font_file_missing';

    // A CSS length as the spacing audit accepts it: 0, or a number with px, rem, em or %.
    private const LENGTH = '/^(?:0|(?:\d+(?:\.\d+)?|\.\d+)(?:px|rem|em|%))$/D';

    // A font family: letters, digits, spaces, dots, underscores and hyphens (FigmaFoundations::check() holds a
    // text style's family to it too).
    public const FAMILY = '/^[\p{L}\p{N} ._-]+$/uD';

    private const URL = '/^https?:\/\/[^\s"\'<>]+$/iD';

    private const UID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    private const SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    // A text style's ranges: size in px, line height as a ratio, letter spacing in em. A Figma file's styles come in
    // with what the file declares (a wordmark set at 0.038), so the line height takes any ratio a design might.
    private const SIZE = [1, 400];

    private const LINE_HEIGHT = [0, 10];

    private const LETTER_SPACING = [-1, 1];

    private array $errors = [];

    private array $warnings = [];

    // Pre:  $current is the stored model (its extras give the slugs to keep); $uidFactory returns a fresh
    //       uid for each new extra colour
    // Post: the validator is ready
    public function __construct(
        private readonly array $current,
        private readonly BrandAssets $assets,
        private readonly \Closure $uidFactory,
        private readonly bool $mayLink = true,
    ) {
    }

    // Pre:  $input is the posted 'brand' value
    // Post: returns ['model' => the normalized model with the current uid, or null when there are errors,
    //       'errors' => [{path, code, message}], 'warnings' => [{path, code, message}]]
    public function validate(mixed $input): array
    {
        $this->errors = [];
        $this->warnings = [];
        if (!is_array($input)) {
            $this->error('brand', PresetManager::E_INVALID_TYPE, 'The brand must be an object.');

            return $this->result(null);
        }

        $groups = $this->colorGroups($input['colorGroups'] ?? null);
        $colors = $this->colors($input['colors'] ?? null, $groups);
        $fonts = $this->fonts($input['fonts'] ?? null);
        $gradient = self::map($input['gradient'] ?? null);
        $model = [
            'schema' => BrandModel::SCHEMA,
            'uid' => $this->current['uid'],
            'colorGroups' => $groups,
            'colors' => $colors,
            'gradient' => ['enabled' => $this->bool($gradient['enabled'] ?? false, 'gradient.enabled')],
            'grounds' => $this->grounds($input['grounds'] ?? null, $groups, $colors),
            'fonts' => $fonts,
            'textStyles' => $this->textStyles($input['textStyles'] ?? null, array_column($fonts, 'slug')),
            'spacing' => $this->lengthList($input['spacing'] ?? null, BrandNames::SPACING, 'spacing'),
            'radius' => $this->lengthList($input['radius'] ?? null, BrandNames::RADIUS, 'radius'),
            'layout' => $this->layout(self::map($input['layout'] ?? null)),
            'marks' => [],
            'motions' => [],
            // The file the Brand was loaded from is the load's (fields-library/figma/foundations): a save keeps it.
            'source' => $this->current['source'] ?? null,
        ];
        $slugs = array_column($colors, 'slug');
        foreach (['from', 'to'] as $end) {
            $model['gradient'][$end] = $this->gradientEnd($gradient[$end] ?? null, $slugs, "gradient.{$end}");
        }
        $model['marks'] = $this->marks($input['marks'] ?? [], $model);
        $model['motions'] = array_key_exists('motions', $input) ? $this->motions($input['motions']) : ($this->current['motions'] ?? BrandMotions::library());
        $model['timing'] = $this->timing($input['timing'] ?? null);
        $model['pageTransition'] = $this->bool($input['pageTransition'] ?? false, 'pageTransition');
        $model['motionSystem'] = $this->motionSystem($input['motionSystem'] ?? null);
        $model['motionValues'] = $this->motionValues($input['motionValues'] ?? null, $groups, $colors, array_column($fonts, 'slug'));
        // A chosen view transition is the page transition an older reader of the Brand file sees; returning from one to
        // auto clears the flag so it never remains trapped on without a UI switch.
        if ($model['motionSystem']['viewTransition'] !== BrandMotionSystem::AUTO) {
            $model['pageTransition'] = $model['motionSystem']['viewTransition'] !== 'instant';
        } elseif (($this->current['motionSystem']['viewTransition'] ?? BrandMotionSystem::AUTO) !== BrandMotionSystem::AUTO) {
            $model['pageTransition'] = false;
        }
        // The source stays last, as the model writes it.
        $model = array_diff_key($model, ['source' => true]) + ['source' => $model['source']];
        $this->cssNames($model);

        return $this->result($this->errors === [] ? $model : null);
    }

    // Pre:  $model is the model validated so far
    // Post: one E_INVALID at a row's .slug for each CSS variable it would write that another row, the layout, the
    //       gradient or a reserved name (BrandNames::RESERVED_VARIABLES) writes first: each --fl- name has one owner, so
    //       no token draws another's value; a colour named as one of the registry's own colours (BrandNames::
    //       RESERVED_COLORS) is refused too, since a preset could not tell the two apart
    private function cssNames(array $model): void
    {
        $owners = array_fill_keys(BrandNames::RESERVED_VARIABLES, 'reserved');
        foreach (['--fl-section-py', '--fl-section-px', '--fl-section-max', '--fl-gradient'] as $name) {
            $owners[$name] = 'layout';
        }
        foreach (BrandGrounds::variables() as $name) {
            $owners[$name] = 'grounds';
        }
        foreach (BrandTiming::variables() as $name) {
            $owners[$name] = 'timing';
        }
        foreach (BrandMotionSystem::variables() as $name) {
            $owners[$name] = 'motionSystem';
        }
        // The colours go last: a stop's variable is its bare slug (a named colour's --fl-c-<slug>), so it is the one
        // renamed when it meets a font's, a text style's, a spacing's or a radius's.
        $rows = [];
        foreach ($model['fonts'] as $i => $font) {
            $rows[] = ["fonts.{$i}.slug", ["--fl-font-{$font['slug']}"]];
        }
        foreach ($model['textStyles'] as $i => $style) {
            $s = "--fl-text-{$style['slug']}";
            $rows[] = ["textStyles.{$i}.slug", [$s, "{$s}-weight", "{$s}-leading", "{$s}-family", "{$s}-tracking", "{$s}-style", "{$s}-case"]];
        }
        foreach (['spacing', 'radius'] as $list) {
            foreach ($model[$list] as $i => $entry) {
                $rows[] = ["{$list}.{$i}.slug", ["--fl-{$list}-{$entry['slug']}"]];
            }
        }
        $refused = array_flip(array_column($this->errors, 'path'));
        foreach ($model['colors'] as $i => $color) {
            if (in_array($color['slug'], BrandNames::RESERVED_COLORS, true) && !isset($refused["brand.colors.{$i}.slug"])) {
                $this->error("colors.{$i}.slug", PresetManager::E_INVALID, "“{$color['slug']}” is one of the colours the controls offer beside the Brand's: give it another name.");
                $refused["brand.colors.{$i}.slug"] = true;
            }
            $rows[] = ["colors.{$i}.slug", [BrandModel::colorVar($model, $color['slug'])]];
        }
        foreach ($rows as [$path, $names]) {
            $taken = array_values(array_filter($names, static fn (string $name): bool => isset($owners[$name])));
            // A slug already refused (twice in its list, not kebab-case) is reported once.
            if ($taken !== [] && !isset($refused["brand.{$path}"])) {
                $this->error($path, PresetManager::E_INVALID, "This name would write {$taken[0]}, which another of the Brand's tokens writes: give it another name.");
            }
            if ($taken !== []) {
                continue;
            }
            $owners += array_fill_keys($names, $path);
        }
    }

    // Pre:  $value is the posted colour group list
    // Post: returns the groups [{slug, name, role, enabled}]: every library group (BrandNames::COLOR_GROUPS) present
    //       (E_REQUIRED at colorGroups otherwise), primary and neutral always on, each slug kebab-case and once
    //       (E_INVALID at .slug), each a name (E_REQUIRED at .name)
    private function colorGroups(mixed $value): array
    {
        $groups = [];
        foreach ($this->rows($value, 'colorGroups', 'colour groups') as $i => $row) {
            $path = "colorGroups.{$i}";
            $slug = $this->slug($row['slug'] ?? null, array_column($groups, 'slug'), "{$path}.slug");
            $name = trim($this->text($row['name'] ?? '', "{$path}.name"));
            if ($name === '') {
                $this->error("{$path}.name", PresetManager::E_REQUIRED, 'Give the colour a name.');
            }
            $groups[] = [
                'slug' => $slug,
                'name' => $name,
                'role' => $this->text($row['role'] ?? '', "{$path}.role"),
                'enabled' => in_array($slug, ['primary', 'neutral'], true) || $this->bool($row['enabled'] ?? true, "{$path}.enabled"),
            ];
        }
        $this->requireNames(array_column($groups, 'slug'), BrandNames::COLOR_GROUPS, 'colorGroups', 'colour');

        return $groups;
    }

    // Pre:  $value is the posted colour list; $groups the validated groups
    // Post: returns the colours [{slug, group, hex, name}]: each slug kebab-case and once, its group one of $groups or
    //       null (a named colour), its hex a 6-digit hex, its name text; every group's ten stops '<group>-<stop>' present
    //       (E_REQUIRED at colors otherwise)
    private function colors(mixed $value, array $groups): array
    {
        $groupSlugs = array_column($groups, 'slug');
        $colors = [];
        foreach ($this->rows($value, 'colors', 'colours') as $i => $row) {
            $path = "colors.{$i}";
            $group = $row['group'] ?? null;
            if ($group !== null && !in_array($group, $groupSlugs, true)) {
                $this->error("{$path}.group", PresetManager::E_INVALID, 'A colour belongs to one of the Brand\'s colour groups, or to none.');
                $group = null;
            }
            $colors[] = [
                'slug' => $this->slug($row['slug'] ?? null, array_column($colors, 'slug'), "{$path}.slug"),
                'group' => $group,
                'hex' => $this->hex($row['hex'] ?? null, "{$path}.hex"),
                'name' => trim($this->text($row['name'] ?? '', "{$path}.name")),
            ];
        }
        $this->requireNames(array_column($colors, 'slug'), BrandNames::stops($groupSlugs), 'colors', 'colour');

        return $colors;
    }

    // Pre:  $value is the posted font list
    // Post: returns the fonts [{slug, family, source, url, assetUid, fallback}]: the principal one present, each slug
    //       kebab-case and once; each font as font() checks it
    private function fonts(mixed $value): array
    {
        $fonts = [];
        foreach ($this->rows($value, 'fonts', 'fonts') as $i => $row) {
            $slug = $this->slug($row['slug'] ?? null, array_column($fonts, 'slug'), "fonts.{$i}.slug");
            $fonts[] = ['slug' => $slug] + $this->font($row, "fonts.{$i}", $slug);
        }
        $this->requireNames(array_column($fonts, 'slug'), [BrandNames::PRINCIPAL_FONT], 'fonts', 'font');

        return $fonts;
    }

    // Pre:  $value is the posted text style list; $fonts the validated fonts' slugs
    // Post: returns the styles [{slug, name, font, weight, italic, case, lineHeightUnit, sizes, lineHeights,
    //       letterSpacings}]: every library style present, each slug kebab-case and once, a name, its font one of $fonts,
    //       a weight 100–900 in steps of 100, a case of FigmaFoundations::CASES or none, a line-height unit 'percent',
    //       'px' or none, and per breakpoint (base required, BrandModel::BREAKPOINTS only) a size of 1–400 px, a line
    //       height of 0.5–4 and a letter spacing of -1 to 1 em
    private function textStyles(mixed $value, array $fonts): array
    {
        $styles = [];
        foreach ($this->rows($value, 'textStyles', 'text styles') as $i => $row) {
            $path = "textStyles.{$i}";
            $slug = $this->slug($row['slug'] ?? null, array_column($styles, 'slug'), "{$path}.slug");
            if (in_array($slug, BrandNames::RESERVED_TEXT_STYLES, true)) {
                $this->error("{$path}.slug", PresetManager::E_INVALID, "“{$slug}” is one of the sizes the controls offer beside the Brand's styles: give the style another name.");
            }
            $name = trim($this->text($row['name'] ?? '', "{$path}.name"));
            if ($name === '') {
                $this->error("{$path}.name", PresetManager::E_REQUIRED, 'Give the text style a name.');
            }
            $font = $row['font'] ?? null;
            if (!in_array($font, $fonts, true)) {
                $this->error("{$path}.font", PresetManager::E_INVALID, 'A text style draws with one of the Brand\'s fonts.');
                $font = BrandNames::PRINCIPAL_FONT;
            }
            $weight = $this->number($row['weight'] ?? null, 100, 900, "{$path}.weight", 'Weight must be 100–900 in steps of 100.');
            if (fmod((float) $weight, 100.0) !== 0.0) {
                $this->error("{$path}.weight", PresetManager::E_INVALID, 'Weight must be 100–900 in steps of 100.');
            }
            $styles[] = [
                'slug' => $slug,
                'name' => $name,
                'font' => $font,
                'weight' => (int) $weight,
                'italic' => $this->bool($row['italic'] ?? false, "{$path}.italic"),
                'case' => $this->markOption($row['case'] ?? null, static fn (mixed $c): bool => in_array($c, FigmaFoundations::CASES, true), "{$path}.case", 'A case is uppercase, lowercase, capitalize, small-caps or all-small-caps.'),
                'lineHeightUnit' => $this->markOption($row['lineHeightUnit'] ?? null, static fn (mixed $u): bool => in_array($u, BrandModel::LINE_HEIGHT_UNITS, true), "{$path}.lineHeightUnit", 'A line-height unit is percent, px or auto.'),
                'sizes' => $this->perBreakpoint($row['sizes'] ?? null, self::SIZE, "{$path}.sizes", 'Size must be between 1 and 400 px.'),
                'lineHeights' => $this->perBreakpoint($row['lineHeights'] ?? null, self::LINE_HEIGHT, "{$path}.lineHeights", 'Line height must be between 0 and 10.'),
                'letterSpacings' => $this->perBreakpoint($row['letterSpacings'] ?? null, self::LETTER_SPACING, "{$path}.letterSpacings", 'Letter spacing must be between -1 and 1 em (e.g. -0.02).'),
            ];
        }
        $this->requireNames(array_column($styles, 'slug'), BrandNames::TEXT_STYLES, 'textStyles', 'text style');

        return $styles;
    }

    // Pre:  $value is a posted map of breakpoint => number; [$min, $max] its range
    // Post: returns bp => number in BrandModel::BREAKPOINTS order: base required (E_REQUIRED at .base), each value a
    //       number within the range (E_INVALID at .<bp>), an unknown breakpoint refused (E_INVALID)
    private function perBreakpoint(mixed $value, array $range, string $path, string $message): array
    {
        $value = self::map($value);
        foreach (array_diff(array_keys($value), BrandModel::BREAKPOINTS) as $bp) {
            $this->error("{$path}.{$bp}", PresetManager::E_INVALID, 'A value is set at ' . implode(', ', BrandModel::BREAKPOINTS) . ' only.');
        }
        if (!array_key_exists('base', $value)) {
            $this->error("{$path}.base", PresetManager::E_REQUIRED, 'Give a value for phones (base).');
        }
        $values = [];
        foreach (BrandModel::BREAKPOINTS as $bp) {
            if (array_key_exists($bp, $value)) {
                $values[$bp] = $this->number($value[$bp], $range[0], $range[1], "{$path}.{$bp}", $message);
            }
        }

        return $values;
    }

    // Pre:  $value is a posted [{slug, value, name}] list; $library the names it must hold
    // Post: returns [{slug, value, name}]: each slug kebab-case and once, none named as a value the controls offer of
    //       their own (BrandNames::reservedSpacing(), RESERVED_RADIUS), each value a CSS length (lengths()), each name
    //       text, every library name present
    private function lengthList(mixed $value, array $library, string $section): array
    {
        $list = [];
        foreach ($this->rows($value, $section, $section) as $i => $row) {
            $slug = $this->slug($row['slug'] ?? null, array_column($list, 'slug'), "{$section}.{$i}.slug");
            if ($section === 'spacing' ? BrandNames::reservedSpacing($slug) : in_array($slug, BrandNames::RESERVED_RADIUS, true)) {
                $what = $section === 'spacing' ? 'values the controls offer beside the Brand\'s spacing' : 'radii the controls offer beside the Brand\'s';
                $this->error("{$section}.{$i}.slug", PresetManager::E_INVALID, "“{$slug}” is one of the {$what}: give the token another name.");
            }
            $list[] = ['slug' => $slug, 'value' => $this->lengths(['value' => $row['value'] ?? ''], ['value'], "{$section}.{$i}")['value'], 'name' => trim($this->text($row['name'] ?? '', "{$section}.{$i}.name"))];
        }
        $this->requireNames(array_column($list, 'slug'), $library, $section, $section === 'radius' ? 'radius' : 'spacing');

        return $list;
    }

    // Pre:  $value is a posted list
    // Post: returns its rows that are maps, an error for each other (E_INVALID_TYPE) and for a value that is no list
    private function rows(mixed $value, string $path, string $what): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->error($path, PresetManager::E_INVALID_TYPE, "The {$what} must be a list.");

            return [];
        }
        $rows = [];
        foreach ($value as $i => $row) {
            if (is_array($row)) {
                $rows[$i] = $row;
            } else {
                $this->error("{$path}.{$i}", PresetManager::E_INVALID_TYPE, "Each of the {$what} must be an object.");
            }
        }

        return $rows;
    }

    // Pre:  $taken lists the slugs before this row in its list
    // Post: returns $value when it is a kebab-case slug not in $taken; else its text with E_INVALID at $path
    private function slug(mixed $value, array $taken, string $path): string
    {
        if (!is_string($value) || preg_match(self::SLUG, $value) !== 1 || in_array($value, $taken, true)) {
            $this->error($path, PresetManager::E_INVALID, 'A name in CSS takes lower-case letters, digits and single hyphens only, once in its list.');

            return is_string($value) ? $value : '';
        }

        return $value;
    }

    // Pre:  $slugs are a list's validated slugs; $required the names it must hold
    // Post: one E_REQUIRED at $path per required name missing from $slugs
    private function requireNames(array $slugs, array $required, string $path, string $what): void
    {
        foreach (array_diff($required, $slugs) as $missing) {
            $this->error($path, PresetManager::E_REQUIRED, "The Brand has no {$what} '{$missing}': the library's presets use it.");
        }
    }

    // Pre:  $slugs are the validated colours' slugs
    // Post: returns $value when it is null or one of them, else null with E_INVALID at $path; an end whose group is off
    //       is kept, and the gradient is drawn only while both ends are on (BrandMarks::gradientActive())
    private function gradientEnd(mixed $value, array $slugs, string $path): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (in_array($value, $slugs, true)) {
            return $value;
        }
        $this->error($path, PresetManager::E_INVALID, 'A gradient end is one of the Brand\'s colours.');

        return null;
    }

    // Pre:  $value is the posted Background tones; $groups and $colors the colour groups and colours validated so far
    // Post: returns every tone with every ink (BrandGrounds): a value left out takes its default, and one that names no
    //       colour of the Brand, white or black, or an alpha outside 1–99, is an E_INVALID at grounds.<tone>.<ink>. A
    //       group's ten stops count whether posted or not, since a missing one is the colours' own error; a colour in a
    //       group that is off is kept, as a gradient's end: the CSS draws it again once the group is on
    private function grounds(mixed $value, array $groups, array $colors): array
    {
        $grounds = BrandGrounds::read($value);
        $drawn = array_column($colors, 'slug');
        foreach (array_column($groups, 'slug') as $group) {
            foreach (array_keys(ColorScale::STOPS) as $stop) {
                $drawn[] = "{$group}-{$stop}";
            }
        }
        foreach ($grounds as $tone => $inks) {
            foreach ($inks as $ink => $color) {
                if (BrandGrounds::parse($color, $drawn) === null) {
                    $this->error("grounds.{$tone}.{$ink}", PresetManager::E_INVALID, 'A tone\'s colour is one of the Brand\'s colours, white or black, at an alpha of 1 to 99 % when below full.');
                }
            }
        }

        return $grounds;
    }

    // Pre:  $value is the posted timing, or null when none is posted
    // Post: returns every token (BrandTiming): one left out takes its default, and a duration that is no whole number
    //       of 0 to 5000 ms or a curve that is no CSS easing keyword or cubic-bezier() of x in 0 to 1 is an E_INVALID at
    //       timing.<token>
    private function timing(mixed $value): array
    {
        if ($value !== null && !is_array($value)) {
            $this->error('timing', PresetManager::E_INVALID_TYPE, 'The timing must be an object.');
        }
        $posted = is_array($value) ? $value : [];
        foreach (BrandTiming::DEFAULTS as $token => $default) {
            if (array_key_exists($token, $posted) && !BrandTiming::valid($token, $posted[$token])) {
                $this->error("timing.{$token}", PresetManager::E_INVALID, in_array($token, BrandTiming::DURATIONS, true)
                    ? 'A duration is a whole number of milliseconds, from 0 to ' . BrandTiming::MAX_MS . '.'
                    : 'A curve is linear, ease, ease-in, ease-out, ease-in-out or a cubic-bezier() whose x values lie from 0 to 1.');
            }
        }

        return BrandTiming::read($posted);
    }

    // Pre:  $value is the posted motion choices, or null when none are posted
    // Post: returns every choice (BrandMotionSystem::CHOICES): one left out is 'auto'; a key that is no choice, or an
    //       option that is not one of its choice's nor 'auto', is an E_INVALID at motionSystem.<key>
    private function motionSystem(mixed $value): array
    {
        if ($value !== null && !is_array($value)) {
            $this->error('motionSystem', PresetManager::E_INVALID_TYPE, 'The motion system must be an object.');
        }
        $posted = is_array($value) ? $value : [];
        foreach ($posted as $key => $option) {
            $options = BrandMotionSystem::CHOICES[$key] ?? null;
            if ($options === null) {
                $this->error("motionSystem.{$key}", PresetManager::E_INVALID, 'The motion system has no such choice.');
            } elseif ($option !== BrandMotionSystem::AUTO && !in_array($option, $options, true)) {
                $this->error("motionSystem.{$key}", PresetManager::E_INVALID, 'A choice is auto or one of: ' . implode(', ', $options) . '.');
            }
        }

        return BrandMotionSystem::readChoices($posted);
    }

    // Pre:  $value is the posted motion values, or null when none are posted; $groups and $colors the validated colour
    //       groups and colours, $fonts the validated font slugs
    // Post: returns the values posted (BrandMotionSystem::readValues()); a key that is no value, a value not of its
    //       kind's shape (validShape()), a colour pick of no colour the Brand has (an ink token, a stop of one of its
    //       groups, a named colour, white or black) or a font pick of no font of the Brand's but mono is an E_INVALID at
    //       motionValues.<key>
    private function motionValues(mixed $value, array $groups, array $colors, array $fonts): array
    {
        if ($value !== null && !is_array($value)) {
            $this->error('motionValues', PresetManager::E_INVALID_TYPE, 'The motion values must be an object.');
        }
        $posted = is_array($value) ? $value : [];
        $colours = [...array_column($colors, 'slug'), 'white', 'black', ...TokenSets::INK, ...TokenSets::INK_SURFACES];
        foreach (array_column($groups, 'slug') as $group) {
            foreach (array_keys(ColorScale::STOPS) as $stop) {
                $colours[] = "{$group}-{$stop}";
            }
        }
        foreach ($posted as $key => $v) {
            $spec = BrandMotionSystem::VALUES[$key] ?? null;
            if ($spec === null) {
                $this->error("motionValues.{$key}", PresetManager::E_INVALID, 'The motion system has no such value.');
                continue;
            }
            [$kind, $min, $max] = $spec;
            $known = match ($kind) {
                'colour' => is_string($v) && in_array(explode('/', $v)[0], $colours, true),
                'font' => $v === 'mono' || in_array($v, $fonts, true),
                default => true,
            };
            if (!BrandMotionSystem::validShape((string) $key, $v) || !$known) {
                $this->error("motionValues.{$key}", PresetManager::E_INVALID, match ($kind) {
                    'curve' => 'A curve is linear, ease, ease-in, ease-out, ease-in-out or a cubic-bezier() whose x values lie from 0 to 1.',
                    'pair' => "Two whole lengths of 0 to {$max} px, as “3px 6px”.",
                    'colour' => 'A colour is one of the Brand\'s, an ink token, white or black, at an alpha of 1 to 99 % when below full.',
                    'font' => 'A font is mono or one of the Brand\'s fonts.',
                    'switch' => 'A switch is 1, on, or 0, off.',
                    default => "A number of {$min} to {$max}" . ($kind === 'factor' || $kind === 'int' ? '' : " {$kind}") . '.',
                });
            }
        }

        return BrandMotionSystem::readValues($posted);
    }

    // Pre:  $value is the posted motion list
    // Post: returns the motions (BrandMotions): every library motion, a row of its slug edited and the library's own where
    //       none names it, then each row of the site's own, a stored slug kept and a new one made from its name, unique.
    //       A row needs a name, keyframes BrandMotions::parse() accepts (the CSS of a keyframe rule's body, or its parsed
    //       list), a duration of 50 to 20000 ms, a CSS timing function and 1 to 10 or 'infinite' iterations (E_INVALID or
    //       E_REQUIRED at its path otherwise)
    private function motions(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->error('motions', PresetManager::E_INVALID_TYPE, 'The motions must be a list.');

            return BrandMotions::library();
        }
        $library = array_column(BrandMotions::library(), null, 'slug');
        $stored = array_column($this->current['motions'] ?? [], 'slug');
        $taken = array_keys($library);
        $edited = [];
        $own = [];
        foreach ($value as $i => $row) {
            $path = "motions.{$i}";
            if (!is_array($row)) {
                $this->error($path, PresetManager::E_INVALID_TYPE, 'A motion must be an object.');
                continue;
            }
            $name = trim($this->text($row['name'] ?? '', "{$path}.name"));
            if ($name === '') {
                $this->error("{$path}.name", PresetManager::E_REQUIRED, 'Give the motion a name.');
            }
            $keyframes = $row['keyframes'] ?? null;
            if (is_string($keyframes) && strlen($keyframes) > BrandMotions::MAX_KEYFRAMES) {
                $this->error("{$path}.keyframes", PresetManager::E_INVALID, 'A motion\'s keyframes hold ' . (BrandMotions::MAX_KEYFRAMES / 1024) . ' KB at most.');
                continue;
            }
            $parsed = is_string($keyframes) ? BrandMotions::parse($keyframes) : (is_array($keyframes) ? BrandMotions::parse(BrandMotions::write(array_filter($keyframes, 'is_array'))) : null);
            if ($parsed === null) {
                $this->error("{$path}.keyframes", PresetManager::E_INVALID, 'Keyframes are from, to or percentages, each animating ' . implode(', ', BrandMotions::PROPERTIES) . ' with plain values: no url(), quotes or braces.');
            }
            $duration = $row['duration'] ?? null;
            if (!BrandMotions::duration($duration)) {
                $this->error("{$path}.duration", PresetManager::E_INVALID, 'A duration is 50 to 20000 ms, or the Brand\'s fast, base or slow.');
            }
            if (!BrandMotions::easing($row['easing'] ?? null)) {
                $this->error("{$path}.easing", PresetManager::E_INVALID, 'An easing is linear, ease, ease-in, ease-out, ease-in-out, a cubic-bezier(), steps() or the Brand\'s brand-out or brand-in-out.');
            }
            if (!BrandMotions::iterations($row['iterations'] ?? null)) {
                $this->error("{$path}.iterations", PresetManager::E_INVALID, 'A motion repeats 1 to 10 times, or infinite.');
            }
            $slug = is_string($row['slug'] ?? null) ? $row['slug'] : '';
            $motion = ['slug' => $slug, 'name' => $name, 'keyframes' => $parsed ?? [], 'duration' => BrandMotions::duration($duration) ? $duration : 600, 'easing' => trim((string) ($row['easing'] ?? 'ease-out')), 'iterations' => (string) ($row['iterations'] ?? '1')];
            if (isset($library[$slug])) {
                $edited[$slug] = $motion;
                continue;
            }
            if ($slug === '' || !in_array($slug, $stored, true) || in_array($slug, $taken, true) || BrandNames::reservedMotion($slug)) {
                $base = Slug::kebab($name);
                $base = $base === '' ? 'motion' : (BrandNames::reservedMotion($base) ? "motion-{$base}" : $base);
                $motion['slug'] = BrandModel::uniqueSlug($base, $taken);
            }
            $taken[] = $motion['slug'];
            $own[] = $motion;
        }
        if (count($own) > BrandMotions::MAX_OWN) {
            $this->error('motions', PresetManager::E_INVALID, 'A Brand holds ' . BrandMotions::MAX_OWN . ' motions of its own at most.');
        }

        return [...array_values(array_map(static fn (array $motion): array => $edited[$motion['slug']] ?? $motion, $library)), ...$own];
    }

    // Pre:  $value is the posted text mark list; $model the model validated so far (its colours, gradient, fonts, text
    //       styles and source)
    // Post: returns the marks (BrandMarks): the first row naming a stored uid keeps it and its stored slug, which must
    //       be kebab-case and no other mark's (E_INVALID at .slug otherwise); any other row gets a fresh uid and a slug
    //       unique among every mark. Each property must be one the Brand draws (E_INVALID at its path), a mark sets a
    //       colour or a fill, not both, and it must set something (E_REQUIRED); italic off is upright (false) for a mark
    //       the Brand's source declares, the text's own (null) for one of the Brand's
    private function marks(mixed $value, array $model): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->error('marks', PresetManager::E_INVALID_TYPE, 'The text marks must be a list.');

            return [];
        }
        $stored = array_column($this->current['marks'] ?? [], null, 'uid');
        $kept = array_values(array_filter(array_map(static fn (mixed $row): ?string => is_array($row) && is_string($row['uid'] ?? null) && isset($stored[$row['uid']]) ? $row['uid'] : null, $value)));
        $taken = array_column(array_intersect_key($stored, array_flip($kept)), 'slug');
        $declared = array_column($model['source']['foundations']['marks'] ?? [], 'slug');

        $marks = [];
        $seen = [];
        foreach ($value as $i => $row) {
            $path = "marks.{$i}";
            if (!is_array($row)) {
                $this->error($path, PresetManager::E_INVALID_TYPE, 'A text mark must be an object.');
                continue;
            }
            $name = trim($this->text($row['name'] ?? '', "{$path}.name"));
            if ($name === '') {
                $this->error("{$path}.name", PresetManager::E_REQUIRED, 'Give the mark a name.');
            }
            $uid = is_string($row['uid'] ?? null) ? $row['uid'] : null;
            if ($uid !== null && isset($stored[$uid]) && !isset($seen[$uid])) {
                $slug = $stored[$uid]['slug'];
                if ($slug === '' || Slug::kebab($slug) !== $slug || in_array($slug, array_column($marks, 'slug'), true)) {
                    $this->error("{$path}.slug", PresetManager::E_INVALID, 'A mark\'s class takes lower-case letters, digits and single hyphens only, and is no other mark\'s.');
                }
                $seen[$uid] = true;
            } else {
                $uid = ($this->uidFactory)();
                $base = Slug::kebab($name);
                $slug = BrandModel::uniqueSlug($base !== '' ? $base : 'mark', $taken);
                $taken[] = $slug;
            }
            $italic = $row['italic'] ?? null;
            $mark = [
                'uid' => $uid,
                'name' => $name,
                'slug' => $slug,
                'color' => $this->markColor($row['color'] ?? null, $model, "{$path}.color"),
                'fill' => $this->markFill($row['fill'] ?? null, $model, "{$path}.fill"),
                'font' => $this->markOption($row['font'] ?? null, static fn (mixed $font): bool => is_string($font) && BrandModel::entry($model, 'fonts', $font) !== null, "{$path}.font", 'A font is one of the Brand\'s fonts.'),
                'weight' => $this->markOption($row['weight'] ?? null, BrandMarks::weight(...), "{$path}.weight", 'A weight is 100 to 900, in steps of 100.'),
                'italic' => $italic === null ? null : ($this->bool($italic, "{$path}.italic") || in_array($slug, $declared, true) ? (bool) $italic : null),
                'letterSpacing' => $this->markOption($row['letterSpacing'] ?? null, static fn (mixed $em): bool => (is_int($em) || is_float($em)) && $em >= self::LETTER_SPACING[0] && $em <= self::LETTER_SPACING[1], "{$path}.letterSpacing", 'Letter spacing must be between -1 and 1 em (e.g. -0.02).'),
                'size' => $this->markOption($row['size'] ?? null, static fn (mixed $style): bool => is_string($style) && BrandModel::entry($model, 'textStyles', $style) !== null, "{$path}.size", 'A size is one of the Brand\'s text styles.'),
                'case' => $this->markOption($row['case'] ?? null, static fn (mixed $c): bool => in_array($c, FigmaFoundations::CASES, true), "{$path}.case", 'A case is uppercase, lowercase, capitalize, small-caps or all-small-caps.'),
                'decoration' => $this->markOption($row['decoration'] ?? null, static fn (mixed $d): bool => in_array($d, FigmaFoundations::DECORATIONS, true), "{$path}.decoration", 'A decoration is underline or line-through.'),
            ];
            if ($mark['color'] !== null && $mark['fill'] !== null) {
                $this->error("{$path}.fill", PresetManager::E_INVALID, 'A mark takes a colour or a fill, not both.');
            }
            if (array_filter(array_diff_key($mark, ['uid' => true, 'name' => true, 'slug' => true]), static fn (mixed $v): bool => $v !== null) === []) {
                $this->error($path, PresetManager::E_REQUIRED, 'Give the mark a colour or a font property: a mark that changes nothing marks nothing.');
            }
            $marks[] = $mark;
        }

        return $marks;
    }

    // Pre:  $model is the model validated so far
    // Post: returns $value when it is null, 'gradient' while the Brand's gradient is drawn, or a colour the CSS draws;
    //       null otherwise, with E_INVALID at $path
    private function markColor(mixed $value, array $model, string $path): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value === BrandMarks::GRADIENT ? BrandMarks::gradientActive($model) : is_string($value) && isset((BrandModel::activeColors($model) + BrandMarks::KEYWORDS)[$value])) {
            return $value;
        }
        $this->error($path, PresetManager::E_INVALID, 'A mark\'s colour is one of the Brand\'s colours that is on, white or black, or its gradient while it is on.');

        return null;
    }

    // Pre:  $model is the model validated so far
    // Post: returns $value when it is null or a fill (BrandMarks): {color, opacity} with a colour the CSS draws and an
    //       opacity of 0–1, or {gradient {angle, stops}} with two or more stops, each a colour the CSS draws or null, an
    //       opacity of 0–1 and a position of 0–100; null otherwise, with E_INVALID at $path
    private function markFill(mixed $value, array $model, string $path): ?array
    {
        if ($value === null) {
            return null;
        }
        $colors = BrandModel::activeColors($model) + BrandMarks::KEYWORDS;
        $unit = static fn (mixed $n, int|float $max): bool => (is_int($n) || is_float($n)) && $n >= 0 && $n <= $max;
        $stop = static fn (mixed $s): bool => is_array($s) && (!isset($s['color']) || (is_string($s['color']) && isset($colors[$s['color']]))) && $unit($s['opacity'] ?? null, 1) && $unit($s['position'] ?? null, 100);
        $gradient = is_array($value) ? ($value['gradient'] ?? null) : null;
        $valid = is_array($gradient)
            ? (is_int($gradient['angle'] ?? null) || is_float($gradient['angle'] ?? null)) && is_array($gradient['stops'] ?? null) && array_is_list($gradient['stops']) && count($gradient['stops']) >= 2 && array_filter($gradient['stops'], static fn (mixed $s): bool => !$stop($s)) === []
            : is_array($value) && is_string($value['color'] ?? null) && isset($colors[$value['color']]) && $unit($value['opacity'] ?? null, 1);
        if ($valid) {
            return is_array($gradient)
                ? ['gradient' => ['angle' => $gradient['angle'], 'stops' => array_map(static fn (array $s): array => ['color' => $s['color'] ?? null, 'opacity' => $s['opacity'], 'position' => $s['position']], $gradient['stops'])]]
                : ['color' => $value['color'], 'opacity' => $value['opacity']];
        }
        $this->error($path, PresetManager::E_INVALID, 'A fill is a colour of the Brand at an opacity, or a gradient of two or more of its colours.');

        return null;
    }

    // Pre:  $valid says whether a set value is allowed
    // Post: returns null for null or '', $value when $valid accepts it, else null with E_INVALID at $path
    private function markOption(mixed $value, \Closure $valid, string $path, string $message): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($valid($value)) {
            return $value;
        }
        $this->error($path, PresetManager::E_INVALID, $message);

        return null;
    }

    // Pre:  $font is the posted font map; $path its place ('fonts.<i>'); $slug the font's
    // Post: returns {family, source, url, assetUid, fallback}: a family (E_REQUIRED), a link's URL (one only an admin
    //       may set or change: the stored Brand's link URL for $slug stays), an assetId resolved to its uid; the
    //       fallback the page measured is kept when it is one (FontFallback::normalize()), else null
    private function font(array $font, string $path, ?string $slug = null): array
    {
        $source = $font['source'] ?? 'google';
        if (!in_array($source, BrandModel::FONT_SOURCES, true)) {
            $this->error("{$path}.source", PresetManager::E_INVALID, 'The font source must be google, link or upload.');
            $source = 'google';
        }

        $family = trim($this->text($font['family'] ?? '', "{$path}.family"));
        if ($family === '') {
            $this->error("{$path}.family", PresetManager::E_REQUIRED, 'Give the font family name.');
        } elseif (preg_match(self::FAMILY, $family) !== 1) {
            $this->error("{$path}.family", PresetManager::E_INVALID, 'A font family name may hold letters, digits, spaces, dots, underscores and hyphens only.');
        }

        $url = trim($this->text($font['url'] ?? '', "{$path}.url"));
        if ($source === 'link' && $url === '') {
            $this->error("{$path}.url", PresetManager::E_REQUIRED, 'Give the stylesheet URL.');
        } elseif ($source === 'link' && preg_match(self::URL, $url) !== 1) {
            $this->error("{$path}.url", PresetManager::E_INVALID, 'The stylesheet URL must be an http(s) URL without spaces or quotes.');
        } elseif ($source === 'link' && !$this->mayLink && $url !== $this->storedLink($slug)) {
            $this->error("{$path}.url", PresetManager::E_INVALID, 'Only an admin can set or change a link font\'s stylesheet URL.');
        }

        $assetUid = $this->assetUid($font, $path);
        if ($source === 'upload' && $assetUid === null) {
            $this->warning("{$path}.assetUid", self::W_FONT_FILE_MISSING, 'No font file is chosen, so this font loads nothing.');
        }

        return ['family' => $family, 'source' => $source, 'url' => $url, 'assetUid' => $assetUid, 'fallback' => FontFallback::normalize($font['fallback'] ?? null)];
    }

    // Pre:  $font is a posted font map
    // Post: returns the asset uid: from a positive assetId when given (error when no asset has it, or when it is new to
    //       the stored Brand and its user may not view it, answered alike), else from assetUid (error when it is not a
    //       uid or is new and not viewable; a warning when no asset has it here), else null
    private function assetUid(array $font, string $path): ?string
    {
        $kept = array_filter(array_column($this->current['fonts'] ?? [], 'assetUid'));
        $id = $font['assetId'] ?? null;
        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $uid = (int) $id > 0 ? $this->assets->uidForId((int) $id) : null;
            // The Brand's data and CSS print the asset's file: an asset its user cannot view answers as a missing one,
            // so ids cannot be probed either.
            if ($uid !== null && !in_array($uid, $kept, true) && !$this->assets->viewable($uid)) {
                $uid = null;
            }
            if ($uid === null) {
                $this->error("{$path}.assetUid", PresetManager::E_INVALID, "No asset has the id {$id}.");
            }

            return $uid;
        }
        $uid = $font['assetUid'] ?? null;
        if ($uid === null || $uid === '') {
            return null;
        }
        if (!is_string($uid) || preg_match(self::UID, $uid) !== 1) {
            $this->error("{$path}.assetUid", PresetManager::E_INVALID, 'The font file must be an asset uid.');

            return null;
        }
        if ($this->assets->info($uid) === null) {
            $this->warning("{$path}.assetUid", self::W_FONT_FILE_MISSING, 'The chosen font file does not exist on this environment.');
        } elseif (!in_array($uid, $kept, true) && !$this->assets->viewable($uid)) {
            $this->error("{$path}.assetUid", PresetManager::E_INVALID, 'The font file must be an asset you can view.');

            return null;
        }

        return $uid;
    }

    // Pre:  none
    // Post: returns the stylesheet URL the stored Brand's link font $slug has, or null when it has none
    private function storedLink(?string $slug): ?string
    {
        foreach ($this->current['fonts'] ?? [] as $font) {
            if (($font['slug'] ?? null) === $slug && ($font['source'] ?? null) === 'link') {
                return (string) ($font['url'] ?? '');
            }
        }

        return null;
    }

    // Pre:  $values is the posted layout
    // Post: returns its section padding and content width as lengths(); a content width of 0 is invalid, since a cap
    //       of nothing hides the content
    private function layout(array $values): array
    {
        $layout = $this->lengths($values, ['sectionPy', 'sectionPx', 'sectionMax'], 'layout');
        if ($layout['sectionMax'] !== '' && preg_match(self::LENGTH, $layout['sectionMax']) === 1 && (float) $layout['sectionMax'] <= 0) {
            $this->error('layout.sectionMax', PresetManager::E_INVALID, 'Use a width above 0 (e.g. 1280px).');
        }

        return $layout;
    }

    // Pre:  $values is a posted map; $keys its required keys
    // Post: returns key => trimmed CSS length for each of $keys; errors for a missing or invalid one
    private function lengths(array $values, array $keys, string $section): array
    {
        $lengths = [];
        foreach ($keys as $key) {
            $path = "{$section}.{$key}";
            $value = trim($this->text($values[$key] ?? '', $path));
            if ($value === '') {
                $this->error($path, PresetManager::E_REQUIRED, 'Give a value.');
            } elseif (preg_match(self::LENGTH, $value) !== 1) {
                $this->error($path, PresetManager::E_INVALID, 'Use 0 or a number with px, rem, em or % (e.g. 16px).');
            }
            $lengths[(string) $key] = $value;
        }

        return $lengths;
    }

    // Pre:  none
    // Post: returns the normalized hex, or the raw text with an error when $value is not a 6-digit hex colour
    private function hex(mixed $value, string $path): string
    {
        $hex = BrandModel::hex($value);
        if ($hex === null) {
            $this->error($path, PresetManager::E_INVALID, 'Use a 6-digit hex colour, e.g. #4000ff.');

            return is_string($value) ? $value : '';
        }

        return $hex;
    }

    // Pre:  none
    // Post: returns $value as a bool; an error when it is neither a bool nor 0/1
    private function bool(mixed $value, string $path): bool
    {
        if (is_bool($value) || $value === 0 || $value === 1) {
            return (bool) $value;
        }
        $this->error($path, PresetManager::E_INVALID_TYPE, 'Use true or false.');

        return false;
    }

    // Pre:  none
    // Post: returns $value when it is a string of at most MAX_STRING characters (numbers become strings);
    //       an error otherwise
    private function text(mixed $value, string $path): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            $this->error($path, PresetManager::E_INVALID_TYPE, 'Use text.');

            return '';
        }
        if (mb_strlen($value) > self::MAX_STRING) {
            $this->error($path, PresetManager::E_INVALID, 'Use at most ' . self::MAX_STRING . ' characters.');
        }

        return $value;
    }

    // Pre:  none
    // Post: returns $value as an int when integral, else a float, when it is a number within [$min, $max];
    //       $min with an error otherwise
    private function number(mixed $value, int|float $min, int|float $max, string $path, string $message): int|float
    {
        if (!is_int($value) && !is_float($value)) {
            $this->error($path, PresetManager::E_INVALID, $message);

            return $min;
        }
        if ($value < $min || $value > $max) {
            $this->error($path, PresetManager::E_INVALID, $message);
        }

        return floor((float) $value) === (float) $value ? (int) $value : (float) $value;
    }

    // Pre:  none
    // Post: returns $value when it is an array, else []
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    // Pre:  none
    // Post: the error is recorded under 'brand.<path>'
    private function error(string $path, string $code, string $message): void
    {
        $this->errors[] = ValidationOutcome::error($path === 'brand' ? 'brand' : "brand.{$path}", $code, $message);
    }

    // Pre:  none
    // Post: the warning is recorded under 'brand.<path>'
    private function warning(string $path, string $code, string $message): void
    {
        $this->warnings[] = ValidationOutcome::error("brand.{$path}", $code, $message);
    }

    // Pre:  none
    // Post: returns the validate() result
    private function result(?array $model): array
    {
        return ['model' => $model, 'errors' => $this->errors, 'warnings' => $this->warnings];
    }
}
