
/**
 * Ejecuta un callback asíncrono de forma secuencial con un delay entre ejecuciones.
 * Previene ejecuciones simultáneas.
 *
 * @param callback Función asíncrona a ejecutar
 * @param interval Delay en ms DESPUÉS de que el callback resuelve
 * @param args     Argumentos que se pasan al callback
 */
export const setAwaitableInterval = (
  callback: (...args: any[]) => Promise<any>,
  interval: number,
  ...args: any[]
) => {
  let timeout: NodeJS.Timeout | null = null;
  let stop = false;
  let lastResult: any;
  let lastError: any;

  const pid = process.pid;

  console.log(`Proceso iniciado en ${new Date().toISOString()} — PID: ${pid}`);

  const run = async (): Promise<void> => {
    try {
      console.log(`INICIO DE CICLO ${new Date().toISOString()} — PID: ${pid}`);
      lastResult = await callback(...args);
      console.log(`FIN DE CICLO ${new Date().toISOString()} — PID: ${pid}`);
    } catch (error) {
      lastError = error;
      console.error("Error en ciclo:", error);
      console.log(`ERROR EN CICLO ${new Date().toISOString()} — PID: ${pid}`);
    }

    if (stop) return;
    timeout = setTimeout(run, interval);
  };

  const shutdown = () => {
    console.log(`Proceso terminado en ${new Date().toISOString()} — PID: ${pid}`);
  };

  process.on("SIGINT",  () => { shutdown(); process.exit(0); });
  process.on("SIGTERM", () => { shutdown(); process.exit(0); });
  process.on("exit",    () =>   shutdown());

  // inicio
  timeout = setTimeout(run, interval);

  return {
    stop: () => {
      clearTimeout(timeout);
      stop = true;
      timeout = null;
    },
    getLastResult: () => lastResult,
    getLastTimeout: () => timeout,
    getLastError: () => lastError,
  };
};

