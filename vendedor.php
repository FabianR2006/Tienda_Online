<?php
// Panel de vendedor: solo para cuentas con rol "vendedor".
require_once __DIR__ . '/includes/acceso.php';

$usuario = exigirRol('vendedor');

const ESTADOS_PRODUCTO = ['borrador' => 'Borrador', 'activo' => 'Activo', 'agotado' => 'Agotado', 'inactivo' => 'Inactivo'];

$productos = [];
$errorDatos = false;
try {
    // Solo se listan los productos de ESTE vendedor.
    $consulta = conectar()->prepare(
        'SELECT nombre, precio, cantidad_disponible, estado FROM productos WHERE vendedor_id = :id ORDER BY creado_en DESC'
    );
    $consulta->execute([':id' => $usuario['id']]);
    $productos = $consulta->fetchAll();
} catch (PDOException $ex) {
    error_log('PixelLoot vendedor: ' . $ex->getMessage());
    $errorDatos = true;
}

abrirPaginaAuth('Panel de vendedor', true);
?>
    <div class="eyebrow">ZONA DE VENDEDORES</div>
    <h1>Panel de <span>vendedor</span></h1>
    <p class="auth-lead">Hola, <b><?= e($usuario['nombres']) ?></b>. Aquí verás los productos que publiques en la tienda.</p>

    <section class="account-section">
        <h2>Mis productos</h2>
        <?php if ($errorDatos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus productos en este momento.</div>
        <?php elseif (!$productos): ?>
            <div class="empty-state">Aún no tienes productos publicados. La publicación de productos estará disponible más adelante.</div>
        <?php else: ?>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Producto</th><th>Precio</th><th>Unidades</th><th>Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($productos as $p): ?>
                        <tr>
                            <td><?= e($p['nombre']) ?></td>
                            <td>$<?= e(number_format((float) $p['precio'], 0, ',', '.')) ?></td>
                            <td><?= (int) $p['cantidad_disponible'] ?></td>
                            <td><?= e(ESTADOS_PRODUCTO[$p['estado']] ?? $p['estado']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="auth-actions">
        <a class="secondary-button" href="perfil.php">Mi perfil</a>
        <?php formularioCerrarSesion(); ?>
    </div>
<?php
cerrarPaginaAuth();
