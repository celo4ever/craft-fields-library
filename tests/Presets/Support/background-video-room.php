<?php

// The verdict of every shipped preset whose block holds a background video's pause control (BackgroundVideoRoomTest,
// docs/specs/A11Y.md): 'room', the Bottom padding its block takes With a background video, or 'clear' and what the
// measure found nearest the control's focus ring without one. The measure: Chromium, WebKit and Firefox, the default
// Brand, at 390, 768, 1024, 1280 and 1536 px, each block with its texts, one button, a background video and a picture
// video; a Section's with one Content › Image right module, the module whose picture reaches the corner (2026-12-18).

// Pre:  none
// Post: returns 'component/handle' => ['room'] or ['clear', the measure's reason]
function fl_bvr_verdicts(): array
{
    return [
        'content/card' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («We design offices, homes and shops…»), 79.7 px from the ring (Chromium, 768 px).'],
        'content/image-left' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («We design offices, homes and shops…»), 45 px from the ring (Chromium, 768 px).'],
        'content/image-right' => ['room'],
        'content/stacked' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («We design offices, homes and shops…»), 45 px from the ring (Chromium, 390 px).'],
        'cta/media-left' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is the link «See our work», 50 px from the ring (Chromium, 390 px).'],
        'cta/media-top' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («Spaces that work as hard as you do»), 37.8 px from the ring (Firefox, 768 px).'],
        'cta/text-center' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («Spaces that work as hard as you do»), 37.8 px from the ring (Firefox, 768 px).'],
        'cta/text-left' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of text («Spaces that work as hard as you do»), 46.9 px from the ring (Firefox, 768 px).'],
        'hero/centered' => ['room'],
        'hero/full-screen' => ['room'],
        'hero/split' => ['room'],
        'section/band-dark-wave' => ['room'],
        'section/band-slant' => ['room'],
        'section/popup-centered' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is the module\'s picture, 103.8 px from the ring (Chromium, 1024 px). The Section rows hold one content/image-right module. That module is the one whose picture reaches the corner; another module would meet less or the same.'],
        'section/popup-full' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is the module\'s picture, 116.1 px from the ring (Chromium, 1280 px). The Section rows hold one content/image-right module. That module is the one whose picture reaches the corner; another module would meet less or the same.'],
        'section/popup-side' => ['clear', 'Clear at 390, 768, 1024, 1280 and 1536 px in Chromium, WebKit and Firefox: the nearest is a line of the module\'s text, 85 px from the ring (Chromium, 768 px). The Section rows hold one content/image-right module. That module is the one whose picture reaches the corner; another module would meet less or the same.'],
        'section/sticky-bar' => ['room'],
        'section/vertical-default' => ['room'],
        'section/vertical-none' => ['room'],
        'section/vertical-wide' => ['room'],
    ];
}
