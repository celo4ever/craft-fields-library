<?php

namespace celo4ever\fieldslibrary\media;

// The header of an MP4 file (ISO base media), read from the start of a stream (docs/specs/PERFORMANCE.md, Videos): the
// codecs string of its video track as RFC 6381 writes it, which a browser's canPlayType() and mediaCapabilities read
// (avc1.PPCCLL from the track's avcC, av01.P.LLT.DD from its av1C), the picture's display size, its duration and frame
// rate, and whether the header (moov) comes before the media (mdat): a browser starts a file it has not downloaded whole
// only then (faststart). The boxes are read in order up to moov, so a file that starts at once is read in its first
// kilobytes, and one that does not is left where its media begins.
/** @internal */
final class Mp4Head
{
    // The most bytes read of a file: a header past them is left unread.
    public const LIMIT = 4194304;

    // A visual sample entry's fixed fields (ISO/IEC 14496-12 §12.1.3) before its own boxes (avcC, av1C).
    private const VISUAL_ENTRY = 78;

    // Pre:  $codecs is an RFC 6381 codecs string; $width and $height are in CSS pixels at 1x
    // Post: the head holds the values unchanged
    public function __construct(
        public readonly bool $faststart,
        public readonly ?string $codecs = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?float $duration = null,
        public readonly ?float $framerate = null,
    ) {
    }

    // Pre:  $stream is a readable stream at the file's start
    // Post: returns the file's head: faststart when its moov box begins before any mdat box, and then its video track's
    //       codecs (null for a codec other than H.264 or AV1), display size, duration and frame rate where the moov box
    //       is read whole within $limit bytes; null when the file does not begin with an ftyp box (not an MP4)
    public static function read(mixed $stream, int $limit = self::LIMIT): ?self
    {
        if (!is_resource($stream)) {
            return null;
        }
        $budget = $limit;
        $first = true;
        while (($header = self::take($stream, 8, $budget)) !== null) {
            $size = self::uint32($header, 0);
            $type = substr($header, 4, 4);
            if ($first && $type !== 'ftyp') {
                return null;
            }
            $first = false;
            if ($size === 1) {
                $large = self::take($stream, 8, $budget);
                $size = $large === null ? 0 : self::uint64($large, 0) - 8;
            }
            if ($type === 'mdat') {
                return new self(false);
            }
            $body = $size === 0 ? null : self::take($stream, $size - 8, $budget);
            if ($type === 'moov') {
                return $body === null ? new self(true) : self::fromMoov($body);
            }
            if ($body === null) {
                break;
            }
        }

        return $first ? null : new self(false);
    }

    // Pre:  $moov is a moov box's content
    // Post: returns the head of its first video track (handler 'vide'), faststart
    private static function fromMoov(string $moov): self
    {
        foreach (self::boxes($moov) as [$type, $trak]) {
            if ($type !== 'trak' || substr(self::path($trak, 'mdia', 'hdlr') ?? '', 8, 4) !== 'vide') {
                continue;
            }
            [$width, $height] = self::displaySize(self::path($trak, 'tkhd') ?? '');
            $entry = self::sampleEntry(self::path($trak, 'mdia', 'minf', 'stbl', 'stsd') ?? '');
            [$scale, $ticks] = self::mediaTime(self::path($trak, 'mdia', 'mdhd') ?? '');
            [$samples, $sampled] = self::sampleTime(self::path($trak, 'mdia', 'minf', 'stbl', 'stts') ?? '');

            return new self(
                true,
                $entry === null ? null : self::codecs($entry[0], $entry[1]),
                $width ?: ($entry === null ? null : self::uint16($entry[1], 24)),
                $height ?: ($entry === null ? null : self::uint16($entry[1], 26)),
                $scale > 0 && $ticks > 0 ? round($ticks / $scale, 3) : null,
                $scale > 0 && $sampled > 0 ? round($samples * $scale / $sampled, 3) : null,
            );
        }

        return new self(true);
    }

    // Pre:  $type is a sample entry's type, $entry its content
    // Post: returns its RFC 6381 codecs string: avc1.PPCCLL (profile, constraints, level in hex) from its avcC,
    //       av01.P.LLT.DD (profile, level, tier, bit depth) from its av1C; null for another codec or a short record
    private static function codecs(string $type, string $entry): ?string
    {
        $own = strlen($entry) > self::VISUAL_ENTRY ? substr($entry, self::VISUAL_ENTRY) : '';
        if ($type === 'avc1' || $type === 'avc3') {
            $avcC = self::path($own, 'avcC') ?? '';

            return strlen($avcC) < 4 ? null : sprintf('%s.%02X%02X%02X', $type, ord($avcC[1]), ord($avcC[2]), ord($avcC[3]));
        }
        if ($type === 'av01') {
            $av1C = self::path($own, 'av1C') ?? '';
            if (strlen($av1C) < 3) {
                return null;
            }
            $levels = ord($av1C[1]);
            $flags = ord($av1C[2]);
            $depth = ($flags & 0x40) === 0 ? 8 : (($flags & 0x20) === 0 ? 10 : 12);

            return sprintf('av01.%d.%02d%s.%02d', $levels >> 5, $levels & 0x1F, ($flags & 0x80) === 0 ? 'M' : 'H', $depth);
        }

        return null;
    }

    // Pre:  $tkhd is a tkhd box's content
    // Post: returns the track's display width and height (16.16 fixed point, whole pixels); [0, 0] when short
    private static function displaySize(string $tkhd): array
    {
        // After version and flags: the times, the track id and the duration, 20 bytes in version 0 and 32 in version 1;
        // then 52 bytes of reserved fields, layer, group, volume and matrix.
        $at = 4 + ($tkhd !== '' && ord($tkhd[0]) === 1 ? 32 : 20) + 52;

        return strlen($tkhd) < $at + 8 ? [0, 0] : [self::uint32($tkhd, $at) >> 16, self::uint32($tkhd, $at + 4) >> 16];
    }

    // Pre:  $mdhd is an mdhd box's content
    // Post: returns [its timescale, its duration in that timescale]; [0, 0] when short
    private static function mediaTime(string $mdhd): array
    {
        if ($mdhd !== '' && ord($mdhd[0]) === 1) {
            return strlen($mdhd) < 32 ? [0, 0] : [self::uint32($mdhd, 20), self::uint64($mdhd, 24)];
        }

        return strlen($mdhd) < 20 ? [0, 0] : [self::uint32($mdhd, 12), self::uint32($mdhd, 16)];
    }

    // Pre:  $stts is an stts box's content
    // Post: returns [the number of samples, their total duration in the media's timescale]
    private static function sampleTime(string $stts): array
    {
        $count = strlen($stts) < 8 ? 0 : self::uint32($stts, 4);
        $samples = 0;
        $ticks = 0;
        for ($i = 0, $at = 8; $i < $count && $at + 8 <= strlen($stts); $i++, $at += 8) {
            $samples += self::uint32($stts, $at);
            $ticks += self::uint32($stts, $at) * self::uint32($stts, $at + 4);
        }

        return [$samples, $ticks];
    }

    // Pre:  $stsd is an stsd box's content
    // Post: returns [the type, the content] of its first sample entry; null when it has none
    private static function sampleEntry(string $stsd): ?array
    {
        return self::boxes(substr($stsd, 8))[0] ?? null;
    }

    // Pre:  $data is a sequence of boxes
    // Post: returns the content of the first box of type $types[0] in it, then of $types[1] inside that, and so on; null
    //       when one is missing
    private static function path(string $data, string ...$types): ?string
    {
        foreach ($types as $type) {
            $found = null;
            foreach (self::boxes($data) as [$own, $body]) {
                if ($own === $type) {
                    $found = $body;
                    break;
                }
            }
            if ($found === null) {
                return null;
            }
            $data = $found;
        }

        return $data;
    }

    // Pre:  $data is a sequence of boxes
    // Post: returns each box as [its type, its content], in order, up to the first that does not fit in $data
    private static function boxes(string $data): array
    {
        $boxes = [];
        $at = 0;
        $length = strlen($data);
        while ($at + 8 <= $length) {
            $size = self::uint32($data, $at);
            $start = $at + 8;
            if ($size === 1) {
                if ($at + 16 > $length) {
                    break;
                }
                $size = self::uint64($data, $at + 8);
                $start = $at + 16;
            } elseif ($size === 0) {
                $size = $length - $at;
            }
            if ($size < $start - $at || $at + $size > $length) {
                break;
            }
            $boxes[] = [substr($data, $at + 4, 4), substr($data, $start, $at + $size - $start)];
            $at += $size;
        }

        return $boxes;
    }

    // Pre:  $stream is readable; $budget is the bytes still allowed
    // Post: returns the next $length bytes of $stream and takes them from $budget; null when the stream ends first or
    //       they are more than $budget
    /** @phpstan-impure */
    private static function take(mixed $stream, int $length, int &$budget): ?string
    {
        if ($length < 0 || $length > $budget) {
            return null;
        }
        $data = '';
        while (strlen($data) < $length && !feof($stream)) {
            $chunk = fread($stream, max(1, $length - strlen($data)));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        if (strlen($data) < $length) {
            return null;
        }
        $budget -= $length;

        return $data;
    }

    // Pre:  $data holds 8 bytes at $at
    // Post: returns them as a big-endian integer; 0 where it holds fewer
    private static function uint64(string $data, int $at): int
    {
        return self::unpacked('J', $data, $at, 8);
    }

    // Pre:  $data holds 4 bytes at $at
    // Post: returns them as an unsigned big-endian integer; 0 where it holds fewer
    private static function uint32(string $data, int $at): int
    {
        return self::unpacked('N', $data, $at, 4);
    }

    // Pre:  $data holds 2 bytes at $at
    // Post: returns them as an unsigned big-endian integer; 0 where it holds fewer
    private static function uint16(string $data, int $at): int
    {
        return self::unpacked('n', $data, $at, 2);
    }

    // Pre:  $format is an unpack() format of one integer $length bytes long
    // Post: returns the integer $format reads at $at in $data; 0 where $data holds fewer bytes there
    private static function unpacked(string $format, string $data, int $at, int $length): int
    {
        $value = strlen($data) < $at + $length ? false : unpack($format, $data, $at);

        return $value === false ? 0 : (int) $value[1];
    }
}
