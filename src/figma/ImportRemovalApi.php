<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\packages\structure\StructureApi;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\presets\WriteResult;

// The CP's Imports pages delete what an import brought (docs/figma/CONTRACTS.md §7, the user guide's «Updating an
// import»): POST api/imports/<component>/presets/<preset>/drop takes one style preset out of the import for good,
// POST api/imports/<component>/remove removes the imported component and POST api/line/files/<fileKey>/remove-imports
// every component imported from that Figma file, as figma/remove does. Each writes Project Config and the import's
// files, so it is an admin's action where admin changes are allowed (ApiEnvelope::WRITE_ACTIONS), and a removal, which
// cannot be undone, also asks for an elevated session. Pure over its rebuild, its removal and the preset domain.
/** @internal */
final class ImportRemovalApi
{
    public const E_DEFAULT = 'import_default';
    public const E_REMOVE_FAILED = 'remove_failed';

    // Pre:  $isImport says whether $handle is an imported component
    // Post: returns ['status', 'body']: 200 with {preset, uid, files (the package files written), removed (those removed)}
    //       once the preset left the import (Rebuild::dropPreset(): overrides.json drops it and the import is built
    //       again) and its stored copy is deleted; 403 'forbidden' for a user who is not an admin; 404 'not_found' for
    //       a component that is no import or a preset it does not hold; 409 'import_default' for its default preset;
    //       409 'in_use' with the usage while something uses it (PresetManager::deleteRefusal()); 409 with the
    //       rebuild's reason ('snapshot', 'missing', 'plan', the build's) when the import cannot be built again, and
    //       then nothing is changed
    public static function dropPreset(Rebuild $rebuild, PresetManager $manager, string $handle, string $preset, bool $isAdmin, bool $isImport): array
    {
        if (!$isAdmin) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, "Deleting an imported preset writes the import's files: an admin's action.");
        }
        if (!$isImport) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "'{$handle}' is not an imported component.", 'component');
        }
        $uid = $rebuild->presetUid($handle, $preset);
        if ($uid !== null && $preset !== 'default') {
            $refusal = $manager->deleteRefusal($uid);
            if ($refusal !== null) {
                return ApiEnvelope::fromWriteResult($refusal);
            }
        }
        $report = $rebuild->dropPreset($handle, $preset);
        $refused = $report['refused'];
        if ($refused !== null) {
            $code = ['default' => self::E_DEFAULT, 'not_found' => PresetManager::E_NOT_FOUND, 'own' => PresetManager::E_NOT_FOUND][$refused['reason']] ?? "import_{$refused['reason']}";
            $errors = array_map(static fn (string $message): array => ValidationOutcome::error('', $code, $message), $refused['messages']);

            return ['status' => $code === PresetManager::E_NOT_FOUND ? 404 : 409, 'body' => ApiEnvelope::failure($errors)];
        }
        $deleted = $manager->delete((string) $report['uid']);
        if (!$deleted->ok) {
            return ApiEnvelope::fromWriteResult($deleted);
        }
        $build = $report['build'];

        return ['status' => 200, 'body' => ApiEnvelope::success([
            'preset' => $preset,
            'uid' => $report['uid'],
            'files' => array_keys(array_filter($build['files'], static fn (string $state): bool => $state !== 'unchanged')),
            'removed' => $build['removed'],
        ])];
    }

    // Pre:  none
    // Post: returns ['status', 'body'] for removing the imported component $handle (ImportRemoval::remove()): 200 with
    //       {removed: [$handle], lines, warnings}; 403 'forbidden' for a user who is not an admin, 403 'elevated_session'
    //       without an elevated session; 404 'not_found' for a component that is no import; 409 'in_use' with the
    //       usage while content or presets use it, nothing removed; 409 'remove_failed' with the steps' lines when a
    //       step fails, the package then kept
    public static function removeImport(ImportRemoval $removal, string $handle, bool $isAdmin, bool $elevated): array
    {
        if (($gate = self::gate($isAdmin, $elevated)) !== null) {
            return $gate;
        }
        if (!$removal->isImport($handle)) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "'{$handle}' is not an imported component.", 'component');
        }

        return self::removeAll($removal, [$handle]);
    }

    // Pre:  none
    // Post: returns ['status', 'body'] for removing every component imported from Figma file $fileKey: 200 with
    //       {removed: handles, lines, warnings}; 403 as removeImport(); 404 'not_found' when nothing is imported from it;
    //       409 'in_use' with {components: {<handle>: usage}} while any of them is used, nothing removed; 409
    //       'remove_failed' with {removed, failed, lines} when a step fails, the ones before it removed
    public static function removeFileImports(ImportRemoval $removal, string $fileKey, bool $isAdmin, bool $elevated): array
    {
        if (($gate = self::gate($isAdmin, $elevated)) !== null) {
            return $gate;
        }
        $handles = $removal->handlesOf($fileKey);
        if ($handles === []) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No component is imported from the Figma file {$fileKey}.", 'fileKey');
        }

        return self::removeAll($removal, $handles);
    }

    // Pre:  none
    // Post: the refusal for a user who may not remove an import, or null
    private static function gate(bool $isAdmin, bool $elevated): ?array
    {
        if (!$isAdmin) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, "Removing an import deletes its presets, content model and files: an admin's action.");
        }
        if (!$elevated) {
            return ApiEnvelope::error(403, StructureApi::E_ELEVATED, 'Removing an import cannot be undone: confirm your password first.');
        }

        return null;
    }

    // Pre:  $handles are imported components
    // Post: every one is checked before any goes (ImportRemoval::refusals()), then each is removed in order; returns
    //       the response removeImport() and removeFileImports() describe
    private static function removeAll(ImportRemoval $removal, array $handles): array
    {
        $refusals = $removal->refusals($handles);
        if ($refusals !== []) {
            if (count($handles) === 1) {
                return ApiEnvelope::fromWriteResult($refusals[$handles[0]]);
            }
            $errors = [];
            foreach ($refusals as $handle => $refusal) {
                foreach ($refusal->errors as $error) {
                    $errors[] = ['path' => $handle] + $error;
                }
            }
            $status = array_filter($refusals, static fn (WriteResult $r): bool => $r->usage === null) === [] ? 409 : ApiEnvelope::statusFor($errors);

            return ['status' => $status, 'body' => ApiEnvelope::failure($errors, [], ['components' => array_map(static fn (WriteResult $r): ?array => $r->usage, $refusals)])];
        }
        $lines = [];
        $warnings = [];
        $removed = [];
        foreach ($handles as $handle) {
            $ok = $removal->remove(
                $handle,
                static function (string $line) use (&$lines, $handle): void {
                    $lines[] = "{$handle}: {$line}";
                },
                static function (string $line) use (&$warnings, $handle): void {
                    $warnings[] = ['path' => $handle, 'code' => 'left_behind', 'message' => $line];
                },
            );
            if (!$ok) {
                $error = ValidationOutcome::error($handle, self::E_REMOVE_FAILED, "{$handle} was not removed: " . implode(' ', array_slice($lines, -1)));

                return ['status' => 409, 'body' => ApiEnvelope::failure([$error], $warnings, ['removed' => $removed, 'failed' => $handle, 'lines' => $lines])];
            }
            $removed[] = $handle;
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(['removed' => $removed, 'lines' => $lines], $warnings)];
    }
}
