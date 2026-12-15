<?php

// Verificación automática de la compra simulada para clientes y vendedores.
//
// Uso con Docker:
//   docker compose exec web php tests/verificar_compras.php
//
// Uso con XAMPP, desde la carpeta del proyecto:
//   C:\xampp\php\php.exe tests\verificar_compras.php
//
// Crea datos temporales y los elimina al terminar.
// No debe tocar productos ni cuentas reales.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ejecuta este script desde la línea de comandos.');
}

require_once __DIR__ . '/../includes/checkout.php';
require_once __DIR__ . '/../includes/puntos.php';

$resumen = ['pruebas' => 0, 'fallos' => 0];

function comprobar(string $descripcion, bool $ok, string $detalle = ''): void
{
    global $resumen;
    $resumen['pruebas']++;
    if (!$ok) {
        $resumen['fallos']++;
    }
    echo ($ok ? '  [OK]     ' : '  [FALLO]  ') . $descripcion
        . (!$ok && $detalle !== '' ? '  -> ' . $detalle : '') . PHP_EOL;
}

function obtenerValor(PDO $pdo, string $sql, array $params = [])
{
    $consulta = $pdo->prepare($sql);
    $consulta->execute($params);
    return $consulta->fetchColumn();
}

function obtenerFila(PDO $pdo, string $sql, array $params = []): ?array
{
    $consulta = $pdo->prepare($sql);
    $consulta->execute($params);
    $fila = $consulta->fetch();
    return $fila === false ? null : $fila;
}

function iguales(float $a, float $b): bool
{
    return abs($a - $b) < 0.01;
}

function crearUsuario(PDO $pdo, string $rol, string $etiqueta, string $sufijo): array
{
    $correo = 'verif_' . $etiqueta . '_' . $sufijo . '@pixelloot.test';
    $pdo->prepare(
        'INSERT INTO usuarios (nombres, apellidos, correo, hash_contrasena, rol)
         VALUES (:n, :a, :c, :h, :r)'
    )->execute([
        ':n' => 'Verif',
        ':a' => ucfirst($etiqueta),
        ':c' => $correo,
        ':h' => password_hash('Prueba123', PASSWORD_DEFAULT),
        ':r' => $rol,
    ]);

    return [
        'id' => (int) $pdo->lastInsertId(),
        'nombres' => 'Verif',
        'apellidos' => ucfirst($etiqueta),
        'correo' => $correo,
        'rol' => $rol,
    ];
}

function crearProducto(
    PDO $pdo,
    int $vendedorId,
    int $categoriaId,
    string $nombre,
    string $slug,
    string $tipo,
    float $precio,
    int $stock
): int {
    $pdo->prepare(
        "INSERT INTO productos (
            vendedor_id, categoria_id, nombre, slug, descripcion, tipo_producto, precio,
            precio_original, porcentaje_descuento, cantidad_disponible, estado
        ) VALUES (
            :vendedor, :categoria, :nombre, :slug, 'Producto temporal de verificación',
            :tipo, :precio, :original, 0, :stock, 'activo'
        )"
    )->execute([
        ':vendedor' => $vendedorId,
        ':categoria' => $categoriaId,
        ':nombre' => $nombre,
        ':slug' => $slug,
        ':tipo' => $tipo,
        ':precio' => number_format($precio, 2, '.', ''),
        ':original' => number_format($precio, 2, '.', ''),
        ':stock' => $stock,
    ]);

    return (int) $pdo->lastInsertId();
}

function stockDe(PDO $pdo, int $productoId): int
{
    return (int) obtenerValor(
        $pdo,
        'SELECT cantidad_disponible FROM productos WHERE id = :id',
        [':id' => $productoId]
    );
}

function pedidosDe(PDO $pdo, int $usuarioId): int
{
    return (int) obtenerValor(
        $pdo,
        'SELECT COUNT(*) FROM pedidos WHERE usuario_id = :u',
        [':u' => $usuarioId]
    );
}

function limpiar(PDO $pdo, array $usuarios, array $productos): void
{
    global $resumen;

    echo PHP_EOL . 'Limpiando los datos de prueba...' . PHP_EOL;

    try {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($usuarios) {
            $marcas = implode(',', array_fill(0, count($usuarios), '?'));
            $pdo->prepare(
                "DELETE FROM movimientos_puntos WHERE usuario_id IN ($marcas)"
            )->execute($usuarios);
            $pdo->prepare(
                "DELETE FROM pedidos WHERE usuario_id IN ($marcas)"
            )->execute($usuarios);
        }

        if ($productos) {
            $marcas = implode(',', array_fill(0, count($productos), '?'));
            $pdo->prepare(
                "DELETE FROM codigos_licencia_digital WHERE producto_id IN ($marcas)"
            )->execute($productos);
            $pdo->prepare(
                "DELETE FROM productos WHERE id IN ($marcas)"
            )->execute($productos);
        }

        if ($usuarios) {
            $marcas = implode(',', array_fill(0, count($usuarios), '?'));
            $pdo->prepare(
                "DELETE FROM usuarios WHERE id IN ($marcas)"
            )->execute($usuarios);
        }

        echo 'Listo: no quedan datos de prueba.' . PHP_EOL;
    } catch (Throwable $error) {
        $resumen['fallos']++;
        echo 'No se pudo limpiar todo: ' . $error->getMessage() . PHP_EOL;
        echo 'Puedes borrar a mano los usuarios con correo verif_*@pixelloot.test '
            . 'y los productos "Verif ...".' . PHP_EOL;
    }
}

$pdo = conectar();
$sufijo = date('His') . bin2hex(random_bytes(2));
$usuariosCreados = [];
$productosCreados = [];

try {
    $categoriaId = (int) obtenerValor(
        $pdo,
        'SELECT id FROM categorias ORDER BY id LIMIT 1'
    );

    if ($categoriaId < 1) {
        throw new RuntimeException(
            'No hay categorías en la base de datos. Importa database/schema.sql primero.'
        );
    }

    $duenio = crearUsuario($pdo, 'vendedor', 'duenio', $sufijo);
    $cliente = crearUsuario($pdo, 'cliente', 'cliente', $sufijo);
    $vendComp = crearUsuario($pdo, 'vendedor', 'vendedor_comprador', $sufijo);
    $usuariosCreados = [$duenio['id'], $cliente['id'], $vendComp['id']];

    $pFisico = crearProducto(
        $pdo,
        $duenio['id'],
        $categoriaId,
        'Verif periferico',
        'verif-periferico-' . $sufijo,
        'periferico',
        100000,
        10
    );
    $pUltimo = crearProducto(
        $pdo,
        $duenio['id'],
        $categoriaId,
        'Verif ultima unidad',
        'verif-ultima-' . $sufijo,
        'licencia_digital',
        50000,
        1
    );
    $pPropio = crearProducto(
        $pdo,
        $vendComp['id'],
        $categoriaId,
        'Verif producto propio',
        'verif-propio-' . $sufijo,
        'licencia_digital',
        30000,
        5
    );
    $productosCreados = [$pFisico, $pUltimo, $pPropio];

    $envio = [
        'nombre_destinatario' => 'Verif Prueba',
        'telefono' => '3001234567',
        'direccion_linea' => 'Calle 1 # 2-3',
        'ciudad' => 'Cali',
        'departamento' => 'Valle del Cauca',
        'codigo_postal' => '',
        'pais' => 'Colombia',
    ];

    foreach (
        [['CLIENTE', $cliente], ['VENDEDOR comprando con su cuenta', $vendComp]]
        as [$titulo, $comprador]
    ) {
        echo PHP_EOL . '== Comprador: ' . $titulo . ' ==' . PHP_EOL;
        $stockAntes = stockDe($pdo, $pFisico);
        $pedidosAntes = pedidosDe($pdo, $comprador['id']);

        // Pago aprobado: dos unidades de $100.000 más $12.000 de envío.
        $aprobado = registrarPedido($pdo, $comprador, [$pFisico => 2], $envio, 'aprobado');
        $pedido = obtenerFila(
            $pdo,
            'SELECT * FROM pedidos WHERE id = :id',
            [':id' => $aprobado['id']]
        );
        $detalle = obtenerFila(
            $pdo,
            'SELECT * FROM detalle_pedido WHERE pedido_id = :id',
            [':id' => $aprobado['id']]
        );
        $pago = obtenerFila(
            $pdo,
            'SELECT * FROM pagos_simulados WHERE pedido_id = :id',
            [':id' => $aprobado['id']]
        );
        $stockTras = stockDe($pdo, $pFisico);

        comprobar(
            'Pago aprobado: pedido pagado y a nombre del comprador',
            $aprobado['aprobado'] === true
                && $pedido !== null
                && $pedido['estado_pedido'] === 'pagado'
                && $pedido['estado_pago'] === 'aprobado'
                && (int) $pedido['usuario_id'] === $comprador['id']
        );
        comprobar(
            'El detalle guarda producto, cantidad y precio de compra',
            $detalle !== null
                && (int) $detalle['cantidad'] === 2
                && iguales((float) $detalle['precio_unitario'], 100000)
                && iguales((float) $detalle['total_linea'], 200000)
                && (int) $detalle['vendedor_id'] === $duenio['id']
        );
        comprobar(
            'El total es 200.000 más 12.000 de envío',
            $pedido !== null
                && iguales((float) $pedido['total'], 212000)
                && iguales((float) $pedido['costo_envio'], (float) ENVIO_COSTO)
        );
        comprobar(
            'El pago simulado queda aprobado, con referencia y monto',
            $pago !== null
                && $pago['estado'] === 'aprobado'
                && strpos((string) $pago['codigo_referencia'], 'SIM-') === 0
                && iguales((float) $pago['monto'], 212000)
        );
        comprobar(
            'Las existencias bajan de ' . $stockAntes . ' a ' . ($stockAntes - 2),
            $stockTras === $stockAntes - 2,
            'quedaron ' . $stockTras
        );
        comprobar(
            'Se guarda la dirección de envío',
            $pedido !== null
                && $pedido['direccion_id'] !== null
                && $pedido['direccion_envio_copia'] !== null
        );

        // Pago rechazado: no debe descontar existencias.
        $rechazado = registrarPedido($pdo, $comprador, [$pFisico => 1], $envio, 'rechazado');
        $pedidoR = obtenerFila(
            $pdo,
            'SELECT * FROM pedidos WHERE id = :id',
            [':id' => $rechazado['id']]
        );
        $pagoR = obtenerFila(
            $pdo,
            'SELECT * FROM pagos_simulados WHERE pedido_id = :id',
            [':id' => $rechazado['id']]
        );
        comprobar(
            'Pago rechazado: pedido cancelado y pago rechazado',
            $rechazado['aprobado'] === false
                && $pedidoR !== null
                && $pedidoR['estado_pedido'] === 'cancelado'
                && $pedidoR['estado_pago'] === 'rechazado'
                && $pagoR !== null
                && $pagoR['estado'] === 'rechazado'
        );
        comprobar(
            'Pago rechazado: no descuenta existencias',
            stockDe($pdo, $pFisico) === $stockTras,
            'quedaron ' . stockDe($pdo, $pFisico)
        );

        // Más unidades de las disponibles: debe fallar sin crear pedido.
        $pedidosMedio = pedidosDe($pdo, $comprador['id']);
        $fallo = false;

        try {
            registrarPedido($pdo, $comprador, [$pFisico => 999], $envio, 'aprobado');
        } catch (RuntimeException $ex) {
            $fallo = true;
        }

        comprobar(
            'Pedir unidades de más se rechaza sin crear pedido ni cambiar stock',
            $fallo
                && pedidosDe($pdo, $comprador['id']) === $pedidosMedio
                && stockDe($pdo, $pFisico) === $stockTras
        );
        comprobar(
            'Se registran dos pedidos nuevos: aprobado y rechazado',
            $pedidosMedio === $pedidosAntes + 2
        );

        // Los puntos se acreditan al entregar, sin sumar el costo del envío.
        comprobar(
            'Antes de la entrega no hay puntos',
            saldoPuntos($pdo, $comprador['id']) === 0
        );
        comprobar(
            'Un pago rechazado no da puntos',
            acreditarPuntosPedido($pdo, $rechazado['id']) === 0
                && saldoPuntos($pdo, $comprador['id']) === 0
        );

        // Simula la operación de public/entrega.php.
        $pdo->prepare(
            "UPDATE detalle_pedido
             SET estado_entrega = 'entregado', procesado_en = NOW()
             WHERE pedido_id = :id"
        )->execute([':id' => $aprobado['id']]);
        $pdo->prepare(
            "UPDATE pedidos SET estado_pedido = 'entregado' WHERE id = :id"
        )->execute([':id' => $aprobado['id']]);

        $puntos = acreditarPuntosPedido($pdo, $aprobado['id']);
        comprobar(
            'Tras la entrega se reciben 200 puntos por los artículos',
            $puntos === 200 && saldoPuntos($pdo, $comprador['id']) === 200,
            'recibió ' . $puntos
        );
        comprobar(
            'Acreditar puntos otra vez no los duplica',
            acreditarPuntosPedido($pdo, $aprobado['id']) === 0
                && saldoPuntos($pdo, $comprador['id']) === 200
        );
    }

    echo PHP_EOL . '== Reglas propias del vendedor ==' . PHP_EOL;
    comprobar(
        'El vendedor no recibe puntos por sus ventas',
        saldoPuntos($pdo, $duenio['id']) === 0
    );

    $pedidosAntes = pedidosDe($pdo, $vendComp['id']);
    $stockPropio = stockDe($pdo, $pPropio);
    $mensaje = '';
    $fallo = false;

    try {
        registrarPedido($pdo, $vendComp, [$pPropio => 1], null, 'aprobado');
    } catch (RuntimeException $ex) {
        $fallo = true;
        $mensaje = $ex->getMessage();
    }

    comprobar(
        'Un vendedor no puede comprar sus propios productos',
        $fallo && strpos($mensaje, 'propio') !== false,
        $mensaje
    );
    comprobar(
        'La compra propia no crea pedido ni descuenta stock',
        pedidosDe($pdo, $vendComp['id']) === $pedidosAntes
            && stockDe($pdo, $pPropio) === $stockPropio
    );

    echo PHP_EOL . '== Última unidad ==' . PHP_EOL;
    registrarPedido($pdo, $cliente, [$pUltimo => 1], null, 'aprobado');
    $estadoUltimo = obtenerValor(
        $pdo,
        'SELECT estado FROM productos WHERE id = :id',
        [':id' => $pUltimo]
    );
    comprobar(
        'Comprar la última unidad deja el producto agotado',
        stockDe($pdo, $pUltimo) === 0 && $estadoUltimo === 'agotado'
    );

    $fallo = false;
    try {
        registrarPedido($pdo, $vendComp, [$pUltimo => 1], null, 'aprobado');
    } catch (RuntimeException $ex) {
        $fallo = true;
    }
    comprobar('Un producto agotado ya no se puede comprar', $fallo);
} catch (Throwable $error) {
    $resumen['fallos']++;
    echo PHP_EOL . '[ERROR] ' . $error->getMessage() . PHP_EOL;
} finally {
    limpiar($pdo, $usuariosCreados, $productosCreados);
}

echo PHP_EOL . 'RESULTADO: ' . $resumen['pruebas'] . ' comprobaciones, '
    . $resumen['fallos'] . ' fallos.' . PHP_EOL;
exit($resumen['fallos'] > 0 ? 1 : 0);
