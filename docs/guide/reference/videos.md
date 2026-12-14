# Videos sharp on every screen

A video you upload to a block plays as one file on every screen. Upload it wide enough for a laptop's 2× screen and a phone downloads all of it, or upload it narrower and it blurs on the laptop. Give the video renditions, smaller copies and copies in the AV1 codec named so Fields Library finds them, and each visitor's browser plays the lightest one that's still sharp on their screen.

For example, the plugin's own website has a 16-second screen recording on its home page. At 2880 px wide in H.264 it weighs 2.2 MB, which a laptop at 2× needs. A phone draws the same video about 420 px wide, so even at 3× it needs about 840 px, and a 1440 px rendition is sharp there. In AV1 that rendition weighs 0.6 MB.

## How a browser chooses

The page lists the video and its renditions, and the front-end runtime picks one as the video comes near the viewport. It measures how wide the video is drawn and multiplies that by the screen's density, up to 2, the same limit images have. A video that covers its box counts the part the box crops. Then it takes the narrowest file of one codec at least that wide, or the widest when none is.

The codec comes first. An AV1 file is a third to almost half smaller than an H.264 file of the same quality, but a device without an AV1 decoder in its hardware decodes it in software, which drains a battery and can drop frames. So the runtime asks the browser, through `navigator.mediaCapabilities`, whether it decodes that file power-efficiently, and plays AV1 only where it does. Elsewhere it plays H.264, which every browser plays. A browser that plays no H.264, as some Linux browsers don't, plays AV1 anyway, and a browser that plays neither plays the video's own file.

A video with no renditions plays its one file, as it always has. A player, the kind with play controls, keeps its own file in its HTML, so it plays even without the runtime. The runtime gives it the chosen file as it first comes near the viewport, before anything loads. So a player in a tab or a popup that opens later chooses for the size it has once it shows.

## Name the renditions

A rendition is a file in the same folder as the video, named after it with its codec and its width in pixels:

```text
<name>.<codec>-<width>.mp4
```

The codec is `av1` or `h264`. For example, `studio-reel.mp4` is the video a Hero holds, and these files beside it are its renditions:

```text
studio-reel.mp4               H.264, 2880 × 1648
studio-reel.h264-1440.mp4     H.264, 1440 × 824
studio-reel.av1-2880.mp4      AV1, 2880 × 1648
studio-reel.av1-1440.mp4      AV1, 1440 × 824
```

Upload the renditions to the same folder of the same volume as the video, as Craft assets, and keep their names as they are. You don't pick them in any field, because the plugin finds them by their folder and their name. Each one must also meet these rules, or the plugin leaves it out:

- **It starts at once.** Its header comes before its media, which ffmpeg calls faststart, so a browser starts playing it before the whole file has arrived. The plugin reads its codecs and its size from that header too. When a video has renditions, the video's own file must start at once as well.
- **It holds the codec its name says,** and is as wide as its name says.
- **It's the same video.** It lasts as long as the video, to within one frame, and has the same shape, to within 1 %.

Make the video itself as wide as it's drawn on the widest screen you design for, at 2×. A video in a full-width Hero on a 1440 px laptop needs 2880 px. Then add a rendition at half that width for phones and tablets, and the AV1 copies of both. If the video is in a narrower box, such as half of a two-column block, it needs half as much.

## Make them with ffmpeg

These commands make the four files of `studio-reel` from a master recording, `studio-reel.mov`. The scale filter is the same for each, so it's set once:

```bash
SCALE='flags=lanczos:out_color_matrix=bt709:out_range=tv,format=yuv420p'
ffmpeg -i studio-reel.mov -vf "scale=2880:-2:$SCALE" -c:v libx264 -preset veryslow -profile:v high -crf 18 -g 60 -an -movflags +faststart studio-reel.mp4
ffmpeg -i studio-reel.mov -vf "scale=1440:-2:$SCALE" -c:v libx264 -preset veryslow -profile:v high -crf 18 -g 60 -an -movflags +faststart studio-reel.h264-1440.mp4
ffmpeg -i studio-reel.mov -vf "scale=2880:-2:$SCALE" -c:v libsvtav1 -preset 4 -crf 30 -g 60 -an -movflags +faststart studio-reel.av1-2880.mp4
ffmpeg -i studio-reel.mov -vf "scale=1440:-2:$SCALE" -c:v libsvtav1 -preset 4 -crf 30 -g 60 -an -movflags +faststart studio-reel.av1-1440.mp4
```

The `-movflags +faststart` option puts the header first, which the plugin needs. The scale filter keeps the height even, which the codecs need, and converts the colours the way browsers expect an HD video's, in the colour format every browser decodes (`yuv420p`). A key frame every 60 frames (`-g 60`), two seconds at 30 frames a second, lets a browser start or jump anywhere in the video quickly. The `-an` option leaves the sound out, because a loop plays muted. For a player with sound, replace it with `-c:a aac -b:a 160k`.

The quality is set by `-crf`, where a lower number is sharper and heavier. The 18 for H.264 and 30 for AV1 above are a starting point. Small text in a screen recording blurs first, so look at the text of each file on a 2× screen and lower the number until it's crisp.

## Check the renditions

The `media/check` command reads every video of the site and checks its renditions against these rules. Run it after uploading renditions, and in each environment after a deploy that adds some. By default it reads every volume, and to check one volume only, you pass its handle with the `--volume` option:

```bash
php craft fields-library/media/check --volume=videos
```

On a site whose `videos` volume holds `studio-reel` and a second video, each with its three renditions, it prints:

```text
videos/preset-editor-loop.mp4
  videos/preset-editor-loop.av1-1440.mp4
  videos/preset-editor-loop.av1-2880.mp4
  videos/preset-editor-loop.h264-1440.mp4
videos/studio-reel.mp4
  videos/studio-reel.av1-1440.mp4
  videos/studio-reel.av1-2880.mp4
  videos/studio-reel.h264-1440.mp4
8 videos, 2 with renditions, 6 renditions: 0 problems
```

When a file breaks a rule, the command names it with the rule's code and exits with an error, so a deploy script can stop on it. Here an H.264 file was named as AV1 and another was encoded without `-movflags +faststart`, so after the list it prints:

```text
[codec] videos/studio-reel.av1-960.mp4: Its name says av1, its video track is h264 (avc1.64001F).
[faststart] videos/studio-reel.h264-720.mp4: Its media comes before its header: encode it with -movflags +faststart.
10 videos, 2 with renditions, 8 renditions: 2 problems
```

The page leaves such a file out of the video's sources, so a visitor never gets it. The other codes are `orphan` for a rendition with no video beside it, `format` for a file that isn't an MP4, `unknown-codec` for a codec other than H.264 and AV1, `width`, `duration` and `ratio` for a size or a length that doesn't match, and `unreadable` for a file Craft couldn't open, with Craft's reason. Reading each file's header also leaves it cached for the pages.

## Replace a video

When you replace a video's file, replace its renditions too, and run the `media/check` command again, which reports any rendition whose length or shape no longer matches. The plugin reads each file's header again once the file changes, so the page lists the new files' sizes at once.
