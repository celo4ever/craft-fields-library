<?php

use celo4ever\fieldslibrary\media\Mp4Head;

// The MP4 header reader (src/media/Mp4Head.php) on the clips of tests/fixtures/video/ (their README says how each was
// made): the exact codecs string a browser's canPlayType() and mediaCapabilities read, the picture's size, the
// duration and frame rate, and whether the header comes before the media (faststart).

// Pre:  $name is a file of tests/fixtures/video/; $bytes, when given, keeps only the file's first $bytes bytes
// Post: returns Mp4Head::read() of a stream over it, read with $limit when given
function fl_mp4(string $name, ?int $bytes = null, ?int $limit = null): ?Mp4Head
{
    $data = (string) file_get_contents(__DIR__ . '/../fixtures/video/' . $name);
    $stream = fopen('php://memory', 'r+b');
    fwrite($stream, $bytes === null ? $data : substr($data, 0, $bytes));
    rewind($stream);

    return $limit === null ? Mp4Head::read($stream) : Mp4Head::read($stream, $limit);
}

it('reads an H.264 file whose header comes first', function (): void {
    $head = fl_mp4('h264-faststart.mp4');

    expect($head)->not->toBeNull()
        ->and($head->faststart)->toBeTrue()
        ->and($head->codecs)->toBe('avc1.64000A')
        ->and([$head->width, $head->height])->toBe([160, 90])
        ->and($head->duration)->toBe(1.0)
        ->and($head->framerate)->toBe(10.0);
});

it('reads an AV1 file whose header comes first', function (): void {
    $head = fl_mp4('av1-faststart.mp4');

    expect($head->faststart)->toBeTrue()
        ->and($head->codecs)->toBe('av01.0.00M.08')
        ->and([$head->width, $head->height])->toBe([160, 90])
        ->and($head->duration)->toBe(1.0)
        ->and($head->framerate)->toBe(10.0);
});

it('says a file whose media comes before its header does not start at once, and reads no more of it', function (): void {
    $head = fl_mp4('h264-moov-last.mp4');

    expect($head->faststart)->toBeFalse()
        ->and($head->codecs)->toBeNull()
        ->and($head->width)->toBeNull();
});

it('reads no header larger than its limit', function (): void {
    $head = fl_mp4('h264-faststart.mp4', limit: 200);

    expect($head->faststart)->toBeTrue()
        ->and($head->codecs)->toBeNull();
});

it('reads a cut file without failing', function (): void {
    $head = fl_mp4('h264-faststart.mp4', bytes: 300);

    expect($head->codecs)->toBeNull()
        ->and($head->width)->toBeNull();
});

it('reads nothing from a file that is not an MP4', function (): void {
    expect(fl_mp4('vp9.webm'))->toBeNull()
        ->and(fl_mp4('h264-faststart.mp4', bytes: 0))->toBeNull();
});
