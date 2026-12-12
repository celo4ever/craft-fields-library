<?php

use celo4ever\fieldslibrary\media\Mp4Head;
use celo4ever\fieldslibrary\media\VideoSources;

// A video's sources (src/media/VideoSources.php): its renditions are the files beside it named
// <name>.<av1|h264>-<width>.mp4 (docs/guide/reference/videos.md), each listed with what the runtime chooses by: its
// type with the exact codecs of its header, its size, its bitrate and its frame rate. A file the runtime could not start
// at once, or whose codec is not the one its name says, is left out.

// Pre:  $codecs is an RFC 6381 codecs string, or null for a file that is not an MP4
// Post: returns a file as VideoSources::of() takes it, 16.333 s long at 30 frames a second
function fl_vs_file(string $filename, ?string $codecs, int $width, int $bytes, bool $faststart = true): array
{
    return [
        'filename' => $filename,
        'url' => "https://example.test/videos/{$filename}",
        'size' => $bytes,
        'head' => $codecs === null ? null : new Mp4Head($faststart, $faststart ? $codecs : null, $faststart ? $width : null, $faststart ? (int) round($width * 1648 / 2880) : null, $faststart ? 16.333 : null, $faststart ? 30.0 : null),
    ];
}

it('names the files that may be a video\'s renditions as Craft\'s filename query reads them, a wildcard only at the end', function (): void {
    // Craft's query params read * as a wildcard only at a value's start or end; one inside it is a literal *.
    expect(VideoSources::patterns('brand-loop.mp4'))->toBe(['brand-loop.av1-*', 'brand-loop.h264-*']);
});

it('lists the video and its renditions, each with its type, size, bitrate and frame rate', function (): void {
    $video = VideoSources::of(fl_vs_file('brand-loop.mp4', 'avc1.64003C', 2880, 2156931), [
        fl_vs_file('brand-loop.h264-1440.mp4', 'avc1.640032', 1440, 1121277),
        fl_vs_file('brand-loop.av1-2880.mp4', 'av01.0.12M.08', 2880, 1461771),
        fl_vs_file('brand-loop.av1-1440.mp4', 'av01.0.08M.08', 1440, 601543),
    ]);

    expect([$video['width'], $video['height']])->toBe([2880, 1648])
        ->and($video['sources'])->toBe([
            ['src' => 'https://example.test/videos/brand-loop.mp4', 'type' => 'video/mp4; codecs="avc1.64003C"', 'width' => 2880, 'height' => 1648, 'bitrate' => 1056478, 'framerate' => 30.0],
            ['src' => 'https://example.test/videos/brand-loop.av1-1440.mp4', 'type' => 'video/mp4; codecs="av01.0.08M.08"', 'width' => 1440, 'height' => 824, 'bitrate' => 294639, 'framerate' => 30.0],
            ['src' => 'https://example.test/videos/brand-loop.av1-2880.mp4', 'type' => 'video/mp4; codecs="av01.0.12M.08"', 'width' => 2880, 'height' => 1648, 'bitrate' => 715984, 'framerate' => 30.0],
            ['src' => 'https://example.test/videos/brand-loop.h264-1440.mp4', 'type' => 'video/mp4; codecs="avc1.640032"', 'width' => 1440, 'height' => 824, 'bitrate' => 549208, 'framerate' => 30.0],
        ]);
});

it('gives a video with no rendition its size and no sources', function (): void {
    expect(VideoSources::of(fl_vs_file('brand-loop.mp4', 'avc1.64003C', 2880, 2156931), []))
        ->toBe(['width' => 2880, 'height' => 1648, 'sources' => []]);
});

it('leaves out a rendition that does not start at once, or whose codec is not its name\'s', function (): void {
    $video = VideoSources::of(fl_vs_file('brand-loop.mp4', 'avc1.64003C', 2880, 2156931), [
        fl_vs_file('brand-loop.h264-1440.mp4', 'avc1.640032', 1440, 1121277, faststart: false),
        fl_vs_file('brand-loop.av1-1440.mp4', 'avc1.640032', 1440, 1121277),
        fl_vs_file('brand-loop.av1-2880.mp4', 'av01.0.12M.08', 2880, 1461771),
    ]);

    expect(array_column($video['sources'], 'src'))->toBe([
        'https://example.test/videos/brand-loop.mp4',
        'https://example.test/videos/brand-loop.av1-2880.mp4',
    ]);
});

it('takes as renditions only the files the contract names after the video', function (): void {
    $video = VideoSources::of(fl_vs_file('brand-loop.mp4', 'avc1.64003C', 2880, 2156931), [
        fl_vs_file('brand-loop-old.av1-1440.mp4', 'av01.0.08M.08', 1440, 601543),
        fl_vs_file('brand-loop.av1-1440.MP4', 'av01.0.08M.08', 1440, 601543),
        fl_vs_file('brand-loop.vp9-1440.mp4', 'av01.0.08M.08', 1440, 601543),
        fl_vs_file('brand-loop.av1-01440.mp4', 'av01.0.08M.08', 1440, 601543),
    ]);

    expect($video['sources'])->toBe([]);
});

it('keeps the renditions of a video that does not start at once, without it', function (): void {
    $video = VideoSources::of(fl_vs_file('brand-loop.mp4', 'avc1.64003C', 2880, 2156931, faststart: false), [
        fl_vs_file('brand-loop.h264-1440.mp4', 'avc1.640032', 1440, 1121277),
    ]);

    expect([$video['width'], $video['height']])->toBe([null, null])
        ->and(array_column($video['sources'], 'src'))->toBe(['https://example.test/videos/brand-loop.h264-1440.mp4']);
});

it('reads no rendition of a video that is not an MP4, and no size', function (): void {
    expect(VideoSources::of(fl_vs_file('loop.webm', null, 0, 122332), []))
        ->toBe(['width' => null, 'height' => null, 'sources' => []]);
});
