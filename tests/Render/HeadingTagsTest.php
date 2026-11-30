<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\SettingsCanonicalizer;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A text's HTML tag, chosen per preset and per block (P12, docs/specs/P12-HEADING-TAGS.md), over the hero.

// Pre:  $path is a dot path of field handles; $value its leaf
// Post: returns the nested array a site source holds the value in
function fl_ht_source(string $path, mixed $value): array
{
    $out = $value;
    foreach (array_reverse(explode('.', $path)) as $key) {
        $out = [$key => $out];
    }

    return $out;
}

// Pre:  $h is a harness; $source the block (an array), $settings the hero's settings
// Post: returns the hero rendered in site mode from $source with its 'split' preset's settings changed to $settings
function fl_ht_site(RenderHarness $h, array $source, ?array $settings = null): string
{
    $preset = $h->presets->byHandle('hero', 'split');

    return (string) $h->engine->renderPreset('hero', $preset, ['mode' => 'site', 'source' => (object) $source] + ($settings === null ? [] : ['settings' => $settings]));
}

// Pre:  $html holds one element whose data-fl-node or class marks the hero's title
// Post: returns [its tag, its class attribute]
function fl_ht_title(string $html, string $text): array
{
    preg_match('#<(h[1-6]|p)\b([^>]*)>' . preg_quote($text, '#') . '</\1>#', $html, $m);

    return [$m[1] ?? null, preg_match('/class="([^"]*)"/', $m[2] ?? '', $c) === 1 ? $c[1] : null];
}

describe('which texts may take another tag', function () {
    it('offers every heading level and the paragraph to a text, and none to a rich text, a wrapper or a link', function () {
        $hero = RenderHarness::library()->get('hero');

        expect($hero->tagChoices('default', 'heading.title'))->toBe(ComponentDefinition::TEXT_TAGS)
            ->and($hero->tagChoices('default', 'heading.subtitle'))->toBe(ComponentDefinition::TEXT_TAGS)
            ->and($hero->tagChoices('default', 'heading.description'))->toBe([])
            ->and($hero->tagChoices('default', 'titlesCol'))->toBe([])
            ->and($hero->tagChoices('default', 'button'))->toBe([])
            ->and($hero->heading())->toBe('heading.title')
            ->and(RenderHarness::library()->get('nav')->heading())->toBeNull();
    });

    it('offers them to a text holding only phrasing elements, the FAQ question heading and its button, and keeps the rule one in PHP and TS', function () {
        $faqs = RenderHarness::library()->get('faqs');
        $ts = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/editor/src/core/manifest.ts');
        preg_match('/PHRASING_TAGS: ReadonlyArray<string> = Object\.freeze\(\[(.*?)\]\)/s', $ts, $m);
        preg_match_all("/'([a-z0-9]+)'/", $m[1] ?? '', $tags);

        expect($faqs->tagChoices('columns', 'questionHeading'))->toBe(ComponentDefinition::TEXT_TAGS)
            ->and($faqs->tagChoices('two-columns', 'questionHeading'))->toBe(ComponentDefinition::TEXT_TAGS)
            ->and(ComponentDefinition::choosableText('h3', ['button']))->toBeTrue()
            ->and(ComponentDefinition::choosableText('h3', ['div']))->toBeFalse()
            ->and(ComponentDefinition::choosableText('div', []))->toBeFalse()
            ->and($tags[1])->toBe(ComponentDefinition::PHRASING_TAGS);
    });

    it('renders the FAQ question heading with the level its preset chooses, the button inside it', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('faqs', 'accordion');
        $settings = $preset->settings;
        $settings['nodes']['questionHeading']['tag'] = 'h4';
        $html = (string) $h->engine->renderPreset('faqs', $preset, ['mode' => 'preview', 'settings' => $settings]);
        $x = fl_rd_dom($html);

        expect(SettingsValidator::validate($h->engine->library()->get('faqs'), $preset->variant, $settings, RenderHarness::registry())->ok())->toBeTrue()
            ->and($x->query('//h4/button[@data-fl-faq-toggle]')->length)->toBeGreaterThan(0)
            ->and($x->query('//h3')->length)->toBe(0)
            ->and($x->query('//div[@aria-labelledby]')->item(0)->getAttribute('aria-labelledby'))->toBe($x->query('//h4')->item(0)->getAttribute('id'));
    });

    it('gives the rich text descriptions their real tag, div, with a paragraph\'s controls', function () {
        $library = RenderHarness::library();
        foreach ([['hero', 'default', 'heading.description'], ['columns', 'default', 'description'], ['feature', 'grid', 'featureDescription']] as [$component, $variant, $id]) {
            $definition = $library->get($component);
            expect($definition->node($variant, $id)['tag'])->toBe('div', "{$component} {$id}")
                ->and($definition->node($variant, $id)['profile'])->toBe('tag:p');
        }
    });
});

describe('the preset', function () {
    it('keeps a chosen tag only where it differs from the manifest\'s, and refuses one on a fixed node or out of the choices', function () {
        $hero = RenderHarness::library()->get('hero');
        $registry = RenderHarness::registry();
        $ok = SettingsValidator::validate($hero, 'default', ['nodes' => ['heading.title' => ['tag' => 'h2'], 'heading.subtitle' => ['tag' => 'p']]], $registry);
        $fixed = SettingsValidator::validate($hero, 'default', ['nodes' => ['heading.description' => ['tag' => 'h3']]], $registry);
        $bad = SettingsValidator::validate($hero, 'default', ['nodes' => ['heading.title' => ['tag' => 'span']]], $registry);

        expect($ok->ok())->toBeTrue()
            ->and($ok->normalized()['nodes'])->toBe(['heading.title' => ['tag' => 'h2']])
            ->and(array_column($fixed->errors(), 'code'))->toBe(['tag_not_allowed'])
            ->and(array_column($bad->errors(), 'code'))->toBe(['invalid_value']);
    });

    it('stores and reads back the same tags: the manifest\'s tag and an empty one are no choice for the validator or the canonicalizer', function () {
        $hero = RenderHarness::library()->get('hero');
        $registry = RenderHarness::registry();
        $canonicalizer = new SettingsCanonicalizer($registry);
        $view = ManifestCatalog::viewOf($hero);
        $settings = ['nodes' => ['heading.subtitle' => ['tag' => 'h4'], 'heading.title' => ['tag' => 'h1', 'extra' => 'italic']]];
        $empty = ['nodes' => ['heading.title' => ['tag' => ''], 'heading.subtitle' => ['tag' => '', 'extra' => 'italic']]];
        $stored = SettingsValidator::validate($hero, 'default', $settings, $registry);
        $storedEmpty = SettingsValidator::validate($hero, 'default', $empty, $registry);

        expect($stored->ok())->toBeTrue(json_encode($stored->errors()))
            ->and($stored->normalized()['nodes'])->toBe(['heading.title' => ['extra' => 'italic'], 'heading.subtitle' => ['tag' => 'h4']])
            ->and($canonicalizer->canonicalize($settings, $view, 'default')['nodes'])->toBe($stored->normalized()['nodes'])
            ->and($storedEmpty->ok())->toBeTrue(json_encode($storedEmpty->errors()))
            ->and($storedEmpty->normalized()['nodes'])->toBe(['heading.subtitle' => ['extra' => 'italic']])
            ->and($canonicalizer->canonicalize($empty, $view, 'default')['nodes'])->toBe($storedEmpty->normalized()['nodes'])
            ->and($canonicalizer->canonicalize($settings)['nodes']['heading.title'])->toBe(['extra' => 'italic', 'tag' => 'h1']);
    });
});

describe('rendering', function () {
    $title = 'The platform modern teams build on';

    it('writes the preset\'s tag in preview, with the same classes, so the look does not change', function () use ($title) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('hero', 'split');
        $settings = $preset->settings;
        $settings['nodes']['heading.title']['tag'] = 'h2';
        $as = fl_ht_title((string) $h->engine->renderPreset('hero', $preset, ['mode' => 'preview']), $title);
        $chosen = fl_ht_title((string) $h->engine->renderPreset('hero', $preset, ['mode' => 'preview', 'settings' => $settings]), $title);

        expect($as[0])->toBe('h1')
            ->and($chosen[0])->toBe('h2')
            ->and($chosen[1])->toBe($as[1])
            ->and($chosen[1])->not->toBe('');
    });

    it('lets a block choose its main heading\'s tag over the preset\'s, and keeps the preset\'s for an empty or unknown one', function () {
        $h = RenderHarness::make();
        $source = RenderHarness::library()->get('hero')->props()['heading.title']['source'];
        $block = static fn (mixed $tag): array => array_replace_recursive(fl_ht_source($source, 'Our studio'), $tag === null ? [] : [ComponentDefinition::HEADING_FIELD => $tag]);
        $settings = $h->presets->byHandle('hero', 'split')->settings;
        $settings['nodes']['heading.title']['tag'] = 'h2';

        expect(fl_ht_title(fl_ht_site($h, $block('h3')), 'Our studio')[0])->toBe('h3')
            ->and(fl_ht_title(fl_ht_site($h, $block('')), 'Our studio')[0])->toBe('h1')
            ->and(fl_ht_title(fl_ht_site($h, $block('span')), 'Our studio')[0])->toBe('h1')
            ->and(fl_ht_title(fl_ht_site($h, $block(null)), 'Our studio')[0])->toBe('h1')
            ->and(fl_ht_title(fl_ht_site($h, $block(''), $settings), 'Our studio')[0])->toBe('h2')
            ->and(fl_ht_title(fl_ht_site($h, $block('h4'), $settings), 'Our studio')[0])->toBe('h4')
            ->and(fl_ht_title(fl_ht_site($h, $block('h3')), 'Our studio')[1])->toBe(fl_ht_title(fl_ht_site($h, $block(null)), 'Our studio')[1]);
    });

    it('gives each block its own tag while the blocks of one preset share its classes', function () {
        $h = RenderHarness::make();
        $source = RenderHarness::library()->get('hero')->props()['heading.title']['source'];
        $first = fl_ht_site($h, array_replace_recursive(fl_ht_source($source, 'First'), [ComponentDefinition::HEADING_FIELD => 'h2']));
        $second = fl_ht_site($h, fl_ht_source($source, 'Second'));

        expect(fl_ht_title($first, 'First')[0])->toBe('h2')
            ->and(fl_ht_title($second, 'Second')[0])->toBe('h1');
    });
});
