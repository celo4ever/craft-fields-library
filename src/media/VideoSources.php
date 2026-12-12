<?php

namespace celo4ever\fieldslibrary\media;

// A video's sources (docs/specs/PERFORMANCE.md, Videos; docs/guide/reference/videos.md): the video and its renditions,
// the files beside it named <name>.<av1|h264>-<width>.mp4, each with what the runtime chooses one by (resources/runtime/
// HOOKS.md §10): its type with the exact codecs its header gives, its size, its bitrate and its frame rate. A file
// enters only where its header was read, comes before its media (a browser starts it at once) and names an H.264 or AV1
// track, and a rendition only where that codec is the one its name says. The name only says which files are
// renditions; what a source is comes from the file itself.
/** @internal */
final class VideoSources
{
    // A rendition's file name: its video's name without the extension, its codec and its width in pixels.
    public const NAME = '/^(?<name>.+)\.(?<codec>av1|h264)-(?<width>[1-9][0-9]*)\.mp4$/';

    // The codecs string each codec of the name starts with (RFC 6381).
    private const CODECS = ['av1' => '/^av01\./', 'h264' => '/^avc[13]\./'];

    // Pre:  $filename is a video's file name
    // Post: returns the starts of the file names its renditions may have, as Craft's filename query parameter reads
    //       them: a * only at the end, since Craft reads one inside a value as itself; of() keeps those NAME matches
    public static function patterns(string $filename): array
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);

        return array_map(static fn (string $codec): string => "{$name}.{$codec}-*", array_keys(self::CODECS));
    }

    // Pre:  $video and each of $files is ['filename' => string, 'url' => string, 'size' => ?int, 'head' => ?Mp4Head]:
    //       the video and the files of its folder that patterns() matches
    // Post: returns ['width' => ?int, 'height' => ?int, 'sources' => list<['src', 'type', 'width', 'height', 'bitrate',
    //       'framerate']>]: the video's size from its header where it was read, whatever its codec; its sources where
    //       at least one rendition is usable, the video first where it is, then the renditions by codec and width; []
    //       otherwise, so a video with no rendition keeps its one file
    public static function of(array $video, array $files): array
    {
        $name = pathinfo((string) $video['filename'], PATHINFO_FILENAME);
        $renditions = [];
        foreach ($files as $file) {
            if (preg_match(self::NAME, (string) $file['filename'], $m) === 1 && $m['name'] === $name) {
                $source = self::source($file, self::CODECS[$m['codec']]);
                if ($source !== null) {
                    $renditions[$m['codec'] . str_pad($m['width'], 6, '0', STR_PAD_LEFT)] = $source;
                }
            }
        }
        ksort($renditions);
        $own = self::source($video, '/^(av01|avc[13])\./');
        $head = $video['head'] ?? null;

        return [
            'width' => $head instanceof Mp4Head ? $head->width : null,
            'height' => $head instanceof Mp4Head ? $head->height : null,
            'sources' => $renditions === [] ? [] : array_values(array_filter([$own, ...array_values($renditions)])),
        ];
    }

    // Pre:  $file is a file as of() takes it; $codecs matches the codecs strings it may have
    // Post: returns its source; null where its header was not read whole, its media comes first, or its codecs, size,
    //       duration, frame rate (mediaCapabilities asks it) or byte count are missing or do not match $codecs
    private static function source(array $file, string $codecs): ?array
    {
        $head = $file['head'] ?? null;
        $bytes = (int) ($file['size'] ?? 0);
        if (!$head instanceof Mp4Head || !$head->faststart || $head->codecs === null || preg_match($codecs, $head->codecs) !== 1
            || !$head->width || !$head->height || !$head->duration || !$head->framerate || $bytes <= 0) {
            return null;
        }

        return [
            'src' => (string) $file['url'],
            'type' => sprintf('video/mp4; codecs="%s"', $head->codecs),
            'width' => $head->width,
            'height' => $head->height,
            'bitrate' => (int) round($bytes * 8 / $head->duration),
            'framerate' => $head->framerate,
        ];
    }
}
