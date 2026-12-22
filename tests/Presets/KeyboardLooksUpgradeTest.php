<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\KeyboardLooksUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/Support/imported-package.php';

// presets/keyboard-looks: a site's own presets, and the shipped ones it edited, take the keyboard looks the
// shipped presets have, only where they set nothing; the rings the library itself wrote are the values it replaces: the
// box-shadow ring before 1.10.0, and the Brand's ring 1.10.0 to 1.11.0 gave a control over media.

/**
 * @pre $ring is a side of Registry::MEDIA_RING or FOCUS_RING, as $rings names it.
 * @post Returns that ring as a node's style holds it under Focus.
 */
function fl_klu_ring(array $rings, string $side): array
{
    return array_map(static fn (string $value): array => ['focus' => $value], $rings[$side]);
}

/**
 * @pre the harness stores a preset with $uid.
 * @post Returns its nodes' stored styles.
 */
function fl_klu_styles(Harness $h, string $uid): array
{
    return array_map(static fn (array $node): array => $node['style'] ?? [], $h->manager()->byUid($uid)->settings['nodes'] ?? []);
}

/**
 * @pre $run is KeyboardLooksUpgrade::run()'s; $uid one of its presets.
 * @post Returns that preset's item.
 */
function fl_klu_item(array $run, string $uid): array
{
    return array_values(array_filter($run['items'], static fn (array $item): bool => $item['uid'] === $uid))[0];
}

it("replaces the library's old ring of a carousel's arrow with the media ring, keeps a ring the site drew, and adds the hover's twin", function () {
    $h = Harness::real();
    $own = $h->create('carousel', 'default', 'mine', ['nodes' => [
        'controls.prev' => ['style' => ['bgColor' => ['base' => 'white/75', 'hover' => 'white'], 'boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]],
        'controls.next' => ['style' => ['bgColor' => ['base' => 'white/75', 'hover' => 'white'], 'outlineStyle' => ['focus' => 'dashed'], 'outlineColor' => ['focus' => 'white']]],
    ]], 'Mine')->preset;
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $item = fl_klu_item($run, $own->uid);
    $styles = fl_klu_styles($h, $own->uid);

    expect($item['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and($styles['controls.prev'])->toMatchArray(['bgColor' => ['base' => 'white/75', 'hover' => 'white', 'focus' => 'white']] + fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and($styles['controls.next'])->toEqual(['bgColor' => ['base' => 'white/75', 'hover' => 'white', 'focus' => 'white'], 'outlineStyle' => ['focus' => 'dashed'], 'outlineColor' => ['focus' => 'white']])
        // A control the preset left with no look of its own takes the whole media ring.
        ->and($styles['controls.dotButton'])->toMatchArray(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and(array_values(array_filter($item['looks'], static fn (array $look): bool => $look[0] !== '+')))->toBe([
            ['~', 'controls.prev', '0px_0px_0px_5px_#1199ff'],
            ['=', 'controls.next'],
        ]);
});

it("replaces only the library's exact old ring, with the Brand's ring where the control sits on the page", function () {
    $h = Harness::real();
    $legacy = $h->create('testimonials', 'scroll', 'legacy', ['nodes' => ['marquee.pause' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_3px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Legacy')->preset;
    $wider = $h->create('testimonials', 'scroll', 'wider', ['nodes' => ['marquee.pause' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_4px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Wider')->preset;
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);

    expect(fl_klu_styles($h, $legacy->uid)['marquee.pause'])->toMatchArray(fl_klu_ring(Registry::FOCUS_RING, 'outside'))
        ->and(fl_klu_styles($h, $legacy->uid)['marquee.pause'])->not->toHaveKey('boxShadow')
        ->and(fl_klu_styles($h, $wider->uid)['marquee.pause'])->toMatchArray(['boxShadow' => ['focus' => '0px_0px_0px_4px_#1199ff'], 'outlineStyle' => ['focus' => 'none']])
        ->and(fl_klu_styles($h, $wider->uid)['marquee.pause'])->not->toHaveKey('outlineColor')
        ->and(fl_klu_item($run, $legacy->uid)['looks'][0])->toBe(['~', 'marquee.pause', '0px_0px_0px_3px_#1199ff'])
        ->and(array_filter(fl_klu_item($run, $wider->uid)['looks'], static fn (array $look): bool => $look[0] === '='))->toBe([['=', 'marquee.pause']]);
});

it("replaces the Brand's ring 1.10.0 to 1.11.0 wrote on a control over media, exactly as written, outside or inside", function () {
    $h = Harness::real();
    $carousel = $h->create('carousel', 'default', 'accent', ['nodes' => [
        'controls.prev' => ['style' => fl_klu_ring(Registry::FOCUS_RING, 'outside')],
        // One value off the library's ring, or a shadow beside it, is the site's own.
        'controls.next' => ['style' => ['outlineColor' => ['focus' => 'primary-500']] + fl_klu_ring(Registry::FOCUS_RING, 'outside')],
        'controls.dotButton' => ['style' => fl_klu_ring(Registry::FOCUS_RING, 'outside') + ['boxShadow' => ['focus' => '0px_0px_0px_2px_#000000']]],
    ]], 'Accent')->preset;
    // A popup made in 1.11.0 started as a new one does, its dialog a scroller, so its pause drew the ring inside.
    $made = RenderHarness::library()->get('section')->initialSettings('popup');
    $made['nodes']['bgVideo.pause']['style'] = array_replace(array_diff_key($made['nodes']['bgVideo.pause']['style'], ['boxShadow' => true]), fl_klu_ring(Registry::FOCUS_RING, 'inside'));
    $popup = $h->create('section', 'popup', 'accent-popup', $made, 'Accent popup')->preset;
    // On a control over the page the Brand's ring is the library's ring today: nothing to replace.
    $page = $h->create('testimonials', 'scroll', 'accent-page', ['nodes' => ['marquee.pause' => ['style' => fl_klu_ring(Registry::FOCUS_RING, 'outside')]]], 'Accent page')->preset;
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $styles = fl_klu_styles($h, $carousel->uid);
    $kept = static fn (string $uid): array => array_values(array_filter(fl_klu_item($run, $uid)['looks'], static fn (array $look): bool => $look[0] !== '+'));

    expect($styles['controls.prev'])->toMatchArray(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and($styles['controls.next'])->toMatchArray(['outlineColor' => ['focus' => 'primary-500']] + fl_klu_ring(Registry::FOCUS_RING, 'outside'))
        ->and($styles['controls.next'])->not->toHaveKey('boxShadow')
        ->and($styles['controls.dotButton'])->toMatchArray(fl_klu_ring(Registry::FOCUS_RING, 'outside') + ['boxShadow' => ['focus' => '0px_0px_0px_2px_#000000']])
        ->and($kept($carousel->uid))->toBe([
            ['~', 'controls.prev', 'solid medium out-medium ink-accent'],
            ['=', 'controls.next'],
            ['=', 'controls.dotButton'],
        ])
        ->and(fl_klu_styles($h, $popup->uid)['bgVideo.pause'])->toMatchArray(fl_klu_ring(Registry::MEDIA_RING, 'inside'))
        ->and($kept($popup->uid))->toBe([['~', 'bgVideo.pause', 'solid medium medium ink-accent']])
        ->and(fl_klu_styles($h, $page->uid)['marquee.pause'])->toMatchArray(fl_klu_ring(Registry::FOCUS_RING, 'outside'))
        ->and($kept($page->uid))->toBe([]);
});

it("gives a logo strip's pause the media ring in place of the Brand's ring 1.12.0 wrote or the library's old one: the logos pass under it", function () {
    $h = Harness::real();
    $accent = $h->create('brands', 'scroll', 'accent-strip', ['nodes' => ['marquee.pause' => ['style' => fl_klu_ring(Registry::FOCUS_RING, 'outside')]]], 'Accent strip')->preset;
    $legacy = $h->create('brands', 'scroll', 'legacy-strip', ['nodes' => ['marquee.pause' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_3px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Legacy strip')->preset;
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $kept = static fn (string $uid): array => array_values(array_filter(fl_klu_item($run, $uid)['looks'], static fn (array $look): bool => $look[0] !== '+'));

    expect(fl_klu_styles($h, $accent->uid)['marquee.pause'])->toMatchArray(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and($kept($accent->uid))->toBe([['~', 'marquee.pause', 'solid medium out-medium ink-accent']])
        ->and(fl_klu_styles($h, $legacy->uid)['marquee.pause'])->toMatchArray(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and($kept($legacy->uid))->toBe([['~', 'marquee.pause', '0px_0px_0px_3px_#1199ff']]);
});

it("gives a button or link style of the site's the media ring under Focus over an image, and none to one that keeps a ring of its own or draws one there", function () {
    $h = Harness::real();
    $brand = array_map(static fn (string $value): array => ['focus' => $value], Registry::FOCUS_RING['outside']);
    $accent = $h->create('button-style', 'default', 'mine', ['nodes' => ['button' => ['style' => $brand]]], 'Mine')->preset;
    $link = $h->create('link-style', 'default', 'mine-link', ['nodes' => ['link' => ['style' => $brand]]], 'Mine link')->preset;
    $own = $h->create('button-style', 'default', 'own', ['nodes' => ['button' => ['style' => ['outlineStyle' => ['focus' => 'dashed'], 'outlineColor' => ['focus' => 'white']]]]], 'Own')->preset;
    $there = $h->create('button-style', 'default', 'there', ['nodes' => ['button' => ['style' => $brand + ['boxShadow' => ['mediaFocus' => '0px_0px_0px_3px_#ffffff']]]]], 'There')->preset;
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $media = static fn (array $run, string $uid): array => array_values(array_filter(fl_klu_item($run, $uid)['looks'], static fn (array $look): bool => ($look[3] ?? null) === Registry::MEDIA_FOCUS));
    $taken = array_map(static fn (string $group, string $value): array => ['+', 'button', $group, Registry::MEDIA_FOCUS, $value], array_keys(Registry::MEDIA_RING['outside']), Registry::MEDIA_RING['outside']);
    $stored = fl_klu_styles($h, $accent->uid)['button'];
    $under = static fn (array $groups, string $state): array => array_map(static fn (string $group): ?string => $stored[$group][$state] ?? null, $groups);

    // The looks come in the registry's group order.
    expect($media($run, $accent->uid))->toEqualCanonicalizing($taken)
        ->and($under(array_keys(Registry::MEDIA_RING['outside']), Registry::MEDIA_FOCUS))->toBe(array_values(Registry::MEDIA_RING['outside']))
        ->and($under(array_keys(Registry::FOCUS_RING['outside']), 'focus'))->toBe(array_values(Registry::FOCUS_RING['outside']))
        ->and(array_map(static fn (array $look): array => [$look[2], $look[4]], $media($run, $link->uid)))->toEqualCanonicalizing(array_map(null, array_keys(Registry::MEDIA_RING['outside']), Registry::MEDIA_RING['outside']))
        ->and($media($run, $own->uid))->toBe([])
        ->and(array_values(array_filter(fl_klu_item($run, $own->uid)['looks'], static fn (array $look): bool => $look[0] === '=')))->toBe([['=', 'button']])
        ->and($media($run, $there->uid))->toBe([]);
});

it('takes a shipped preset the site edited, and leaves an unedited one to presets/install and an import to its own commands', function () {
    $h = Harness::real();
    $h->manager()->install(ShippedPresets::loadDirs([Harness::shippedComponentsDir() . '/carousel']));
    $edited = array_values(array_filter($h->manager()->all('carousel'), static fn (Preset $p): bool => $p->handle === 'standard'))[0];
    $untouched = array_values(array_filter($h->manager()->all('carousel'), static fn (Preset $p): bool => $p->handle === 'minimal'))[0];
    $nodes = $edited->settings['nodes'];
    foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
        unset($nodes['controls.prev']['style'][$group]);
    }
    $nodes['controls.prev']['style']['textColor'] = 'neutral-700';
    $h->manager()->save($edited->with(['settings' => ['nodes' => $nodes] + $edited->settings]), 'Edit in the editor');
    $import = $h->create('carousel', 'default', 'imported', ['nodes' => ['controls.prev' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Imported', Preset::SOURCE_IMPORT)->preset;
    $writes = count($h->config->writes);
    $run = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $item = fl_klu_item($run, $edited->uid);

    expect($item['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and(array_unique(array_column($item['looks'], 1)))->toBe(['controls.prev'])
        ->and(fl_klu_styles($h, $edited->uid)['controls.prev'])->toMatchArray(['textColor' => 'neutral-700'] + fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and($h->manager()->byUid($edited->uid)->isModified())->toBeTrue()
        ->and(fl_klu_item($run, $untouched->uid)['status'])->toBe(KeyboardLooksUpgrade::SHIPPED)
        ->and(fl_klu_item($run, $import->uid)['status'])->toBe(KeyboardLooksUpgrade::IMPORTED)
        ->and(fl_klu_styles($h, $import->uid))->toBe(['controls.prev' => ['boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]])
        ->and(count($h->config->writes))->toBe($writes + 1);
});

it('adds nothing and saves nothing when it runs again', function () {
    $h = Harness::real();
    $own = $h->create('carousel', 'default', 'mine', ['nodes' => ['controls.prev' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Mine')->preset;
    KeyboardLooksUpgrade::run($h->manager(), false, []);
    $first = $h->manager()->byUid($own->uid);
    $writes = count($h->config->writes);
    $again = KeyboardLooksUpgrade::run($h->manager(), false, []);

    expect(fl_klu_item($again, $own->uid)['status'])->toBe(KeyboardLooksUpgrade::COMPLETE)
        // The ring the run gave is the library's, not one the preset keeps as its own.
        ->and(fl_klu_item($again, $own->uid)['looks'])->toBe([])
        ->and(count($h->config->writes))->toBe($writes)
        ->and($h->manager()->byUid($own->uid)->settings)->toBe($first->settings);
});

it('leaves every preset of a component imported before its controls over a video declared the media ring for a rebuild, and never gives those controls the Brand\'s ring', function () {
    // The Home's home-intro and home-branding: their package draws no ring on its controls over the video.
    $h = fl_pkg_harness('1.11.0');
    $edited = fl_pkg_edit($h, fl_pkg_install($h, fl_pkg_preset('1.11.0', true)));
    $mine = $h->create('home-teaser', 'default', 'mine', fl_pkg_preset('1.11.0', true)['settings'], 'Mine')->preset;
    $shipped = fl_pkg_harness('1.11.0');
    fl_pkg_install($shipped, fl_pkg_preset('1.11.0', true));
    $writes = count($h->config->writes);
    $run = KeyboardLooksUpgrade::run($h->manager(), false, ['home-teaser']);
    $untouched = KeyboardLooksUpgrade::run($shipped->manager(), false, ['home-teaser']);
    $lines = KeyboardLooksUpgrade::lines($run['items']);

    expect(array_merge(...array_column($run['items'], 'looks')))->toBe([])
        ->and(count($h->config->writes))->toBe($writes)
        ->and($h->manager()->byUid($edited->uid)->settings)->toBe($edited->settings)
        ->and($h->manager()->byUid($mine->uid)->settings)->toBe($mine->settings)
        ->and(array_column($run['items'], 'status', 'uid'))->toEqual([$edited->uid => KeyboardLooksUpgrade::REBUILD, $mine->uid => KeyboardLooksUpgrade::REBUILD])
        // As installed, it is not presets/install's either until the package is rebuilt.
        ->and(array_column($untouched['items'], 'status'))->toBe([KeyboardLooksUpgrade::REBUILD])
        ->and($lines[0])->toContain('figma/plan home-teaser and figma/build home-teaser')
        ->and($lines[0])->toContain('then run figma/keyboard-looks and this command again')
        ->and($lines[array_key_last($lines)])->toContain(', 2 to rebuild first');
});

it('gives the edited preset of a rebuilt imported component the media ring on its controls over the video, on the side its package declares, never the Brand\'s', function () {
    $h = fl_pkg_harness('current');
    $edited = fl_pkg_edit($h, fl_pkg_install($h, fl_pkg_preset('1.11.0', true)));
    $run = KeyboardLooksUpgrade::run($h->manager(), false, ['home-teaser']);
    $styles = fl_klu_styles($h, $edited->uid);

    expect(fl_klu_item($run, $edited->uid)['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and(array_intersect_key($styles['video.video.play'], Registry::MEDIA_RING['outside']))->toEqual(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and(array_intersect_key($styles['video.video.pause'], Registry::MEDIA_RING['outside']))->toEqual(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        // Its play button fills a box that clips, which would cut a ring drawn outside it: the import declares it inside.
        ->and(array_intersect_key($styles['playButton'], Registry::MEDIA_RING['inside']))->toEqual(fl_klu_ring(Registry::MEDIA_RING, 'inside'));
});

it('replaces the Brand\'s ring an import drew inside its play button with the media ring inside it', function () {
    $h = fl_pkg_harness('current');
    $edited = fl_pkg_edit($h, fl_pkg_install($h, fl_pkg_preset('1.11.0')));
    $run = KeyboardLooksUpgrade::run($h->manager(), false, ['home-teaser']);
    $item = fl_klu_item($run, $edited->uid);

    expect($item['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and($item['looks'])->toContainEqual(['~', 'playButton', 'solid medium medium ink-accent'])
        ->and(array_intersect_key(fl_klu_styles($h, $edited->uid)['playButton'], Registry::MEDIA_RING['inside']))->toEqual(fl_klu_ring(Registry::MEDIA_RING, 'inside'));
});

it('leaves for a rebuild a package preset as installed whose picture slot\'s video pause holds no ring, which presets/install would store again as it is', function () {
    // The Home's home-code, home-figma, home-modular, home-reuse and home-templates.
    $h = fl_pkg_slot_harness();
    $stored = fl_pkg_install($h, fl_pkg_slot_preset(true));
    $writes = count($h->config->writes);
    $run = KeyboardLooksUpgrade::run($h->manager(), false, ['home-code']);
    $lines = KeyboardLooksUpgrade::lines($run['items']);

    expect(array_column($run['items'], 'status'))->toBe([KeyboardLooksUpgrade::REBUILD])
        ->and($h->manager()->byUid($stored->uid)->settings)->toBe($stored->settings)
        ->and(count($h->config->writes))->toBe($writes)
        ->and($lines[0])->toContain('figma/plan home-code and figma/build home-code')
        ->and($lines[array_key_last($lines)])->toContain(', 1 to rebuild first');
});

it('gives the ringless video pause of an edited package preset the media ring, and leaves one with its ring as installed to presets/install', function () {
    $h = fl_pkg_slot_harness();
    $edited = fl_pkg_edit($h, fl_pkg_install($h, fl_pkg_slot_preset(true)), 'title');
    $ringed = fl_pkg_slot_harness();
    fl_pkg_install($ringed, fl_pkg_slot_preset());
    $run = KeyboardLooksUpgrade::run($h->manager(), false, ['home-code']);
    $shipped = KeyboardLooksUpgrade::run($ringed->manager(), false, ['home-code']);

    expect(fl_klu_item($run, $edited->uid)['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and(array_intersect_key(fl_klu_styles($h, $edited->uid)[fl_pkg_slot_pause()], Registry::MEDIA_RING['outside']))->toEqual(fl_klu_ring(Registry::MEDIA_RING, 'outside'))
        ->and(array_column($shipped['items'], 'status'))->toBe([KeyboardLooksUpgrade::SHIPPED]);
});

it('finds a ring on every control over a video of the importer\'s goldens\' presets, and each such control once its ring is taken out', function () {
    $ringed = [];
    foreach (glob(dirname(__DIR__) . '/fixtures/figma/*/expected/package/*/component.php') ?: [] as $file) {
        $handle = basename(dirname($file));
        $registry = fl_fg_system(fl_fg_cases()[basename(dirname($file, 4))][2])['registry'];
        $definition = (new ComponentLibrary($registry, ComponentLibrary::discover(Harness::componentsDir([$handle => require $file]))))->get($handle);
        foreach (glob(dirname($file) . '/presets/*.json') ?: [] as $presetFile) {
            $preset = json_decode((string) file_get_contents($presetFile), true, 512, JSON_THROW_ON_ERROR);
            $media = array_column(array_filter($definition->nodes($preset['variant']), static fn (array $node): bool => isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? ''])), 'id');
            $ringed["{$handle}/" . basename($presetFile)] = [
                KeyboardLooksUpgrade::ringless($registry, $definition, $preset['variant'], $preset['settings']),
                KeyboardLooksUpgrade::ringless($registry, $definition, $preset['variant'], fl_pkg_unring($preset, $media)['settings']),
                $media,
            ];
        }
    }

    expect($ringed)->toHaveKey('home-teaser/default.json');
    foreach ($ringed as [$built, $unringed, $media]) {
        expect($built)->toBe([])
            ->and($unringed)->toBe(array_values($media));
    }
});

it('reads every package of the importer\'s goldens that declares the media ring as built before it did, once its declarations are taken out', function () {
    $declaring = [];
    $packages = glob(dirname(__DIR__) . '/fixtures/figma/*/expected/package/*/component.php') ?: [];
    foreach ($packages as $file) {
        $handle = basename(dirname($file));
        $system = fl_fg_cases()[basename(dirname($file, 4))][2];
        $manifest = require $file;
        $declares = false;
        $strip = static function (array $nodes) use (&$strip, &$declares): array {
            foreach ($nodes as $i => $node) {
                // A box's background loop has had its pause control only since that control declares its ring: no
                // package holds it undeclared.
                $declares = $declares || (isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? '']) && !str_ends_with($node['id'], '.background.pause'));
                unset($nodes[$i]['initial']['focusRing']);
                if (isset($node['children'])) {
                    $nodes[$i]['children'] = $strip($node['children']);
                }
            }

            return $nodes;
        };
        $stripped = $manifest;
        foreach ($manifest['variants'] as $variant => $spec) {
            $stripped['variants'][$variant]['nodes'] = $strip($spec['nodes']);
        }
        if (!$declares) {
            continue;
        }
        $undeclared = static function (array $manifest) use ($handle, $system): array {
            $definition = (new ComponentLibrary(fl_fg_system($system)['registry'], ComponentLibrary::discover(Harness::componentsDir([$handle => $manifest]))))->get($handle);

            return array_values(array_filter(array_keys($manifest['variants']), static fn (string $variant): bool => KeyboardLooksUpgrade::undeclared($definition, $variant)));
        };
        $declaring[$handle] = [$undeclared($manifest), $undeclared($stripped)];
    }

    // The importer rings a video slot's controls and a play control over one (Keyboard::facts()); every slot has its
    // pause in the loop state, so a play control never comes without one. A video the image fragment draws declares
    // its ring itself.
    expect($packages)->not->toBe([])
        ->and($declaring)->toHaveKey('home-teaser');
    foreach ($declaring as $handle => [$built, $older]) {
        expect($built)->toBe([])
            ->and($older)->not->toBe([]);
    }
});

it('writes nothing while admin changes are off, and its dry run lists the lines the run that writes them prints', function () {
    $h = Harness::real();
    $own = $h->create('brands', 'scroll', 'legacy', ['nodes' => ['marquee.pause' => ['style' => ['boxShadow' => ['focus' => '0px_0px_0px_3px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]]]], 'Legacy')->preset;
    $writes = count($h->config->writes);
    $config = $h->config->values;
    $dry = KeyboardLooksUpgrade::run($h->manager(), true, []);
    $h->canEdit = false;
    $refused = KeyboardLooksUpgrade::run($h->manager(), false, []);
    $h->canEdit = true;
    $real = KeyboardLooksUpgrade::run($h->manager(), false, []);

    expect($refused)->toBe(['readOnly' => true, 'items' => []])
        ->and($dry['readOnly'])->toBeFalse()
        ->and(KeyboardLooksUpgrade::lines($dry['items']))->toBe(KeyboardLooksUpgrade::lines($real['items']))
        ->and(fl_klu_item($dry, $own->uid)['status'])->toBe(KeyboardLooksUpgrade::ADDS)
        ->and(count($h->config->writes))->toBe($writes + 1)
        ->and($config)->not->toBe($h->config->values);
});

it('prints each preset with what it replaces, takes and keeps, then the totals', function () {
    $item = static fn (string $status, array $looks = []): array => ['uid' => 'u-' . $status, 'component' => 'carousel', 'handle' => $status, 'name' => ucfirst($status), 'status' => $status, 'looks' => $looks, 'errors' => []];
    $lines = KeyboardLooksUpgrade::lines([
        $item(KeyboardLooksUpgrade::ADDS, [['~', 'controls.prev', '0px_0px_0px_5px_#1199ff'], ['+', 'controls.prev', 'outlineColor', 'focus', 'black'], ['=', 'controls.next']]),
        $item(KeyboardLooksUpgrade::COMPLETE, [['=', 'controls.next']]),
        $item(KeyboardLooksUpgrade::SHIPPED),
        $item(KeyboardLooksUpgrade::IMPORTED),
        $item(KeyboardLooksUpgrade::REBUILD),
        ['errors' => ['Invalid value.']] + $item(KeyboardLooksUpgrade::ERROR, [['+', 'controls.prev', 'outlineColor', 'focus', 'black']]),
    ]);

    expect($lines)->toBe([
        '  carousel/adds  “Adds”  u-adds  takes 1 keyboard look(s):',
        "    ~ controls.prev  replaces the library's old ring 0px_0px_0px_5px_#1199ff",
        '    + controls.prev  outlineColor  focus  black',
        '    = controls.next  keeps its own focus ring',
        '  carousel/complete  “Complete”  u-complete  has every keyboard look',
        '    = controls.next  keeps its own focus ring',
        '  carousel/shipped  “Shipped”  u-shipped  left as it is: presets/install updates it',
        '  carousel/imported  “Imported”  u-imported  left as it is: an import, which figma/keyboard-looks or importing it again updates',
        '  carousel/rebuild  “Rebuild”  u-rebuild  left as it is: its package was built before the importer gave its controls over a video the media ring. Rebuild it from its workspace with figma/plan carousel and figma/build carousel, install what the build lists, then run figma/keyboard-looks and this command again',
        '  carousel/error  “Error”  u-error  not saved: Invalid value.',
        '    + controls.prev  outlineColor  focus  black',
        "  1 take looks (1 replacing the library's old ring), 1 have them, 1 left to presets/install, 1 import left as it is, 1 to rebuild first, 1 not saved",
    ]);
});
