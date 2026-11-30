<?php

use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\render\editor\ManifestExporter;

// The CP sidebar's icons (src/templates/presets/_sidebar.twig, PresetsCpController::sidebarIcons()): Craft draws a system
// icon by its name from its solid set (Cp::iconSvg()), so every name the plugin gives must be one of its files, or the
// sidebar shows a blank where the icon goes.

// Pre:  none
// Post: returns whether $name is a Craft system icon Cp::iconSvg() draws by name: a file of its solid set or of its
//       custom icons
function fl_ci_exists(string $name): bool
{
    $icons = dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/icons';

    return is_file("{$icons}/solid/{$name}.svg") || is_file("{$icons}/custom-icons/{$name}.svg");
}

it('gives every library component and every layer variant a Craft icon that Craft draws', function () {
    $library = ManifestExporter::library(dirname(__DIR__, 2));

    foreach ($library->all() as $definition) {
        expect($definition->cpIcon())->not->toBeNull($definition->handle())
            ->and(fl_ci_exists((string) $definition->cpIcon()))->toBeTrue("{$definition->handle()}: {$definition->cpIcon()}");
        foreach ($definition->variantNames() as $variant) {
            $icon = $definition->variant((string) $variant)['cpIcon'] ?? null;
            if ($definition->isLayer((string) $variant)) {
                expect($icon)->not->toBeNull("{$definition->handle()}/{$variant}")
                    ->and(fl_ci_exists((string) $icon))->toBeTrue("{$definition->handle()}/{$variant}: {$icon}");
            }
        }
    }
});

it('falls back to a category icon, and draws its own, Craft draws too', function () {
    foreach ([...ComponentDefinition::CATEGORY_ICONS, PresetsCpController::ALL_ICON, 'angle-down'] as $name) {
        expect(fl_ci_exists($name))->toBeTrue($name);
    }
    expect(is_file(dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/icons/brands/figma.svg'))->toBeTrue()
        ->and(PresetsCpController::FIGMA_ICON)->toBe('@app/icons/brands/figma.svg');
});
