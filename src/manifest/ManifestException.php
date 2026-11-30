<?php

namespace celo4ever\fieldslibrary\manifest;

// A component manifest that ManifestLoader cannot accept. It carries every error found in one load,
// each ['path' => string, 'code' => string, 'message' => string]. Paths are dotted, with list indices in
// brackets ('variants.default.nodes[2].controls'); a node produced by a fragment is located at its use
// site followed by '(<node id>)', and a prop produced by a fragment at 'props.<use key>(<prop key>)'.
//
// Codes: load_failed, missing_key, unknown_key, invalid_type, invalid_value, handle_mismatch,
// invalid_id, duplicate_id, unknown_fragment, unknown_param, invalid_param, fragment_output,
// unknown_profile, unknown_group, mixed_controls, duplicate_group, empty_groups, unknown_toggle,
// unknown_section, unknown_sample, unknown_prop, missing_placeholder.
/** @internal */
final class ManifestException extends \RuntimeException
{
    // Pre:  $errors is a non-empty list of ['path', 'code', 'message'] string maps
    // Post: the message names $handle (when known) and lists every error as '<path>: <message>'
    public function __construct(private readonly array $errors, ?string $handle = null)
    {
        $lines = array_map(static fn (array $e): string => "- {$e['path']}: {$e['message']}", $errors);
        $subject = $handle === null ? 'Component manifest' : "Component manifest '{$handle}'";

        parent::__construct($subject . " is invalid:\n" . implode("\n", $lines));
    }

    // Pre:  none
    // Post: returns the errors in the order they were found
    public function errors(): array
    {
        return $this->errors;
    }
}
