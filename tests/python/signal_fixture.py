import os
import sys
import time

sys.path.insert(0, os.getcwd())

from xpatterns import set_awaitable_interval


INTERVAL_MS = int(os.environ.get("TEST_INTERVAL_MS", "60000"))


def callback() -> None:
    time.sleep(0.01)


if __name__ == "__main__":
    set_awaitable_interval(callback, INTERVAL_MS)
