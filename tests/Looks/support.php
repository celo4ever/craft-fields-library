<?php

// The scanner of the looks a template writes itself (docs/specs/P15-EVERY-VALUE.md), shared by the guard on the
// plugin's templates and the one on Structure mode's generated templates.

// Elements that render no box.
const FL_P15_EXEMPT_TAGS = ['br', 'template', 'source', 'track'];

// An SVG's drawing, which takes its look from the svg node (currentColor).
const FL_P15_DRAWING = ['path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse', 'g', 'use', 'defs', 'symbol', 'mask', 'clippath', 'lineargradient', 'radialgradient', 'stop'];

// Pre:  $source is Twig text; $at the offset just past an opening '{{' or '{%' or a quote, or an expression start
// Post: returns the offset of the first character at depth 0 that is one of $stops, skipping Twig strings and brackets
function fl_p15_scan(string $source, int $at, string $stops): int
{
    $depth = 0;
    $quote = null;
    for ($i = $at, $n = strlen($source); $i < $n; $i++) {
        $ch = $source[$i];
        if ($quote !== null) {
            if ($ch === '\\') {
                $i++;
            } elseif ($ch === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($ch === "'" || $ch === '"') {
            $quote = $ch;
        } elseif (str_contains('([{', $ch)) {
            $depth++;
        } elseif (str_contains(')]}', $ch) && $depth > 0) {
            $depth--;
        } elseif ($depth === 0 && str_contains($stops, $ch)) {
            return $i;
        }
    }

    return $n;
}

// Pre:  none
// Post: returns 'file: kind: detail' => count for every look a component template or fragment writes itself: a class or
//       style attribute, a class-carrying argument (class, *Class, place, layer, style), an fl.attrs() with no node, and
//       an element written without fl.attrs() (FL_P15_EXEMPT_TAGS and an svg's drawing aside); file is relative to
//       $root (src/components unless given); $paths are the templates to scan, the plugin's components' and fragments'
//       unless given
function fl_p15_template_looks(?array $paths = null, ?string $root = null): array
{
    $root ??= dirname(__DIR__, 2) . '/src/components/';
    $found = [];
    $add = static function (string $key) use (&$found): void {
        $found[$key] = ($found[$key] ?? 0) + 1;
    };
    foreach ($paths ?? [...glob($root . '*/templates/*.twig') ?: [], ...glob($root . '_fragments/*.twig') ?: []] as $path) {
        $file = substr($path, strlen($root));
        $source = (string) preg_replace(['/\{#.*?#\}/s', '/<!--.*?-->/s'], '', (string) file_get_contents($path));

        preg_match_all('/(?<![\w.-])(class|[a-z]+Class|place|layer|style)\s*:\s*/', $source, $args, PREG_OFFSET_CAPTURE);
        foreach ($args[0] as $n => [$match, $offset]) {
            $start = $offset + strlen($match);
            $expression = trim((string) preg_replace('/\s+/', ' ', substr($source, $start, fl_p15_scan($source, $start, ',}') - $start)));
            if ($expression !== '' && $expression !== "''" && $expression !== 'null' && $expression !== 'false' && $expression !== 'true') {
                $add("{$file}: {$args[1][$n][0]}: {$expression}");
            }
        }

        preg_match_all('/<([a-zA-Z][\w-]*)/', $source, $tags, PREG_OFFSET_CAPTURE);
        $svgDepth = 0;
        $previous = 0;
        foreach ($tags[1] as [$tag, $offset]) {
            $svgDepth = max(0, $svgDepth - substr_count(substr($source, $previous, $offset - $previous), '</svg>'));
            $previous = $offset;
            $end = fl_p15_scan($source, $offset, '>');
            $attributes = substr($source, $offset + strlen($tag), $end - $offset - strlen($tag));
            $lower = strtolower($tag);
            foreach (['class', 'style'] as $attribute) {
                if (preg_match('/(?<![\w-])' . $attribute . '="([^"]*)"/', $attributes, $value) === 1) {
                    $add("{$file}: {$attribute}=: <{$lower}> {$value[1]}");
                }
            }
            // A <style> that prints a view and nothing else holds content, a block's pasted animation (ANIMATIONS.md),
            // not a look of the template.
            $printsContent = $lower === 'style' && preg_match('/^>?\s*\{\{[^{}]*\}\}\s*<\/style>/', substr($source, $end)) === 1;
            if (str_contains($attributes, 'fl.attrs(null')) {
                $add("{$file}: no node: <{$lower}> fl.attrs(null)");
            } elseif (!str_contains($attributes, 'fl.attrs(') && !in_array($lower, FL_P15_EXEMPT_TAGS, true) && !$printsContent
                && !(in_array($lower, FL_P15_DRAWING, true) && $svgDepth > 0)) {
                $add("{$file}: no node: <{$lower}>");
            }
            if ($lower === 'svg') {
                $svgDepth++;
            }
        }
    }
    ksort($found);

    return $found;
}
