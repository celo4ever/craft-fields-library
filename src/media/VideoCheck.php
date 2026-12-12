<?php

namespace celo4ever\fieldslibrary\media;

// What `craft fields-library/media/check` reports (docs/guide/reference/videos.md): each video with the renditions
// beside it (VideoSources::NAME), every file Craft cannot read, and every way a file breaks the contract. A rendition
// must have its video in its folder, start at once (its header before its media), hold the codec its name says, H.264
// or AV1, at the width its name says, and last as long as its video within one frame, in its shape within 1 %; a video
// with renditions must start at once too, since it is one of the sources. Where the video's header cannot be read (not
// an MP4), nothing is compared with it.
/** @internal */
final class VideoCheck
{
    // How far a rendition's shape may stray from its video's, as a share of the video's width over its height: a
    // rendition's height is rounded to whole (and often even) pixels.
    private const RATIO = 0.01;

    // Pre:  each of $files is ['path' => string (what the report names it by), 'folder' => int|string, 'filename' =>
    //       string, 'url' => string, 'size' => ?int, 'head' => ?Mp4Head, 'error' => ?string (why its file could not be
    //       read)]: every video of the checked volumes
    // Post: returns ['videos' => list<['file', 'renditions' => list<path>]>, 'problems' => list<['file', 'code',
    //       'message']>]: each video that has renditions, in the order of $files, its renditions by path; each problem,
    //       its code one of unreadable, orphan, format, faststart, unknown-codec, codec, width, duration, ratio
    public static function check(array $files): array
    {
        $videos = [];
        $problems = [];
        $renditions = [];
        foreach ($files as $file) {
            if (($file['error'] ?? null) !== null) {
                $problems[] = self::problem($file, 'unreadable', "Its file could not be read: {$file['error']}");
            }
            preg_match(VideoSources::NAME, (string) $file['filename'], $m) === 1
                ? $renditions[] = [$file, $m]
                : $videos[$file['folder'] . '/' . pathinfo((string) $file['filename'], PATHINFO_FILENAME)] ??= ['file' => $file, 'renditions' => []];
        }
        foreach ($renditions as [$file, $m]) {
            $key = $file['folder'] . '/' . $m['name'];
            if (!isset($videos[$key])) {
                $problems[] = self::problem($file, 'orphan', "No video {$m['name']}.* beside it.");
                continue;
            }
            $videos[$key]['renditions'][] = $file['path'];
            array_push($problems, ...self::rendition($file, $m, $videos[$key]['file']['head'] ?? null));
        }
        $listed = [];
        foreach (array_filter($videos, static fn (array $video): bool => $video['renditions'] !== []) as $video) {
            $head = $video['file']['head'] ?? null;
            if ($head instanceof Mp4Head && !$head->faststart) {
                $problems[] = self::problem($video['file'], 'faststart', 'Its media comes before its header: encode it with -movflags +faststart.');
            }
            sort($video['renditions']);
            $listed[] = ['file' => $video['file']['path'], 'renditions' => $video['renditions']];
        }

        return ['videos' => $listed, 'problems' => $problems];
    }

    // Pre:  $file is a rendition, $m its match of VideoSources::NAME; $video is its video's header, null when unread
    // Post: returns its problems against its name and its video; none where its file could not be read, which check()
    //       reports
    private static function rendition(array $file, array $m, ?Mp4Head $video): array
    {
        $head = $file['head'] ?? null;
        if (($file['error'] ?? null) !== null) {
            return [];
        }
        if (!$head instanceof Mp4Head) {
            return [self::problem($file, 'format', 'It is not an MP4 file.')];
        }
        if (!$head->faststart) {
            return [self::problem($file, 'faststart', 'Its media comes before its header: encode it with -movflags +faststart.')];
        }
        $problems = [];
        $codec = $head->codecs === null ? null : (str_starts_with($head->codecs, 'av01.') ? 'av1' : (preg_match('/^avc[13]\./', $head->codecs) === 1 ? 'h264' : null));
        if ($codec === null) {
            $problems[] = self::problem($file, 'unknown-codec', 'Its video track is neither H.264 nor AV1.');
        } elseif ($codec !== $m['codec']) {
            $problems[] = self::problem($file, 'codec', "Its name says {$m['codec']}, its video track is {$codec} ({$head->codecs}).");
        }
        if ($head->width !== (int) $m['width']) {
            $problems[] = self::problem($file, 'width', "Its name says {$m['width']} pixels wide, it is {$head->width}.");
        }
        if ($video === null || !$video->faststart) {
            return $problems;
        }
        $frame = $head->framerate ? 1 / $head->framerate : 0.0;
        if ($video->duration !== null && $head->duration !== null && abs($head->duration - $video->duration) > $frame + 0.001) {
            $problems[] = self::problem($file, 'duration', "It lasts {$head->duration} s, its video {$video->duration} s.");
        }
        if ($video->width && $video->height && $head->width && $head->height
            && abs(($head->width / $head->height) / ($video->width / $video->height) - 1) > self::RATIO) {
            $problems[] = self::problem($file, 'ratio', "It is {$head->width} × {$head->height}, its video {$video->width} × {$video->height}.");
        }

        return $problems;
    }

    // Pre:  $file is a file as check() takes it
    // Post: returns the problem $code with $message about it
    private static function problem(array $file, string $code, string $message): array
    {
        return ['file' => $file['path'], 'code' => $code, 'message' => $message];
    }
}
