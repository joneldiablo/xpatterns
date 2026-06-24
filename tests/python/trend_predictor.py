import os
import sys

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", ".."))
sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "..", "xpatterns"))

from trend_predictor import TrendPredictor

EPSILON = 1e-6
passed = 0
failed = 0


def test(name, condition):
    global passed, failed
    if condition:
        print(f"  PASS {name}")
        passed += 1
    else:
        print(f"  FAIL {name}")
        failed += 1


# Linear
p = TrendPredictor(degree=1, max_points=5)
for x, y in [(0, 1), (1, 3), (2, 5), (3, 7)]:
    p.feed(float(x), float(y))
test("y(4) = 9", abs(p.predict(4) - 9) < EPSILON)
test("size = 4", p.size == 4)

# Quadratic
p2 = TrendPredictor(degree=2, max_points=10)
for x in range(-5, 6):
    p2.feed(float(x), float(x * x))
test("y(6) ~ 36", abs(p2.predict(6) - 36) < 0.1)
test("size <= maxPoints(10)", p2.size == 10)

# Insufficient data
p3 = TrendPredictor(degree=2)
p3.feed(0, 0)
p3.feed(1, 1)
test("degree 2 needs >=3 points", p3.predict(2) is None)

# Reset
p4 = TrendPredictor()
p4.feed(0, 0)
p4.feed(1, 1)
p4.feed(2, 4)
test("size = 3", p4.size == 3)
p4.reset()
test("size = 0 after reset", p4.size == 0)
test("predict null after reset", p4.predict(0) is None)

# Sliding window
p5 = TrendPredictor(degree=1, max_points=3)
p5.feed(0, 0)
p5.feed(1, 10)
p5.feed(2, 20)
test("y(3) = 30", abs(p5.predict(3) - 30) < EPSILON)
p5.feed(3, 30)
test("y(4) = 40 sliding", abs(p5.predict(4) - 40) < EPSILON)

print(f"\n{'PASS' if failed == 0 else 'FAIL'} trend-predictor: {passed} passed, {failed} failed")
sys.exit(0 if failed == 0 else 1)
