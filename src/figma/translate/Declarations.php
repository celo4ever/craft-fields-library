<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\brand\FigmaFoundations;

/**
 * What the file declares (D11, DESIGN-CONTRACT C4; docs/figma/CONTRACTS.md §4, Declarations): the Brand's mirror of
 * the file's Figma foundations (brand\FigmaFoundations), looked up the way the file binds them: a colour, spacing or
 * number variable by its id (a Ground ink among the colours, C22), a text style by its name, a size by its slug, the
 * content width by its id, the Font Size mode a version declares and the Ground mode a layer declares.
 * A value Translate finds no declaration for is a contract issue, whose data cites the contract (cite()). Pure.
 *
 * @internal
 */
final class Declarations
{
    private array $colors = [];

    private array $styles = [];

    private array $sizes = [];

    private array $spacing = [];

    // The number variables a corner radius may be bound to: the radius variables, then the spacing ones (an export
    // without scopes has every number variable there).
    private array $numbers = [];

    /** @var array<string, array> the text marks by name */
    private array $marks = [];

    /** @var array<string, array> the radius variables by id */
    private array $radii = [];

    // Pre:  $foundations is the Brand's Figma foundations section of the file being translated
    // Post: its declarations are indexed as the file binds them
    public function __construct(private readonly array $foundations)
    {
        foreach ($foundations['colors'] ?? [] as $color) {
            $this->colors[$color['id']] = $color;
        }
        // A Ground ink is bound as a colour is, and translates to its ink token, which follows the tone in force.
        foreach ($foundations['ground']['inks'] ?? [] as $ink) {
            $this->colors[$ink['id']] = $ink + ['ink' => true];
        }
        foreach ($foundations['textStyles'] ?? [] as $style) {
            $this->styles[$style['name']] = $style;
        }
        foreach ($foundations['sizes'] ?? [] as $size) {
            $this->sizes[$size['slug']] = $size;
        }
        foreach ($foundations['spacing'] ?? [] as $spacing) {
            $this->spacing[$spacing['id']] = $spacing;
        }
        foreach ($foundations['radii'] ?? [] as $radius) {
            $this->radii[$radius['id']] = $radius;
        }
        foreach ([...$foundations['radii'] ?? [], ...$foundations['spacing'] ?? []] as $number) {
            $this->numbers[$number['id']] ??= $number;
        }
        foreach ($foundations['marks'] ?? [] as $mark) {
            $this->marks[$mark['name']] = $mark;
        }
    }

    // Pre:  none
    // Post: returns the colour variable {id, name, slug, hex} the id $variable names, a Ground ink with ink true and
    //       its ink as slug, or null
    public function color(?string $variable): ?array
    {
        return $this->colors[$variable ?? ''] ?? null;
    }

    // Pre:  none
    // Post: returns the text style {name, slug, size, …} named $name, or null
    public function textStyle(?string $name): ?array
    {
        return $this->styles[$name ?? ''] ?? null;
    }

    // Pre:  none
    // Post: returns the text mark {slug, name, fill?, text?} named $name (TextMarks::name()), or null
    public function mark(?string $name): ?array
    {
        return $this->marks[$name ?? ''] ?? null;
    }

    // Pre:  none
    // Post: returns the size variable {name, slug, values {<bp>: px}} of slug $slug, or null
    public function size(?string $slug): ?array
    {
        return $this->sizes[$slug ?? ''] ?? null;
    }

    // Pre:  none
    // Post: returns the spacing variable {id, name, px} the id $variable names, or null
    public function spacing(string $variable): ?array
    {
        return $this->spacing[$variable] ?? null;
    }

    // Pre:  none
    // Post: returns the radius variable {id, name, slug, px} (scoped to corners) the id $variable names, or null
    public function radius(string $variable): ?array
    {
        return $this->radii[$variable] ?? null;
    }

    // Pre:  none
    // Post: returns the number variable a corner radius may be bound to (a radius variable, else a spacing one) the
    //       id $variable names, or null
    public function number(string $variable): ?array
    {
        return $this->numbers[$variable] ?? null;
    }

    // Pre:  none
    // Post: returns the content width {name, id, px} the foundations declare (FigmaFoundations::CONTENT_WIDTH), or
    //       null when they declare none
    public function contentWidth(): ?array
    {
        return $this->foundations['contentWidth'] ?? null;
    }

    // Pre:  $modes are the explicit variable modes in force for a layer ({collection id: mode id}), or null
    // Post: returns the breakpoint of the type collection's mode among them, else of its default mode
    //       (FigmaFoundations::modeBreakpoint())
    public function modeBreakpoint(?array $modes): string
    {
        return FigmaFoundations::modeBreakpoint($this->foundations, $modes);
    }

    // Pre:  $modes are a layer's own explicit variable modes ({collection id: mode id}), or null
    // Post: returns [tone, mode id] of the Ground collection's mode among them (C22), or null when they set none, or
    //       one the foundations do not know
    public function ground(?array $modes): ?array
    {
        $collection = $this->foundations['ground']['collection'] ?? null;
        $mode = $collection === null ? null : ($modes[$collection] ?? null);
        $tone = $mode === null ? null : ($this->foundations['ground']['modes'][$mode] ?? null);

        return $tone === null ? null : [$tone, (string) $mode];
    }

    // Pre:  $rule and $step cite the design contract (DESIGN-CONTRACT §2, §5: C4, S2); $fix is the instruction for the
    //       designer, which names no node: prepare.md gives it on the issue's node
    // Post: returns them as a contract issue's data {rule, step, fix}, the keys the validator's issues carry
    public static function cite(string $rule, string $step, string $fix): array
    {
        return ['rule' => $rule, 'step' => $step, 'fix' => $fix];
    }
}
