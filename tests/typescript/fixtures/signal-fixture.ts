import { setAwaitableInterval } from "../../../set-awaitable-interval.ts";

const intervalMs = Number(process.env.TEST_INTERVAL_MS ?? "60000");

setAwaitableInterval(async () => {
  await new Promise((resolve) => setTimeout(resolve, 10));
}, intervalMs);
