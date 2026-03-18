import importlib.util
import os
import time


INTERVAL_MS = int(os.environ.get("TEST_INTERVAL_MS", "60000"))
MODULE_PATH = os.path.join(os.getcwd(), "set-awaitable-interval.py")

SPEC = importlib.util.spec_from_file_location("set_awaitable_interval_module", MODULE_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError(f"No pude cargar el módulo {MODULE_PATH}")

MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)
set_awaitable_interval = MODULE.set_awaitable_interval


def callback() -> None:
    time.sleep(0.01)


if __name__ == "__main__":
    set_awaitable_interval(callback, INTERVAL_MS)
