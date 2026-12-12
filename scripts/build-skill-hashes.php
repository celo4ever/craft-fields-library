<?php
// Host CLI: writes src/skills/shipped.json, the sha1 of every version of every product skill file the plugin has
// shipped, which skills/install reads to tell a project's untouched copy (a version listed: it takes the plugin's) from
// one the project changed (kept). Append-only: the hashes it lists stay, each tag's files and the working tree's are
// added, so a checkout without tags still adds the current files. Run it after editing a skill (tests/SkillCopyTest.php
// fails until the current files are listed).
// Usage: php scripts/build-skill-hashes.php

require dirname(__DIR__) . '/src/skills/SkillCopy.php';

use celo4ever\fieldslibrary\skills\SkillCopy;

$root = dirname(__DIR__);
$target = $root . '/src/skills/shipped.json';
$shipped = SkillCopy::shipped();

// Pre:  $args are git's arguments
// Post: returns its output's lines, [] when it fails (no repository, an unknown path)
function fl_sh_git(string $root, array $args): array
{
    exec('git -C ' . escapeshellarg($root) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>/dev/null', $lines, $status);

    return $status === 0 ? $lines : [];
}

// Every version tag, oldest first (a beta shipped too: a project may have installed it).
$tags = array_values(array_filter(fl_sh_git($root, ['tag', '--list']), static fn (string $tag): bool => preg_match('/^\d+\.\d+\.\d+(-[a-z]+\.\d+)?$/', $tag) === 1));
usort($tags, 'version_compare');
foreach (SkillCopy::SKILLS as $name => $folder) {
    $versions = [];
    foreach ($tags as $tag) {
        foreach (fl_sh_git($root, ['ls-tree', '-r', '--name-only', $tag, '--', $folder]) as $file) {
            $text = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg("{$tag}:{$file}") . ' 2>/dev/null');
            $versions[] = [substr($file, strlen($folder) + 1), sha1((string) $text)];
        }
    }
    foreach (SkillCopy::files("{$root}/{$folder}") as $path => $text) {
        $versions[] = [(string) $path, sha1($text)];
    }
    foreach ($versions as [$path, $hash]) {
        if (!in_array($hash, $shipped[$name][$path] ?? [], true)) {
            $shipped[$name][$path][] = $hash;
        }
    }
    ksort($shipped[$name]);
}

file_put_contents($target, json_encode($shipped, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo 'Wrote ' . array_sum(array_map(static fn (array $paths): int => array_sum(array_map('count', $paths)), $shipped)) . " skill file versions in src/skills/shipped.json.\n";
