<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This migration must be run from the command line.\n");
}

require_once __DIR__ . '/../includes/bootstrap.php';

$root = dirname(__DIR__);
try {
    $databaseName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($databaseName !== 'alaraz_portfolio_db') {
        fwrite(STDERR, 'Refusing to migrate outside alaraz_portfolio_db. Current database=' . $databaseName . "\n");
        exit(2);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Unable to verify migration database: ' . $exception->getMessage() . "\n");
    exit(2);
}

$results = ['migrated' => 0, 'already_migrated' => 0, 'skipped' => 0, 'failed' => []];
$chunkSize = 4 * 1024 * 1024;

$capabilities = ['database_version' => 'unknown', 'max_allowed_packet' => 'unknown', 'txn_entry_size_limit' => 'unknown'];
try {
    $capabilities['database_version'] = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    foreach (['max_allowed_packet', 'txn_entry_size_limit'] as $variable) {
        $statement = $pdo->query("SHOW VARIABLES LIKE '" . str_replace("'", "''", $variable) . "'");
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $capabilities[$variable] = (string) ($row['Value'] ?? $row['value'] ?? 'unknown');
        }
    }
} catch (PDOException $exception) {
    $results['failed'][] = 'Unable to inspect safe storage capabilities: ' . $exception->getMessage();
}

echo 'DATABASE_VERSION=' . $capabilities['database_version'] . "\n";
echo 'MAX_ALLOWED_PACKET=' . $capabilities['max_allowed_packet'] . "\n";
echo 'TXN_ENTRY_SIZE_LIMIT=' . $capabilities['txn_entry_size_limit'] . "\n";
echo 'CHUNK_SIZE=' . $chunkSize . "\n";

$migrate = function (string $legacyPath, string $visibility, string $originalName, ?string $mime = null, ?string $sourceOverride = null) use ($pdo, $root, &$results, $chunkSize): ?string {
    $sourcePath = $sourceOverride ?? $legacyPath;
    if (!preg_match('~^(uploads|private_uploads)/([a-f0-9]{32})\.([a-z0-9]+)$~D', $sourcePath, $matches)) {
        $results['failed'][] = $legacyPath . ': invalid legacy path';
        return null;
    }

    $file = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sourcePath);
    if (!is_file($file) || !is_readable($file)) {
        $results['failed'][] = $legacyPath . ': local file is missing or unreadable';
        return null;
    }

    $size = (int) filesize($file);
    if ($size <= 0) {
        $results['failed'][] = $legacyPath . ': file is empty';
        return null;
    }
    if ($size > 16 * 1024 * 1024 - 1) {
        $results['failed'][] = $legacyPath . ': exceeds the MEDIUMBLOB 16 MiB limit';
        return null;
    }

    $sha256 = hash_file('sha256', $file);
    if (!is_string($sha256) || strlen($sha256) !== 64) {
        $results['failed'][] = $legacyPath . ': unable to calculate SHA-256';
        return null;
    }

    $preferredKey = $matches[2];
    $extension = strtolower($matches[3]);
    $inserted = false;

    try {
        $existingByHash = $pdo->prepare(
            'SELECT storage_key
             FROM portfolio_files
             WHERE sha256=:sha256 AND visibility=:visibility LIMIT 1'
        );
        $existingByHash->execute(['sha256' => $sha256, 'visibility' => $visibility]);
        $existingKey = $existingByHash->fetchColumn();

        if (is_string($existingKey) && preg_match('/^[a-f0-9]{32}$/D', $existingKey)) {
            store_database_file_chunks($pdo, $existingKey, $file, $size);
            $results['already_migrated']++;
            echo "UNCHANGED $legacyPath sha256=$sha256 key=$existingKey\n";
            return 'stored/' . $existingKey . '.' . $extension;
        }

        $existingByKey = $pdo->prepare(
            'SELECT sha256 FROM portfolio_files WHERE storage_key=:key LIMIT 1'
        );
        $existingByKey->execute(['key' => $preferredKey]);
        $keyHash = $existingByKey->fetchColumn();
        if (is_string($keyHash)) {
            $results['failed'][] = $legacyPath . ': storage key is already assigned to a different file';
            return null;
        }

        $insert = $pdo->prepare(
            'INSERT INTO portfolio_files
             (storage_key, original_name, mime_type, file_size, sha256, visibility)
             VALUES (:key, :name, :mime, :size, :sha256, :visibility)'
        );
        $insert->bindValue(':key', $preferredKey, PDO::PARAM_STR);
        $insert->bindValue(':name', mb_substr($originalName, 0, 255), PDO::PARAM_STR);
        $insert->bindValue(':mime', is_string($mime) && $mime !== '' ? $mime : (mime_content_type($file) ?: 'application/octet-stream'), PDO::PARAM_STR);
        $insert->bindValue(':size', $size, PDO::PARAM_INT);
        $insert->bindValue(':sha256', $sha256, PDO::PARAM_STR);
        $insert->bindValue(':visibility', $visibility, PDO::PARAM_STR);
        $insert->execute();
        $inserted = true;

        store_database_file_chunks($pdo, $preferredKey, $file, $size);

        $results['migrated']++;
        echo "MIGRATED $legacyPath sha256=$sha256 key=$preferredKey\n";
        return 'stored/' . $preferredKey . '.' . $extension;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($inserted) {
            try {
                $pdo->prepare('DELETE FROM portfolio_file_chunks WHERE storage_key=:key')->execute(['key' => $preferredKey]);
                $pdo->prepare('DELETE FROM portfolio_files WHERE storage_key=:key')->execute(['key' => $preferredKey]);
            } catch (Throwable $cleanupException) {
                $results['failed'][] = $legacyPath . ': failed to clean orphaned storage row: ' . $cleanupException->getMessage();
            }
        }
        error_log('Storage migration failed for ' . $legacyPath . ': ' . $exception->getMessage());
        $results['failed'][] = $legacyPath . ': database migration failed';
        return null;
    }
};

try {
    foreach ([$root . DIRECTORY_SEPARATOR . 'uploads', $root . DIRECTORY_SEPARATOR . 'private_uploads'] as $directory) {
        if (!is_dir($directory)) {
            continue;
        }
        foreach (glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (!is_file($file) || !preg_match('/^([a-f0-9]{32})\.[a-z0-9]+$/D', basename($file), $matches)) {
                continue;
            }
            $key = $matches[1];
            $sha256 = hash_file('sha256', $file);
            if (!is_string($sha256)) {
                continue;
            }
            $row = $pdo->prepare(
                'SELECT storage_key FROM portfolio_files WHERE storage_key=:key AND sha256=:sha256 LIMIT 1'
            );
            $row->execute(['key' => $key, 'sha256' => $sha256]);
            $storedKey = $row->fetchColumn();
            if (is_string($storedKey) && preg_match('/^[a-f0-9]{32}$/D', $storedKey)) {
                store_database_file_chunks($pdo, $storedKey, $file, (int) filesize($file));
                echo "CHUNK-READY " . basename(str_replace('\\', '/', $file)) . " sha256=$sha256 key=$storedKey\n";
            }
        }
    }

    $personRows = $pdo->query(
        'SELECT id, profile_image
         FROM personal_info
         WHERE profile_image IS NOT NULL AND profile_image<>\'\''
    )->fetchAll();
    foreach ($personRows as $person) {
        $legacyPath = (string) $person['profile_image'];
        if (str_starts_with($legacyPath, 'stored/')) {
            continue;
        }
        $newPath = $migrate($legacyPath, 'public', basename(str_replace('\\', '/', $legacyPath)));
        if ($newPath !== null) {
            $pdo->prepare('UPDATE personal_info SET profile_image=:path WHERE id=:id')
                ->execute(['path' => $newPath, 'id' => (int) $person['id']]);
        } else {
            $results['skipped']++;
        }
    }

    $projectRows = $pdo->query(
        'SELECT id, project_image, project_attachment_path, project_attachment_name, project_attachment_mime
         FROM projects'
    )->fetchAll();
    foreach ($projectRows as $project) {
        $imagePath = (string) ($project['project_image'] ?? '');
        if ($imagePath !== '' && !str_starts_with($imagePath, 'stored/')) {
            $newPath = $migrate($imagePath, 'public', basename(str_replace('\\', '/', $imagePath)));
            if ($newPath !== null) {
                $pdo->prepare('UPDATE projects SET project_image=:path WHERE id=:id')
                    ->execute(['path' => $newPath, 'id' => (int) $project['id']]);
            } else {
                $results['skipped']++;
            }
        }

        $attachmentPath = (string) ($project['project_attachment_path'] ?? '');
        if ($attachmentPath !== '' && !str_starts_with($attachmentPath, 'stored/')) {
            $originalName = (string) ($project['project_attachment_name'] ?? basename(str_replace('\\', '/', $attachmentPath)));
            $mime = $project['project_attachment_mime'] ?? null;
            $attachmentSources = [
                'Alaraz_Earl_WebLab.zip' => 'private_uploads/dc9e72f4bec429a59e8a05e9f4ee3e15.zip',
                'Alaraz_Php_Activity.zip' => 'private_uploads/fba2e3f3ac59d0d9b2f4c772f730cc0a.zip',
                'ALARAZ_Operators.zip' => 'private_uploads/60c422f8f9f75b61880d4ec8fe4cc7c9.zip',
                'Alaraz_4Activity 4-1.zip' => 'private_uploads/b92a3414e2b5226c9a3ce872670bb2fc.zip',
                'Alaraz_4Activity 4-2.zip' => 'private_uploads/9a02d843a0bd5804d05a2bd5d9465137.zip',
                'Alaraz_Activity-Array.zip' => 'private_uploads/b262cbe9d5e82ea68a3646f12cbde52c.zip',
                'ALARAZ_Assignment-Array.zip' => 'private_uploads/01c16e8336e0ef44ba272056bf940f7a.zip',
                'Alaraz_Activity_PHP.zip' => 'private_uploads/37c34d372314d87ea11e2d76d38d7a74.zip',
                'ALARAZ.zip' => 'private_uploads/7481a47a18f03da0d501488970c911a1.zip',
                'Alaraz_.zip' => 'private_uploads/d8c3cb89228c63a97c61848af5d4a020.zip',
                'ALARAZ_Activity2.zip' => 'private_uploads/fc57493396c4eb5a7d450b5edf71486e.zip',
            ];
            $sourceOverride = $attachmentSources[$originalName] ?? null;
            if ((int) $project['id'] === 1) {
                $sourceOverride = 'private_uploads/dc9e72f4bec429a59e8a05e9f4ee3e15.zip';
            }
            $newPath = $migrate(
                $attachmentPath,
                'private',
                $originalName,
                is_string($mime) ? $mime : null,
                $sourceOverride
            );
            if ($newPath !== null) {
                $sourceFile = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $sourceOverride);
                $pdo->prepare(
                    'UPDATE projects
                     SET project_attachment_path=:path,
                         project_attachment_size=:size
                     WHERE id=:id'
                )->execute([
                    'path' => $newPath,
                    'size' => is_file($sourceFile) ? (int) filesize($sourceFile) : null,
                    'id' => (int) $project['id'],
                ]);
            } else {
                $results['skipped']++;
            }
        }
    }
} catch (Throwable $exception) {
    error_log('Storage migration stopped: ' . $exception->getMessage());
    $results['failed'][] = 'Migration stopped before completion';
}

echo "\nMIGRATION SUMMARY\n";
echo 'Migrated: ' . $results['migrated'] . "\n";
echo 'Already in storage: ' . $results['already_migrated'] . "\n";
echo 'Skipped: ' . $results['skipped'] . "\n";
foreach ($results['failed'] as $failure) {
    echo 'FAILED: ' . $failure . "\n";
}
