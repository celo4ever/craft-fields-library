/**
 * The import line's payloads for the CP pages' tests, read from the API's wire-format pins
 * (tests/golden/api/line.*.txt, pinned by tests/Api/ResponsePinsTest.php over the Ilumnia imports), so the pages
 * are tested against the payloads the server sends.
 */
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import type { ApiMessage } from '../../src/types/api';
import type { LineDelivery, LineFile, LineProblem, LineSync, LineView, LineWrite } from '../../src/line/types';

const GOLDEN = resolve(dirname(fileURLToPath(import.meta.url)), '../../../../tests/golden/api');

/** A pinned response: its status and its envelope. */
export interface Pinned<T> {
  readonly status: number;
  readonly body: { readonly ok: boolean; readonly data?: T; readonly errors?: ApiMessage[] };
}

/**
 * @pre tests/golden/api/<name>.txt exists.
 * @post Returns the pinned status and envelope.
 */
export function pinned<T>(name: string): Pinned<T> {
  const [status, body] = readFileSync(resolve(GOLDEN, `${name}.txt`), 'utf8').split('\n', 2) as [string, string];
  return { status: Number(status), body: JSON.parse(body) as Pinned<T>['body'] };
}

/** The ilumnia-services import after a check: 14 open problems, 4 for Figma, 10 for the importer. */
export const ITEM = pinned<LineView>('line.item').body.data!;

/** A set marked Ready for dev that no package imports. */
export const NOT_IMPORTED = pinned<LineView>('line.item.not-imported').body.data!;

/** The Ilumnia file's board after the check: eight imports at «To check». */
export const FILES = pinned<LineFile[]>('line.files').body.data!;

/** A sync of the Ilumnia file: seven imports changed and not marked, one gone, a new set Ready for dev. */
export const SYNC = pinned<LineSync>('line.sync.ok').body.data!;

/** Needs changes given on the services import. */
export const VERDICT = pinned<LineWrite<unknown>>('line.verdict.changes');

/** Ok given on the services import, whose set Figma did not let the line link to its review page. */
export const OK_UNLINKED = pinned<LineWrite<unknown>>('line.verdict.ok-unlinked');

/** «Check automatically»'s check of the services import, over the browser's report. */
export const CHECKED = pinned<LineWrite<unknown>>('line.check');

/** «Check automatically» refused for an import without its plan. */
export const NO_PLAN = pinned<unknown>('line.measure.no-plan');

/** Ok refused while the services import has problems to fix. */
export const OK_REFUSED = pinned<{ problems: LineProblem[] }>('line.verdict.unresolved');

/** The services import's four Figma problems posted as a comment on its set (the site's Figma channel). */
export const FIGMA_SENT = pinned<LineWrite<LineDelivery>>('line.deliver.figma');

/** A post Figma refused: the token lacks file_comments:write. */
export const FIGMA_REFUSED = pinned<never>('line.deliver.figma-refused');

/** A sync that read back the comment the designer resolved in Figma. */
export const SYNC_COMMENTS = pinned<LineSync>('line.sync.comments').body.data!;

/** The services import's report delivered. */
export const REPORT = pinned<LineWrite<LineDelivery>>('line.deliver.report');

/** The range problem dismissed. */
export const DISMISSED = pinned<LineWrite<LineProblem>>('line.close.dismissed');

/** A problem added on the title at lg. */
export const ADDED = pinned<LineWrite<LineProblem>>('line.problem.added');

/** A problem refused: no message, an unknown target and breakpoint. */
export const ADD_REFUSED = pinned<never>('line.problem.invalid');
