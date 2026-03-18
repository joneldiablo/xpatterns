<?php

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nEsperado: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function extractCycleStarts(string $output): array
{
    $starts = [];
    foreach (preg_split('/\R/', $output) as $line) {
        if (!str_contains($line, 'INICIO DE CICLO')) {
            continue;
        }

        if (!preg_match('/INICIO DE CICLO\s+(.+?)\s+— PID:/u', $line, $matches)) {
            throw new RuntimeException("No pude extraer timestamp de: {$line}");
        }

        $timestamp = strtotime($matches[1]);
        if ($timestamp === false) {
            throw new RuntimeException("Timestamp inválido: {$matches[1]}");
        }

        $starts[] = $timestamp * 1000;
    }

    return $starts;
}

function streamProcessOutput(array $pipes, string &$stdout, string &$stderr): void
{
    $stdoutChunk = stream_get_contents($pipes[1]);
    if ($stdoutChunk !== false && $stdoutChunk !== '') {
        $stdout .= $stdoutChunk;
        fwrite(STDOUT, $stdoutChunk);
    }

    $stderrChunk = stream_get_contents($pipes[2]);
    if ($stderrChunk !== false && $stderrChunk !== '') {
        $stderr .= $stderrChunk;
        fwrite(STDERR, $stderrChunk);
    }
}

function runTimingTest(): void
{
    $repoRoot = getcwd();
    $tmpDir = sys_get_temp_dir() . '/awaitable-php-timing-' . uniqid('', true);
    mkdir($tmpDir, 0777, true);

    $outputFile = $tmpDir . '/work.log';
    $stateFile = $tmpDir . '/state.json';
    $workSeconds = (int) (getenv('TEST_WORK_SECONDS') ?: '180');
    $intervalMs = (int) (getenv('TEST_INTERVAL_MS') ?: '60000');
    $toleranceMs = (int) (getenv('TEST_TOLERANCE_MS') ?: '7000');
    $timeoutSeconds = (int) (getenv('TEST_HARNESS_TIMEOUT_SECONDS') ?: '360');

    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open(
        'php ' . escapeshellarg($repoRoot . '/tests/php/timing_fixture.php'),
        $descriptorSpec,
        $pipes,
        $repoRoot,
        [
            'TEST_OUTPUT_FILE' => $outputFile,
            'TEST_STATE_FILE' => $stateFile,
            'TEST_WORK_SECONDS' => (string) $workSeconds,
            'TEST_INTERVAL_MS' => (string) $intervalMs,
        ]
    );

    assertTrue(is_resource($process), 'No se pudo iniciar el fixture PHP');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $startTime = time();
    $status = proc_get_status($process);
    $stdout = '';
    $stderr = '';
    while ($status['running']) {
        if ((time() - $startTime) > $timeoutSeconds) {
            proc_terminate($process, 9);
            throw new RuntimeException('La prueba de temporización excedió el tiempo límite');
        }
        streamProcessOutput($pipes, $stdout, $stderr);
        usleep(200 * 1000);
        $status = proc_get_status($process);
    }

    streamProcessOutput($pipes, $stdout, $stderr);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $exitCode = proc_close($process);

    assertSame(0, $exitCode, "El proceso terminó con error\n{$stderr}");
    assertTrue(file_exists($outputFile), 'El callback no escribió el archivo');
    assertTrue(filesize($outputFile) > 0, 'El archivo quedó vacío');

    $cycleStarts = extractCycleStarts($stdout);
    assertTrue(count($cycleStarts) >= 2, "Esperaba al menos dos ciclos\n{$stdout}");

    $elapsedMs = $cycleStarts[1] - $cycleStarts[0];
    $expectedMs = ($workSeconds * 1000) + $intervalMs;
    assertTrue(abs($elapsedMs - $expectedMs) <= $toleranceMs, "Tiempo entre ciclos fuera de rango. esperado={$expectedMs} real={$elapsedMs}\n{$stdout}");
}

function runSignalTest(): void
{
    $repoRoot = getcwd();
    $intervalMs = (int) (getenv('TEST_INTERVAL_MS') ?: '60000');
    $signalToleranceMs = (int) (getenv('TEST_SIGNAL_TOLERANCE_MS') ?: '1500');

    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open(
        'php ' . escapeshellarg($repoRoot . '/tests/php/signal_fixture.php'),
        $descriptorSpec,
        $pipes,
        $repoRoot,
        ['TEST_INTERVAL_MS' => (string) $intervalMs]
    );

    assertTrue(is_resource($process), 'No se pudo iniciar el fixture de señal PHP');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    sleep(2);

    $signalSentAt = microtime(true);
    proc_terminate($process, 15);

    $status = proc_get_status($process);
    $stdout = '';
    $stderr = '';
    while ($status['running']) {
        streamProcessOutput($pipes, $stdout, $stderr);
        usleep(100 * 1000);
        $status = proc_get_status($process);
    }

    streamProcessOutput($pipes, $stdout, $stderr);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $shutdownLatencyMs = (int) ((microtime(true) - $signalSentAt) * 1000);

    assertSame(0, $exitCode, "El proceso no terminó limpio\n{$stderr}");
    assertTrue(str_contains($stdout, 'Proceso terminado en'), "No se encontró log de apagado\n{$stdout}");
    assertTrue($shutdownLatencyMs <= $signalToleranceMs, "SIGTERM tardó demasiado ({$shutdownLatencyMs}ms)\n{$stdout}");
}

try {
    runTimingTest();
    fwrite(STDOUT, "ok timing\n");
    runSignalTest();
    fwrite(STDOUT, "ok signal\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
