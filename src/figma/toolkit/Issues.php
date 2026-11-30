<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * The issues a module reports (docs/figma/CONTRACTS.md §1): what it could not do, did approximately or
 * leaves for a person to decide. An issue is a map {code, severity, node, message, data}. The code is
 * stable and names its module first ('translate.length.far'), or the design-contract rule it breaks
 * ('contract.token'), so issues can be counted, grepped and compared between runs; node is the importer
 * node id, or null for the whole component.
 *
 * @internal
 */
final class Issues
{
    public const INFO = 'info';

    public const WARNING = 'warning';

    public const ERROR = 'error';

    private const SEVERITIES = [self::INFO, self::WARNING, self::ERROR];

    /** @var list<array{code: string, severity: string, node: ?string, message: string, data: array}> */
    private array $items = [];

    /** @var array<string, true> code, node and message of every recorded issue */
    private array $seen = [];

    // Pre:  $code is '<module>.<topic>.<what>'; $severity is one of INFO, WARNING, ERROR
    // Post: the issue is recorded, unless one with the same code, node and message already is (a module
    //       meets the same problem at every breakpoint; the first one's data is kept)
    public function add(string $code, string $severity, ?string $node, string $message, array $data = []): void
    {
        if (!in_array($severity, self::SEVERITIES, true) || preg_match('/^[a-z]+(\.[a-z0-9_]+)+$/D', $code) !== 1) {
            throw new \InvalidArgumentException("Bad issue {$code} ({$severity}).");
        }
        $key = $code . "\0" . $node . "\0" . $message;
        if (isset($this->seen[$key])) {
            return;
        }
        $this->seen[$key] = true;
        $this->items[] = ['code' => $code, 'severity' => $severity, 'node' => $node, 'message' => $message, 'data' => $data];
    }

    // Pre:  $keep takes an issue map and returns whether it stays
    // Post: only the issues $keep accepts are recorded, in their order (a later finding of the module can
    //       show an earlier one wrong)
    public function filter(callable $keep): void
    {
        $this->items = array_values(array_filter($this->items, $keep));
        $this->seen = [];
        foreach ($this->items as $item) {
            $this->seen[$item['code'] . "\0" . $item['node'] . "\0" . $item['message']] = true;
        }
    }

    // Pre:  none
    // Post: returns the recorded issues in the order they were added
    public function all(): array
    {
        return $this->items;
    }
}
