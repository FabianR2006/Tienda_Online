# PixelLoot — tienda virtual gamificada

Proyecto académico en PHP y MySQL/MariaDB para vender periféricos y licencias digitales ficticias. Incluye cuentas de cliente y vendedor, catálogo, compra simulada, puntos y ruleta de recompensas.

## Estado actual

El proyecto ya tiene frontend y backend conectados a la base `pixel_loot`. Los pagos son simulados: no se procesan tarjetas ni dinero real.

### Funciones implementadas

- Registro, inicio y cierre de sesión para clientes y vendedores.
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
- Puntos: 1 punto por cada $1.000 COP del valor de cada artículo, acreditados al confirmar su entrega o canje; el envío no genera puntos.
- Ruleta: cada giro cuesta 100 puntos. El servidor sortea según las probabilidades configuradas y registra el giro, el premio y sus puntos o código de canje.
- Consulta de premios ganados, códigos, vencimientos e historial de puntos junto a la ruleta en la portada.
- Cupones de descuento de la ruleta aplicables al checkout. El descuento total por producto no supera el 50 % y el cupón se consume solo si el pago simulado se aprueba.
- Favoritos e historial de productos vistos guardados en el navegador.

### Pendiente o limitado

- El panel permite registrar, editar y eliminar publicaciones (conservando el historial de pedidos y las licencias), configurar descuentos de hasta 50 %, validar imágenes JPG, PNG o WEBP de hasta 5 MB, ajustar existencias y pausar o activar publicaciones.
- Las licencias se entregan mediante notificaciones internas de la aplicación; no hay integración con servicios externos.
- Existe una función para revertir puntos por reembolso, pero falta un flujo de reembolso que la invoque.
- La interfaz sigue principalmente en español; la selección de idioma no equivale a una traducción completa al inglés y portugués.
- Los premios, productos y códigos son de demostración. El código configura 30 días de vigencia para los premios; ese plazo sigue pendiente de validación con el cliente (`includes/ruleta.php`).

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

Si ya tienes una base de datos de una versión anterior, ejecuta una sola vez y en orden en phpMyAdmin `database/03_entregas_por_vendedor.sql`, `database/04_puntos_por_articulo.sql`, `database/05_eliminacion_publicaciones.sql` y `database/06_notificaciones_licencias.sql`. Una base nueva creada desde `database/schema.sql` ya incluye estos cambios y no requiere esas migraciones.

`database/testing/puntos_demo.sql` es opcional y solo para pruebas: suma 300 puntos a `cliente@ejemplo.com` cada vez que se ejecuta. Cambia el correo en el archivo si tu usuario de prueba tiene otro.

El archivo `database/archive/limpieza_tablas_ingles_NO_EJECUTAR.sql` se conserva únicamente como referencia histórica: elimina tablas antiguas y no forma parte de la instalación.

## Desarrollo con Docker Compose

Requisitos: Docker Desktop instalado y ejecutándose en Windows con WSL 2 habilitado.

1. Abre PowerShell en la carpeta raíz del repositorio, donde están `compose.yaml` y `Dockerfile`.
2. Inicia los servicios con `docker compose up --build`.
3. Abre `http://localhost:8080`.

Compose inicia Apache con PHP 8.2 y la extensión PDO MySQL, además de MySQL 8. La primera vez inicializa la base automáticamente usando `database/schema.sql`; los datos permanecen en el volumen `pixel_loot_db` entre reinicios. Las imágenes que se suban durante el desarrollo quedan en la carpeta local `public/uploads/productos`.

Para detener los servicios, presiona `Ctrl+C` en la terminal y ejecuta `docker compose down`. Este comando conserva la base. No ejecutes `docker compose down -v` salvo que quieras borrar permanentemente el volumen y todos los datos locales de Docker. XAMPP puede seguir usándose aparte: Docker publica la web en el puerto 8080 y MySQL en el 3307 para no ocupar los puertos usuales de XAMPP.

Las credenciales de Compose son únicamente para desarrollo local. No las reutilices en un despliegue público.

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
