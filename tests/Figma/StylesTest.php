<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\validate\FoundationsCheck;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;

require_once __DIR__ . '/support.php';

// Style presets from Figma's button and link sets (docs/figma/J8-STYLES.md), over the prepared Ilumnia copy's
// «Button» and «Text link» sets and its foundations, as pulled on 2026-10-20.

// Pre:  none
// Post: returns [the Ilumnia foundations section, a vocabulary whose registry and Brand variables hold them,
//       the registry's group names, the plugin's component library over that registry]: the context the Ilumnia
//       fixtures run in (fl_fg_ilumnia()), with the library built once
function fl_fgs_context(): array
{
    static $library = null;
    $ilumnia = fl_fg_ilumnia();
    $library ??= new ComponentLibrary($ilumnia['registry'], ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));

    return [$ilumnia['figma'], $ilumnia['vocabulary'], $ilumnia['registry']->order(), $library];
}

// Pre:  $set is 'button' or 'text-link'; $allowed the style root's groups, null for every registry group
// Post: returns StylePresetBuilder::build() over the fixture set, with the foundations, its root taking $allowed
function fl_fgs_build(string $set, ?array $allowed = null): array
{
    [$figma, $vocabulary, $groups] = fl_fgs_context();
    $snapshot = json_decode((string) file_get_contents(fl_fg_fixture("styles/{$set}.snapshot.json")), true);
    $component = $set === 'button' ? 'button-style' : 'link-style';

    return StylePresetBuilder::build($snapshot, $component, [StylePresetBuilder::COMPONENTS[$component] => $allowed ?? $groups], [], $vocabulary, $figma);
}

// Pre:  $definition is a style component's
// Post: returns the groups each node of its default variant takes (node id => groups), as figma/styles passes them
function fl_fgs_allowed(\celo4ever\fieldslibrary\manifest\ComponentDefinition $definition): array
{
    $out = [];
    foreach ($definition->nodeIds('default') as $id) {
        $out[$id] = $definition->allowedGroups('default', $id) ?? [];
    }

    return $out;
}

describe('style presets (J8)', function () {
    it('makes one preset per combination of style options, named after the non-default ones, with a stable uid and a map entry keyed by the set and its style', function () {
        $result = fl_fgs_build('button');
        $presets = array_column($result['presets'], null, 'handle');
        $styles = ['primary', 'dark', 'light', 'outline', 'outline-dark', 'outline-light'];

        expect(array_keys($presets))->toBe(array_merge(...array_map(static fn (string $s): array => ["button-{$s}", "button-{$s}-small"], $styles)))
            ->and($presets['button-outline-dark']['name'])->toBe('Button · Outline dark')
            ->and($presets['button-outline-dark-small']['name'])->toBe('Button · Outline dark · Small')
            ->and($presets['button-primary']['uid'])->toBe(StableUid::forFigmaImport('button-style', 'button-primary'))
            ->and(array_column($result['presets'], 'sortOrder'))->toBe(range(100, 111))
            ->and(array_unique(array_column($result['presets'], 'isDefault')))->toBe([false])
            ->and(array_slice(array_keys($result['map']), 0, 2))->toBe(['aBO6tKTGKPyZFnKAWRG9Vn/Button|Size=Default, Style=Primary', 'aBO6tKTGKPyZFnKAWRG9Vn/Button|Size=Small, Style=Primary'])
            ->and($result['map']['aBO6tKTGKPyZFnKAWRG9Vn/Button|Size=Small, Style=Primary'])->toBe(['component' => 'button-style', 'preset' => $presets['button-primary-small']['uid'], 'name' => 'Button · Primary · Small', 'status' => 'proposed', 'node' => '59:8413']);
    });

    it('refuses a second set of one name in one file, whose map keys and preset uids are the first one\'s (styles.set.duplicate), and builds its own set again', function () {
        [$figma, $vocabulary, $groups] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/button.snapshot.json')), true);
        $first = fl_fgs_build('button');
        $map = static fn (string $node): Mapping => new Mapping(['schema' => Mapping::SCHEMA, 'components' => array_map(static fn (array $entry): array => ['node' => $node] + $entry, $first['map'])]);
        $build = static fn (Mapping $mapping): array => StylePresetBuilder::build($snapshot, 'button-style', ['button' => $groups], [], $vocabulary, $figma, $mapping->forFile($snapshot['source']['fileKey']));
        $other = array_values(array_filter($build($map('99:1'))['issues'], static fn (array $i): bool => $i['code'] === 'styles.set.duplicate'));
        $before = new Mapping(['schema' => Mapping::SCHEMA, 'components' => array_map(static fn (array $entry): array => array_diff_key($entry, ['node' => true]), $first['map'])]);

        expect($snapshot['root']['id'])->toBe('59:8413')
            ->and(array_column($other, 'severity'))->toBe(['error'])
            ->and($other[0]['message'])->toBe('Another component set named “Button” in this Figma file (node 99:1) was imported already: its map.json entries and style presets would be this set\'s, so it would lose them. Rename one of the two sets in Figma.')
            ->and($other[0]['data'])->toBe(['set' => 'Button', 'node' => '99:1'])
            ->and(array_column($build($map('59:8413'))['issues'], 'code'))->not->toContain('styles.set.duplicate')
            ->and(array_column($build($before)['issues'], 'code'))->not->toContain('styles.set.duplicate');
    });

    it('refuses a second set of one name even when none of its styles is the first one\'s, whose keys it would drop (F12)', function () {
        [$figma, $vocabulary, $groups] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/button.snapshot.json')), true);
        // The other set's only style, one this set does not have: withStyles() would drop it from map.json.
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => [
            'aBO6tKTGKPyZFnKAWRG9Vn/Button|Style=Ghost' => ['component' => 'button-style', 'preset' => 'ghost-uid', 'name' => 'Button · Ghost', 'status' => 'proposed', 'node' => '99:1'],
            'otherFile/Button|Style=Primary' => ['component' => 'button-style', 'preset' => 'other-uid', 'name' => 'Button · Primary', 'status' => 'proposed', 'node' => '7:7'],
        ]]);
        $issues = StylePresetBuilder::build($snapshot, 'button-style', ['button' => $groups], [], $vocabulary, $figma, $mapping->forFile($snapshot['source']['fileKey']))['issues'];
        $duplicate = array_values(array_filter($issues, static fn (array $i): bool => $i['code'] === 'styles.set.duplicate'));

        expect(array_column($duplicate, 'severity'))->toBe(['error'])
            ->and($duplicate[0]['data'])->toBe(['set' => 'Button', 'node' => '99:1']);
    });

    it('takes a declared icon beside the label as the style\'s «Icon» element: its drawing at its size, its colour, the row\'s gap, and its Smart animate move on the button\'s hover (C15, P13)', function () {
        // Area's «Button linkout»: «Learn More» and a 7 × 20 arrow 2 px after it, an instance of «Icon / Arrow up
        // right» (CMS: icon), which turns to its Hover variant on the button's hover, Smart animate in 894 ms: the
        // same vector «↗», moved 1 px right and 6.99 px up (its y in Figma, 428.994 then 422).
        $area = fl_fg_system('area');
        $dir = fl_fg_fixture('styles/area-button-linkout');
        $snapshot = json_decode((string) file_get_contents("{$dir}/snapshot.json"), true);
        $library = new ComponentLibrary($area['registry'], ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));
        $read = static fn (string $path): ?string => is_file("{$dir}/{$path}") ? (string) file_get_contents("{$dir}/{$path}") : null;
        $allowed = fl_fgs_allowed($library->get('button-style'));
        $build = static fn (array $snapshot, ?\Closure $read): array => StylePresetBuilder::build($snapshot, 'button-style', $allowed, ['icon' => 'arrow-right'], $area['vocabulary'], $area['figma'], null, 'Area', $read);
        $result = $build($snapshot, $read);
        $preset = $result['presets'][0];
        $icon = $preset['settings']['options']['icon'];
        $codes = array_column($result['issues'], 'code');
        $dissolve = $snapshot;
        $dissolve['variants'][0]['tree']['interactions'][0]['actions'][0]['transition']['type'] = 'DISSOLVE';

        expect($preset['name'])->toBe('Area · Button linkout · Dark')
            ->and($icon)->toBe(\celo4ever\fieldslibrary\render\StyleIcons::custom($icon))
            ->and($icon)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg" width="7" height="20" viewBox="0 0 7 20"')
            ->and($icon)->toContain('fill="currentColor"')
            ->and($preset['settings']['options'])->not->toHaveKey('iconPosition')
            ->and($preset['settings']['nodes']['button']['style']['gap'])->toBe('space-2')
            // The icon keeps its own size in the button's row (the manifest's initial value since 2.19.0).
            ->and($preset['settings']['nodes']['icon']['style'])->toBe([
                'flexShrink' => 'shrink-0', 'imageWidth' => '7px', 'alignSelf' => 'stretch', 'textColor' => 'text-on-accent-1',
                // Each hover's keyboard twin, the button's Style focus (keyboard.twin).
                'translateX' => ['styleHover' => '1px', 'styleFocus' => '1px'], 'translateY' => ['styleHover' => '-6.99px', 'styleFocus' => '-6.99px'],
                'transition' => 'auto', 'transitionDuration' => '894ms', 'transitionEase' => 'out',
            ])
            ->and($codes)->not->toContain('styles.icon.hover')
            ->and($codes)->not->toContain('styles.layer.dropped')
            ->and($library->validate('button-style', 'default', $preset['settings'])->errors())->toBe([])
            // A change of look on hover other than a Smart animate move is not drawn, and said.
            ->and(array_column($build($dissolve, $read)['issues'], 'code'))->toContain('styles.icon.hover')
            ->and($build($dissolve, $read)['presets'][0]['settings']['nodes']['icon']['style'])->not->toHaveKey('translateY')
            // Without its drawing (a set pulled before icons), the style hides its icon and says so.
            ->and(array_column($build($snapshot, null)['issues'], 'code'))->toContain('styles.icon.missing')
            ->and($build($snapshot, null)['presets'][0]['settings']['nodes']['icon'])->toBe(['style' => ['visibility' => 'hidden']]);
    });

    it('recolours the «Icon» on the button\'s hover through its colour, with its move or without one (P13)', function () {
        // The linkout's hover icon painted in the Default button's fill colour: moved as Figma moves it, and then
        // left in place, a change of colour alone.
        $area = fl_fg_system('area');
        $dir = fl_fg_fixture('styles/area-button-linkout');
        $snapshot = json_decode((string) file_get_contents("{$dir}/snapshot.json"), true);
        $library = new ComponentLibrary($area['registry'], ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));
        $read = static fn (string $path): ?string => is_file("{$dir}/{$path}") ? (string) file_get_contents("{$dir}/{$path}") : null;
        $build = static fn (array $snapshot): array => StylePresetBuilder::build($snapshot, 'button-style', fl_fgs_allowed($library->get('button-style')), ['icon' => 'arrow-right'], $area['vocabulary'], $area['figma'], null, 'Area', $read);
        $snapshot['variants'][1]['tree']['children'][1]['children'][0]['fills'] = $snapshot['variants'][0]['tree']['fills'];
        $still = $snapshot;
        // The hover vector where the rest one sits in its instance.
        [$restArrow, $hoverArrow] = [$snapshot['variants'][0]['tree']['children'][1], $snapshot['variants'][1]['tree']['children'][1]];
        foreach (['x', 'y'] as $axis) {
            $still['variants'][1]['tree']['children'][1]['children'][0]['absoluteBoundingBox'][$axis] = $hoverArrow['absoluteBoundingBox'][$axis] + $restArrow['children'][0]['absoluteBoundingBox'][$axis] - $restArrow['absoluteBoundingBox'][$axis];
        }
        $still['variants'][0]['tree']['interactions'][0]['actions'][0]['transition']['type'] = 'DISSOLVE';
        $moved = $build($snapshot);
        $recoloured = $build($still);
        $fill = $moved['presets'][0]['settings']['nodes']['button']['style']['bgColor'];
        $fill = is_array($fill) ? $fill['base'] : $fill;

        expect($moved['presets'][0]['settings']['nodes']['icon']['style'])->toMatchArray(['textColor' => ['base' => 'text-on-accent-1', 'styleHover' => $fill, 'styleFocus' => $fill], 'translateY' => ['styleHover' => '-6.99px', 'styleFocus' => '-6.99px'], 'transition' => 'auto'])
            ->and($recoloured['presets'][0]['settings']['nodes']['icon']['style']['textColor'])->toBe(['base' => 'text-on-accent-1', 'styleHover' => $fill, 'styleFocus' => $fill])
            ->and($recoloured['presets'][0]['settings']['nodes']['icon']['style'])->not->toHaveKey('translateY')
            ->and(array_column([...$moved['issues'], ...$recoloured['issues']], 'code'))->not->toContain('styles.icon.hover')
            ->and(array_filter([...$moved['issues'], ...$recoloured['issues']], static fn (array $i): bool => $i['code'] === 'styles.group.dropped' && $i['data']['group'] === 'bgColor'))->toBe([])
            ->and($library->validate('button-style', 'default', $recoloured['presets'][0]['settings'])->errors())->toBe([]);
    });

    it('spreads a space-between button, reports what its «Label» paints that the style has no place for, and a column it cannot draw', function () {
        $area = fl_fg_system('area');
        $dir = fl_fg_fixture('styles/area-button-linkout');
        $snapshot = json_decode((string) file_get_contents("{$dir}/snapshot.json"), true);
        $library = new ComponentLibrary($area['registry'], ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));
        $read = static fn (string $path): ?string => is_file("{$dir}/{$path}") ? (string) file_get_contents("{$dir}/{$path}") : null;
        $build = static fn (array $snapshot): array => StylePresetBuilder::build($snapshot, 'button-style', fl_fgs_allowed($library->get('button-style')), ['icon' => 'arrow-right'], $area['vocabulary'], $area['figma'], null, 'Area', $read);
        $spread = $snapshot;
        foreach ([0, 1] as $v) {
            $spread['variants'][$v]['tree']['primaryAxisAlignItems'] = 'SPACE_BETWEEN';
            $spread['variants'][$v]['tree']['children'][0]['opacity'] = 0.5;
        }
        $column = $snapshot;
        foreach ([0, 1] as $v) {
            $column['variants'][$v]['tree']['layoutMode'] = 'VERTICAL';
        }
        $spreadResult = $build($spread);
        $codes = static fn (array $result, string $code): array => array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === $code));

        expect($spreadResult['presets'][0]['settings']['nodes']['button']['style']['contentAlign'] ?? null)->toBe('between')
            ->and(array_column(array_column($codes($spreadResult, 'styles.group.dropped'), 'data'), 'group', 'layer'))->toMatchArray(['Label' => 'opacity'])
            ->and($codes($spreadResult, 'styles.layout.unsupported'))->toBe([])
            ->and(array_column(array_column($codes($build($column), 'styles.layout.unsupported'), 'data'), 'group'))->toBe(['flexDirection']);
    });

    it('hides the «Icon» of a style whose set draws none (P13)', function () {
        [$figma, $vocabulary, , $library] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/button.snapshot.json')), true);
        $result = StylePresetBuilder::build($snapshot, 'button-style', fl_fgs_allowed($library->get('button-style')), [], $vocabulary, $figma);

        expect(array_unique(array_map(static fn (array $p): string => json_encode($p['settings']['nodes']['icon']), $result['presets'])))->toBe([json_encode(['style' => ['visibility' => 'hidden']])])
            ->and($library->validate('button-style', 'default', $result['presets'][0]['settings'])->errors())->toBe([]);
    });

    it('names another design system\'s presets after it, so they never take another system\'s uids', function () {
        [$figma, $vocabulary, $groups] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/button.snapshot.json')), true);
        $area = StylePresetBuilder::build($snapshot, 'button-style', $groups, [], $vocabulary, $figma, null, 'Area');
        $presets = array_column($area['presets'], null, 'handle');

        expect(array_keys($presets)[0])->toBe('area-button-primary')
            ->and($presets['area-button-primary']['name'])->toBe('Area · Button · Primary')
            ->and($presets['area-button-primary']['uid'])->toBe(StableUid::forFigmaImport('button-style', 'area-button-primary'))
            ->and(array_intersect(array_column($area['presets'], 'uid'), array_column(fl_fgs_build('button')['presets'], 'uid')))->toBe([]);
    });

    it('keeps each file\'s styles apart in map.json: looked up file first, a key without a file for every file, and a set of another file never replaced', function () {
        $entry = static fn (string $uid): array => ['component' => 'button-style', 'preset' => $uid, 'name' => 'Button', 'status' => 'proposed'];
        $document = ['schema' => Mapping::SCHEMA, 'components' => [
            'ILU/Button|Style=Primary' => $entry('ilu-primary'),
            'Text link|Style=Nav' => $entry('legacy-nav'),
        ]];
        $instance = ['componentId' => '1:2', 'component' => 'Style=Primary', 'set' => 'Button'];
        $nav = ['componentId' => '1:3', 'component' => 'Style=Nav, State=Default', 'set' => 'Text link'];
        $area = (new Mapping($document))->forFile('AREA');
        $ilumnia = (new Mapping($document))->forFile('ILU');

        expect($ilumnia->component($instance)['preset'])->toBe('ilu-primary')
            ->and($area->component($instance))->toBeNull()
            ->and($area->mapsSet($instance))->toBeFalse()
            ->and($area->component($nav)['preset'])->toBe('legacy-nav')
            ->and(Mapping::scoped('AREA', 'Button|Style=Primary'))->toBe('AREA/Button|Style=Primary')
            ->and(Mapping::scoped(null, 'Button|Style=Primary'))->toBe('Button|Style=Primary');

        [$written, $dropped] = Mapping::withStyles($document, 'Button', ['AREA/Button|Style=Primary' => $entry('area-primary')], 'AREA');
        expect(array_keys($written['components']))->toBe(['ILU/Button|Style=Primary', 'Text link|Style=Nav', 'AREA/Button|Style=Primary'])
            ->and($dropped)->toBe([])
            ->and(Mapping::claimedElsewhere($document, ['AREA/Button|Style=Primary' => $entry('ilu-primary')], 'AREA'))->toBe(['ILU/Button|Style=Primary'])
            ->and(Mapping::claimedElsewhere($document, ['AREA/Button|Style=Primary' => $entry('area-primary')], 'AREA'))->toBe([]);

        [$again] = Mapping::withStyles($document, 'Text link', ['ILU/Text link|Style=Nav' => $entry('legacy-nav')], 'ILU');
        expect(array_keys($again['components']))->toBe(['ILU/Button|Style=Primary', 'ILU/Text link|Style=Nav'])
            ->and(Mapping::claimedElsewhere($document, ['ILU/Text link|Style=Nav' => $entry('legacy-nav')], 'ILU'))->toBe([]);
    });

    it('gives a Size option its own padding and minimum width, the stroke given back as for its Default', function () {
        $presets = array_column(fl_fgs_build('button')['presets'], null, 'handle');
        $style = static fn (string $handle): array => array_intersect_key($presets[$handle]['settings']['nodes']['button']['style'], array_flip(['paddingY', 'paddingX', 'minWidth', 'borderWidth']));

        // A filled button's padding is its variables' Brand tokens; an outline's, less its stroke, a length.
        expect($style('button-primary-small'))->toBe(['paddingY' => 'space-12', 'paddingX' => 'space-24'])
            ->and($style('button-outline-light-small'))->toBe(['borderWidth' => '3px', 'paddingY' => '9px', 'paddingX' => '21px'])
            ->and($presets['button-light']['settings']['nodes']['button']['style']['bgColor'])->toBe('black-white');
    });

    it('gives the button node the root\'s box and the label\'s text, its text style drawing the size of each type mode, an outline Figma\'s size, and the library\'s focus ring and press', function () {
        $presets = array_column(fl_fgs_build('button')['presets'], null, 'handle');

        expect($presets['button-primary']['settings']['nodes'])->toBe(['button' => ['style' => [
            'minWidth' => '137px',
            'bgColor' => 'brand-dark-yves-klein-blue',
            'paddingY' => 'space-16',
            'paddingX' => 'space-24',
            'containerDisplay' => 'inline',
            'alignItems' => 'center',
            'contentAlign' => 'center',
            'textStyle' => 'button',
            'textColor' => 'black-white',
            // An auto-width label never wraps in Figma.
            'textWrap' => 'nowrap',
            // A design draws no keyboard-focus look: the library's ring, outside, the media ring over a picture, and its
            // press (DESIGN-CONTRACT).
            'outlineStyle' => ['focus' => 'solid', 'mediaFocus' => 'solid'], 'outlineWidth' => ['focus' => 'medium', 'mediaFocus' => 'medium'],
            'outlineInset' => ['focus' => 'out-medium', 'mediaFocus' => 'out-medium'], 'outlineColor' => ['focus' => 'ink-accent', 'mediaFocus' => 'black'],
            'boxShadow' => ['mediaFocus' => '0px_0px_0px_2px_#ffffff'],
            'scale' => ['pressed' => '97'],
        ]]])
            ->and(isset($presets['button-outline']['settings']['nodes']['button']['style']['bgColor']))->toBeFalse()
            ->and(array_intersect_key($presets['button-outline']['settings']['nodes']['button']['style'], array_flip(['borderWidth', 'borderColor', 'paddingY', 'paddingX'])))
            ->toBe(['borderWidth' => '3px', 'borderColor' => 'brand-dark-yves-klein-blue', 'paddingY' => '13px', 'paddingX' => '21px'])
            ->and(BrandModel::entry(TextTokens::sectionModel(fl_fg_ilumnia()['figma']), 'textStyles', 'button')['sizes'])->toBe(['base' => 16, 'md' => 18, 'lg' => 18]);
    });

    it('keeps each link style\'s text style, Desktop applying from md when the set has no Tablet', function () {
        $presets = array_column(fl_fgs_build('text-link')['presets'], null, 'handle');
        $style = static fn (string $handle): array => $presets[$handle]['settings']['nodes']['link']['style'];

        expect(array_keys($presets))->toBe(['text-link-default', 'text-link-light', 'text-link-large', 'text-link-nav', 'text-link-nav-light', 'text-link-plain-light', 'text-link-footer'])
            // A link takes the library's focus ring and the media ring over a picture, and no press.
            ->and($style('text-link-nav'))->toBe(['textStyle' => 'normal-text-medium', 'textColor' => 'black-black-1', 'textWrap' => 'nowrap', 'outlineStyle' => ['focus' => 'solid', 'mediaFocus' => 'solid'], 'outlineWidth' => ['focus' => 'medium', 'mediaFocus' => 'medium'], 'outlineInset' => ['focus' => 'out-medium', 'mediaFocus' => 'out-medium'], 'outlineColor' => ['focus' => 'ink-accent', 'mediaFocus' => 'black'], 'boxShadow' => ['mediaFocus' => '0px_0px_0px_2px_#ffffff']])
            // Each style draws its own size per mode: Heading 5's 20 px at base, Heading 4's 28 px at md and 32 px at lg.
            ->and($style('text-link-footer')['textStyle'])->toBe(['base' => 'heading-5', 'md' => 'heading-4'])
            ->and($style('text-link-footer'))->not->toHaveKey('textSize')
            ->and(BrandModel::entry(TextTokens::sectionModel(fl_fg_ilumnia()['figma']), 'textStyles', 'heading-4')['sizes'])->toBe(['base' => 24, 'md' => 28, 'lg' => 32]);
    });

    it('draws a link\'s underline as a bottom border on an inline block, with the gap as a bottom padding', function () {
        $presets = array_column(fl_fgs_build('text-link')['presets'], null, 'handle');
        $style = static fn (string $handle): array => $presets[$handle]['settings']['nodes']['link']['style'];

        expect($style('text-link-default')['containerDisplay'])->toBe('inline-block')
            ->and($style('text-link-default')['borderWidthBottom'])->toBe('3px')
            ->and($style('text-link-large')['borderWidthBottom'])->toBe('medium')
            ->and($style('text-link-default')['borderColor'])->toBe('black-black')
            ->and(isset($style('text-link-default')['paddingBottom']))->toBeFalse()
            ->and($style('text-link-large')['paddingBottom'])->toBe('2')
            ->and(isset($style('text-link-nav')['borderColor']))->toBeFalse();
    });

    it('reports what a link\'s «Underline» paints beyond its colour, which its bottom border cannot draw', function () {
        [$figma, $vocabulary, $groups] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/text-link.snapshot.json')), true);
        $snapshot['variants'][0]['tree']['children'][1]['opacity'] = 0.5;
        $result = StylePresetBuilder::build($snapshot, 'link-style', [StylePresetBuilder::COMPONENTS['link-style'] => $groups], [], $vocabulary, $figma);
        $dropped = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'styles.group.dropped' && ($i['data']['layer'] ?? null) === 'Underline'));

        expect(array_column(array_column($dropped, 'data'), 'group'))->toBe(['opacity'])
            ->and($dropped[0]['data']['preset'])->toBe('text-link-default');
    });

    it('builds presets that validate against the style components, which take every group they set (S5)', function () {
        $library = fl_fgs_context()[3];
        foreach (['button' => ['button-style', 'button'], 'text-link' => ['link-style', 'link']] as $set => [$component, $node]) {
            $result = fl_fgs_build($set, $library->get($component)->allowedGroups('default', $node));
            foreach ($result['presets'] as $preset) {
                expect($library->validate($component, 'default', $preset['settings'])->errors())->toBe([], $preset['handle']);
            }
            expect(array_column(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'styles.group.dropped'), 'message'))->toBe([], $set);
        }
    });

    it('leaves out and reports the groups the style node does not take, the library\'s keyboard looks left out without a report', function () {
        $result = fl_fgs_build('button', ['bgColor', 'textColor']);
        $dropped = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'styles.group.dropped' && $i['data']['preset'] === 'button-primary'));

        expect($result['presets'][0]['settings']['nodes']['button']['style'])->toBe(['bgColor' => 'brand-dark-yves-klein-blue', 'textColor' => 'black-white'])
            ->and(array_column(array_column($dropped, 'data'), 'group'))->toBe(['minWidth', 'paddingY', 'paddingX', 'containerDisplay', 'alignItems', 'contentAlign', 'textStyle', 'textWrap'])
            ->and(array_unique(array_column($dropped, 'severity')))->toBe(['info']);
    });

    it('keys an instance by its set and style options only, so every state and version of a style finds its preset', function () {
        expect(Mapping::styleKey('Button', ['Style' => 'Primary', 'Size' => 'Small']))->toBe('Button|Size=Small, Style=Primary')
            ->and(Mapping::styleKeyOf(['componentId' => '1:1', 'component' => 'Breakpoint=Mobile, State=Default, Style=Footer', 'set' => 'Text link']))->toBe('Text link|Style=Footer');
    });
});

// Pre:  $children are the REST layers of a variant; $root extra REST properties of its component
// Post: returns a vertical auto layout «Text link» variant of the test file 'k', 120 px wide, declared as the
//       contract asks (fl_fg_declare())
function fl_fgs_link_variant(string $id, string $name, array $children, array $root = []): array
{
    return SnapshotBuilder::trim(fl_fg_declare($root + ['id' => $id, 'name' => $name, 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'itemSpacing' => 8, 'layoutSizingHorizontal' => 'HUG', 'layoutSizingVertical' => 'HUG', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 120, 'height' => 40], 'children' => $children]));
}

// Pre:  $variants is a list of [properties, REST tree] of one «Text link» set of the test file 'k' (Style, and
//       optionally Breakpoint)
// Post: returns its figma-snapshot@1, of $fileKey
function fl_fgs_link_snapshot(array $variants, string $fileKey = 'k'): array
{
    $properties = [];
    $out = [];
    foreach ($variants as [$props, $tree]) {
        foreach ($props as $property => $option) {
            $properties[$property][] = $option;
        }
        $out[] = ['nodeId' => $tree['id'], 'name' => $tree['name'], 'properties' => $props, 'image' => 'images/x.png', 'tree' => $tree];
    }

    return [
        'schema' => SnapshotBuilder::SCHEMA,
        'source' => ['fileKey' => $fileKey, 'fileName' => 'Test', 'nodeId' => '7:0', 'version' => '1', 'lastModified' => ''],
        'root' => ['id' => '7:0', 'name' => 'Text link', 'type' => 'COMPONENT_SET', 'properties' => array_map(static fn (array $options): array => array_values(array_unique($options)), $properties)],
        'variants' => $out,
        'styles' => fl_fg_style_map(),
        'components' => [],
        'componentSets' => [],
    ];
}

// Pre:  $snapshot is a «Text link» set of the test file 'k'
// Post: returns StylePresetBuilder::build() over it for link-style, with the test file's foundations and the
//       library's link-style groups, and the library that validates its presets
function fl_fgs_link_build(array $snapshot): array
{
    static $library = null;
    $library ??= new ComponentLibrary(fl_fg_figma_registry(), ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));

    return [StylePresetBuilder::build($snapshot, 'link-style', fl_fgs_allowed($library->get('link-style')), [], fl_fg_figma_vocabulary(), fl_fg_foundations()), $library];
}

describe('the declared anatomy of a link (A4, DESIGN-CONTRACT F2)', function () {
    $ink = ['r' => 5 / 255, 'g' => 27 / 255, 'b' => 29 / 255, 'a' => 1];
    $grey = ['r' => 230 / 255, 'g' => 230 / 255, 'b' => 230 / 255, 'a' => 1];
    $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
    // Pre:  none
    // Post: returns the REST text «Label», black, in the test file's 16 px style
    $label = static fn (string $id, array $extra = []): array => ['id' => $id, 'name' => 'Label', 'type' => 'TEXT', 'characters' => 'Learn more', 'layoutSizingHorizontal' => 'HUG', 'layoutSizingVertical' => 'HUG',
        'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 120, 'height' => 22], 'style' => ['fontFamily' => 'Manrope', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'] + $extra,
        'fills' => [['type' => 'SOLID', 'color' => $black]]];
    // Pre:  none
    // Post: returns a REST rectangle (or $type) named $name, $height px high, filling the width, painted $color
    $bar = static fn (string $id, string $name, float $height, array $color, string $type = 'RECTANGLE'): array => ['id' => $id, 'name' => $name, 'type' => $type, 'layoutAlign' => 'STRETCH', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED',
        'absoluteBoundingBox' => ['x' => 0, 'y' => 30, 'width' => 120, 'height' => $height], 'fills' => [['type' => 'SOLID', 'color' => $color]]];
    $style = static fn (array $result): array => $result['presets'][0]['settings']['nodes']['link']['style'];
    $issues = static fn (array $result, string $code): array => array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === $code));

    it('draws a «Label» hidden in Figma at size 0 with no gap, the link keeping its name for screen readers (an icon-only style)', function () use ($label, $style, $issues) {
        // GitHub's mark: the label hidden by its BOOLEAN, kept as the link's name.
        $hidden = fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:1', 'Style=Default', [$label('7:11') + ['visible' => false, 'componentPropertyReferences' => ['visible' => 'Show label#1:0']]])]]);
        $hidden['root']['definitions'] = ['Show label#1:0' => ['type' => 'BOOLEAN', 'default' => false]];
        [$result, $library] = fl_fgs_link_build($hidden);
        [$shown] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:1', 'Style=Default', [$label('7:11')])]]));
        $note = $issues($result, 'styles.label.hidden');

        expect($style($result))->toMatchArray(['textSize' => '0px', 'gap' => '0'])
            ->and(count($note))->toBe(1)
            ->and($note[0])->toMatchArray(['severity' => 'info', 'node' => 'label'])
            ->and($style($shown))->not->toHaveKey('gap')
            ->and($style($shown)['textSize'] ?? null)->not->toBe('0px')
            ->and($issues($shown, 'styles.label.hidden'))->toBe([])
            ->and($library->validate('link-style', 'default', $result['presets'][0]['settings'])->errors())->toBe([]);
    });

    it('finds the underline by its name, a decoy shape before it reported and not drawn', function () use ($label, $bar, $ink, $grey, $style, $issues) {
        // A dot out of the flow, between the label and the underline in layer order: the first shape under the label.
        $decoy = ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'RIGHT', 'vertical' => 'TOP'], 'layoutSizingHorizontal' => 'FIXED', 'absoluteBoundingBox' => ['x' => 110, 'y' => 0, 'width' => 5, 'height' => 5]] + $bar('7:12', 'Decoy', 5, $grey);
        [$result, $library] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:1', 'Style=Default', [$label('7:11'), $decoy, $bar('7:13', 'Underline', 2, $ink)])]]));
        $contract = $issues($result, 'contract.button');

        expect($style($result))->toMatchArray(['containerDisplay' => 'inline-block', 'borderWidthBottom' => 'medium', 'borderColor' => 'black-ink', 'paddingBottom' => '2'])
            ->and(count($contract))->toBe(1)
            ->and($contract[0])->toMatchArray(['severity' => 'error', 'node' => 'decoy'])
            ->and($contract[0]['message'])->toStartWith('Text link · Default: C5 · F2: “Decoy” is a shape in a link')
            ->and($contract[0]['data'])->toMatchArray(['rule' => 'C5', 'step' => 'F2', 'figmaId' => '7:12'])
            ->and($library->validate('link-style', 'default', $result['presets'][0]['settings'])->errors())->toBe([]);
    });

    it('reports a link line that is not the declared «Underline», and draws none', function () use ($label, $bar, $ink, $style, $issues) {
        [$result] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:2', 'Style=Default', [$label('7:21'), $bar('7:22', 'Line', 3, $ink)])]]));

        expect($style($result))->not->toHaveKey('borderWidthBottom')->not->toHaveKey('paddingBottom')->not->toHaveKey('containerDisplay')
            ->and(array_column($issues($result, 'contract.button'), 'node'))->toBe(['line'])
            ->and(array_column($issues($result, 'contract.button'), 'severity'))->toBe(['error']);
    });

    it('reports an «Underline» out of its anatomy, and a label underlined as a text decoration', function () use ($label, $bar, $ink, $style, $issues) {
        [$oval] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:3', 'Style=Default', [$label('7:31'), $bar('7:32', 'Underline', 3, $ink, 'ELLIPSE')])]]));
        [$padded] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:4', 'Style=Default', [$label('7:41'), $bar('7:42', 'Underline', 3, $ink)], ['paddingBottom' => 4])]]));
        [$decorated] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:5', 'Style=Default', [$label('7:51', ['textDecoration' => 'UNDERLINE'])])]]));
        // A Nav link whose line appears on hover: hidden in its Default state, shown in its Hover one.
        [$hover] = fl_fgs_link_build(fl_fgs_link_snapshot([
            [['Style' => 'Nav', 'State' => 'Default'], fl_fgs_link_variant('7:9', 'Style=Nav, State=Default', [$label('7:91'), $bar('7:92', 'Underline', 2, $ink) + ['visible' => false]])],
            [['Style' => 'Nav', 'State' => 'Hover'], fl_fgs_link_variant('7:10', 'Style=Nav, State=Hover', [$label('7:101'), $bar('7:102', 'Underline', 2, $ink)])],
        ]));

        expect($style($oval))->not->toHaveKey('borderWidthBottom')
            ->and($issues($oval, 'contract.button')[0]['message'])->toContain('the «Underline» is not a rectangle')
            ->and($style($padded))->not->toHaveKey('borderWidthBottom')
            ->and($issues($padded, 'contract.button')[0]['message'])->toContain('has a root with padding at base')
            ->and($issues($decorated, 'contract.button')[0])->toMatchArray(['node' => 'label', 'severity' => 'error'])
            ->and($issues($decorated, 'contract.button')[0]['message'])->toContain('underlined as a text decoration')
            ->and($style($hover))->not->toHaveKey('borderWidthBottom')
            ->and($issues($hover, 'contract.button')[0]['message'])->toContain('shows only on hover');
    });

    it('takes the offset from the gap\'s spacing variable and the thickness exactly per breakpoint, none where the line is hidden', function () use ($label, $bar, $ink, $style, $issues) {
        $hidden = $bar('7:63', 'Underline', 3, $ink) + ['visible' => false];
        [$result, $library] = fl_fgs_link_build(fl_fgs_link_snapshot([
            [['Style' => 'Default', 'Breakpoint' => 'Mobile'], fl_fgs_link_variant('7:6', 'Style=Default, Breakpoint=Mobile', [$label('7:61'), $bar('7:62', 'Underline', 2, $ink)])],
            [['Style' => 'Default', 'Breakpoint' => 'Desktop'], fl_fgs_link_variant('7:7', 'Style=Default, Breakpoint=Desktop', [$label('7:71'), $hidden], ['itemSpacing' => 12])],
        ]));
        [$unbound] = fl_fgs_link_build(fl_fgs_link_snapshot([[['Style' => 'Default'], fl_fgs_link_variant('7:8', 'Style=Default', [$label('7:81'), $bar('7:82', 'Underline', 3, $ink)], ['itemSpacing' => 6])]]));

        // The set has no Tablet, so its Desktop applies from md.
        expect($style($result))->toMatchArray(['borderWidthBottom' => ['base' => 'medium', 'md' => 'none'], 'paddingBottom' => ['base' => '2', 'md' => '0']])
            ->and($library->validate('link-style', 'default', $result['presets'][0]['settings'])->errors())->toBe([])
            ->and($style($unbound))->toMatchArray(['borderWidthBottom' => '3px', 'borderColor' => 'black-ink'])->not->toHaveKey('paddingBottom')
            ->and($issues($unbound, 'contract.token')[0]['message'])->toContain('C4 · S2: the gap of 6 px is bound to no spacing variable');
    });
});

describe('the foundations of the set\'s file (A4, Pipeline::styles)', function () {
    it('reads a set only through the foundations of its own file, as a component\'s plan does', function () {
        [$figma, $vocabulary, $groups] = fl_fgs_context();
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/text-link.snapshot.json')), true);
        $pipeline = new Pipeline($vocabulary, null, $figma);
        $other = $snapshot;
        $other['source']['fileKey'] = 'another';

        $allowed = ['link' => $groups];

        expect($pipeline->styles($snapshot, 'link-style', $allowed, []))->toBe(StylePresetBuilder::build($snapshot, 'link-style', $allowed, [], $vocabulary, $figma))
            ->and($pipeline->styles($other, 'link-style', $allowed, [])['presets'])->toBe([])
            ->and(array_column($pipeline->styles($other, 'link-style', $allowed, [])['issues'], 'code'))->toBe([FoundationsCheck::CODE])
            ->and(array_column((new Pipeline($vocabulary))->styles($snapshot, 'link-style', $allowed, [])['issues'], 'severity'))->toBe(['error']);
    });
});

describe('the specimens figma-verify measures a style set by (VerifyMeta::styles)', function () {
    it('names, for every preset, the variant of its style options in their default state', function () {
        $result = fl_fgs_build('button');
        $variants = array_column($result['specimens'], 'variant', 'preset');

        expect(array_keys($variants))->toBe(array_column($result['presets'], 'handle'))
            ->and($variants['button-primary'])->toBe('56:8345')
            ->and($variants['button-primary-small'])->toBe('2156:3443');
    });

    it('gives each specimen its Figma variant\'s box and width sizing, its «Label» text, size and colour, and its background', function () {
        $snapshot = json_decode((string) file_get_contents(fl_fg_fixture('styles/button.snapshot.json')), true);
        $meta = \celo4ever\fieldslibrary\figma\verify\VerifyMeta::styles($snapshot, fl_fgs_build('button'));
        $primary = array_column($meta['specimens'], null, 'preset')['button-primary'];

        expect($meta['kind'])->toBe('styles')
            ->and($meta['specimens'])->toHaveCount(12)
            ->and($primary)->toBe([
                'preset' => 'button-primary',
                'name' => 'Button · Primary',
                'variant' => '56:8345',
                'image' => 'images/56-8345.png',
                'figma' => ['width' => 137.0, 'height' => 54.0],
                'sizing' => 'HUG',
                'label' => ['text' => 'Contact', 'fontSize' => 18.0, 'color' => '#ffffff'],
                'background' => '#0a0577',
            ]);
    });
});

it('names the Figma file each style preset of map.json came from, for the files the site knows', function () {
    $entry = static fn (string $component, string $preset): array => ['component' => $component, 'preset' => $preset, 'name' => $preset, 'status' => 'proposed'];
    $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => [
        'aBO6tKTGKPyZFnKAWRG9Vn/Button|Style=Primary' => $entry('button-style', 'u-1'),
        '8VW2gunA28l3ZGMtMl1Y9X/Text link|Style=Nav' => $entry('link-style', 'u-2'),
        'Button / Ghost|Style=Default' => $entry('button-style', 'u-3'),
        'KrkP1G5sLn8BNfmwEgMTyo/Button|Style=Dark' => $entry('button-style', 'u-4'),
        '8VW2gunA28l3ZGMtMl1Y9X/Broken|Style=X' => ['component' => 'button-style', 'name' => 'no preset'],
        '8VW2gunA28l3ZGMtMl1Y9X/Text link|Style=Shared' => $entry('link-style', 'u-1'),
    ]]);

    expect($mapping->presetFiles(['aBO6tKTGKPyZFnKAWRG9Vn', '8VW2gunA28l3ZGMtMl1Y9X']))->toBe(['u-1' => 'aBO6tKTGKPyZFnKAWRG9Vn', 'u-2' => '8VW2gunA28l3ZGMtMl1Y9X'])
        ->and((new Mapping())->presetFiles(['aBO6tKTGKPyZFnKAWRG9Vn']))->toBe([])
        ->and((new Mapping(['schema' => Mapping::SCHEMA, 'components' => 'broken']))->presetFiles(['aBO6tKTGKPyZFnKAWRG9Vn']))->toBe([]);
});
