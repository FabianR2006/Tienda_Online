# Base de datos de PixelLoot

La aplicación usa MySQL/MariaDB en XAMPP y la base `pixel_loot`. `schema.sql` crea las tablas principales y agrega productos y recompensas ficticias. `02_catalogo_presentacion.sql` añade los campos y datos visuales que usa el catálogo.

## Importar en XAMPP

1. Inicia **MySQL** desde el panel de XAMPP.
2. Abre [phpMyAdmin](http://localhost/phpmyadmin/).
3. Selecciona **Importar** y carga `database/schema.sql`.
4. Vuelve a **Importar** y carga `database/02_catalogo_presentacion.sql`.
5. Selecciona `pixel_loot` y verifica las tablas `usuarios`, `productos`, `pedidos` y `recompensas`.

Los scripts usan `CREATE TABLE IF NOT EXISTS` y no sirven como migraciones completas para una base antigua. Si ya tienes datos, haz una copia antes de reemplazar o reimportar el esquema.

En una base existente, ejecuta una sola vez `06_notificaciones_licencias.sql` para añadir el estado de lectura de la campana. No repitas el archivo si la columna `notificacion_leida_en` ya existe.

## Tablas principales

| Área | Tablas | Para qué se usan |
| --- | --- | --- |
| Cuentas y direcciones | `usuarios`, `direcciones` | Clientes, vendedores, roles, idioma y datos de envío. |
| Catálogo | `categorias`, `productos` | Productos, propietario vendedor, precios, estado y existencias. |
| Promociones | `promociones`, `productos_promociones` | Ofertas aplicadas por producto, con el límite de descuento validado en la aplicación. |
| Pedidos | `pedidos`, `detalle_pedido`, `pagos_simulados` | Cabecera, copia de precios/cantidades y resultado de pago ficticio. |
| Puntos y ruleta | `movimientos_puntos`, `recompensas`, `giros_ruleta`, `canjes_recompensas` | Saldo e historial de puntos, sorteos y códigos de premios. |
| Licencias | `codigos_licencia_digital` | Códigos ficticios asignados automáticamente al aprobar una compra; la lectura de cada aviso se registra en la misma tabla. |

## Datos de ejemplo

`schema.sql` inserta productos y cinco recompensas de ruleta con probabilidades de 40 %, 25 %, 20 %, 10 % y 5 %. Los ejemplos no son productos ni ventas reales.

Para añadir puntos de prueba, `testing/puntos_demo.sql` suma 300 puntos por ejecución al cliente de ejemplo. Cambia el correo en el archivo si usas otra cuenta. No ejecutes ese script para usuarios reales.

El directorio `archive/` conserva scripts históricos que no hacen parte de la instalación. En particular, `archive/limpieza_tablas_ingles_NO_EJECUTAR.sql` elimina tablas antiguas con nombres en inglés; no lo ejecutes en la base actual.

## Cómo se conecta la aplicación

- La conexión se configura en `config/db.php` (XAMPP por defecto: `root`, sin contraseña).
- Los ajustes propios se pueden guardar en `config/db.local.php`, que no se sube a Git.
- El catálogo y el checkout leen productos, precios y existencias desde MySQL.
- Los giros, puntos y canjes se guardan en tablas transaccionales.
- Un pago simulado aprobado descuenta existencias; un pago rechazado no las cambia.
- Un pedido de prueba se registra en `pedidos`, `detalle_pedido` y `pagos_simulados`.
- En pagos aprobados, la aplicación asigna o genera un código ficticio por unidad de licencia y lo muestra al comprador en la campana tras cinco segundos, además de conservarlo en «Mis licencias».
- El descuento de productos combinado con un cupón de ruleta tiene un tope de 50 % por producto.

El modelo ER `.drawio` mencionado en versiones anteriores del documento no está incluido en esta carpeta actualmente.
