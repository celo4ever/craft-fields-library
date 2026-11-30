<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;

/**
 * A small inline control registry for the preset tests: five groups (one responsive, two with a hover
 * state), the sections the manifest loader defaults toggles and options to, and the profiles the test
 * manifests' tags resolve to.
 */
final class TestRegistry
{
    private static ?Registry $registry = null;

    // Pre:  none
    // Post: returns the registry, built once
    public static function get(): Registry
    {
        return self::$registry ??= RegistryBuilder::build([
            'groups' => [
                'fontWeight' => [
                    'label' => 'Font weight', 'section' => 'typography', 'widget' => 'segmented',
                    'values' => [['value' => 'normal', 'class' => 'font-normal'], ['value' => 'bold', 'class' => 'font-bold']],
                ],
                'textColor' => [
                    'label' => 'Text color', 'section' => 'color', 'widget' => 'colorDots', 'states' => ['hover'], 'appearance' => true,
                    'values' => [['value' => 'white', 'class' => 'text-white'], ['value' => 'black', 'class' => 'text-black']],
                ],
                'padding' => [
                    'label' => 'Padding', 'section' => 'spacing', 'widget' => 'segmented', 'responsive' => true,
                    'values' => [['value' => '0', 'class' => 'p-0'], ['value' => '4', 'class' => 'p-4'], ['value' => '8', 'class' => 'p-8']],
                ],
                'display' => [
                    'label' => 'Display', 'section' => 'layout', 'widget' => 'segmented', 'responsive' => true,
                    'values' => [['value' => 'block', 'class' => 'block'], ['value' => 'flex', 'class' => 'flex'], ['value' => 'hidden', 'class' => 'hidden']],
                ],
                'bgColor' => [
                    'label' => 'Background', 'section' => 'background', 'widget' => 'colorDots', 'states' => ['hover'], 'appearance' => true,
                    'values' => [['value' => 'white', 'class' => 'bg-white'], ['value' => 'black', 'class' => 'bg-black']],
                ],
            ],
            'sections' => [
                ['id' => 'typography', 'label' => 'Typography', 'icon' => ''],
                ['id' => 'color', 'label' => 'Color', 'icon' => ''],
                ['id' => 'spacing', 'label' => 'Spacing', 'icon' => ''],
                ['id' => 'layout', 'label' => 'Layout', 'icon' => ''],
                ['id' => 'background', 'label' => 'Background', 'icon' => ''],
                ['id' => 'visibility', 'label' => 'Visibility', 'icon' => ''],
                ['id' => 'default', 'label' => 'Default', 'icon' => ''],
            ],
            'breakpoints' => [
                ['key' => 'base', 'prefix' => '', 'label' => 'Mobile'],
                ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet'],
                ['key' => 'lg', 'prefix' => 'lg:', 'label' => 'Desktop'],
            ],
            'states' => [['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']],
            'profiles' => [
                'tag:div' => ['display', 'padding', 'bgColor'],
                'tag:section' => ['display', 'padding', 'bgColor'],
                'tag:h2' => ['fontWeight', 'textColor', 'padding'],
                'tag:span' => ['textColor', 'fontWeight'],
                'button' => ['textColor', 'bgColor', 'padding', 'fontWeight'],
            ],
            'system' => ['bgImage' => 'bg-image', 'bgHoverImage' => 'hover:bg-image', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
        ], []);
    }
}
