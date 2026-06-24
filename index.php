<?php

require_once __DIR__ . '/set-awaitable-interval.php';
require_once __DIR__ . '/trend-predictor.php';

return [
    'setAwaitableInterval' => 'setAwaitableInterval',
    'TrendPredictor' => TrendPredictor::class,
];
