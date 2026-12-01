<?php

// The repository is public: no tracked file holds a path of a maker's machine, a link to a private Claude artifact, or
// an email address but an example one, the plugin's support address and the owner's GitHub noreply address.

require_once __DIR__ . '/Support/tracked.php';

// The addresses a tracked file may hold: the plugin's support address, the owner's GitHub noreply address (the
// commits' author, which the git hook and the Commits check name) and example domains (RFC 2606)
const FL_PUBLIC_EMAILS = '~^(fieldslibraryhelp@gmail\.com|38758762\+celo4ever@users\.noreply\.github\.com|[^@]+@([\w-]+\.)*(example\.(com|org|net)|example|test|invalid))$~i';

// Pre:  $pattern is a regular expression
// Post: returns 'path: match' for each tracked file whose text matches it
function fl_public_tree_hits(string $pattern): array
{
    $hits = [];
    foreach (fl_tracked_texts() as $path => $text) {
        if ($path !== 'tests/Docs/PublicTreeTest.php' && preg_match($pattern, $text, $match) === 1) {
            $hits[] = "{$path}: {$match[0]}";
        }
    }

    return $hits;
}

it('holds no path of a maker\'s machine', function () {
    expect(fl_public_tree_hits('#/Users/[\w.-]+/|~/Backups#'))->toBe([]);
});

it('holds no link to a private Claude artifact', function () {
    expect(fl_public_tree_hits('~claude\.ai/(code/)?artifact/~'))->toBe([]);
});

it('holds only example email addresses and the support address', function () {
    $others = [];
    foreach (fl_tracked_texts() as $path => $text) {
        preg_match_all('~[\w.%+-]+@[A-Za-z][\w-]*(\.[\w-]+)*\.(com|org|net|io|dev|es|co|app|me|info|eu|uk|de|fr|test|invalid|example)\b~', $text, $matches);
        foreach (array_unique($matches[0]) as $email) {
            if (preg_match(FL_PUBLIC_EMAILS, $email) !== 1) {
                $others[] = "{$path}: {$email}";
            }
        }
    }

    expect($others)->toBe([]);
});
