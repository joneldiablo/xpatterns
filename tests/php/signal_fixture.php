<?php

$exports = require dirname(__DIR__, 2) . '/index.php';
$setAwaitableInterval = $exports['setAwaitableInterval'];

$intervalMs = (int) (getenv('TEST_INTERVAL_MS') ?: '60000');

$setAwaitableInterval(static function (): void {
    usleep(10 * 1000);
}, $intervalMs);
