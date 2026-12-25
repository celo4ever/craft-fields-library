<?php

namespace celo4ever\fieldslibrary\css;

use celo4ever\fieldslibrary\controls\Compiler;

// Checks that class tokens have a rule in built CSS (P3-CONTRACTS §5.2, fields-library/css/verify). The CSS
// is read once into the set of class names its selectors use, unescaped, so a token matches whatever
// variant wraps it ('md:flex' in a media query, 'hover:x' with :hover, '[&>div]:w-80' with a child
// combinator). The static tokens of plugin templates and the class strings of the runtime JS are
// extracted too, since Tailwind sees them only through @source.
/** @internal */
final class CssVerifier
{
    // Classes that are hooks for JS or CSS selectors, with no rule of their own.
    public const MARKERS = ['group', 'peer', 'fx-text-swap', 'faq-item', 'fl-scene-on-hover', 'fl-scene-on-item-hover', 'fl-cursor-drag', 'fl-cursor-view', 'fl-role-headline', 'fl-role-media', 'fl-role-block', 'fl-role-item', 'fl-role-nav-link', 'fl-role-link', 'fl-role-button', 'fx-still'];

    private const CLASS_TOKEN = '/^[!-]?[a-z0-9@*\[][^\s\'"{}<>]*$/';

    // A path a stylesheet may name: an image or a font, as resources/build/published-assets.js lets the build publish.
    private const MEDIA = '/\.(?:avif|bmp|gif|ico|jpe?g|png|svg|webp|eot|otf|ttf|woff2?)(?:[?#].*)?$/i';

    /** @var array<string, true> */
    private array $classes = [];

    // Pre:  $css is the built stylesheet text
    // Post: the verifier knows every class name the selectors of $css use
    public function __construct(string $css)
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        preg_match_all('/\.((?:\\\\[0-9a-fA-F]{1,6}[ \t\n\r\f]?|\\\\[^\n\r\f0-9a-fA-F]|[-_a-zA-Z0-9]|[^\x00-\x7F])+)/', $css, $matches);
        foreach ($matches[1] as $escaped) {
            $this->classes[self::unescape($escaped)] = true;
        }
    }

    // Pre:  none
    // Post: returns true if some selector of the CSS uses class $token
    public function hasRule(string $token): bool
    {
        return isset($this->classes[$token]);
    }

    // Pre:  $tokens lists class tokens
    // Post: returns ['checked' => count, 'missing' => tokens without a rule (sorted), 'markers' => marker
    //       tokens found (not checked)]
    public function verify(array $tokens): array
    {
        $tokens = array_values(array_unique(array_map('strval', $tokens)));
        $markers = array_values(array_filter($tokens, self::isMarker(...)));
        $missing = [];
        foreach (array_diff($tokens, $markers) as $token) {
            if (!$this->hasRule($token)) {
                $missing[] = $token;
            }
        }
        sort($missing, SORT_STRING);

        return ['checked' => count($tokens) - count($markers), 'missing' => $missing, 'markers' => $markers];
    }

    // Pre:  none
    // Post: returns whether $token marks an element for other selectors and has no rule of its own: a MARKERS
    //       token, or a named group or peer (group/fl, the component hover's group, P9)
    public static function isMarker(string $token): bool
    {
        return in_array($token, self::MARKERS, true) || preg_match('#^(group|peer)/[A-Za-z0-9_-]+$#D', $token) === 1;
    }

    // Pre:  $css is the built stylesheet text
    // Post: returns ['checked' => how many url()s it holds, 'foreign' => every one, once and in order, that is no
    //       remote URL (http, https, protocol-relative), fragment, image or font: a data: URI by its type
    //       ('data:application/octet-stream'), else by its path's extension]. The site build inlines or emits the
    //       file a url() names, so a foreign one published a file that is no image or font
    public static function urls(string $css): array
    {
        preg_match_all('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', (string) preg_replace('#/\*.*?\*/#s', '', $css), $matches);
        $foreign = [];
        foreach ($matches[2] as $url) {
            if (preg_match('/^data:([^;,]*)/i', $url, $data) === 1) {
                if (preg_match('#^(?:image|font)/#i', $data[1]) !== 1) {
                    $foreign[] = 'data:' . $data[1];
                }
            } elseif (preg_match('~^(?:(?:https?:)?//|#)~i', $url) !== 1 && preg_match(self::MEDIA, $url) !== 1) {
                $foreign[] = $url;
            }
        }

        return ['checked' => count($matches[2]), 'foreign' => array_values(array_unique($foreign))];
    }

    // Pre:  $twig is a plugin template's source
    // Post: returns its static class tokens: the literal 'class' values of fl.attrs()/include maps
    //       (class: '…'), literal class="…" attributes, and literal strings set into variables named like
    //       *class*, *classes* or *state*, with Twig expressions removed
    public static function templateTokens(string $twig): array
    {
        $twig = (string) preg_replace('/\{#.*?#\}/s', '', $twig);
        $literals = [];
        preg_match_all('/\b(?:class|itemClass|imageClass)\s*:\s*(?:\'([^\']*)\'|"([^"]*)")/', $twig, $m, PREG_SET_ORDER);
        foreach ($m as $match) {
            $literals[] = ($match[2] ?? '') !== '' ? $match[2] : ($match[1] ?? '');
        }
        preg_match_all('/\bclass="([^"]*)"/', $twig, $m);
        array_push($literals, ...$m[1]);
        preg_match_all('/\{%-?\s*set\s+\w*(?:class|Class|state|State)\w*\s*=\s*(?:\'([^\']*)\'|"([^"]*)")/', $twig, $m, PREG_SET_ORDER);
        foreach ($m as $match) {
            $literals[] = ($match[2] ?? '') !== '' ? $match[2] : ($match[1] ?? '');
        }

        return self::tokensOf($literals);
    }

    // Pre:  $js is a runtime module's source
    // Post: returns the class tokens it adds, removes or toggles: string literals passed to
    //       classList.add/remove/toggle and literals assigned to constants named *_CLASS / *_CLASSES
    public static function scriptTokens(string $js): array
    {
        $js = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $js);
        $literals = [];
        preg_match_all('/classList\.(?:add|remove|toggle)\(\s*([\'"])([^\'"]*)\1/', $js, $m);
        array_push($literals, ...$m[2]);
        preg_match_all('/\bconst\s+[A-Z_]*CLASS(?:ES)?\s*=\s*([^;]+);/', $js, $m);
        foreach ($m[1] as $value) {
            preg_match_all('/([\'"])([^\'"]*)\1/', $value, $strings);
            array_push($literals, ...$strings[2]);
        }

        return self::tokensOf($literals);
    }

    // Pre:  none
    // Post: returns $name with CSS escapes resolved ('\:' → ':', '\31 ' → '1')
    public static function unescape(string $name): string
    {
        return (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})[ \t\n\r\f]?|\\\\(.)/s', static function (array $m): string {
            if ($m[1] !== '') {
                return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '';
            }

            return $m[2];
        }, $name);
    }

    // Pre:  $literals are class strings, possibly holding Twig expressions
    // Post: returns their unique class-like tokens, Twig expressions removed, sorted
    private static function tokensOf(array $literals): array
    {
        $tokens = [];
        foreach ($literals as $literal) {
            $literal = (string) preg_replace('/\{\{.*?\}\}|\{%.*?%\}/s', ' ', $literal);
            foreach (Compiler::splitTokens($literal) as $token) {
                if (preg_match(self::CLASS_TOKEN, $token) === 1) {
                    $tokens[$token] = true;
                }
            }
        }
        $list = array_map('strval', array_keys($tokens));
        sort($list, SORT_STRING);

        return $list;
    }
}
