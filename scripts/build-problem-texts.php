<?php
// Host CLI: writes src/line/problem-texts.json, the plain explanation of every message code the import line can hold,
// read from the user guide's messages page (docs/guide/figma/messages.md), so a review shows each problem in the
// guide's words first and the importer's own message as its details. A code's entry is {what, fix, warning}: under a
// heading «### `code`», its first paragraph (with the list it introduces), the text after its «**Fix it in …:**» label,
// and the sentences from «It's a warning» to the end of their paragraph, which say what the code means when it is a
// warning (taken out of what); in a table row «| `code` | what | fix |», its two cells (fix null where the table has
// none) and no warning. A paragraph that introduces an example instead of a list keeps the sentences before it. Links
// keep their text, bold is dropped, code spans stay.
// Usage: php scripts/build-problem-texts.php [--check]
//   --check writes nothing and exits 1 when the file differs from what would be written.

$root = dirname(__DIR__);
$page = $root . '/docs/guide/figma/messages.md';
$target = $root . '/src/line/problem-texts.json';
$check = in_array('--check', array_slice($argv, 1), true);

// Pre:  $text is Markdown inline text
// Post: returns it with each link as its text and bold as plain text, code spans kept, spaces collapsed
function fl_pt_inline(string $text): string
{
    $text = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);
    $text = (string) preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);

    return trim((string) preg_replace('/\s+/', ' ', $text));
}

$lines = preg_split('/\R/', (string) file_get_contents($page)) ?: [];
$texts = [];
$count = count($lines);
for ($i = 0; $i < $count; $i++) {
    $line = $lines[$i];
    if (preg_match('/^\| `([a-z]+\.[a-z_.]+)` \| (.*?) \|(?: (.*?) \|)?$/', $line, $row) === 1) {
        $fix = isset($row[3]) ? fl_pt_inline($row[3]) : '';
        $texts[$row[1]] = ['what' => fl_pt_inline($row[2]), 'fix' => $fix === '' ? null : $fix, 'warning' => null];
        continue;
    }
    if (preg_match('/^### `([a-z]+\.[a-z_.]+)`$/', $line, $heading) !== 1) {
        continue;
    }
    // The section runs to the next heading: its first paragraph, the list right after it, and its fix paragraph.
    $what = [];
    $fix = null;
    $warning = null;
    $stage = 'before';
    for ($j = $i + 1; $j < $count && !str_starts_with($lines[$j], '#'); $j++) {
        $text = trim($lines[$j]);
        if (preg_match('/^\*\*Fix it [^*]*:\*\*\s*(.*)$/', $text, $label) === 1) {
            $fix = ucfirst(fl_pt_inline($label[1]));
            continue;
        }
        if ($warning === null && preg_match("/(?:^|(?<=\\. ))It's a warning\\b.*$/", fl_pt_inline($text), $case) === 1) {
            $warning = $case[0];
            if ($stage !== 'paragraph' || !str_starts_with(fl_pt_inline($text), $case[0])) {
                $text = trim(substr(fl_pt_inline($text), 0, -strlen($case[0])));
            } else {
                continue;
            }
            if ($text === '') {
                continue;
            }
        }
        if ($stage === 'done') {
            continue;
        }
        if ($text === '') {
            $stage = $stage === 'paragraph' && str_ends_with((string) end($what), ':') ? 'list' : ($stage === 'before' ? 'before' : 'done');
            continue;
        }
        if ($stage === 'list') {
            if (!str_starts_with($text, '- ')) {
                $stage = 'done';
                continue;
            }
            $what[] = fl_pt_inline(substr($text, 2));
            continue;
        }
        $stage = 'paragraph';
        $what[] = fl_pt_inline($text);
    }
    $what = implode(' ', $what);
    // A paragraph that introduces an example rather than a list ends at the sentence before it.
    if (str_ends_with($what, ':')) {
        $what = substr($what, 0, (int) strrpos($what, '. ') + 1);
    }
    $texts[$heading[1]] = ['what' => $what, 'fix' => $fix, 'warning' => $warning];
}
ksort($texts);
$content = json_encode($texts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

if ($check) {
    if (!is_file($target) || file_get_contents($target) !== $content) {
        fwrite(STDERR, "src/line/problem-texts.json is out of date: run php scripts/build-problem-texts.php\n");
        exit(1);
    }
    echo "The problem texts are up to date.\n";
    exit(0);
}

file_put_contents($target, $content);
echo 'Wrote ' . count($texts) . " problem texts in src/line/problem-texts.json.\n";
