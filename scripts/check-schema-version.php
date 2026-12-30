<?php

declare(strict_types=1);

$manifestVersion = $argv[1] ?? '';
$schemaVersion = $argv[2] ?? '';

if ($manifestVersion !== '' && $schemaVersion === $manifestVersion) {
    exit(0);
}

if (
    preg_match('/^([0-9]+(?:\.[0-9]+){2,3})-RC[1-9][0-9]*$/D', $manifestVersion, $matches) === 1
    && $schemaVersion === $matches[1]
) {
    fwrite(STDERR, "::warning::Database schema {$schemaVersion} matches the target stable version of {$manifestVersion}; RC suffix tolerated.\n");
    exit(0);
}

fwrite(STDERR, 'Database schema version does not match the component manifest: '
    . ($schemaVersion !== '' ? $schemaVersion : 'missing') . ' != '
    . ($manifestVersion !== '' ? $manifestVersion : 'missing') . "\n");
exit(1);
