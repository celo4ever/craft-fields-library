<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\resolvers\EntriesResolver;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\render\TemplateEngine;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;
use celo4ever\fieldslibrary\tests\Render\Support\TwigEngine;
use celo4ever\fieldslibrary\twig\FlExtension;
use celo4ever\fieldslibrary\twig\FlHelper;

// Every shipped preset renders in preview mode (P3-CONTRACTS §5.1) through its variant's own template, with
// every node compiled and every prop resolved. A variant without a template falls back to the node tree in
// preview and renders nothing on the site.

// Pre:  $hidden is a template name
// Post: returns an engine over the shipped components and presets whose template source reports $hidden
//       as missing
function fl_rd_engine_without(string $hidden): RenderEngine
{
    $engine = null;
    $helper = static function () use (&$engine): FlHelper {
        return new FlHelper(static function () use (&$engine): RenderEngine {
            return $engine;
        });
    };
    $templates = new class (new TwigEngine([new FlExtension($helper)]), $hidden) implements TemplateEngine {
        public function __construct(private readonly TwigEngine $inner, private readonly string $hidden)
        {
        }

        public function exists(string $template): bool
        {
            return $template !== $this->hidden && $this->inner->exists($template);
        }

        public function render(string $template, array $context): string
        {
            return $this->inner->render($template, $context);
        }
    };
    $engine = new RenderEngine(RenderHarness::library(), ShippedPresetSource::shipped(), new ArrayAssetSource(), $templates, new SiteReader(), brand: static fn (): array => BrandModel::defaults());

    return $engine;
}

describe('preview of every preset', function () {
    it('renders the 91 presets in preview mode without errors', function () {
        $h = RenderHarness::make();
        $presets = ShippedPresetSource::shipped()->all();
        $templates = [];
        foreach ($presets as $preset) {
            $context = $h->engine->context($preset->component, $preset, ['mode' => 'preview', 'repeat' => 3, 'states' => ['dropdownOpen']]);
            $html = (string) $h->engine->renderPreset($preset->component, $preset, ['mode' => 'preview', 'repeat' => 3]);
            $c = $context['vars']['c'];
            foreach ($c->ids() as $id) {
                $c->get($id);
            }

            expect($c->errors())->toBe([], "{$preset->component}/{$preset->handle}")
                ->and($html)->toContain('data-fl-node=')
                ->and($context['vars']['meta']['presetUid'])->toBe($preset->uid);
            $templates[$context['template']] = true;
        }

        expect(count($presets))->toBe(91)
            ->and($templates)->not->toHaveKey(RenderEngine::FALLBACK_TEMPLATE);
        foreach ($presets as $preset) {
            expect($templates)->toHaveKey(RenderEngine::templateName($preset->component, $preset->variant));
        }
    });

    it('falls back to the node tree in preview and renders nothing on the site when a variant has no template', function () {
        $engine = fl_rd_engine_without(RenderEngine::templateName('faqs', 'columns'));
        $preset = ShippedPresetSource::shipped()->byHandle('faqs', 'accordion');

        expect($engine->context('faqs', $preset, ['mode' => 'preview'])['template'])->toBe(RenderEngine::FALLBACK_TEMPLATE)
            ->and((string) $engine->renderPreset('faqs', $preset, ['mode' => 'preview']))->toContain('data-fl-node=')
            ->and((string) $engine->renderPreset('faqs', $preset, ['mode' => 'site']))->toBe('');
    });
});

describe('entries resolver (N13)', function () {
    it('returns nothing without a source, coerces the limit and eager-loads fl_image', function () {
        $calls = [];
        $resolver = new EntriesResolver(static function (string $section, int $limit, array $with) use (&$calls): array {
            $calls[] = [$section, $limit, $with];

            return [new FakeElement(1)];
        });
        $reader = new SiteReader();
        $prop = ['source' => 'fl_entries_source'];

        expect($resolver->resolve($reader, new FakeElement(1, null, ['fl_entries_source' => null]), $prop, []))->toBe([])
            ->and($resolver->resolve($reader, new FakeElement(1, null, ['fl_entries_source' => '']), $prop, []))->toBe([])
            ->and($resolver->resolve($reader, new FakeElement(1, null, ['fl_entries_source' => 'blog', 'fl_entries_limit' => '']), $prop, ['fl_category']))->toHaveCount(1)
            ->and($calls)->toBe([['blog', 6, ['fl_image', 'fl_category']]]);

        $manual = new FakeQuery([new FakeElement(5), new FakeElement(6)]);
        $picked = $resolver->resolve($reader, new FakeElement(1, null, ['fl_entries_mode' => true, 'fl_entries_manual' => $manual]), $prop, []);

        expect($picked)->toHaveCount(2)
            ->and($manual->calls->getArrayCopy())->toBe([['fl_image']])
            ->and($manual->with)->toBe([]);
    });

    it('reads the limit dropdown value', function () {
        $option = new class() {
            // Pre:  none
            // Post: returns the selected option value, as SingleOptionFieldData does
            public function __toString(): string
            {
                return '9';
            }
        };

        expect(EntriesResolver::limit($option))->toBe(9)
            ->and(EntriesResolver::limit(null))->toBe(6)
            ->and(EntriesResolver::limit('0'))->toBe(6)
            ->and(EntriesResolver::limit('abc'))->toBe(6)
            ->and(EntriesResolver::sectionHandle(' blog '))->toBe('blog');
    });
});
