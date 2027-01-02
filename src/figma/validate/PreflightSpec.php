<?php

namespace celo4ever\fieldslibrary\figma\validate;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * Machine-readable contract spec and evaluation payload for `figma/preflight` (docs/figma/DESIGN-CONTRACT.md).
 * Derived directly from ContractValidator and PrepareReport so there is one source of truth. Pure.
 *
 * @internal
 */
final class PreflightSpec
{
    public const SCHEMA = 'figma-preflight@1';

    // Pre:  $project is optional site metadata (brand/foundations/map status)
    // Post: returns the canonical figma-preflight@1 contract specification
    public static function contract(array $project = []): array
    {
        return [
            'schema' => self::SCHEMA,
            'severities' => [Issues::ERROR, Issues::WARNING, Issues::INFO],
            'rules' => ContractValidator::RULES,
            'codes' => ContractValidator::CODES,
            'widths' => ContractValidator::WIDTHS,
            'styleNames' => ContractValidator::STYLE_NAMES,
            'steps' => PrepareReport::STEPS,
            'capabilities' => [
                'anchorField' => true,
                'globalPreset' => true,
                'domMarkers' => true,
                'languageSwitcher' => true,
                'sticky' => true,
                'variantSamples' => true,
                'wrappedOddFull' => true,
            ],
            'project' => $project,
        ];
    }

    // Pre:  $handle is the component handle; $report is Rebuild::plan()'s result
    // Post: returns the normalized figma-preflight@1 evaluation payload with severity counts, conflicts, steps, and issues
    public static function evaluate(string $handle, array $report): array
    {
        $counts = [
            Issues::ERROR => 0,
            Issues::WARNING => 0,
            Issues::INFO => 0,
        ];
        $issues = [];
        foreach ($report['issues'] ?? [] as $issue) {
            if (!is_array($issue)) {
                continue;
            }
            $severity = (string) ($issue['severity'] ?? Issues::INFO);
            if (!isset($counts[$severity])) {
                $counts[$severity] = 0;
            }
            $counts[$severity]++;
            $data = is_array($issue['data'] ?? null) ? $issue['data'] : [];
            $issues[] = [
                'code' => (string) ($issue['code'] ?? ''),
                'severity' => $severity,
                'node' => is_string($issue['node'] ?? null) ? $issue['node'] : null,
                'message' => (string) ($issue['message'] ?? ''),
                'rule' => is_string($data['rule'] ?? null) ? $data['rule'] : null,
                'step' => is_string($data['step'] ?? null) ? $data['step'] : null,
                'fix' => is_string($data['fix'] ?? null) ? $data['fix'] : null,
                'figmaId' => is_string($data['figmaId'] ?? null) ? $data['figmaId'] : null,
            ];
        }

        return [
            'schema' => self::SCHEMA,
            'handle' => $handle,
            'ok' => !($report['failed'] ?? false),
            'counts' => $counts,
            'conflicts' => array_values($report['conflicts'] ?? []),
            'steps' => PrepareReport::steps($report['plan'] ?? ['structure' => ['nodes' => [], 'issues' => []], 'styles' => ['issues' => []], 'content' => ['issues' => []]]),
            'issues' => $issues,
        ];
    }
}
