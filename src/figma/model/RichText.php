<?php

namespace celo4ever\fieldslibrary\figma\model;

use celo4ever\fieldslibrary\brand\TextMarks;
use celo4ever\fieldslibrary\figma\toolkit\Links;

/**
 * The HTML of a rich text (I4e), from a normalized text's runs and lines (Normalize::text()): the marks the
 * kit's rich text fields (fl_simple_rich_text, fl_inline_text, CKEditor) have, bold, italic and links, as <strong>,
 * <em> and <a>, and a text mark (docs/figma/TEXT-MARKS.md) as <span class="fl-mark-<slug>">. Inline for a heading
 * or an inline text, which hold only phrasing content: lines joined by <br>. Otherwise blocks: a
 * <p> per line, and consecutive list lines as one <ul> or <ol>. A blank line is kept, as Figma draws its height:
 * an empty paragraph, or an empty line in a heading. Pure.
 *
 * @internal
 */
final class RichText
{
    // Pre:  $text is a normalized text; $characters its characters (the runs' text when it has runs)
    // Post: returns its HTML, inline when $inline, with every text escaped; a blank line is <p>&nbsp;</p>, or an
    //       empty line between <br>s inline
    public static function html(array $text, string $characters, bool $inline): string
    {
        $runs = $text['runs'] ?? [['text' => $characters, 'bold' => false, 'italic' => false, 'link' => null, 'mark' => null]];
        $lines = [[]];
        foreach ($runs as $run) {
            foreach (explode("\n", $run['text']) as $i => $part) {
                if ($i > 0) {
                    $lines[] = [];
                }
                if ($part !== '') {
                    $lines[array_key_last($lines)][] = self::mark($run, $part);
                }
            }
        }
        $html = array_map(static fn (array $segments): string => implode('', $segments), $lines);
        if ($inline) {
            return implode('<br>', $html);
        }
        $kinds = $text['lines'] ?? [];
        $out = '';
        $open = null;
        foreach ($html as $i => $line) {
            $kind = $kinds[$i] ?? 'none';
            $list = ['ordered' => 'ol', 'unordered' => 'ul'][$kind] ?? null;
            if ($open !== null && $open !== $list) {
                $out .= "</{$open}>";
                $open = null;
            }
            if ($line === '') {
                $out .= $list === null ? '<p>&nbsp;</p>' : '';
                continue;
            }
            if ($list !== null) {
                $out .= $open === null ? "<{$list}>" : '';
                $open = $list;
                $out .= "<li>{$line}</li>";
            } else {
                $out .= "<p>{$line}</p>";
            }
        }

        return $out . ($open === null ? '' : "</{$open}>");
    }

    // Pre:  $run is a run {bold, italic, link, mark}; $text part of its text
    // Post: returns $text escaped, in its text mark's <span>, then <em>, <strong> and <a href> as the run has them
    private static function mark(array $run, string $text): string
    {
        // A soft line break (U+2028) breaks the line inside its paragraph.
        $html = str_replace("\u{2028}", '<br>', htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (is_string($run['mark'] ?? null)) {
            $html = '<span class="' . TextMarks::className(TextMarks::slug($run['mark'])) . "\">{$html}</span>";
        }
        if ($run['italic']) {
            $html = "<em>{$html}</em>";
        }
        if ($run['bold']) {
            $html = "<strong>{$html}</strong>";
        }
        $href = Links::safe(is_string($run['link'] ?? null) ? $run['link'] : null);
        if ($href !== null && $href !== '') {
            $html = '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "\">{$html}</a>";
        }

        return $html;
    }
}
