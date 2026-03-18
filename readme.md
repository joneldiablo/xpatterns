# xpatterns

`xpatterns` es una colección de funciones reutilizables para procesos y workers.

Los **patrones de ejecución** son soluciones reutilizables para controlar *cómo* y *cuándo* se ejecuta el código — no qué hace, sino cómo se comporta en el tiempo.

No son algoritmos de ordenamiento ni estructuras de datos. Son patrones que resuelven problemas reales de producción: procesos que se enciman, workers que no responden a señales, intervalos que explotan bajo carga. El tipo de problemas que aparecen cuando el código ya funciona pero el sistema no.

Cada patrón está implementado en **PHP**, **TypeScript** y **Python** con la misma interfaz, los mismos logs y el mismo comportamiento — para que puedas llevarlo al lenguaje que uses sin reaprender nada.

---

## Índice

| # | Patrón | Descripción |
|---|---|---|
| 01 | [setAwaitableInterval](./setAwaitableInterval.md) | Ejecuta un callback de forma periódica y secuencial — el siguiente ciclo no arranca hasta que el anterior termina |

