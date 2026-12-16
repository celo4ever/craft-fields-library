<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\line\channels\Channel;
use celo4ever\fieldslibrary\line\channels\Delivery;
use celo4ever\fieldslibrary\line\channels\Dossier;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * The import assembly line's rules (docs/figma/ASSEMBLY-LINE.md): an item's effective station, the automatic
 * problems a check keeps, resolves and adds, a person's verdicts and problems, the channels' deliveries, and the
 * history of each. Over a LineStore; the callers (the console's figma commands, the CP) resolve the item and
 * hand it in as an ItemRef. Writes answer with an Outcome, never an HTTP status.
 *
 * @internal
 */
final class Line
{
    // The history's event types (§5).
    public const EVENT_SYNCED = 'synced';

    public const EVENT_CHECKED = 'checked';

    public const EVENT_VERDICT = 'verdict';

    public const EVENT_PROBLEM = 'problem';

    public const EVENT_SENT = 'sent';

    // A Figma comment the line posted was resolved there (§3): its sent problems were resolved by it.
    public const EVENT_COMMENT_RESOLVED = 'comment_resolved';

    // Someone asked for the import to be checked again, through the CMS connector after their fixes (§12).
    public const EVENT_CHECK_REQUESTED = 'check_requested';

    public const EVENTS = [self::EVENT_SYNCED, self::EVENT_CHECKED, self::EVENT_VERDICT, self::EVENT_PROBLEM, self::EVENT_SENT, self::EVENT_COMMENT_RESOLVED, self::EVENT_CHECK_REQUESTED];

    // The note of the problems a resolved Figma comment resolves, in its event.
    public const RESOLVED_IN_FIGMA = 'resolved in Figma';

    // The refusals' codes, beside PresetManager's (required, invalid_value, not_found).
    public const E_NOT_IMPORTED = 'not_imported';

    public const E_UNRESOLVED = 'unresolved_problems';

    // The sources a check always reads (the plan's three documents), and those of the verify report, which a check
    // reads as far as the report measured them (Ingest::sources()).
    public const PLAN_SOURCES = [Problem::SOURCE_CONTRACT, Problem::SOURCE_INTERPRET, Problem::SOURCE_TRANSLATE, Problem::SOURCE_MODEL];

    public const VERIFY_SOURCES = [Problem::SOURCE_FIDELITY, Problem::SOURCE_RANGE, Problem::SOURCE_FOCUS, Problem::SOURCE_CONTRAST];

    // Pre:  none
    // Post: the line works over $store
    // Pre:  $importerQa says whether the importer target is offered (Settings::$importerQa, the plugin makers' QA;
    //       craft() reads the site's, off by default; true gives the whole vocabulary); $via names the client a person
    //       acts through (the CMS connector's: «Claude Code»), null for the CP and the console
    // Post: the line is ready; every event it records carries $via when given
    public function __construct(private readonly LineStore $store, private readonly bool $importerQa = true, private readonly ?string $via = null)
    {
    }

    // Pre:  none
    // Post: returns the targets the line offers, target => label (Problem::targets())
    public function targets(): array
    {
        return Problem::targets($this->importerQa);
    }

    // Pre:  Craft is bootstrapped
    // Post: returns whether the line's tables exist (LineStore::available())
    public static function available(): bool
    {
        return LineStore::available();
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the line over the DB tables (LineStore::craft()), its events recorded as made through $via
    public static function craft(?string $via = null): self
    {
        return new self(LineStore::craft(), BaseFields::importerQa(), $via);
    }

    // Pre:  none
    // Post: returns the item payload of $ref, or null when the line has no row of it yet
    public function item(ItemRef $ref): ?array
    {
        $row = $this->store->item($ref->fileKey, $ref->nodeId);

        return $row === null ? null : $this->itemPayload($row);
    }

    // Pre:  none
    // Post: returns whether the line holds an item of Figma file $fileKey
    public function holds(string $fileKey): bool
    {
        return $this->store->items([$fileKey]) !== [];
    }

    // Pre:  none
    // Post: returns the node ids of the items of Figma file $fileKey on the line, by id
    public function heldSets(string $fileKey): array
    {
        return array_map(static fn (array $row): string => (string) $row['nodeId'], $this->store->items([$fileKey]));
    }

    // Pre:  none
    // Post: the items of Figma file $fileKey are off the line, with their problems and history; returns how many of each
    //       went, ['items', 'problems', 'events']; with $dryRun nothing goes, and it returns how many would
    public function forgetFile(string $fileKey, bool $dryRun = false): array
    {
        $ids = array_column($this->store->items([$fileKey]), 'id');

        return $dryRun ? $this->store->countItems($ids) : $this->store->deleteItems($ids);
    }

    // Pre:  none
    // Post: the item of $ref (its file and set) is off the line, with its problems and history, as forgetFile() counts;
    //       nothing goes when the line holds no such item
    public function forgetItem(ItemRef $ref): array
    {
        $item = $this->store->item($ref->fileKey, $ref->nodeId);

        return $this->store->deleteItems($item === null ? [] : [(int) $item['id']]);
    }

    // Pre:  none
    // Post: returns the problems of item $itemId (payloads), by id
    public function problems(int $itemId): array
    {
        return array_map(Problem::payload(...), $this->store->problems([$itemId]));
    }

    // Pre:  none
    // Post: returns the history of item $itemId, oldest first: {id, itemId, type, data, userId, userName,
    //       dateCreated}, data decoded ([] when unreadable), the date ISO 8601 UTC
    public function history(int $itemId): array
    {
        $rows = $this->store->events($itemId);
        $names = $this->store->userNames(array_column($rows, 'userId'));

        return array_map(static function (array $row) use ($names): array {
            $data = is_string($row['data'] ?? null) ? json_decode($row['data'], true) : ($row['data'] ?? null);
            $userId = isset($row['userId']) && $row['userId'] !== '' ? (int) $row['userId'] : null;

            return [
                'id' => (int) $row['id'],
                'itemId' => (int) $row['itemId'],
                'type' => (string) $row['type'],
                'data' => is_array($data) ? $data : [],
                'userId' => $userId,
                'userName' => $userId === null ? null : ($names[$userId] ?? null),
                'dateCreated' => Dates::iso($row['dateCreated'] ?? null),
            ];
        }, $rows);
    }

    // Pre:  $item is $ref's item payload, or null when the line has no row of it; $problems are its problems
    // Post: returns its effective station (Station::of()): the Figma status and fingerprint of its last sync, the
    //       import fingerprint of $ref, its verdict, and whether a problem is unresolved
    public static function station(ItemRef $ref, ?array $item, array $problems): string
    {
        $unresolved = array_filter($problems, Problem::unresolved(...)) !== [];

        return Station::of($item['figmaStatus'] ?? null, $item['figmaHash'] ?? null, $ref->imported, $ref->importHash, $item['verdict'] ?? null, $item['verdictHash'] ?? null, $unresolved, $ref->buildHash);
    }

    // Pre:  $drafts are Ingest::problems() of $ref's plan; $sources are the sources the check read (Ingest::sources():
    //       PLAN_SOURCES, and the VERIFY_SOURCES its verify report measured); $userId is who ran it, or null; $measuredPresets when
    //       the verify sources measured the stored presets (the CP's «Check automatically»), not the plan's package
    // Post: in one transaction, $ref's item exists and its automatic problems are the check's (§2):
    //       - a draft whose key a problem of the item has: that problem takes the draft's text and place and keeps
    //         its target and its status (open, sent, dismissed), except that a resolved one opens again unless
    //         its target is the preset editor, whose fixes the plan does not see; a fidelity or range one opens
    //         again whatever its target when $measuredPresets, since that measurement sees the stored preset (and
    //         so does a focus one);
    //       - an open or sent automatic problem of a source the check read that no draft finds is resolved, a measured
    //         one (a verify source's) only when the check's subject measured it last (Problem::SUBJECTS: the stored
    //         presets with $measuredPresets, else the package), or when no subject was recorded with it;
    //       - every other draft is added, open, at its default target;
    //       a measured problem the check adds or finds takes its subject; manual problems are never touched; the
    //       history has a 'checked' event {added, kept, reopened, resolved, importHash, sources}. Returns {item,
    //       problems, added, kept, reopened, resolved, station}
    public function check(ItemRef $ref, array $drafts, array $sources, ?int $userId, bool $measuredPresets = false): array
    {
        return $this->store->atomic(function () use ($ref, $drafts, $sources, $userId, $measuredPresets): array {
            $subject = $measuredPresets ? Problem::SUBJECT_PRESETS : Problem::SUBJECT_PACKAGE;
            $item = $this->touch($ref);
            $existing = [];
            foreach ($this->store->problems([(int) $item['id']]) as $row) {
                if ($row['source'] !== Problem::SOURCE_MANUAL && is_string($row['key'] ?? null) && $row['key'] !== '') {
                    $existing[$row['key']] = $row;
                }
            }
            $counts = ['added' => 0, 'kept' => 0, 'reopened' => 0, 'resolved' => 0];
            $found = [];
            foreach ($drafts as $draft) {
                $found[$draft['key']] = true;
                $fields = array_intersect_key($draft, array_flip(['source', 'code', 'severity', 'message', 'fix', 'figmaNodeId', 'cmsNode', 'presetUid', 'breakpoint']))
                    + (in_array($draft['source'], self::VERIFY_SOURCES, true) ? ['subject' => $subject] : []);
                $row = $existing[$draft['key']] ?? null;
                if ($row === null) {
                    $target = !$this->importerQa && $draft['target'] === Problem::TARGET_IMPORTER ? Problem::TARGET_PRESET : $draft['target'];
                    $this->store->insertProblem($fields + ['itemId' => (int) $item['id'], 'target' => $target, 'key' => $draft['key'], 'status' => Problem::STATUS_OPEN, 'createdBy' => $userId]);
                    $counts['added']++;
                    continue;
                }
                $changes = array_diff_assoc(array_map(static fn (mixed $v): string => (string) $v, $fields), array_map(static fn (mixed $v): string => (string) $v, array_intersect_key($row, $fields)));
                $changes = array_intersect_key($fields, $changes);
                $sawPreset = $measuredPresets && in_array($row['source'], self::VERIFY_SOURCES, true);
                if ($row['status'] === Problem::STATUS_RESOLVED && ($row['target'] !== Problem::TARGET_PRESET || $sawPreset)) {
                    $changes += ['status' => Problem::STATUS_OPEN, 'resolvedBy' => null, 'resolvedAt' => null];
                    $counts['reopened']++;
                } else {
                    $counts['kept']++;
                }
                if ($changes !== []) {
                    $this->store->updateProblem((int) $row['id'], $changes);
                }
            }
            foreach ($existing as $key => $row) {
                $measuredBy = (string) ($row['subject'] ?? '');
                if (!isset($found[$key]) && in_array($row['source'], $sources, true) && in_array($row['status'], Problem::UNRESOLVED, true) && in_array($measuredBy, ['', $subject], true)) {
                    $this->store->updateProblem((int) $row['id'], ['status' => Problem::STATUS_RESOLVED, 'resolvedBy' => $userId, 'resolvedAt' => $this->store->now()]);
                    $counts['resolved']++;
                }
            }
            $this->event((int) $item['id'], self::EVENT_CHECKED, $counts + ['importHash' => $ref->importHash, 'sources' => array_values($sources)], $userId);
            $problems = $this->problems((int) $item['id']);
            $payload = $this->itemPayload($item);

            return ['item' => $payload, 'problems' => $problems, 'station' => self::station($ref, $payload, $problems)] + $counts;
        });
    }

    // Pre:  $set is one of FigmaSync::file()'s sets of the file $fileKey (figma\sync\SyncRecorder); $imported says
    //       whether a package's lock names it; $userId is who ran the sync, or null (the console)
    // Post: when the line already holds the item, a package imports it or Figma marks it (Ready for dev or
    //       Completed; FigmaSync::keeps()), the item holds its name, Figma status, fingerprint (the one it had when
    //       the set's answer was not read, read false) and sync time, and its history a 'synced'
    //       event {figmaStatus, figmaHash} by $userId when the status or the fingerprint changed; any other set stays
    //       out, so a file's parts and drafts do not crowd the board; returns the item row, or null for a set left out
    public function recordSync(string $fileKey, array $set, bool $imported, ?int $userId = null): ?array
    {
        $nodeId = (string) ($set['nodeId'] ?? '');
        $status = in_array($set['figmaStatus'] ?? null, Station::FIGMA_STATUSES, true) ? $set['figmaStatus'] : Station::FIGMA_UNKNOWN;
        $row = $this->store->item($fileKey, $nodeId);
        if (!FigmaSync::keeps($row !== null, $imported, $status)) {
            return null;
        }

        return $this->store->atomic(function () use ($fileKey, $nodeId, $set, $status, $row, $userId): array {
            // A set whose answer was not read says nothing of its fingerprint, nor of its name when the listing lacks it:
            // the item keeps those it has, whatever another sync wrote meanwhile.
            $read = ($set['read'] ?? true) !== false;
            $fields = ['figmaStatus' => $status, 'figmaSyncedAt' => $this->store->now()];
            if ($read || ($set['page'] ?? null) !== null) {
                $fields['name'] = isset($set['name']) ? (string) $set['name'] : null;
            }
            if ($read) {
                $fields['figmaHash'] = is_string($set['figmaHash'] ?? null) ? $set['figmaHash'] : null;
            }
            if ($row === null) {
                $row = $this->store->insertItem(['fileKey' => $fileKey, 'nodeId' => $nodeId] + $fields + ['name' => isset($set['name']) ? (string) $set['name'] : null, 'figmaHash' => null]);
                $changed = true;
            } else {
                $changed = ($row['figmaStatus'] ?? null) !== $status || ($read && ($row['figmaHash'] ?? null) !== $fields['figmaHash']);
                $row = $this->store->updateItem((int) $row['id'], $fields);
            }
            if ($changed) {
                $this->event((int) $row['id'], self::EVENT_SYNCED, ['figmaStatus' => $status, 'figmaHash' => $row['figmaHash'] ?? null], $userId);
            }

            return $row;
        });
    }

    // Pre:  $figmaHash is the set fingerprint a pull of Figma node $nodeId of file $fileKey read (its snapshot's
    //       source.fingerprint, the one a sync computes); $name the set's name then; $userId is who pulled, or null
    //       (the console)
    // Post: when the line holds the item, it holds that fingerprint and name, its Figma status and sync time as its
    //       last sync left them, and its history a 'synced' event {figmaStatus, figmaHash} when the fingerprint
    //       changed: the line's fingerprint is then the newest Figma gave, so a sync older than the pull does not read
    //       as the design having moved on (Station rule 2); returns the item row, or null when the line holds none,
    //       which a sync adds as it reads it (recordSync())
    public function recordPull(string $fileKey, string $nodeId, ?string $name, string $figmaHash, ?int $userId = null): ?array
    {
        $row = $this->store->item($fileKey, $nodeId);
        if ($row === null) {
            return null;
        }

        return $this->store->atomic(function () use ($row, $name, $figmaHash, $userId): array {
            $changed = ($row['figmaHash'] ?? null) !== $figmaHash;
            $row = $this->store->updateItem((int) $row['id'], ['figmaHash' => $figmaHash] + ($name === null ? [] : ['name' => $name]));
            if ($changed) {
                $this->event((int) $row['id'], self::EVENT_SYNCED, ['figmaStatus' => $row['figmaStatus'] ?? null, 'figmaHash' => $figmaHash], $userId);
            }

            return $row;
        });
    }

    // Pre:  $verdict is a person's verdict on the current import of $ref; $note, when given, is their note; $userId
    //       is who gave it, or null
    // Post: refuses 'invalid_value' at 'verdict' for a verdict not in Station::VERDICTS, 'not_imported' when no
    //       package names $ref (nothing to judge), 'invalid_value' at 'note' for a note longer than
    //       Problem::MESSAGE_MAX, and Ok with 'unresolved_problems' (its data {problems}: the open and sent ones)
    //       while a problem is open or sent; else, in one transaction, the item holds the verdict, the import
    //       fingerprint it was given on (the ref's, null when unknown), who and when, and the note (trimmed, null
    //       for none), the history a 'verdict' event {verdict, importHash, note}; returns the item payload with its
    //       station
    public function verdict(ItemRef $ref, mixed $verdict, mixed $note, ?int $userId): Outcome
    {
        if (!is_string($verdict) || !in_array($verdict, Station::VERDICTS, true)) {
            return Outcome::failure([ValidationOutcome::error('verdict', PresetManager::E_INVALID, "The verdict must be one of: " . implode(', ', Station::VERDICTS) . '.')]);
        }
        if (!$ref->imported) {
            return Outcome::failure([ValidationOutcome::error('verdict', self::E_NOT_IMPORTED, "Figma node {$ref->nodeId} of file {$ref->fileKey} has no package to judge: build it first.")]);
        }
        $note = self::note($note);
        if ($note instanceof Outcome) {
            return $note;
        }

        return $this->store->atomic(function () use ($ref, $verdict, $note, $userId): Outcome {
            $item = $this->touch($ref);
            $unresolved = array_values(array_filter($this->problems((int) $item['id']), Problem::unresolved(...)));
            if ($verdict === Station::VERDICT_OK && $unresolved !== []) {
                return Outcome::failure([ValidationOutcome::error('verdict', self::E_UNRESOLVED, count($unresolved) . ' problem(s) of this import are open or sent: resolve or dismiss them before Ok.')], [], ['problems' => $unresolved]);
            }
            $item = $this->store->updateItem((int) $item['id'], [
                'verdict' => $verdict,
                'verdictHash' => $ref->buildHash ?? $ref->importHash,
                'verdictBy' => $userId,
                'verdictAt' => $this->store->now(),
                'note' => $note,
            ]);
            $this->event((int) $item['id'], self::EVENT_VERDICT, ['verdict' => $verdict, 'importHash' => $ref->importHash, 'note' => $note], $userId);

            return Outcome::success($this->withStation($ref, $item));
        });
    }

    // Pre:  $cmsNode, $figmaNodeId and $presetUid place the problem, as the caller resolved them (null: unknown);
    //       $userId is who adds it, or null
    // Post: refuses 'required' at 'message' for an empty message, 'invalid_value' at 'message' for one longer than
    //       Problem::MESSAGE_MAX, at 'target' for a target not in Problem::TARGETS and at 'breakpoint' for a
    //       breakpoint the registry lacks; else, in one transaction, $ref's item exists and holds a new manual
    //       problem, open, at $target, the history a 'problem' event {action: added, problem, target}; returns the
    //       problem payload
    public function addProblem(ItemRef $ref, mixed $message, mixed $target, ?string $cmsNode, ?string $figmaNodeId, ?string $presetUid, ?string $breakpoint, ?int $userId): Outcome
    {
        $errors = [];
        $message = is_string($message) ? trim($message) : '';
        if ($message === '') {
            $errors[] = ValidationOutcome::error('message', PresetManager::E_REQUIRED, 'A problem needs a message.');
        } elseif (mb_strlen($message) > Problem::MESSAGE_MAX) {
            $errors[] = ValidationOutcome::error('message', PresetManager::E_INVALID, 'The message is longer than ' . Problem::MESSAGE_MAX . ' characters.');
        }
        if (($targetError = $this->targetError($target)) !== null) {
            $errors[] = $targetError;
        }
        if ($breakpoint !== null && !in_array($breakpoint, Versions::BREAKPOINT_ORDER, true)) {
            $errors[] = ValidationOutcome::error('breakpoint', PresetManager::E_INVALID, 'The breakpoint must be one of: ' . implode(', ', Versions::BREAKPOINT_ORDER) . '.');
        }
        if ($errors !== []) {
            return Outcome::failure($errors);
        }

        return $this->store->atomic(function () use ($ref, $message, $target, $cmsNode, $figmaNodeId, $presetUid, $breakpoint, $userId): Outcome {
            $item = $this->touch($ref);
            $row = $this->store->insertProblem([
                'itemId' => (int) $item['id'],
                'source' => Problem::SOURCE_MANUAL,
                'code' => null,
                'severity' => null,
                'message' => $message,
                'fix' => null,
                'target' => $target,
                'figmaNodeId' => $figmaNodeId,
                'cmsNode' => $cmsNode,
                'presetUid' => $presetUid,
                'breakpoint' => $breakpoint,
                'key' => null,
                'status' => Problem::STATUS_OPEN,
                'createdBy' => $userId,
            ]);
            $this->event((int) $item['id'], self::EVENT_PROBLEM, ['action' => 'added', 'problem' => (int) $row['id'], 'target' => $target], $userId);

            return Outcome::success(Problem::payload($row));
        });
    }

    // Pre:  $userId is who moves it, or null
    // Post: refuses 'not_found' at 'problem' when $ref's item has no problem $problemId, 'invalid_value' at
    //       'target' for a target not in Problem::TARGETS; else problem $problemId's target is $target, and when it
    //       changed the history has a 'problem' event {action: moved, problem, from, to}; a sent problem that leaves
    //       the Figma target is open again, with no reference: its Figma comment no longer answers for it, so only a
    //       person or a check of its new place closes it; returns the problem payload
    public function moveProblem(ItemRef $ref, int $problemId, mixed $target, ?int $userId): Outcome
    {
        if (($error = $this->targetError($target)) !== null) {
            return Outcome::failure([$error]);
        }
        $row = $this->problemOf($ref, $problemId);
        if ($row === null) {
            return self::noProblem($ref, $problemId);
        }
        if ($row['target'] === $target) {
            return Outcome::success(Problem::payload($row));
        }

        $changes = ['target' => $target];
        if ($row['status'] === Problem::STATUS_SENT && $target !== Problem::TARGET_FIGMA) {
            $changes += ['status' => Problem::STATUS_OPEN, 'channelRef' => null];
        }

        return $this->store->atomic(function () use ($row, $target, $changes, $userId): Outcome {
            $updated = $this->store->updateProblem((int) $row['id'], $changes);
            $this->event((int) $row['itemId'], self::EVENT_PROBLEM, ['action' => 'moved', 'problem' => (int) $row['id'], 'from' => $row['target'], 'to' => $target], $userId);

            return Outcome::success(Problem::payload($updated));
        });
    }

    // Pre:  $userId is who closes it, or null
    // Post: refuses 'invalid_value' at 'status' for a status not in Problem::CLOSING (resolved, dismissed),
    //       'not_found' at 'problem' when $ref's item has no problem $problemId; else problem $problemId has $status,
    //       and when it changed, who closed it and when, and the history a 'problem' event {action: <status>,
    //       problem, from, and note when one is given: what was changed to resolve it}; refuses a note as verdict()
    //       does; returns the problem payload
    public function closeProblem(ItemRef $ref, int $problemId, mixed $status, ?int $userId, mixed $note = null): Outcome
    {
        if (!is_string($status) || !in_array($status, Problem::CLOSING, true)) {
            return Outcome::failure([ValidationOutcome::error('status', PresetManager::E_INVALID, 'A person sets a problem ' . implode(' or ', Problem::CLOSING) . '.')]);
        }
        $note = self::note($note);
        if ($note instanceof Outcome) {
            return $note;
        }
        $row = $this->problemOf($ref, $problemId);
        if ($row === null) {
            return self::noProblem($ref, $problemId);
        }
        if ($row['status'] === $status) {
            return Outcome::success(Problem::payload($row));
        }

        return $this->store->atomic(function () use ($row, $status, $userId, $note): Outcome {
            $updated = $this->store->updateProblem((int) $row['id'], ['status' => $status, 'resolvedBy' => $userId, 'resolvedAt' => $this->store->now()]);
            $this->event((int) $row['itemId'], self::EVENT_PROBLEM, ['action' => $status, 'problem' => (int) $row['id'], 'from' => $row['status']] + ($note === null ? [] : ['note' => $note]), $userId);

            return Outcome::success(Problem::payload($updated));
        });
    }

    // Pre:  $userId is who asks, or null
    // Post: refuses 'not_imported' at 'component' when no package names $ref (nothing to check) and a note as
    //       verdict() does; else the history holds a 'check_requested' event {note}, which the review page shows
    //       beside «Check automatically» until a check runs; returns the item payload with its station
    public function requestCheck(ItemRef $ref, mixed $note, ?int $userId): Outcome
    {
        if (!$ref->imported) {
            return Outcome::failure([ValidationOutcome::error('component', self::E_NOT_IMPORTED, "Figma node {$ref->nodeId} of file {$ref->fileKey} has no package to check: build it first.")]);
        }
        $note = self::note($note);
        if ($note instanceof Outcome) {
            return $note;
        }

        return $this->store->atomic(function () use ($ref, $note, $userId): Outcome {
            $item = $this->touch($ref);
            $this->event((int) $item['id'], self::EVENT_CHECK_REQUESTED, ['note' => $note], $userId);

            return Outcome::success($this->withStation($ref, $item));
        });
    }

    // Pre:  $links address $ref's Figma file and its package's editor; $userId is who sends, or null
    // Post: hands the channel the dossier of $ref (its item, station, the problems the channel takes, every
    //       problem's count by status, the links) and returns its delivery; each open or sent problem the delivery
    //       names becomes sent with the channel's reference (a resend's new post replaces a sent one's), and then the
    //       history has a 'sent' event {channel, problems, refs (the distinct references)}. A channel that throws
    //       changes nothing
    public function deliver(Channel $channel, ItemRef $ref, Links $links, ?int $userId): Delivery
    {
        $item = $this->item($ref);
        $problems = $item === null ? [] : $this->problems((int) $item['id']);
        $taken = array_values(array_filter($problems, $channel->takes(...)));
        $counts = array_fill_keys(Problem::STATUSES, 0);
        foreach ($problems as $problem) {
            $counts[$problem['status']] = ($counts[$problem['status']] ?? 0) + 1;
        }
        $delivery = $channel->deliver(new Dossier($ref, $item, self::station($ref, $item, $problems), $taken, $counts, $links));
        $sent = [];
        foreach ($taken as $problem) {
            if (Problem::unresolved($problem) && isset($delivery->refs[$problem['id']])) {
                $sent[$problem['id']] = (string) $delivery->refs[$problem['id']];
            }
        }
        if ($item !== null && $sent !== []) {
            $this->store->atomic(function () use ($item, $sent, $channel, $userId): void {
                foreach ($sent as $id => $reference) {
                    $this->store->updateProblem((int) $id, ['status' => Problem::STATUS_SENT, 'channelRef' => $reference]);
                }
                $this->event((int) $item['id'], self::EVENT_SENT, ['channel' => $channel->key(), 'problems' => array_keys($sent), 'refs' => array_values(array_unique($sent))], $userId);
            });
        }

        return $delivery;
    }

    // Pre:  none
    // Post: returns the distinct references (channelRef) of the sent problems to fix in Figma of the items of Figma
    //       file $fileKey, in problem order: the Figma comments whose resolution a sync reads back
    //       (figmaCommentsResolved())
    public function pendingComments(string $fileKey): array
    {
        $items = array_map(static fn (array $row): int => (int) $row['id'], $this->store->items([$fileKey]));
        $refs = [];
        foreach ($this->store->problems($items, [Problem::STATUS_SENT]) as $row) {
            if ($row['target'] === Problem::TARGET_FIGMA && is_string($row['channelRef'] ?? null) && $row['channelRef'] !== '') {
                $refs[$row['channelRef']] = true;
            }
        }

        return array_map('strval', array_keys($refs));
    }

    // Pre:  $resolved maps the id of each resolved root comment of Figma file $fileKey to when it was resolved
    //       (ISO 8601, line\channels\FigmaCommentChannel::resolved())
    // Post: in one transaction, each sent problem to fix in Figma of the file's items whose reference is one of those
    //       comments is resolved (a comment closes only what is fixed in Figma), by no user, at the comment's resolution time (now when it is unreadable), and its item's history
    //       has, per comment, a 'comment_resolved' event {channel: figma, commentId, resolvedAt, problems, note:
    //       'resolved in Figma'}. The designer says the design is fixed; the import is not rebuilt by it, so the
    //       station still follows the fingerprints and the verdict (§1). A problem no longer sent (a check resolved
    //       or reopened it) is left as it is, so a comment counts once. Returns the resolutions, in item then comment
    //       order, each {item (payload), commentId, resolvedAt, problems (ids)}
    public function figmaCommentsResolved(string $fileKey, array $resolved): array
    {
        $items = [];
        foreach ($this->store->items([$fileKey]) as $row) {
            $items[(int) $row['id']] = $row;
        }
        $groups = [];
        foreach ($this->store->problems(array_keys($items), [Problem::STATUS_SENT]) as $row) {
            $comment = (string) ($row['channelRef'] ?? '');
            if ($row['target'] === Problem::TARGET_FIGMA && $comment !== '' && isset($resolved[$comment])) {
                $groups[(int) $row['itemId']][$comment][] = (int) $row['id'];
            }
        }
        if ($groups === []) {
            return [];
        }
        ksort($groups);

        return $this->store->atomic(function () use ($groups, $items, $resolved): array {
            $resolutions = [];
            foreach ($groups as $itemId => $comments) {
                foreach ($comments as $comment => $problems) {
                    $at = (string) $resolved[$comment];
                    $when = Dates::db($at) ?? $this->store->now();
                    foreach ($problems as $id) {
                        $this->store->updateProblem($id, ['status' => Problem::STATUS_RESOLVED, 'resolvedBy' => null, 'resolvedAt' => $when]);
                    }
                    $this->event($itemId, self::EVENT_COMMENT_RESOLVED, ['channel' => 'figma', 'commentId' => (string) $comment, 'resolvedAt' => $at, 'problems' => $problems, 'note' => self::RESOLVED_IN_FIGMA], null);
                    $resolutions[] = ['item' => $this->itemPayload($items[$itemId]), 'commentId' => (string) $comment, 'resolvedAt' => $at, 'problems' => $problems];
                }
            }

            return $resolutions;
        });
    }

    // Pre:  $refs are the references of the imported packages (ItemRef::ofImport()), in their catalogue's order;
    //       $fileKey, when given, limits the board to that file
    // Post: returns the board: one row per reference, then one per stored item no reference names (an item a sync,
    //       a check or a person touched that is not imported), of the file or of every file; a row is {ref, item
    //       (payload or null), station, unresolved (its open and sent problems)}
    public function board(array $refs, ?string $fileKey = null): array
    {
        if ($fileKey !== null) {
            $refs = array_values(array_filter($refs, static fn (ItemRef $ref): bool => $ref->fileKey === $fileKey));
        }
        $items = [];
        foreach ($this->store->items($fileKey === null ? null : [$fileKey]) as $row) {
            $items[ItemRef::keyOf((string) $row['fileKey'], (string) $row['nodeId'])] = $this->itemPayload($row);
        }
        $unresolved = [];
        foreach ($this->store->problems(array_map(static fn (array $item): int => $item['id'], array_values($items)), Problem::UNRESOLVED) as $row) {
            $unresolved[(int) $row['itemId']][] = Problem::payload($row);
        }
        $rows = [];
        $named = [];
        foreach ($refs as $ref) {
            $item = $items[$ref->key()] ?? null;
            $named[$ref->key()] = true;
            $rows[] = $this->boardRow($ref, $item, $item === null ? [] : ($unresolved[$item['id']] ?? []));
        }
        foreach ($items as $key => $item) {
            if (!isset($named[$key])) {
                $rows[] = $this->boardRow(ItemRef::ofItem($item), $item, $unresolved[$item['id']] ?? []);
            }
        }

        return $rows;
    }

    // Pre:  $refs as board()
    // Post: returns handle => {station, openProblems} for every reference with a handle: its effective station and
    //       the count of its open and sent problems
    public function stations(array $refs): array
    {
        $stations = [];
        foreach ($this->board($refs) as $row) {
            if ($row['ref']->handle !== null) {
                $stations[$row['ref']->handle] = ['station' => $row['station'], 'openProblems' => $row['unresolved']];
            }
        }

        return $stations;
    }

    // Pre:  $row is a stored item row
    // Post: returns the item as the line reads it: {id, fileKey, nodeId, name, figmaStatus, figmaHash, figmaSyncedAt,
    //       verdict, verdictHash, verdictBy, verdictAt, note, dateCreated, dateUpdated}, the id and verdictBy as
    //       integers, dates ISO 8601 UTC, every other value a string or null
    public function itemPayload(array $row): array
    {
        $string = static fn (string $key): ?string => isset($row[$key]) && $row[$key] !== '' ? (string) $row[$key] : null;

        return [
            'id' => (int) $row['id'],
            'fileKey' => (string) $row['fileKey'],
            'nodeId' => (string) $row['nodeId'],
            'name' => $string('name'),
            'figmaStatus' => $string('figmaStatus') ?? Station::FIGMA_UNKNOWN,
            'figmaHash' => $string('figmaHash'),
            'figmaSyncedAt' => Dates::iso($row['figmaSyncedAt'] ?? null),
            'verdict' => $string('verdict'),
            'verdictHash' => $string('verdictHash'),
            'verdictBy' => isset($row['verdictBy']) && $row['verdictBy'] !== '' ? (int) $row['verdictBy'] : null,
            'verdictAt' => Dates::iso($row['verdictAt'] ?? null),
            'note' => $string('note'),
            'dateCreated' => Dates::iso($row['dateCreated'] ?? null),
            'dateUpdated' => Dates::iso($row['dateUpdated'] ?? null),
        ];
    }

    // Pre:  none
    // Post: returns $ref's stored item row, created first when the line has none (Figma status unknown, the ref's
    //       name), its name updated when the ref names it otherwise
    private function touch(ItemRef $ref): array
    {
        $row = $this->store->item($ref->fileKey, $ref->nodeId);
        if ($row === null) {
            return $this->store->insertItem(['fileKey' => $ref->fileKey, 'nodeId' => $ref->nodeId, 'name' => $ref->name, 'figmaStatus' => Station::FIGMA_UNKNOWN]);
        }
        if ($ref->name !== null && ($row['name'] ?? null) !== $ref->name) {
            return $this->store->updateItem((int) $row['id'], ['name' => $ref->name]);
        }

        return $row;
    }

    // Pre:  $row is $ref's stored item row
    // Post: returns its payload with its station
    private function withStation(ItemRef $ref, array $row): array
    {
        $item = $this->itemPayload($row);

        return $item + ['station' => self::station($ref, $item, $this->problems($item['id']))];
    }

    // Pre:  $unresolved are the item's open and sent problems
    // Post: returns the board row of $ref
    private function boardRow(ItemRef $ref, ?array $item, array $unresolved): array
    {
        return ['ref' => $ref, 'item' => $item, 'station' => self::station($ref, $item, $unresolved), 'unresolved' => count($unresolved)];
    }

    // Pre:  none
    // Post: returns problem row $problemId when it belongs to $ref's item, else null
    private function problemOf(ItemRef $ref, int $problemId): ?array
    {
        $item = $this->store->item($ref->fileKey, $ref->nodeId);
        $row = $item === null ? null : $this->store->problem($problemId);

        return $row !== null && (int) $row['itemId'] === (int) $item['id'] ? $row : null;
    }

    // Pre:  item $itemId exists; $type is one of EVENTS
    // Post: the history holds the event, its data with 'via' when the line acts through a client
    private function event(int $itemId, string $type, array $data, ?int $userId): void
    {
        $this->store->insertEvent($itemId, $type, $data + ($this->via === null ? [] : ['via' => $this->via]), $userId);
    }

    // Pre:  none
    // Post: returns the 'not_found' refusal of problem $problemId of $ref
    private static function noProblem(ItemRef $ref, int $problemId): Outcome
    {
        return Outcome::failure([ValidationOutcome::error('problem', PresetManager::E_NOT_FOUND, "Figma node {$ref->nodeId} of file {$ref->fileKey} has no problem #{$problemId}.")]);
    }

    // Pre:  none
    // Post: returns $note trimmed, null for none or a blank one; the 'invalid_value' refusal at 'note' for a note
    //       longer than Problem::MESSAGE_MAX
    private static function note(mixed $note): Outcome|string|null
    {
        $note = is_string($note) ? trim($note) : null;
        if ($note !== null && mb_strlen($note) > Problem::MESSAGE_MAX) {
            return Outcome::failure([ValidationOutcome::error('note', PresetManager::E_INVALID, 'The note is longer than ' . Problem::MESSAGE_MAX . ' characters.')]);
        }

        return $note === '' ? null : $note;
    }

    // Pre:  none
    // Post: returns the 'invalid_value' error at 'target' for a target the line does not offer (targets()), else null
    private function targetError(mixed $target): ?array
    {
        return is_string($target) && isset($this->targets()[$target])
            ? null
            : ValidationOutcome::error('target', PresetManager::E_INVALID, 'The target must be one of: ' . implode(', ', array_keys($this->targets())) . '.');
    }
}
