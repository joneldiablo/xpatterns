import importlib.util
import json
import os
import time


OUTPUT_FILE = os.environ["TEST_OUTPUT_FILE"]
STATE_FILE = os.environ["TEST_STATE_FILE"]
WORK_SECONDS = int(os.environ.get("TEST_WORK_SECONDS", "180"))
INTERVAL_MS = int(os.environ.get("TEST_INTERVAL_MS", "60000"))
MODULE_PATH = os.path.join(os.getcwd(), "set-awaitable-interval.py")

SPEC = importlib.util.spec_from_file_location("set_awaitable_interval_module", MODULE_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError(f"No pude cargar el módulo {MODULE_PATH}")

MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)
set_awaitable_interval = MODULE.set_awaitable_interval


def read_state() -> dict:
    if not os.path.exists(STATE_FILE):
        return {"run_count": 0}
    with open(STATE_FILE, "r", encoding="utf-8") as handle:
        return json.load(handle)


def write_state(state: dict) -> None:
    with open(STATE_FILE, "w", encoding="utf-8") as handle:
        json.dump(state, handle)


def callback() -> None:
    state = read_state()
    run_count = state["run_count"] + 1
    write_state({"run_count": run_count})

    if run_count >= 2:
        raise SystemExit(0)

    deadline = time.time() + WORK_SECONDS
    line = 0
    while time.time() < deadline:
        with open(OUTPUT_FILE, "a", encoding="utf-8") as handle:
            handle.write(f"line {line} {time.time()}\n")
        line += 1
        time.sleep(1)


if __name__ == "__main__":
    os.makedirs(os.path.dirname(OUTPUT_FILE), exist_ok=True)
    os.makedirs(os.path.dirname(STATE_FILE), exist_ok=True)
    set_awaitable_interval(callback, INTERVAL_MS)
