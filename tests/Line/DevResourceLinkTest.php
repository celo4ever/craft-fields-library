<?php

use celo4ever\fieldslibrary\figma\extract\FigmaDevResources;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;

require_once __DIR__ . '/support.php';

// The link from a component set to its review page (docs/figma/ASSEMBLY-LINE.md §10.10): one Dev resource of the
// set named DevResourceLink::NAME, found again in Figma each time, the designers' own links never touched; Figma is
// a fake throughout.

const FL_DR_URL = 'https://craft.test/admin/fields-library/imports/K/area-features/review';

// Pre:  $resources are the file K's Dev resources
// Post: returns [the link over a fake Figma holding them, the fake]
function fl_dr_link(array $resources = []): array
{
    $figma = new FlLfDevResources($resources);

    return [new DevResourceLink($figma), $figma];
}

// Pre:  none
// Post: returns a Dev resource of node $node of the file K
function fl_dr_resource(string $id, string $name, string $url, string $node = '1:2'): array
{
    return ['id' => $id, 'name' => $name, 'url' => $url, 'file_key' => 'K', 'node_id' => $node];
}

describe('linking a set to its review page', function () {
    it('posts the link when the set has none', function () {
        [$link, $figma] = fl_dr_link();

        expect($link->link('K', '1:2', FL_DR_URL))->toBeNull()
            ->and($figma->calls)->toBe(['list 1:2', 'post 1:2 ' . FL_DR_URL])
            ->and($figma->resources)->toBe([fl_dr_resource('d1', 'Fields Library review', FL_DR_URL)]);
    });

    it('changes nothing when the set already links to the page, however often it is given the Ok', function () {
        [$link, $figma] = fl_dr_link([fl_dr_resource('d9', DevResourceLink::NAME, FL_DR_URL)]);
        $link->link('K', '1:2', FL_DR_URL);

        expect($link->link('K', '1:2', FL_DR_URL))->toBeNull()
            ->and($figma->calls)->toBe(['list 1:2', 'list 1:2']);
    });

    it('replaces its own link to another page, and never touches the designers\' links', function () {
        $theirs = fl_dr_resource('d7', 'Storybook', 'https://storybook.test/features');
        [$link, $figma] = fl_dr_link([$theirs, fl_dr_resource('d8', DevResourceLink::NAME, 'https://old.test/review'), fl_dr_resource('d9', DevResourceLink::NAME, FL_DR_URL, '5:6')]);

        expect($link->link('K', '1:2', FL_DR_URL))->toBeNull()
            ->and($figma->calls)->toBe(['list 1:2', 'delete d8', 'post 1:2 ' . FL_DR_URL])
            ->and(array_column($figma->resources, 'id'))->toBe(['d7', 'd9', 'd1']);
    });

    it('unlinks only its own link on a removal', function () {
        [$link, $figma] = fl_dr_link([fl_dr_resource('d7', 'Storybook', 'https://storybook.test/features'), fl_dr_resource('d8', DevResourceLink::NAME, FL_DR_URL)]);

        expect($link->unlink('K', '1:2'))->toBeNull()
            ->and($figma->calls)->toBe(['list 1:2', 'delete d8'])
            ->and(array_column($figma->resources, 'id'))->toBe(['d7']);
    });

    it('answers why Figma refused, without throwing', function () {
        $figma = new FlLfDevResources([], new FigmaRefusal('Figma refused the file K (403: Invalid scope): FIGMA_TOKEN needs the scope file_dev_resources:read and an account that can open the file.', 403, 'file_dev_resources:read'));
        $link = new DevResourceLink($figma);

        expect($link->link('K', '1:2', FL_DR_URL))->toContain('needs the scope file_dev_resources:read')
            ->and($link->unlink('K', '1:2'))->toContain('needs the scope file_dev_resources:read');
    });

    it('is there only with FIGMA_TOKEN, over the client of that token', function () {
        $given = null;
        $link = DevResourceLink::craft(static fn (string $name): ?string => $name === 'FIGMA_TOKEN' ? 'figd_test' : null, static function (string $token) use (&$given): FigmaDevResources {
            $given = $token;

            return new FlLfDevResources();
        });

        expect($link)->toBeInstanceOf(DevResourceLink::class)
            ->and($given)->toBe('figd_test')
            ->and(DevResourceLink::craft(static fn (): ?string => null))->toBeNull()
            ->and(DevResourceLink::craft(static fn (): string => ''))->toBeNull();
    });
});
