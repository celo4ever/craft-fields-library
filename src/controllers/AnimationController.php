<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\web\Controller;
use celo4ever\fieldslibrary\animation\Snippet;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use yii\web\Response;

/**
 * POST fields-library/api/animation/parse (docs/specs/ANIMATIONS.md): a paste read as animation\Snippet reads it, for the
 * Animation field's preview. It reads and writes nothing else, so any CP user who edits content may call it, logged in
 * and with Craft's CSRF token.
 *
 * @internal
 */
class AnimationController extends Controller
{
    use EnvelopeResponses;

    public const PARSE_ROUTE = ApiController::ROUTE_PREFIX . '/animation/parse';

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route
    public static function cpUrlRules(): array
    {
        return ['POST ' . self::PARSE_ROUTE => 'fields-library/animation/parse'];
    }

    // Pre:  $body is the request's raw body
    // Post: returns the response: 200 with Snippet::parse() of the body's paste; 400 'invalid_json' for a body that is
    //       not a JSON object holding a string paste; pure, so it is testable
    public static function answer(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !is_string($decoded['paste'] ?? null)) {
            return ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The body must be a JSON object with a string paste.');
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(Snippet::parse($decoded['paste']))];
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) ran in parent::beforeAction()
    // Post: the action runs on a CP POST; anything else is refused by Craft
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePostRequest();

        return true;
    }

    // Pre:  POST with a JSON body {paste}
    // Post: responds with answer()'s result
    public function actionParse(): Response
    {
        try {
            return $this->envelope(self::answer((string) $this->request->getRawBody()));
        } catch (\Throwable $e) {
            return $this->envelope(self::serverError($e));
        }
    }
}
