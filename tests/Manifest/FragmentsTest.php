<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\fragments\ButtonFragment;
use celo4ever\fieldslibrary\manifest\fragments\HeadingFragment;
use celo4ever\fieldslibrary\manifest\fragments\ImageFragment;
use celo4ever\fieldslibrary\manifest\fragments\LinksFragment;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

require_once __DIR__ . '/support.php';

// The built-in fragments (docs/specs/P2-CONTRACTS.md §1.3) expanded through the loader over the real
// registry: the shapes, props, groups and parameter checks the shipped components rely on.

// The groups a button needs beyond its look: flex-item placement, layout, width, alignment and margin.
const FL_FT_BUTTON_GROUPS = [
    'paddingX', 'paddingY', 'borderRadius', 'borderWidth', 'borderColor', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
    'alignItems', 'textColor', 'textSize', 'fontWeight', 'gap', 'cursor', 'containerDisplay', 'bgColor', 'imageWidth', 'imageHeight',
    'hoverEffect', 'textDecoration', 'textDecorationThickness', 'textDecorationColor', 'buttonWidth', 'contentAlign', 'marginAll',
    'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
];

// The groups an image needs: size, flex-item placement, fit, position, frame and hover effect.
const FL_FT_IMAGE_GROUPS = [
    'imageWidth', 'alignSelf', 'order', 'flexGrow', 'flexShrink', 'imageHeight', 'objectFit', 'objectPosition', 'borderRadius', 'bgColor',
    'borderWidth', 'borderColor', 'transition', 'opacity', 'scale', 'translateY', 'boxShadow',
];

// A fragment for the toggle-merge rules: one div node that declares the toggle its params name, owned by
// the node itself when 'own' is set, else by the variant roots.
final class FlFtSwitchFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'switch'
    public static function name(): string
    {
        return 'switch';
    }

    // Pre:  none
    // Post: returns the 'toggle' and 'own' parameter defaults
    public static function params(): array
    {
        return ['toggle' => 'loop', 'own' => false];
    }

    // Pre:  as Fragment::expand()
    // Post: returns one div node '$id' and the toggle $params['toggle'], labelled after it
    public static function expand(string $id, array $params): array
    {
        return [
            'nodes' => [['id' => $id, 'label' => 'Switch', 'tag' => 'div']],
            'toggles' => [$params['toggle'] => ['label' => ucfirst($params['toggle']), 'section' => 'carousel'] + ($params['own'] ? ['node' => $id] : [])],
            'props' => [],
        ];
    }
}

// Pre:  $nodes is a node list; $manifest overrides top-level keys
// Post: returns the definition of a 'demo' manifest holding $nodes inside a section 'root'
function fl_ft_load(array $nodes, array $manifest = []): ComponentDefinition
{
    return (new ManifestLoader())->fromArray(
        fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'section', 'children' => $nodes]], $manifest),
        fl_mf_registry(),
    );
}

// Pre:  $definition has variant 'default'
// Post: returns id => [tag, hidden, parent] of every node but 'root', in tree order
function fl_ft_shape(ComponentDefinition $definition): array
{
    $shape = [];
    foreach ($definition->nodes('default') as $node) {
        if ($node['id'] !== 'root') {
            $shape[$node['id']] = [$node['tag'], $node['hidden'], $node['parent']];
        }
    }

    return $shape;
}

describe('heading', function () {
    it('expands the wrapped default: chip span with its icon, h2 title, subtitle, description', function () {
        $definition = fl_ft_load([['use' => 'heading', 'id' => 'heading']]);

        expect(fl_ft_shape($definition))->toBe([
            'heading' => ['div', false, 'root'],
            'heading.chip' => ['span', false, 'heading'],
            'heading.chipIcon' => ['img', false, 'heading.chip'],
            'heading.title' => ['h2', false, 'heading'],
            'heading.subtitle' => ['p', false, 'heading'],
            'heading.description' => ['div', false, 'heading'],
        ])
            ->and(array_unique(array_column($definition->nodes('default'), 'fragment')))->toBe([null, 'heading'])
            ->and($definition->toggles())->toBe([]);
    });

    it('starts the parts its hidden param names hidden in a new preset, declaring no toggle, as Content uses it (P8)', function () {
        $definition = fl_ft_load([['use' => 'heading', 'id' => 'heading', 'hidden' => ['subtitle']]]);

        expect(array_column(fl_ft_shape($definition), 1))->toBe([false, false, false, false, true, false])
            ->and($definition->toggles())->toBe([])
            ->and($definition->initialSettings('default'))->toBe(['nodes' => [
                'heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
                'heading.subtitle' => ['style' => ['visibility' => 'hidden']],
            ]]);
    });

    it('leaves out the chip, its icon and the subtitle: an ungated wrapper with only title and description', function () {
        $definition = fl_ft_load([['use' => 'heading', 'id' => 'heading', 'chip' => false, 'subtitle' => false]]);

        expect(fl_ft_shape($definition))->toBe([
                'heading' => ['div', false, 'root'],
                'heading.title' => ['h2', false, 'heading'],
                'heading.description' => ['div', false, 'heading'],
            ]);
    });

    it('drops the wrapper and the chip: h1 title, the parts siblings of the column content', function () {
        $definition = fl_ft_load([
            ['id' => 'titlesCol', 'label' => 'Text column', 'tag' => 'div', 'children' => [
                ['use' => 'heading', 'id' => 'heading', 'wrapper' => false, 'chip' => false, 'titleTag' => 'h1'],
                ['id' => 'after', 'label' => 'After', 'tag' => 'div'],
            ]],
        ]);

        expect(fl_ft_shape($definition))->toBe([
                'titlesCol' => ['div', false, 'root'],
                'heading.title' => ['h1', false, 'titlesCol'],
                'heading.subtitle' => ['p', false, 'titlesCol'],
                'heading.description' => ['div', false, 'titlesCol'],
                'after' => ['div', false, 'titlesCol'],
            ])
            ->and($definition->toggles())->toBe([]);
    });

    it('provides one prop per included part, with sources under the use source', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], ['props' => [
            'heading' => ['use' => 'heading', 'source' => 'fl_section_titles', 'subtitle' => false, 'placeholders' => ['title' => 'Everything you need']],
        ]]);

        expect($definition->props())->toBe([
            'heading.chip' => ['type' => 'text', 'label' => 'Heading chip', 'source' => 'fl_section_titles.fl_chip_field.fl_simpleLabel', 'placeholder' => 'New', 'sample' => null, 'resolver' => null, 'fragment' => 'heading', 'node' => null],
            'heading.chipIcon' => ['type' => 'asset', 'label' => 'Heading chip icon', 'source' => 'fl_section_titles.fl_chip_field.fl_image', 'placeholder' => ['glyph' => 'sparkle'], 'sample' => null, 'resolver' => null, 'fragment' => 'heading', 'node' => ['heading.chipIcon']],
            'heading.title' => ['type' => 'richText', 'label' => 'Heading title', 'source' => 'fl_section_titles.fl_title_field.fl_inline_text', 'placeholder' => 'Everything you need', 'sample' => null, 'resolver' => null, 'fragment' => 'heading', 'node' => null],
            'heading.description' => ['type' => 'richText', 'label' => 'Heading description', 'source' => 'fl_section_titles.fl_description_field.fl_simple_rich_text', 'placeholder' => 'A short description of what this section is about.', 'sample' => null, 'resolver' => null, 'fragment' => 'heading', 'node' => null],
        ]);
    });

    it('takes per-part source overrides, as the CTA content block needs for its description', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], ['props' => [
            'heading' => ['use' => 'heading', 'source' => 'fl_cta_content', 'chip' => false, 'subtitle' => false, 'sources' => ['description' => 'fl_simple_rich_text']],
        ]]);

        expect(array_column($definition->props(), 'source'))->toBe(['fl_cta_content.fl_title_field.fl_inline_text', 'fl_cta_content.fl_simple_rich_text']);
    });

    it('rejects impossible parameter combinations', function () {
        $errors = fn (array $use): array => fl_mf_error_keys(fn () => fl_ft_load([['use' => 'heading', 'id' => 'heading'] + $use]));
        $at = 'variants.default.nodes[0].children[0]';

        expect($errors(['chip' => false, 'title' => false, 'subtitle' => false, 'description' => false]))->toBe(["{$at}.title invalid_param"])
            ->and($errors(['chip' => false, 'hidden' => ['chip']]))->toBe(["{$at}.hidden invalid_param"])
            ->and($errors(['hidden' => ['subtitle' => true]]))->toBe(["{$at}.hidden invalid_param"])
            ->and($errors(['hidden' => [['subtitle']]]))->toBe(["{$at}.hidden invalid_param"])
            ->and($errors(['chip' => false, 'placeholders' => ['chip' => 'New']]))->toBe(["{$at}.placeholders invalid_param"])
            ->and($errors(['gate' => 'titles']))->toBe(["{$at}.gate unknown_param"])
            ->and($errors(['childGates' => ['description' => 'description']]))->toBe(["{$at}.childGates unknown_param"])
            ->and($errors(['chip' => false, 'sources' => ['chip' => 'fl_chip']]))->toBe(["{$at}.sources invalid_param"])
            ->and($errors(['sources' => ['description' => 'fl_description_field..text']]))->toBe(["{$at}.sources invalid_param"])
            ->and($errors(['wrapper' => false, 'background' => true]))->toBe(["{$at}.background invalid_param"]);
    });

    it('lets the wrapper take a background, as the FAQs div_titles pair needs', function () {
        $plain = fl_ft_load([['use' => 'heading', 'id' => 'heading']]);
        $withBg = fl_ft_load([['use' => 'heading', 'id' => 'heading', 'background' => true]]);

        expect($plain->node('default', 'heading')['background'])->toBeFalse()
            ->and($withBg->node('default', 'heading')['background'])->toBeTrue()
            ->and($withBg->node('default', 'heading.title')['background'])->toBeFalse();
    });

    it('declares its defaults', function () {
        expect(HeadingFragment::params())->toBe([
            'label' => 'Heading', 'wrapper' => true, 'wrapperTag' => 'div', 'background' => false, 'chip' => true, 'chipTag' => 'span',
            'title' => true, 'titleTag' => 'h2', 'subtitle' => true, 'description' => true, 'hidden' => [], 'placeholders' => [],
            'sources' => [], 'initial' => [],
        ]);
    });
});

describe('button', function () {
    it('expands to an <a> with the button profile, both style kinds and the default style', function () {
        $definition = fl_ft_load([['use' => 'button', 'id' => 'button']]);
        $node = $definition->node('default', 'button');

        expect($node)->toMatchArray([
            'tag' => 'a', 'label' => 'Button', 'profile' => 'button', 'styleRef' => ['button-style', 'link-style'],
            'defaultStyle' => true, 'fragment' => 'button', 'hidden' => false,
        ])
            ->and($node['allowedGroups'])->toBe(fl_mf_with_universal([...fl_mf_registry()->profile('button')]));
    });

    it('offers every group a button needs, its width, alignment and margin included', function () {
        $definition = fl_ft_load([['use' => 'button', 'id' => 'button']]);

        expect(array_values(array_diff(FL_FT_BUTTON_GROUPS, $definition->allowedGroups('default', 'button'))))->toBe([]);
    });

    it('takes a tag, controls and a viewport, and declares no toggle', function () {
        $definition = fl_ft_load([['use' => 'button', 'id' => 'cta', 'label' => 'CTA', 'tag' => 'button', 'controls' => ['-hoverEffect', '-cursor'], 'viewport' => 'mobile']]);

        // A manifest takes a group away, but not a universal one (visibility, and since P15 the cursor and the
        // placement groups): every element keeps them.
        expect($definition->node('default', 'cta'))->toMatchArray(['tag' => 'button', 'viewport' => 'mobile', 'controls' => ['-hoverEffect', '-cursor']])
            ->and($definition->allowedGroups('default', 'cta'))->not->toContain('hoverEffect')
            ->and($definition->allowedGroups('default', 'cta'))->toContain('cursor', 'visibility', 'position')
            ->and($definition->toggles())->toBe([]);
    });

    it('provides a single link prop', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], ['props' => [
            'cta' => ['use' => 'button', 'source' => 'fl_link', 'placeholder' => ['label' => 'Get started', 'url' => '#']],
        ]]);

        expect($definition->props()['cta'])->toMatchArray(['type' => 'link', 'source' => 'fl_link', 'placeholder' => ['label' => 'Get started', 'url' => '#'], 'fragment' => 'button']);
    });

    it('rejects a bad tag, viewport, controls or placeholder', function () {
        $errors = fn (array $use): array => fl_mf_error_keys(fn () => fl_ft_load([['use' => 'button', 'id' => 'b'] + $use]));
        $at = 'variants.default.nodes[0].children[0]';

        expect($errors(['tag' => 'div']))->toBe(["{$at}.tag invalid_param"])
            ->and($errors(['viewport' => 'tablet']))->toBe(["{$at}.viewport invalid_param"])
            ->and($errors(['controls' => ['gap' => true]]))->toBe(["{$at}.controls invalid_param"])
            ->and($errors(['placeholder' => ['label' => '']]))->toBe(["{$at}.placeholder invalid_param"])
            ->and(ButtonFragment::name())->toBe('button');
    });
});

describe('image', function () {
    it('expands to an <img> with the tag:img profile and its sample', function () {
        $definition = fl_ft_load([['use' => 'image', 'id' => 'image', 'sample' => 'visual']], ['samples' => ['visual' => ['label' => 'Visual']]]);

        expect($definition->node('default', 'image'))->toMatchArray(['tag' => 'img', 'profile' => 'tag:img', 'sample' => 'visual', 'fragment' => 'image'])
            ->and($definition->allowedGroups('default', 'image'))->toBe(fl_mf_with_universal([...fl_mf_registry()->profile('tag:img')]));
    });

    it('offers every group an image needs', function () {
        $definition = fl_ft_load([['use' => 'image', 'id' => 'image']]);

        expect(array_values(array_diff(FL_FT_IMAGE_GROUPS, $definition->allowedGroups('default', 'image'))))->toBe([]);
    });

    it('provides an asset prop previewed with the sample', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], [
            'samples' => ['visual' => ['label' => 'Visual']],
            'props' => ['image' => ['use' => 'image', 'source' => 'fl_image', 'sample' => 'visual']],
        ]);

        expect($definition->props()['image'])->toMatchArray(['type' => 'asset', 'source' => 'fl_image', 'sample' => 'visual', 'placeholder' => null]);
    });

    it('reports an undeclared sample and a malformed sample name', function () {
        expect(fl_mf_error_keys(fn () => fl_ft_load([['use' => 'image', 'id' => 'image', 'sample' => 'visual']])))
            ->toBe(['variants.default.nodes[0].children[0](image).sample unknown_sample'])
            ->and(fl_mf_error_keys(fn () => fl_ft_load([['use' => 'image', 'id' => 'image', 'sample' => 'Visual Asset']])))
            ->toBe(['variants.default.nodes[0].children[0].sample invalid_param'])
            ->and(ImageFragment::params()['sample'])->toBeNull();
    });
});

describe('video', function () {
    it('expands to a <video> sized as an image is, previewed with its poster sample, its pause control and its embed\'s play control', function () {
        $definition = fl_ft_load([['use' => 'video', 'id' => 'video', 'sample' => 'poster']], ['samples' => ['poster' => ['label' => 'Poster']]]);

        expect($definition->node('default', 'video'))->toMatchArray(['tag' => 'video', 'profile' => 'tag:video', 'sample' => 'poster', 'fragment' => 'video'])
            ->and($definition->allowedGroups('default', 'video'))->toBe(fl_mf_with_universal([...fl_mf_registry()->profile('tag:img')]))
            ->and($definition->node('default', 'video.pause'))->toMatchArray(['tag' => 'button', 'profile' => 'button', 'fragment' => 'video', 'label' => 'Pause'])
            ->and($definition->node('default', 'video.play'))->toMatchArray(['tag' => 'button', 'profile' => 'button', 'fragment' => 'video', 'label' => 'Play'])
            ->and(fl_ft_shape($definition))->toBe(['video' => ['video', false, 'root'], 'video.pause' => ['button', false, 'root'], 'video.play' => ['button', false, 'root']]);
    });

    it('starts its pause control as a round, dark 40 px button and its play control as a 64 px one, with a white icon and the media ring of a control over the video', function () {
        $definition = fl_ft_load([['use' => 'video', 'id' => 'video']]);

        expect($definition->node('default', 'video.pause')['initial']['style'])->toEqual(['bgColor' => 'black', 'textColor' => 'white', 'borderRadius' => 'full', 'imageWidth' => '10', 'imageHeight' => '10'] + fl_mf_ring('media'))
            ->and($definition->node('default', 'video.pause')['initial']['extra'])->toBeNull()
            ->and($definition->node('default', 'video.play')['initial']['style'])->toEqual(['bgColor' => 'black', 'textColor' => 'white', 'borderRadius' => 'full', 'imageWidth' => '16', 'imageHeight' => '16'] + fl_mf_ring('media'))
            ->and($definition->node('default', 'video.pause')['initial']['focusRing'])->toBe('media')
            ->and($definition->node('default', 'video.play')['initial']['focusRing'])->toBe('media');
    });

    it('provides the slot\'s props: its video, poster, captions, «Plays as» and link, read beside the use\'s source', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], [
            'samples' => ['poster' => ['label' => 'Poster']],
            'props' => ['media' => ['use' => 'video', 'source' => 'fl_media', 'sample' => 'poster']],
        ]);
        $props = $definition->props();

        expect($props['media'])->toMatchArray(['type' => 'asset', 'source' => 'fl_media', 'sample' => 'poster'])
            ->and($props['media.poster'])->toMatchArray(['type' => 'asset', 'source' => 'fl_media.poster'])
            ->and($props['media.captions'])->toMatchArray(['type' => 'asset', 'source' => 'fl_media.captions'])
            ->and($props['media.mode'])->toMatchArray(['type' => 'text', 'source' => 'fl_media.mode'])
            ->and($props['media.link'])->toMatchArray(['type' => 'embed', 'source' => 'fl_media.link', 'placeholder' => '']);
    });
});

describe('the registry of fragments', function () {
    it('holds the video fragment beside the image one', function () {
        expect(array_map(static fn (string $class): string => $class::name(), ManifestLoader::DEFAULT_FRAGMENTS))->toContain('image', 'video');
    });
});

describe('links', function () {
    it('expands to a list wrapper holding a link item that may reference a style preset', function () {
        $definition = fl_ft_load([['use' => 'links', 'id' => 'menu', 'tag' => 'nav', 'item' => 'item', 'itemLabel' => 'Menu link', 'viewport' => 'desktop']]);

        expect(fl_ft_shape($definition))->toBe(['menu' => ['nav', false, 'root'], 'menu.item' => ['a', false, 'menu']])
            ->and($definition->node('default', 'menu.item'))->toMatchArray([
                'label' => 'Menu link', 'profile' => 'link', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => false, 'viewport' => 'desktop',
            ])
            ->and($definition->node('default', 'menu')['viewport'])->toBe('desktop');
    });

    it('is a <ul> with the div controls by default, as the links template renders it', function () {
        $definition = fl_ft_load([['use' => 'links', 'id' => 'menu'], ['use' => 'links', 'id' => 'steps', 'tag' => 'ol']]);
        $div = fl_ft_load([['id' => 'box', 'label' => 'Box', 'tag' => 'div']])->node('default', 'box')['allowedGroups'];

        expect($definition->node('default', 'menu'))->toMatchArray(['tag' => 'ul', 'profile' => 'tag:div', 'allowedGroups' => $div])
            ->and($definition->node('default', 'steps'))->toMatchArray(['tag' => 'ol', 'profile' => 'tag:div'])
            ->and(fl_ft_load([['use' => 'links', 'id' => 'menu', 'tag' => 'nav']])->node('default', 'menu')['profile'])->toBe('tag:nav');
    });

    it('provides a links prop', function () {
        $definition = fl_ft_load([['id' => 'x', 'label' => 'X', 'tag' => 'div']], ['props' => ['menu' => ['use' => 'links', 'source' => '@global:navigation.fl_link_collection']]]);

        expect($definition->props()['menu'])->toMatchArray(['type' => 'links', 'source' => '@global:navigation.fl_link_collection'])
            ->and($definition->props()['menu']['placeholder'])->toHaveCount(3);
    });

    it('rejects a bad item id and an empty placeholder list', function () {
        $errors = fn (array $use): array => fl_mf_error_keys(fn () => fl_ft_load([['use' => 'links', 'id' => 'menu'] + $use]));
        $at = 'variants.default.nodes[0].children[0]';

        expect($errors(['item' => 'menu-link']))->toBe(["{$at}.item invalid_param"])
            ->and($errors(['placeholder' => []]))->toBe(["{$at}.placeholder invalid_param"])
            ->and($errors(['placeholder' => [['label' => 'Home']]]))->toBe(["{$at}.placeholder invalid_param"])
            ->and($errors(['itemControls' => 'link']))->toBe(["{$at}.itemControls invalid_param"])
            ->and(LinksFragment::name())->toBe('links');
    });
});

describe('fragment toggles', function () {
    it('lets the manifest redefine a fragment toggle, keeps the first fragment declaration and owns them by their node or the roots', function () {
        $definition = (new ManifestLoader([FlFtSwitchFragment::class]))->fromArray(fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'section', 'children' => [
            ['use' => 'switch', 'id' => 'first', 'toggle' => 'loop'],
            ['use' => 'switch', 'id' => 'second', 'toggle' => 'loop', 'own' => true],
            ['use' => 'switch', 'id' => 'third', 'toggle' => 'play', 'own' => true],
        ]]], ['toggles' => ['play' => ['label' => 'Play', 'default' => false]]]), fl_mf_registry());

        expect($definition->toggles())->toBe([
            'play' => ['label' => 'Play', 'default' => false, 'section' => 'default', 'node' => ['root']],
            'loop' => ['label' => 'Loop', 'default' => true, 'section' => 'carousel', 'node' => ['root']],
        ]);
    });
});
