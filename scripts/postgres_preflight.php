<?php

// Read-only inventory. Run against a MySQL snapshot and a migrated staging database.
$required = ['SOURCE_MYSQL_DSN', 'SOURCE_MYSQL_USER', 'TARGET_PGSQL_DSN', 'TARGET_PGSQL_USER'];
foreach ($required as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        fwrite(STDERR, "Missing environment variable: {$name}\n");
        exit(2);
    }
}

try {
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $source = new PDO(getenv('SOURCE_MYSQL_DSN'), getenv('SOURCE_MYSQL_USER'), getenv('SOURCE_MYSQL_PASSWORD') ?: '', $options);
    $target = new PDO(getenv('TARGET_PGSQL_DSN'), getenv('TARGET_PGSQL_USER'), getenv('TARGET_PGSQL_PASSWORD') ?: '', $options);
    $source->exec('SET SESSION TRANSACTION READ ONLY');
    $source->beginTransaction();
    $target->beginTransaction();
    $target->exec('SET TRANSACTION READ ONLY');

    $srcRows = $source->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll();
    $dstRows = $target->query("SELECT table_name, column_name, data_type, character_maximum_length, is_nullable, column_default, is_identity FROM information_schema.columns WHERE table_schema = current_schema() ORDER BY table_name, ordinal_position")->fetchAll();
    $sourceColumns = [];
    foreach ($srcRows as $row) {
        $sourceColumns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row;
    }
    $targetColumns = [];
    foreach ($dstRows as $row) {
        $targetColumns[$row['table_name']][$row['column_name']] = $row;
    }

    $quote = static fn (string $name): string => '`' . str_replace('`', '``', $name) . '`';
    $issues = 0;
    foreach ($sourceColumns as $table => $columns) {
        if ($table === 'migrations') continue;
        if (!isset($targetColumns[$table])) {
            echo "SOURCE_ONLY_TABLE {$table}\n";
            $issues++;
            continue;
        }
        $count = $source->query('SELECT COUNT(*) FROM ' . $quote($table))->fetchColumn();
        echo "TABLE {$table} rows={$count}\n";
        foreach ($columns as $column => $src) {
            if (!isset($targetColumns[$table][$column])) {
                echo "  SOURCE_ONLY_COLUMN {$column}\n";
                $issues++;
                continue;
            }
            $dst = $targetColumns[$table][$column];
            $col = $quote($column);
            $predicate = null;
            $reason = '';
            if ($dst['data_type'] === 'uuid') {
                $predicate = "CAST({$col} AS CHAR) NOT REGEXP '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$'";
                $reason = 'INVALID_UUID';
            } elseif (str_starts_with($dst['data_type'], 'timestamp') || $dst['data_type'] === 'date') {
                $predicate = "CAST({$col} AS CHAR) LIKE '0000-00-00%'";
                $reason = 'ZERO_DATE';
            } elseif ($dst['data_type'] === 'boolean') {
                $predicate = "CAST({$col} AS CHAR) NOT IN ('0','1','true','false')";
                $reason = 'INVALID_BOOLEAN';
            } elseif ($dst['character_maximum_length'] !== null) {
                $predicate = 'CHAR_LENGTH(' . $col . ') > ' . (int) $dst['character_maximum_length'];
                $reason = 'VALUE_TOO_LONG';
            }
            if ($predicate !== null) {
                $bad = (int) $source->query('SELECT COUNT(*) FROM ' . $quote($table) . ' WHERE ' . $col . ' IS NOT NULL AND ' . $predicate)->fetchColumn();
                if ($bad > 0) {
                    echo "  {$reason} {$column} count={$bad}\n";
                    $issues++;
                }
            }
            if ($dst['is_nullable'] === 'NO') {
                $nulls = (int) $source->query('SELECT COUNT(*) FROM ' . $quote($table) . ' WHERE ' . $col . ' IS NULL')->fetchColumn();
                if ($nulls > 0) {
                    echo "  NULL_IN_REQUIRED_COLUMN {$column} count={$nulls}\n";
                    $issues++;
                }
            }
        }
    }
    foreach ($targetColumns as $table => $columns) {
        if ($table === 'migrations') continue;
        if (!isset($sourceColumns[$table])) {
            echo "TARGET_ONLY_TABLE {$table}\n";
            continue;
        }
        foreach ($columns as $column => $dst) {
            if (!isset($sourceColumns[$table][$column]) && $dst['is_nullable'] === 'NO' && $dst['column_default'] === null && $dst['is_identity'] !== 'YES') {
                echo "TARGET_REQUIRED_COLUMN_MISSING {$table}.{$column}\n";
                $issues++;
            }
        }
    }
    $source->rollBack();
    $target->rollBack();
    echo "ISSUES {$issues}\n";
    exit($issues ? 1 : 0);
} catch (Throwable $e) {
    // PDO errors can contain connection details; do not print them.
    fwrite(STDERR, "Preflight failed. Check connection permissions, driver availability and schema access. No data was changed.\n");
    exit(2);
}
