<?php

use celo4ever\fieldslibrary\animation\Snippet;
use celo4ever\fieldslibrary\controllers\AnimationController;

// POST api/animation/parse: the Animation field's preview of a paste, as the sanitizer reads it.

describe('AnimationController', function () {
    it('answers a paste as the sanitizer reads it', function () {
        $answer = AnimationController::answer(json_encode(['paste' => '<div class="a" onclick="x()"></div><style>.a { color: red; }</style>']));

        expect($answer['status'])->toBe(200)
            ->and($answer['body']['data'])->toBe(Snippet::parse('<div class="a" onclick="x()"></div><style>.a { color: red; }</style>'))
            ->and($answer['body']['data']['removed'])->toBe(['event']);
    });

    it('refuses a body that holds no string paste', function (string $body) {
        $answer = AnimationController::answer($body);

        expect($answer['status'])->toBe(400)
            ->and($answer['body']['errors'][0]['code'])->toBe('invalid_json');
    })->with(['', '{not json', '[]', '{"paste": 3}', '"<div></div>"']);

    it('is one POST route under the API', function () {
        expect(AnimationController::cpUrlRules())->toBe(['POST fields-library/api/animation/parse' => 'fields-library/animation/parse']);
    });
});
