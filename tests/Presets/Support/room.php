<?php

use celo4ever\fieldslibrary\controls\Compiler;

// Reading a node's rendered classes for the room a preset makes around a control: which breakpoint's utility applies at
// a width, a length in px, whether the node shows there, and how far a control's focus ring reaches past its box.
// BackgroundVideoRoomTest and CarouselDotsRoomTest read them alike.

const FL_ROOM_BREAKPOINTS = ['', 'sm', 'md', 'lg', 'xl', '2xl'];

// Pre:  $token is one class
// Post: returns [its variant chain ('' when none), its utility]: split at its last colon outside brackets
function fl_room_split(string $token): array
{
    $depth = 0;
    $cut = -1;
    for ($i = 0, $n = strlen($token); $i < $n; $i++) {
        $depth += $token[$i] === '[' ? 1 : ($token[$i] === ']' ? -1 : 0);
        if ($token[$i] === ':' && $depth === 0) {
            $cut = $i;
        }
    }

    return [$cut < 0 ? '' : substr($token, 0, $cut), substr($token, $cut + 1)];
}

// Pre:  $classes is a node's class string; $pattern captures a number in group 1; $at accepts a variant chain
// Post: returns the px of each utility matching $pattern under a chain $at accepts, the number times $step
function fl_room_px(string $classes, string $pattern, callable $at, float $step): array
{
    $px = [];
    foreach (Compiler::splitTokens($classes) as $token) {
        [$variants, $utility] = fl_room_split($token);
        if ($at($variants) && preg_match($pattern, $utility, $m) === 1) {
            $px[] = (float) $m[1] * $step;
        }
    }

    return $px;
}

// Pre:  $classes is a node's class string; $pattern captures a number in group 1; $bp is one of FL_ROOM_BREAKPOINTS;
//       $state is a state's variant ('' for none)
// Post: returns the px the utility matching $pattern gives at $bp under $state (the widest breakpoint at or below it
//       that sets one, under no other variant), the number times 4; null when none does
function fl_room_at(string $classes, string $pattern, string $bp, string $state = ''): ?float
{
    $value = null;
    $from = -1;
    foreach (Compiler::splitTokens($classes) as $token) {
        [$variants, $utility] = fl_room_split($token);
        if ($state !== '') {
            if ($variants !== $state && !str_ends_with($variants, ':' . $state)) {
                continue;
            }
            $variants = substr($variants, 0, max(0, strlen($variants) - strlen($state) - 1));
        }
        $at = array_search($variants, FL_ROOM_BREAKPOINTS, true);
        if ($at !== false && $at <= array_search($bp, FL_ROOM_BREAKPOINTS, true) && $at >= $from && preg_match($pattern, $utility, $m) === 1) {
            [$value, $from] = [(float) $m[1] * 4, $at];
        }
    }

    return $value;
}

// Pre:  $classes is a node's class string; $bp is one of FL_ROOM_BREAKPOINTS
// Post: returns true if a hidden! utility hides the node at $bp: under no variant, from a breakpoint, below one
//       (max-<bp>:) or within a range of both
function fl_room_hidden(string $classes, string $bp): bool
{
    $at = array_search($bp, FL_ROOM_BREAKPOINTS, true);
    foreach (Compiler::splitTokens($classes) as $token) {
        [$variants, $utility] = fl_room_split($token);
        if ($utility !== 'hidden!' || preg_match('/^(?:((?:sm|md|lg|xl|2xl)):?)?(?:max-((?:sm|md|lg|xl|2xl)))?$/', $variants, $m) !== 1) {
            continue;
        }
        $min = ($m[1] ?? '') === '' ? 0 : array_search($m[1], FL_ROOM_BREAKPOINTS, true);
        $max = ($m[2] ?? '') === '' ? count(FL_ROOM_BREAKPOINTS) : array_search($m[2], FL_ROOM_BREAKPOINTS, true);
        if ($at >= $min && $at < $max) {
            return true;
        }
    }

    return false;
}

// Pre:  $classes is a control's class string
// Post: returns the px its focus ring reaches past its box: the outline's width and offset less an inset, or a box
//       shadow's spread, whichever reaches further, the largest at any width
function fl_room_ring(string $classes): float
{
    $focus = static fn (string $v): bool => str_contains($v, 'focus-visible');
    $width = max([0, ...fl_room_px($classes, '/^outline-(\d+)$/', $focus, 1)]);
    $offset = max([0, ...fl_room_px($classes, '/^outline-offset-(\d+)$/', $focus, 1)]);
    $inset = max([0, ...fl_room_px($classes, '/^-outline-offset-(\d+)$/', $focus, 1)]);
    $spread = max([0, ...fl_room_px($classes, '/^shadow-\[0px_0px_0px_(\d+(?:\.\d+)?)px_/', $focus, 1)]);

    return max(0, $width + $offset - $inset, $spread);
}
