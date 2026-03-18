<?php

$exports = require dirname(__DIR__, 2) . '/index.php';
$setAwaitableInterval = $exports['setAwaitableInterval'];

$outputFile = getenv('TEST_OUTPUT_FILE');
$stateFile = getenv('TEST_STATE_FILE');
$workSeconds = (int) (getenv('TEST_WORK_SECONDS') ?: '180');
$intervalMs = (int) (getenv('TEST_INTERVAL_MS') ?: '60000');

if ($outputFile === false || $stateFile === false) {
    fwrite(STDERR, "TEST_OUTPUT_FILE and TEST_STATE_FILE are required\n");
    exit(1);
}

@mkdir(dirname($outputFile), 0777, true);
@mkdir(dirname($stateFile), 0777, true);

$readState = static function () use ($stateFile): array {
    if (!file_exists($stateFile)) {
        return ['run_count' => 0];
    }

    return json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR);
};

$writeState = static function (array $state) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($state, JSON_THROW_ON_ERROR));
};

$setAwaitableInterval(static function () use ($readState, $writeState, $outputFile, $workSeconds): void {
    $state = $readState();
    $runCount = $state['run_count'] + 1;
    $writeState(['run_count' => $runCount]);

    if ($runCount >= 2) {
        exit(0);
    }

    $deadline = microtime(true) + $workSeconds;
    $line = 0;

    while (microtime(true) < $deadline) {
        file_put_contents($outputFile, "line {$line} " . microtime(true) . PHP_EOL, FILE_APPEND);
        $line++;
        sleep(1);
    }
}, $intervalMs);
