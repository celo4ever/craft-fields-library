<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\records\PresetRecord;
use yii\db\JsonExpression;

/**
 * PresetRepository over PresetRecord (fieldslibrary_presets). The settings column holds the §2 JSON with
 * its maps as objects ({} when empty, never []); reads decode it back to PHP arrays, where both are [].
 *
 * @internal
 */
final class RecordPresetRepository implements PresetRepository
{
    // Pre:  $settings is a settings object (§2)
    // Post: returns the value upsert() assigns to the JSON settings column: a JsonExpression over
    //       SettingsCanonicalizer::jsonValue($settings). Craft's ActiveRecord passes an expression through
    //       untouched, whereas a plain value goes through ArrayHelper::toArray(), which turns every
    //       \stdClass back into an array and so every empty map into []
    public static function settingsColumn(array $settings): JsonExpression
    {
        return new JsonExpression(SettingsCanonicalizer::jsonValue($settings));
    }

    // Pre:  $value is the settings column as the record holds it after a read: decoded by the column
    //       schema, or a JSON string when the driver hands one back
    // Post: returns the settings as PHP arrays (JSON objects and lists both become arrays), or [] when the
    //       value is neither an array nor a JSON object/array string
    public static function settingsFromColumn(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    // Pre:  the fieldslibrary_presets table exists
    // Post: returns the stored preset with uid $uid, or null
    public function findByUid(string $uid): ?Preset
    {
        $record = PresetRecord::find()->where(['uid' => $uid])->one();

        return $record instanceof PresetRecord ? self::toPreset($record) : null;
    }

    // Pre:  the fieldslibrary_presets table exists
    // Post: returns the stored preset of $component with handle $handle, or null
    public function findByHandle(string $component, string $handle): ?Preset
    {
        $record = PresetRecord::find()->where(['component' => $component, 'handle' => $handle])->one();

        return $record instanceof PresetRecord ? self::toPreset($record) : null;
    }

    // Pre:  the fieldslibrary_presets table exists
    // Post: returns the presets of $component (all when null) ordered by component, sortOrder, name, id
    public function findAll(?string $component = null): array
    {
        $query = PresetRecord::find()->orderBy(['component' => SORT_ASC, 'sortOrder' => SORT_ASC, 'name' => SORT_ASC, 'id' => SORT_ASC]);
        if ($component !== null) {
            $query->where(['component' => $component]);
        }
        return self::presetsOf($query->all());
    }

    // Pre:  the fieldslibrary_presets table exists
    // Post: returns the presets of $component flagged isDefault, ordered by sortOrder, name, id
    public function findDefaults(string $component): array
    {
        return self::presetsOf(PresetRecord::find()
            ->where(['component' => $component, 'isDefault' => true])
            ->orderBy(['sortOrder' => SORT_ASC, 'name' => SORT_ASC, 'id' => SORT_ASC])
            ->all());
    }

    // Pre:  $preset->uid is non-empty; the table exists
    // Post: the row with $preset->uid holds $preset's values (inserted if missing), settings written by
    //       settingsColumn(); dateCreated, dateUpdated and id are managed by the record
    public function upsert(Preset $preset): void
    {
        $found = PresetRecord::find()->where(['uid' => $preset->uid])->one();
        $record = $found instanceof PresetRecord ? $found : new PresetRecord(['uid' => $preset->uid]);

        $record->component = $preset->component;
        $record->variant = $preset->variant;
        $record->handle = $preset->handle;
        $record->name = $preset->name;
        $record->settingsVersion = $preset->settingsVersion;
        $record->settings = self::settingsColumn($preset->settings);
        $record->sortOrder = $preset->sortOrder ?? 0;
        $record->source = $preset->source;
        $record->shippedHash = $preset->shippedHash;
        $record->isDefault = $preset->isDefault;

        $record->save(false);
    }

    // Pre:  the table exists
    // Post: no row with uid $uid exists
    public function deleteByUid(string $uid): void
    {
        PresetRecord::deleteAll(['uid' => $uid]);
    }

    // Pre:  the table exists
    // Post: returns the highest sortOrder among $component's presets, or -1 when it has none
    public function maxSortOrder(string $component): int
    {
        $max = PresetRecord::find()->where(['component' => $component])->max('[[sortOrder]]');

        return $max === null ? -1 : (int) $max;
    }

    // Pre:  $records is a preset query's all()
    // Post: returns each PresetRecord among them as a Preset (toPreset()), in order
    private static function presetsOf(array $records): array
    {
        $presets = [];
        foreach ($records as $record) {
            if ($record instanceof PresetRecord) {
                $presets[] = self::toPreset($record);
            }
        }

        return $presets;
    }

    // Pre:  $record is a loaded PresetRecord
    // Post: returns it as a Preset, settings decoded by settingsFromColumn()
    private static function toPreset(PresetRecord $record): Preset
    {
        return new Preset(
            (string) $record->uid,
            (string) $record->component,
            (string) $record->variant,
            (string) $record->handle,
            (string) $record->name,
            (int) $record->settingsVersion,
            self::settingsFromColumn($record->settings),
            (int) $record->sortOrder,
            (string) $record->source,
            $record->shippedHash !== null ? (string) $record->shippedHash : null,
            (int) $record->id,
            $record->dateCreated !== null ? (string) $record->dateCreated : null,
            $record->dateUpdated !== null ? (string) $record->dateUpdated : null,
            (bool) $record->isDefault,
        );
    }
}
