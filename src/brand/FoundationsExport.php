<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * A Figma file's foundations as the figma-prepare skill exports them (figma-foundations@1, written to
 * fields-library/figma/foundations.json), read for a load into the Brand (FoundationsMerge): its content checked
 * against the fingerprint the export took of it (FoundationsFingerprint), then read into a FigmaFoundations section.
 * The console's figma/foundations and the Brand page read it the same way. Pure.
 *
 * @internal
 */
final class FoundationsExport
{
    // Where the figma-prepare skill writes a file's export, which the console's figma/foundations and the Brand page
    // read.
    public const PATH = '@root/fields-library/figma/foundations.json';

    // The export on disk is not the one the page showed: its content, file or export time changed since.
    public const E_CHANGED = 'export_changed';

    public const MISSING = 'missing';

    public const UNREADABLE = 'unreadable';

    public const REFUSED = 'refused';

    public const INVALID = 'invalid';

    public const READY = 'ready';

    // Pre:  $raw is the export file's text, null when there is no file
    // Post: returns {state, fingerprint, stamp, lines, section, errors, file}: the state MISSING (no file),
    //       UNREADABLE (no JSON object), REFUSED (check()), INVALID (it does not read: errors) or READY (section,
    //       its FigmaFoundations section); fingerprint its content's (null below REFUSED); file the export's
    //       {fileKey, fileName, exportedAt} (null below REFUSED); stamp, for a READY export only, what a load of it
    //       is pinned to: its content's fingerprint with its file and export time, which the fingerprint leaves out
    public static function state(?string $raw): array
    {
        $none = ['fingerprint' => null, 'stamp' => null, 'lines' => [], 'section' => null, 'errors' => [], 'file' => null];
        if ($raw === null) {
            return ['state' => self::MISSING] + $none;
        }
        $export = json_decode($raw, true);
        if (!is_array($export)) {
            return ['state' => self::UNREADABLE] + $none;
        }
        $read = self::read($export);
        $source = is_array($export['source'] ?? null) ? $export['source'] : [];
        $file = ['fileKey' => (string) ($source['fileKey'] ?? ''), 'fileName' => (string) ($source['fileName'] ?? ''), 'exportedAt' => (string) ($source['exportedAt'] ?? '')];
        $state = $read['refused'] ? self::REFUSED : ($read['section'] === null ? self::INVALID : self::READY);
        $stamp = $state === self::READY ? sha1(json_encode([$read['fingerprint'], $file['fileKey'], $file['exportedAt']], JSON_THROW_ON_ERROR)) : null;

        return ['state' => $state, 'fingerprint' => $read['fingerprint'], 'stamp' => $stamp, 'lines' => $read['lines'], 'section' => $read['section'], 'errors' => $read['errors'], 'file' => $file];
    }

    // Pre:  $export is a decoded foundations export
    // Post: returns ['refused' => whether its content is not the one its fingerprint was taken of, 'fingerprint' => its
    //       content's fingerprint, 'lines' => what it read (its sections' entries) and its fingerprint: as exported,
    //       refused (with what to do), or none in the file (an export written by hand, or before the fingerprint)]
    public static function check(array $export): array
    {
        $count = static fn (string $section): int => is_array($export[$section] ?? null) ? count($export[$section]) : 0;
        $lines = [sprintf('read: %d collections, %d variables, %d text styles, %d paint styles', $count('collections'), $count('variables'), $count('textStyles'), $count('paintStyles'))];
        $fingerprint = FoundationsFingerprint::of($export);
        $given = $export['fingerprint'] ?? null;
        if (!is_string($given) || $given === '') {
            $lines[] = "fingerprint: none in the file (written by hand, or exported before the fingerprint); its content's is {$fingerprint}";

            return ['refused' => false, 'fingerprint' => $fingerprint, 'lines' => $lines];
        }
        if ($given !== $fingerprint) {
            $lines[] = "This file is not the export Figma gave: it was exported with the fingerprint {$given}, and its content's is {$fingerprint}. An entry was dropped or a value written wrong: export the foundations again and write the result whole, unchanged.";

            return ['refused' => true, 'fingerprint' => $fingerprint, 'lines' => $lines];
        }
        $lines[] = "fingerprint: {$fingerprint}, as exported";

        return ['refused' => false, 'fingerprint' => $fingerprint, 'lines' => $lines];
    }

    // Pre:  $export is a decoded foundations export
    // Post: returns check()'s answer with 'section' => its FigmaFoundations section (fromExport()), or null when it is
    //       refused or does not read, and 'errors' => why it does not read
    public static function read(array $export): array
    {
        $check = self::check($export);
        if ($check['refused']) {
            return $check + ['section' => null, 'errors' => []];
        }
        $result = FigmaFoundations::fromExport($export);

        return $check + ['section' => $result['figma'], 'errors' => $result['errors']];
    }
}
