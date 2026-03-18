# `setAwaitableInterval` — Patrón de Ejecución Secuencial

## ¿Qué problema resuelve?

Cuando necesitas procesar datos de forma continua — sincronizar registros, checar estados, limpiar una cola — la solución natural es una función que se ejecuta periódicamente.

El problema es que si usas un `cron` o un simple loop sin control, puedes terminar con **dos instancias del mismo proceso corriendo al mismo tiempo**, peleando por los mismos datos. Eso se llama condición de carrera, y los bugs que genera son intermitentes, difíciles de reproducir e imposibles de debuggear en producción.

`setAwaitableInterval` resuelve esto con una regla simple: **no arranca el siguiente ciclo hasta que el anterior haya terminado**.

---

## PHP v8+

### Archivos

```
project/
├── setAwaitableInterval.php   ← el patrón reutilizable
└── ejemplo.php                ← tu script de negocio
```

---

### `setAwaitableInterval.php`

```php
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
```

#### Puntos clave

| Elemento | Por qué está ahí |
|---|---|
| `getmypid()` | Registra el PID al inicio — útil para cruzar inicio y fin en el log cuando hay varios procesos |
| `INICIO / FIN / ERROR DE CICLO` | Trazabilidad completa de cada ciclo — sabes exactamente cuándo arrancó, cuándo terminó y si falló |
| `while (true)` | Loop infinito — corre hasta que el proceso se detenga |
| `try / catch (Throwable)` | Atrapa cualquier error sin matar el proceso |
| `while ($elapsed < $interval)` + `usleep(1s)` | Delay en chunks de 1 segundo — el proceso responde a señales con máximo 1s de latencia |
| `register_shutdown_function` | Garantiza el log de cierre sin importar cómo muera el proceso |

---

### `ejemplo.php`

```php
require_once __DIR__ . '/setAwaitableInterval.php';

setAwaitableInterval(function () {

    // Aquí va tu lógica: consulta a DB, llamada a API, procesamiento de cola, etc.
    // El siguiente ciclo no arranca hasta que esto termine.

}, 300000); // 300,000 ms = 5 minutos
```

---

### Cómo ejecutarlo

#### Foreground — ves el output en tiempo real

```bash
php ejemplo.php
```

Ideal para desarrollo o cuando quieres monitorear lo que pasa.

#### Background — sigue corriendo aunque cierres la terminal

```bash
nohup php ejemplo.php >> /var/log/ejemplo.log 2>&1 &
```

| Parte | Qué hace |
|---|---|
| `nohup` | Evita que el proceso muera al cerrar la terminal |
| `&` | Manda el proceso al background |
| `>> /var/log/ejemplo.log` | Redirige stdout al log (acumula, no sobreescribe) |
| `2>&1` | Redirige stderr al mismo log |

#### Comandos útiles

```bash
# Ver que está corriendo
ps aux | grep ejemplo.php

# Detenerlo por PID
kill <PID>

# Ver el log en tiempo real
tail -f /var/log/ejemplo.log
```

---

### ⚠️ Nota sobre `usleep`

`usleep` bloquea el hilo completo durante el delay. Si mandas `SIGTERM` o presionas Ctrl+C mientras el proceso está esperando, la señal se encola pero no se procesa hasta que el sleep termina. Con intervalos cortos (segundos) no es problema. Con intervalos largos (minutos u horas) el proceso puede tardar todo ese tiempo en morir.

Si necesitas que el proceso responda rápido a señales con intervalos largos, reemplaza el `usleep` con un loop de sleeps cortos:

```php
// En lugar de usleep($interval * 1000)
$chunks   = 100;                               // revisamos cada 100ms
$total    = $interval * 1000;                  // convertimos ms a µs
$chunkUs  = (int) ($total / $chunks);

for ($i = 0; $i < $chunks; $i++) {
    if ($stop) break;
    usleep($chunkUs);
}
```

---

### ¿Por qué no usar `cron`?

`cron` dispara una nueva instancia del script cada N minutos **sin saber si la anterior terminó**. Si tu proceso tarda más que el intervalo, tienes dos instancias corriendo al mismo tiempo.

`setAwaitableInterval` como worker dedicado elimina ese problema de raíz: hay un solo proceso, y el delay entre ciclos empieza a contar **después** de que el callback termina.

---

## TypeScript v4+ / Node.js v18+

### Archivos

```
project/
├── setAwaitableInterval.ts   ← el patrón reutilizable
└── ejemplo.ts                ← tu script de negocio
```

---

### `setAwaitableInterval.ts`

```typescript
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
```

#### Puntos clave

| Elemento | Por qué está ahí |
|---|---|
| `process.pid` | PID del proceso Node — equivalente a `getmypid()` en PHP |
| `INICIO / FIN / ERROR DE CICLO` | Trazabilidad idéntica a la versión PHP |
| `async / await` | Node es non-blocking — el loop espera a que el callback resuelva antes de programar el siguiente |
| `setTimeout` recursivo | En lugar de `setInterval` — garantiza que no se encimen las ejecuciones |
| `stop` flag | Cancela el siguiente ciclo limpiamente sin ejecuciones zombie |
| `process.on(SIGINT / SIGTERM / exit)` | Equivalente a `register_shutdown_function` — log de cierre sin importar cómo muera el proceso |
| `getLastResult / getLastError` | Expone el estado del último ciclo — útil para inspección sin logs |

---

### `ejemplo.ts`

```typescript
import { setAwaitableInterval } from './setAwaitableInterval';

const poller = setAwaitableInterval(async () => {

  // Aquí va tu lógica: consulta a DB, llamada a API, procesamiento de cola, etc.
  // El siguiente ciclo no arranca hasta que esto termine.

}, 300000); // 300,000 ms = 5 minutos
```

---

### Cómo ejecutarlo

#### Foreground — ves el output en tiempo real

```bash
npx ts-node ejemplo.ts
```

#### Background — sigue corriendo aunque cierres la terminal

```bash
nohup npx ts-node ejemplo.ts >> /var/log/ejemplo.log 2>&1 &
```

#### Comandos útiles

```bash
# Ver que está corriendo
ps aux | grep ejemplo.ts

# Detenerlo por PID
kill <PID>

# Ver el log en tiempo real
tail -f /var/log/ejemplo.log
```

---

## Python v3.9+

### Archivos

```
project/
├── set_awaitable_interval.py   ← el patrón reutilizable
└── ejemplo.py                  ← tu script de negocio
```

---

### `set_awaitable_interval.py`

```python
import os
import time
import signal
from datetime import datetime
from typing import Callable, Any


def set_awaitable_interval(callback: Callable, interval: int, *args: Any) -> None:
    """
    Ejecuta un callback de forma secuencial con un delay entre ejecuciones.
    Previene ejecuciones simultáneas.

    :param callback: Función a ejecutar
    :param interval: Delay en milisegundos DESPUÉS de que el callback termina
    :param args:     Argumentos que se pasan al callback
    """
    pid = os.getpid()

    print(f"Proceso iniciado en {datetime.now().strftime('%Y-%m-%d %H:%M:%S')} — PID: {pid}")

    # Equivalente a register_shutdown_function — se dispara con Ctrl+C o SIGTERM
    def shutdown(signum=None, frame=None):
        now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
        print(f"Proceso terminado en {now} — PID: {pid}")
        exit(0)

    # SIGINT (Ctrl+C) existe en todos los OS.
    # SIGTERM solo existe en Unix/Linux/Mac — en Windows no está disponible
    # y el proceso se termina por fuerza sin ejecutar ningún handler.
    signal.signal(signal.SIGINT, shutdown)
    if os.name != "nt":  # "nt" = Windows
        signal.signal(signal.SIGTERM, shutdown)

    interval_seconds = interval / 1000  # convertimos ms a segundos

    while True:
        try:
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"INICIO DE CICLO {now} — PID: {pid}")
            callback(*args)
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"FIN DE CICLO {now} — PID: {pid}")
        except Exception as e:
            print(f"Error en ciclo: {e}")
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"ERROR EN CICLO {now} — PID: {pid}")

        # En lugar de un time.sleep largo que bloquea el hilo completo,
        # dormimos en chunks de 1 segundo. El intérprete de Python solo despacha
        # señales entre instrucciones, no durante un sleep activo — con chunks
        # el proceso responde a SIGTERM o Ctrl+C con máximo 1s de latencia.
        elapsed = 0.0
        while elapsed < interval_seconds:
            time.sleep(1)       # 1 segundo por chunk
            elapsed += 1.0      # sumamos 1 segundo al contador
```

#### Puntos clave

| Elemento | Por qué está ahí |
|---|---|
| `os.getpid()` | PID del proceso — equivalente a `getmypid()` en PHP y `process.pid` en Node |
| `INICIO / FIN / ERROR DE CICLO` | Trazabilidad idéntica a las otras versiones |
| `while True` | Loop infinito — equivalente al `while (true)` de PHP |
| `try / except Exception` | Atrapa cualquier error sin matar el loop |
| `while elapsed < interval` + `time.sleep(1)` | Delay en chunks de 1 segundo — el intérprete despacha señales entre instrucciones, máximo 1s de latencia |
| `signal.signal(SIGINT / SIGTERM)` | `SIGINT` se registra siempre. `SIGTERM` solo en Unix — en Windows no existe y se omite con `os.name != "nt"` |

---

### `ejemplo.py`

```python
from set_awaitable_interval import set_awaitable_interval

def mi_proceso():
    # Aquí va tu lógica: consulta a DB, llamada a API, procesamiento de cola, etc.
    # El siguiente ciclo no arranca hasta que esto termine.
    pass

set_awaitable_interval(mi_proceso, 300000)  # 300,000 ms = 5 minutos
```

---

### Cómo ejecutarlo

#### Foreground — ves el output en tiempo real

```bash
python3 ejemplo.py
```

#### Background — sigue corriendo aunque cierres la terminal

```bash
nohup python3 ejemplo.py >> /var/log/ejemplo.log 2>&1 &
```

#### Comandos útiles

```bash
# Ver que está corriendo
ps aux | grep ejemplo.py

# Detenerlo por PID
kill <PID>

# Ver el log en tiempo real
tail -f /var/log/ejemplo.log
```

---

### ⚠️ Limitación en Windows

`signal.SIGINT` y `signal.SIGTERM` solo funcionan en **Unix/Linux/Mac**. En Windows el comportamiento de señales es limitado — si necesitas soporte Windows, el shutdown handler requiere un enfoque diferente con `atexit`.

---

### ⚠️ Nota sobre `time.sleep`

`time.sleep` bloquea el hilo completo durante el delay. En Python esto es más notorio que en PHP porque el intérprete solo despacha señales entre instrucciones — no durante un sleep activo. Si mandas `SIGTERM` con un intervalo largo, el proceso no responde hasta que el sleep termina.

Si necesitas que el proceso responda rápido a señales con intervalos largos, reemplaza el `time.sleep` con un loop de sleeps cortos:

```python
# En lugar de time.sleep(interval_seconds)
chunks     = 100                                    # revisamos cada 1% del intervalo
chunk_time = interval_seconds / chunks

for _ in range(chunks):
    if should_stop:
        break
    time.sleep(chunk_time)
```

La alternativa elegante es usar `threading.Event.wait()` que sí es interrumpible de forma nativa, pero eso incrementa la complejidad — es material para otro patrón.

---

## La diferencia entre los tres

| | PHP v8+ | TypeScript v4+ / Node v18+ | Python v3.9+ |
|---|---|---|---|
| Modelo de ejecución | Síncrono y bloqueante | Asíncrono y non-blocking | Síncrono y bloqueante |
| Mientras espera una DB | El proceso se congela | Sigue atendiendo otras cosas | El proceso se congela |
| Loop | `while (true)` + `usleep` | `setTimeout` recursivo + `await` | `while True` + `time.sleep` |
| Log de cierre | `register_shutdown_function` | `process.on(SIGINT / SIGTERM / exit)` | `signal.signal(SIGINT / SIGTERM)` |
| PID | `getmypid()` | `process.pid` | `os.getpid()` |
| Retorna control | No — bloquea el hilo | Sí — regresa objeto con `stop()` | No — bloquea el hilo |
| Windows | ✅ | ✅ | ⚠️ señales limitadas |

El patrón es el mismo. La implementación se adapta al lenguaje.

---

## Versión mínima

Acá te muestro la versión mínima del código. Sin logs, sin comentarios — solo el patrón puro para copiar y usar.

### PHP v8+

```php
function setAwaitableInterval(callable $callback, int $interval, ...$args): void
{
    while (true) {
        try {
            $callback(...$args);
        } catch (Throwable $e) {
            echo "Error: " . $e->getMessage() . PHP_EOL;
        }
        usleep($interval * 1000);
    }
}
```

### TypeScript v4+ / Node.js v18+

```typescript
export const setAwaitableInterval = (
  callback: (...args: any[]) => Promise<any>,
  interval: number,
  ...args: any[]
) => {
  let timeout: NodeJS.Timeout | null = null;
  let stop = false;

  const run = async (): Promise<void> => {
    try {
      await callback(...args);
    } catch (error) {
      console.error("Error:", error);
    }
    if (stop) return;
    timeout = setTimeout(run, interval);
  };

  timeout = setTimeout(run, interval);

  return {
    stop: () => { stop = true; clearTimeout(timeout); timeout = null; },
  };
};
```

### Python v3.9+

```python
import time
from typing import Callable, Any

def set_awaitable_interval(callback: Callable, interval: int, *args: Any) -> None:
    while True:
        try:
            callback(*args)
        except Exception as e:
            print(f"Error: {e}")
        time.sleep(interval / 1000)
```