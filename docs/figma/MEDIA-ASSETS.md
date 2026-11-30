# Media the design declares: the asset pass and the video player

The direction the owner chose on 2026-11-11, after the home Teaser's «Video placeholder» imported as a drawing. Each
phase gets its own implementation plan before any code. Roadmap: `imp-asset-pass`, `imp-video-slot`,
`imp-video-embeds`, and `hc-video-loop-a11y` for today's loop.

## What prompted it

The Teaser «Figma designs. Craft components.» (Editor style guide, set `96:40`) draws a video as a frame, «Video
placeholder»: two gradient fills, a play button (an ellipse and the instance «Play triangle») and two texts, «Figma →
Craft» and «Video coming soon». The importer built exactly that: a box, an icon and two text fields. It read what the
frame declares (D11), and the frame declares no video, so an editor cannot upload one.

What the plugin already has:

- **Every imported media slot takes an image or a video** (`fl_image_video`, PLAN §26). The REST API reports a video
  fill as an `IMAGE` paint with its poster frame; only the Plugin API sees `VIDEO`, so the importer cannot tell the two
  apart, and the field takes either.
- **A video renders only as a decorative loop:** muted, autoplay, looping, inline, no controls
  (`src/components/_fragments/image.twig`, `background-video.twig`). No runtime module plays a video, and there is no
  player, poster or caption. (Since 2026-11-24 both are loops of the video fragment below, with its pause control,
  WCAG 2.2.2: `resources/runtime/HOOKS.md` §10.)
- **figma-prepare leaves video fills as they are** (`existing-design-checklist.md` row 16): the Plugin API cannot set a
  video fill, and the MCP cannot upload an image (`createImageAsync`).
- **The importer reads one prototype action, `CHANGE_TO`** (tabs C12, the phone menu C16, hovers).

## Problem

How might every asset a design draws (a video, a photo, a logo) reach the CMS as what it is, an editable field or a
fixed decoration, so a drawn video placeholder becomes a video an editor uploads and a visitor plays, without the
importer guessing?

## Direction

Declare, don't deduce.

### Phase 1 · The asset pass (done, 2026-11-11, PLAN §39)

figma-prepare gains a step in its survey: an inventory per section of every image, video, logo, illustration and icon,
each marked content (a field the editor fills) or decoration (fixed in the template), and fixed in the design so it
declares that: a media fill, an icon component (C15), a flattened vector. The step has its table, a checklist row and a
snippet that lists each section's media-like layers (image and video fills, rasters, vectors, names that read like
media).

The importer adds one safety net, with no deduction: a layer whose name reads like media (video, image, photo, poster,
placeholder, logo) but declares no media fill plans with the warning `interpret.media.undeclared`, listed in prepare.md
under its step, as `interpret.button.unmapped` does for buttons. A name alone would flag layout blocks (the Hero's
«Below image»), so the layer must also paint a stand-in: a solid or a gradient, with no image fill on it or below it.

### Phase 2 · The video slot (done, 2026-11-11, PLAN §40)

A video slot is declared where Figma can declare it natively: a frame with a video or image fill (the poster) and a play
control whose prototype action is Figma's «Play video» on that frame. Figma accepts that action only from a layer
outside the frame it plays, so the control lies beside the video, laid over it: the Teaser's «Player» holds «Video»,
an absolute layer, and «Play button» (C17). Where no control declares it, the asset pass marks the frame `#video`
(TagMark, C7 and C11's mechanism). That covers a real mp4 video fill with no control, as Ilumnia has one, which REST
reports as `IMAGE`.

The importer draws the slot through a shared player fragment, so no import builds player logic: an import includes
`_fragments/video.twig` where its media goes, and a component written by hand uses the manifest fragment
(`use: 'video'`). The fragment and a runtime module (`data-fl-video`) draw one of two things:

- **a loop:** muted, autoplay, looping, with a pause control, and paused under reduced motion;
- **a player:** the poster, then the design's play button as a real `<button>` with an accessible name («Play video:
  …») that starts playback and disappears, then native controls and the captions track, with `preload="none"` until
  played.

The block gets «Plays as» (loop or player), the video, its poster and its captions. The design gives the default: a
play control means player, none means loop.

The Teaser is then prepared and imported again: its play button stays and is the control, and its two texts were
placeholder copy and go. An Ilumnia video becomes a fixture: the kit case «Kit / Video loop», a clone of the Ilumnia
hero's video frame marked `#video` under Kit / Overlay's tint and content.

### Phase 3 · Embeds (done, 2026-11-11, PLAN §41)

The same slot takes a YouTube or Vimeo link instead of a file, loaded only when played (its iframe created on the click):

- **The field.** «… link» (`fl_video_link`, the plugin's `VideoLinkField`) refuses on save any link but one YouTube or
  Vimeo video's (Craft's Link field cannot limit a URL to a provider); `render\views\EmbedView` is the one reader of
  such links.
- **The order.** An uploaded video plays first, then the link, then the poster shows: a file of the site's own depends
  on no third party.
- **Privacy.** Nothing of the provider loads until a visitor plays the video: the poster is the block's or the design's
  sample, never the provider's thumbnail, and the player is the provider's privacy mode (`youtube-nocookie.com`,
  Vimeo's `dnt=1`).
- **Always a player.** A provider's loop would load its iframe with the page, and no pause control of ours could stop
  it, so «Loop» with a link plays as a player.
- **Its play control.** The design's, while the slot plays as a player; else the fragment's `{node}.play`.

## Assumptions to validate

- [x] REST exposes Figma's «Play video» prototype action and its target. Checked on 2026-11-11 with a temporary frame in
      the Ilumnia copy: a clone of «Media / Modular CMS» (its `VIDEO` fill) and a rectangle whose prototype plays it,
      read with `GET /v1/files/<key>/nodes`. The button's `interactions` came back as
      `{trigger: ON_CLICK, actions: [{type: UPDATE_MEDIA_RUNTIME, mediaAction: PLAY, destinationId: <the video>}]}`,
      while the video's fill read `IMAGE` with its poster's `imageRef`. The frame was removed afterwards. So a play
      control declares its target a video on its own, and `#video` is needed only for a video that has no control.
      `SnapshotBuilder` already keeps every node's `interactions`.
- [x] figma-prepare finds every video fill (Plugin API `VIDEO`) and every media-like layer. `listAssets` ran over both
      files on 2026-11-11 (PLAN §39):
      - **the Editor style guide:** its icons, its two «Product demo» images and the Teaser's stand-in;
      - **the Ilumnia copy:** the 33 video fills inside its sets as 5 layers, 15 image layers, and 4 stand-ins (the
        Benefit cards' empty «Media container»).

      Each finding matches what the render shows.
- [x] The poster is the video's own frame. A person drags the video into the layer in Figma (the Plugin API sets no
      video fill), and REST serves its poster frame, which the package ships as the slot's sample (2026-11-11).
- [x] Craft's volume takes the video and its captions: a webm and a WebVTT file uploaded to the Global volume played
      on `/`, the captions shown, and with `preload="none"` the page requested no video until it was played (PLAN §40).
- [ ] «Plays as» per block, defaulting from the design, is what an editor expects. Check it with the owner on `/`.

## Not doing

- **Deducing a video from a name or a play icon.** D11: the source declares, the importer translates. The warning
  points to the fix and decides nothing.
- **Fetching the mp4 from Figma.** REST gives only the poster; the editor uploads the file.
- **A custom player UI** (scrubber, volume). Native controls are accessible and enough for a demo.
- **Autoplay with sound.** Browsers block it, and it fails WCAG 1.4.2.
- **Fixing today's loop here.** It has its own roadmap item (`hc-video-loop-a11y`: WCAG 2.2.2, reduced motion), decided
  apart.

## Open questions

- Is a player with no caption track a plan warning or a site-time warning, and does it render?
- Does «Plays as» live on the block only, or may a preset fix it (a component that is always a player)?
- ~~An embed's privacy: youtube-nocookie and a click-to-load notice, or the site's consent tool?~~ Click to load in the
  provider's privacy mode, with no notice and no consent tool: nothing of the provider loads before a visitor asks
  (phase 3, the owner approved the plan on 2026-11-11). A site with a consent tool may ask for its integration later.
