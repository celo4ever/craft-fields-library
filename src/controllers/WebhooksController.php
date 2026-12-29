<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\helpers\Json;
use craft\web\Controller;
use celo4ever\fieldslibrary\figma\sync\WebhookRetry;
use celo4ever\fieldslibrary\figma\sync\Webhooks;
use craft\web\Response;

/**
 * The receiver of the import line's Figma webhooks (docs/figma/ASSEMBLY-LINE.md §13), POST
 * actions/fields-library/webhooks/figma (Webhooks::ROUTE): Figma posts an event of a file whose webhooks
 * figma/webhooks pointed here, and the line syncs that file as «Check Figma» does. Figma signs in as nobody: the
 * event's passcode is the only proof it comes from the site's webhooks.
 *
 * @internal
 */
class WebhooksController extends Controller
{
    protected array|bool|int $allowAnonymous = ['figma' => self::ALLOW_ANONYMOUS_LIVE];

    public $enableCsrfValidation = false;

    // Pre:  a POST whose body is a Figma webhook event
    // Post: answers 403 to an event without the site's passcode (Webhooks::accepts()), else 200 {ok: true}; when the
    //       event names a file to sync (Webhooks::fileOf()), queues the sync on Craft's queue (WebhookRetry::enqueue())
    //       instead of running inside PHP-FPM. Logs each event, never its passcode
    public function actionFigma(): Response
    {
        $arrived = microtime(true);
        $this->requirePostRequest();
        $payload = json_decode($this->request->getRawBody(), true);
        $payload = is_array($payload) ? $payload : [];
        $event = is_string($payload['event_type'] ?? null) ? $payload['event_type'] : '?';
        if (!Webhooks::accepts($payload, Webhooks::passcode(Craft::$app->getConfig()->getGeneral()->securityKey))) {
            Craft::warning("Figma webhook {$event} refused: its passcode is not the site's.", __METHOD__);

            return $this->answer(false, 403);
        }
        $fileKey = Webhooks::fileOf($payload);
        if ($fileKey === null) {
            Craft::info("Figma webhook {$event}: nothing to sync.", __METHOD__);

            return $this->answer(true);
        }
        WebhookRetry::enqueue($fileKey, $event, $arrived);

        return $this->answer(true);
    }

    // Pre:  none
    // Post: returns the JSON answer {ok} with $status
    private function answer(bool $ok, int $status = 200): Response
    {
        $response = $this->response;
        $response->format = Response::FORMAT_RAW;
        $response->content = Json::encode(['ok' => $ok]);
        $response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');

        return $response->setStatusCode($status);
    }
}
