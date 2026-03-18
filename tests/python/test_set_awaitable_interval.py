import os
import re
import signal
import subprocess
import threading
import sys
import tempfile
import time
import unittest


REPO_ROOT = os.getcwd()
FIXTURE_TIMEOUT_SECONDS = int(os.environ.get("TEST_HARNESS_TIMEOUT_SECONDS", "360"))


def extract_cycle_starts(output: str) -> list[int]:
    starts = []
    for line in output.splitlines():
        if "INICIO DE CICLO" not in line:
            continue
        match = re.search(r"INICIO DE CICLO\s+(.+?)\s+— PID:", line)
        if not match:
            raise AssertionError(f"No pude extraer timestamp de: {line}")
        parsed = time.strptime(match.group(1), "%Y-%m-%d %H:%M:%S")
        starts.append(int(time.mktime(parsed) * 1000))
    return starts


def run_process_streaming(process: subprocess.Popen[str], timeout: int) -> tuple[str, str]:
    stdout_chunks: list[str] = []
    stderr_chunks: list[str] = []

    def pump(stream, chunks: list[str], target) -> None:
        assert stream is not None
        for chunk in iter(stream.readline, ""):
            chunks.append(chunk)
            target.write(chunk)
            target.flush()
        stream.close()

    stdout_thread = threading.Thread(
        target=pump, args=(process.stdout, stdout_chunks, sys.stdout), daemon=True
    )
    stderr_thread = threading.Thread(
        target=pump, args=(process.stderr, stderr_chunks, sys.stderr), daemon=True
    )

    stdout_thread.start()
    stderr_thread.start()

    process.wait(timeout=timeout)
    stdout_thread.join(timeout=1)
    stderr_thread.join(timeout=1)

    return "".join(stdout_chunks), "".join(stderr_chunks)


class SetAwaitableIntervalTests(unittest.TestCase):
    def test_waits_for_work_before_next_interval(self) -> None:
        with tempfile.TemporaryDirectory(prefix="awaitable-py-timing-") as tmp_dir:
            output_file = os.path.join(tmp_dir, "work.log")
            state_file = os.path.join(tmp_dir, "state.json")
            work_seconds = int(os.environ.get("TEST_WORK_SECONDS", "180"))
            interval_ms = int(os.environ.get("TEST_INTERVAL_MS", "60000"))
            tolerance_ms = int(os.environ.get("TEST_TOLERANCE_MS", "7000"))

            process = subprocess.Popen(
                [sys.executable, os.path.join(REPO_ROOT, "tests/python/timing_fixture.py")],
                cwd=REPO_ROOT,
                env={
                    **os.environ,
                    "TEST_OUTPUT_FILE": output_file,
                    "TEST_STATE_FILE": state_file,
                    "TEST_WORK_SECONDS": str(work_seconds),
                    "TEST_INTERVAL_MS": str(interval_ms),
                },
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                text=True,
            )

            stdout, stderr = run_process_streaming(process, timeout=FIXTURE_TIMEOUT_SECONDS)

            self.assertEqual(process.returncode, 0, msg=stderr)
            self.assertTrue(os.path.exists(output_file), "El callback no escribió el archivo")
            self.assertGreater(os.path.getsize(output_file), 0, "El archivo quedó vacío")

            cycle_starts = extract_cycle_starts(stdout)
            self.assertGreaterEqual(len(cycle_starts), 2, stdout)

            elapsed_ms = cycle_starts[1] - cycle_starts[0]
            expected_ms = work_seconds * 1000 + interval_ms
            self.assertLessEqual(abs(elapsed_ms - expected_ms), tolerance_ms, stdout)

    def test_stops_quickly_after_sigterm(self) -> None:
        interval_ms = int(os.environ.get("TEST_INTERVAL_MS", "60000"))
        signal_tolerance_ms = int(os.environ.get("TEST_SIGNAL_TOLERANCE_MS", "1500"))

        process = subprocess.Popen(
            [sys.executable, os.path.join(REPO_ROOT, "tests/python/signal_fixture.py")],
            cwd=REPO_ROOT,
            env={**os.environ, "TEST_INTERVAL_MS": str(interval_ms)},
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            text=True,
        )

        time.sleep(2)

        signal_sent_at = time.time()
        process.send_signal(signal.SIGTERM)
        stdout, stderr = run_process_streaming(process, timeout=10)
        shutdown_latency_ms = int((time.time() - signal_sent_at) * 1000)

        self.assertEqual(process.returncode, 0, msg=stderr)
        self.assertIn("Proceso terminado en", stdout)
        self.assertLessEqual(shutdown_latency_ms, signal_tolerance_ms, stdout)


if __name__ == "__main__":
    unittest.main()
