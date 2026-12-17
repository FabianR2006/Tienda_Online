<?php
// Códigos de licencia digital comprados por la cuenta actual.
require_once __DIR__ . '/../includes/acceso.php';

$usuario = exigirRol(...ROLES_COMPRADORES);
$licencias = [];
$errorDatos = false;

try {
    $consulta = conectar()->prepare(
        "SELECT l.id, l.codigo_licencia, l.estado, d.nombre_producto_copia,
                p.id AS pedido_id, p.creado_en AS fecha_compra
         FROM codigos_licencia_digital l
         INNER JOIN detalle_pedido d ON d.id = l.detalle_pedido_id
         INNER JOIN pedidos p ON p.id = d.pedido_id
         WHERE l.usuario_asignado_id = :usuario AND p.usuario_id = :usuario_pedido
           AND p.estado_pago = 'aprobado'
           AND d.procesado_en <= DATE_SUB(NOW(), INTERVAL 5 SECOND)
         ORDER BY l.id DESC"
    );
    $consulta->execute([':usuario' => $usuario['id'], ':usuario_pedido' => $usuario['id']]);
    $licencias = $consulta->fetchAll();
} catch (PDOException $ex) {
    error_log('PixelLoot mis licencias: ' . $ex->getMessage());
    $errorDatos = true;
}

abrirPaginaAuth('Mis licencias', true, ['assets/copiar.js']);
?>
    <div class="eyebrow">TUS COMPRAS DIGITALES</div>
    <h1>Mis <span>licencias</span></h1>
    <p class="auth-lead">Los códigos se generan al aprobar el pago. Aquí puedes consultar todas las licencias que has comprado.</p>

    <section class="account-section">
        <h2>Licencias compradas</h2>
        <?php if ($errorDatos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus licencias en este momento. Inténtalo de nuevo más tarde.</div>
        <?php elseif (!$licencias): ?>
            <div class="empty-state">Todavía no tienes licencias digitales disponibles. Después de una compra aprobada, pueden tardar unos segundos en aparecer.</div>
            <div class="auth-actions auth-actions--top"><a class="primary-button" href="index.php#catalogo">Ir al catálogo</a></div>
        <?php else: ?>
            <div class="roulette-codes-list">
                <?php foreach ($licencias as $licencia): ?>
                    <article class="roulette-code-card" id="licencia-<?= (int) $licencia['id'] ?>">
                        <div>
                            <strong><?= e($licencia['nombre_producto_copia']) ?></strong>
                            <small>Pedido #<?= (int) $licencia['pedido_id'] ?> · Compra: <?= e(date('d/m/Y H:i', strtotime($licencia['fecha_compra']))) ?></small>
                        </div>
                        <div class="roulette-code-value">
                            <code><?= e($licencia['codigo_licencia']) ?></code>
                            <button type="button" class="copy-button" data-copiar="<?= e($licencia['codigo_licencia']) ?>" title="Copiar el código de <?= e($licencia['nombre_producto_copia']) ?>" aria-live="polite">Copiar código</button>
                        </div>
                        <small>Estado: <?= $licencia['estado'] === 'asignada' ? 'Asignada' : e(ucfirst($licencia['estado'])) ?></small>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="auth-actions">
        <a class="secondary-button" href="mis_pedidos.php"><?= e(etiquetaCompras($usuario['rol'])) ?></a>
        <?php if (in_array($usuario['rol'], ['vendedor', 'admin'], true)): ?><a class="secondary-button" href="vendedor.php">Panel de vendedor</a><?php endif; ?>
        <?php if ($usuario['rol'] === 'admin'): ?><a class="secondary-button" href="admin.php">Panel de administrador</a><?php endif; ?>
        <?php formularioCerrarSesion(); ?>
    </div>
<?php
cerrarPaginaAuth();
