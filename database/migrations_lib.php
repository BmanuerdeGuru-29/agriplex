<?php
/** Shared migration runner used by migrate.php and install.php. */

function run_migrations(PDO $pdo): bool
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            migration   VARCHAR(190) PRIMARY KEY,
            applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $applied = $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(__DIR__ . '/migrations/*.sql');
    sort($files, SORT_STRING);

    $count = 0;
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $applied, true)) {
            continue;
        }
        echo "Applying $name... ";
        try {
            // MySQL DDL auto-commits, so a failed migration may be partly applied.
            // Fix the cause, restore from backup if needed, then rerun.
            $pdo->exec(file_get_contents($file));
            $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$name]);
            echo "done\n";
            $count++;
        } catch (PDOException $e) {
            echo "FAILED\n";
            fwrite(STDERR, $e->getMessage() . "\n");
            return false;
        }
    }
    echo $count ? "$count migration(s) applied.\n" : "Database is up to date.\n";
    return true;
}
