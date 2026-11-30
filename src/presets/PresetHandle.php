<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\helpers\Slug;

/**
 * A preset's handle (docs/specs/P2-CONTRACTS.md §8.1): kebab case starting with a letter, at most MAX
 * characters, unique among its component's presets. The one place its rules live: PresetManager checks a
 * write with errors(), and the duplicate and the CP's create form name a new preset with fromName() and
 * free(). The editor's presets/handle.ts is the TypeScript twin.
 *
 * @internal
 */
final class PresetHandle
{
    public const PATTERN = '/^[a-z][a-z0-9-]*$/D';

    public const MAX = 64;

    // Pre:  none
    // Post: returns the errors of $handle at 'handle': 'required' when it is '', 'invalid_value' when it does
    //       not match PATTERN or is longer than MAX; [] for a valid handle
    public static function errors(string $handle): array
    {
        if ($handle === '') {
            return [ValidationOutcome::error('handle', PresetManager::E_REQUIRED, 'A handle is required.')];
        }
        if (preg_match(self::PATTERN, $handle) !== 1 || strlen($handle) > self::MAX) {
            return [ValidationOutcome::error('handle', PresetManager::E_INVALID, 'The handle must match ^[a-z][a-z0-9-]*$ and be at most ' . self::MAX . ' characters.')];
        }

        return [];
    }

    // Pre:  none
    // Post: returns $text as a handle: accents folded (NFKD, combining marks dropped), Slug::kebab(), a leading
    //       digit prefixed with 'p-', at most MAX characters; 'preset' when nothing is left
    public static function fromName(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;
        }
        $slug = Slug::kebab((string) preg_replace('/\p{Mn}+/u', '', $text));
        if ($slug !== '' && ctype_digit($slug[0])) {
            $slug = 'p-' . $slug;
        }
        $slug = rtrim(substr($slug, 0, self::MAX), '-');

        return $slug === '' ? 'preset' : $slug;
    }

    // Pre:  $base matches PATTERN; $taken(candidate) says whether a preset of the component already uses it
    // Post: returns $base, or '<base>-<n>' with the smallest n >= 2, that is not taken; trimmed so the result
    //       fits MAX
    public static function free(string $base, \Closure $taken): string
    {
        $base = rtrim(substr($base, 0, self::MAX), '-');
        $candidate = $base;
        for ($n = 2; $taken($candidate); $n++) {
            $suffix = '-' . $n;
            $candidate = rtrim(substr($base, 0, self::MAX - strlen($suffix)), '-') . $suffix;
        }

        return $candidate;
    }
}
