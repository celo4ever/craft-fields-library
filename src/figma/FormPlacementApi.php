<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

// POST api/imports/<component>/form: the preset editor's «Form» section marks, moves or removes the form's place in an
// imported component, as figma/form does (Rebuild::placeForm(); docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2). It
// writes the import's package and its migration, which a person applies (Utilities → Migrations, or craft up), so it is
// an admin's action where admin changes are allowed (ApiEnvelope::WRITE_ACTIONS). Pure over its rebuild.
/** @internal */
final class FormPlacementApi
{
    // Pre:  $body is the decoded request body: {node, place} to place the form, {remove: true} to take it out;
    //       $isImport says whether $handle is an imported component
    // Post: returns ['status', 'body']: 200 with {form ({node, place} or null), migration (the new migration's file, or
    //       null when the content model is unchanged), files (the package files written), removed (those removed),
    //       apply (whether a migration waits)}; 403 'forbidden' for a user who is not an admin; 404 'not_found' for a
    //       component that is no import; 400 'form_node' (with the containers that may hold it, data.places) or
    //       'form_place' for a bad request; 409 'form_missing', 'form_snapshot' (a pull its package was not built from
    //       waits), 'form_plan', 'form_handle' or 'form_conflicts' when the import cannot be planned or built, and
    //       then nothing is changed
    public static function respond(Rebuild $rebuild, string $handle, mixed $body, bool $isAdmin, bool $isImport): array
    {
        if (!$isAdmin) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, "Placing a form writes the import's files and a migration: an admin's action.");
        }
        if (!$isImport) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "'{$handle}' is not an imported component.", 'component');
        }
        $body = is_array($body) ? $body : [];
        $remove = ($body['remove'] ?? false) === true;
        $report = $rebuild->placeForm(
            $handle,
            $remove ? null : (is_string($body['node'] ?? null) ? $body['node'] : ''),
            is_string($body['place'] ?? null) ? $body['place'] : 'end',
        );

        $refused = $report['refused'];
        if ($refused !== null) {
            $path = in_array($refused['reason'], ['node', 'place'], true) ? $refused['reason'] : '';
            $errors = array_map(static fn (string $message): array => ValidationOutcome::error($path, "form_{$refused['reason']}", $message), $refused['messages']);

            return [
                'status' => $path === '' ? 409 : 400,
                'body' => ApiEnvelope::failure($errors, [], isset($refused['places']) ? ['places' => $refused['places']] : null),
            ];
        }
        $build = $report['build'];

        return ['status' => 200, 'body' => ApiEnvelope::success([
            'form' => $report['form'],
            'migration' => $build['written'] ? $build['migration'] : null,
            'files' => array_keys(array_filter($build['files'], static fn (string $state): bool => $state !== 'unchanged')),
            'removed' => $build['removed'],
            'apply' => $build['written'],
        ])];
    }
}
