<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use craft\db\Query;

/**
 * The 2.7.1 import line events' data (docs/figma/ASSEMBLY-LINE.md §5): 2.7.0 wrote each event's data as an encoded
 * string into the JSON column, which the DB layer encodes again, so the column held a JSON string and the history read
 * no data. Each such row gets its data back as the JSON object it encodes; a row already holding an object or an
 * array is left as it is.
 *
 * down: nothing to undo; the object is the form 2.7.0 meant to store.
 *
 * @internal
 */
class m261023_000900_fl_import_events_data extends Migration
{
    public const SCHEMA_VERSION = '2.7.1';

    public const EVENTS = '{{%fieldslibrary_import_events}}';

    // Pre:  the plugin is installed
    // Post: every event whose data is a JSON string encoding an object or an array holds that object or array
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::EVENTS)) {
            return true;
        }
        foreach ((new Query())->select(['id', 'data'])->from(self::EVENTS)->each(100, $this->db) as $row) {
            $data = self::repaired($row['data']);
            if ($data !== null) {
                $this->update(self::EVENTS, ['data' => $data], ['id' => (int) $row['id']], [], false);
            }
        }

        return true;
    }

    // Pre:  none
    // Post: returns true; the repaired data is the form the line reads
    public function safeDown(): bool
    {
        return true;
    }

    // Pre:  $raw is an event's data as the DB returns it (the JSON text of the column, or null)
    // Post: returns the object or array a JSON string column value encodes (the twice-encoded form), or null when the
    //       value is not such a string (null, already an object or an array, or unreadable)
    public static function repaired(mixed $raw): ?array
    {
        if (!is_string($raw)) {
            return null;
        }
        $once = json_decode($raw, true);
        if (!is_string($once)) {
            return null;
        }
        $twice = json_decode($once, true);

        return is_array($twice) ? $twice : null;
    }
}
