<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Timeline template (src/components/timeline/templates/default.twig, docs/specs/TIMELINE.md): the events as an
// ordered list along a decorative line, and the alternation its preset draws through the even item looks.

// Pre:  $events lists fl_timeline_event blocks
// Post: returns an fl_timeline_module block holding $events, styled by preset $uid
function fl_rc_timeline_block(string $uid, array $events): FakeElement
{
    return new FakeElement(91, 'fl_timeline_module', [
        'fl_timeline_dropdown' => $uid,
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Our story')])]),
        'fl_timeline_events' => new FakeQuery($events),
    ]);
}

// Pre:  none
// Post: returns one fl_timeline_event block with the given when, title, text and button, and no image
function fl_rc_event(string $when, ?string $headline = null, ?string $text = null, ?FakeLink $button = null): FakeElement
{
    return new FakeElement(null, 'fl_timeline_event', [
        'when' => $when,
        'headline' => $headline,
        'fl_simple_rich_text' => $text === null ? null : new Markup($text, 'UTF-8'),
        'fl_link' => $button,
        'fl_image_video' => new FakeQuery([]),
    ]);
}

it('renders the events as one ordered list, in their order, the line and the markers hidden from assistive technology', function () {
    $h = RenderHarness::make();
    $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_timeline_block($h->presets->byHandle('timeline', 'one-side')->uid, [
        fl_rc_event('2016', 'The studio opens', '<p>Two designers and one client.</p>'),
        fl_rc_event('2019', 'Our first product'),
        fl_rc_event('2024', 'Forty people'),
    ])));
    $items = iterator_to_array($x->query('//ol/li'));

    expect($x->query('//ol')->length)->toBe(1)
        ->and(count($items))->toBe(3)
        ->and(array_map(static fn (DOMElement $li): string => trim((string) $x->query('./p', $li)->item(0)?->textContent), $items))->toBe(['2016', '2019', '2024'])
        ->and($x->query('//h3')->length)->toBe(3)
        ->and($x->query('//*[@aria-hidden="true"][not(*)][normalize-space()=""]')->length)->toBe(4)
        ->and($x->query('//ol/preceding-sibling::div[@aria-hidden="true"]')->length)->toBe(1);
});

it('renders no element for an event\'s empty field, and nothing at all without events', function () {
    $h = RenderHarness::make();
    $uid = $h->presets->byHandle('timeline', 'one-side')->uid;
    $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_timeline_block($uid, [fl_rc_event('2016')])));

    expect($x->query('//ol/li')->length)->toBe(1)
        ->and($x->query('//li//h3')->length)->toBe(0)
        ->and($x->query('//li//img')->length)->toBe(0)
        ->and($x->query('//li//a')->length)->toBe(0)
        ->and(fl_rd_dom((string) $h->engine->renderBlock(fl_rc_timeline_block($uid, [])))->query('//ol')->length)->toBe(0);
});

it('writes each title in the tag its preset gives it', function () {
    $html = (string) RenderHarness::make()->engine->renderPreset('timeline', null, ['mode' => 'preview', 'settings' => ['nodes' => ['title' => ['tag' => 'h4']]]]);

    expect(fl_rd_dom($html)->query('//li//h4')->length)->toBe(3)
        ->and(fl_rd_dom($html)->query('//li//h3')->length)->toBe(0);
});

it('alternates Alternating\'s events from md: an even item\'s side and alignment, and its marker on the line at its other edge', function () {
    $h = RenderHarness::make();
    $x = fl_rd_dom((string) $h->engine->renderPreset('timeline', $h->presets->byHandle('timeline', 'alternating'), ['mode' => 'preview']));
    $classes = static fn (string $xpath): array => explode(' ', (string) $x->query($xpath)->item(0)?->getAttribute('class'));

    expect($classes('//ol/li'))->toContain('group/item', 'md:w-1/2', 'md:even:ml-auto', 'md:text-right', 'md:even:text-left')
        ->and($classes('//ol/li/span'))->toContain('md:right-0', 'md:group-even/item:left-0', 'md:group-even/item:right-auto')
        ->and($classes('//ol/preceding-sibling::div'))->toContain('md:left-1/2');
});
