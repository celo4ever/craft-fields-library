<?php

namespace celo4ever\fieldslibrary\templates;

/**
 * The lock on a linked page's values (docs/specs/PAGE-TEMPLATES.md §4.6): a block's slot value and a page's Template value
 * change only through the plugin's page actions (services\PageLinks, which run under during()) or Craft's own copies
 * (drafts, revisions, «Save as new», other sites), whatever a request sends.
 *
 * @internal
 */
final class LinkLock
{
    private static int $acting = 0;

    // Pre:  none
    // Post: runs $action with the lock open, and returns its result; the lock closes again however it ends
    public static function during(\Closure $action): mixed
    {
        self::$acting++;
        try {
            return $action();
        } finally {
            self::$acting--;
        }
    }

    // Pre:  none
    // Post: returns whether a page action runs now
    public static function acting(): bool
    {
        return self::$acting > 0;
    }

    // Pre:  $new is a preset field's value as a save would write it; $stored the value stored before (null for a new
    //       block); $copy says whether Craft is copying the block
    // Post: returns the value the save keeps: $new during a page action or a copy; else a stored slot value stays, and a
    //       slot value set by hand gives way to the stored value
    public static function presetValue(mixed $new, mixed $stored, bool $copy): mixed
    {
        if (self::acting() || $copy) {
            return $new;
        }
        if (TemplateSlots::parse($stored) !== null || TemplateSlots::parse($new) !== null) {
            return $stored;
        }

        return $new;
    }

    // Pre:  as presetValue(), for a page's Template value
    // Post: returns $new during a page action or a copy, else the stored value
    public static function templateValue(mixed $new, mixed $stored, bool $copy): mixed
    {
        return self::acting() || $copy ? $new : $stored;
    }
}
