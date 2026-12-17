# Base de datos de PixelLoot

La aplicación usa MySQL/MariaDB en XAMPP y la base `pixel_loot`. `schema.sql` crea las tablas, categorías iniciales y recompensas de la ruleta. No carga productos: el catálogo queda vacío hasta que vendedores publiquen. `02_catalogo_presentacion.sql` añade campos visuales opcionales al catálogo.

## Importar en XAMPP

1. Inicia **MySQL** desde el panel de XAMPP.
2. Abre [phpMyAdmin](http://localhost/phpmyadmin/).
3. Selecciona **Importar** y carga `database/schema.sql`.
4. Vuelve a **Importar** y carga `database/02_catalogo_presentacion.sql`.
5. Selecciona `pixel_loot` y verifica las tablas `usuarios`, `productos`, `pedidos` y `recompensas`.

Los scripts usan `CREATE TABLE IF NOT EXISTS` y no sirven como migraciones completas para una base antigua. Si ya tienes datos, conserva la base y aplica solo las migraciones que le falten; no vuelvas a importar `schema.sql` encima de datos existentes.

Después de importar la base inicial, la aplicación aplica automáticamente las actualizaciones incrementales 03 a 08 y las ampliaciones para administrador al conectarse. El usuario MySQL debe tener permisos `ALTER`, `CREATE`, `INDEX` y `REFERENCES`; XAMPP normalmente usa `root`, que los tiene. No vuelvas a importar manualmente las migraciones 03–08 una vez activada esta versión.

Si el usuario de la base no tiene esos permisos, el actualizador deja el error en el log de PHP/Apache. En ese caso, aplica manualmente solo las migraciones que falten y verifica en phpMyAdmin **Estructura** antes de correrlas: algunas migraciones son de una sola ejecución. Puedes desactivar la actualización automática definiendo `DB_AUTO_MIGRATIONS` como `false` en `config/db.local.php`.

## Tablas principales

| Área | Tablas | Para qué se usan |
| --- | --- | --- |
| Cuentas y direcciones | `usuarios`, `direcciones` | Clientes, vendedores, roles, idioma y datos de envío. |
| Catálogo | `categorias`, `productos` | Productos, propietario vendedor, precios, estado y existencias. |
| Promociones | `promociones`, `productos_promociones` | Ofertas aplicadas por producto, con el límite de descuento validado en la aplicación. |
| Pedidos | `pedidos`, `detalle_pedido`, `pagos_simulados` | Cabecera, copia de precios/cantidades y resultado de pago ficticio. |
| Puntos y ruleta | `movimientos_puntos`, `recompensas`, `giros_ruleta`, `canjes_recompensas` | Saldo e historial de puntos, sorteos y códigos de premios. |
| Licencias | `codigos_licencia_digital` | Códigos ficticios asignados automáticamente al aprobar una compra; la lectura de cada aviso se registra en la misma tabla. |
| Favoritos | `favoritos_usuario` | Productos favoritos asociados a una cuenta para sincronizarlos entre dispositivos. |
| Opiniones | `opiniones_producto` | Una calificación y comentario por artículo entregado/canjeado y por comprador. |
| Reembolsos | `reembolsos_pedido` | Motivo, monto y registro del inventario restaurado para cada reembolso. |
| Moderación | `moderaciones_productos` | Registra retiros y restauraciones, administrador responsable, estado anterior, fecha y motivo. |

## Datos para pruebas

`schema.sql` inserta cinco recompensas de ruleta con probabilidades de 40 %, 25 %, 20 %, 10 % y 5 %. No inserta productos, usuarios ni ventas.

Si una base anterior todavía conserva los seis productos ficticios del prototipo, abre la aplicación una vez para que se aplique la migración de estados y luego importa `09_ocultar_productos_demo.sql` una sola vez. Ese script marca únicamente esos productos de plataforma como eliminados y conserva sus referencias en pedidos y licencias.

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
- El catálogo y el checkout verifican que el vendedor esté activo; suspenderlo oculta sus productos y bloquea nuevas compras.
- Las cuentas admin se crean registrando primero una cuenta normal y luego ejecutando `database/crear_administrador.sql` con el correo reemplazado. No se ofrecen en el registro público.

El modelo ER `.drawio` mencionado en versiones anteriores del documento no está incluido en esta carpeta actualmente.
