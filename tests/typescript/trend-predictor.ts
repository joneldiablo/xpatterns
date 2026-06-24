import assert from "node:assert/strict";
import { TrendPredictor } from "../../trend-predictor.ts";

const EPSILON = 1e-6;

const runLinearTest = (): void => {
  const p = new TrendPredictor({ degree: 1, maxPoints: 5 });
  // y = 2x + 1
  p.feed(0, 1);
  p.feed(1, 3);
  p.feed(2, 5);
  p.feed(3, 7);

  assert.ok(Math.abs(p.predict!(4)!) - 9 < EPSILON, `y(4) = 2*4+1 = 9`);
  assert.ok(p.size === 4);
  assert.ok(p.coefficients.length === 2);
  process.stdout.write("ok linear\n");
};

const runQuadraticTest = (): void => {
  const p = new TrendPredictor({ degree: 2, maxPoints: 10 });
  // y = x²
  for (let x = -5; x <= 5; x++) p.feed(x, x * x);

  const pred = p.predict(6)!;
  assert.ok(Math.abs(pred - 36) < 0.1, `y(6) = 36, got ${pred}`);
  assert.ok(p.size === 11);
  process.stdout.write("ok quadratic\n");
};

const runInsufficientDataTest = (): void => {
  const p = new TrendPredictor({ degree: 2 });
  p.feed(0, 0);
  p.feed(1, 1);
  assert.equal(p.predict(2), null, "degree 2 necesita ≥3 puntos");
  process.stdout.write("ok insufficient\n");
};

const runResetTest = (): void => {
  const p = new TrendPredictor();
  p.feed(0, 0);
  p.feed(1, 1);
  p.feed(2, 4);
  assert.ok(p.size === 3);
  p.reset();
  assert.equal(p.size, 0);
  assert.equal(p.predict(0), null);
  process.stdout.write("ok reset\n");
};

const runSlidingWindowTest = (): void => {
  const p = new TrendPredictor({ degree: 1, maxPoints: 3 });
  p.feed(0, 0); p.feed(1, 10); p.feed(2, 20);
  // y = 10x, debería predecir 30 en x=3
  assert.ok(Math.abs(p.predict(3)! - 30) < EPSILON);
  // feed nuevo punto, descarta el viejo (ventana FIFO)
  p.feed(3, 30);  // ahora tiene [1,10], [2,20], [3,30]
  assert.ok(Math.abs(p.predict(4)! - 40) < EPSILON, `sliding window y=10x`);
  process.stdout.write("ok sliding\n");
};

const main = (): void => {
  runLinearTest();
  runQuadraticTest();
  runInsufficientDataTest();
  runResetTest();
  runSlidingWindowTest();
  process.stdout.write("✅ trend-predictor: todas las pruebas pasaron\n");
};

main();
