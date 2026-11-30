<?php
// A page holding one block of the structure package $handle (S-write-structure), run through `craft exec` with
// $handle and $title set before this code. Each field is filled from the package's content model by its kind, its
// label and a number ("Title 1", a list's "Summary 1" to "Summary 3"), so the spec knows what the site renders.
// Prints "<url> #<entry id>".
// No `use` lines: craft exec evaluates the code after the variables set before it.

$model = json_decode((string) file_get_contents(\celo4ever\fieldslibrary\packages\PackageInstaller::dir($handle) . '/content-model.json'), true, 512, JSON_THROW_ON_ERROR);
$value = static fn (array $field, int $n): mixed => match ($field['kit']) {
    'inlineText' => "<p>{$field['label']} {$n}</p>",
    'text' => "{$field['label']} {$n}",
    'link' => ['type' => 'url', 'value' => "/structure-{$n}", 'label' => "{$field['label']} {$n}"],
    default => null,
};
$fields = [];
foreach ($model['fields'] as $field) {
    if ($field['kit'] === 'list') {
        $list = current(array_filter($model['lists'], static fn (array $list): bool => $list['field']['handle'] === $field['field']));
        $entries = [];
        foreach ([1, 2, 3] as $n) {
            $item = [];
            foreach ($list['fields'] as $sub) {
                if (($filled = $value($sub, $n)) !== null) {
                    $item[$sub['handle']] = $filled;
                }
            }
            $entries["new{$n}"] = ['type' => $list['entryType']['handle'], 'fields' => $item];
        }
        $fields[$field['field']] = ['sortOrder' => array_keys($entries), 'entries' => $entries];
    } elseif (($filled = $value($field, 1)) !== null) {
        $fields[$field['handle']] = $filled;
    }
}
$section = Craft::$app->getEntries()->getSectionByHandle('pages');
$entry = new \craft\elements\Entry(['sectionId' => $section->id, 'typeId' => $section->getEntryTypes()[0]->id, 'title' => $title]);
$entry->setFieldValues(['fl_sections_engine' => ['sortOrder' => ['new1'], 'entries' => ['new1' => ['type' => 'fl_section_module', 'fields' => [
    'fl_modules_engine' => ['sortOrder' => ['new2'], 'entries' => ['new2' => ['type' => $model['entryType']['handle'], 'fields' => $fields]]],
]]]]]);
echo Craft::$app->getElements()->saveElement($entry) ? "{$entry->getUrl()} #{$entry->id}" : 'not saved: ' . json_encode($entry->getErrors());
