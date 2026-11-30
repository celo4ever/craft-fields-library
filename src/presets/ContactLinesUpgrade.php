<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.17.0 footer contact lines: the contact gained the company's email and address beside its phone, and a stored
 * footer preset that styles its phone (Split with image's) takes the 2.17.0 shipped look for them: the email a step
 * below the phone, the address in body text. A line shows only with content, so a page draws as before until the
 * company has an email or an address. Only the 2.17.0 migration applies it, once: it acts on nodes the settings do not
 * hold, and the canonical form drops a node a preset shows with no other value. The table is frozen.
 *
 * @internal
 */
final class ContactLinesUpgrade
{
    // node id => the settings a footer that styles its phone gives it
    public const LINES = [
        'email' => ['style' => ['textStyle' => 'body-md', 'fontWeight' => 'medium', 'textColor' => 'ink-strong', 'marginTop' => 'sm']],
        'address' => ['style' => ['textStyle' => 'body-sm', 'textColor' => 'ink-muted']],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each LINES node it does not set, after its phone, when it is a footer without form
    //       that sets its phone; null otherwise, or when it sets them all
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        if ($component !== 'footer' || $variant !== 'default' || !isset($nodes['phone'])) {
            return null;
        }
        $missing = array_diff_key(self::LINES, $nodes);
        if ($missing === []) {
            return null;
        }
        $ordered = [];
        foreach ($nodes as $id => $node) {
            $ordered[$id] = $node;
            if ($id === 'phone') {
                $ordered += $missing;
            }
        }
        $settings['nodes'] = $ordered;

        return $settings;
    }
}
