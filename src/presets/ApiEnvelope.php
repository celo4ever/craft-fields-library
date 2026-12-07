<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\brand\FoundationsExport;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The JSON envelope of every v2 API response (docs/specs/P2-CONTRACTS.md §3):
 * {ok, data?, errors?: [{path, code, message}], warnings?: [{path, code, message}]}, plus the access gate,
 * the status mapping and the encoder the controllers send bodies with. It is the one place an outcome
 * becomes an HTTP status: services return an Outcome, a WriteResult or a BatchReport, and the API layer
 * (ApiActions and the controllers) answers them through fromOutcome(), fromWriteResult() and fromReport().
 *
 * @internal
 */
final class ApiEnvelope
{
    public const PERMISSION = 'accessPlugin-fields-library';

    // Action ids that write; they are refused while presets are read-only. 'import' is a write unless dry-run.
    // The review and the import line's actions write DB-only workflow state, never Project Config, so they are
    // allowed while read-only.
    // 'import-form' writes an import's package and its migration (FormPlacementApi); 'import-drop', 'import-remove' and
    // 'line-remove-imports' delete what an import brought, its files included (ImportRemovalApi); the structure actions write a
    // component of the site's own and its migration, or a draft's scratch folder (StructureApi).
    public const WRITE_ACTIONS = ['create', 'update', 'duplicate', 'delete', 'import', 'import-form', 'import-drop', 'import-remove', 'line-remove-imports', 'structure-preview', 'structure-create', 'structure-apply'];

    // Action ids that only answer POST.
    public const POST_ACTIONS = ['validate', 'create', 'update', 'duplicate', 'delete', 'import', 'review', 'line-sync', 'line-forget', 'line-check', 'line-verdict', 'line-problem', 'line-move', 'line-close', 'line-deliver', 'import-form', 'import-drop', 'import-remove', 'line-remove-imports', 'structure-preview', 'structure-create', 'structure-apply'];

    public const E_METHOD = 'method_not_allowed';

    public const E_BAD_JSON = 'invalid_json';

    public const E_SERVER = 'server_error';

    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;

    // Pre:  none
    // Post: returns {ok: true, data?, warnings?}; data is omitted when null, warnings when empty
    public static function success(mixed $data = null, array $warnings = []): array
    {
        $body = ['ok' => true];
        if ($data !== null) {
            $body['data'] = $data;
        }
        if ($warnings !== []) {
            $body['warnings'] = array_values($warnings);
        }

        return $body;
    }

    // Pre:  $errors is a list of ValidationOutcome::error() entries
    // Post: returns {ok: false, data?, errors, warnings?}
    public static function failure(array $errors, array $warnings = [], mixed $data = null): array
    {
        $body = ['ok' => false];
        if ($data !== null) {
            $body['data'] = $data;
        }
        $body['errors'] = array_values($errors);
        if ($warnings !== []) {
            $body['warnings'] = array_values($warnings);
        }

        return $body;
    }

    // Pre:  none
    // Post: returns ['status' => $status, 'body' => failure envelope with one error]
    public static function error(int $status, string $code, string $message, string $path = ''): array
    {
        return ['status' => $status, 'body' => self::failure([ValidationOutcome::error($path, $code, $message)])];
    }

    // Pre:  $actionId is the controller action id; $isPost says whether the request is a POST; $dryRun is
    //       true for an import dry run; $licence is DesignAccess::reason() while the licence locks the design
    //       tools, else null
    // Post: returns null when the request may proceed, else ['status', 'body' => failure envelope], checked
    //       in this order: 403 'forbidden' without the plugin permission; 405 'method_not_allowed' for a
    //       POST_ACTIONS action reached without POST; 403 'unlicensed' (unlicensed()) for a POST but a
    //       validation or a dry run while the licence locks; 403 'read_only' (with the reason) for a write action
    //       while presets are read-only
    public static function gate(string $actionId, bool $isPost, bool $hasPermission, bool $canEdit, bool $dryRun = false, ?string $licence = null): ?array
    {
        if (!$hasPermission) {
            return self::error(403, PresetManager::E_FORBIDDEN, 'You need the “' . self::PERMISSION . '” permission.');
        }

        if (in_array($actionId, self::POST_ACTIONS, true) && !$isPost) {
            return self::error(405, self::E_METHOD, "The '{$actionId}' endpoint only accepts POST.");
        }

        $locked = self::unlicensed($actionId, $isPost && !($actionId === 'import' && $dryRun), $licence, ['validate']);
        if ($locked !== null) {
            return $locked;
        }

        $writes = in_array($actionId, self::WRITE_ACTIONS, true) && !($actionId === 'import' && $dryRun);
        if ($writes && !$canEdit) {
            return self::error(403, PresetManager::E_READ_ONLY, PresetManager::READ_ONLY_REASON);
        }

        return null;
    }

    // Pre:  $actionId is a controller action id; $isPost says whether the request is a POST that writes; $licence is
    //       DesignAccess::reason() while the licence locks the design tools, else null; $exempt are the POST actions
    //       that write nothing (a validation)
    // Post: returns null unless the licence locks and the request is a POST outside $exempt, then the 403
    //       'unlicensed' envelope with $licence: every design write, the import line's included, waits for a licence
    public static function unlicensed(string $actionId, bool $isPost, ?string $licence, array $exempt = []): ?array
    {
        if ($licence === null || !$isPost || in_array($actionId, $exempt, true)) {
            return null;
        }

        return self::error(403, DesignAccess::E_UNLICENSED, $licence);
    }

    // Pre:  $errors is a list of ValidationOutcome::error() entries from a failed operation
    // Post: returns the HTTP status for them: 403 for read_only/forbidden; 409 for version_conflict and for the
    //       import line's state refusals (an Ok while problems are unresolved, a verdict on an item not imported, a
    //       measurement of an import without its plan, forgetting a file still imported from);
    //       502 when Figma refused a file the line read, 503 when the line's tables are missing or Figma cannot be
    //       read from this site; 404 when every error is not_found or unknown_component; else 400
    public static function statusFor(array $errors): int
    {
        $codes = array_column($errors, 'code');
        if (array_intersect($codes, [PresetManager::E_READ_ONLY, PresetManager::E_FORBIDDEN, DesignAccess::E_UNLICENSED]) !== []) {
            return 403;
        }
        if (array_intersect($codes, [PresetVersion::E_CONFLICT, FoundationsExport::E_CHANGED, Line::E_UNRESOLVED, Line::E_NOT_IMPORTED, LineApi::E_NO_PLAN, LineApi::E_IMPORTED]) !== []) {
            return 409;
        }
        if (in_array(LineApi::E_FIGMA_REFUSED, $codes, true)) {
            return 502;
        }
        if (array_intersect($codes, [LineApi::E_UNAVAILABLE, LineApi::E_FIGMA_UNAVAILABLE]) !== []) {
            return 503;
        }
        if ($codes !== [] && array_diff($codes, [PresetManager::E_NOT_FOUND, PresetManager::E_UNKNOWN_COMPONENT]) === []) {
            return 404;
        }

        return 400;
    }

    // Pre:  none
    // Post: returns ['status', 'body'] for a service outcome: 200 with its data and warnings on success,
    //       else statusFor() of its errors with the errors, the warnings and the data the refusal carries
    public static function fromOutcome(Outcome $outcome): array
    {
        if ($outcome->ok) {
            return ['status' => 200, 'body' => self::success($outcome->data, $outcome->warnings)];
        }

        return ['status' => self::statusFor($outcome->errors), 'body' => self::failure($outcome->errors, $outcome->warnings, $outcome->data)];
    }

    // Pre:  none
    // Post: returns ['status', 'body'] for a write result: 200 with the preset as data on success; 409 with
    //       the errors and the usage as data for a write refused because the preset is in use (API5); else
    //       statusFor() with the errors
    public static function fromWriteResult(WriteResult $result): array
    {
        if ($result->preset !== null) {
            return ['status' => 200, 'body' => self::success(self::presetData($result->preset), $result->warnings)];
        }
        if ($result->usage !== null) {
            return ['status' => 409, 'body' => self::failure($result->errors, $result->warnings, $result->usage)];
        }

        return ['status' => self::statusFor($result->errors), 'body' => self::failure($result->errors, $result->warnings)];
    }

    // Pre:  none
    // Post: returns ['status', 'body'] for a batch report: data is the report; errors are the report's
    //       batch-level and item errors, warnings its item warnings (both with item-prefixed paths); 200
    //       when ok, else statusFor() of those errors
    public static function fromReport(BatchReport $report): array
    {
        $data = self::reportData($report);
        $warnings = $report->allWarnings();
        if ($report->ok()) {
            return ['status' => 200, 'body' => self::success($data, $warnings)];
        }
        $errors = $report->allErrors();

        return ['status' => self::statusFor($errors), 'body' => self::failure($errors, $warnings, $data)];
    }

    // Pre:  $result is ['status', 'body'] of an endpoint whose success data is one preset payload, or a
    //       list of them when $list
    // Post: returns $result with 'version' (PresetVersion) added to every preset payload of a successful
    //       body; failures are returned unchanged
    public static function withVersions(array $result, bool $list = false): array
    {
        $data = $result['body']['data'] ?? null;
        if (($result['body']['ok'] ?? false) !== true || !is_array($data)) {
            return $result;
        }
        $result['body']['data'] = $list ? array_map(PresetVersion::withVersion(...), $data) : PresetVersion::withVersion($data);

        return $result;
    }

    // Pre:  none
    // Post: returns $report->toArray() with counts as a \stdClass when empty, so it encodes as {}
    public static function reportData(BatchReport $report): array
    {
        $data = $report->toArray();
        if ($data['counts'] === []) {
            $data['counts'] = new \stdClass();
        }

        return $data;
    }

    // Pre:  none
    // Post: returns $preset->toArray() with settings as a JSON value whose maps are \stdClass (empty maps
    //       encode as {})
    public static function presetData(Preset $preset): array
    {
        $data = $preset->toArray();
        $data['settings'] = self::settingsValue($preset->settings);

        return $data;
    }

    // Pre:  $settings is a settings object (maps and scalars only)
    // Post: returns it with every array converted to \stdClass, recursively
    public static function settingsValue(array $settings): \stdClass
    {
        $object = new \stdClass();
        foreach ($settings as $key => $value) {
            $object->{(string) $key} = is_array($value) ? self::settingsValue($value) : $value;
        }

        return $object;
    }

    // Pre:  $body is an envelope built by this class (arrays, scalars and \stdClass only)
    // Post: returns its JSON text with JSON_FLAGS; throws \JsonException for a value JSON cannot encode
    public static function encode(array $body): string
    {
        return json_encode($body, self::JSON_FLAGS | JSON_THROW_ON_ERROR);
    }

    // Pre:  none
    // Post: returns true for a query/option flag spelled 1, true, yes or on (any case), else false
    public static function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return is_scalar($value) && in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}
