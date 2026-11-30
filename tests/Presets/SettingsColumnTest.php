<?php

use craft\db\mysql\ColumnSchema;
use craft\helpers\Db;
use celo4ever\fieldslibrary\presets\RecordPresetRepository;
use celo4ever\fieldslibrary\presets\SettingsCanonicalizer;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use yii\db\ExpressionInterface;
use yii\db\mysql\JsonExpressionBuilder;
use yii\db\mysql\QueryBuilder;

// The fieldslibrary_presets.settings JSON column: empty §2 maps are stored as {} (not []), lists stay
// lists, reads decode to the same PHP arrays as before, and neither the hash input nor the Project Config
// payload changes.

// Pre:  $assigned is the value a PresetRecord's settings attribute is given
// Post: returns the JSON text MySQL receives for it: Craft's ActiveRecord::__set (Db::prepareValueForDb
//       for a json column), then the column's dbTypecast, then Yii's MySQL JsonExpressionBuilder
function fl_sc_written(mixed $assigned): string
{
    $column = new ColumnSchema();
    $column->name = 'settings';
    $column->type = 'json';
    $column->dbType = 'json';
    $column->phpType = 'array';

    $value = $column->dbTypecast(Db::prepareValueForDb($assigned, 'json'));
    expect($value)->toBeInstanceOf(ExpressionInterface::class);
    $params = [];
    (new JsonExpressionBuilder((new ReflectionClass(QueryBuilder::class))->newInstanceWithoutConstructor()))->build($value, $params);

    return (string) reset($params);
}

// Pre:  $json is the column text
// Post: returns what a read hands RecordPresetRepository: the column schema's phpTypecast, then settingsFromColumn()
function fl_sc_read(string $json): array
{
    $column = new ColumnSchema();
    $column->type = 'json';
    $column->dbType = 'json';
    $column->phpType = 'array';

    return RecordPresetRepository::settingsFromColumn($column->phpTypecast($json));
}

describe('settings column', function () {
    it('stores empty sections and empty node-level maps as {}', function () {
        $empty = ['nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => []];
        $nodes = ['nodes' => ['title' => ['style' => [], 'bg' => []], 'content' => ['style' => ['padding' => []]]]] + $empty;

        expect(fl_sc_written(RecordPresetRepository::settingsColumn($empty)))->toBe('{"nodes":{},"toggles":{},"options":{},"refs":{},"samples":{}}')
            ->and(fl_sc_written(RecordPresetRepository::settingsColumn($nodes)))->toBe('{"nodes":{"title":{"style":{},"bg":{}},"content":{"style":{"padding":{}}}},"toggles":{},"options":{},"refs":{},"samples":{}}');
    });

    it('was [] before, because Craft turns every object of a plain value back into an array', function () {
        expect(fl_sc_written(['refs' => [], 'toggles' => (object) []]))->toBe('{"refs":[],"toggles":[]}');
    });

    it('keeps lists as lists and leaves values it does not know alone', function () {
        $settings = [
            'nodes' => ['title' => ['style' => ['padding' => ['base' => '4', 'lg' => '8']], 'extra' => 'a b', 'ref' => '11111111-1111-4111-8111-111111111111', 'tags' => ['x', 'y'], 'meta' => []]],
            'toggles' => ['badge' => false],
            'options' => ['align' => 'center'],
            'refs' => [],
            'samples' => ['visual' => '44444444-4444-4444-8444-444444444444'],
            'future' => ['a', 'b'],
            'blank' => [],
        ];

        expect(fl_sc_written(RecordPresetRepository::settingsColumn($settings)))->toBe(
            '{"nodes":{"title":{"style":{"padding":{"base":"4","lg":"8"}},"extra":"a b","ref":"11111111-1111-4111-8111-111111111111","tags":["x","y"],"meta":[]}},'
            . '"toggles":{"badge":false},"options":{"align":"center"},"refs":{},"samples":{"visual":"44444444-4444-4444-8444-444444444444"},"future":["a","b"],"blank":[]}'
        )->and(json_encode(SettingsCanonicalizer::jsonValue(['nodes' => ['a', 'b']])))->toBe('{"nodes":["a","b"]}');
    });

    it('reads back the same PHP settings as were written, from the decoded value or a JSON string', function () {
        $settings = ['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => []];
        $json = fl_sc_written(RecordPresetRepository::settingsColumn($settings));

        expect(fl_sc_read($json))->toBe($settings)
            ->and(RecordPresetRepository::settingsFromColumn($json))->toBe($settings)
            ->and(RecordPresetRepository::settingsFromColumn('{"nodes":[],"refs":[]}'))->toBe(['nodes' => [], 'refs' => []])
            ->and(RecordPresetRepository::settingsFromColumn(null))->toBe([])
            ->and(RecordPresetRepository::settingsFromColumn('not json'))->toBe([]);
    });

    it('changes neither the hash nor the read-back settings of any real shipped preset', function () {
        $h = Harness::real();
        foreach (ShippedPresets::load(Harness::shippedComponentsDir()) as $entry) {
            $settings = $h->manager()->validateSettings($entry['component'], $entry['variant'], $entry['settings'])->normalized();
            $new = fl_sc_read(fl_sc_written(RecordPresetRepository::settingsColumn($settings)));
            $old = fl_sc_read(fl_sc_written($settings));

            expect($settings)->not->toBeNull($entry['file'])
                ->and($new)->toBe($old, $entry['file'])
                ->and(SettingsHasher::hash($new))->toBe(SettingsHasher::hash($settings), $entry['file']);
        }
    });

    it('leaves the Project Config payload as plain arrays', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $objects = 0;
        $payload = $preset->toConfig();
        array_walk_recursive($payload, static function ($v) use (&$objects) {
            $objects += is_object($v) ? 1 : 0;
        });

        expect($objects)->toBe(0)
            ->and($preset->toConfig()['settings']['refs'])->toBe([])
            ->and($h->config->values[$preset->path()]['settings'])->toBe(['options' => ['align' => 'left'], 'toggles' => ['badge' => true]]);
    });
});
