<?php

use celo4ever\fieldslibrary\brand\BrandMarks;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\TextMarks;
use celo4ever\fieldslibrary\fields\TextMarkEditor;

// A text mark's name (docs/figma/TEXT-MARKS.md): a Figma style named Marks/<name> declares one, its class
// fl-mark-<slug>.

describe('TextMarks', function () {
    it('reads the mark a style\'s name declares, its path\'s segments trimmed, and none for any other style', function () {
        expect(TextMarks::name('Marks/Accent'))->toBe('Accent')
            ->and(TextMarks::name(' Marks / Accent gradient '))->toBe('Accent gradient')
            ->and(TextMarks::name('Marks/Hero/Accent'))->toBe('Hero/Accent')
            ->and(TextMarks::name('Typography/Marks/Accent'))->toBeNull()
            ->and(TextMarks::name('marks/Accent'))->toBeNull()
            ->and(TextMarks::name('Marks/'))->toBeNull()
            ->and(TextMarks::name('Marks'))->toBeNull()
            ->and(TextMarks::name(null))->toBeNull();
    });

    it('gives a mark its CSS name and the class a marked range takes', function () {
        expect(TextMarks::slug('Accent gradient'))->toBe('accent-gradient')
            ->and(TextMarks::slug('Hero/Accent'))->toBe('hero-accent')
            ->and(TextMarks::className('accent-gradient'))->toBe('fl-mark-accent-gradient');
    });
});

describe('the «Styles» menu (TextMarkEditor)', function () {
    $marks = [['slug' => 'accent-gradient', 'name' => 'Accent gradient'], ['slug' => 'light', 'name' => 'Light']];

    it('lists each mark as a CKEditor style that wraps the selection in its span, and keeps only their classes', function () use ($marks) {
        expect(TextMarkEditor::definitions($marks))->toBe([
            ['name' => 'Accent gradient', 'element' => 'span', 'classes' => ['fl-mark-accent-gradient']],
            ['name' => 'Light', 'element' => 'span', 'classes' => ['fl-mark-light']],
        ])->and(TextMarkEditor::classes($marks))->toBe(['fl-mark-accent-gradient', 'fl-mark-light'])
            ->and(TextMarkEditor::classes([]))->toBe([]);
    });

    it('takes the menu out of a toolbar when the Brand has no marks, with no separator left over', function () {
        $inline = ['bold', 'italic', '|', 'link', '|', 'style', '|', 'undo', 'redo'];

        expect(TextMarkEditor::toolbar($inline, true))->toBe($inline)
            ->and(TextMarkEditor::toolbar($inline, false))->toBe(['bold', 'italic', '|', 'link', '|', 'undo', 'redo'])
            ->and(TextMarkEditor::toolbar(['style', '|', 'bold', '|', 'style'], false))->toBe(['bold']);
    });

    it('draws each mark in the editor with its colours as hex and the editor\'s own size', function () {
        $model = BrandModel::defaults();
        $model['colors'][] = ['slug' => 'ink', 'group' => null, 'hex' => '#112233', 'name' => 'Ink'];
        $model['marks'] = [['uid' => 'u1', 'name' => 'Accent', 'slug' => 'accent'] + array_replace(BrandMarks::blank(), ['name' => 'Accent', 'color' => 'ink', 'weight' => 300, 'italic' => false, 'letterSpacing' => 0, 'size' => 'h1'])];

        expect(TextMarks::editorCss($model))->toBe('.ck-content .fl-mark-accent { color: #112233; font-weight: 300; font-style: normal; letter-spacing: 0em; }')
            ->and(TextMarks::editorCss(BrandModel::defaults()))->toBe('');
    });
});
