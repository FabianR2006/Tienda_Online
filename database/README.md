# Base de datos de PixelLoot

Esquema inicial para **MySQL/MariaDB de XAMPP**. `schema.sql` crea la base `pixel_loot`, las tablas con nombres en español y datos de demostración para el catálogo y los cinco premios de la ruleta.

El modelo entidad-relación editable está en [`PixelLoot_ER.drawio`](PixelLoot_ER.drawio). Ábrelo en diagrams.net/draw.io con **File → Open From → Device**.

## Importar en XAMPP

1. Inicia **MySQL** desde el panel de control de XAMPP.
2. Abre `http://localhost/phpmyadmin`.`http://localhost/tienda%20gamificada/`
3. Entra en **Importar**.
4. Selecciona `database/schema.sql` y pulsa **Importar** al final del formulario.
5. En el panel izquierdo selecciona `pixel_loot` y verifica las tablas, por ejemplo `usuarios`, `productos` y `recompensas`.

El script crea las tablas si todavía no existen e inserta los datos de catálogo y recompensas de demostración.

## Tablas

| Área | Tablas | Uso |
| --- | --- | --- |
| Usuarios y vendedores | `usuarios`, `direcciones` | Cuentas, roles, idioma y direcciones de entrega. |
| Catálogo | `categorias`, `productos` | Productos, vendedores propietarios y existencias disponibles. |
| Ofertas | `promociones`, `productos_promociones` | Promociones asociadas a productos; el máximo de 50 % se valida por producto. |
| Compras simuladas | `pedidos`, `detalle_pedido`, `pagos_simulados` | Pedidos, precios y cantidades de compra, y estado del pago ficticio. |
| Puntos y ruleta | `movimientos_puntos`, `recompensas`, `giros_ruleta`, `canjes_recompensas` | Historial de puntos, premios, giros de 100 puntos y resultados. |
| Licencias digitales | `codigos_licencia_digital` | Códigos ficticios y su estado de asignación o canje. |

Los premios de demostración tienen probabilidades de 40 %, 25 %, 20 %, 10 % y 5 % (total: 100 %). El esquema no fija cuántos puntos se ganan por compra; esa regla debe acordarse con el cliente.

## Conectar la aplicación (catálogo)

1. Importa `schema.sql` (como arriba) y luego `02_catalogo_presentacion.sql` en la misma base `pixel_loot`. El segundo archivo agrega icono, color, etiqueta y calificación a los productos y deja las descripciones del prototipo.
2. La conexión está en `config/db.php` con los valores por defecto de XAMPP (usuario `root`, sin contraseña). Si tu equipo usa otros datos, crea `config/db.local.php` con las constantes que cambien; ese archivo no se sube al repositorio.
3. Abre `config/probar_conexion.php` en el navegador para comprobar la conexión.
4. `index.php` carga los productos con `obtenerProductos()` de `includes/catalogo.php`. Si la base no responde, la tienda muestra un aviso en el catálogo.

## Alcance actual

El catálogo y las cuentas de usuario (registro e inicio de sesión, tabla `usuarios`) ya usan la base de datos. Carrito, puntos, premios, favoritos e historial siguen guardándose en `localStorage`, y los pedidos y la ruleta todavía no están conectados. Los productos y códigos de ejemplo son ficticios.
