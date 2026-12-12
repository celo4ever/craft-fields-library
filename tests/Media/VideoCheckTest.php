<?php

use celo4ever\fieldslibrary\media\Mp4Head;
use celo4ever\fieldslibrary\media\VideoCheck;

// `craft fields-library/media/check` (src/media/VideoCheck.php): every rendition of a site's videos against its file
// name and its video (docs/guide/reference/videos.md), each problem with its code: a rendition with no video beside it,
// a file Craft cannot read or that is not an MP4, a file a browser cannot start at once, a codec that is not the name's
// or not H.264 or AV1, a width that is not the name's, and a duration or a shape that is not its video's.

// Pre:  $head is [codecs, width, height, duration, framerate], or null for a file that is not an MP4
// Post: returns a file as VideoCheck::check() takes it, in folder 1 of the volume videos
function fl_vc_file(string $filename, ?array $head, bool $faststart = true, int $folder = 1): array
{
    return [
        'path' => "videos/{$filename}",
        'folder' => $folder,
        'filename' => $filename,
        'url' => "https://example.test/videos/{$filename}",
        'size' => 1000000,
        'head' => $head === null ? null : ($faststart ? new Mp4Head(true, ...$head) : new Mp4Head(false)),
    ];
}

// The brand loop and its three renditions, as the site encoded them.
function fl_vc_brand(): array
{
    return [
        fl_vc_file('brand-loop.mp4', ['avc1.64003C', 2880, 1648, 16.333, 30.0]),
        fl_vc_file('brand-loop.h264-1440.mp4', ['avc1.640032', 1440, 824, 16.333, 30.0]),
        fl_vc_file('brand-loop.av1-2880.mp4', ['av01.0.12M.08', 2880, 1648, 16.333, 30.0]),
        fl_vc_file('brand-loop.av1-1440.mp4', ['av01.0.08M.08', 1440, 824, 16.333, 30.0]),
    ];
}

it('lists each video with its renditions and finds nothing wrong in a set made by the contract', function (): void {
    $report = VideoCheck::check([...fl_vc_brand(), fl_vc_file('loop.webm', null)]);

    expect($report['problems'])->toBe([])
        ->and($report['videos'])->toBe([
            ['file' => 'videos/brand-loop.mp4', 'renditions' => ['videos/brand-loop.av1-1440.mp4', 'videos/brand-loop.av1-2880.mp4', 'videos/brand-loop.h264-1440.mp4']],
        ]);
});

it('reports each way a rendition breaks the contract', function (string $filename, array $head, bool $faststart, string $code): void {
    $files = fl_vc_brand();
    $files[] = fl_vc_file($filename, $head, $faststart);

    expect(array_column(VideoCheck::check($files)['problems'], 'code', 'file'))->toBe(["videos/{$filename}" => $code]);
})->with([
    'its media first' => ['brand-loop.h264-960.mp4', ['avc1.64001F', 960, 549, 16.333, 30.0], false, 'faststart'],
    'another codec than its name' => ['brand-loop.av1-960.mp4', ['avc1.64001F', 960, 549, 16.333, 30.0], true, 'codec'],
    'a codec other than H.264 or AV1' => ['brand-loop.h264-960.mp4', [null, 960, 549, 16.333, 30.0], true, 'unknown-codec'],
    'another width than its name' => ['brand-loop.h264-960.mp4', ['avc1.64001F', 1024, 586, 16.333, 30.0], true, 'width'],
    'a frame shorter' => ['brand-loop.h264-960.mp4', ['avc1.64001F', 960, 549, 16.2, 30.0], true, 'duration'],
    'another shape' => ['brand-loop.h264-960.mp4', ['avc1.64001F', 960, 600, 16.333, 30.0], true, 'ratio'],
]);

it('reports a rendition that is not an MP4 file', function (): void {
    $files = fl_vc_brand();
    $files[] = fl_vc_file('brand-loop.h264-960.mp4', null);

    expect(array_column(VideoCheck::check($files)['problems'], 'code', 'file'))->toBe(['videos/brand-loop.h264-960.mp4' => 'format']);
});

it('reports a file Craft could not read, a video or a rendition, and nothing else of it', function (): void {
    $files = fl_vc_brand();
    $files[0] = ['head' => null, 'error' => 'getFileStream() is not implemented.'] + $files[0];
    $files[1] = ['head' => null, 'error' => 'getFileStream() is not implemented.'] + $files[1];

    $report = VideoCheck::check($files);

    expect(array_column($report['problems'], 'code', 'file'))->toBe(['videos/brand-loop.mp4' => 'unreadable', 'videos/brand-loop.h264-1440.mp4' => 'unreadable'])
        ->and($report['problems'][0]['message'])->toBe('Its file could not be read: getFileStream() is not implemented.')
        ->and($report['videos'][0]['renditions'])->toHaveCount(3);
});

it('reports a rendition with no video beside it, a video elsewhere not counting', function (): void {
    $report = VideoCheck::check([
        fl_vc_file('brand-loop.mp4', ['avc1.64003C', 2880, 1648, 16.333, 30.0], folder: 2),
        fl_vc_file('brand-loop.h264-1440.mp4', ['avc1.640032', 1440, 824, 16.333, 30.0]),
    ]);

    expect(array_column($report['problems'], 'code', 'file'))->toBe(['videos/brand-loop.h264-1440.mp4' => 'orphan'])
        ->and($report['videos'])->toBe([]);
});

it('reports a video with renditions that a browser cannot start at once', function (): void {
    $files = fl_vc_brand();
    $files[0] = fl_vc_file('brand-loop.mp4', ['avc1.64003C', 2880, 1648, 16.333, 30.0], faststart: false);

    expect(array_column(VideoCheck::check($files)['problems'], 'code', 'file'))->toBe(['videos/brand-loop.mp4' => 'faststart']);
});

it('compares no duration or shape with a video it cannot read', function (): void {
    $report = VideoCheck::check([
        fl_vc_file('loop.webm', null),
        fl_vc_file('loop.h264-1440.mp4', ['avc1.640032', 1440, 824, 16.333, 30.0]),
    ]);

    expect($report['problems'])->toBe([])
        ->and($report['videos'])->toBe([['file' => 'videos/loop.webm', 'renditions' => ['videos/loop.h264-1440.mp4']]]);
});
