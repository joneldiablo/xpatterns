import os
import signal
import time
from datetime import datetime
from typing import Any, Callable


def set_awaitable_interval(callback: Callable, interval: int, *args: Any) -> None:
    """
    Ejecuta un callback de forma secuencial con un delay entre ejecuciones.
    Previene ejecuciones simultaneas.

    :param callback: Funcion a ejecutar
    :param interval: Delay en milisegundos DESPUES de que el callback termina
    :param args:     Argumentos que se pasan al callback
    """
    pid = os.getpid()

    print(f"Proceso iniciado en {datetime.now().strftime('%Y-%m-%d %H:%M:%S')} — PID: {pid}")

    def shutdown(signum=None, frame=None):
        now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
        print(f"Proceso terminado en {now} — PID: {pid}")
        raise SystemExit(0)

    signal.signal(signal.SIGINT, shutdown)
    if os.name != "nt":
        signal.signal(signal.SIGTERM, shutdown)

    interval_seconds = interval / 1000

    while True:
        try:
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"INICIO DE CICLO {now} — PID: {pid}")
            callback(*args)
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"FIN DE CICLO {now} — PID: {pid}")
        except Exception as error:
            print(f"Error en ciclo: {error}")
            now = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            print(f"ERROR EN CICLO {now} — PID: {pid}")

        elapsed = 0.0
        while elapsed < interval_seconds:
            time.sleep(1)
            elapsed += 1.0
