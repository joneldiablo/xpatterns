import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { spawn } from "node:child_process";

const tsNodeArgs = ["--experimental-strip-types"];
const fixtureTimeoutMs = Number(process.env.TEST_HARNESS_TIMEOUT_MS ?? "360000");

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

const waitForClose = (child: ReturnType<typeof spawn>) =>
  new Promise<number | null>((resolve) => child.on("close", resolve));

const streamChildOutput = (
  child: ReturnType<typeof spawn>,
  onStdout: (text: string) => void,
  onStderr: (text: string) => void,
) => {
  child.stdout.on("data", (chunk) => {
    const text = chunk.toString();
    onStdout(text);
    process.stdout.write(text);
  });

  child.stderr.on("data", (chunk) => {
    const text = chunk.toString();
    onStderr(text);
    process.stderr.write(text);
  });
};

const runTimingTest = async (): Promise<void> => {
  const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), "awaitable-ts-timing-"));
  const outputFile = path.join(tmpDir, "work.log");
  const stateFile = path.join(tmpDir, "state.json");
  const workSeconds = Number(process.env.TEST_WORK_SECONDS ?? "180");
  const intervalMs = Number(process.env.TEST_INTERVAL_MS ?? "60000");
  const toleranceMs = Number(process.env.TEST_TOLERANCE_MS ?? "7000");

  const child = spawn(
    process.execPath,
    [...tsNodeArgs, path.join(process.cwd(), "tests/typescript/fixtures/timing-fixture.ts")],
    {
      cwd: process.cwd(),
      env: {
        ...process.env,
        TEST_OUTPUT_FILE: outputFile,
        TEST_STATE_FILE: stateFile,
        TEST_WORK_SECONDS: String(workSeconds),
        TEST_INTERVAL_MS: String(intervalMs),
      },
      stdio: ["ignore", "pipe", "pipe"],
    },
  );

  let stdout = "";
  let stderr = "";
  streamChildOutput(
    child,
    (text) => {
      stdout += text;
    },
    (text) => {
      stderr += text;
    },
  );

  let timeoutId: NodeJS.Timeout | undefined;
  const exitCode = await Promise.race<number | null>([
    waitForClose(child),
    new Promise<null>((_, reject) => {
      timeoutId = setTimeout(() => {
        child.kill("SIGKILL");
        reject(new Error("La prueba de temporización excedió el tiempo límite"));
      }, fixtureTimeoutMs);
    }),
  ]).finally(() => {
    if (timeoutId) clearTimeout(timeoutId);
  });

  assert.equal(exitCode, 0, `El proceso terminó con código ${exitCode}\nSTDERR:\n${stderr}`);
  assert.ok(fs.existsSync(outputFile), "El callback no escribió el archivo de salida");
  assert.ok(fs.statSync(outputFile).size > 0, "El archivo de salida quedó vacío");

  const state = JSON.parse(fs.readFileSync(stateFile, "utf8")) as {
    runCount: number;
    cycleStarts: number[];
  };
  const cycleStarts = state.cycleStarts;
  assert.ok(cycleStarts.length >= 2, `Esperaba dos ciclos. Output:\n${stdout}`);

  const elapsedMs = cycleStarts[1] - cycleStarts[0];
  const expectedMs = workSeconds * 1000 + intervalMs;

  assert.ok(
    Math.abs(elapsedMs - expectedMs) <= toleranceMs,
    `Tiempo entre ciclos fuera de rango. esperado=${expectedMs} real=${elapsedMs}\n${stdout}`,
  );
};

const runSignalTest = async (): Promise<void> => {
  const intervalMs = Number(process.env.TEST_INTERVAL_MS ?? "60000");
  const signalToleranceMs = Number(process.env.TEST_SIGNAL_TOLERANCE_MS ?? "1500");

  const child = spawn(
    process.execPath,
    [...tsNodeArgs, path.join(process.cwd(), "tests/typescript/fixtures/signal-fixture.ts")],
    {
      cwd: process.cwd(),
      env: {
        ...process.env,
        TEST_INTERVAL_MS: String(intervalMs),
      },
      stdio: ["ignore", "pipe", "pipe"],
    },
  );

  let stdout = "";
  let stderr = "";
  streamChildOutput(
    child,
    (text) => {
      stdout += text;
    },
    (text) => {
      stderr += text;
    },
  );

  await wait(2000);

  const signalSentAt = Date.now();
  child.kill("SIGTERM");
  const exitCode = await waitForClose(child);
  const shutdownLatencyMs = Date.now() - signalSentAt;

  assert.equal(exitCode, 0, `El proceso no terminó limpio\nSTDERR:\n${stderr}`);
  assert.ok(
    shutdownLatencyMs <= signalToleranceMs,
    `SIGTERM tardó demasiado (${shutdownLatencyMs}ms)\n${stdout}`,
  );
};

const main = async () => {
  await runTimingTest();
  process.stdout.write("ok timing\n");
  await runSignalTest();
  process.stdout.write("ok signal\n");
};

main().catch((error: unknown) => {
  const message = error instanceof Error ? error.stack ?? error.message : String(error);
  process.stderr.write(`${message}\n`);
  process.exit(1);
});
