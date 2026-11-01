<?php
/**
 * Initialize the managed schema once. This script never drops or recreates a database.
 */
require_once __DIR__ . '/../config/db.php';

$check = $conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'departments' LIMIT 1");
if ($check && $check->num_rows > 0) {
    fwrite(STDOUT, "FixMyCity schema already initialized.\n");
    exit(0);
}

$sql = file_get_contents(__DIR__ . '/schema.managed.sql');
if ($sql === false || trim($sql) === '') {
    fwrite(STDERR, "Managed schema file is missing or empty.\n");
    exit(1);
}

try {
    $conn->multi_query($sql);
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
    if ($conn->errno) {
        throw new RuntimeException($conn->error);
    }
    fwrite(STDOUT, "FixMyCity schema initialized.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Schema initialization failed: " . $e->getMessage() . "\n");
    exit(1);
}
