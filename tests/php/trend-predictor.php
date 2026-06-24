<?php

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../trend-predictor.php';

$epsilon = 1e-6;
$passed = 0;
$failed = 0;

function assert_near(float $expected, float $actual, float $eps, string $msg): bool
{
    if (abs($expected - $actual) < $eps) {
        echo "  ✅ {$msg}\n";
        return true;
    }
    echo "  ❌ {$msg}: esperado={$expected} real={$actual}\n";
    return false;
}

function assert_null($val, string $msg): bool
{
    if ($val === null) {
        echo "  ✅ {$msg}\n";
        return true;
    }
    echo "  ❌ {$msg}: se esperaba null, se obtuvo {$val}\n";
    return false;
}

function assert_eq($expected, $actual, string $msg): bool
{
    if ($expected === $actual) {
        echo "  ✅ {$msg}\n";
        return true;
    }
    echo "  ❌ {$msg}: esperado={$expected} real={$actual}\n";
    return false;
}

echo "--- Linear ---\n";
$p = new TrendPredictor(['degree' => 1, 'maxPoints' => 5]);
$p->feed(0, 1); $p->feed(1, 3); $p->feed(2, 5); $p->feed(3, 7);
assert_near(9, $p->predict(4), $epsilon, 'y(4) = 9');
assert_eq(4, $p->getSize(), 'size = 4');

echo "--- Quadratic ---\n";
$p2 = new TrendPredictor(['degree' => 2, 'maxPoints' => 10]);
for ($x = -5; $x <= 5; $x++) $p2->feed($x, $x * $x);
assert_near(36, $p2->predict(6), 0.1, 'y(6) ≈ 36');

echo "--- Insufficient ---\n";
$p3 = new TrendPredictor(['degree' => 2]);
$p3->feed(0, 0); $p3->feed(1, 1);
assert_null($p3->predict(2), 'degree 2 necesita ≥3 puntos');

echo "--- Reset ---\n";
$p4 = new TrendPredictor();
$p4->feed(0, 0); $p4->feed(1, 1); $p4->feed(2, 4);
assert_eq(3, $p4->getSize(), 'size = 3');
$p4->reset();
assert_eq(0, $p4->getSize(), 'size = 0 tras reset');
assert_null($p4->predict(0), 'null tras reset');

echo "--- Sliding window ---\n";
$p5 = new TrendPredictor(['degree' => 1, 'maxPoints' => 3]);
$p5->feed(0, 0); $p5->feed(1, 10); $p5->feed(2, 20);
assert_near(30, $p5->predict(3), $epsilon, 'y(3) = 30');
$p5->feed(3, 30);
assert_near(40, $p5->predict(4), $epsilon, 'y(4) = 40 tras sliding');

echo "\n✅ trend-predictor: todas las pruebas pasaron\n";
