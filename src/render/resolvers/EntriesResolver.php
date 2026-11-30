<?php

namespace celo4ever\fieldslibrary\render\resolvers;

use celo4ever\fieldslibrary\render\ListResolver;
use celo4ever\fieldslibrary\render\SiteReader;

// The named resolver 'entries' (P3-CONTRACTS §3.2; RI §7):
//   fl_entries_mode ? fl_entries_manual.all() : craft.entries().section(fl_entries_source).limit(fl_entries_limit ?? 6).all()
// with the N13 fixes:
// - a null or empty source returns [], never every entry (nested Matrix entries included);
// - the limit is the Dropdown's numeric value, falling back to 6 when it is empty or not a positive
//   number, so an empty selection never means no limit;
// - the items' fl_image (and the list's own eager paths) are eager-loaded.
// Order stays Craft's default (postDate DESC, id DESC).
/** @internal */
final class EntriesResolver implements ListResolver
{
    public const MODE_FIELD = 'fl_entries_mode';
    public const MANUAL_FIELD = 'fl_entries_manual';
    public const LIMIT_FIELD = 'fl_entries_limit';
    public const IMAGE_FIELD = 'fl_image';
    public const DEFAULT_LIMIT = 6;

    // Pre:  $query runs the section query: fn(string $sectionHandle, int $limit, array $with): list<object>
    // Post: the resolver is ready
    public function __construct(private readonly \Closure $query)
    {
    }

    // Pre:  as ListResolver::resolve(); $prop['source'] names the source-section field
    // Post: returns the manual entries when the block's mode switch is on, else the latest entries of the
    //       source section (none without a source), at most limit() of them
    public function resolve(SiteReader $reader, object $source, array $prop, array $with): array
    {
        $with = array_values(array_unique([self::IMAGE_FIELD, ...$with]));
        if ($reader->attribute($source, self::MODE_FIELD)) {
            return $reader->all($reader->attribute($source, self::MANUAL_FIELD), $with);
        }
        $handle = self::sectionHandle(is_string($prop['source'] ?? null) ? $reader->read($source, $prop['source']) : null);
        if ($handle === null) {
            return [];
        }

        return array_values(($this->query)($handle, self::limit($reader->attribute($source, self::LIMIT_FIELD)), $with));
    }

    // Pre:  $value is the source field's value: a section handle string (or Stringable), or null
    // Post: returns the trimmed handle, or null when it is empty
    public static function sectionHandle(mixed $value): ?string
    {
        if (!(is_string($value) || $value instanceof \Stringable)) {
            return null;
        }
        $handle = trim((string) $value);

        return $handle === '' ? null : $handle;
    }

    // Pre:  $value is the limit Dropdown's value (SingleOptionFieldData, whose string is the selected
    //       value), a number, or null
    // Post: returns it as a positive int, or DEFAULT_LIMIT when it is empty or not a positive integer
    public static function limit(mixed $value): int
    {
        $text = is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';

        return ctype_digit($text) && (int) $text > 0 ? (int) $text : self::DEFAULT_LIMIT;
    }
}
