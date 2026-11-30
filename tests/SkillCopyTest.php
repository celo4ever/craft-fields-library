<?php

use celo4ever\fieldslibrary\skills\SkillCopy;

// The plugin's Claude Code skills copied into a project (fields-library/skills/install): a file the project lacks is
// new, one it has the same is unchanged, and one that differs is kept unless forced, whoever changed it. The product skills are written for
// any project, so none names this repository's paths or its plugin-only tools.

it('copies what the project lacks, and keeps what it changed unless forced', function () {
    $source = ['SKILL.md' => 'skill v2', 'references/a.md' => 'a', 'references/b.md' => 'b'];
    $target = ['SKILL.md' => 'skill v1', 'references/a.md' => 'a', 'notes.md' => 'mine'];

    expect(SkillCopy::plan($source, $target, false))->toBe(['SKILL.md' => SkillCopy::SKIPPED, 'references/a.md' => SkillCopy::UNCHANGED, 'references/b.md' => SkillCopy::NEW])
        ->and(SkillCopy::plan($source, $target, true)['SKILL.md'])->toBe(SkillCopy::UPDATED);
});

it('ships only skills a project can use: none names this repository\'s paths or the plugin\'s own test tools', function (string $name) {
    $files = SkillCopy::files(dirname(__DIR__) . '/' . SkillCopy::SKILLS[$name]);

    expect($files)->toHaveKey('SKILL.md');
    foreach ($files as $path => $text) {
        foreach (['plugins/fields-library', '/Users/', '/var/www/html', 'tests/fixtures', 'figma-bench', 'GoldenTest', 'FL_UPDATE_GOLDENS', 'tests/e2e'] as $local) {
            expect(str_contains($text, $local))->toBeFalse("{$name}/{$path} names {$local}");
        }
    }
})->with(array_keys(SkillCopy::SKILLS));
