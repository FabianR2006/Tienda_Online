<?php
// Aplica actualizaciones incrementales de forma automática y segura.
// El esquema inicial (database/schema.sql) sigue siendo necesario en una base vacía.
function pixellootActualizarEsquema(PDO $pdo): void
{
    static $actualizado = false;
    if ($actualizado) return;

    $tablas = ['productos','detalle_pedido','movimientos_puntos','codigos_licencia_digital','usuarios','pedidos'];
    $leerEstado = static function () use ($pdo): array {
        $schema = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $tablas = ['productos','detalle_pedido','movimientos_puntos','codigos_licencia_digital','usuarios','pedidos','favoritos_usuario','opiniones_producto','reembolsos_pedido','moderaciones_productos'];
        $marcas = implode(',', array_fill(0, count($tablas), '?'));
        $q = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ($marcas)");
        $q->execute(array_merge([$schema], $tablas));
        $columnas = [];
        foreach ($q->fetchAll() as $fila) $columnas[$fila['TABLE_NAME']][$fila['COLUMN_NAME']] = true;
        $q = $pdo->prepare("SELECT TABLE_NAME, INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ($marcas)");
        $q->execute(array_merge([$schema], $tablas));
        $indices = [];
        foreach ($q->fetchAll() as $fila) $indices[$fila['TABLE_NAME']][$fila['INDEX_NAME']] = true;
        $q = $pdo->prepare("SELECT TABLE_NAME, CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME IN ($marcas) AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
        $q->execute(array_merge([$schema], $tablas));
        $relaciones = [];
        foreach ($q->fetchAll() as $fila) $relaciones[$fila['TABLE_NAME']][$fila['CONSTRAINT_NAME']] = true;
        return [$columnas, $indices, $relaciones];
    };

    [$columnas, $indices, $relaciones] = $leerEstado();
    foreach ($tablas as $tabla) {
        if (!isset($columnas[$tabla])) {
            throw new PDOException('La base pixel_loot aún no tiene el esquema inicial. Importa database/schema.sql una sola vez.');
        }
    }

    $lock = false;
    try {
        $necesita = !isset($columnas['detalle_pedido']['estado_entrega'])
            || !isset($columnas['detalle_pedido']['procesado_en'])
            || !isset($columnas['movimientos_puntos']['detalle_pedido_id'])
            || !isset($columnas['codigos_licencia_digital']['notificacion_leida_en'])
            || !isset($columnas['productos']['categoria_licencia'])
            || !isset($indices['detalle_pedido']['idx_detalle_entrega_vendedor'])
            || !isset($indices['movimientos_puntos']['uq_movimientos_compra_detalle'])
            || !isset($indices['codigos_licencia_digital']['idx_codigos_licencia_notificaciones'])
            || !isset($relaciones['movimientos_puntos']['fk_movimientos_puntos_detalle'])
            || !isset($columnas['favoritos_usuario'])
            || !isset($columnas['opiniones_producto'])
            || !isset($columnas['reembolsos_pedido'])
            || !isset($columnas['moderaciones_productos']['accion']);

        $rolTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol'")->fetchColumn();
        if ($rolTipo === false || !str_contains((string) $rolTipo, "'admin'")) $necesita = true;
        $categoriaLicenciaTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'categoria_licencia'")->fetchColumn();
        if ($categoriaLicenciaTipo === false || !str_contains((string) $categoriaLicenciaTipo, "'ia'") || !str_contains((string) $categoriaLicenciaTipo, "'ofimatica'")) $necesita = true;

        $estadoTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'estado'")->fetchColumn();
        if ($estadoTipo !== false && !str_contains((string)$estadoTipo, 'eliminado')) $necesita = true;
        if (!$necesita) { $actualizado = true; return; }

        $lock = (int)$pdo->query("SELECT GET_LOCK('pixelloot_esquema_auto', 15)")->fetchColumn() === 1;
        if (!$lock) throw new RuntimeException('No se pudo bloquear la actualización de la base de datos. Inténtalo de nuevo.');
        [$columnas, $indices, $relaciones] = $leerEstado();

        $columna = static function (string $tabla, string $nombre, string $definicion) use (&$columnas, $pdo): void {
            if (isset($columnas[$tabla][$nombre])) return;
            $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN `$nombre` $definicion");
            $columnas[$tabla][$nombre] = true;
        };
        // Seguimiento de entregas y puntos por artículo.
        $columna('detalle_pedido', 'estado_entrega', "ENUM('pendiente','entregado','canjeado') NOT NULL DEFAULT 'pendiente' AFTER `total_linea`");
        $columna('detalle_pedido', 'procesado_en', 'DATETIME NULL AFTER `estado_entrega`');
        if (!isset($indices['detalle_pedido']['idx_detalle_entrega_vendedor'])) {
            $pdo->exec('ALTER TABLE `detalle_pedido` ADD KEY `idx_detalle_entrega_vendedor` (`pedido_id`,`vendedor_id`,`estado_entrega`)');
            $indices['detalle_pedido']['idx_detalle_entrega_vendedor'] = true;
        }
        $columna('movimientos_puntos', 'detalle_pedido_id', 'INT UNSIGNED NULL AFTER `pedido_id`');
        if (!isset($indices['movimientos_puntos']['uq_movimientos_compra_detalle'])) {
            $pdo->exec('ALTER TABLE `movimientos_puntos` ADD UNIQUE KEY `uq_movimientos_compra_detalle` (`detalle_pedido_id`,`tipo_movimiento`)');
            $indices['movimientos_puntos']['uq_movimientos_compra_detalle'] = true;
        }
        if (!isset($relaciones['movimientos_puntos']['fk_movimientos_puntos_detalle'])) {
            $pdo->exec('ALTER TABLE `movimientos_puntos` ADD CONSTRAINT `fk_movimientos_puntos_detalle` FOREIGN KEY (`detalle_pedido_id`) REFERENCES `detalle_pedido` (`id`) ON DELETE SET NULL');
        }

        // Estados de publicación y lectura de avisos de licencias.
        $estadoTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'estado'")->fetchColumn();
        if ($estadoTipo !== false && !str_contains((string)$estadoTipo, 'eliminado')) {
            $pdo->exec("ALTER TABLE `productos` MODIFY COLUMN `estado` ENUM('borrador','activo','agotado','inactivo','eliminado') NOT NULL DEFAULT 'activo'");
        }
        $rolTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol'")->fetchColumn();
        if ($rolTipo !== false && !str_contains((string) $rolTipo, "'admin'")) {
            $pdo->exec("ALTER TABLE `usuarios` MODIFY COLUMN `rol` ENUM('cliente','vendedor','admin') NOT NULL DEFAULT 'cliente'");
        }
        $columna('codigos_licencia_digital', 'notificacion_leida_en', 'DATETIME NULL AFTER `estado`');
        if (!isset($indices['codigos_licencia_digital']['idx_codigos_licencia_notificaciones'])) {
            $pdo->exec('ALTER TABLE `codigos_licencia_digital` ADD KEY `idx_codigos_licencia_notificaciones` (`usuario_asignado_id`,`notificacion_leida_en`)');
        }

        // Favoritos, opiniones verificadas y registro de reembolsos.
        $pdo->exec("CREATE TABLE IF NOT EXISTS `favoritos_usuario` (
          `usuario_id` INT UNSIGNED NOT NULL, `producto_id` INT UNSIGNED NOT NULL,
          `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`usuario_id`,`producto_id`), KEY `idx_favoritos_producto` (`producto_id`),
          CONSTRAINT `fk_favoritos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_favoritos_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `opiniones_producto` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `producto_id` INT UNSIGNED NOT NULL,
          `usuario_id` INT UNSIGNED NOT NULL, `detalle_pedido_id` INT UNSIGNED NOT NULL,
          `calificacion` TINYINT UNSIGNED NOT NULL, `comentario` VARCHAR(1000) NOT NULL,
          `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`), UNIQUE KEY `uq_opinion_compra` (`detalle_pedido_id`,`usuario_id`),
          KEY `idx_opiniones_producto_fecha` (`producto_id`,`creado_en`),
          CONSTRAINT `fk_opiniones_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_opiniones_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_opiniones_detalle` FOREIGN KEY (`detalle_pedido_id`) REFERENCES `detalle_pedido` (`id`) ON DELETE CASCADE,
          CONSTRAINT `chk_opiniones_calificacion` CHECK (`calificacion` BETWEEN 1 AND 5)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `reembolsos_pedido` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `pedido_id` INT UNSIGNED NOT NULL,
          `usuario_id` INT UNSIGNED NOT NULL, `monto` DECIMAL(12,2) NOT NULL,
          `motivo` VARCHAR(500) NOT NULL, `inventario_restaurado` TINYINT(1) NOT NULL DEFAULT 0,
          `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`),
          UNIQUE KEY `uq_reembolso_pedido` (`pedido_id`),
          CONSTRAINT `fk_reembolso_pedido` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`),
          CONSTRAINT `fk_reembolso_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $columna('productos', 'categoria_licencia', "ENUM('juegos','aplicaciones','ia','ofimatica','otras') NULL AFTER `tipo_producto`");
        $categoriaLicenciaTipo = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'categoria_licencia'")->fetchColumn();
        if ($categoriaLicenciaTipo !== false && (!str_contains((string) $categoriaLicenciaTipo, "'ia'") || !str_contains((string) $categoriaLicenciaTipo, "'ofimatica'"))) {
            $pdo->exec("ALTER TABLE `productos` MODIFY COLUMN `categoria_licencia` ENUM('juegos','aplicaciones','ia','ofimatica','otras') NULL");
        }
        $pdo->exec("UPDATE `productos` SET `categoria_licencia` = CASE
          WHEN LOWER(`nombre`) LIKE '%office%' OR LOWER(`nombre`) LIKE '%microsoft 365%' OR LOWER(`nombre`) LIKE '%word%'
            OR LOWER(`nombre`) LIKE '%excel%' OR LOWER(`nombre`) LIKE '%powerpoint%' OR LOWER(`nombre`) LIKE '%libreoffice%' THEN 'ofimatica'
          WHEN LOWER(`nombre`) LIKE '%inteligencia artificial%' OR LOWER(`nombre`) LIKE '%chatgpt%' OR LOWER(`nombre`) LIKE '%openai%'
            OR LOWER(`nombre`) LIKE '%claude%' OR LOWER(`nombre`) LIKE '%gemini%' OR LOWER(`nombre`) LIKE '%copilot%' THEN 'ia'
          WHEN LOWER(`nombre`) LIKE '%juego%' OR LOWER(`nombre`) LIKE '%game%' OR LOWER(`nombre`) LIKE '%steam%'
            OR LOWER(`nombre`) LIKE '%xbox%' OR LOWER(`nombre`) LIKE '%playstation%' OR LOWER(`nombre`) LIKE '%nintendo%' THEN 'juegos'
          WHEN LOWER(`nombre`) LIKE '%creative%' OR LOWER(`nombre`) LIKE '%creativa%' OR LOWER(`nombre`) LIKE '%aplicac%'
            OR LOWER(`nombre`) LIKE '%software%' OR LOWER(`nombre`) LIKE '%photoshop%' THEN 'aplicaciones'
          ELSE COALESCE(`categoria_licencia`, 'otras') END WHERE `tipo_producto` = 'licencia_digital'");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `moderaciones_productos` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `accion` ENUM('retiro','restauracion') NOT NULL DEFAULT 'retiro',
          `administrador_id` INT UNSIGNED NOT NULL,
          `producto_id` INT UNSIGNED NOT NULL,
          `estado_anterior` VARCHAR(20) NOT NULL,
          `motivo` VARCHAR(500) NOT NULL,
          `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_moderaciones_producto_fecha` (`producto_id`,`creado_en`),
          KEY `idx_moderaciones_admin_fecha` (`administrador_id`,`creado_en`),
          CONSTRAINT `fk_moderaciones_administrador` FOREIGN KEY (`administrador_id`) REFERENCES `usuarios` (`id`),
          CONSTRAINT `fk_moderaciones_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $accionModeracionExiste = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moderaciones_productos' AND COLUMN_NAME = 'accion'")->fetchColumn();
        if (!(int) $accionModeracionExiste) {
            $pdo->exec("ALTER TABLE `moderaciones_productos` ADD COLUMN `accion` ENUM('retiro','restauracion') NOT NULL DEFAULT 'retiro' AFTER `id`");
        }

        $actualizado = true;
    } catch (Throwable $error) {
        error_log('PixelLoot actualización automática de esquema: ' . $error->getMessage());
        throw new PDOException('No se pudo actualizar automáticamente la base. Verifica que el usuario MySQL tenga permisos para modificar tablas (ALTER, CREATE e INDEX).', (int)$error->getCode(), $error);
    } finally {
        if ($lock) {
            try { $pdo->query("SELECT RELEASE_LOCK('pixelloot_esquema_auto')"); } catch (Throwable $ignorado) {}
        }
    }
}
