<?php

// The user guide (docs/guide): guide.json declares its sections and pages in order, the plugin's website reads it, and
// GitHub shows the same Markdown. Each declared page exists with its title, every relative link and image in the guide
// resolves, every #anchor names a heading of its page, and no page names the makers' phases.

const FL_GUIDE = __DIR__ . '/../../docs/guide';

// Pre:  none
// Post: returns each guide page declared in guide.json as [section id, slug, title]
function fl_guide_pages(): array
{
    $pages = [];
    foreach (json_decode((string) file_get_contents(FL_GUIDE . '/guide.json'), true, flags: JSON_THROW_ON_ERROR)['sections'] as $section) {
        foreach ($section['pages'] as $page) {
            $pages[] = [$section['id'], $page['slug'], $page['title']];
        }
    }

    return $pages;
}

// Pre:  none
// Post: returns guide-relative path => text of every Markdown page of the guide (OUTLINE.md, its plan, left out)
function fl_guide_files(): array
{
    $files = [];
    foreach (glob(FL_GUIDE . '/*/*.md') ?: [] as $path) {
        $files[substr($path, strlen(FL_GUIDE) + 1)] = (string) file_get_contents($path);
    }

    return $files;
}

// Pre:  $markdown is a guide page
// Post: returns the anchors the docs website gives its H2 and H3 headings, as fields-library-web's modules/docs/Guide.php
//       makes them (anchor()): the heading's text without its Markdown, lower case, every run of other characters one
//       hyphen, trimmed, a repeated anchor numbered from 2; headings inside a code block are none
function fl_guide_anchors(string $markdown): array
{
    $anchors = [];
    $fenced = false;
    foreach (explode("\n", $markdown) as $line) {
        if (str_starts_with($line, '```')) {
            $fenced = !$fenced;
            continue;
        }
        if ($fenced || preg_match('/^#{2,3} (.+)$/', $line, $m) !== 1) {
            continue;
        }
        $text = (string) preg_replace(['/\[([^\]]*)\]\([^)]*\)/', '/[`*]/'], ['$1', ''], $m[1]);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(html_entity_decode($text, ENT_QUOTES))), '-') ?: 'section';
        $anchor = $base;
        for ($n = 2; in_array($anchor, $anchors, true); $n++) {
            $anchor = "{$base}-{$n}";
        }
        $anchors[] = $anchor;
    }

    return $anchors;
}

it('has a page for every page guide.json declares, opening with the title the navigation shows', function () {
    expect(fl_guide_pages())->not->toBeEmpty();
    foreach (fl_guide_pages() as [$section, $slug, $title]) {
        $path = FL_GUIDE . "/{$section}/{$slug}.md";
        expect(is_file($path))->toBeTrue("{$section}/{$slug}.md")
            ->and(strtok((string) file_get_contents($path), "\n"))->toBe("# {$title}");
    }
});

it('declares every page it holds, so the website shows each one', function () {
    $declared = array_map(static fn (array $page): string => "{$page[0]}/{$page[1]}.md", fl_guide_pages());

    expect(array_keys(fl_guide_files()))->toEqualCanonicalizing($declared);
});

it('links only to pages and images that exist', function () {
    foreach (fl_guide_files() as $file => $text) {
        preg_match_all('/\]\(([^)\s]+)\)/', $text, $matches);
        foreach ($matches[1] as $target) {
            if (preg_match('#^(https?:|mailto:|\#)#', $target) === 1) {
                continue;
            }
            $path = FL_GUIDE . '/' . dirname($file) . '/' . strtok($target, '#');
            expect(is_file($path))->toBeTrue("{$file} → {$target}");
        }
    }
});

// A screenshot taken at twice its size is written as an <img> whose width is half its pixels, so it stays sharp on a
// high-density screen and takes its usual room on the page, on the website as on GitHub.
it('shows each <img> from the guide\'s images at half its pixel width, with its alt text', function () {
    foreach (fl_guide_files() as $file => $text) {
        // An <img> in a code block or a code span is an example, not an image the page shows.
        $shown = (string) preg_replace(['/^```.*?^```/ms', '/`[^`\n]*`/'], '', $text);
        preg_match_all('/<img\b[^>]*>/', $shown, $tags);
        foreach ($tags[0] as $tag) {
            preg_match('/\bsrc="([^"]+)"/', $tag, $src);
            preg_match('/\bwidth="(\d+)"/', $tag, $width);
            $path = FL_GUIDE . '/' . dirname($file) . '/' . ($src[1] ?? '');
            expect(preg_match('/\balt="[^"]+"/', $tag))->toBe(1, "{$file}: {$tag} has no alt text")
                ->and($width)->not->toBeEmpty("{$file}: {$tag} has no width")
                ->and(is_file($path))->toBeTrue("{$file} → " . ($src[1] ?? $tag));
            expect((int) $width[1] * 2)->toBe(getimagesize($path)[0] ?? 0, "{$file}: {$tag} is not half its image's width");
        }
    }
});

it('links only to headings that exist, under the anchors the website gives them', function () {
    $files = fl_guide_files();
    $checked = 0;
    foreach ($files as $file => $text) {
        preg_match_all('/\]\(([^)\s]*#[^)\s]+)\)/', $text, $matches);
        foreach ($matches[1] as $target) {
            if (preg_match('#^(https?:|mailto:)#', $target) === 1) {
                continue;
            }
            [$path, $anchor] = explode('#', $target, 2);
            $page = $path === '' ? $file : (string) realpath(FL_GUIDE . '/' . dirname($file) . '/' . $path);
            $page = $path === '' ? $page : substr($page, strlen((string) realpath(FL_GUIDE)) + 1);
            expect(isset($files[$page]))->toBeTrue("{$file} → {$target}")
                ->and(in_array($anchor, fl_guide_anchors($files[$page] ?? ''), true))->toBeTrue("{$file} → {$target}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(0);
});

// A request to Claude Code is a ```prompt block, which the website shows as a block to copy and GitHub as code with
// its copy button; a quote is a callout, or, in a tutorial, Claude Code's recorded answer (OUTLINE.md, «Hand a task
// to Claude Code»).
it('asks Claude Code only in prompt blocks, each one request in plain text', function () {
    $pages = fl_guide_files() + ['../../README.md' => (string) file_get_contents(dirname(__DIR__, 2) . '/README.md')];
    $prompts = 0;
    foreach ($pages as $file => $text) {
        $fence = null;
        $body = [];
        $quoted = false;
        foreach (explode("\n", $text) as $number => $line) {
            if (preg_match('/^\s*```(\S*)/', $line, $open) === 1) {
                if ($fence === null) {
                    [$fence, $body] = [$open[1], []];
                } else {
                    if ($fence === 'prompt') {
                        $prompt = trim(implode("\n", $body));
                        expect($prompt)->not->toBe('', "{$file}:{$number}")
                            ->and(str_contains($prompt, '`'))->toBeFalse("{$file}:{$number}: {$prompt}");
                        $prompts++;
                    }
                    $fence = null;
                }
                $quoted = false;
                continue;
            }
            if ($fence !== null) {
                $body[] = $line;
                continue;
            }
            $quote = preg_match('/^\s*>/', $line) === 1;
            if ($quote && !$quoted && !str_starts_with($file, 'tutorials/')) {
                expect(preg_match('/^\s*> \[!(NOTE|TIP|WARNING)\]/', $line))->toBe(1, "{$file}:" . ($number + 1) . ": {$line}");
            }
            $quoted = $quote;
        }
    }

    expect($prompts)->toBeGreaterThan(0);
});

it('names no phase or iteration of the makers\' records', function () {
    foreach (fl_guide_files() as $file => $text) {
        expect(preg_match('/\b(?:P|J|D|I)\d{1,2}[a-z]?\b/', $text, $match))->toBe(0, "{$file}: " . ($match[0] ?? ''));
    }
});

// figma/messages explains every code a reader can meet: the importer's issues (the same scan IssueCodesTest holds to
// docs/figma/CONTRACTS.md §11), the review line's measuring problems and the sync's warnings.
it('explains every message code of the importer, the review line and the sync', function () {
    require_once __DIR__ . '/../Figma/support.php';
    $ingest = new ReflectionClass(\celo4ever\fieldslibrary\line\Ingest::class);
    $line = [$ingest->getConstant('FIDELITY_OFF'), $ingest->getConstant('FIDELITY_MISSING'), $ingest->getConstant('FIDELITY_SHOWN'), ...array_values($ingest->getConstant('LOOK_CODES')), ...array_values($ingest->getConstant('RANGE_CODES'))];
    preg_match_all("/'code' => '(sync\\.[a-z_.]+)'/", implode("\n", array_map('file_get_contents', glob(dirname(__DIR__, 2) . '/src/figma/sync/*.php') ?: [])), $sync);
    $codes = array_values(array_unique([...fl_fgc_emitted(), ...$line, ...$sync[1]]));
    $page = (string) file_get_contents(FL_GUIDE . '/figma/messages.md');

    expect(count($codes))->toBeGreaterThan(120)
        ->and(array_values(array_filter($codes, static fn (string $code): bool => !str_contains($page, "`{$code}`"))))->toBe([]);
});

// The component pages are generated (scripts/build-guide-components.php), and the Components section lists them: the
// overview, then every library component by category, each under its category's group, by name.
it('has the component pages the manifests and the shipped presets give, and nothing else in their folder', function () {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/scripts/build-guide-components.php') . ' --check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});

it('declares the library\'s components in the Components section, by category and name', function () {
    $components = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/schemas/manifests.json'), true, flags: JSON_THROW_ON_ERROR)['components'];
    $groups = ['modules' => 'Modules', 'sections' => 'Sections', 'globals' => 'Globals', 'styles' => 'Styles'];
    uasort($components, static fn (array $a, array $b): int => [array_search($a['category'], array_keys($groups), true), strtolower($a['name'])] <=> [array_search($b['category'], array_keys($groups), true), strtolower($b['name'])]);
    $expected = [['slug' => 'overview', 'title' => 'All components']];
    foreach ($components as $handle => $component) {
        $expected[] = ['slug' => $handle, 'title' => $component['name'], 'group' => $groups[$component['category']]];
    }
    $sections = json_decode((string) file_get_contents(FL_GUIDE . '/guide.json'), true, flags: JSON_THROW_ON_ERROR)['sections'];

    expect(array_values(array_filter($sections, static fn (array $section): bool => $section['id'] === 'components'))[0]['pages'] ?? null)->toBe($expected);
});

it('keeps every page title and lead free of braces, which SEOmatic would read as a template', function () {
    foreach (fl_guide_pages() as [$section, $slug, $title]) {
        $markdown = (string) file_get_contents(FL_GUIDE . "/{$section}/{$slug}.md");
        // The lead is the first paragraph after the title, which the docs website gives SEOmatic as the description.
        $lead = preg_match('/^# [^\n]+\n+((?:[^\n#>`|!<-][^\n]*\n?)+)/', $markdown, $m) === 1 ? $m[1] : '';

        expect(str_contains($title, '{'), "{$section}/{$slug}: its title")->toBeFalse()
            ->and(str_contains($lead, '{'), "{$section}/{$slug}: its lead")->toBeFalse();
    }
});

it('says how many fields and entry types the install creates, as its bundle holds them', function () {
    $bundle = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/src/install/content-model.json'), true, flags: JSON_THROW_ON_ERROR);
    $line = sprintf("the page builder's %d fields and %d entry types", count($bundle['fields']), count($bundle['entryTypes']));

    expect((string) file_get_contents(FL_GUIDE . '/getting-started/installation.md'))->toContain($line)
        ->and((string) file_get_contents(dirname(__DIR__, 2) . '/README.md'))->toContain($line);
});
