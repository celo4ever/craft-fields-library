<?php

namespace celo4ever\fieldslibrary\packages;

use celo4ever\fieldslibrary\helpers\StableUid;

/**
 * The content model of a component package, its content-model.json (docs/specs/P2-CONTRACTS.md §1.5): the Craft
 * objects PackageInstaller applies for it, all made of the kit's bundled fields so the package installs on any
 * Fields Library site. A developer's package is a SCHEMA document; the importer's packages carry IMPORT_SCHEMA, the
 * same shape. A document may leave out every uid: complete() derives each from the package handle and the object's
 * place, as the importer's Build does, so applying the same file again addresses the same objects.
 *
 * @internal
 */
final class PackageModel
{
    public const SCHEMA = 'content-model@1';

    /** The content model the Figma importer writes (figma\build\PackageBuilder), of the same shape. */
    public const IMPORT_SCHEMA = 'figma-content-model@1';

    // The kit: content kind => the handle of the bundled field its instances use. An image takes
    // fl_image_video, which allows images and videos: Figma's REST API reports a video fill as its poster
    // image, so any image slot can hold the video the editor uploads, and the image fragment plays it.
    public const KIT = [
        'text' => 'fl_simpleLabel',
        'longText' => 'fl_excerpt',
        'richText' => 'fl_simple_rich_text',
        // A short text or a title with bold, italic, links or text marks: an editor with no block (TEXT-MARKS.md).
        'inlineText' => 'fl_inline_text',
        'link' => 'fl_link',
        'image' => 'fl_image_video',
        'switch' => 'fl_light_switch',
        // A module's «Title tag» (P12): its block chooses its main heading's HTML tag.
        'headingTag' => 'fl_heading_tag',
        // A form of the site's forms plugin, by handle, where a person placed one after the import (model.form).
        'form' => 'fl_form',
        // A video slot's poster (images only), its captions (one WebVTT file), «Plays as», the block's choice of a
        // loop or a player, and its YouTube or Vimeo link (docs/figma/MEDIA-ASSETS.md); its video is an image kit's
        // fl_image_video.
        'poster' => 'fl_image',
        'captions' => 'fl_video_captions',
        'videoMode' => 'fl_video_mode',
        'videoLink' => 'fl_video_link',
        // An animated scene pasted in the block, drawn instead of an image slot's image (docs/specs/ANIMATIONS.md).
        'animation' => 'fl_animation',
    ];

    /** The kind of a field spec that holds a list: its Matrix field, declared under 'lists'. */
    public const LIST = 'list';

    // Pre:  $dir is a package directory named after its handle
    // Post: returns complete() of its content-model.json; throws \InvalidArgumentException when the file is missing,
    //       is not JSON, or is no SCHEMA or IMPORT_SCHEMA document
    public static function read(string $dir): array
    {
        $path = rtrim($dir, '/') . '/content-model.json';
        if (!is_file($path)) {
            throw new \InvalidArgumentException("Missing content model {$path}.");
        }

        return self::complete(basename($dir), self::decode((string) file_get_contents($path)));
    }

    // Pre:  none
    // Post: returns the decoded document when it is a map whose 'schema' is SCHEMA or IMPORT_SCHEMA; throws
    //       \InvalidArgumentException naming the problem otherwise
    public static function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException("The content model is not JSON: {$e->getMessage()}.");
        }
        if (!is_array($data) || !in_array($data['schema'] ?? null, [self::SCHEMA, self::IMPORT_SCHEMA], true)) {
            $found = is_array($data) ? json_encode($data['schema'] ?? null) : gettype($data);
            throw new \InvalidArgumentException('Expected a ' . self::SCHEMA . " content model, found schema {$found}.");
        }

        return $data;
    }

    // Pre:  $model is a content model document of package $handle, its uids given or not
    // Post: returns $model with 'component' set to $handle and every uid it leaves out derived
    //       (StableUid::forFigmaImport(), keyed by the object's place: 'entryType', 'presetField', 'layout:<handle>' (a
    //       list's by its Matrix field's handle), 'list:<prop>', …); a uid it gives is kept, and so is the presetField's component when given; 'lists' is
    //       left out when there are none
    public static function complete(string $handle, array $model): array
    {
        $uid = static fn (string $key): string => StableUid::forFigmaImport($handle, $key);
        $out = ['component' => $handle] + $model;
        if (isset($model['globalSet'])) {
            $out['globalSet'] = $model['globalSet'] + ['uid' => $uid('globalSet')];
        } elseif (isset($model['entryType'])) {
            $out['entryType'] = $model['entryType'] + ['uid' => $uid('entryType')];
        }
        $out['presetField'] = ($model['presetField'] ?? []) + ['uid' => $uid('presetField'), 'component' => $handle];
        // A list's field has no handle of its own, so it is keyed by its Matrix field's: two lists never share a uid.
        $out['fields'] = array_map(static fn (array $field): array => $field + ['uid' => $uid('layout:' . ($field['handle'] ?? $field['field'] ?? ''))], $model['fields'] ?? []);
        unset($out['lists']);
        foreach ($model['lists'] ?? [] as $list) {
            $key = 'list:' . ($list['prop'] ?? '');
            $out['lists'][] = [
                'field' => ($list['field'] ?? []) + ['uid' => $uid($key)],
                'entryType' => ($list['entryType'] ?? []) + ['uid' => $uid("{$key}:entryType")],
                'fields' => array_map(static fn (array $field): array => $field + ['uid' => $uid("{$key}:layout:" . ($field['handle'] ?? ''))], $list['fields'] ?? []),
            ] + $list;
        }

        return $out;
    }
}
