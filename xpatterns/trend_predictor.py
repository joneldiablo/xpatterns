"""
TrendPredictor — Predicción de valores por tendencia mediante
regresión polinomial (Ecuación Normal).

Sin dependencias externas. Álgebra lineal mínima implementada
con listas nativas de Python.
"""

from typing import Optional

# ─── Álgebra lineal interna ───────────────────────────────────────────

def _mat_mul(A: list[list[float]], B: list[list[float]]) -> list[list[float]]:
    """Multiplica dos matrices: A (m×n) * B (n×p)"""
    m, n, p = len(A), len(A[0]), len(B[0])
    C = [[0.0] * p for _ in range(m)]
    for i in range(m):
        for j in range(p):
            s = 0.0
            for k in range(n):
                s += A[i][k] * B[k][j]
            C[i][j] = s
    return C


def _mat_transpose(A: list[list[float]]) -> list[list[float]]:
    """Transpone una matriz (m×n → n×m)"""
    m, n = len(A), len(A[0])
    return [[A[i][j] for i in range(m)] for j in range(n)]


def _mat_inv(A: list[list[float]]) -> list[list[float]]:
    """Inversa de una matriz n×n mediante Gauss-Jordan con pivoteo parcial"""
    n = len(A)
    # Matriz aumentada [A | I]
    aug = [row[:] + [1.0 if i == j else 0.0 for j in range(n)]
           for i, row in enumerate(A)]

    for col in range(n):
        # Pivoteo parcial
        max_row = max(range(col, n), key=lambda r: abs(aug[r][col]))
        if abs(aug[max_row][col]) < 1e-12:
            raise ValueError("Matriz singular — no se puede invertir")
        if max_row != col:
            aug[col], aug[max_row] = aug[max_row], aug[col]

        # Escalar fila pivote
        pivot = aug[col][col]
        for j in range(2 * n):
            aug[col][j] /= pivot

        # Eliminar otras filas
        for row in range(n):
            if row == col:
                continue
            factor = aug[row][col]
            for j in range(2 * n):
                aug[row][j] -= factor * aug[col][j]

    return [row[n:] for row in aug]


def _build_design_matrix(xs: list[float], degree: int) -> list[list[float]]:
    """Construye la matriz de diseño polinomial X = [1, x, x², ...]"""
    return [[x ** j for j in range(degree + 1)] for x in xs]


def _compute_theta(xs: list[float], ys: list[float], degree: int) -> Optional[list[float]]:
    """theta = (X^T X)⁻¹ X^T y"""
    n = len(xs)
    if n < degree + 1:
        return None

    X = _build_design_matrix(xs, degree)
    y = [[v] for v in ys]
    Xt = _mat_transpose(X)
    XtX = _mat_mul(Xt, X)
    XtX_inv = _mat_inv(XtX)
    Xty = _mat_mul(Xt, y)
    theta_mul = _mat_mul(XtX_inv, Xty)
    return [v[0] for v in theta_mul]


# ─── TrendPredictor ───────────────────────────────────────────────────

class TrendPredictor:
    """
    Predictor de tendencias por regresión polinomial con ventana deslizante.

    Uso:
        predictor = TrendPredictor(degree=2, max_points=10)
        predictor.feed(timestamp, value)
        predicted = predictor.predict(timestamp)
    """

    def __init__(self, degree: int = 2, max_points: int = 10):
        self.degree = degree
        self.max_points = max_points
        self.xs: list[float] = []
        self.ys: list[float] = []

    def feed(self, x: float, y: float) -> None:
        """Inserta un nuevo punto. Descarta el más viejo si se excede max_points."""
        self.xs.append(x)
        self.ys.append(y)
        if len(self.xs) > self.max_points:
            self.xs.pop(0)
            self.ys.pop(0)

    def predict(self, x: float) -> Optional[float]:
        """Predice y para una x dada. Retorna None si no hay suficientes datos."""
        theta = _compute_theta(self.xs, self.ys, self.degree)
        if theta is None:
            return None

        result = 0.0
        for j in range(self.degree + 1):
            result += theta[j] * (x ** j)
        return result

    def reset(self) -> None:
        """Reinicia la ventana de datos"""
        self.xs.clear()
        self.ys.clear()

    @property
    def coefficients(self) -> list[float]:
        """Coeficientes theta actuales del modelo"""
        return _compute_theta(self.xs, self.ys, self.degree) or []

    @property
    def size(self) -> int:
        """Cantidad de puntos en la ventana"""
        return len(self.xs)
