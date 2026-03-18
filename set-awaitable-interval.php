<?php

/**
 * Ejecuta un callback de forma secuencial con un delay entre ejecuciones.
 * Previene ejecuciones simultáneas.
 *
 * @param callable $callback  Función a ejecutar
 * @param int      $interval  Delay en milisegundos DESPUÉS de que el callback termina
 * @param mixed    ...$args   Argumentos que se pasan al callback
 */
function setAwaitableInterval(callable $callback, int $interval, ...$args): void
{
    $pid = getmypid();

    echo "Proceso iniciado en " . date('Y-m-d H:i:s') . " — PID: {$pid}" . PHP_EOL;

    // Se dispara siempre al terminar el proceso:
    // Ctrl+C, excepción fatal, exit() — lo que sea.
    register_shutdown_function(function () use ($pid) {
        $now = date('Y-m-d H:i:s');
        echo "Proceso terminado en {$now} — PID: {$pid}" . PHP_EOL;
    });

    while (true) {
        try {
            $now = date('Y-m-d H:i:s');
            echo "INICIO DE CICLO {$now} — PID: {$pid}" . PHP_EOL;
            $callback(...$args);
            $now = date('Y-m-d H:i:s');
            echo "FIN DE CICLO {$now} — PID: {$pid}" . PHP_EOL;
        } catch (Throwable $e) {
            // Loguea el error pero NO detiene el loop
            echo "Error en ciclo: " . $e->getMessage() . PHP_EOL;
            $now = date('Y-m-d H:i:s');
            echo "ERROR EN CICLO {$now} — PID: {$pid}" . PHP_EOL;
        }

        // En lugar de un usleep largo que bloquea el proceso completo,
        // dormimos en chunks de 1 segundo. Esto permite que el proceso
        // responda a señales (SIGTERM, Ctrl+C) con un máximo de 1s de latencia,
        // sin importar qué tan largo sea el intervalo total.
        $elapsed = 0;
        while ($elapsed < $interval) {
            usleep(1000 * 1000); // 1 segundo en microsegundos
            $elapsed += 1000;    // sumamos 1000ms al contador
        }
    }
}

