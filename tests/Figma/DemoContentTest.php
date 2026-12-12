<?php

use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\build\DemoContent;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;

require_once __DIR__ . '/support.php';

// figma/demo's content (DemoContent): an imported package's Figma content as the page's Matrix values, over the
// prepared Ilumnia copy's built packages.

// Pre:  $fixture is an Ilumnia fixture with a built package
// Post: returns the package's component definition
function fl_fgd_definition(string $fixture): \celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    $dir = fl_fg_fixture("{$fixture}/expected/package");

    return (new ComponentLibrary(fl_fg_system(fl_fg_fixture_case($fixture)[2])['registry'], ComponentLibrary::discover($dir)))->get($fixture);
}

describe('demo content (J8)', function () {
    it('fills a module block from the Figma content, a list as one entry of its item type per Figma item', function () {
        $block = DemoContent::module(fl_fgd_definition('ilumnia-services'), 'uid-default', ['fl_ilumnia_services_cards' => 'fl_ilumnia_services_card_service_item'], []);
        $cards = $block['fields']['fl_ilumnia_services_cards'];

        expect($block['type'])->toBe('fl_ilumnia_services_module')
            ->and($block['fields']['fl_ilumnia_services_dropdown'])->toBe('uid-default')
            ->and($block['fields']['headline'])->toBe('For who')
            ->and($cards['sortOrder'])->toBe(['new1', 'new2', 'new3'])
            ->and($cards['entries']['new2']['type'])->toBe('fl_ilumnia_services_card_service_item')
            ->and($cards['entries']['new2']['fields'])->toMatchArray(['headline' => 'Development from your design', 'subtitle' => 'I have a business, but no website'])
            ->and($cards['entries']['new2']['fields'])->not->toHaveKey('background');
    });

    it('gives an image its uploaded sample and a link to the page itself the site\'s URL', function () {
        // The Footer, a global: its top-level background image and its button, a link to the page itself.
        $definition = fl_fgd_definition('ilumnia-footer');
        $props = array_filter($definition->props(), static fn (string $key): bool => !str_contains($key, '.'), ARRAY_FILTER_USE_KEY);
        $images = array_keys(array_filter($props, static fn (array $p): bool => $p['type'] === 'asset'));
        $links = array_keys(array_filter($props, static fn (array $p): bool => $p['type'] === 'link'));
        [$setHandle, $presetField] = explode('.', (string) $definition->craft()['global'], 2);
        $fields = DemoContent::fields($definition, $presetField, null, [], [$props[$images[0]]['sample'] ?? $images[0] => 42], 'https://example.test/');
        $link = $fields[$props[$links[0]]['source']] ?? null;

        expect($setHandle)->toBe('fl_ilumnia_footer')
            ->and($fields[$props[$images[0]]['source']])->toBe([42])
            ->and($link['type'] ?? null)->toBe('url')
            ->and($link['value'] ?? null)->toBe('https://example.test/')
            ->and($link['label'] ?? '')->toBe('Contact')
            ->and(isset($fields[$presetField]))->toBeFalse();
    });

    it('gives each list item its own image, the sample its placeholder names, else the template\'s', function () {
        // Area's features: four cards, each with its own icon (iconItem2…4 after the template's).
        $definition = fl_fgd_definition('area-features');
        $assets = ['icon' => 10, 'iconItem2' => 20, 'iconItem3' => 30, 'iconItem4' => 40];
        $block = DemoContent::module($definition, null, ['fl_area_features_features' => 'fl_area_features_feature_item'], $assets);
        $list = $block['fields']['fl_area_features_features'] ?? [];
        $icons = array_map(static fn (array $entry): mixed => $entry['fields']['icon2'] ?? null, array_values($list['entries'] ?? []));

        expect(array_keys($definition->samples()))->toContain('iconItem2', 'iconItem3', 'iconItem4')
            ->and($icons)->toBe([[10], [20], [30], [40]])
            // Without its own image uploaded, an item takes the template's.
            ->and(array_map(static fn (array $entry): mixed => $entry['fields']['icon2'] ?? null, array_values(DemoContent::module($definition, null, ['fl_area_features_features' => 'fl_area_features_feature_item'], ['icon' => 10])['fields']['fl_area_features_features']['entries'])))->toBe([[10], [10], [10], [10]]);
    });

    it('writes a marked rich text as its HTML, and as its text where the kit\'s rich text fields are plain text (no CKEditor)', function () {
        $definition = fl_fgd_definition('home-hero');

        expect(DemoContent::module($definition, null, [], [])['fields']['heading'])->toBe('Less setup.<br>More <span class="fl-mark-accent-gradient">possibility.</span>')
            ->and(DemoContent::module($definition, null, [], [], '/', false)['fields']['heading'])->toBe("Less setup.\nMore possibility.");
    });

    it('wraps modules in a section block, and blocks in a Matrix value', function () {
        $section = DemoContent::section('uid-none', [['type' => 'fl_x_module', 'enabled' => true, 'fields' => []]]);

        expect($section['type'])->toBe(DemoContent::SECTION_TYPE)
            ->and($section['fields'][DemoContent::SECTION_PRESET_FIELD])->toBe('uid-none')
            ->and($section['fields'][DemoContent::MODULES_FIELD]['entries']['new1']['type'])->toBe('fl_x_module')
            ->and(DemoContent::matrix([])['sortOrder'])->toBe([]);
    });
});

describe('demo images (#313)', function () {
    // Pre:  none
    // Post: returns [a workspace of home-hero as figma/plan leaves it after a pull, the directory of the package
    //       built from that pull]
    $pulled = static function (): array {
        $run = fl_fg_run('home-hero', ...array_slice(fl_fg_fixture_case('home-hero'), 0, 2));
        $fixture = fl_fg_fixture('home-hero');
        $workspace = new Workspace(fl_fg_temp() . '/home-hero');
        Artifact::write($workspace->path(Workspace::STRUCTURE), $run['structure']);
        copy("{$fixture}/snapshot.json", $workspace->path(Workspace::SNAPSHOT));
        mkdir($workspace->path('fills'));
        foreach (glob("{$fixture}/fills/*") ?: [] as $fill) {
            copy($fill, $workspace->path('fills/' . basename($fill)));
        }

        return [$workspace, fl_fg_write_package('home-hero', $run['package'])];
    };

    it('takes each sample\'s image from the pull the package was built from, as Figma has it', function () use ($pulled) {
        [$workspace, $package] = $pulled();
        $found = Pipeline::originals($workspace, $package);
        $samples = array_map(static fn (string $f): string => pathinfo($f, PATHINFO_FILENAME), glob("{$package}/samples/*") ?: []);
        $fills = array_map('file_get_contents', glob($workspace->path('fills/*')) ?: []);

        expect($found['reason'])->toBeNull()
            ->and($samples)->not->toBe([])
            ->and(array_keys($found['images']))->toBe($samples)
            ->and(array_diff(array_column($found['images'], 'bytes'), $fills))->toBe([]);
    });

    it('takes none from another pull than the package\'s, or where nothing was pulled, and says why', function () use ($pulled) {
        [$workspace, $package] = $pulled();
        $snapshot = json_decode((string) file_get_contents($workspace->path(Workspace::SNAPSHOT)), true);
        $snapshot['source']['fileName'] = 'Pulled again';
        Artifact::write($workspace->path(Workspace::SNAPSHOT), $snapshot);
        $other = Pipeline::originals($workspace, $package);
        $none = Pipeline::originals(new Workspace(fl_fg_temp() . '/home-hero'), $package);

        expect($other['images'])->toBe([])
            ->and($other['reason'])->toContain('is not the one this package was built from')
            ->and($none['images'])->toBe([])
            ->and($none['reason'])->toBe('no Figma pull of home-hero here');
    });
});
