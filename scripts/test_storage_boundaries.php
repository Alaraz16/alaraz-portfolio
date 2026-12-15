<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$passed = 0;
$failed = [];

if (PORTFOLIO_MAX_UPLOAD_BYTES !== 16 * 1024 * 1024 - 1) {
    $failed[] = 'Application limit does not match MEDIUMBLOB-safe limit';
} else {
    $passed++;
}

$chunkSize = 4 * 1024 * 1024;
$key = bin2hex(random_bytes(16));
$keyCheck = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM portfolio_files WHERE storage_key=:key1)
        + (SELECT COUNT(*) FROM portfolio_file_chunks WHERE storage_key=:key2)'
);
$keyCheck->execute(['key1' => $key, 'key2' => $key]);
if ((int) $keyCheck->fetchColumn() !== 0) {
    $failed[] = 'Boundary test storage key collision';
}
$boundaryFile = tempnam(sys_get_temp_dir(), 'portfolio-boundary-');
if ($boundaryFile === false) {
    $failed[] = 'Unable to create boundary temp file';
} else {
    $handle = fopen($boundaryFile, 'wb');
    if ($handle === false) {
        $failed[] = 'Unable to open boundary temp file';
    } else {
        $remaining = PORTFOLIO_MAX_UPLOAD_BYTES;
        $block = str_repeat("\0", 1024);
        while ($remaining > 0) {
            $writeSize = min($remaining, strlen($block));
            fwrite($handle, substr($block, 0, $writeSize));
            $remaining -= $writeSize;
        }
        fclose($handle);

        try {
            $pdo->exec('DELETE FROM portfolio_file_chunks WHERE storage_key=' . $pdo->quote($key));
            $pdo->exec('DELETE FROM portfolio_files WHERE storage_key=' . $pdo->quote($key));
            $insert = $pdo->prepare(
                'INSERT INTO portfolio_files
                 (storage_key, original_name, mime_type, file_size, sha256, visibility)
                 VALUES (:key, :name, :mime, :size, :sha256, :visibility)'
            );
            $sha256 = hash_file('sha256', $boundaryFile);
            $insert->execute([
                'key' => $key,
                'name' => 'boundary.bin',
                'mime' => 'application/octet-stream',
                'size' => filesize($boundaryFile),
                'sha256' => $sha256,
                'visibility' => 'private',
            ]);
            store_database_file_chunks($pdo, $key, $boundaryFile, (int) filesize($boundaryFile));

            $row = $pdo->prepare(
                'SELECT COUNT(*) AS chunk_count, COALESCE(SUM(chunk_size), 0) AS chunk_bytes
                 FROM portfolio_file_chunks
                 WHERE storage_key=:key'
            );
            $row->execute(['key' => $key]);
            $result = $row->fetch();
            $expectedChunks = (int) ceil(PORTFOLIO_MAX_UPLOAD_BYTES / $chunkSize);
            if ((int) $result['chunk_count'] === $expectedChunks
                && (int) $result['chunk_bytes'] === PORTFOLIO_MAX_UPLOAD_BYTES
            ) {
                $passed++;
            } else {
                $failed[] = 'Boundary chunk count or byte count is incorrect';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failed[] = 'Boundary storage failed: ' . $exception->getMessage();
        } finally {
            $pdo->prepare('DELETE FROM portfolio_files WHERE storage_key=:key')->execute(['key' => $key]);
            @unlink($boundaryFile);
        }
    }
}

if (PORTFOLIO_MAX_UPLOAD_BYTES >= 16 * 1024 * 1024) {
    $failed[] = 'Oversized 16 MiB boundary is not rejected';
} else {
    $passed++;
}

$repairKey = bin2hex(random_bytes(16));
$repairFile = tempnam(sys_get_temp_dir(), 'portfolio-repair-');
if ($repairFile !== false) {
    file_put_contents($repairFile, 'abc');
    try {
        $pdo->exec('DELETE FROM portfolio_file_chunks WHERE storage_key=' . $pdo->quote($repairKey));
        $pdo->exec('DELETE FROM portfolio_files WHERE storage_key=' . $pdo->quote($repairKey));
        $sha256 = hash_file('sha256', $repairFile);
        $pdo->prepare(
            'INSERT INTO portfolio_files
             (storage_key, original_name, mime_type, file_size, sha256, visibility)
             VALUES (:key, :name, :mime, :size, :sha256, :visibility)'
        )->execute([
            'key' => $repairKey,
            'name' => 'repair.txt',
            'mime' => 'text/plain',
            'size' => 3,
            'sha256' => $sha256,
            'visibility' => 'private',
        ]);

        $chunkSource = fopen($repairFile, 'rb');
        $chunkStream = fopen('php://temp', 'w+b');
        fwrite($chunkStream, fread($chunkSource, 4 * 1024 * 1024));
        rewind($chunkStream);
        $pdo->prepare(
            'INSERT INTO portfolio_file_chunks
             (storage_key, chunk_index, chunk_size, sha256, content)
             VALUES (:key, 0, 3, :sha256, :content)'
        )->execute([
            'key' => $repairKey,
            'sha256' => hash('sha256', 'abc'),
            'content' => $chunkStream,
        ]);
        fclose($chunkStream);
        fclose($chunkSource);

        $pdo->prepare('DELETE FROM portfolio_file_chunks WHERE storage_key=:key')->execute(['key' => $repairKey]);
        store_database_file_chunks($pdo, $repairKey, $repairFile, 3);
        $verified = read_verified_database_file($pdo, $repairKey, 'private');
        if ($verified && $verified['size'] === 3 && $verified['sha256'] === $sha256) {
            $passed++;
        } else {
            $failed[] = 'Missing chunk repair did not produce the expected file';
        }

        $pdo->prepare(
            'UPDATE portfolio_file_chunks
             SET sha256=:hash
             WHERE storage_key=:key'
        )->execute(['key' => $repairKey, 'hash' => str_repeat('0', 64)]);
        $corruptVerified = read_verified_database_file($pdo, $repairKey, 'private');
        if ($corruptVerified === null) {
            $passed++;
        } else {
            $failed[] = 'Corrupt chunk hash was accepted';
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $failed[] = 'Repair/resume test failed: ' . $exception->getMessage();
    } finally {
        $pdo->prepare('DELETE FROM portfolio_files WHERE storage_key=:key')->execute(['key' => $repairKey]);
        @unlink($repairFile);
    }
} else {
    $failed[] = 'Unable to create repair test file';
}

echo 'PASSED=' . $passed . "\n";
echo 'FAILED=' . count($failed) . "\n";
foreach ($failed as $failure) {
    echo 'FAIL: ' . $failure . "\n";
}
