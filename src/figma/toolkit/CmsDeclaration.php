<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * What a Figma component declares to the CMS in its description (docs/figma/DESIGN-CONTRACT.md C5, C11, C15): a line
 * `CMS: <role>` of its own, read case-insensitively. A component set's description declares it for every variant
 * of the set; a standalone component's, for itself. It is the one reader of those lines, for every module, so a
 * role is written and read the same way everywhere. Pure.
 *
 * @internal
 */
final class CmsDeclaration
{
    // A section every page shows (the header, the footer): a global set (C11).
    public const GLOBAL = 'global';

    // A button or a link component (C5): its instances take the style preset of their variant.
    public const BUTTON = 'button';

    public const LINK = 'link';

    // A component named like a button or a link that is not one, such as a card «Card / CTA» (C5): its instances are
    // containers, walked like a frame. Without it, such a name stops the plan until the design says which it is.
    public const CONTAINER = 'container';

    // An icon component (C15): its instances draw it as an inline SVG of the template, in their colour.
    public const ICON = 'icon';

    // A header that scrolls (C19) hides while the page scrolls down, and shows again as it scrolls up.
    public const HIDE_ON_SCROLL = 'hide-on-scroll';
    // A global laid over the page's first section (C21), a transparent header over a hero: in the set's description
    // for every style, in a variant's for that variant's style.
    public const OVERLAY = 'overlay';

    // A site language switcher whose items become dynamic hreflang links (fl.languageLinks()).
    public const LANGUAGE_SWITCHER = 'language-switcher';

    private const LINE = '/^[ \t]*cms[ \t]*:[ \t]*([a-z][a-z0-9-]*)[ \t]*\r?$/mi';

    // Pre:  $description is a Figma description, or null
    // Post: returns the roles its lines declare, each line `CMS: <role>` alone, in lower case, once each, in order
    public static function roles(?string $description): array
    {
        preg_match_all(self::LINE, (string) $description, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    // Pre:  as roles(); $role is one of this class's roles
    // Post: returns whether $description declares $role
    public static function declares(?string $description, string $role): bool
    {
        return in_array($role, self::roles($description), true);
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $componentId a component id of it
    // Post: returns whether the component declares $role in its own description, or in its set's when it is a variant
    public static function componentDeclares(array $snapshot, string $componentId, string $role): bool
    {
        $component = $snapshot['components'][$componentId] ?? null;
        if (!is_array($component)) {
            return false;
        }
        $set = is_string($component['set'] ?? null) ? ($snapshot['componentSets'][$component['set']] ?? null) : null;

        return self::declares(is_array($set) ? ($set['description'] ?? null) : ($component['description'] ?? null), $role);
    }

    // Pre:  as roles()
    // Post: returns the first of BUTTON and LINK that $description declares, or null when it declares neither
    public static function buttonRole(?string $description): ?string
    {
        foreach (self::roles($description) as $role) {
            if ($role === self::BUTTON || $role === self::LINK) {
                return $role;
            }
        }

        return null;
    }
}
