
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

