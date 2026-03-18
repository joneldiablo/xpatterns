# Tests

Las suites validan dos comportamientos por lenguaje:

- El trabajo dura `TEST_WORK_SECONDS` segundos escribiendo líneas en un archivo y el siguiente ciclo arranca después de sumar ese tiempo más `TEST_INTERVAL_MS`.
- El proceso responde a `SIGTERM` y se mide cuánto tarda en apagarse.

Valores por defecto:

- `TEST_WORK_SECONDS=180`
- `TEST_INTERVAL_MS=60000`
- `TEST_TOLERANCE_MS=7000`
- `TEST_SIGNAL_TOLERANCE_MS=1500`

Comandos:

```bash
docker compose run --rm test-node
docker compose run --rm test-python
docker compose run --rm test-php
```

Cada ejecucion tambien deja un reporte en el repo:

- `tests/typescript/docker-report.txt`
- `tests/python/docker-report.txt`
- `tests/php/docker-report.txt`

Smoke test corto:

```bash
TEST_WORK_SECONDS=3 TEST_INTERVAL_MS=1000 docker compose run --rm test-node
TEST_WORK_SECONDS=3 TEST_INTERVAL_MS=1000 docker compose run --rm test-python
TEST_WORK_SECONDS=3 TEST_INTERVAL_MS=1000 docker compose run --rm test-php
```

Base de empaquetado:

- Node/TypeScript: `package.json` + `index.ts`
- PHP: `composer.json` con autoload por `files`
- Python: `pyproject.toml` + paquete `xpatterns`
