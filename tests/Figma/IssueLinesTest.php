<?php

use celo4ever\fieldslibrary\console\controllers\FigmaController;

// What a module's issues print in the console: a plan keeps its infos in the workspace a reader can open, a style set
// keeps them nowhere, so figma/styles prints them too.

it('prints the counts, then the warnings and errors, and the infos only when asked', function () {
    $issues = [
        ['severity' => 'info', 'code' => 'translate.spacing.inset', 'node' => '87:6', 'message' => 'Its paddingY is less the border.'],
        ['severity' => 'warning', 'code' => 'styles.group.dropped', 'node' => null, 'message' => 'Button · Outline: the «Icon» sets opacity.'],
    ];

    expect(FigmaController::issueLines($issues))->toBe([
        ['  issues: {"info":1,"warning":1}', null],
        ['    warning styles.group.dropped Button · Outline: the «Icon» sets opacity.', 'warning'],
    ])
        ->and(FigmaController::issueLines($issues, true))->toBe([
            ['  issues: {"info":1,"warning":1}', null],
            ['    info translate.spacing.inset [87:6] Its paddingY is less the border.', 'info'],
            ['    warning styles.group.dropped Button · Outline: the «Icon» sets opacity.', 'warning'],
        ])
        ->and(FigmaController::issueLines([]))->toBe([['  issues: none', null]]);
});
