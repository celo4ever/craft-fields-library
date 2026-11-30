<?php

namespace celo4ever\fieldslibrary\skills;

/**
 * The Claude Code skills a project's developers use with the plugin, copied into the project's .claude/skills
 * (fields-library/skills/install), so every developer and agent of the project has them: making and customising
 * components, preparing a Figma file and importing from it. The skill for improving the importer itself
 * (figma-importer-dev) stays in the plugin's repository. A file that differs from the plugin's is left as it is unless
 * forced, whoever changed it: the copy records nothing of what it installed before.
 *
 * @internal
 */
final class SkillCopy
{
    /** Skill name => its folder, relative to the plugin's root. */
    public const SKILLS = [
        'fields-library-component' => 'docs/claude-skills/fields-library-component',
        'figma-prepare' => 'docs/figma/claude-skills/figma-prepare',
        'figma-import' => 'docs/figma/claude-skills/figma-import',
    ];

    public const NEW = 'new';

    public const UNCHANGED = 'unchanged';

    public const UPDATED = 'updated';

    public const SKIPPED = 'skipped';

    // Pre:  $source and $target map each file's path in a skill to its text, $target the project's copy (a file it
    //       lacks absent)
    // Post: returns path => what installing does to it, in $source's order: new, unchanged, updated (it differs and
    //       $force) or skipped (it differs, kept whoever changed it); a file only the project has is not listed
    public static function plan(array $source, array $target, bool $force): array
    {
        $plan = [];
        foreach ($source as $path => $text) {
            $plan[$path] = match (true) {
                !array_key_exists($path, $target) => self::NEW,
                $target[$path] === $text => self::UNCHANGED,
                $force => self::UPDATED,
                default => self::SKIPPED,
            };
        }

        return $plan;
    }

    // Pre:  none
    // Post: returns relative path => text of every file under $dir, sorted ([] when it does not exist)
    public static function files(string $dir): array
    {
        $files = [];
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $item) {
                if ($item->isFile()) {
                    $files[substr($item->getPathname(), strlen(rtrim($dir, '/')) + 1)] = (string) file_get_contents($item->getPathname());
                }
            }
        }
        ksort($files);

        return $files;
    }
}
