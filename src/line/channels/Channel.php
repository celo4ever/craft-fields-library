<?php

namespace celo4ever\fieldslibrary\line\channels;

/**
 * A channel of the import assembly line (docs/figma/ASSEMBLY-LINE.md §3): it delivers an item's problems for
 * the place they are fixed and says what it sent. The report channel gives them as Markdown for a person to
 * copy; the Figma channel posts them as a comment pinned on the component set, and the AI channel hands the
 * report to Claude Code. Line::deliver() hands a channel its dossier and marks what it posted as sent.
 *
 * @internal
 */
interface Channel
{
    // Pre:  none
    // Post: returns the channel's key: 'report', 'figma', 'ai'
    public function key(): string;

    // Pre:  $problem is a problem payload (line\Problem::payload()) of the item
    // Post: returns whether the channel delivers it
    public function takes(array $problem): bool;

    // Pre:  $dossier holds the item's problems takes() accepted
    // Post: delivers them; returns what it produced (output for a person, or null) and, for each problem it posted,
    //       its reference there (refs, problem id => reference), which Line records as the problem's channelRef
    public function deliver(Dossier $dossier): Delivery;
}
