<?php

namespace celo4ever\fieldslibrary\skills;

/**
 * The Claude Code skills a project's developers use with the plugin, copied into the project's .claude/skills
 * (fields-library/skills/install), so every developer and agent of the project has them: making and customising
 * components, preparing a Figma file and importing from it. The skill for improving the importer itself
 * (figma-importer-dev) stays in the plugin's repository. A file that is a version the plugin shipped (shipped.json,
 * scripts/build-skill-hashes.php) is the project's untouched copy and takes the plugin's; one that is none is the
 * project's own and is left as it is unless forced. Nothing is written in the project to know it.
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
    //       lacks absent); $shipped maps a path to the sha1 of every version of it the plugin shipped (shipped()'s
    //       entry of the skill)
    // Post: returns path => what installing does to it, in $source's order: new, unchanged, updated (it differs and
    //       is a version the plugin shipped, or $force) or skipped (it differs and is none: the project changed it);
    //       a file only the project has is not listed
    public static function plan(array $source, array $target, bool $force, array $shipped = []): array
    {
        $plan = [];
        foreach ($source as $path => $text) {
            $plan[$path] = match (true) {
                !array_key_exists($path, $target) => self::NEW,
                $target[$path] === $text => self::UNCHANGED,
                $force || in_array(sha1($target[$path]), $shipped[$path] ?? [], true) => self::UPDATED,
                default => self::SKIPPED,
            };
        }

        return $plan;
    }

    // Pre:  none
    // Post: returns skill name => path in the skill => the sha1 of every version of that file the plugin shipped, in
    //       the order they shipped (src/skills/shipped.json); [] when the file is missing or unreadable
    public static function shipped(): array
    {
        $shipped = json_decode((string) @file_get_contents(__DIR__ . '/shipped.json'), true);

        return is_array($shipped) ? $shipped : [];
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
