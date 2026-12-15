<?php

// Sistema de puntos (TS-07 / issue #22): cálculo, registro y saldo.
//
// El saldo de un usuario NO se guarda en una columna: es la suma de `cambio_puntos` de sus
// filas en `movimientos_puntos`. Así el historial y el saldo nunca pueden quedar desfasados.
//
// Reglas (README, "Propuestas pendientes de validación"):
//  - 1 punto por cada $1.000 COP pagados, redondeando hacia abajo.
//  - Los puntos se acreditan cuando el pedido pasa a "entregado" (periféricos) o "canjeado"
//    (licencias digitales), y solo si el pago fue aprobado.
//  - Si se reembolsa la compra, se revierten los puntos que dio.
require_once __DIR__ . '/../config/db.php';

const PESOS_POR_PUNTO       = 1000;                      // COP necesarios para ganar 1 punto
const ESTADOS_QUE_ACREDITAN = ['entregado', 'canjeado']; // estados del pedido que liberan los puntos
const TIPOS_MOVIMIENTO      = [                          // nombre visible de cada tipo de movimiento
    'compra' => 'Compra', 'giro' => 'Giro de ruleta', 'premio' => 'Premio',
    'reembolso' => 'Reembolso', 'ajuste_demo' => 'Ajuste de prueba',
];

// Puntos que corresponden a un monto pagado. Ej.: 250000 → 250; 2999 → 2; 999 → 0.
function calcularPuntos(float $monto): int
{
    if ($monto <= 0) {
        return 0;
    }
    return intdiv((int) floor($monto), PESOS_POR_PUNTO);
}

// Saldo actual del usuario (suma de todos sus movimientos).
function saldoPuntos(PDO $pdo, int $usuarioId): int
{
    $consulta = $pdo->prepare('SELECT COALESCE(SUM(cambio_puntos), 0) FROM movimientos_puntos WHERE usuario_id = :u');
    $consulta->execute([':u' => $usuarioId]);
    return (int) $consulta->fetchColumn();
}

// Últimos movimientos del usuario (el más reciente primero).
function historialPuntos(PDO $pdo, int $usuarioId, int $limite = 20): array
{
    $consulta = $pdo->prepare(
        "SELECT id, pedido_id, tipo_movimiento, cambio_puntos, descripcion, creado_en,
                DATE_FORMAT(creado_en, '%d/%m/%Y') AS fecha
         FROM movimientos_puntos WHERE usuario_id = :u ORDER BY id DESC LIMIT " . max(1, $limite)
    );
    $consulta->execute([':u' => $usuarioId]);
    return $consulta->fetchAll();
}

// Acredita los puntos de una línea de pedido entregada/canjeada. Cada línea se registra una vez,
// incluso si el endpoint recibe una repetición. El monto no incluye el costo de envío.
function acreditarPuntosDetalle(PDO $pdo, int $detalleId): int
{
    $propia = !$pdo->inTransaction();
    if ($propia) {
        $pdo->beginTransaction();
    }
    try {
        $consulta = $pdo->prepare(
            'SELECT d.id, d.pedido_id, d.total_linea, d.estado_entrega,
                    p.usuario_id, p.estado_pago
             FROM detalle_pedido d
             INNER JOIN pedidos p ON p.id = d.pedido_id
             WHERE d.id = :id
             FOR UPDATE'
        );
        $consulta->execute([':id' => $detalleId]);
        $detalle = $consulta->fetch();

        $puntos = 0;
        if (
            $detalle
            && $detalle['estado_pago'] === 'aprobado'
            && in_array($detalle['estado_entrega'], ESTADOS_QUE_ACREDITAN, true)
        ) {
            $yaAcreditado = $pdo->prepare("SELECT COUNT(*) FROM movimientos_puntos WHERE detalle_pedido_id = :id AND tipo_movimiento = 'compra'");
            $yaAcreditado->execute([':id' => $detalleId]);

            if ((int) $yaAcreditado->fetchColumn() === 0) {
                $puntos = calcularPuntos((float) $detalle['total_linea']);
                // La base no admite movimientos de 0 puntos (chk_movimientos_puntos_no_cero).
                if ($puntos > 0) {
                    $pdo->prepare(
                        "INSERT INTO movimientos_puntos (usuario_id, pedido_id, detalle_pedido_id, tipo_movimiento, cambio_puntos, descripcion)
                         VALUES (:u, :p, :detalle, 'compra', :puntos, :descripcion)"
                    )->execute([
                        ':u'           => (int) $detalle['usuario_id'],
                        ':p'           => (int) $detalle['pedido_id'],
                        ':detalle'     => $detalleId,
                        ':puntos'      => $puntos,
                        ':descripcion' => 'Puntos por artículo del pedido #' . $detalle['pedido_id'],
                    ]);
                }
            } else {
                $puntos = 0; // ya se había acreditado antes
            }
        }

        if ($propia) {
            $pdo->commit();
        }
        return $puntos;
    } catch (Throwable $error) {
        if ($propia && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

// Compatibilidad: acredita las líneas entregadas de un pedido y suma los puntos concedidos.
function acreditarPuntosPedido(PDO $pdo, int $pedidoId): int
{
    $consulta = $pdo->prepare(
        "SELECT id FROM detalle_pedido
         WHERE pedido_id = :pedido AND estado_entrega IN ('entregado', 'canjeado')
         ORDER BY id"
    );
    $consulta->execute([':pedido' => $pedidoId]);
    $total = 0;
    foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) as $detalleId) {
        $total += acreditarPuntosDetalle($pdo, (int) $detalleId);
    }
    return $total;
}

// Revierte los puntos que dio un pedido (para cuando se reembolse). Devuelve los puntos
// descontados (0 si el pedido nunca dio puntos o ya se había revertido).
function revertirPuntosPedido(PDO $pdo, int $pedidoId): int
{
    $propia = !$pdo->inTransaction();
    if ($propia) {
        $pdo->beginTransaction();
    }
    try {
        // Se bloquea el pedido para que dos reembolsos simultáneos no descuenten dos veces.
        $consulta = $pdo->prepare('SELECT usuario_id FROM pedidos WHERE id = :id FOR UPDATE');
        $consulta->execute([':id' => $pedidoId]);
        $usuarioId = $consulta->fetchColumn();

        $revertidos = 0;
        if ($usuarioId !== false) {
            $suma = $pdo->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN tipo_movimiento = 'compra' THEN cambio_puntos END), 0) AS acreditados,
                    COALESCE(SUM(CASE WHEN tipo_movimiento = 'reembolso' THEN cambio_puntos END), 0) AS revertidos
                 FROM movimientos_puntos WHERE pedido_id = :id"
            );
            $suma->execute([':id' => $pedidoId]);
            $fila = $suma->fetch();

            if ((int) $fila['acreditados'] > 0 && (int) $fila['revertidos'] === 0) {
                $revertidos = (int) $fila['acreditados'];
                $pdo->prepare(
                    "INSERT INTO movimientos_puntos (usuario_id, pedido_id, tipo_movimiento, cambio_puntos, descripcion)
                     VALUES (:u, :p, 'reembolso', :puntos, :descripcion)"
                )->execute([
                    ':u'           => (int) $usuarioId,
                    ':p'           => $pedidoId,
                    ':puntos'      => -$revertidos,
                    ':descripcion' => 'Reembolso de la compra #' . $pedidoId,
                ]);
            }
        }

        if ($propia) {
            $pdo->commit();
        }
        return $revertidos;
    } catch (Throwable $error) {
        if ($propia && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
