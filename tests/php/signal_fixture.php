<?php

require_once dirname(__DIR__, 2) . '/set-awaitable-interval.php';

$intervalMs = (int) (getenv('TEST_INTERVAL_MS') ?: '60000');

setAwaitableInterval(static function (): void {
    usleep(10 * 1000);
}, $intervalMs);
