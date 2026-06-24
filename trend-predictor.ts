/**
 * TrendPredictor — Predicción de valores por tendencia mediante
 * regresión polinomial (Ecuación Normal).
 *
 * Construye un modelo de regresión polinomial sobre una ventana
 * deslizante de puntos (x, y) y permite predecir el valor de y
 * para una x dada, basándose en la tendencia de los datos.
 *
 * Sin dependencias externas. Ágebra lineal mínima implementada
 * inline para matrices pequeñas (máx 20×10).
 */

// ─── Álgebra lineal interna ──────────────────────────────────────────

/** Multiplica dos matrices: A (m×n) * B (n×p) */
function matMul(A: number[][], B: number[][]): number[][] {
  const m = A.length, n = A[0].length, p = B[0].length;
  const C: number[][] = Array.from({ length: m }, () => new Array(p).fill(0));
  for (let i = 0; i < m; i++)
    for (let j = 0; j < p; j++)
      for (let k = 0; k < n; k++)
        C[i][j] += A[i][k] * B[k][j];
  return C;
}

/** Transpone una matriz (n×m → m×n) */
function matTranspose(A: number[][]): number[][] {
  const m = A.length, n = A[0].length;
  return Array.from({ length: n }, (_, j) =>
    Array.from({ length: m }, (_, i) => A[i][j])
  );
}

/** Inversa de una matriz n×n mediante Gauss-Jordan con pivoteo parcial */
function matInv(A: number[][]): number[][] {
  const n = A.length;
  // Matriz aumentada [A | I]
  const aug: number[][] = A.map((row, i) => [
    ...row,
    ...Array.from({ length: n }, (_, j) => (i === j ? 1 : 0)),
  ]);

  for (let col = 0; col < n; col++) {
    // Pivoteo parcial: encontrar fila con valor absoluto máximo
    let maxRow = col;
    for (let row = col + 1; row < n; row++) {
      if (Math.abs(aug[row][col]) > Math.abs(aug[maxRow][col])) {
        maxRow = row;
      }
    }
    if (Math.abs(aug[maxRow][col]) < 1e-12) {
      throw new Error("Matriz singular — no se puede invertir");
    }
    // Intercambiar filas
    [aug[col], aug[maxRow]] = [aug[maxRow], aug[col]];

    // Escalar fila pivote
    const pivot = aug[col][col];
    for (let j = 0; j < 2 * n; j++) aug[col][j] /= pivot;

    // Eliminar otras filas
    for (let row = 0; row < n; row++) {
      if (row === col) continue;
      const factor = aug[row][col];
      for (let j = 0; j < 2 * n; j++) aug[row][j] -= factor * aug[col][j];
    }
  }

  // Extraer la mitad derecha (la inversa)
  return aug.map(row => row.slice(n));
}

/** Construye la matriz de diseño polinomial X para un vector de x */
function buildDesignMatrix(xs: number[], degree: number): number[][] {
  return xs.map(x =>
    Array.from({ length: degree + 1 }, (_, j) => Math.pow(x, j))
  );
}

// ─── TrendPredictor ──────────────────────────────────────────────────

export interface TrendPredictorOptions {
  /** Grado del polinomio (default: 2 — cuadrática) */
  degree?: number;
  /** Máximo de puntos en la ventana deslizante (default: 10) */
  maxPoints?: number;
}

export class TrendPredictor {
  private xs: number[] = [];
  private ys: number[] = [];
  private readonly degree: number;
  private readonly maxPoints: number;

  constructor(options: TrendPredictorOptions = {}) {
    this.degree = options.degree ?? 2;
    this.maxPoints = options.maxPoints ?? 10;
  }

  /**
   * Inserta un nuevo punto (x, y) en la ventana.
   * Si se excede maxPoints, descarta el punto más antiguo (FIFO).
   */
  feed(x: number, y: number): void {
    this.xs.push(x);
    this.ys.push(y);
    if (this.xs.length > this.maxPoints) {
      this.xs.shift();
      this.ys.shift();
    }
  }

  /**
   * Predice el valor de y para una x dada usando el modelo actual.
   * Retorna null si no hay suficientes puntos ( < degree + 1 ).
   */
  predict(x: number): number | null {
    if (this.xs.length < this.degree + 1) return null;

    const theta = this.computeTheta();
    if (!theta) return null;

    let result = 0;
    for (let j = 0; j <= this.degree; j++) {
      result += theta[j] * Math.pow(x, j);
    }
    return result;
  }

  /** Reinicia la ventana de datos */
  reset(): void {
    this.xs = [];
    this.ys = [];
  }

  /**
   * Coeficientes theta del modelo actual.
   * Vacío si no hay suficientes puntos.
   */
  get coefficients(): number[] {
    return this.computeTheta() ?? [];
  }

  /** Cantidad de puntos en la ventana actual */
  get size(): number {
    return this.xs.length;
  }

  // ── Internas ──────────────────────────────────────────────────────

  /** Calcula theta = (X^T X)⁻¹ X^T y */
  private computeTheta(): number[] | null {
    const n = this.xs.length;
    if (n < this.degree + 1) return null;

    const X = buildDesignMatrix(this.xs, this.degree);
    const y: number[][] = this.ys.map(v => [v]);
    const Xt = matTranspose(X);
    const XtX = matMul(Xt, X);
    const XtX_inv = matInv(XtX);
    const Xty = matMul(Xt, y);
    return matMul(XtX_inv, Xty).flat();
  }
}
