<?php

use celo4ever\fieldslibrary\render\views\DateView;

// A resolved 'date' prop (docs/specs/COUNTDOWN.md): the moment a Countdown reaches zero, as the runtime reads it (an ISO
// time in UTC) and as the server draws it at render time (the days, hours, minutes and seconds left).

const FL_DV_NOW = '2026-11-26T10:00:00Z';

// Pre:  none
// Post: returns the fixed render time the tests count from
function fl_dv_now(): DateTimeImmutable
{
    return new DateTimeImmutable(FL_DV_NOW);
}

it('reads a Date field\'s value as its moment in UTC, and nothing without one', function () {
    $view = DateView::site(new DateTime('2026-12-01 12:30:00', new DateTimeZone('Europe/Madrid')), fl_dv_now());

    expect($view?->iso())->toBe('2026-12-01T11:30:00Z')
        ->and(DateView::site(null, fl_dv_now()))->toBeNull()
        ->and(DateView::site('2026-12-01', fl_dv_now()))->toBeNull();
});

it('gives the days left and the hours, minutes and seconds padded to two digits, at render time', function () {
    $view = DateView::site(new DateTimeImmutable('2026-11-29T17:05:09Z'), fl_dv_now());

    expect($view?->parts())->toBe(['days' => '3', 'hours' => '07', 'minutes' => '05', 'seconds' => '09'])
        ->and($view?->ended())->toBeFalse()
        ->and(DateView::site(new DateTimeImmutable('2027-03-06T10:00:00Z'), fl_dv_now())?->parts()['days'])->toBe('100');
});

it('counts every hour left in the hours where a preset hides the days (launch decision 12)', function () {
    $view = DateView::site(new DateTimeImmutable('2026-11-29T17:05:09Z'), fl_dv_now());

    expect($view?->parts(false))->toBe(['days' => '3', 'hours' => '79', 'minutes' => '05', 'seconds' => '09'])
        ->and(DateView::site(new DateTimeImmutable('2026-11-26T12:30:00Z'), fl_dv_now())?->parts(false)['hours'])->toBe('02');
});

it('has ended once its moment has come, and then shows zero in every unit', function () {
    foreach (['2026-11-26T10:00:00Z', '2020-01-01T00:00:00Z'] as $at) {
        $view = DateView::site(new DateTimeImmutable($at), fl_dv_now());

        expect($view?->ended())->toBeTrue($at)
            ->and($view?->parts())->toBe(['days' => '0', 'hours' => '00', 'minutes' => '00', 'seconds' => '00']);
    }
});

it('reads a placeholder as a time from now, so the preview always counts down, or as a moment', function () {
    $relative = DateView::fromPlaceholder('+3 days 7 hours 25 minutes', fl_dv_now());

    expect($relative?->iso())->toBe('2026-11-29T17:25:00Z')
        ->and($relative?->ended())->toBeFalse()
        ->and(DateView::fromPlaceholder('2026-12-31T23:00:00Z', fl_dv_now())?->iso())->toBe('2026-12-31T23:00:00Z')
        ->and(DateView::fromPlaceholder('not a time', fl_dv_now()))->toBeNull()
        ->and(DateView::fromPlaceholder(null, fl_dv_now()))->toBeNull();
});
