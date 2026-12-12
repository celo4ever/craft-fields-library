# A video with renditions

The clip `/fixture-video-sources` plays in a Hero (`S-video-sources`): two seconds of ffmpeg's `smptehdbars` at 960 ×
540 and 10 frames a second, a white box crossing it, and beside it its renditions as the user guide's
**Videos sharp on every screen** makes them (`docs/guide/reference/videos.md`), named by its contract:

| File | Codec | Width |
|---|---|---|
| `clip.mp4` | H.264 High (`avc1.640028`), the video the block holds | 960 |
| `clip.h264-480.mp4` | H.264 High (`avc1.64001F`) | 480 |
| `clip.av1-960.mp4` | AV1 Main (`av01.0.04M.08`) | 960 |
| `clip.av1-480.mp4` | AV1 Main (`av01.0.00M.08`) | 480 |

Made with ffmpeg 9.1 and SVT-AV1 4.3, from a lossless master:

```sh
ffmpeg -f lavfi -i 'smptehdbars=size=960x540:rate=10:duration=2' -f lavfi -i 'color=c=white:size=60x60:rate=10:duration=2' \
  -filter_complex "[0][1]overlay=x='t*400':y=240" -c:v ffv1 master.mkv
SCALE='flags=lanczos:out_color_matrix=bt709:out_range=tv,format=yuv420p'
ffmpeg -i master.mkv -vf "scale=960:-2:$SCALE" -c:v libx264 -preset veryslow -profile:v high -crf 18 -g 60 -an -movflags +faststart clip.mp4
ffmpeg -i master.mkv -vf "scale=480:-2:$SCALE" -c:v libx264 -preset veryslow -profile:v high -crf 18 -g 60 -an -movflags +faststart clip.h264-480.mp4
ffmpeg -i master.mkv -vf "scale=960:-2:$SCALE" -c:v libsvtav1 -preset 4 -crf 30 -g 60 -an -movflags +faststart clip.av1-960.mp4
ffmpeg -i master.mkv -vf "scale=480:-2:$SCALE" -c:v libsvtav1 -preset 4 -crf 30 -g 60 -an -movflags +faststart clip.av1-480.mp4
```
