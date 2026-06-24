<?php

/**
 * TrendPredictor — Predicción de valores por tendencia mediante
 * regresión polinomial (Ecuación Normal).
 *
 * Sin dependencias externas.
 */

// ─── Álgebra lineal interna ──────────────────────────────────────────

/** Multiplica dos matrices: A (m×n) * B (n×p) */
function trend_matMul(array $A, array $B): array
{
    $m = count($A);
    $n = count($A[0]);
    $p = count($B[0]);
    $C = array_fill(0, $m, array_fill(0, $p, 0.0));
    for ($i = 0; $i < $m; $i++) {
        for ($j = 0; $j < $p; $j++) {
            for ($k = 0; $k < $n; $k++) {
                $C[$i][$j] += $A[$i][$k] * $B[$k][$j];
            }
        }
    }
    return $C;
}

/** Transpone una matriz (m×n → n×m) */
function trend_matTranspose(array $A): array
{
    $m = count($A);
    $n = count($A[0]);
    $T = [];
    for ($j = 0; $j < $n; $j++) {
        $row = [];
        for ($i = 0; $i < $m; $i++) {
            $row[] = $A[$i][$j];
        }
        $T[] = $row;
    }
    return $T;
}

/** Inversa de una matriz n×n mediante Gauss-Jordan con pivoteo parcial */
function trend_matInv(array $A): array
{
    $n = count($A);
    // Matriz aumentada [A | I]
    $aug = [];
    for ($i = 0; $i < $n; $i++) {
        $aug[$i] = $A[$i];
        for ($j = 0; $j < $n; $j++) {
            $aug[$i][] = $i === $j ? 1.0 : 0.0;
        }
    }

    for ($col = 0; $col < $n; $col++) {
        // Pivoteo parcial
        $maxRow = $col;
        for ($row = $col + 1; $row < $n; $row++) {
            if (abs($aug[$row][$col]) > abs($aug[$maxRow][$col])) {
                $maxRow = $row;
            }
        }
        if (abs($aug[$maxRow][$col]) < 1e-12) {
            throw new RuntimeException("Matriz singular — no se puede invertir");
        }
        // Intercambiar
        if ($maxRow !== $col) {
            $tmp = $aug[$col];
            $aug[$col] = $aug[$maxRow];
            $aug[$maxRow] = $tmp;
        }
        // Escalar fila pivote
        $pivot = $aug[$col][$col];
        for ($j = 0; $j < 2 * $n; $j++) {
            $aug[$col][$j] /= $pivot;
        }
        // Eliminar otras filas
        for ($row = 0; $row < $n; $row++) {
            if ($row === $col) continue;
            $factor = $aug[$row][$col];
            for ($j = 0; $j < 2 * $n; $j++) {
                $aug[$row][$j] -= $factor * $aug[$col][$j];
            }
        }
    }

    // Extraer inversa
    $inv = [];
    for ($i = 0; $i < $n; $i++) {
        $inv[$i] = array_slice($aug[$i], $n);
    }
    return $inv;
}

/** Construye la matriz de diseño polinomial */
function trend_buildDesignMatrix(array $xs, int $degree): array
{
    return array_map(function (float $x) use ($degree): array {
        $row = [];
        for ($j = 0; $j <= $degree; $j++) {
            $row[] = pow($x, $j);
        }
        return $row;
    }, $xs);
}

/** Calcula theta = (X^T X)⁻¹ X^T y */
function trend_computeTheta(array $xs, array $ys, int $degree): ?array
{
    $n = count($xs);
    if ($n < $degree + 1) return null;

    $X = trend_buildDesignMatrix($xs, $degree);
    $y = array_map(fn($v) => [$v], $ys);
    $Xt = trend_matTranspose($X);
    $XtX = trend_matMul($Xt, $X);
    $XtX_inv = trend_matInv($XtX);
    $Xty = trend_matMul($Xt, $y);
    $thetaMul = trend_matMul($XtX_inv, $Xty);
    return array_map(fn($v) => $v[0], $thetaMul);
}

// ─── TrendPredictor ──────────────────────────────────────────────────

class TrendPredictor
{
    private array $xs = [];
    private array $ys = [];
    private int $degree;
    private int $maxPoints;

    public function __construct(array $options = [])
    {
        $this->degree    = $options['degree'] ?? 2;
        $this->maxPoints = $options['maxPoints'] ?? 10;
    }

    /** Inserta un nuevo punto. Descarta el más viejo si se excede maxPoints. */
    public function feed(float $x, float $y): void
    {
        $this->xs[] = $x;
        $this->ys[] = $y;
        if (count($this->xs) > $this->maxPoints) {
            array_shift($this->xs);
            array_shift($this->ys);
        }
    }

    /** Predice y para una x dada. Retorna null si no hay suficientes datos. */
    public function predict(float $x): ?float
    {
        $theta = trend_computeTheta($this->xs, $this->ys, $this->degree);
        if ($theta === null) return null;

        $result = 0.0;
        for ($j = 0; $j <= $this->degree; $j++) {
            $result += $theta[$j] * pow($x, $j);
        }
        return $result;
    }

    /** Reinicia la ventana */
    public function reset(): void
    {
        $this->xs = [];
        $this->ys = [];
    }

    /** Coeficientes theta actuales */
    public function getCoefficients(): array
    {
        return trend_computeTheta($this->xs, $this->ys, $this->degree) ?? [];
    }

    /** Cantidad de puntos en ventana */
    public function getSize(): int
    {
        return count($this->xs);
    }
}
