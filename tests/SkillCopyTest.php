<?php

use celo4ever\fieldslibrary\skills\SkillCopy;

// The plugin's Claude Code skills copied into a project (fields-library/skills/install): a file the project lacks is
// new, one it has the same is unchanged, one that is a version the plugin shipped is updated, and one the project changed
// is kept unless forced. The product skills are written for any project, so none names this repository's paths or its
// plugin-only tools.

it('copies what the project lacks, and keeps what it changed unless forced', function () {
    $source = ['SKILL.md' => 'skill v2', 'references/a.md' => 'a', 'references/b.md' => 'b'];
    $target = ['SKILL.md' => 'skill v1', 'references/a.md' => 'a', 'notes.md' => 'mine'];

    expect(SkillCopy::plan($source, $target, false))->toBe(['SKILL.md' => SkillCopy::SKIPPED, 'references/a.md' => SkillCopy::UNCHANGED, 'references/b.md' => SkillCopy::NEW])
        ->and(SkillCopy::plan($source, $target, true)['SKILL.md'])->toBe(SkillCopy::UPDATED);
});

it('updates a file the project never changed, as any version the plugin shipped, and keeps one the project changed (#171)', function () {
    $source = ['SKILL.md' => 'skill v3', 'references/a.md' => 'a v2'];
    $target = ['SKILL.md' => 'skill v1', 'references/a.md' => 'a, edited by the project'];
    $shipped = ['SKILL.md' => [sha1('skill v1'), sha1('skill v2'), sha1('skill v3')], 'references/a.md' => [sha1('a v1'), sha1('a v2')]];

    expect(SkillCopy::plan($source, $target, false, $shipped))->toBe(['SKILL.md' => SkillCopy::UPDATED, 'references/a.md' => SkillCopy::SKIPPED])
        ->and(SkillCopy::plan($source, $target, true, $shipped)['references/a.md'])->toBe(SkillCopy::UPDATED);
});

it('lists every skill file as it ships now among the versions src/skills/shipped.json knows (scripts/build-skill-hashes.php)', function (string $name) {
    $shipped = SkillCopy::shipped()[$name] ?? [];

    foreach (SkillCopy::files(dirname(__DIR__) . '/' . SkillCopy::SKILLS[$name]) as $path => $text) {
        expect(in_array(sha1($text), $shipped[$path] ?? [], true))->toBeTrue("{$name}/{$path} changed since src/skills/shipped.json: run php scripts/build-skill-hashes.php");
    }
})->with(array_keys(SkillCopy::SKILLS));

it('ships only skills a project can use: none names this repository\'s paths or the plugin\'s own test tools', function (string $name) {
    $files = SkillCopy::files(dirname(__DIR__) . '/' . SkillCopy::SKILLS[$name]);

    expect($files)->toHaveKey('SKILL.md');
    foreach ($files as $path => $text) {
        foreach (['plugins/fields-library', '/Users/', '/var/www/html', 'tests/fixtures', 'figma-bench', 'GoldenTest', 'FL_UPDATE_GOLDENS', 'tests/e2e'] as $local) {
            expect(str_contains($text, $local))->toBeFalse("{$name}/{$path} names {$local}");
        }
    }
})->with(array_keys(SkillCopy::SKILLS));
