<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * The page templates' API (docs/specs/PAGE-TEMPLATES.md §4.1), pure over TemplateManager so it runs against fakes:
 * each action returns ['status', 'body'], the envelope {ok, data, errors, warnings}, every template as its API payload
 * (Template::toArray(), with its version). controllers\TemplatesController serves it.
 *
 * @internal
 */
final class TemplateApiActions
{
    // Pre:  none
    // Post: the actions answer over $manager
    public function __construct(private readonly TemplateManager $manager)
    {
    }

    // Pre:  none
    // Post: returns every stored template
    public function list(): array
    {
        return ApiEnvelope::fromOutcome(Outcome::success(array_map(static fn (Template $t): array => $t->toArray(), $this->manager->all())));
    }

    // Pre:  none
    // Post: returns the template $uid names; 404 'not_found' when none does
    public function view(string $uid): array
    {
        $template = $this->manager->byUid($uid);

        return ApiEnvelope::fromOutcome($template === null
            ? Outcome::failure([ValidationOutcome::error('uid', PresetManager::E_NOT_FOUND, "There is no template {$uid}.")])
            : Outcome::success($template->toArray()));
    }

    // Pre:  $body is the decoded request body: a template, with its uid and expectedVersion to update one
    // Post: returns TemplateManager::save()'s outcome: the stored template; 403 'read_only', 409 'version_conflict' with
    //       the current template, or 400 with the validation errors
    public function save(mixed $body): array
    {
        return ApiEnvelope::fromOutcome(self::payload($this->manager->save($body)));
    }

    // Pre:  $body is the decoded request body, null or {expectedVersion?}
    // Post: returns TemplateManager::delete()'s outcome: the removed template; 403, 404 or 409 as it refuses
    public function delete(string $uid, mixed $body): array
    {
        $expected = is_array($body) && is_string($body[PresetVersion::FIELD] ?? null) ? $body[PresetVersion::FIELD] : null;

        return ApiEnvelope::fromOutcome(self::payload($this->manager->delete($uid, $expected)));
    }

    // Pre:  $body is the decoded request body: a template
    // Post: returns the template as it would be stored (its ids given), or 400 with every error; writes nothing, so it
    //       answers while read-only
    public function validate(mixed $body): array
    {
        $outcome = $this->manager->validate($body);

        return ApiEnvelope::fromOutcome($outcome->ok() ? Outcome::success($outcome->normalized()) : Outcome::failure($outcome->errors()));
    }

    // Pre:  none
    // Post: returns $outcome with a Template as data turned into its API payload
    private static function payload(Outcome $outcome): Outcome
    {
        if (!$outcome->data instanceof Template) {
            return $outcome;
        }

        return $outcome->ok
            ? Outcome::success($outcome->data->toArray(), $outcome->warnings)
            : Outcome::failure($outcome->errors, $outcome->warnings, $outcome->data->toArray());
    }
}
