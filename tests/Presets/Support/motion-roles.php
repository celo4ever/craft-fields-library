<?php

// The motion system's roles in the shipped presets (docs/specs/MOTION-SYSTEM.md §4): which node of each component plays
// the headline, a picture, a block, a list item or a menu link, set wherever the component's variant has the node.
// tests/Render/MotionRolesTest.php holds the shipped files to this table; the tests that replay how a stored preset
// reaches the current shipped one apply it as presets/install updates an unmodified preset.

const FL_ROLES = [
    'hero' => ['heading.title' => ['entranceRole', 'headline'], 'image' => ['entranceRole', 'media']],
    'hero-carousel' => ['heading.title' => ['entranceRole', 'headline']],
    'content' => ['image' => ['entranceRole', 'media']],
    'feature' => ['heading' => ['entranceRole', 'block'], 'image' => ['entranceRole', 'media'], 'item' => ['hoverRole', 'item']],
    'entries' => ['heading' => ['entranceRole', 'block'], 'image' => ['entranceRole', 'media'], 'featuredImage' => ['entranceRole', 'media'], 'item' => ['hoverRole', 'item']],
    'tabs' => ['heading' => ['entranceRole', 'block'], 'media' => ['entranceRole', 'media']],
    'timeline' => ['heading' => ['entranceRole', 'block'], 'card' => ['entranceRole', 'block'], 'media' => ['entranceRole', 'media'], 'event' => ['hoverRole', 'item']],
    'cta' => ['card' => ['entranceRole', 'block'], 'image' => ['entranceRole', 'media']],
    'pricing' => ['heading' => ['entranceRole', 'block'], 'card' => ['hoverRole', 'item'], 'featuredCard' => ['hoverRole', 'item']],
    'toc' => ['heading' => ['entranceRole', 'block'], 'item' => ['hoverRole', 'item']],
    'nav' => ['link' => ['hoverRole', 'nav-link'], 'dropdown' => ['hoverRole', 'nav-link'], 'dropdownHeaderLink' => ['hoverRole', 'nav-link']],
    'brands' => ['heading' => ['entranceRole', 'block']],
    'carousel' => ['heading' => ['entranceRole', 'block']],
    'columns' => ['heading' => ['entranceRole', 'block']],
    'countdown' => ['heading' => ['entranceRole', 'block']],
    'faqs' => ['heading' => ['entranceRole', 'block']],
    'form' => ['heading' => ['entranceRole', 'block']],
    'section' => ['heading' => ['entranceRole', 'block']],
    'testimonials' => ['heading' => ['entranceRole', 'block']],
];

// Pre:  $component and $variant name a shipped component's variant; $settings are a preset's settings of it
// Post: returns them with the roles FL_ROLES gives $component, on each node the variant has
function fl_roles_apply(string $component, string $variant, array $settings): array
{
    static $manifests = null;
    $manifests ??= json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/schemas/manifests.json'), true)['components'];
    $ids = [];
    $walk = static function (array $tree) use (&$walk, &$ids): void {
        foreach ($tree as $node) {
            $ids[] = $node['id'];
            $walk($node['children'] ?? []);
        }
    };
    $walk($manifests[$component]['variants'][$variant]['nodes'] ?? []);
    foreach (FL_ROLES[$component] ?? [] as $id => [$group, $value]) {
        if (in_array($id, $ids, true)) {
            $settings['nodes'][$id]['style'][$group] = $value;
        }
    }

    return $settings;
}
