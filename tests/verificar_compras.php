<?php

// Verificacion automatica de la compra simulada con cuentas de CLIENTE y de VENDEDOR.
//
// Uso (con MySQL encendido en XAMPP), desde la carpeta del proyecto:
//     C:\xampp\php\php.exe tests\verificar_compras.php
//
// Crea datos temporales (usuarios "verif_...@pixelloot.test" y productos "Verif ..."), prueba una
// compra aprobada y una rechazada con cada tipo de cuenta y, al final, BORRA todo lo que creo.
// No toca tus productos ni tus cuentas reales.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ejecuta este script desde la linea de comandos.');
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
    echo ($ok ? '  [OK]     ' : '  [FALLO]  ') . $descripcion . (!$ok && $detalle !== '' ? '  -> ' . $detalle : '') . PHP_EOL;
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
    $pdo->prepare('INSERT INTO usuarios (nombres, apellidos, correo, hash_contrasena, rol) VALUES (:n, :a, :c, :h, :r)')
        ->execute([':n' => 'Verif', ':a' => ucfirst($etiqueta), ':c' => $correo, ':h' => password_hash('Prueba123', PASSWORD_DEFAULT), ':r' => $rol]);
    return ['id' => (int) $pdo->lastInsertId(), 'nombres' => 'Verif', 'apellidos' => ucfirst($etiqueta), 'correo' => $correo, 'rol' => $rol];
}

function crearProducto(PDO $pdo, int $vendedorId, int $categoriaId, string $nombre, string $slug, string $tipo, float $precio, int $stock): int
{
    $pdo->prepare(
        "INSERT INTO productos (vendedor_id, categoria_id, nombre, slug, descripcion, tipo_producto, precio, precio_original,
                                porcentaje_descuento, cantidad_disponible, estado)
         VALUES (:vendedor, :categoria, :nombre, :slug, 'Producto temporal de verificacion', :tipo, :precio, :original, 0, :stock, 'activo')"
    )->execute([
        ':vendedor' => $vendedorId, ':categoria' => $categoriaId, ':nombre' => $nombre, ':slug' => $slug,
        ':tipo' => $tipo, ':precio' => number_format($precio, 2, '.', ''), ':original' => number_format($precio, 2, '.', ''), ':stock' => $stock,
    ]);
    return (int) $pdo->lastInsertId();
}

function stockDe(PDO $pdo, int $productoId): int
{
    return (int) obtenerValor($pdo, 'SELECT cantidad_disponible FROM productos WHERE id = :id', [':id' => $productoId]);
}

function pedidosDe(PDO $pdo, int $usuarioId): int
{
    return (int) obtenerValor($pdo, 'SELECT COUNT(*) FROM pedidos WHERE usuario_id = :u', [':u' => $usuarioId]);
}

function limpiar(PDO $pdo, array $usuarios, array $productos): void
{
    echo PHP_EOL . 'Limpiando los datos de prueba...' . PHP_EOL;
    try {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($usuarios) {
            $marcas = implode(',', array_fill(0, count($usuarios), '?'));
            $pdo->prepare("DELETE FROM movimientos_puntos WHERE usuario_id IN ($marcas)")->execute($usuarios);
            $pdo->prepare("DELETE FROM pedidos WHERE usuario_id IN ($marcas)")->execute($usuarios);   // borra en cascada detalle_pedido y pagos_simulados
        }
        if ($productos) {
            $marcas = implode(',', array_fill(0, count($productos), '?'));
            $pdo->prepare("DELETE FROM productos WHERE id IN ($marcas)")->execute($productos);
        }
        if ($usuarios) {
            $marcas = implode(',', array_fill(0, count($usuarios), '?'));
            $pdo->prepare("DELETE FROM usuarios WHERE id IN ($marcas)")->execute($usuarios);          // borra en cascada las direcciones
        }
        echo 'Listo: no quedan datos de prueba.' . PHP_EOL;
    } catch (Throwable $error) {
        echo 'No se pudo limpiar todo: ' . $error->getMessage() . PHP_EOL;
        echo 'Puedes borrar a mano los usuarios con correo verif_*@pixelloot.test y los productos "Verif ...".' . PHP_EOL;
    }
}

$pdo = conectar();
$sufijo = date('His') . bin2hex(random_bytes(2));
$usuariosCreados = [];
$productosCreados = [];

try {
    $categoriaId = (int) obtenerValor($pdo, 'SELECT id FROM categorias ORDER BY id LIMIT 1');
    if ($categoriaId < 1) {
        throw new RuntimeException('No hay categorias en la base de datos. Importa database/schema.sql primero.');
    }

    $duenio     = crearUsuario($pdo, 'vendedor', 'duenio', $sufijo);              // vende los productos de prueba
    $cliente    = crearUsuario($pdo, 'cliente', 'cliente', $sufijo);
    $vendComp   = crearUsuario($pdo, 'vendedor', 'vendedor_comprador', $sufijo);  // vendedor que compra con su cuenta
    $usuariosCreados = [$duenio['id'], $cliente['id'], $vendComp['id']];

    $pFisico = crearProducto($pdo, $duenio['id'], $categoriaId, 'Verif periferico', 'verif-periferico-' . $sufijo, 'periferico', 100000, 10);
    $pUltimo = crearProducto($pdo, $duenio['id'], $categoriaId, 'Verif ultima unidad', 'verif-ultima-' . $sufijo, 'licencia_digital', 50000, 1);
    $pPropio = crearProducto($pdo, $vendComp['id'], $categoriaId, 'Verif producto propio', 'verif-propio-' . $sufijo, 'licencia_digital', 30000, 5);
    $productosCreados = [$pFisico, $pUltimo, $pPropio];

    $envio = [
        'nombre_destinatario' => 'Verif Prueba', 'telefono' => '3001234567', 'direccion_linea' => 'Calle 1 # 2-3',
        'ciudad' => 'Cali', 'departamento' => 'Valle del Cauca', 'codigo_postal' => '', 'pais' => 'Colombia',
    ];

    foreach ([['CLIENTE', $cliente], ['VENDEDOR comprando con su cuenta', $vendComp]] as [$titulo, $comprador]) {
        echo PHP_EOL . '== Comprador: ' . $titulo . ' ==' . PHP_EOL;
        $stockAntes = stockDe($pdo, $pFisico);
        $pedidosAntes = pedidosDe($pdo, $comprador['id']);

        // 1) Pago aprobado: 2 unidades de $100.000 + envio de $12.000.
        $aprobado = registrarPedido($pdo, $comprador, [$pFisico => 2], $envio, 'aprobado');
        $pedido  = obtenerFila($pdo, 'SELECT * FROM pedidos WHERE id = :id', [':id' => $aprobado['id']]);
        $detalle = obtenerFila($pdo, 'SELECT * FROM detalle_pedido WHERE pedido_id = :id', [':id' => $aprobado['id']]);
        $pago    = obtenerFila($pdo, 'SELECT * FROM pagos_simulados WHERE pedido_id = :id', [':id' => $aprobado['id']]);
        $stockTras = stockDe($pdo, $pFisico);

        comprobar(
            'Pago aprobado: el pedido queda registrado como pagado y a nombre del comprador',
            $aprobado['aprobado'] === true && $pedido !== null && $pedido['estado_pedido'] === 'pagado'
            && $pedido['estado_pago'] === 'aprobado' && (int) $pedido['usuario_id'] === $comprador['id']
        );
        comprobar(
            'El detalle guarda producto, cantidad y precio al momento de la compra',
            $detalle !== null && (int) $detalle['cantidad'] === 2 && iguales((float) $detalle['precio_unitario'], 100000)
            && iguales((float) $detalle['total_linea'], 200000) && (int) $detalle['vendedor_id'] === $duenio['id']
        );
        comprobar(
            'El total es 200.000 + 12.000 de envio',
            $pedido !== null && iguales((float) $pedido['total'], 212000) && iguales((float) $pedido['costo_envio'], (float) ENVIO_COSTO)
        );
        comprobar(
            'El pago simulado queda aprobado, con referencia y monto',
            $pago !== null && $pago['estado'] === 'aprobado' && strpos((string) $pago['codigo_referencia'], 'SIM-') === 0 && iguales((float) $pago['monto'], 212000)
        );
        comprobar('Las existencias bajan de ' . $stockAntes . ' a ' . ($stockAntes - 2), $stockTras === $stockAntes - 2, 'quedaron ' . $stockTras);
        comprobar('Se guarda la direccion de envio', $pedido !== null && $pedido['direccion_id'] !== null && $pedido['direccion_envio_copia'] !== null);

        // 2) Pago rechazado: no debe descontar existencias.
        $rechazado = registrarPedido($pdo, $comprador, [$pFisico => 1], $envio, 'rechazado');
        $pedidoR = obtenerFila($pdo, 'SELECT * FROM pedidos WHERE id = :id', [':id' => $rechazado['id']]);
        $pagoR   = obtenerFila($pdo, 'SELECT * FROM pagos_simulados WHERE pedido_id = :id', [':id' => $rechazado['id']]);
        comprobar(
            'Pago rechazado: el pedido queda cancelado y el pago rechazado',
            $rechazado['aprobado'] === false && $pedidoR !== null && $pedidoR['estado_pedido'] === 'cancelado'
            && $pedidoR['estado_pago'] === 'rechazado' && $pagoR !== null && $pagoR['estado'] === 'rechazado'
        );
        comprobar('Pago rechazado: NO descuenta existencias', stockDe($pdo, $pFisico) === $stockTras, 'quedaron ' . stockDe($pdo, $pFisico));

        // 3) Mas unidades de las que hay: debe fallar sin crear nada.
        $pedidosMedio = pedidosDe($pdo, $comprador['id']);
        $fallo = false;
        try {
            registrarPedido($pdo, $comprador, [$pFisico => 999], $envio, 'aprobado');
        } catch (RuntimeException $ex) {
            $fallo = true;
        }
        comprobar(
            'Pedir mas unidades de las disponibles se rechaza y no crea pedido ni cambia el stock',
            $fallo && pedidosDe($pdo, $comprador['id']) === $pedidosMedio && stockDe($pdo, $pFisico) === $stockTras
        );
        comprobar('En total se registraron 2 pedidos nuevos (aprobado y rechazado)', $pedidosMedio === $pedidosAntes + 2);

        // 4) Puntos: solo despues de entregar el artículo, sin sumar el costo del envío.
        comprobar('Antes de la entrega no hay puntos', saldoPuntos($pdo, $comprador['id']) === 0);
        comprobar(
            'Un pedido con pago rechazado nunca da puntos',
            acreditarPuntosPedido($pdo, $rechazado['id']) === 0 && saldoPuntos($pdo, $comprador['id']) === 0
        );
        // Misma operacion que hace public/entrega.php cuando el vendedor dueno del producto marca la entrega.
        $pdo->prepare("UPDATE detalle_pedido SET estado_entrega = 'entregado', procesado_en = NOW() WHERE pedido_id = :id")
            ->execute([':id' => $aprobado['id']]);
        $pdo->prepare("UPDATE pedidos SET estado_pedido = 'entregado' WHERE id = :id")->execute([':id' => $aprobado['id']]);
        $puntos = acreditarPuntosPedido($pdo, $aprobado['id']);
        comprobar(
            'Tras la entrega, el comprador recibe 1 punto por cada $1.000 del valor de los artículos (200 puntos)',
            $puntos === 200 && saldoPuntos($pdo, $comprador['id']) === 200,
            'recibio ' . $puntos
        );
        comprobar(
            'Acreditar dos veces el mismo pedido no duplica los puntos',
            acreditarPuntosPedido($pdo, $aprobado['id']) === 0 && saldoPuntos($pdo, $comprador['id']) === 200
        );
    }

    echo PHP_EOL . '== Reglas propias del vendedor ==' . PHP_EOL;
    comprobar('El vendedor dueno de los productos no recibe puntos por sus ventas', saldoPuntos($pdo, $duenio['id']) === 0);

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
    comprobar('Un vendedor no puede comprar sus propios productos', $fallo && strpos($mensaje, 'propio') !== false, $mensaje);
    comprobar('...y no se crea el pedido ni baja el stock', pedidosDe($pdo, $vendComp['id']) === $pedidosAntes && stockDe($pdo, $pPropio) === $stockPropio);

    echo PHP_EOL . '== Ultima unidad ==' . PHP_EOL;
    registrarPedido($pdo, $cliente, [$pUltimo => 1], null, 'aprobado');
    $estadoUltimo = obtenerValor($pdo, 'SELECT estado FROM productos WHERE id = :id', [':id' => $pUltimo]);
    comprobar('Comprar la ultima unidad deja el producto en cero y agotado', stockDe($pdo, $pUltimo) === 0 && $estadoUltimo === 'agotado');
    $fallo = false;
    try {
        registrarPedido($pdo, $vendComp, [$pUltimo => 1], null, 'aprobado');
    } catch (RuntimeException $ex) {
        $fallo = true;
    }
    comprobar('Un producto agotado ya no se puede comprar con ninguna cuenta', $fallo);
} catch (Throwable $error) {
    $resumen['fallos']++;
    echo PHP_EOL . '[ERROR] ' . $error->getMessage() . PHP_EOL;
} finally {
    limpiar($pdo, $usuariosCreados, $productosCreados);
}

echo PHP_EOL . 'RESULTADO: ' . $resumen['pruebas'] . ' comprobaciones, ' . $resumen['fallos'] . ' fallos.' . PHP_EOL;
exit($resumen['fallos'] > 0 ? 1 : 0);
