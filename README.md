# PixelLoot — tienda virtual gamificada

Proyecto académico en PHP y MySQL/MariaDB para vender periféricos y licencias digitales ficticias. Incluye cuentas de cliente y vendedor, catálogo, compra simulada, puntos y ruleta de recompensas.

## Estado actual

El proyecto ya tiene frontend y backend conectados a la base `pixel_loot`. Los pagos son simulados: no se procesan tarjetas ni dinero real.

### Funciones implementadas

- Registro, inicio y cierre de sesión para clientes y vendedores. Los invitados que abren la página principal son enviados al formulario de acceso; pueden elegir explorar el catálogo sin cuenta. Como invitados pueden buscar productos y consultar sus detalles, pero no pueden comprar, guardar favoritos ni usar las recompensas. Al iniciar sesión regresan a la tienda. El rol de administrador se asigna manualmente en la base de datos y nunca aparece en el registro público.
- Perfil de usuario y control de acceso por rol.
- Un vendedor también compra con su misma cuenta, sin cambiar su tipo de cuenta: usa el mismo carrito y checkout que un cliente, ve sus compras en «Mis compras» (separadas de las «Ventas por entregar» de su panel) y no puede comprar sus propios productos.
- Los puntos y la ruleta funcionan igual para clientes y vendedores, y siempre salen de las COMPRAS de cada cuenta: un vendedor no gana puntos por sus ventas.
- Catálogo conectado a MySQL, con búsqueda, categorías, orden, detalles, precios y existencias.
- Carrito guardado en el navegador; el servidor vuelve a validar precios, cantidades e inventario al iniciar y confirmar la compra.
- Checkout simulado con registro de pedidos, detalles, direcciones y resultado de pago.
- En pagos aprobados, asignación automática de un código ficticio por cada licencia digital comprada; aparece una notificación nueva en la campana tras una demora simulada de cinco segundos y los códigos quedan en «Mis licencias».
- Al aprobarse el pago se descuenta el inventario; un producto se marca agotado al llegar a cero.
- Envío simulado de $12.000 COP en pedidos con productos físicos. Solo queda gratis al aplicar un cupón de envío gratis ganado en la ruleta.
- Panel de vendedor para publicar, editar, consultar, buscar y filtrar sus productos. En pedidos con varios vendedores, cada uno confirma únicamente sus propios artículos; el pedido y los puntos se completan cuando todos confirman.
- Panel de administrador protegido por rol: consulta vendedores y sus publicaciones, suspende o reactiva cuentas, retira publicaciones con motivo y puede restaurar un retiro administrativo. Las acciones de retiro/restauración quedan en un historial.
- Una cuenta administradora también puede comprar, usar puntos y ruleta, publicar y gestionar sus propios artículos y atender sus propias ventas.
- Puntos: 1 punto por cada $1.000 COP del valor de cada artículo, acreditados al confirmar su entrega o canje; el envío no genera puntos.
- Ruleta: cada giro cuesta 100 puntos. El servidor sortea según las probabilidades configuradas y registra el giro, el premio y sus puntos o código de canje.
- Consulta de premios ganados, códigos, vencimientos e historial de puntos junto a la ruleta en la portada.
- Cupones de descuento de la ruleta aplicables al checkout. El descuento total por producto no supera el 50 % y el cupón se consume solo si el pago simulado se aprueba.
- Historial de productos vistos guardado en navegador y favoritos asociados a la cuenta (requiere `database/07_favoritos_reembolsos_opiniones.sql`).
- Opiniones con calificación, comentario y promedio calculado desde artículos entregados o canjeados.
- Categorías de licencias: juegos, aplicaciones, inteligencia artificial, ofimática y otras; los vendedores pueden clasificarlas al publicar.
- Solicitud de reembolso completo antes de confirmar entregas; registra motivo, revierte puntos y recupera stock de venta. Los códigos digitales de ese pedido se anulan y nunca se reutilizan.
- Checkout con pago simulado. No hay una pasarela de cobro real conectada.
- Las migraciones incrementales de esquema se aplican automáticamente al conectar con la base; la primera instalación aún requiere importar `database/schema.sql`.
- Progreso visual del pedido y tema claro lavanda, guardado en el navegador.

### Pendiente o limitado

- El panel permite registrar, editar y eliminar publicaciones (conservando el historial de pedidos y las licencias), configurar descuentos de hasta 50 %, validar imágenes JPG, PNG o WEBP de hasta 5 MB, ajustar existencias y pausar o activar publicaciones.
- Las licencias se entregan mediante notificaciones internas de la aplicación; no hay integración con servicios externos.
- La interfaz sigue principalmente en español; la selección de idioma no equivale a una traducción completa al inglés y portugués.
- Los premios, productos y códigos son de demostración. El código configura 30 días de vigencia para los premios; ese plazo sigue pendiente de validación con el cliente (`includes/ruleta.php`).
- El panel administrativo permite suspender vendedores y moderar publicaciones; todavía no incluye gestión de denuncias formales ni apelaciones de vendedores.

## Reglas de la ruleta

- Costo: 100 puntos por giro.
- Saldo calculado a partir de `movimientos_puntos`, no de un valor enviado por el navegador.
- Los premios y sus probabilidades se configuran en `recompensas`.
- El giro, el descuento de puntos y el registro del premio ocurren en una transacción de base de datos.
- El botón para ajustar puntos es una herramienta de prueba disponible en localhost; no representa puntos obtenidos por compra.

La única ruleta funcional está integrada en `public/index.php`, junto al catálogo. `public/ruleta.php` conserva compatibilidad con enlaces antiguos y redirige a esa sección; el sorteo usa `includes/ruleta.php`.

## Instalación con XAMPP

1. Copia el proyecto en `C:\xampp\htdocs\Tienda_Online-main` (o en la carpeta que uses dentro de `htdocs`).
2. Inicia **Apache** y **MySQL** desde el panel de XAMPP.
3. Abre `http://localhost/phpmyadmin/` y ejecuta `database/schema.sql` en una base nueva.
4. Ejecuta después `database/02_catalogo_presentacion.sql` para agregar los datos visuales del catálogo.
5. Revisa `config/db.php`. XAMPP suele usar `root` sin contraseña. Para ajustes locales, crea `config/db.local.php`; ese archivo está excluido de Git.
6. Abre `http://localhost/Tienda_Online-main/public/` (cambia `Tienda_Online-main` si nombraste la carpeta de otra forma).

Una instalación nueva no carga productos de ejemplo. El catálogo queda vacío hasta que los vendedores publiquen productos. Si actualizas una base antigua que todavía tiene los seis productos ficticios del prototipo, abre la aplicación una vez para aplicar las migraciones y luego ejecuta `database/09_ocultar_productos_demo.sql`; los oculta sin borrar pedidos ni licencias.

Si ya tienes una base de datos anterior, conserva tus datos. Al abrir la aplicación con esta versión, las migraciones incrementales 03 a 08 y la ampliación para administrador se aplican automáticamente. El usuario MySQL debe tener permisos `ALTER`, `CREATE`, `INDEX` y `REFERENCES`. La primera instalación sí requiere importar `database/schema.sql` y luego `database/02_catalogo_presentacion.sql`.

### Crear la primera cuenta administradora

1. Registra una cuenta normal desde la página y cierra sesión.
2. Abre la tienda una vez para que se apliquen las migraciones automáticas.
3. En phpMyAdmin, selecciona `pixel_loot` y abre `database/crear_administrador.sql`.
4. Reemplaza el correo de ejemplo por el correo de la cuenta que registraste y ejecuta el archivo.
5. Confirma que la consulta muestre `rol = admin` y entra con esa cuenta. No compartas el archivo con un correo personal ya rellenado.

La cuenta admin no se crea desde el formulario público. El archivo SQL solo promociona a una cuenta activa existente y no cambia su contraseña.

### Funciones del panel administrativo

Abre `public/admin.php` con la cuenta admin. Desde allí puedes buscar vendedores, abrir su perfil, consultar sus productos y suspender/reactivar su cuenta. Suspender oculta sus productos activos del catálogo y el servidor bloquea compras pendientes de esos artículos. Al reactivar la cuenta, los productos que sigan activos vuelven a mostrarse. Un producto retirado por moderación o por su vendedor tampoco se puede comprar aunque siga guardado en un carrito anterior.

Para retirar una publicación, filtra la lista, escribe un motivo de al menos cinco caracteres y confirma la acción. El producto deja de aparecer en el catálogo, pero conserva su historial de pedidos y licencias. El administrador puede restaurar retiros administrativos; el sistema vuelve al estado anterior y evita activar un producto sin existencias. Ambos eventos guardan administrador, fecha y motivo.

### Verificación manual del panel admin

Después de copiar la versión actual a XAMPP, prueba con una cuenta cliente, una cuenta vendedor y la cuenta admin:

1. Inicia sesión como admin. Comprueba que aparezca `Panel de administrador`, y abre `admin.php`.
2. Desde el admin, agrega un periférico y una licencia al carrito, recorre el checkout simulado y revisa el pedido en `Mis compras`.
3. Confirma que el admin puede girar con puntos y que el registro público no ofrece el rol admin.
4. En el panel admin, busca un vendedor y abre su perfil. Comprueba que se listan solo sus publicaciones.
5. Retira un producto con motivo: deja de aparecer en tienda y en su historial aparece el retiro. Restáuralo: vuelve al estado guardado y aparece la restauración.
6. Suspende ese vendedor: sus artículos activos desaparecen del catálogo, y un artículo que ya estuviera en un carrito no se puede comprar. Reactiva la cuenta y confirma que los artículos que continúan activos vuelven a mostrarse.
7. En la tienda, selecciona **Licencias** y prueba los filtros Juegos, Aplicaciones, Inteligencia artificial y Ofimática; confirma que cada publicación aparezca bajo la categoría asignada.

No realices estas pruebas sobre pedidos, productos o usuarios reales. Usa registros de demostración y restaura o limpia los cambios al terminar.

`database/testing/puntos_demo.sql` es opcional y solo para pruebas: suma 300 puntos a `cliente@ejemplo.com` cada vez que se ejecuta. Cambia el correo en el archivo si tu usuario de prueba tiene otro.

El archivo `database/archive/limpieza_tablas_ingles_NO_EJECUTAR.sql` se conserva únicamente como referencia histórica: elimina tablas antiguas y no forma parte de la instalación.

## Verificar el checkout

`tests/verificar_compras.php` comprueba, con una cuenta de cliente y una de vendedor, que una compra aprobada registre el pedido (con su detalle, pago y dirección) y descuente existencias, y que una rechazada no las descuente ni dé puntos. También prueba el límite de existencias, la regla de «no comprar tus propios productos» y que los puntos se acrediten solo tras la entrega. Usa datos temporales y los borra al terminar.

```text
C:\xampp\php\php.exe tests\verificar_compras.php
```

## Estructura

```text
├── public/                   # Páginas abiertas desde el navegador y recursos públicos
│   ├── index.php             # Tienda y catálogo
│   ├── login.php             # Inicio de sesión
│   ├── registro.php          # Registro de cliente o vendedor
│   ├── perfil.php            # Perfil de usuario
│   ├── checkout.php          # Flujo de compra simulado
│   ├── pedido.php            # Confirmación y detalle de pedido
│   ├── mis_pedidos.php       # Historial del cliente
│   ├── mis_licencias.php     # Licencias digitales compradas
│   ├── licencias_notificaciones.php # Consulta de nuevos avisos de licencia
│   ├── licencias_notificaciones_leer.php # Marcar avisos de licencia como leídos
│   ├── vendedor.php          # Panel del vendedor
│   ├── admin.php             # Panel administrativo y revisión de publicaciones
│   ├── admin_vendedor_estado.php # Suspensión o reactivación de vendedores
│   ├── admin_producto_retirar.php # Retiro moderado de publicaciones
│   ├── admin_producto_restaurar.php # Restauración moderada de publicaciones
│   ├── producto_guardar.php  # Validar y registrar publicaciones del vendedor
│   ├── producto_editar.php   # Editar una publicación propia
│   ├── producto_inventario.php # Actualizar existencias de una publicación propia
│   ├── producto_estado.php   # Activar o pausar una publicación propia
│   ├── girar.php             # Endpoint del giro de ruleta
│   ├── entrega.php           # Acción del vendedor para pedidos
│   ├── uploads/productos/    # Imágenes subidas por vendedores
│   └── assets/               # CSS y JavaScript
│       └── notificaciones.js # Campana de licencias digitales
├── includes/
│   ├── checkout.php          # Validación de carrito, totales y registro de pedidos
│   ├── licencias.php         # Asignación y generación de códigos ficticios
│   ├── puntos.php            # Saldo, cálculo, acreditación y reversión de puntos
│   └── ruleta.php            # Sorteo y registro de recompensas
├── config/                   # Conexión y herramientas de diagnóstico de la BD
├── database/
│   ├── schema.sql            # Tablas y datos base
│   ├── crear_administrador.sql # Promocionar una cuenta existente a admin
│   ├── 02_catalogo_presentacion.sql # Ajustes visuales del catálogo
│   ├── 06_notificaciones_licencias.sql # Migración para la campana de avisos
│   ├── testing/               # Scripts opcionales para pruebas
│   └── archive/               # Scripts antiguos; no ejecutar
├── tests/
│   └── verificar_compras.php # Verificación del checkout para cliente y vendedor
└── BackLog/                  # Historias y planificación de Sprint
```

## Equipo y Scrum

| Integrante | Rol |
| --- | --- |
| Fabian | Scrum Master |
| Parra | Product Owner |
| Silva | Desarrollador |
| Maicol | Desarrollador |

La planificación y las historias están en [`BackLog/`](BackLog/). El equipo usa Scrum y un tablero Kanban para visualizar el trabajo.
