<?php
/**
 * CASPA School OS – Database Migration Runner
 *
 * Runs database/migrations/*.sql in lexicographical order, tracks applied files
 * in `schema_migrations`, and skips migrations that have already been applied.
 * Safe to run multiple times.
 *
 * GUARD: CLI or localhost (127.0.0.1 / ::1) only.
 *
 * Usage:
 *   CLI:     php database/migrate.php
 *   Browser: http://localhost/Edunexa/database/migrate.php
 */

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        die('403 Forbidden – migrate.php may only run from localhost or the CLI.');
    }
}

define('ROOT', dirname(__DIR__));
require_once ROOT . '/includes/db.php';

function migrate_out(string $msg): void
{
    global $isCli;
    if ($isCli) {
        echo $msg . PHP_EOL;
    } else {
        echo '<p style="font-family:monospace;margin:2px 0">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
    }
}

/**
 * Split a raw SQL file into individual executable statements while respecting
 * quoted strings, identifiers, and SQL comments.
 *
 * @return string[]
 */
function split_sql_statements(string $sql): array
{
    $statements = [];
    $buffer     = '';
    $len        = strlen($sql);
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $inLineCmt  = false;
    $inBlockCmt = false;

    for ($i = 0; $i < $len; $i++) {
        $ch   = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineCmt) {
            if ($ch === "\n") {
                $inLineCmt = false;
            }
            continue;
        }

        if ($inBlockCmt) {
            if ($ch === '*' && $next === '/') {
                $inBlockCmt = false;
                $i++;
            }
            continue;
        }

        if ($inSingle) {
            $buffer .= $ch;
            if ($ch === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
                continue;
            }
            if ($ch === "'") {
                if ($next === "'") {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inSingle = false;
                }
            }
            continue;
        }

        if ($inDouble) {
            $buffer .= $ch;
            if ($ch === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
                continue;
            }
            if ($ch === '"') {
                if ($next === '"') {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inDouble = false;
                }
            }
            continue;
        }

        if ($inBacktick) {
            $buffer .= $ch;
            if ($ch === '`') {
                $inBacktick = false;
            }
            continue;
        }

        // Check for comments outside quotes
        if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) {
            $inLineCmt = true;
            $i++;
            continue;
        }
        if ($ch === '#') {
            $inLineCmt = true;
            continue;
        }
        if ($ch === '/' && $next === '*') {
            // Preserve MySQL conditional comments /*! ... */
            if ($i + 2 < $len && $sql[$i + 2] === '!') {
                $buffer .= $ch;
                continue;
            }
            $inBlockCmt = true;
            $i++;
            continue;
        }

        // Quote toggles
        if ($ch === "'") {
            $inSingle = true;
            $buffer  .= $ch;
            continue;
        }
        if ($ch === '"') {
            $inDouble = true;
            $buffer  .= $ch;
            continue;
        }
        if ($ch === '`') {
            $inBacktick = true;
            $buffer    .= $ch;
            continue;
        }

        if ($ch === ';') {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

$pdo = db();

// Ensure schema_migrations tracking table exists
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
        migration  VARCHAR(255) NOT NULL,
        applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_schema_migration (migration)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$appliedRows = $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$applied     = array_flip(array_map('strval', $appliedRows));

$files = glob(ROOT . '/database/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

migrate_out('=== CASPA School OS — Migration Runner ===');

if (empty($files)) {
    migrate_out('No migration files found in database/migrations/.');
    exit(0);
}

$appliedCount = 0;
$skippedCount = 0;

$recordSt = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:m)');

foreach ($files as $file) {
    $name = basename($file);
    if (isset($applied[$name])) {
        migrate_out("[SKIP] {$name} (already applied)");
        $skippedCount++;
        continue;
    }

    $rawSql = file_get_contents($file);
    if ($rawSql === false) {
        migrate_out("[FAIL] Unable to read {$name}");
        exit(1);
    }

    // Strip UTF-8 BOM if present
    $rawSql     = preg_replace('/^\xEF\xBB\xBF/', '', $rawSql);
    $statements = split_sql_statements($rawSql);

    try {
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
        }
        $recordSt->execute([':m' => $name]);
        migrate_out("[OK]   {$name} (" . count($statements) . ' statement(s))');
        $appliedCount++;
    } catch (Throwable $e) {
        migrate_out("[FAIL] {$name}: " . $e->getMessage());
        exit(1);
    }
}

migrate_out("Done. Applied: {$appliedCount}, Skipped: {$skippedCount}.");
