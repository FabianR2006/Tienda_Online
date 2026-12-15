<?php

// Entrega automatizada y notificaciones de licencias ficticias para el prototipo universitario.

function codigoLicenciaFicticio(): string
{
    return 'PL-LIC-' . strtoupper(bin2hex(random_bytes(8)));
}

/**
 * Asigna una licencia por unidad comprada. Usa primero códigos disponibles del inventario;
 * si no hay, genera un código ficticio único. Debe ejecutarse dentro de la transacción del pedido.
 */
function asignarLicenciasDigitales(PDO $pdo, int $detalleId, int $productoId, int $usuarioId, int $cantidad): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('La asignación de licencias requiere una transacción activa.');
    }

    $codigos = [];
    $buscarDisponible = $pdo->prepare(
        "SELECT id, codigo_licencia
         FROM codigos_licencia_digital
         WHERE producto_id = :producto AND estado = 'disponible'
         ORDER BY id
         LIMIT 1 FOR UPDATE"
    );
    $asignarDisponible = $pdo->prepare(
        "UPDATE codigos_licencia_digital
         SET detalle_pedido_id = :detalle, usuario_asignado_id = :usuario,
             estado = 'asignada', notificacion_leida_en = NULL
         WHERE id = :id AND estado = 'disponible'"
    );
    $crearCodigo = $pdo->prepare(
        "INSERT INTO codigos_licencia_digital
            (producto_id, detalle_pedido_id, usuario_asignado_id, codigo_licencia, estado)
         VALUES (:producto, :detalle, :usuario, :codigo, 'asignada')"
    );

    for ($unidad = 0; $unidad < $cantidad; $unidad++) {
        $buscarDisponible->execute([':producto' => $productoId]);
        $disponible = $buscarDisponible->fetch();

        if ($disponible) {
            $asignarDisponible->execute([
                ':detalle' => $detalleId,
                ':usuario' => $usuarioId,
                ':id' => (int) $disponible['id'],
            ]);
            if ($asignarDisponible->rowCount() !== 1) {
                throw new RuntimeException('No pudimos asignar una licencia disponible.');
            }
            $codigos[] = $disponible['codigo_licencia'];
            continue;
        }

        $codigo = codigoLicenciaFicticio();
        $crearCodigo->execute([
            ':producto' => $productoId,
            ':detalle' => $detalleId,
            ':usuario' => $usuarioId,
            ':codigo' => $codigo,
        ]);
        $codigos[] = $codigo;
    }

    return $codigos;
}
