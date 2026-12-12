# Video fixtures

Tiny clips for the MP4 header reader (`src/media/Mp4Head.php`, `tests/Media/Mp4HeadTest.php`): one second of
ffmpeg's `testsrc2` at 160 × 90 and 10 frames a second, about 10 KB each.

| File | Codec | Box order |
|---|---|---|
| `h264-faststart.mp4` | H.264 High, level 1.0 (`avc1.64000A`) | `ftyp`, `moov`, `free`, `mdat` |
| `h264-moov-last.mp4` | the same | `ftyp`, `free`, `mdat`, `moov` |
| `av1-faststart.mp4` | AV1 Main, level 2.0, 8 bits (`av01.0.00M.08`) | `ftyp`, `moov`, `free`, `mdat` |
| `vp9.webm` | VP9 in WebM | not an MP4 |

Made with (ffmpeg 9.1, SVT-AV1 4.3):

```sh
SRC='-f lavfi -i testsrc2=size=160x90:rate=10:duration=1'
ffmpeg $SRC -c:v libx264 -profile:v high -pix_fmt yuv420p -movflags +faststart h264-faststart.mp4
ffmpeg $SRC -c:v libx264 -profile:v high -pix_fmt yuv420p h264-moov-last.mp4
ffmpeg $SRC -c:v libsvtav1 -preset 8 -pix_fmt yuv420p -movflags +faststart av1-faststart.mp4
ffmpeg $SRC -c:v libvpx-vp9 -pix_fmt yuv420p vp9.webm
```
