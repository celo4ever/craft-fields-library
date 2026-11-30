<?php

namespace celo4ever\fieldslibrary\social;

/**
 * The social networks a social link chooses: the options of the Company global's «Network» (fl_social_network) and the
 * icon a footer draws for each, in currentColor so the preset colours it. The list and the drawings are
 * src/social/networks.json, built from bootstrap-icons by scripts/build-social-icons.mjs. A link whose network is
 * «Other» (an empty value) shows the icon uploaded beside it.
 *
 * @internal
 */
final class Networks
{
    public const OTHER = ['label' => 'Other — upload its icon', 'value' => ''];

    /** @var array<string, array{0: string, 1: string, 2: string}>|null slug => [label, viewBox, drawing] */
    private static ?array $networks = null;

    // Pre:  none
    // Post: returns the field's options, [{label, value}]: OTHER first, then each network in the file's order
    public static function options(): array
    {
        $options = [self::OTHER];
        foreach (self::all() as $slug => [$label]) {
            $options[] = ['label' => $label, 'value' => $slug];
        }

        return $options;
    }

    // Pre:  none
    // Post: returns {label, icon} of the network $slug names, its icon an inline <svg> in currentColor, hidden from
    //       assistive technology, which takes the classes of the node that draws it (fl.svg()); null for an empty,
    //       unknown or non-string value
    public static function get(mixed $slug): ?array
    {
        $network = is_string($slug) ? (self::all()[$slug] ?? null) : null;
        if ($network === null) {
            return null;
        }
        [$label, $viewBox, $drawing] = $network;
        $viewBox = htmlspecialchars($viewBox, ENT_QUOTES);

        return ['label' => $label, 'icon' => "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"{$viewBox}\" fill=\"currentColor\" aria-hidden=\"true\" focusable=\"false\">{$drawing}</svg>"];
    }

    // Pre:  src/social/networks.json exists
    // Post: returns slug => [label, viewBox, drawing], read once per request
    private static function all(): array
    {
        return self::$networks ??= json_decode((string) file_get_contents(__DIR__ . '/networks.json'), true, 512, JSON_THROW_ON_ERROR)['networks'];
    }
}
