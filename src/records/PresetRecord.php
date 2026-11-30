<?php

namespace celo4ever\fieldslibrary\records;

use craft\db\ActiveRecord;

/**
 * A row of fieldslibrary_presets: the DB cache of one v2 component preset (docs/specs/P2-CONTRACTS.md §3).
 * Written only by services\Presets::handleChanged()/handleDeleted(); everything else reads.
 *
 * @property int $id
 * @property string $uid
 * @property string $component
 * @property string $variant
 * @property string $handle
 * @property string $name
 * @property int $settingsVersion
 * @property array|string|\yii\db\JsonExpression $settings
 * @property string $source
 * @property string|null $shippedHash
 * @property bool $isDefault
 * @property int $sortOrder
 * @property string|null $dateCreated
 * @property string|null $dateUpdated
 * @internal
 */
class PresetRecord extends ActiveRecord
{
    public const TABLE = '{{%fieldslibrary_presets}}';

    // Pre:  none
    // Post: returns the table name of v2 component presets
    public static function tableName(): string
    {
        return self::TABLE;
    }
}
