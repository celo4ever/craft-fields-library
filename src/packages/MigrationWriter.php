<?php

namespace celo4ever\fieldslibrary\packages;

/**
 * The content migration written into the site's migrations/ when a package's content model is new or changed
 * (field and entry type changes go through migrations): figma/build writes an import's (IMPORT), components/create
 * and components/migration a developer's package's (COMPONENT). It installs the package with PackageInstaller, so
 * `craft up` applies it on every environment. Its docblock names the content-model hash (identity(): with the sample
 * images, when there are), which tells whether a migration for that content model already exists.
 *
 * A package keeps one migration (the owner's decision, 2026-10-22): every one installs the package's current files,
 * so an older one only repeats the newest. plan() decides which one stays and which files of the same handle go,
 * of either kind; it never looks at the migrations table, and no other migration is the package's.
 *
 * @internal
 */
final class MigrationWriter
{
    public const IMPORT = 'import';

    public const COMPONENT = 'component';

    /** The kind of a package's removal migration (removal()), which files() never counts as the package's. */
    public const REMOVAL = 'remove';

    private const UID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    // The file name of a package migration (className()): its timestamp, its kind and its handle in snake case.
    private const FILE = '/^m\d{6}_\d{6}_fl_(?:import|component)_([a-z0-9_]+)\.php$/D';

    // Pre:  $handle is a component handle; $kind is IMPORT or COMPONENT
    // Post: returns the class name of the migration for $handle at $at: m<yymmdd>_<hhmmss>_fl_<kind>_<snake>
    public static function className(string $handle, \DateTimeInterface $at, string $kind = self::IMPORT): string
    {
        return 'm' . $at->format('ymd_His') . "_fl_{$kind}_" . str_replace('-', '_', $handle);
    }

    // Pre:  $dir is a package directory
    // Post: returns what identity() reads of it: 'content-model.json' and every 'samples/<file>' => its bytes ([] for
    //       a file that is missing)
    public static function packageFiles(string $dir): array
    {
        $dir = rtrim($dir, '/');
        $files = is_file("{$dir}/content-model.json") ? ['content-model.json' => (string) file_get_contents("{$dir}/content-model.json")] : [];
        foreach (glob("{$dir}/samples/*") ?: [] as $file) {
            $files['samples/' . basename($file)] = (string) file_get_contents($file);
        }

        return $files;
    }

    // Pre:  $files are a package's files (PackageBuilder::build(), packageFiles())
    // Post: returns the hash a migration installs: the sha1 of content-model.json, and with sample images
    //       the sha1 of it and every sample's path and sha1, so a changed image also gets a migration that
    //       installs it
    public static function identity(array $files): string
    {
        $hash = sha1($files['content-model.json']);
        $samples = array_values(array_filter(array_keys($files), static fn (string $path): bool => str_starts_with($path, 'samples/')));
        sort($samples);

        return $samples === [] ? $hash : sha1($hash . implode('', array_map(static fn (string $path): string => $path . sha1($files[$path]), $samples)));
    }

    // Pre:  $dir is the site migrations directory
    // Post: returns whether a migration file there installs $handle's content model $hash
    public static function exists(string $dir, string $handle, string $hash): bool
    {
        return self::installing($dir, $handle, $hash) !== null;
    }

    // Pre:  $dir is the site migrations directory (it may not exist)
    // Post: returns the file names of $handle's migrations there, of either kind, oldest first: the files named as
    //       className() names them for exactly that handle (another handle that ends the same way is not it)
    public static function files(string $dir, string $handle): array
    {
        $files = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $file) {
            if (preg_match(self::FILE, $file, $m) === 1 && $m[1] === str_replace('-', '_', $handle)) {
                $files[] = $file;
            }
        }
        sort($files);

        return $files;
    }

    // Pre:  as exists()
    // Post: returns the file name of the newest of $handle's migrations that installs $hash, or null
    public static function installing(string $dir, string $handle, string $hash): ?string
    {
        $found = null;
        foreach (self::files($dir, $handle) as $file) {
            if (str_contains((string) file_get_contents(rtrim($dir, '/') . "/{$file}"), "content-model {$hash}")) {
                $found = $file;
            }
        }

        return $found;
    }

    // Pre:  $dir is the site migrations directory; $files are the package's files (identity()); $at is now; $kind is
    //       the kind of a new migration
    // Post: returns {migration, class, source, remove}: the one migration $handle keeps, the newest existing one
    //       that installs the package's identity(), else a new one of $kind named for $at, whose PHP source is then
    //       'source' (null for an existing one), and the file names of every other migration of $handle there,
    //       oldest first, which go. Reads only; apply() writes and removes
    public static function plan(string $dir, string $handle, array $files, \DateTimeInterface $at, string $kind = self::IMPORT): array
    {
        $hash = self::identity($files);
        $existing = self::installing($dir, $handle, $hash);
        $class = $existing === null ? self::className($handle, $at, $kind) : substr($existing, 0, -4);
        $migration = "{$class}.php";

        return [
            'migration' => $migration,
            'class' => $class,
            'source' => $existing === null ? self::source($handle, $hash, $class, $kind) : null,
            'remove' => array_values(array_diff(self::files($dir, $handle), [$migration])),
        ];
    }

    // Pre:  $plan is plan()'s for $dir
    // Post: the new migration, when the plan has one, is written into $dir, created when missing (a new Craft project
    //       has no migrations/ folder), and the plan's other migrations are deleted; nothing else in $dir changes;
    //       throws \RuntimeException when $dir cannot be created or the migration cannot be written, so no caller
    //       reports a migration that is not there
    public static function apply(string $dir, array $plan): void
    {
        if ($plan['source'] !== null) {
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException("Cannot create {$dir}.");
            }
            $path = rtrim($dir, '/') . "/{$plan['migration']}";
            if (!is_writable($dir) || file_put_contents($path, $plan['source']) === false) {
                throw new \RuntimeException("Cannot write {$path}.");
            }
        }
        foreach ($plan['remove'] as $file) {
            unlink(rtrim($dir, '/') . "/{$file}");
        }
    }

    // Pre:  $dir is the site migrations directory; $uids are the sample image uids of the package $handle being removed
    //       (SampleAssets::uids())
    // Post: returns the file name of the migration written into $dir, created when missing, that deletes those assets
    //       wherever it runs (SampleAssets::deleteUids()), named className($handle, $at, REMOVAL); null, writing
    //       nothing, when $uids is empty; throws \InvalidArgumentException for a value that is no uid, before writing,
    //       and \RuntimeException when the file cannot be written
    public static function removal(string $dir, string $handle, array $uids, \DateTimeInterface $at): ?string
    {
        if ($uids === []) {
            return null;
        }
        foreach ($uids as $uid) {
            if (!is_string($uid) || preg_match(self::UID, $uid) !== 1) {
                throw new \InvalidArgumentException('A removal migration takes asset uids only.');
            }
        }
        $class = self::className($handle, $at, self::REMOVAL);
        $list = implode('', array_map(static fn (string $uid): string => "        '{$uid}',\n", $uids));
        $source = <<<PHP
<?php

namespace craft\\contentmigrations;

use craft\\db\\Migration;
use celo4ever\\fieldslibrary\\packages\\SampleAssets;

/**
 * Deletes the sample images of the component '{$handle}', removed from the site: the environment that removed it
 * deleted them then, and every other environment deletes them here, by their uids.
 * Generated by the removal of '{$handle}'.
 */
class {$class} extends Migration
{
    private const UIDS = [
{$list}    ];

    // Pre:  the Fields Library plugin is installed
    // Post: every asset of UIDS that exists is deleted; returns false when Craft refuses one
    public function safeUp(): bool
    {
        return SampleAssets::deleteUids(self::UIDS, static function (string \$line): void {
            echo "    > {\$line}\\n";
        });
    }

    // Pre:  none
    // Post: refuses: the images it deleted cannot come back
    public function safeDown(): bool
    {
        echo "    > The sample images this migration deleted cannot come back.\\n";

        return false;
    }
}

PHP;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}.");
        }
        $path = rtrim($dir, '/') . "/{$class}.php";
        if (!is_writable($dir) || file_put_contents($path, $source) === false) {
            throw new \RuntimeException("Cannot write {$path}.");
        }

        return "{$class}.php";
    }

    // Pre:  $handle is a component handle; $hash is the identity() the migration installs; $className its
    //       className() for $kind
    // Post: returns the migration's PHP source
    public static function source(string $handle, string $hash, string $className, string $kind = self::IMPORT): string
    {
        $about = $kind === self::IMPORT
            ? <<<TXT
 * Installs the component '{$handle}' imported from Figma (fields-library/components/{$handle}/): its
 * content model (its PresetField, and its entry type in the modules engine or its global set), its sample
 * images and its presets (plugin docs/figma/CONTRACTS.md).
 * Generated by `php craft fields-library/figma/build {$handle}` for content-model {$hash}.
TXT
            : <<<TXT
 * Installs the site's component '{$handle}' (fields-library/components/{$handle}/): its content model (its
 * PresetField, and its entry type in its engine), its sample images and its presets (plugin
 * docs/specs/P2-CONTRACTS.md §1.5).
 * Generated by `php craft fields-library/components/migration {$handle}` for content-model {$hash}.
TXT;

        return <<<PHP
<?php

namespace craft\\contentmigrations;

use craft\\db\\Migration;
use celo4ever\\fieldslibrary\\packages\\PackageInstaller;

/**
{$about}
 */
class {$className} extends Migration
{
    // Pre:  the Fields Library plugin is installed; Project Config is writable
    // Post: the package is installed (PackageInstaller::install()); returns false when a step fails
    public function safeUp(): bool
    {
        return PackageInstaller::install('{$handle}', static function (string \$line): void {
            echo "    > {\$line}\\n";
        });
    }

    // Pre:  as safeUp()
    // Post: the package's presets, sample images and content model are removed; returns false when one of its
    //       presets is in use, or a step fails
    public function safeDown(): bool
    {
        return PackageInstaller::remove('{$handle}', static function (string \$line): void {
            echo "    > {\$line}\\n";
        });
    }
}

PHP;
    }
}
