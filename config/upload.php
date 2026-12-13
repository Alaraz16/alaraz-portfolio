<?php
declare(strict_types=1);

$configuredUploadLimit = getenv('PORTFOLIO_MAX_UPLOAD_BYTES');
define(
    'PORTFOLIO_MAX_UPLOAD_BYTES',
    is_string($configuredUploadLimit) && ctype_digit($configuredUploadLimit) && (int) $configuredUploadLimit > 0
        ? (int) $configuredUploadLimit
        : 100 * 1024 * 1024
);
