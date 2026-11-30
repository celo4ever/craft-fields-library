<?php

namespace celo4ever\fieldslibrary\templates;

/**
 * The slot a linked page's block fills (docs/specs/PAGE-TEMPLATES.md §4.6). Its preset field holds
 * 'template:<template uid>:<slot id>' instead of a preset uid, so the value travels with the block through drafts,
 * revisions and copies, and the block draws its slot's preset, read from the template with no query.
 *
 * @internal
 */
final class TemplateSlots
{
    public const PREFIX = 'template:';

    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /** @var array<string, Template|null> templates read, misses included */
    private array $read = [];

    // Pre:  $template(uid) returns the stored template holding uid, or null
    // Post: nothing is read until a value is resolved
    public function __construct(private readonly \Closure $template)
    {
    }

    // Pre:  $template and $slot are uuids
    // Post: returns the value a block filling $slot of $template holds in its preset field
    public static function ref(string $template, string $slot): string
    {
        return self::PREFIX . $template . ':' . $slot;
    }

    // Pre:  none
    // Post: returns {template, slot} of a slot value; null for anything else (a preset uid included)
    public static function parse(mixed $value): ?array
    {
        if (!is_string($value) || preg_match('/^template:(' . self::UUID . '):(' . self::UUID . ')$/iD', $value, $m) !== 1) {
            return null;
        }

        return ['template' => $m[1], 'slot' => $m[2]];
    }

    // Pre:  none
    // Post: returns the stored template $uid (each read once per instance), or null
    public function template(string $uid): ?Template
    {
        if (!array_key_exists($uid, $this->read)) {
            $this->read[$uid] = ($this->template)($uid);
        }

        return $this->read[$uid];
    }

    // Pre:  none
    // Post: returns the preset a preset field's value draws: its slot's preset for a slot value (null when the template
    //       or the slot is gone, so the block draws its component's default), else the value itself
    public function presetOf(mixed $value): mixed
    {
        $ref = self::parse($value);
        if ($ref === null) {
            return $value;
        }

        return $this->template($ref['template'])?->slot($ref['slot'])['preset'] ?? null;
    }
}
