<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The v2 preset API endpoints (docs/specs/P2-CONTRACTS.md §3) as plain functions of their inputs, so they run
 * against fakes; controllers\ApiController only reads the request, runs the access gate and sends what
 * these return. Every method returns ['status' => HTTP status, 'body' => ApiEnvelope body]: this class and
 * the controllers are the API layer, which maps the manager's results to responses through ApiEnvelope.
 *
 * @internal
 */
final class ApiActions
{
    public const UPDATABLE = ['variant', 'handle', 'name', 'settings', 'sortOrder', 'isDefault'];

    // Pre:  none
    // Post: the actions run against $manager and its catalog
    public function __construct(private readonly PresetManager $manager)
    {
    }

    // Pre:  none
    // Post: GET api/components: 200 with the summary of every discovered component, in discovery order; a
    //       component whose manifest fails to load is left out and named in a 'component_unavailable'
    //       warning at 'component'
    public function components(): array
    {
        $catalog = $this->manager->catalog();
        $list = [];
        $warnings = [];
        foreach ($catalog->handles() as $handle) {
            try {
                $view = $catalog->component($handle);
            } catch (\RuntimeException $e) {
                $warnings[] = ValidationOutcome::warning('component', PresetManager::W_COMPONENT_UNAVAILABLE, "Component '{$handle}' failed to load: " . $e->getMessage());
                continue;
            }
            if ($view !== null) {
                $list[] = $view->summary();
            }
        }

        return ['status' => 200, 'body' => ApiEnvelope::success($list, $warnings)];
    }

    // Pre:  none
    // Post: GET api/components/<c>: 200 with the normalized manifest, or 404 'unknown_component'
    public function component(string $handle): array
    {
        $view = $this->manager->catalog()->component($handle);
        if ($view === null) {
            return self::unknownComponent($handle);
        }

        return ['status' => 200, 'body' => ApiEnvelope::success($view->manifestJson())];
    }

    // Pre:  none
    // Post: GET api/components/<c>/schema[?variant=]: 200 with the JSON Schema 2020-12 document of the
    //       component's settings (every variant, or only $variant), or 404 for an unknown component or
    //       variant
    public function schema(string $handle, ?string $variant = null): array
    {
        $catalog = $this->manager->catalog();
        $view = $catalog->component($handle);
        if ($view === null) {
            return self::unknownComponent($handle);
        }
        if ($variant !== null && !$view->hasVariant($variant)) {
            return ApiEnvelope::error(404, PresetManager::E_UNKNOWN_VARIANT, "Component '{$handle}' has no variant '{$variant}'.", 'variant');
        }

        $schema = (new SchemaExporter($catalog->registry()))->export($view, $variant);

        return ['status' => 200, 'body' => ApiEnvelope::success($schema)];
    }

    // Pre:  none
    // Post: GET api/controls: 200 with the control registry (built with the site's token sets)
    public function controls(): array
    {
        return ['status' => 200, 'body' => ApiEnvelope::success($this->manager->catalog()->registry()->toJsonValue())];
    }

    // Pre:  none
    // Post: GET api/presets[?component=&uid=&handle=]: 200 with the matching stored presets: the one with
    //       $uid, the one of $component with $handle, those of $component, or all; 400 when $handle comes
    //       without $component
    public function presets(?string $component = null, ?string $uid = null, ?string $handle = null): array
    {
        if ($uid !== null) {
            $preset = $this->manager->byUid($uid);
            $presets = ($preset !== null && ($component === null || $preset->component === $component)) ? [$preset] : [];
        } elseif ($handle !== null) {
            if ($component === null) {
                return ApiEnvelope::error(400, PresetManager::E_REQUIRED, "Filtering by 'handle' needs 'component'.", 'component');
            }
            $preset = $this->manager->byHandle($component, $handle);
            $presets = $preset !== null ? [$preset] : [];
        } else {
            $presets = $this->manager->all($component);
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(array_map(ApiEnvelope::presetData(...), $presets))];
    }

    // Pre:  none
    // Post: GET api/presets/export[?component=&uid=]: 200 with the preset file (PresetExport) of the preset $uid
    //       names, $component's presets or every preset, and its warnings; 404 when $uid names no preset or
    //       $component no component; never writes, so it answers while read-only
    public function export(?string $component, ?string $uid, string $site, string $savedAt): array
    {
        if ($component !== null && $this->manager->catalog()->component($component) === null) {
            return ApiEnvelope::error(404, PresetManager::E_UNKNOWN_COMPONENT, "No component '{$component}'.", 'component');
        }
        $export = $this->manager->export($component, $uid, $site, $savedAt);
        if ($export === null) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No preset {$uid}.", 'uid');
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(PresetExport::jsonValue($export['file']), $export['warnings'])];
    }

    // Pre:  $body is the decoded request body
    // Post: POST api/presets/validate with {component, variant, settings}: 200 with {settings} in canonical
    //       stored form and the reference warnings, or 400 with the errors; settings errors and warnings
    //       sit under 'settings.'; never writes
    public function validate(mixed $body): array
    {
        $parsed = PresetPayload::single($body, ['component', 'variant'], true);
        if ($parsed['errors'] !== []) {
            return ['status' => 400, 'body' => ApiEnvelope::failure($parsed['errors'])];
        }
        $data = $parsed['data'];

        $outcome = $this->manager->validateSettings($data['component'], $data['variant'], $data['settings'])
            ->withPathPrefix('settings', ['component', 'variant']);
        if (!$outcome->ok()) {
            $errors = $outcome->errors();

            return ['status' => ApiEnvelope::statusFor($errors), 'body' => ApiEnvelope::failure($errors, $outcome->warnings())];
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(['settings' => ApiEnvelope::settingsValue($outcome->normalized())], $outcome->warnings())];
    }

    // Pre:  $body is the decoded request body
    // Post: POST api/presets with {component, variant, handle, name, settings, uid?, sortOrder?, isDefault?}:
    //       saves a new 'user' preset (as the default, clearing the previous one, when isDefault) and
    //       returns 200 with it; 400 with the errors (or an existing uid), writes nothing
    public function create(mixed $body): array
    {
        $parsed = PresetPayload::single($body);
        if ($parsed['errors'] !== []) {
            return ['status' => 400, 'body' => ApiEnvelope::failure($parsed['errors'])];
        }
        $data = $parsed['data'];
        if (isset($data['uid']) && $this->manager->byUid($data['uid']) !== null) {
            return ApiEnvelope::error(400, PresetManager::E_DUPLICATE, "A preset with uid {$data['uid']} already exists; update it instead.", 'uid');
        }

        $preset = new Preset(
            $data['uid'] ?? '',
            $data['component'],
            $data['variant'],
            $data['handle'],
            $data['name'],
            $data['settingsVersion'] ?? 1,
            $data['settings'],
            $data['sortOrder'] ?? null,
            Preset::SOURCE_USER,
            null,
            isDefault: $data['isDefault'] ?? false,
        );

        return ApiEnvelope::fromWriteResult($this->manager->save($preset));
    }

    // Pre:  $body is the decoded request body
    // Post: POST api/presets/<uid> with any of {variant, handle, name, settings, sortOrder, isDefault}
    //       (component and uid, when present, must match the stored preset): saves the stored preset with
    //       those fields replaced (settings replaced whole) and returns 200 with it; 404 for an unknown
    //       uid; 409 'in_use' with the usage as data when it removes isDefault from its component's default
    //       while content or presets rely on it (PresetManager::save()); 400 with the errors otherwise
    public function update(string $uid, mixed $body): array
    {
        $existing = $this->manager->byUid($uid);
        if ($existing === null) {
            return self::notFound($uid);
        }

        $parsed = PresetPayload::single($body, [], false);
        if ($parsed['errors'] !== []) {
            return ['status' => 400, 'body' => ApiEnvelope::failure($parsed['errors'])];
        }
        $data = $parsed['data'];
        if (isset($data['uid']) && $data['uid'] !== $uid) {
            return ApiEnvelope::error(400, PresetManager::E_IMMUTABLE, 'The body uid does not match the URL.', 'uid');
        }
        if (isset($data['component']) && $data['component'] !== $existing->component) {
            return ApiEnvelope::error(400, PresetManager::E_IMMUTABLE, "Preset {$uid} belongs to '{$existing->component}'; a preset cannot move to another component.", 'component');
        }

        $changes = array_intersect_key($data, array_flip(self::UPDATABLE));

        return ApiEnvelope::fromWriteResult($this->manager->save($existing->with($changes)));
    }

    // Pre:  $body is the decoded request body (may be empty)
    // Post: POST api/presets/<uid>/duplicate with optional {handle, name}: saves a 'user' copy and returns
    //       200 with it; 404 for an unknown uid, 400 with the errors otherwise
    public function duplicate(string $uid, mixed $body): array
    {
        $body = is_array($body) ? $body : [];
        $handle = $body['handle'] ?? null;
        $name = $body['name'] ?? null;
        $errors = [];
        foreach (['handle' => $handle, 'name' => $name] as $key => $value) {
            if ($value !== null && (!is_string($value) || trim($value) === '')) {
                $errors[] = ValidationOutcome::error($key, PresetManager::E_INVALID_TYPE, "'{$key}' must be a non-empty string or null.");
            }
        }
        if ($errors !== []) {
            return ['status' => 400, 'body' => ApiEnvelope::failure($errors)];
        }

        return ApiEnvelope::fromWriteResult($this->manager->duplicate($uid, $handle, $name));
    }

    // Pre:  none
    // Post: POST api/presets/<uid>/delete: removes the preset and returns 200 with it; 404 for an unknown
    //       uid; 409 'in_use' with the usage as data (API5) while it is in use
    //       (PresetManager::deleteRefusal()), deleting nothing
    public function delete(string $uid): array
    {
        return ApiEnvelope::fromWriteResult($this->manager->delete($uid));
    }

    // Pre:  none
    // Post: GET api/presets/<uid>/usage: 200 with the preset's usage {content, presets}, the users its
    //       delete is refused on (PresetManager::usage()), or 404 'not_found'
    public function usage(string $uid): array
    {
        $preset = $this->manager->byUid($uid);
        if ($preset === null) {
            return self::notFound($uid);
        }

        return ['status' => 200, 'body' => ApiEnvelope::success($this->manager->usage($preset))];
    }

    // Pre:  $body is the decoded import payload
    // Post: POST api/presets/import[?dryRun=1]: 200 with the import report when every entry is valid (and
    //       written unless $dryRun), else 400 with the report as data and its errors; the items' warnings
    //       are also the envelope's warnings, at 'presets[<n>].…'
    public function import(mixed $body, bool $dryRun): array
    {
        return ApiEnvelope::fromReport($this->manager->import($body, $dryRun));
    }

    // Pre:  none
    // Post: returns the 404 'unknown_component' response for $handle
    private static function unknownComponent(string $handle): array
    {
        return ApiEnvelope::error(404, PresetManager::E_UNKNOWN_COMPONENT, "Unknown component '{$handle}'.", 'component');
    }

    // Pre:  none
    // Post: returns the 404 'not_found' response for $uid
    private static function notFound(string $uid): array
    {
        return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No preset with uid {$uid}.", 'uid');
    }
}
