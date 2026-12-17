<?php
// Compra de prueba: lee el carrito, calcula los totales con los precios de la base de datos
// y registra el pedido (pedidos, detalle_pedido y pagos_simulados) dentro de una transacción.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/validaciones.php';
require_once __DIR__ . '/licencias.php';
require_once __DIR__ . '/puntos.php';

const ENVIO_COSTO        = 12000;   // costo de envío cuando hay periféricos (COP)
const CANTIDAD_MAXIMA    = 99;

const ESTADOS_PEDIDO = [
    'pendiente_pago' => 'Pendiente de pago', 'pagado' => 'Pagado', 'preparando' => 'Preparando',
    'enviado' => 'Enviado', 'entregado' => 'Entregado', 'canjeado' => 'Canjeado',
    'cancelado' => 'Cancelado', 'reembolsado' => 'Reembolsado',
];
const ESTADOS_PAGO = ['pendiente' => 'Pendiente', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado', 'reembolsado' => 'Reembolsado'];

// Estado de entrega de cada producto de un pedido (columna detalle_pedido.estado_entrega).
const ESTADOS_ENTREGA = ['pendiente' => 'Pendiente', 'entregado' => 'Entregado', 'canjeado' => 'Canjeado'];

// Texto y color del estado de entrega de UN producto. Sin pago aprobado no hay entrega que mostrar.
// Devuelve ['clase' => sufijo de .seller-product-status--*, 'texto' => etiqueta visible].
function estadoEntregaProducto(string $tipo, string $estado, bool $pagoAprobado): array
{
    if (!$pagoAprobado) {
        return ['clase' => 'inactivo', 'texto' => 'Sin pago aprobado'];
    }
    if ($estado === 'entregado' || $estado === 'canjeado') {
        return ['clase' => $estado, 'texto' => ESTADOS_ENTREGA[$estado]];
    }
    return ['clase' => 'pendiente', 'texto' => $tipo === 'licencia_digital' ? 'Pendiente de canje' : 'Pendiente de entrega'];
}

function dinero(float $valor): string
{
    return '$' . number_format($valor, 0, ',', '.');
}

// Convierte el JSON del carrito del navegador ({"id": cantidad}) en un arreglo limpio [id => cantidad].
// Solo se usan los IDs y las cantidades: los precios SIEMPRE salen de la base de datos.
function leerCarrito(string $json): array
{
    $datos = json_decode($json, true);
    if (!is_array($datos) || count($datos) > 50) {
        return [];
    }
    $carrito = [];
    foreach ($datos as $id => $cantidad) {
        if (!is_numeric($cantidad)) {
            continue;
        }
        $id = (int) $id;
        $cantidad = (int) $cantidad;
        if ($id < 1 || $cantidad < 1) {
            continue;
        }
        $carrito[$id] = min($cantidad, CANTIDAD_MAXIMA);
    }
    return $carrito;
}

// Busca los productos del carrito en la base de datos y arma las líneas del pedido.
// Con $bloquear = true (dentro de una transacción) bloquea las filas para validar el stock sin carreras.
function buscarCuponRuleta(PDO $pdo, int $usuarioId, string $codigo, bool $bloquear = false): ?array
{
    $sql = "SELECT c.id, c.codigo_canje, r.nombre, r.tipo_recompensa, r.porcentaje_descuento
            FROM canjes_recompensas c
            INNER JOIN recompensas r ON r.id = c.recompensa_id
            WHERE c.usuario_id = :usuario AND c.codigo_canje = :codigo
              AND c.estado = 'disponible' AND r.tipo_recompensa IN ('descuento', 'envio_gratis') AND r.activa = 1
              AND (c.vence_en IS NULL OR c.vence_en > NOW())
            LIMIT 1" . ($bloquear ? ' FOR UPDATE' : '');
    $consulta = $pdo->prepare($sql);
    $consulta->execute([':usuario' => $usuarioId, ':codigo' => $codigo]);
    return $consulta->fetch() ?: null;
}

function resolverCarrito(PDO $pdo, array $carrito, bool $bloquear = false, float $porcentajeCupon = 0, ?int $compradorId = null): array
{
    $resultado = ['lineas' => [], 'errores' => [], 'avisos' => []];
    if (!$carrito) {
        return $resultado;
    }

    $ids = array_keys($carrito);
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $consulta = $pdo->prepare(
        'SELECT p.id, p.vendedor_id, p.nombre, p.tipo_producto, p.precio, p.precio_original,
                p.porcentaje_descuento, p.cantidad_disponible, p.estado
         FROM productos p WHERE p.id IN (' . $marcas . ') ORDER BY p.id' . ($bloquear ? ' FOR UPDATE' : '')
    );
    $consulta->execute($ids);
    $filas = [];
    foreach ($consulta->fetchAll() as $fila) {
        $fila['vendedor_activo'] = $fila['vendedor_id'] === null ? 1 : 0;
        $filas[(int) $fila['id']] = $fila;
    }

    $vendedoresIds = array_values(array_unique(array_filter(array_map(
        static fn (array $fila): ?int => $fila['vendedor_id'] === null ? null : (int) $fila['vendedor_id'],
        $filas
    ))));
    if ($vendedoresIds) {
        $marcasVendedores = implode(',', array_fill(0, count($vendedoresIds), '?'));
        $consultaVendedores = $pdo->prepare(
            'SELECT id, activo FROM usuarios WHERE id IN (' . $marcasVendedores . ') ORDER BY id' . ($bloquear ? ' FOR UPDATE' : '')
        );
        $consultaVendedores->execute($vendedoresIds);
        $estadoVendedores = [];
        foreach ($consultaVendedores->fetchAll() as $vendedor) {
            $estadoVendedores[(int) $vendedor['id']] = (int) $vendedor['activo'];
        }
        foreach ($filas as &$fila) {
            if ($fila['vendedor_id'] !== null) {
                $fila['vendedor_activo'] = $estadoVendedores[(int) $fila['vendedor_id']] ?? 0;
            }
        }
        unset($fila);
    }

    $quitados = 0;
    foreach ($carrito as $id => $cantidad) {
        $fila = $filas[$id] ?? null;
        if (!$fila || in_array($fila['estado'], ['borrador', 'inactivo', 'eliminado'], true) || (int) $fila['vendedor_activo'] !== 1) {
            $quitados++;
            continue;
        }
        $precioBase = round((float) $fila['precio'], 2);
        $original   = max(round((float) $fila['precio_original'], 2), $precioBase);
        $porcentaje = round((float) $fila['porcentaje_descuento'], 2);
        if ($porcentajeCupon > 0) {
            $porcentaje = min(50, $porcentaje + $porcentajeCupon);
            $precio = round($original * (1 - $porcentaje / 100), 2);
        } else {
            $precio = $precioBase;
        }
        $disponible = $fila['estado'] === 'activo' && (int) $fila['vendedor_activo'] === 1 ? (int) $fila['cantidad_disponible'] : 0;

        $problema = null;
        if ((int) $fila['vendedor_activo'] !== 1) {
            $problema = 'El vendedor está temporalmente suspendido.';
        } elseif ($compradorId !== null && $fila['vendedor_id'] !== null && (int) $fila['vendedor_id'] === $compradorId) {
            // Un vendedor puede comprar, pero no sus propios productos (así no se generan puntos con sus propias ventas).
            $problema = 'Es tu propio producto: no puedes comprarlo.';
        } elseif ($disponible < 1) {
            $problema = 'Agotado.';
        } elseif ($cantidad > $disponible) {
            $problema = 'Solo quedan ' . $disponible . ($disponible === 1 ? ' unidad.' : ' unidades.');
        }
        if ($problema !== null) {
            $resultado['errores'][] = $fila['nombre'] . ': ' . $problema;
        }

        $resultado['lineas'][] = [
            'id'          => (int) $fila['id'],
            'vendedor_id' => $fila['vendedor_id'] !== null ? (int) $fila['vendedor_id'] : null,
            'nombre'      => $fila['nombre'],
            'tipo'        => $fila['tipo_producto'],
            'precio'      => $precio,
            'original'    => $original,
            'descuento'   => $porcentaje,
            'cantidad'    => (int) $cantidad,
            'total_linea' => round($precio * $cantidad, 2),
            'problema'    => $problema,
        ];
    }
    if ($quitados > 0) {
        $resultado['avisos'][] = $quitados === 1
            ? 'Un producto de tu carrito ya no está disponible y no se incluyó en el pedido.'
            : $quitados . ' productos de tu carrito ya no están disponibles y no se incluyeron en el pedido.';
    }
    return $resultado;
}

// subtotal = precios de lista; descuento_total = ahorro; total = subtotal - descuento + envío.
function calcularTotales(array $lineas, bool $envioGratisCupon = false): array
{
    $subtotal = 0.0;
    $descuento = 0.0;
    $requiereEnvio = false;
    foreach ($lineas as $linea) {
        $subtotal  += $linea['original'] * $linea['cantidad'];
        $descuento += ($linea['original'] - $linea['precio']) * $linea['cantidad'];
        if ($linea['tipo'] === 'periferico') {
            $requiereEnvio = true;
        }
    }
    $subtotal  = round($subtotal, 2);
    $descuento = round($descuento, 2);
    $neto      = round($subtotal - $descuento, 2);
    $envio     = ($requiereEnvio && !$envioGratisCupon) ? (float) ENVIO_COSTO : 0.0;

    return [
        'subtotal'       => $subtotal,
        'descuento'      => $descuento,
        'envio'          => $envio,
        'envio_gratis_cupon' => $requiereEnvio && $envioGratisCupon,
        'total'          => round($neto + $envio, 2),
        'requiere_envio' => $requiereEnvio,
    ];
}

// Datos que se muestran al abrir el formulario: la última dirección usada o el nombre del cliente.
function datosEnvioPorDefecto(PDO $pdo, array $usuario): array
{
    $consulta = $pdo->prepare(
        'SELECT nombre_destinatario, telefono, direccion_linea, ciudad, departamento, codigo_postal, pais
         FROM direcciones WHERE usuario_id = :id ORDER BY id DESC LIMIT 1'
    );
    $consulta->execute([':id' => $usuario['id']]);
    $fila = $consulta->fetch();
    if ($fila) {
        return [
            'nombre_destinatario' => (string) $fila['nombre_destinatario'],
            'telefono'            => (string) $fila['telefono'],
            'direccion_linea'     => (string) $fila['direccion_linea'],
            'ciudad'              => (string) $fila['ciudad'],
            'departamento'        => (string) $fila['departamento'],
            'codigo_postal'       => (string) $fila['codigo_postal'],
            'pais'                => (string) $fila['pais'],
        ];
    }
    return [
        'nombre_destinatario' => trim($usuario['nombres'] . ' ' . $usuario['apellidos']),
        'telefono' => '', 'direccion_linea' => '', 'ciudad' => '', 'departamento' => '',
        'codigo_postal' => '', 'pais' => 'Colombia',
    ];
}

// Lee y valida el formulario de envío. Devuelve [datos, errores].
function validarDatosEnvio(): array
{
    $datos = [
        'nombre_destinatario' => trim(campoPost('nombre_destinatario')),
        'telefono'            => trim(campoPost('telefono')),
        'direccion_linea'     => trim(campoPost('direccion_linea')),
        'ciudad'              => trim(campoPost('ciudad')),
        'departamento'        => trim(campoPost('departamento')),
        'codigo_postal'       => trim(campoPost('codigo_postal')),
        'pais'                => trim(campoPost('pais')),
    ];
    $errores = [];
    $textoSeguro = fn (string $v) => !preg_match('/[\x00-\x1F\x7F]/', $v);
    $largo = fn (string $v, int $min, int $max) => mb_strlen($v) >= $min && mb_strlen($v) <= $max && $textoSeguro($v);

    if (!$largo($datos['nombre_destinatario'], 2, 160)) {
        $errores['nombre_destinatario'] = 'Escribe el nombre de quien recibe (entre 2 y 160 caracteres).';
    }
    $digitos = preg_match_all('/\d/', $datos['telefono']);
    if (!preg_match('/^[+0-9 ()-]+$/', $datos['telefono']) || $digitos < 7 || $digitos > 15) {
        $errores['telefono'] = 'Escribe un teléfono válido (entre 7 y 15 dígitos).';
    }
    if (!$largo($datos['direccion_linea'], 5, 240)) {
        $errores['direccion_linea'] = 'Escribe la dirección completa (entre 5 y 240 caracteres).';
    }
    if (!$largo($datos['ciudad'], 2, 100)) {
        $errores['ciudad'] = 'Escribe la ciudad.';
    }
    if (!$largo($datos['departamento'], 2, 100)) {
        $errores['departamento'] = 'Escribe el departamento.';
    }
    if ($datos['codigo_postal'] !== '' && !preg_match('/^[A-Za-z0-9 -]{3,24}$/', $datos['codigo_postal'])) {
        $errores['codigo_postal'] = 'El código postal no es válido.';
    }
    if (!$largo($datos['pais'], 2, 80)) {
        $errores['pais'] = 'Escribe el país.';
    }
    return [$datos, $errores];
}

function textoDireccion(array $d): string
{
    $partes = [$d['nombre_destinatario'], $d['direccion_linea'], $d['ciudad'], $d['departamento']];
    if ($d['codigo_postal'] !== '') {
        $partes[] = 'CP ' . $d['codigo_postal'];
    }
    $partes[] = $d['pais'];
    return implode(', ', $partes) . ' · Tel: ' . $d['telefono'];
}

function dosDecimales(float $valor): string
{
    return number_format($valor, 2, '.', '');
}

// Registra el pedido completo en una transacción: o se guarda todo, o no se guarda nada.
// $resultado es el resultado simulado del pago: 'aprobado' o 'rechazado'.
// Devuelve ['id' => número de pedido, 'aprobado' => bool]. Lanza RuntimeException si el carrito ya no es válido.
function registrarPedido(PDO $pdo, array $usuario, array $carrito, ?array $envio, string $resultado, ?string $codigoCupon = null): array
{
    $aprobado = $resultado === 'aprobado';
    $pdo->beginTransaction();
    try {
        $cupon = null;
        $porcentajeCupon = 0.0;
        $envioGratisCupon = false;
        if ($codigoCupon !== null && $codigoCupon !== '') {
            $cupon = buscarCuponRuleta($pdo, (int) $usuario['id'], $codigoCupon, true);
            if (!$cupon) {
                throw new RuntimeException('El código de descuento ya no está disponible. Vuelve a la ruleta y selecciona uno vigente.');
            }
            if ($cupon['tipo_recompensa'] === 'descuento') {
                $porcentajeCupon = (float) $cupon['porcentaje_descuento'];
            } else {
                $envioGratisCupon = true;
            }
        }
        // Se vuelve a leer todo de la base de datos con las filas bloqueadas (precios y stock reales de este momento).
        $revision = resolverCarrito($pdo, $carrito, true, $porcentajeCupon, (int) $usuario['id']);
        if (!$revision['lineas']) {
            throw new RuntimeException('Tu carrito está vacío o sus productos ya no están disponibles.');
        }
        if ($revision['errores']) {
            throw new RuntimeException('Revisa tu pedido: ' . implode(' ', $revision['errores']));
        }
        $lineas  = $revision['lineas'];
        $totales = calcularTotales($lineas, $envioGratisCupon);
        // No consumir un cupón de envío en una compra que solo contiene licencias digitales.
        if ($envioGratisCupon && !$totales['requiere_envio']) {
            $cupon = null;
        }

        // Dirección de envío (solo si hay periféricos).
        $direccionId = null;
        $copiaDireccion = null;
        if ($totales['requiere_envio']) {
            if ($envio === null) {
                throw new RuntimeException('Faltan los datos de envío.');
            }
            $postal = $envio['codigo_postal'] !== '' ? $envio['codigo_postal'] : null;
            $buscar = $pdo->prepare(
                'SELECT id FROM direcciones
                 WHERE usuario_id = :u AND nombre_destinatario = :n AND telefono = :t AND direccion_linea = :l
                   AND ciudad = :c AND departamento = :d AND codigo_postal <=> :p AND pais = :pa LIMIT 1'
            );
            $buscar->execute([
                ':u' => $usuario['id'], ':n' => $envio['nombre_destinatario'], ':t' => $envio['telefono'],
                ':l' => $envio['direccion_linea'], ':c' => $envio['ciudad'], ':d' => $envio['departamento'],
                ':p' => $postal, ':pa' => $envio['pais'],
            ]);
            $direccionId = $buscar->fetchColumn();
            if ($direccionId === false) {
                $pdo->prepare(
                    'INSERT INTO direcciones (usuario_id, nombre_destinatario, telefono, direccion_linea, ciudad, departamento, codigo_postal, pais)
                     VALUES (:u, :n, :t, :l, :c, :d, :p, :pa)'
                )->execute([
                    ':u' => $usuario['id'], ':n' => $envio['nombre_destinatario'], ':t' => $envio['telefono'],
                    ':l' => $envio['direccion_linea'], ':c' => $envio['ciudad'], ':d' => $envio['departamento'],
                    ':p' => $postal, ':pa' => $envio['pais'],
                ]);
                $direccionId = $pdo->lastInsertId();
            }
            $copiaDireccion = textoDireccion($envio);
        }

        // Pedido.
        $pdo->prepare(
            'INSERT INTO pedidos (usuario_id, direccion_id, estado_pedido, estado_pago, correo_cliente, direccion_envio_copia,
                                  subtotal, descuento_total, costo_envio, total)
             VALUES (:usuario, :direccion, :estado_pedido, :estado_pago, :correo, :copia, :subtotal, :descuento, :envio, :total)'
        )->execute([
            ':usuario'       => $usuario['id'],
            ':direccion'     => $direccionId !== null ? (int) $direccionId : null,
            ':estado_pedido' => $aprobado ? 'pagado' : 'cancelado',
            ':estado_pago'   => $aprobado ? 'aprobado' : 'rechazado',
            ':correo'        => $usuario['correo'],
            ':copia'         => $copiaDireccion,
            ':subtotal'      => dosDecimales($totales['subtotal']),
            ':descuento'     => dosDecimales($totales['descuento']),
            ':envio'         => dosDecimales($totales['envio']),
            ':total'         => dosDecimales($totales['total']),
        ]);
        $pedidoId = (int) $pdo->lastInsertId();

        // Detalle: productos, cantidades y precios tal como estaban al momento de la compra.
        $insertarLinea = $pdo->prepare(
            'INSERT INTO detalle_pedido (pedido_id, producto_id, vendedor_id, nombre_producto_copia, tipo_producto_copia,
                                         precio_unitario, cantidad, porcentaje_descuento, total_linea)
             VALUES (:pedido, :producto, :vendedor, :nombre, :tipo, :precio, :cantidad, :descuento, :total)'
        );
        $descontarStock = $pdo->prepare(
            'UPDATE productos SET cantidad_disponible = cantidad_disponible - :resta
             WHERE id = :id AND cantidad_disponible >= :minimo'
        );
        $marcarAgotado = $pdo->prepare("UPDATE productos SET estado = 'agotado' WHERE id = :id AND cantidad_disponible = 0 AND estado = 'activo'");

        foreach ($lineas as $linea) {
            $insertarLinea->execute([
                ':pedido'    => $pedidoId,
                ':producto'  => $linea['id'],
                ':vendedor'  => $linea['vendedor_id'],
                ':nombre'    => $linea['nombre'],
                ':tipo'      => $linea['tipo'],
                ':precio'    => dosDecimales($linea['precio']),
                ':cantidad'  => $linea['cantidad'],
                ':descuento' => dosDecimales($linea['descuento']),
                ':total'     => dosDecimales($linea['total_linea']),
            ]);
            $detalleId = (int) $pdo->lastInsertId();

            // El pago aprobado entrega automáticamente una licencia ficticia por unidad.
            // Su asignación y la notificación nueva se guardan en esta misma transacción.
            if ($aprobado && $linea['tipo'] === 'licencia_digital') {
                asignarLicenciasDigitales(
                    $pdo,
                    $detalleId,
                    (int) $linea['id'],
                    (int) $usuario['id'],
                    (int) $linea['cantidad']
                );
                $pdo->prepare(
                    "UPDATE detalle_pedido
                     SET estado_entrega = 'canjeado', procesado_en = NOW()
                     WHERE id = :id"
                )->execute([':id' => $detalleId]);
                acreditarPuntosDetalle($pdo, $detalleId);
            }

            // El stock solo baja si el pago fue aprobado.
            if ($aprobado) {
                $descontarStock->execute([':resta' => $linea['cantidad'], ':id' => $linea['id'], ':minimo' => $linea['cantidad']]);
                if ($descontarStock->rowCount() !== 1) {
                    throw new RuntimeException('Las existencias de ' . $linea['nombre'] . ' cambiaron. Vuelve a intentarlo.');
                }
                $marcarAgotado->execute([':id' => $linea['id']]);
            }
        }

        // Resultado de la transacción ficticia.
        $referencia = 'SIM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare(
            'INSERT INTO pagos_simulados (pedido_id, estado, codigo_referencia, monto) VALUES (:pedido, :estado, :referencia, :monto)'
        )->execute([
            ':pedido'     => $pedidoId,
            ':estado'     => $aprobado ? 'aprobado' : 'rechazado',
            ':referencia' => $referencia,
            ':monto'      => dosDecimales($totales['total']),
        ]);

        // El código se consume solo cuando el pago ficticio se aprueba. Si se rechaza,
        // permanece disponible para una nueva compra.
        if ($aprobado && $cupon) {
            $marcarCupon = $pdo->prepare("UPDATE canjes_recompensas SET estado = 'canjeado', canjeado_en = NOW() WHERE id = :id AND estado = 'disponible'");
            $marcarCupon->execute([':id' => $cupon['id']]);
            if ($marcarCupon->rowCount() !== 1) {
                throw new RuntimeException('El código de descuento ya fue usado. Vuelve a la ruleta para elegir otro.');
            }
        }

        // Si el pedido solo contenía licencias, la entrega digital quedó completa al asignarlas.
        if ($aprobado) {
            $pendientes = $pdo->prepare("SELECT COUNT(*) FROM detalle_pedido WHERE pedido_id = :pedido AND estado_entrega = 'pendiente'");
            $pendientes->execute([':pedido' => $pedidoId]);
            if ((int) $pendientes->fetchColumn() === 0) {
                $pdo->prepare("UPDATE pedidos SET estado_pedido = 'canjeado' WHERE id = :pedido")
                    ->execute([':pedido' => $pedidoId]);
            }
        }

        $pdo->commit();
        return ['id' => $pedidoId, 'aprobado' => $aprobado, 'cupon_aplicado' => $cupon !== null];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
