<?php

// Ruleta de recompensas (issues #23 y #24): conecta la ruleta con los puntos del usuario y
// guarda los premios y canjes.
//
// Todo lo importante pasa en el SERVIDOR: el navegador solo pide "girar" y recibe el resultado.
// Así nadie puede darse puntos, saltarse el costo ni elegir su premio desde la consola.
//
// Un giro, dentro de UNA transacción (si algo falla, no se guarda nada):
//   1. Bloquea la fila del usuario (dos giros a la vez del mismo usuario se ponen en fila).
//   2. Comprueba que el saldo alcance para el giro (100 puntos).
//   3. Sortea el premio según `probabilidad_porcentaje` de la tabla `recompensas`.
//   4. Guarda el giro en `giros_ruleta` y descuenta los puntos en `movimientos_puntos`.
//   5. Guarda el premio en `canjes_recompensas` (siempre hay un canje por giro):
//        - premio de PUNTOS: se acredita al instante (movimiento "premio") y el canje queda "canjeado".
//        - cualquier otro premio: queda "disponible" con un código único y fecha de vencimiento.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/puntos.php';

const COSTO_GIRO           = 100; // puntos por giro (la tabla giros_ruleta exige exactamente 100)
const CANJE_VIGENCIA_DIAS  = 30;  // días que dura un premio "disponible" antes de vencer (propuesta, por validar)
const ESTADOS_CANJE        = ['disponible' => 'Disponible', 'canjeado' => 'Canjeado', 'vencido' => 'Vencido'];

// Se lanza cuando el usuario no tiene puntos suficientes para girar.
class SaldoInsuficienteError extends RuntimeException
{
}

// Premios activos en el orden de la rueda (el mismo orden se usa para dibujarla).
function recompensasActivas(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, codigo, nombre, descripcion, tipo_recompensa, porcentaje_descuento, puntos_otorgados,
                probabilidad_porcentaje, color_ruleta
         FROM recompensas WHERE activa = 1 ORDER BY id'
    )->fetchAll();
}

// Sorteo ponderado: devuelve la POSICIÓN (0, 1, 2...) del premio elegido dentro de $recompensas.
// Cada probabilidad se convierte a un entero (2 decimales) y se sortea con random_int, que es
// criptográficamente seguro. No exige que las probabilidades sumen 100: se usa su proporción.
function elegirPosicionPremio(array $recompensas): int
{
    $pesos = [];
    $total = 0;
    foreach ($recompensas as $posicion => $recompensa) {
        $peso = max(0, (int) round((float) $recompensa['probabilidad_porcentaje'] * 100));
        $pesos[$posicion] = $peso;
        $total += $peso;
    }
    if ($total < 1) {
        throw new RuntimeException('La ruleta no tiene probabilidades configuradas.');
    }

    $tirada = random_int(1, $total);
    foreach ($pesos as $posicion => $peso) {
        $tirada -= $peso;
        if ($tirada <= 0) {
            return (int) $posicion;
        }
    }
    return count($recompensas) - 1; // no debería llegar aquí
}

// Guarda el premio de un giro (issue #24). Debe llamarse DENTRO de la transacción del giro.
// Devuelve los datos del canje: id, código, estado, fecha, vencimiento y puntos acreditados.
function aplicarPremio(PDO $pdo, int $usuarioId, int $giroId, array $premio): array
{
    $esPuntos = $premio['tipo_recompensa'] === 'puntos';
    $puntos   = $esPuntos ? max(0, (int) $premio['puntos_otorgados']) : 0;
    $detalle  = 'Premio de la ruleta: ' . $premio['nombre'] . ' (giro #' . $giroId . ')';

    if ($puntos > 0) {
        // La base no admite movimientos de 0 puntos, por eso solo se guarda si hay puntos.
        $pdo->prepare(
            "INSERT INTO movimientos_puntos (usuario_id, pedido_id, tipo_movimiento, cambio_puntos, descripcion)
             VALUES (:usuario, NULL, 'premio', :cambio, :descripcion)"
        )->execute([
            ':usuario'     => $usuarioId,
            ':cambio'      => $puntos,
            ':descripcion' => $detalle,
        ]);
    }

    if ($esPuntos) {
        // Ya se entregó: el canje nace "canjeado", sin código ni vencimiento.
        $pdo->prepare(
            "INSERT INTO canjes_recompensas (giro_id, usuario_id, recompensa_id, codigo_canje, estado, vence_en, canjeado_en)
             VALUES (:giro, :usuario, :recompensa, NULL, 'canjeado', NULL, NOW())"
        )->execute([':giro' => $giroId, ':usuario' => $usuarioId, ':recompensa' => (int) $premio['id']]);
    } else {
        // Cupón, envío gratis o periférico: queda disponible con un código único.
        $pdo->prepare(
            "INSERT INTO canjes_recompensas (giro_id, usuario_id, recompensa_id, codigo_canje, estado, vence_en, canjeado_en)
             VALUES (:giro, :usuario, :recompensa, :codigo, 'disponible', DATE_ADD(NOW(), INTERVAL " . (int) CANJE_VIGENCIA_DIAS . " DAY), NULL)"
        )->execute([
            ':giro'       => $giroId,
            ':usuario'    => $usuarioId,
            ':recompensa' => (int) $premio['id'],
            ':codigo'     => 'PL-' . strtoupper(bin2hex(random_bytes(5))),
        ]);
    }
    $canjeId = (int) $pdo->lastInsertId();

    $consulta = $pdo->prepare(
        "SELECT codigo_canje, estado,
                DATE_FORMAT(creado_en, '%d/%m/%Y') AS fecha,
                DATE_FORMAT(vence_en, '%d/%m/%Y') AS vence
         FROM canjes_recompensas WHERE id = :id"
    );
    $consulta->execute([':id' => $canjeId]);
    $fila = $consulta->fetch();

    return [
        'id'     => $canjeId,
        'codigo' => $fila['codigo_canje'],
        'estado' => $fila['estado'],
        'fecha'  => $fila['fecha'],
        'vence'  => $fila['vence'],
        'puntos' => $puntos,
        'detalle_puntos' => $puntos > 0 ? $detalle : null, // texto del movimiento de puntos (si lo hubo)
    ];
}

// Pasa a "vencido" los premios disponibles del usuario cuya fecha ya pasó, para que la base
// guarde el estado real y no solo se calcule al mostrarlo. Devuelve cuántos cambió.
function vencerCanjes(PDO $pdo, int $usuarioId): int
{
    $consulta = $pdo->prepare(
        "UPDATE canjes_recompensas SET estado = 'vencido'
         WHERE usuario_id = :usuario AND estado = 'disponible' AND vence_en IS NOT NULL AND vence_en < NOW()"
    );
    $consulta->execute([':usuario' => $usuarioId]);
    return $consulta->rowCount();
}

// Premios que ha ganado el usuario (el más reciente primero), para la sección "Mis premios".
// "vencido" se calcula al consultar: un premio disponible cuya fecha ya pasó se muestra como vencido.
function premiosDelUsuario(PDO $pdo, int $usuarioId, int $limite = 20): array
{
    vencerCanjes($pdo, $usuarioId);
    $consulta = $pdo->prepare(
        "SELECT c.id, c.codigo_canje, c.estado, r.nombre, r.tipo_recompensa,
                DATE_FORMAT(c.creado_en, '%d/%m/%Y') AS fecha,
                DATE_FORMAT(c.vence_en, '%d/%m/%Y') AS vence,
                (c.estado = 'disponible' AND c.vence_en IS NOT NULL AND c.vence_en < NOW()) AS vencido
         FROM canjes_recompensas c
         INNER JOIN recompensas r ON r.id = c.recompensa_id
         WHERE c.usuario_id = :usuario
         ORDER BY c.id DESC
         LIMIT " . max(1, $limite)
    );
    $consulta->execute([':usuario' => $usuarioId]);
    return $consulta->fetchAll();
}

// Gira la ruleta para un usuario. Devuelve el resultado del giro o lanza una excepción
// (SaldoInsuficienteError si no le alcanzan los puntos). Si algo falla, no se guarda nada.
function girarRuleta(PDO $pdo, int $usuarioId): array
{
    $pdo->beginTransaction();
    try {
        // Bloquea la fila del usuario: evita gastar el mismo saldo en dos giros simultáneos.
        $bloqueo = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id FOR UPDATE');
        $bloqueo->execute([':id' => $usuarioId]);
        if ($bloqueo->fetchColumn() === false) {
            throw new RuntimeException('Usuario no encontrado.');
        }

        // El saldo se lee DESPUÉS del bloqueo, así incluye el descuento de un giro anterior.
        $saldo = saldoPuntos($pdo, $usuarioId);
        if ($saldo < COSTO_GIRO) {
            throw new SaldoInsuficienteError('Saldo insuficiente para girar.');
        }

        $recompensas = recompensasActivas($pdo);
        if (!$recompensas) {
            throw new RuntimeException('La ruleta no tiene premios activos.');
        }
        $posicion = elegirPosicionPremio($recompensas);
        $premio   = $recompensas[$posicion];
        $saldoDespues = $saldo - COSTO_GIRO; // saldo tras pagar el giro (antes de sumar un premio de puntos)

        $pdo->prepare(
            'INSERT INTO giros_ruleta (usuario_id, recompensa_id, puntos_gastados, saldo_puntos_despues)
             VALUES (:usuario, :recompensa, :costo, :saldo)'
        )->execute([
            ':usuario'    => $usuarioId,
            ':recompensa' => (int) $premio['id'],
            ':costo'      => COSTO_GIRO,
            ':saldo'      => $saldoDespues,
        ]);
        $giroId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO movimientos_puntos (usuario_id, pedido_id, tipo_movimiento, cambio_puntos, descripcion)
             VALUES (:usuario, NULL, 'giro', :cambio, :descripcion)"
        )->execute([
            ':usuario'     => $usuarioId,
            ':cambio'      => -COSTO_GIRO,
            ':descripcion' => 'Giro de la ruleta #' . $giroId,
        ]);

        // Issue #24: guarda el premio y el canje (y acredita los puntos si el premio es de puntos).
        $canje = aplicarPremio($pdo, $usuarioId, $giroId, $premio);

        $pdo->commit();

        // Movimientos de puntos de este giro (el más reciente primero), para actualizar el historial sin recargar.
        $movimientos = [];
        if ($canje['puntos'] > 0) {
            $movimientos[] = ['detalle' => $canje['detalle_puntos'], 'cambio' => $canje['puntos']];
        }
        $movimientos[] = ['detalle' => 'Giro de la ruleta #' . $giroId, 'cambio' => -COSTO_GIRO];

        return [
            'giro_id' => $giroId,
            'indice'  => $posicion,
            'saldo'   => $saldoDespues + $canje['puntos'], // saldo final, ya con el premio
            'premio'  => [
                'id'          => (int) $premio['id'],
                'codigo'      => $premio['codigo'],
                'nombre'      => $premio['nombre'],
                'descripcion' => $premio['descripcion'],
                'tipo'        => $premio['tipo_recompensa'],
                'descuento'   => (float) $premio['porcentaje_descuento'],
                'puntos'      => (int) $premio['puntos_otorgados'],
                'probabilidad' => (float) $premio['probabilidad_porcentaje'],
                'color'       => $premio['color_ruleta'],
            ],
            'canje'   => $canje,
            'movimientos' => $movimientos,
        ];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
