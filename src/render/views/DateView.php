<?php

namespace celo4ever\fieldslibrary\render\views;

use DateTimeImmutable;

// A resolved 'date' prop (docs/specs/COUNTDOWN.md): a moment, such as when a Countdown reaches zero. The runtime reads it as
// an ISO time in UTC (resources/runtime/HOOKS.md §16) and counts from the visitor's clock; the server draws the time left
// at render time, so a page without the runtime, or before it starts, reads close to right.
/** @internal */
final class DateView
{
    // Pre:  $at and $now are moments
    // Post: the view of $at, counted from $now
    private function __construct(
        private readonly DateTimeImmutable $at,
        private readonly DateTimeImmutable $now,
    ) {
    }

    // Pre:  $now is the render time, the current one when null
    // Post: returns the view of $value, a Date field's value; null when it holds no moment
    public static function site(mixed $value, ?\DateTimeInterface $now = null): ?self
    {
        return $value instanceof \DateTimeInterface ? new self(DateTimeImmutable::createFromInterface($value), self::now($now)) : null;
    }

    // Pre:  $now is the render time, the current one when null
    // Post: returns the view of $value, a placeholder: a time from now ('+3 days 7 hours') or a moment (an ISO time);
    //       null when it is neither
    public static function fromPlaceholder(mixed $value, ?\DateTimeInterface $now = null): ?self
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $from = self::now($now);
        try {
            $at = str_starts_with(trim($value), '+') ? $from->modify(trim($value)) : new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        return new self($at, $from);
    }

    // Pre:  none
    // Post: returns the moment in UTC as an ISO 8601 time to the second ('2026-12-01T11:30:00Z')
    public function iso(): string
    {
        return $this->at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    // Pre:  none
    // Post: returns whether the moment has come at render time
    public function ended(): bool
    {
        return $this->at <= $this->now;
    }

    // Pre:  $days is false when a preset hides the days unit
    // Post: returns the time left at render time, ['days', 'hours', 'minutes', 'seconds'] => digits: the days as they
    //       are, the others padded to two, the hours every hour left when $days is false; zero in every unit once it has
    //       ended
    public function parts(bool $days = true): array
    {
        $left = max(0, $this->at->getTimestamp() - $this->now->getTimestamp());

        return [
            'days' => (string) intdiv($left, 86400),
            'hours' => sprintf('%02d', $days ? intdiv($left % 86400, 3600) : intdiv($left, 3600)),
            'minutes' => sprintf('%02d', intdiv($left % 3600, 60)),
            'seconds' => sprintf('%02d', $left % 60),
        ];
    }

    // Pre:  none
    // Post: returns $now as an immutable moment, the current one when null
    private static function now(?\DateTimeInterface $now): DateTimeImmutable
    {
        return $now === null ? new DateTimeImmutable('now', new \DateTimeZone('UTC')) : DateTimeImmutable::createFromInterface($now);
    }
}
