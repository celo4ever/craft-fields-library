<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A node's values by breakpoint as the editor stores them (docs/figma/CONTRACTS.md §4, Responsive rules; I2): each
 * group's changes only, a group a wider version drops undone by its neutral value, a group the registry does not
 * make responsive kept at its base value, and the versions a node is missing from hidden (P8). Pure.
 *
 * @internal
 */
final class Responsive
{
    // The value that undoes a group at a wider breakpoint.
    public const RESET = [
        'gap' => '0', 'gapX' => '0', 'gapY' => '0',
        'paddingAll' => '0', 'paddingX' => '0', 'paddingY' => '0', 'paddingTop' => '0', 'paddingRight' => '0', 'paddingBottom' => '0', 'paddingLeft' => '0',
        'justifyContent' => 'start', 'flexWrap' => 'nowrap', 'imageWidth' => 'auto', 'imageHeight' => 'auto', 'textAlign' => 'left', 'textTransform' => 'none',
        'borderRadius' => 'none', 'bgColor' => 'transparent', 'opacity' => '100', 'containerDisplay' => 'block',
        'borderRadiusTopLeft' => 'none', 'borderRadiusTopRight' => 'none', 'borderRadiusBottomRight' => 'none', 'borderRadiusBottomLeft' => 'none',
        'outlineWidth' => 'none', 'outlineInset' => 'none',
        'borderWidth' => 'none', 'borderWidthY' => 'none', 'borderWidthX' => 'none', 'borderWidthTop' => 'none', 'borderWidthRight' => 'none', 'borderWidthBottom' => 'none', 'borderWidthLeft' => 'none',
        'stroke' => 'none', 'boxShadow' => 'none', 'blur' => 'none', 'backdropBlur' => 'none',
        'alignItems' => 'stretch', 'alignSelf' => 'auto', 'colSpan' => '1', 'spaceX' => '0', 'spaceY' => '0',
        'objectFit' => 'fill', 'flexGrow' => 'none', 'overflowX' => 'visible', 'aspectRatio' => 'auto', 'minWidth' => 'auto', 'maxWidth' => 'none', 'maxHeight' => 'none', 'minHeight' => 'auto',
        'textAlignY' => 'top', 'textWrap' => 'wrap', 'borderStyle' => 'solid', 'order' => 'none',
        // Where a node sits (Placement, P15).
        'position' => 'static', 'insetAll' => 'auto', 'top' => 'auto', 'right' => 'auto', 'bottom' => 'auto', 'left' => 'auto',
        'translateX' => '0', 'translateY' => '0', 'isolation' => 'auto', 'scaleX' => 'normal', 'scaleY' => 'normal',
    ];

    // Pre:  $registry is the registry the values belong to
    // Post: the merge reads each group's responsiveness from it
    public function __construct(private readonly Registry $registry)
    {
    }

    // Pre:  $values is bp => (group => value) for the breakpoints the node $id exists in; $breakpoints are the
    //       structure's version breakpoints in order; $issues the styles' issues
    // Post: returns group => value or {bp: value}, each group's changes only, with RESET where a wider breakpoint
    //       drops a group, but a side, axis or corner group whose broader group covers it there (covering()) takes
    //       that group's value, since CSS lets the narrower group beat it: one with no neutral value keeps its
    //       value there, the warning translate.responsive.no_reset
    //       unless it draws nothing there (inert()); a group the registry does not make responsive keeps its base
    //       value, the warning translate.responsive.fixed_group naming what it loses
    public function merge(array $values, array $breakpoints, string $id, Issues $issues): array
    {
        $groups = [];
        foreach ($values as $byGroup) {
            foreach (array_keys($byGroup) as $group) {
                $groups[$group] = true;
            }
        }
        $style = [];
        foreach (array_map('strval', array_keys($groups)) as $group) {
            $effective = null;
            $changes = [];
            foreach ($breakpoints as $bp) {
                if (!array_key_exists($bp, $values)) {
                    continue;
                }
                $value = $values[$bp][$group] ?? null;
                if ($value === null && $effective !== null) {
                    $value = $this->covering($group, $values[$bp]) ?? self::RESET[$group] ?? null;
                    if ($value === null) {
                        if (!self::inert($group, $values, $bp)) {
                            $issues->add('translate.responsive.no_reset', Issues::WARNING, $id, "{$group} is set below {$bp} but not at {$bp}, and the registry has no neutral value: it keeps {$effective}.", ['group' => $group, 'breakpoint' => $bp]);
                        }
                        continue;
                    }
                }
                if ($value === null || $value === $effective) {
                    continue;
                }
                $changes[$bp] = $value;
                $effective = $value;
            }
            $responsive = ($this->registry->group($group)['responsive'] ?? false) === true;
            // A node missing below its first version shows nothing there: its first value can be its base one.
            if (!$responsive && count($changes) === 1 && array_key_first($changes) === array_key_first($values)) {
                $changes = ['base' => reset($changes)];
            }
            if (!$responsive && $changes !== [] && array_keys($changes) !== ['base']) {
                $issues->add('translate.responsive.fixed_group', Issues::WARNING, $id, "{$group} is not responsive in the registry: " . (isset($changes['base']) ? "it keeps its base value {$changes['base']}" : 'it is left out') . ' and loses ' . json_encode(array_diff_key($changes, ['base' => true])) . '.', ['group' => $group, 'changes' => $changes]);
                $changes = isset($changes['base']) ? ['base' => $changes['base']] : [];
            }
            if ($changes !== []) {
                $style[$group] = array_keys($changes) === ['base'] ? $changes['base'] : $changes;
            }
        }

        return $style;
    }

    // Pre:  $atBp is a node's group => value at the breakpoint where $group is dropped
    // Post: returns the value of the broader group of $group's box-model domain that covers its side, axis or corner
    //       there (the side's axis, then every side or corner), when $group takes that value; null when $group is no
    //       side, axis or corner, or no broader group is set there
    private function covering(string $group, array $atBp): ?string
    {
        $box = $this->registry->group($group)['boxModel'] ?? null;
        if ($box === null || $box['slot'] === 'all') {
            return null;
        }
        $broader = match ($box['slot']) {
            'top', 'bottom' => ['y', 'all'],
            'left', 'right' => ['x', 'all'],
            default => ['all'],
        };
        foreach ($broader as $slot) {
            foreach ($atBp as $other => $value) {
                $otherBox = $this->registry->group((string) $other)['boxModel'] ?? null;
                if (is_string($value) && $otherBox === ['domain' => $box['domain'], 'slot' => $slot] && $this->registry->classFor($group, $value) !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    // Pre:  $values are a node's values by breakpoint, in breakpoint order; $bp is one of their keys
    // Post: returns whether a value of $group kept at $bp from a narrower breakpoint draws nothing there, so
    //       keeping it loses nothing: a grid's columns on a layout that is no grid there, a flex direction or
    //       wrap on a grid, a border colour on a version with no border width (every width group resets), an
    //       outline colour on one with no outline width, and shrink-0, since Figma never shrinks a child and one
    //       that fills at $bp sets its shrink again through flexGrow's flex shorthand, which a wider breakpoint's
    //       media query puts after it
    private static function inert(string $group, array $values, string $bp): bool
    {
        $display = $values[$bp]['containerDisplay'] ?? null;

        return match ($group) {
            'gridCols' => $display !== 'grid',
            'flexDirection', 'flexWrap' => $display === 'grid',
            'borderColor' => array_intersect_key($values[$bp], array_flip(Paint::BORDER_WIDTHS)) === [],
            'outlineColor' => !isset($values[$bp]['outlineWidth']),
            'flexShrink' => true,
            default => false,
        };
    }

    // Pre:  $present are the breakpoints of $breakpoints the node exists in
    // Post: returns the visibility value hiding it at the others (P8): 'hidden' or {bp: hidden|visible} changes
    public static function visibility(array $breakpoints, array $present): string|array
    {
        $effective = 'visible';
        $changes = [];
        foreach ($breakpoints as $bp) {
            $want = in_array($bp, $present, true) ? 'visible' : 'hidden';
            if ($want !== $effective) {
                $changes[$bp] = $want;
                $effective = $want;
            }
        }

        return $changes === ['base' => 'hidden'] ? 'hidden' : $changes;
    }
}
