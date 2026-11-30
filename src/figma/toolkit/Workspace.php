<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

use Craft;

/**
 * Where one import keeps its working artifacts (docs/internal/figma/PLAN.md §2):
 * storage/fields-library/figma/<handle>/, one file per module output plus the variant images. They can
 * be regenerated, so they live outside git; the component package they produce does not.
 *
 * @internal
 */
final class Workspace
{
    public const SNAPSHOT = 'snapshot.json';

    public const STRUCTURE = 'structure.json';

    public const STYLES = 'styles.json';

    public const CONTENT = 'content.json';

    public const FIDELITY = 'fidelity.json';

    // Pre:  $dir is the workspace directory (created on first write)
    // Post: the workspace addresses $dir
    public function __construct(public readonly string $dir)
    {
    }

    // Pre:  Craft is running; $handle is a component handle
    // Post: returns the workspace of $handle under @storage
    public static function forHandle(string $handle): self
    {
        return new self(Craft::getAlias('@storage') . '/fields-library/figma/' . $handle);
    }

    // Pre:  $name is a relative path inside the workspace
    // Post: returns its absolute path
    public function path(string $name): string
    {
        return $this->dir . '/' . $name;
    }
}
