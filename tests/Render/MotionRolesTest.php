<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotionSystem;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\render\HeadlineSplit;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Presets/Support/motion-roles.php';

// The motion system's roles (docs/specs/MOTION-SYSTEM.md §4, §6): a preset says which node plays which part, the Brand how
// it moves. A node with a role takes its class; the hooks a choice needs are written as the Brand chooses: the split
// headline, the wait for the view of a held picture, block or headline outside the page's first block, and the
// text-swap marker of a menu link that rolls. The first block drops the picture and block roles, and keeps the headline's.

// Pre:  $styles maps a Hero node to the style set over the default Hero preset's; $choices is a motionSystem map
// Post: returns the page of two Hero blocks on that preset, rendered with a Brand of those choices, as a DOMXPath
function fl_mr_page(array $styles, array $choices): DOMXPath
{
    $shipped = ShippedPresetSource::shipped();
    $hero = $shipped->defaultFor('hero');
    $settings = $hero->settings;
    foreach ($styles as $node => $style) {
        $settings['nodes'][$node]['style'] = $style + ($settings['nodes'][$node]['style'] ?? []);
    }
    $preset = $hero->with(['settings' => $settings]);
    $presets = new ShippedPresetSource([...array_filter($shipped->all(), static fn ($p): bool => $p->uid !== $hero->uid), $preset]);
    $brand = BrandModel::defaults();
    $brand['motionSystem'] = BrandMotionSystem::readChoices($choices);
    $block = static fn (): object => fl_rd_hero_block(fields: ['fl_hero_dropdown' => $preset->uid]);

    return fl_rd_dom((string) RenderHarness::make(['presets' => $presets, 'brand' => static fn (): array => $brand])->engine->renderBlocks([$block(), $block()]));
}

// Pre:  $el is an element
// Post: returns its class tokens
function fl_mr_classes(DOMElement $el): array
{
    return explode(' ', $el->getAttribute('class'));
}

describe('the headline', function () {
    it('splits the headline into letters for the letter entrance, each indexed, beside a hidden copy that reads as one phrase', function () {
        $dom = fl_mr_page(['heading.title' => ['entranceRole' => 'headline']], ['titleEntrance' => 'chars']);
        $title = $dom->query('//h1')->item(1);
        $split = $dom->query('.//span[@class="fl-sys-split"]', $title)->item(0);
        $letters = $dom->query('.//span[@class="fl-sys-c"]', $split);

        expect(fl_mr_classes($title))->toContain('fl-role-headline')
            ->and($split->getAttribute('aria-hidden'))->toBe('true')
            ->and($letters->length)->toBe(11)
            ->and($letters->item(0)->textContent . $letters->item(10)->textContent)->toBe('Ea')
            ->and($letters->item(7)->getAttribute('style'))->toBe('--fl-sys-i:7')
            ->and($dom->query('.//span[@class="fl-sys-w"]', $split)->length)->toBe(2)
            ->and($dom->query('.//span[@class="fl-sys-sr"]', $title)->item(0)->textContent)->toBe('Estudio Vela');
    });

    it('splits it into words for the word entrance', function () {
        $title = fl_mr_page(['heading.title' => ['entranceRole' => 'headline']], ['titleEntrance' => 'words'])->query('//h1')->item(0);
        $words = array_map(static fn (DOMElement $w): string => $w->getAttribute('style') . ' ' . $w->textContent, iterator_to_array((new DOMXPath($title->ownerDocument))->query('.//span[@class="fl-sys-w"]', $title)));

        expect($words)->toBe(['--fl-sys-i:0 Estudio', '--fl-sys-i:1 Vela']);
    });

    it('enters at first paint in the page\'s first block, and waits for the view in another', function () {
        [$first, $second] = iterator_to_array(fl_mr_page(['heading.title' => ['entranceRole' => 'headline']], ['titleEntrance' => 'rise'])->query('//h1'));

        expect(fl_mr_classes($first))->toContain('fl-role-headline')
            ->and($first->hasAttribute('data-fl-motion'))->toBeFalse()
            ->and(fl_mr_classes($second))->toContain('fl-role-headline')
            ->and($second->hasAttribute('data-fl-motion'))->toBeTrue()
            // A whole-block entrance needs no split.
            ->and($second->textContent)->toBe('Estudio Vela');
    });

    it('prints the headline as it was, with no hook, while the Brand leaves its entrance on auto', function () {
        $title = fl_mr_page(['heading.title' => ['entranceRole' => 'headline']], [])->query('//h1')->item(1);

        expect(fl_mr_classes($title))->toContain('fl-role-headline')
            ->and($title->hasAttribute('data-fl-motion'))->toBeFalse()
            ->and($title->childNodes->length)->toBe(1)
            ->and($title->textContent)->toBe('Estudio Vela');
    });
});

describe('pictures, blocks and menu links', function () {
    it('holds a picture and a block for the view as the reveal chooses, and drops both roles in the page\'s first block', function () {
        $styles = ['content' => ['entranceRole' => 'media'], 'titlesCol' => ['entranceRole' => 'block']];
        $rise = fl_mr_page($styles, ['scrollReveal' => 'rise']);
        $zoom = fl_mr_page($styles, ['scrollReveal' => 'zoom']);
        $media = static fn (DOMXPath $dom): array => array_map(static fn (DOMElement $el): bool => $el->hasAttribute('data-fl-motion'), iterator_to_array($dom->query("//*[contains(concat(' ', @class, ' '), ' fl-role-media ')]")));
        $block = static fn (DOMXPath $dom): array => array_map(static fn (DOMElement $el): bool => $el->hasAttribute('data-fl-motion'), iterator_to_array($dom->query("//*[contains(concat(' ', @class, ' '), ' fl-role-block ')]")));

        expect($media($rise))->toBe([true])
            ->and($block($rise))->toBe([true])
            // Zoom holds pictures alone.
            ->and($media($zoom))->toBe([true])
            ->and($block($zoom))->toBe([false])
            // On auto the role is a class with no hook.
            ->and($media(fl_mr_page($styles, [])))->toBe([false]);
    });

    it('gives a menu link the text-swap marker when the Brand rolls the links, and nothing otherwise', function () {
        $roll = fl_mr_page(['button' => ['hoverRole' => 'nav-link']], ['navHover' => 'roll'])->query("//*[contains(concat(' ', @class, ' '), ' fl-role-nav-link ')]")->item(0);
        $dot = fl_mr_page(['button' => ['hoverRole' => 'nav-link']], ['navHover' => 'dot'])->query("//*[contains(concat(' ', @class, ' '), ' fl-role-nav-link ')]")->item(0);

        expect(fl_mr_classes($roll))->toContain('fx-text-swap')
            ->and(fl_mr_classes($dot))->not->toContain('fx-text-swap');
    });
});

describe('the header\'s scroll indicator and the menu\'s current link', function () {
    // Pre:  $choices is a motionSystem map
    // Post: returns a harness whose Brand makes those choices
    $harness = static function (array $choices): RenderHarness {
        $brand = BrandModel::defaults();
        $brand['motionSystem'] = BrandMotionSystem::readChoices($choices);

        return RenderHarness::make(['brand' => static fn (): array => $brand]);
    };

    it('follows the header with the indicator the Brand draws, once a request, and never a footer', function () use ($harness) {
        $engine = $harness(['scrollIndicator' => 'bar'])->engine;
        $nav = (string) $engine->renderGlobal('nav');
        $again = (string) $engine->renderGlobal('nav');
        $footer = (string) $harness(['scrollIndicator' => 'bar'])->engine->renderGlobal('footer');

        expect($nav)->toEndWith('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>')
            ->and($again)->not->toContain('data-fl-scroll-progress')
            ->and($footer)->not->toContain('data-fl-scroll-progress');
    });

    it('draws the percentage as text, and no indicator while the Brand draws none or leaves it on auto', function () use ($harness) {
        expect((string) $harness(['scrollIndicator' => 'percent'])->engine->renderGlobal('nav'))->toEndWith('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-text" data-fl-scroll-percent>00%</span></div>')
            ->and((string) $harness(['scrollIndicator' => 'none'])->engine->renderGlobal('nav'))->not->toContain('fl-sys-progress')
            ->and((string) $harness([])->engine->renderGlobal('nav'))->not->toContain('fl-sys-progress');
    });

    it('flags a menu link for its current mark only while the Brand\'s navigation hover draws one', function () {
        $link = static fn (string $hover): DOMElement => fl_mr_page(['button' => ['hoverRole' => 'nav-link']], $hover === 'auto' ? [] : ['navHover' => $hover])->query("//*[contains(concat(' ', @class, ' '), ' fl-role-nav-link ')]")->item(0);

        expect(array_map(static fn (string $hover): bool => $link($hover)->hasAttribute('data-fl-current'), ['underline', 'centerline', 'dot', 'invert', 'opacity', 'roll', 'auto']))
            ->toBe([true, true, true, true, false, false, false]);
    });
});

describe('the shipped presets', function () {
    it('carry exactly the roles of the table, and give no node an entrance and the item role both', function () {
        $both = [];
        foreach (FL_ROLES as $component => $roles) {
            $entrance = array_keys(array_filter($roles, static fn (array $r): bool => $r[0] === 'entranceRole'));
            $items = array_keys(array_filter($roles, static fn (array $r): bool => $r === ['hoverRole', 'item']));
            $both = [...$both, ...array_intersect($entrance, $items)];
        }
        foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $p) {
            $without = $p['settings'];
            foreach ($without['nodes'] ?? [] as $id => $node) {
                unset($without['nodes'][$id]['style']['entranceRole'], $without['nodes'][$id]['style']['hoverRole']);
                if (($without['nodes'][$id]['style'] ?? null) === []) {
                    unset($without['nodes'][$id]['style']);
                }
                if (($without['nodes'][$id] ?? null) === []) {
                    unset($without['nodes'][$id]);
                }
            }

            expect(fl_roles_apply($p['component'], $p['variant'], $without))->toEqual($p['settings'], $p['file']);
        }

        expect($both)->toBe([]);
    });
});

describe('HeadlineSplit', function () {
    it('keeps every element in its place, splits inside it, and counts across the whole headline', function () {
        $html = HeadlineSplit::split('Move <em class="fl-mark-x">un</em>hurried<br>now', 'words');

        expect($html)->toBe('<span class="fl-sys-split" aria-hidden="true"><span class="fl-sys-w" style="--fl-sys-i:0">Move</span> <em class="fl-mark-x"><span class="fl-sys-w" style="--fl-sys-i:1">un</span></em><span class="fl-sys-w" style="--fl-sys-i:2">hurried</span><br><span class="fl-sys-w" style="--fl-sys-i:3">now</span></span><span class="fl-sys-sr">Move <em class="fl-mark-x">un</em>hurried<br>now</span>');
    });

    it('keeps an entity one letter, escaped again, and a grapheme of several code points one letter', function () {
        $html = HeadlineSplit::split('A&amp;B 👩‍💻', 'chars');
        preg_match_all('#<span class="fl-sys-c" style="--fl-sys-i:(\d+)">([^<]*)</span>#u', $html, $m);

        expect($m[2])->toBe(['A', '&amp;', 'B', '👩‍💻'])
            ->and($m[1])->toBe(['0', '1', '2', '3']);
    });

    it('keeps the words a no-break space binds in one word', function () {
        expect(HeadlineSplit::split('Run&nbsp;10 km', 'words'))->toContain("<span class=\"fl-sys-w\" style=\"--fl-sys-i:0\">Run\u{a0}10</span> <span class=\"fl-sys-w\" style=\"--fl-sys-i:1\">km</span>");
    });

    it('leaves a headline with no text as it is', function () {
        expect(HeadlineSplit::split('<br>', 'chars'))->toBe('<br>')
            ->and(HeadlineSplit::split('  ', 'words'))->toBe('  ');
    });

    it('writes the shared cases the Motion tab\'s mock splits the same', function () {
        $inputs = ['Move unhurried', 'Move <em class="fl-mark-x">un</em>hurried<br>now', 'A&amp;B 👩‍💻', 'Stays  calm', '<br>', 'Run&nbsp;10&nbsp;km', "Don't \"stop\"\n<strong>now</strong>"];
        $cases = [];
        foreach ($inputs as $html) {
            foreach (HeadlineSplit::MODES as $mode) {
                $cases[] = ['html' => $html, 'mode' => $mode, 'split' => HeadlineSplit::split($html, $mode)];
            }
        }
        $json = json_encode(['cases' => $cases], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        $file = dirname(__DIR__) . '/fixtures/brand/headline-split.json';
        if (getenv('FL_UPDATE_GOLDENS') === '1') {
            file_put_contents($file, $json);
        }

        expect(is_file($file))->toBeTrue('tests/fixtures/brand/headline-split.json is missing: run with FL_UPDATE_GOLDENS=1')
            ->and($json)->toBe((string) file_get_contents($file));
    });
});
