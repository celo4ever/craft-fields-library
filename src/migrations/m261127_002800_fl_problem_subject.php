<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;

/**
 * The 2.24.1 measured subject of the import line's problems (docs/figma/ASSEMBLY-LINE.md §2, §5): the column a
 * fidelity or range problem records what it was measured on, the import's package (figma/check) or the stored presets
 * («Check automatically»), so a check resolves only what its own subject measured. A problem recorded before it has no
 * subject, and either check resolves it, as before.
 *
 * down: drops the column, which holds only the line's state.
 *
 * @internal
 */
class m261127_002800_fl_problem_subject extends Migration
{
    public const SCHEMA_VERSION = '2.24.1';

    public const PROBLEMS = '{{%fieldslibrary_import_problems}}';

    // Pre:  the plugin is installed
    // Post: fieldslibrary_import_problems has the nullable column subject (a site whose Install already made it, or
    //       without the table, is unchanged)
    public function safeUp(): bool
    {
        $table = $this->db->getTableSchema(self::PROBLEMS, true);
        if ($table !== null && $table->getColumn('subject') === null) {
            $this->addColumn(self::PROBLEMS, 'subject', $this->string(16)->null());
        }

        return true;
    }

    // Pre:  none
    // Post: fieldslibrary_import_problems has no column subject
    public function safeDown(): bool
    {
        $table = $this->db->getTableSchema(self::PROBLEMS, true);
        if ($table !== null && $table->getColumn('subject') !== null) {
            $this->dropColumn(self::PROBLEMS, 'subject');
        }

        return true;
    }
}
