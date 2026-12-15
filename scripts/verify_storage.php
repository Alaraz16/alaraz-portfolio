<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$databaseName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($databaseName !== 'alaraz_portfolio_db') {
    fwrite(STDERR, 'Refusing to verify storage outside alaraz_portfolio_db. Current database=' . $databaseName . "\n");
    exit(2);
}

$statement = $pdo->query('SELECT storage_key, sha256, file_size FROM portfolio_files');
$checked = 0;
$failed = [];

while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
    $actualContext = hash_init('sha256');
    $chunks = $pdo->prepare(
        'SELECT chunk_size, sha256, content
         FROM portfolio_file_chunks
         WHERE storage_key=:key
         ORDER BY chunk_index'
    );
    $chunks->execute(['key' => $row['storage_key']]);
    $chunkRows = $chunks->fetchAll();
    $chunkSizeTotal = 0;
    foreach ($chunkRows as $chunk) {
        $content = $chunk['content'];
        $chunkData = is_resource($content) ? stream_get_contents($content) : (string) $content;
        if (strlen($chunkData) !== (int) $chunk['chunk_size']) {
            $failed[] = (string) $row['storage_key'] . ':chunk-size';
        }
        if (!hash_equals((string) $chunk['sha256'], hash('sha256', $chunkData))) {
            $failed[] = (string) $row['storage_key'] . ':chunk-hash';
        }
        $chunkSizeTotal += strlen($chunkData);
        hash_update($actualContext, $chunkData);
    }

    if ($chunkRows === []) {
        try {
            $legacy = $pdo->prepare(
                'SELECT content FROM portfolio_files WHERE storage_key=:key'
            );
            $legacy->execute(['key' => $row['storage_key']]);
            $legacyRow = $legacy->fetch(PDO::FETCH_ASSOC);
            $content = $legacyRow['content'] ?? null;
            $data = is_resource($content) ? stream_get_contents($content) : (string) $content;
            $chunkSizeTotal = strlen($data);
            hash_update($actualContext, $data);
        } catch (PDOException $exception) {
            $failed[] = (string) $row['storage_key'] . ':no-chunks-or-legacy-content';
        }
    }

    $actual = hash_final($actualContext);
    $checked++;
    if (!hash_equals((string) $row['sha256'], $actual)) {
        $failed[] = (string) $row['storage_key'];
    }
}

$examplePath = __DIR__ . '/../private_uploads/dc9e72f4bec429a59e8a05e9f4ee3e15.zip';
$exampleRow = $pdo->prepare('SELECT sha256, file_size FROM portfolio_files WHERE storage_key=:key');
$exampleRow->execute(['key' => 'dc9e72f4bec429a59e8a05e9f4ee3e15']);
$example = $exampleRow->fetch();
$localHash = is_file($examplePath) ? hash_file('sha256', $examplePath) : null;
$localSize = is_file($examplePath) ? (int) filesize($examplePath) : null;

echo 'CHECKED=' . $checked . "\n";
echo 'FAILED=' . count($failed) . "\n";
foreach ($failed as $key) {
    echo "HASH_MISMATCH=$key\n";
}
if ($example) {
    echo 'EXAMPLE_DB_SHA256=' . (string) $example['sha256'] . "\n";
    echo 'EXAMPLE_DB_SIZE=' . (string) $example['file_size'] . "\n";
    echo 'EXAMPLE_LOCAL_SHA256=' . (string) $localHash . "\n";
    echo 'EXAMPLE_LOCAL_SIZE=' . (string) $localSize . "\n";
}
