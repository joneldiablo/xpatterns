import fs from "node:fs";
import path from "node:path";
import { setAwaitableInterval } from "../../../set-awaitable-interval.ts";

const outputFile = process.env.TEST_OUTPUT_FILE;
const stateFile = process.env.TEST_STATE_FILE;
const workSeconds = Number(process.env.TEST_WORK_SECONDS ?? "180");
const intervalMs = Number(process.env.TEST_INTERVAL_MS ?? "60000");

if (!outputFile || !stateFile) {
  throw new Error("TEST_OUTPUT_FILE and TEST_STATE_FILE are required");
}

fs.mkdirSync(path.dirname(outputFile), { recursive: true });
fs.mkdirSync(path.dirname(stateFile), { recursive: true });

type State = { runCount: number; cycleStarts: number[] };

const readState = (): State => {
  if (!fs.existsSync(stateFile)) return { runCount: 0, cycleStarts: [] };
  return JSON.parse(fs.readFileSync(stateFile, "utf8"));
};

const writeState = (state: State) => {
  fs.writeFileSync(stateFile, JSON.stringify(state), "utf8");
};

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

setAwaitableInterval(async () => {
  const state = readState();
  const runCount = state.runCount + 1;
  writeState({ runCount, cycleStarts: [...state.cycleStarts, Date.now()] });

  if (runCount >= 2) {
    process.exit(0);
  }

  const deadline = Date.now() + workSeconds * 1000;
  let line = 0;

  while (Date.now() < deadline) {
    fs.appendFileSync(outputFile, `line ${line} ${new Date().toISOString()}\n`, "utf8");
    line += 1;
    await sleep(1000);
  }
}, intervalMs);
