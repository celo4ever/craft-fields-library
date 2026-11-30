<?php

// The plugin's tracked text files, as the public repository holds them: docs/internal/, the makers' records in a
// private repository of their own, is left out, and so are the binary files.

const FL_REPO_ROOT = __DIR__ . '/../../..';

// Pre:  git is available and the plugin is a git checkout
// Post: returns repo-relative path => text of every tracked file but docs/internal/ and binary ones, read once
function fl_tracked_texts(): array
{
    static $texts = null;
    if ($texts === null) {
        $texts = [];
        foreach (explode("\0", (string) shell_exec('git -C ' . escapeshellarg(FL_REPO_ROOT) . ' ls-files -z')) as $path) {
            if ($path === '' || str_starts_with($path, 'docs/internal/') || preg_match('~\.(png|jpe?g|webp|gif|ico|woff2?|ttf|otf|mp4|webm|pdf|zip|gz)$~i', $path) === 1) {
                continue;
            }
            if (is_file(FL_REPO_ROOT . '/' . $path)) {
                $texts[$path] = (string) file_get_contents(FL_REPO_ROOT . '/' . $path);
            }
        }
    }

    return $texts;
}
