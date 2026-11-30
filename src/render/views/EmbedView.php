<?php

namespace celo4ever\fieldslibrary\render\views;

// A resolved 'embed' prop: a YouTube or Vimeo video a block names by its link (docs/figma/MEDIA-ASSETS.md, phase 3).
// Nothing of the provider loads until a visitor plays it: the page carries src() as data, the runtime creates the
// iframe on the click (resources/runtime/HOOKS.md §video), and src() is the provider's privacy mode (YouTube's
// youtube-nocookie.com, Vimeo's dnt=1). It is the one reader of a video link, so the field that stores one validates
// it with fromUrl() too.
/** @internal */
final class EmbedView
{
    public const YOUTUBE = 'youtube';

    public const VIMEO = 'vimeo';

    private const YOUTUBE_ID = '/^[A-Za-z0-9_-]{11}$/';

    // A start time as YouTube and Vimeo write it: seconds, or hours, minutes and seconds (1h2m3s, 90s).
    private const START = '/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/';

    // Pre:  $id is the provider's video id; $hash an unlisted Vimeo video's hash; $start seconds, 0 for the beginning
    // Post: the view is ready
    private function __construct(
        public readonly string $provider,
        public readonly string $id,
        private readonly ?string $hash,
        private readonly int $start,
    ) {
    }

    // Pre:  none
    // Post: returns the view of $url when it is an http(s) link to one YouTube video (watch?v=, youtu.be, shorts,
    //       embed, live) or one Vimeo video (vimeo.com/<id>[/<hash>], a channel's or group's video,
    //       player.vimeo.com/video/<id>[?h=<hash>]), with its start time (t= or start=, Vimeo's #t=); null otherwise
    public static function fromUrl(?string $url): ?self
    {
        $parts = parse_url(trim((string) $url));
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || !isset($parts['host'])) {
            return null;
        }
        $host = (string) preg_replace('/^(www|m)\./', '', strtolower($parts['host']));
        $path = array_values(array_filter(explode('/', $parts['path'] ?? ''), static fn (string $segment): bool => $segment !== ''));
        parse_str($parts['query'] ?? '', $query);
        $start = self::seconds($query['t'] ?? $query['start'] ?? null);

        return match ($host) {
            'youtube.com', 'youtube-nocookie.com' => self::youtube(match (true) {
                ($path[0] ?? null) === 'watch' => $query['v'] ?? null,
                in_array($path[0] ?? null, ['shorts', 'embed', 'live', 'v'], true) => $path[1] ?? null,
                default => null,
            }, $start),
            'youtu.be' => self::youtube($path[0] ?? null, $start),
            'vimeo.com', 'player.vimeo.com' => self::vimeo($path, is_string($query['h'] ?? null) ? $query['h'] : null, $start ?: self::seconds(self::fragmentStart($parts['fragment'] ?? ''))),
            default => null,
        };
    }

    // Pre:  none
    // Post: returns the provider's name as a visitor reads it
    public function providerName(): string
    {
        return $this->provider === self::YOUTUBE ? 'YouTube' : 'Vimeo';
    }

    // Pre:  none
    // Post: returns the iframe's source: the provider's player in its privacy mode, playing at once (the visitor asked
    //       for it), from the start time
    public function src(): string
    {
        if ($this->provider === self::YOUTUBE) {
            return "https://www.youtube-nocookie.com/embed/{$this->id}?autoplay=1&rel=0&playsinline=1" . ($this->start > 0 ? "&start={$this->start}" : '');
        }

        return "https://player.vimeo.com/video/{$this->id}?autoplay=1&dnt=1" . ($this->hash === null ? '' : '&h=' . rawurlencode($this->hash)) . ($this->start > 0 ? "#t={$this->start}s" : '');
    }

    // Pre:  $id is a candidate video id; $start seconds
    // Post: returns the YouTube view, or null when $id is no video id
    private static function youtube(mixed $id, int $start): ?self
    {
        return is_string($id) && preg_match(self::YOUTUBE_ID, $id) === 1 ? new self(self::YOUTUBE, $id, null, $start) : null;
    }

    // Pre:  $path is the link's path segments; $hash its h= query; $start seconds
    // Post: returns the Vimeo view of the first all-digit segment (the video id), its hash the h= query or the hex
    //       segment after the id (an unlisted video's link); null without an id
    private static function vimeo(array $path, ?string $hash, int $start): ?self
    {
        foreach ($path as $index => $segment) {
            if (is_string($segment) && ctype_digit($segment)) {
                $next = $path[$index + 1] ?? null;
                $hash ??= is_string($next) && ctype_xdigit($next) ? $next : null;

                return new self(self::VIMEO, $segment, $hash !== null && ctype_xdigit($hash) ? $hash : null, $start);
            }
        }

        return null;
    }

    // Pre:  $fragment is the link's fragment
    // Post: returns its t= value (Vimeo writes #t=90s), or null
    private static function fragmentStart(string $fragment): ?string
    {
        parse_str($fragment, $values);

        return is_string($values['t'] ?? null) ? $values['t'] : null;
    }

    // Pre:  none
    // Post: returns $value as seconds when it is a start time (START), else 0
    private static function seconds(mixed $value): int
    {
        if (!is_string($value) || $value === '' || preg_match(self::START, $value, $match) !== 1) {
            return 0;
        }

        return (int) ($match[1] ?? 0) * 3600 + (int) ($match[2] ?? 0) * 60 + (int) ($match[3] ?? 0);
    }
}
