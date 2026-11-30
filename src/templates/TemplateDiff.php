<?php

namespace celo4ever\fieldslibrary\templates;

/**
 * What a template's new version asks of the pages that follow it (docs/specs/PAGE-TEMPLATES.md §4.6, phase B2): the slots
 * whose blocks go, and the shape the pages take. A slot that changes what it is (a block moved to another Section, on
 * another component, or an id turned from a Section into a block or back) is removed and added, since its block cannot
 * keep its content across the change. Pure, so the save guard and the Project Config handler share it.
 *
 * @internal
 */
final class TemplateDiff
{
    // Pre:  $old and $new are two versions of one template
    // Post: returns {changes (whether the pages change: the slots or their order, not presets alone), removed (the ids of
    //       $old's slots whose blocks go, in $old's order, a Section's before its blocks), shape (LinkCheck::shape($new))}
    public static function of(Template $old, Template $new): array
    {
        $sections = [];
        $modules = [];
        foreach ($new->sections as $section) {
            $sections[$section['id']] = true;
            foreach ($section['modules'] as $module) {
                $modules[$module['id']] = [$section['id'], $module['component']];
            }
        }
        $removed = [];
        foreach ($old->sections as $section) {
            if (!isset($sections[$section['id']])) {
                $removed[] = $section['id'];
            }
            foreach ($section['modules'] as $module) {
                if (($modules[$module['id']] ?? null) !== [$section['id'], $module['component']]) {
                    $removed[] = $module['id'];
                }
            }
        }

        return ['changes' => LinkCheck::shape($old) !== LinkCheck::shape($new), 'removed' => $removed, 'shape' => LinkCheck::shape($new)];
    }
}
