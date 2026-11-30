<?php

use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\line\LineStore;

require_once __DIR__ . '/support.php';

// The CP's API on the import line through the Figma comment channel (docs/figma/ASSEMBLY-LINE.md §10.11, §10.12):
// «Send to Figma» and «Send again» take the site's channel for the item, as figma/review --send=figma does, and
// «Check Figma» reads the comments back through CommentReadback, as figma/sync does; Figma is a fake throughout.

describe('Send to Figma from the CP', function () {
    it('posts the open Figma problems as one comment on the set, with their layers and the review link', function () {
        $figma = new FlLfComments();
        [$api] = fl_lf_api($figma);
        $before = $api->item(FL_LN_FILE, FL_LN_NODE)->data;
        [$status, $body] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
        $view = $body['data']['view'];
        $sent = array_values(array_filter($view['problems'], static fn (array $p): bool => $p['status'] === 'sent'));

        expect($before['channels'])->toBe([['key' => 'report', 'takes' => 14, 'resends' => null], ['key' => 'figma', 'takes' => 4, 'resends' => 0]])
            ->and($status)->toBe(200)
            ->and($body['data']['result']['channel'])->toBe('figma')
            ->and($body['data']['result']['posted'])->toHaveCount(4)
            ->and($figma->posts)->toHaveCount(1)
            ->and($figma->posts[0][0])->toBe(FL_LN_FILE)
            ->and($figma->posts[0][1])->toBe(FL_LN_NODE)
            ->and($figma->posts[0][2])->toStartWith('CMS review of “03 / Services” (ilumnia-services): 4 problems to fix in Figma')
            ->and($figma->posts[0][2])->toContain('   Layer “')
            ->and($figma->posts[0][2])->toEndWith('Review in the CMS: /admin/fields-library/imports/' . FL_LN_FILE . '/ilumnia-services/review')
            ->and($body['data']['result']['output'])->toBe($figma->posts[0][2])
            ->and(array_unique(array_column($sent, 'channelRef')))->toBe(['c1'])
            ->and($view['channels'][1])->toBe(['key' => 'figma', 'takes' => 0, 'resends' => 4])
            ->and(end($view['history']))->toMatchArray(['type' => 'sent', 'userId' => 7]);
    });

    it('never posts a sent problem again, unless resend, which posts them in a new comment', function () {
        $figma = new FlLfComments();
        [$api] = fl_lf_api($figma);
        $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7);
        [, $again] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
        [, $resent] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma', 'resend' => true], 7));
        $refs = array_unique(array_column(array_filter($resent['data']['view']['problems'], static fn (array $p): bool => $p['status'] === 'sent'), 'channelRef'));

        expect($again['data']['result']['posted'])->toBe([])
            ->and($resent['data']['result']['posted'])->toHaveCount(4)
            ->and($figma->posts)->toHaveCount(2)
            ->and(array_values($refs))->toBe(['c2'])
            ->and($resent['data']['view']['channels'][1])->toBe(['key' => 'figma', 'takes' => 0, 'resends' => 4]);
    });

    it('refuses a post Figma refuses (502) and a request that fails (503), recording nothing', function () {
        $refusal = new FigmaRefusal('Figma refused the file ' . FL_LN_FILE . ' (403): FIGMA_TOKEN needs the scope file_comments:write.', 403, 'file_comments:write');
        $figma = new FlLfComments([], $refusal);
        [$api, , $tables] = fl_lf_api($figma);
        $rows = $tables->rows;
        [$refused, $refusedBody] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
        $figma->refusal = new RuntimeException('Figma API request on the file ' . FL_LN_FILE . ' failed: timeout');
        [$failed, $failedBody] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));

        expect([$refused, $failed])->toBe([502, 503])
            ->and($refusedBody['errors'][0])->toBe(['path' => 'channel', 'code' => LineApi::E_FIGMA_REFUSED, 'message' => $refusal->getMessage()])
            ->and($failedBody['errors'][0]['code'])->toBe(LineApi::E_FIGMA_UNAVAILABLE)
            ->and($tables->rows)->toBe($rows);
    });
});

describe('Check Figma reading the comments back', function () {
    it('resolves the problems of a comment resolved in Figma and says so', function () {
        $figma = new FlLfComments();
        [$api, , $tables] = fl_lf_api($figma);
        $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7);
        $figma->listed = [['id' => 'c1', 'parent_id' => '', 'resolved_at' => '2026-10-23T09:12:44Z', 'message' => 'CMS review…']];
        [$status, $body] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => new FlLfCommentingSource(fl_ln_sync_source(), $figma), 7));
        $comments = $body['data']['sync']['comments'];
        $view = $api->item(FL_LN_FILE, FL_LN_NODE)->data;

        expect($status)->toBe(200)
            ->and($comments['read'])->toBeTrue()
            ->and($comments['error'])->toBeNull()
            ->and($comments['gone'])->toBe([])
            ->and($comments['resolved'])->toHaveCount(1)
            ->and($comments['resolved'][0])->toMatchArray(['name' => '03 / Services', 'nodeId' => FL_LN_NODE, 'commentId' => 'c1', 'resolvedAt' => '2026-10-23T09:12:44Z'])
            ->and($comments['resolved'][0]['problems'])->toHaveCount(4)
            ->and($view['counts'])->toBe(['open' => 10, 'sent' => 0, 'resolved' => 4, 'dismissed' => 0])
            ->and(array_column($tables->of(LineStore::EVENTS), 'type'))->toContain('comment_resolved');
    });

    it('says which sent comments are gone, and a token that cannot read comments, still syncing the sets', function () {
        $figma = new FlLfComments();
        [$api] = fl_lf_api($figma);
        $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7);
        [, $gone] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => new FlLfCommentingSource(fl_ln_sync_source(), $figma), 7));
        $figma->refusal = new FigmaRefusal('Figma refused the file ' . FL_LN_FILE . ' (403): FIGMA_TOKEN needs the scope file_comments:read.', 403, 'file_comments:read');
        [$status, $forbidden] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => new FlLfCommentingSource(fl_ln_sync_source(), $figma), 7));

        expect($gone['data']['sync']['comments'])->toMatchArray(['read' => true, 'resolved' => [], 'gone' => ['c1'], 'error' => null])
            ->and($status)->toBe(200)
            ->and($forbidden['data']['sync']['sets'])->toBe(11)
            ->and($forbidden['data']['sync']['comments'])->toBe(['read' => false, 'resolved' => [], 'gone' => [], 'error' => ['forbidden' => true, 'message' => $figma->refusal->getMessage()]]);
    });

    it('reads no comment where nothing was sent, or from a source that reads none', function () {
        $figma = new FlLfComments([['id' => 'c9', 'parent_id' => '', 'resolved_at' => '2026-10-23T09:12:44Z']]);
        [$api] = fl_lf_api($figma);
        [, $nothingSent] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => new FlLfCommentingSource(fl_ln_sync_source(), $figma), 7));
        $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7);
        [, $plain] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => fl_ln_sync_source(), 7));
        $none = ['read' => false, 'resolved' => [], 'gone' => [], 'error' => null];

        expect($nothingSent['data']['sync']['comments'])->toBe($none)
            ->and($plain['data']['sync']['comments'])->toBe($none);
    });
});

describe('an Ok links the set to its review page in Figma (§10.10)', function () {
    $review = '/admin/fields-library/imports/' . FL_LN_FILE . '/ilumnia-services/review';

    it('posts the review page as the set\'s Dev resource once the Ok is saved', function () use ($review) {
        $figma = new FlLfDevResources();
        [$api] = fl_ln_api(null, null, true, new DevResourceLink($figma));
        [$status, $body] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));

        expect($status)->toBe(200)
            ->and($body['data']['result']['verdict'])->toBe('ok')
            ->and($body['warnings'] ?? [])->toBe([])
            ->and($figma->calls)->toBe(['list ' . FL_LN_NODE, 'post ' . FL_LN_NODE . ' ' . $review])
            ->and($figma->resources[0]['name'])->toBe(DevResourceLink::NAME);
    });

    it('keeps the verdict when Figma refuses, and warns why', function () {
        $figma = new FlLfDevResources([], new FigmaRefusal('Figma refused the file ' . FL_LN_FILE . ' (403: Invalid scope): FIGMA_TOKEN needs the scope file_dev_resources:read and an account that can open the file.', 403, 'file_dev_resources:read'));
        [$api, $line] = fl_ln_api(null, null, true, new DevResourceLink($figma));
        [$status, $body] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));

        expect($status)->toBe(200)
            ->and($body['data']['result']['verdict'])->toBe('ok')
            ->and($body['warnings'])->toHaveCount(1)
            ->and($body['warnings'][0]['code'])->toBe('figma_link')
            ->and($body['warnings'][0]['message'])->toStartWith('The verdict is saved, but its set does not link to this page in Figma: Figma refused the file')
            ->and($body['warnings'][0]['message'])->toContain('file_dev_resources:read');
    });

    it('links nothing on Needs changes, on a refused Ok, or on a site without FIGMA_TOKEN', function () {
        $figma = new FlLfDevResources();
        [$api, $line] = fl_ln_api(null, null, true, new DevResourceLink($figma));
        $api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review'], 7);
        fl_ln_checked($line);
        $refused = $api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7);
        [$plain] = fl_ln_api();

        expect($figma->calls)->toBe([])
            ->and($refused->ok)->toBeFalse()
            ->and($plain->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7)->warnings)->toBe([]);
    });
});
