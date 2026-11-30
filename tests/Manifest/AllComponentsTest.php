<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\manifest\SubProps;

require_once __DIR__ . '/support.php';

// The checks every shipped component must pass (docs/specs/P2-CONTRACTS.md §5), run over every directory in
// src/components, so a wave-2 component is covered as soon as its component.php exists.

// Pre:  none
// Post: returns the handles of the shipped components as a Pest dataset
function fl_act_handles(): array
{
    $handles = fl_mf_library()->handles();

    return $handles === [] ? ['(none)'] : array_combine($handles, $handles);
}

describe('every component', function () {
    it('is one of the contract components and loads', function (string $handle) {
        $component = fl_mf_library()->get($handle);

        expect(FL_MF_HANDLES)->toContain($handle)
            ->and($component)->toBeInstanceOf(ComponentDefinition::class)
            ->and($component->handle())->toBe($handle);
    })->with(fl_act_handles());

    it('gives every node a non-empty set of allowed groups', function (string $handle) {
        $component = fl_mf_library()->get($handle);
        foreach ($component->variantNames() as $variant) {
            foreach ($component->nodes($variant) as $node) {
                expect($node['allowedGroups'])->not->toBe([], "{$handle}/{$variant}: {$node['id']}");
            }
        }
    })->with(fl_act_handles());

    it('gives every prop a placeholder, a sample or (a sub-prop) a value in its list placeholder, but an animation, which no preset previews', function (string $handle) {
        $props = fl_mf_library()->get($handle)->props();
        foreach ($props as $key => $prop) {
            $covered = $prop['type'] === 'animation' || $prop['placeholder'] !== null || $prop['sample'] !== null || SubProps::hasItemPlaceholder($key, $props);
            expect($covered)->toBeTrue("{$handle}: prop {$key}");
        }
    })->with(fl_act_handles());

    it('references only contract components', function (string $handle) {
        $component = fl_mf_library()->get($handle);
        $referenced = array_column($component->refs(), 'component');
        foreach ($component->variantNames() as $variant) {
            foreach ($component->nodes($variant) as $node) {
                $referenced = [...$referenced, ...($node['styleRef'] ?? [])];
            }
        }

        expect(array_values(array_diff($referenced, FL_MF_HANDLES)))->toBe([]);
    })->with(fl_act_handles());

    it('canonicalizes empty settings', function (string $handle) {
        $component = fl_mf_library()->get($handle);
        foreach ($component->variantNames() as $variant) {
            $result = SettingsValidator::validate($component, $variant, [], fl_mf_registry());
            expect($result->errors())->toBe([])
                ->and($result->normalized()['toggles'])->toBe($component->toggleDefaults());
        }
    })->with(fl_act_handles());
});

