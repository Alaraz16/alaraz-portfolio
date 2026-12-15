<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This plan-only script must be run from the command line.\n");
}

$testKey = bin2hex(random_bytes(16));
$testSize = 16 * 1024 * 1024 - 1;
$chunkSize = 4 * 1024 * 1024;
$sha256 = str_repeat('0', 64);

echo "PLAN=NO_WRITES_PERFORMED\n";
echo 'TEST_STORAGE_KEY=' . $testKey . "\n";
echo 'TEST_FILE_SIZE=' . $testSize . "\n";
echo 'TEST_VISIBILITY=private' . "\n";
echo 'TEST_PARENT_ROW=portfolio_files' . "\n";
echo 'TEST_PARENT_SQL=INSERT INTO portfolio_files (storage_key, original_name, mime_type, file_size, sha256, visibility) VALUES (' .
    "'{$testKey}', 'tidb-large-file-validation.bin', 'application/octet-stream', {$testSize}, '<64-character-SHA256>', 'private')" . "\n";

$sizes = [4194304, 4194304, 4194304, 4194303];
foreach ($sizes as $index => $size) {
    echo "TEST_CHUNK_ROW={$index}|storage_key={$testKey}|chunk_index={$index}|chunk_size={$size}|sha256=<chunk-SHA256>|content=<{$size}-bytes-binary>" . "\n";
}

echo "ISOLATION_REQUIREMENT=No existing portfolio_files or portfolio_file_chunks row may have this key\n";
echo "NO_PROJECT_CHANGES=No INSERT/UPDATE/DELETE against personal_info, projects, skills, experience, users, contact_messages, or portfolio_comments\n";
echo "CLEANUP_SQL=DELETE FROM portfolio_files WHERE storage_key='{$testKey}';\n";
echo "EXPECTED_CLEANUP=portfolio_files row count 0; portfolio_file_chunks row count 0 (FK cascade); project and portfolio totals unchanged\n";
