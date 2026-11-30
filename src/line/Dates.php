<?php

namespace celo4ever\fieldslibrary\line;

/**
 * The line's dates as its payloads give them: a stored DB datetime (UTC) as ISO 8601, as the preset reviews give
 * theirs (services\Reviews::payload()); and a date Figma gives, ISO 8601, as a DB datetime.
 *
 * @internal
 */
final class Dates
{
    // Pre:  none
    // Post: returns a DB datetime (UTC) as 'Y-m-d\TH:i:sP' in UTC, or null for an empty or unreadable value
    public static function iso(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
        } catch (\Exception) {
            return null;
        }
    }

    // Pre:  none
    // Post: returns a date and time (ISO 8601, as Figma gives one; UTC without an offset) as a DB datetime,
    //       'Y-m-d H:i:s' in UTC, or null for an empty or unreadable value
    public static function db(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }
}
