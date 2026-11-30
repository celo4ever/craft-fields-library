<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The Countdown template (src/components/countdown/templates/default.twig, docs/specs/COUNTDOWN.md): the runtime's hooks
// (resources/runtime/HOOKS.md §16), the time left the server draws at render time (the harness's fixed clock,
// 2026-11-26T10:00:00Z), its pause control (WCAG 2.2.2) and the state of a countdown already ended.

// Pre:  $ends is the block's «Ends at»; $endedText its message
// Post: returns an fl_countdown_module block on the Boxes preset
function fl_rc_countdown_block(?DateTimeInterface $ends, ?string $endedText = null): FakeElement
{
    return new FakeElement(93, 'fl_countdown_module', [
        'fl_countdown_dropdown' => RenderHarness::make()->presets->byHandle('countdown', 'boxes')->uid,
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Winter sale')])]),
        'fl_date_time' => $ends,
        'endedText' => $endedText,
        'fl_link' => null,
    ]);
}

it('marks the block for the runtime with its end in UTC, and draws the time left at render time in a timer', function () {
    $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_countdown_block(new DateTimeImmutable('2026-11-29T17:05:09Z'))));
    $block = $x->query('//*[@data-fl-countdown]')->item(0);
    $numbers = [];
    foreach ($x->query('//*[@data-fl-countdown-unit]') as $unit) {
        $numbers[$unit->getAttribute('data-fl-countdown-unit')] = $unit->textContent;
    }

    expect($block?->getAttribute('data-fl-countdown-end'))->toBe('2026-11-29T17:05:09Z')
        ->and($block?->hasAttribute('data-fl-ended'))->toBeFalse()
        ->and($numbers)->toBe(['days' => '3', 'hours' => '07', 'minutes' => '05', 'seconds' => '09'])
        ->and($x->query('//*[@role="timer"]//*[@data-fl-countdown-unit]')->length)->toBe(4)
        ->and(array_map(static fn (DOMNode $label): string => trim($label->textContent), iterator_to_array($x->query('//*[@data-fl-countdown-unit]/following-sibling::span'))))->toBe(['Days', 'Hours', 'Minutes', 'Seconds']);
});

it('renders its pause control hidden, named and unpressed, for the runtime to show', function () {
    $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_countdown_block(new DateTimeImmutable('2026-11-29T17:05:09Z'))));
    $control = $x->query('//button[@data-fl-countdown-control]')->item(0);

    expect($control?->getAttribute('aria-label'))->toBe('Pause countdown')
        ->and($control?->getAttribute('aria-pressed'))->toBe('false')
        ->and($control?->hasAttribute('hidden'))->toBeTrue()
        ->and($x->query('//*[@data-fl-marquee-control]')->length)->toBe(0);
});

it('marks a countdown already ended when the page renders, with zero left and no pause control', function () {
    $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_countdown_block(new DateTimeImmutable('2020-01-01T00:00:00Z'), 'The sale has ended.')));

    expect($x->query('//*[@data-fl-countdown]')->item(0)?->hasAttribute('data-fl-ended'))->toBeTrue()
        ->and(trim((string) $x->query('//*[@data-fl-countdown-unit="days"]')->item(0)?->textContent))->toBe('0')
        ->and($x->query('//button[@data-fl-countdown-control]')->length)->toBe(0)
        ->and(trim((string) $x->query('//p')->item(0)?->textContent))->toBe('The sale has ended.');
});

it('renders its message only when it has one, and no runtime hook without an end', function () {
    $h = RenderHarness::make();
    $noMessage = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_countdown_block(new DateTimeImmutable('2026-11-29T17:05:09Z'))));
    $noEnd = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_countdown_block(null)));

    expect($noMessage->query('//p')->length)->toBe(0)
        ->and($noEnd->query('//*[@data-fl-countdown]')->length)->toBe(0)
        ->and($noEnd->query('//*[@data-fl-countdown-end]')->length)->toBe(0);
});
