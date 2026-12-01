# User Stories — Tienda Online

**Proyecto:** Tienda Online  
**Repositorio:** https://github.com/FabianR2006/Tienda_Online  
**Documento:** Product Backlog / Historias de usuario  
**Versión:** 1.0  
**Fecha de ultima actualizacion:** 22/11/2026

---

## 1. Propósito

Este documento reúne 60 historias de usuario propuestas para organizar y ampliar el Product Backlog de Tienda Online. Las historias están redactadas desde la perspectiva de los usuarios del sistema y contienen criterios de aceptación iniciales que permiten orientar el desarrollo y las pruebas.


## 2. Convenciones

Estados sugeridos:
- `Por hacer`
- `En progreso`
- `En revisión`
- `Terminada`
- `Bloqueada`

Prioridades sugeridas:
- **Alta:** necesaria para el flujo principal o para cumplir requisitos centrales.
- **Media:** aporta valor importante, pero puede desarrollarse después de las funciones esenciales.
- **Baja:** mejora complementaria o de conveniencia.

Las prioridades de este documento son iniciales y deben ser confirmadas por el Product Owner.

---

# 3. Épicas e historias de usuario

## Épica 1. Registro, autenticación y usuarios

### US-01 — Registro de clientes
**Como** visitante,  
**quiero** crear una cuenta con mis datos personales,  
**para** acceder a las funcionalidades de la tienda.

**Criterios de aceptación:**
- El formulario solicita los datos obligatorios definidos por el proyecto.
- El sistema valida que los campos requeridos estén completos.
- No se permite registrar dos cuentas con el mismo correo electrónico.
- Se muestra un mensaje claro cuando el registro es exitoso o presenta errores.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-02 — Inicio de sesión
**Como** cliente registrado,  
**quiero** iniciar sesión con mi correo y contraseña,  
**para** acceder a mi cuenta.

**Criterios de aceptación:**
- El sistema solicita correo y contraseña.
- Las credenciales se validan antes de permitir el acceso.
- Si los datos son incorrectos, se muestra un mensaje de error.
- Si son correctos, el usuario accede a las opciones autorizadas para su cuenta.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-03 — Cierre de sesión
**Como** usuario autenticado,  
**quiero** cerrar mi sesión,  
**para** proteger mi información personal cuando termine de utilizar la tienda.

**Criterios de aceptación:**
- Existe una opción visible para cerrar sesión.
- Al cerrar sesión, se invalida la sesión activa.
- El usuario deja de tener acceso a las opciones privadas hasta volver a autenticarse.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-04 — Recuperación de contraseña
**Como** usuario,  
**quiero** iniciar un proceso de recuperación de contraseña,  
**para** recuperar el acceso a mi cuenta si la olvido.

**Criterios de aceptación:**
- El usuario puede solicitar la recuperación mediante el correo asociado a su cuenta.
- El sistema informa cómo continuar el proceso.
- La recuperación debe validar que la solicitud sea legítima.
- No se revela la contraseña actual del usuario.

**Prioridad:** Media  
**Estado:** Por hacer

### US-05 — Visualización del perfil
**Como** cliente,  
**quiero** consultar mi información personal,  
**para** verificar los datos asociados a mi cuenta.

**Criterios de aceptación:**
- El perfil muestra los datos personales disponibles para el usuario.
- La información corresponde a la cuenta autenticada.
- Los datos se presentan de forma clara y organizada.

**Prioridad:** Media  
**Estado:** Por hacer

### US-06 — Edición del perfil
**Como** cliente,  
**quiero** modificar mis datos personales,  
**para** mantener actualizada mi información.

**Criterios de aceptación:**
- El usuario puede editar los campos que tenga permitido modificar.
- El sistema valida los datos antes de guardarlos.
- Los cambios se reflejan al consultar nuevamente el perfil.
- Se informa si la actualización fue exitosa o si ocurrió un error.

**Prioridad:** Media  
**Estado:** Por hacer

### US-07 — Registro de vendedores
**Como** vendedor,  
**quiero** registrar una cuenta con el rol correspondiente,  
**para** ofrecer y administrar productos dentro de la tienda.

**Criterios de aceptación:**
- El proceso identifica el tipo de cuenta que se está creando.
- Se validan los datos requeridos.
- El rol de vendedor se asigna únicamente mediante el procedimiento autorizado por el sistema.
- El usuario obtiene acceso solo a las funciones permitidas para su rol.

**Prioridad:** Media  
**Estado:** Por hacer

### US-08 — Panel de vendedor
**Como** vendedor,  
**quiero** acceder a un panel de administración,  
**para** gestionar mis productos y publicaciones.

**Criterios de aceptación:**
- El panel está disponible para usuarios con rol de vendedor.
- Presenta accesos a las funciones de gestión de productos.
- Un cliente sin permisos de vendedor no puede acceder al panel.
- Se muestran mensajes cuando no hay productos o información para administrar.

**Prioridad:** Media  
**Estado:** Por hacer

---

## Épica 2. Catálogo y administración de productos

### US-09 — Visualización del catálogo
**Como** cliente,  
**quiero** visualizar los productos disponibles,  
**para** conocer las opciones de compra.

**Criterios de aceptación:**
- El catálogo muestra los productos disponibles para consulta.
- Cada producto presenta, como mínimo, nombre, imagen, precio y disponibilidad cuando esos datos existan.
- El usuario puede abrir el detalle de un producto.
- Se muestra un estado vacío cuando no hay productos disponibles.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-10 — Consulta de productos desde la base de datos
**Como** cliente,  
**quiero** consultar productos almacenados en la base de datos,  
**para** visualizar información centralizada y actualizada.

**Criterios de aceptación:**
- El catálogo obtiene los productos de la fuente de datos configurada.
- Los productos se muestran con sus datos correspondientes.
- Si ocurre un error de consulta, se informa al usuario sin mostrar datos incorrectos.
- Si no existen registros, se presenta un mensaje apropiado.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-11 — Detalles del producto
**Como** cliente,  
**quiero** consultar la información detallada de un producto,  
**para** conocer sus características antes de comprarlo.

**Criterios de aceptación:**
- La vista muestra nombre, descripción, precio e imágenes disponibles.
- Se informa la disponibilidad o existencia cuando aplique.
- El usuario puede regresar al catálogo.
- La información corresponde al producto seleccionado.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-12 — Publicación de productos
**Como** vendedor,  
**quiero** publicar nuevos productos,  
**para** ofrecerlos dentro de la tienda.

**Criterios de aceptación:**
- El formulario permite ingresar los datos requeridos del producto.
- Se validan nombre, descripción, precio, categoría y demás campos obligatorios definidos.
- El sistema impide guardar información inválida.
- La publicación aparece en el catálogo cuando cumple las reglas de visibilidad.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-13 — Edición de productos
**Como** vendedor,  
**quiero** editar los productos publicados,  
**para** actualizar su información comercial.

**Criterios de aceptación:**
- El vendedor puede seleccionar un producto que tenga permiso para administrar.
- El formulario carga la información actual del producto.
- Los cambios se validan antes de guardarse.
- El catálogo refleja la información actualizada.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-14 — Eliminación de productos
**Como** vendedor,  
**quiero** eliminar mis publicaciones,  
**para** retirar productos que ya no deseo comercializar.

**Criterios de aceptación:**
- El sistema solicita confirmación antes de eliminar.
- Solo usuarios autorizados pueden eliminar el producto.
- El producto deja de aparecer como disponible en el catálogo.
- La operación informa si se completó correctamente.

**Prioridad:** Media  
**Estado:** Por hacer

### US-15 — Clasificación por categorías
**Como** cliente,  
**quiero** visualizar los productos organizados por categorías,  
**para** encontrar más fácilmente artículos de un mismo tipo.

**Criterios de aceptación:**
- El catálogo presenta las categorías disponibles.
- Al seleccionar una categoría, se muestran los productos relacionados.
- El usuario puede regresar a la vista general.
- Las categorías sin productos muestran un mensaje apropiado.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-16 — Búsqueda por nombre
**Como** cliente,  
**quiero** buscar productos por su nombre,  
**para** encontrar rápidamente un artículo específico.

**Criterios de aceptación:**
- El usuario puede escribir un término de búsqueda.
- La búsqueda no distingue entre mayúsculas y minúsculas.
- La búsqueda normaliza tildes para que, por ejemplo, una vocal acentuada coincida con su equivalente sin tilde.
- Se muestran los productos que coinciden con el término ingresado.
- Si no hay coincidencias, se informa al usuario.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-17 — Búsqueda por categoría
**Como** cliente,  
**quiero** buscar productos por categoría,  
**para** encontrar artículos de un tipo específico.

**Criterios de aceptación:**
- El usuario puede seleccionar o escribir una categoría según el diseño implementado.
- Los resultados corresponden a la categoría seleccionada.
- La búsqueda funciona sin depender de diferencias entre mayúsculas y minúsculas.
- Se informa cuando no existen resultados.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-18 — Filtros de productos
**Como** cliente,  
**quiero** aplicar filtros al catálogo,  
**para** reducir los resultados según mis preferencias.

**Criterios de aceptación:**
- El usuario puede aplicar los filtros definidos para el catálogo.
- Los resultados se actualizan al modificar los filtros.
- Los filtros activos se identifican visualmente.
- Existe una opción para limpiar los filtros.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-19 — Ordenamiento del catálogo
**Como** cliente,  
**quiero** ordenar los productos por precio,  
**para** comparar las opciones disponibles.

**Criterios de aceptación:**
- Se permite ordenar de menor a mayor.
- Se permite ordenar de mayor a menor.
- El ordenamiento se aplica a los resultados actuales del catálogo.
- Los productos conservan sus datos y enlaces correctos.

**Prioridad:** Media  
**Estado:** Por hacer

### US-20 — Conservación de filtros
**Como** cliente,  
**quiero** conservar los filtros aplicados mientras realizo búsquedas,  
**para** no repetir mis selecciones.

**Criterios de aceptación:**
- Los filtros activos se mantienen al actualizar los resultados de búsqueda.
- La búsqueda y los filtros pueden trabajar conjuntamente.
- Al limpiar los filtros, el catálogo vuelve al estado correspondiente.
- Los resultados reflejan todos los criterios activos.

**Prioridad:** Alta  
**Estado:** Por hacer

---

## Épica 3. Favoritos e historial de navegación

### US-21 — Agregar productos a favoritos
**Como** cliente,  
**quiero** guardar productos en favoritos,  
**para** encontrarlos fácilmente después.

**Criterios de aceptación:**
- Cada producto dispone de una acción para agregarlo a favoritos.
- El sistema registra el producto seleccionado.
- La interfaz indica que el producto quedó guardado.
- No se crean entradas duplicadas para el mismo producto.

**Prioridad:** Media  
**Estado:** Por hacer

### US-22 — Eliminar productos favoritos
**Como** cliente,  
**quiero** retirar productos de mis favoritos,  
**para** mantener organizada mi lista.

**Criterios de aceptación:**
- El usuario puede quitar un producto de favoritos.
- El producto desaparece de la lista al completar la acción.
- La interfaz actualiza el estado del botón o indicador de favorito.

**Prioridad:** Media  
**Estado:** Por hacer

### US-23 — Consultar lista de favoritos
**Como** cliente,  
**quiero** visualizar mis productos favoritos,  
**para** revisar los artículos que me interesan.

**Criterios de aceptación:**
- Existe una vista para consultar los favoritos.
- Cada elemento muestra información básica del producto.
- El usuario puede abrir el detalle del producto.
- Se muestra un mensaje cuando la lista está vacía.

**Prioridad:** Media  
**Estado:** Por hacer

### US-24 — Persistencia de favoritos
**Como** cliente,  
**quiero** que mis favoritos permanezcan guardados al navegar,  
**para** no perder mis selecciones.

**Criterios de aceptación:**
- Los favoritos se conservan al cambiar de página o actualizar la vista.
- Se utiliza el mecanismo de almacenamiento definido para el proyecto.
- Al volver a consultar la lista, se recuperan los elementos guardados.
- Los datos se mantienen asociados al usuario o al dispositivo según el alcance acordado.

**Prioridad:** Media  
**Estado:** Por hacer

### US-25 — Registrar productos vistos
**Como** cliente,  
**quiero** que la tienda registre los productos que he visitado,  
**para** consultar nuevamente artículos de mi interés.

**Criterios de aceptación:**
- Al abrir un producto, este se registra en el historial.
- Se guarda la información mínima necesaria para identificarlo.
- El registro se actualiza al visitar nuevamente el mismo producto.

**Prioridad:** Media  
**Estado:** Por hacer

### US-26 — Mostrar productos recientes
**Como** cliente,  
**quiero** consultar mis productos vistos recientemente,  
**para** regresar rápidamente a ellos.

**Criterios de aceptación:**
- Existe una sección de productos vistos recientemente.
- Se muestran como máximo cinco productos.
- Los productos se presentan desde el más reciente hasta el más antiguo.
- Cada elemento permite regresar al detalle correspondiente.

**Prioridad:** Media  
**Estado:** Por hacer

### US-27 — Evitar duplicados en el historial
**Como** cliente,  
**quiero** que los productos repetidos no aparezcan varias veces en mi historial,  
**para** mantener una lista organizada.

**Criterios de aceptación:**
- Un producto no aparece duplicado en el historial.
- Al visitar nuevamente un producto, este pasa a la posición más reciente.
- El límite de cinco elementos se mantiene después de cada actualización.

**Prioridad:** Media  
**Estado:** Por hacer

### US-28 — Limpiar historial
**Como** cliente,  
**quiero** eliminar mi historial de navegación,  
**para** controlar los productos almacenados.

**Criterios de aceptación:**
- Existe una opción para limpiar el historial.
- El sistema puede solicitar confirmación antes de eliminarlo.
- Después de confirmar, la lista queda vacía.
- Se muestra un mensaje cuando la operación termina.

**Prioridad:** Baja  
**Estado:** Por hacer

---

## Épica 4. Carrito y compras

### US-29 — Agregar productos al carrito
**Como** cliente,  
**quiero** agregar productos al carrito,  
**para** reunir los artículos que deseo comprar.

**Criterios de aceptación:**
- El usuario puede agregar un producto desde el catálogo o su detalle.
- El producto aparece en el carrito con precio y cantidad.
- Si el producto ya está en el carrito, el sistema aplica la regla de cantidad definida.
- Se informa cuando no es posible agregar el producto.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-30 — Eliminar productos del carrito
**Como** cliente,  
**quiero** eliminar artículos del carrito,  
**para** retirar productos que ya no deseo comprar.

**Criterios de aceptación:**
- Cada producto del carrito dispone de una opción para eliminarlo.
- El producto desaparece después de confirmar la acción, si se solicita confirmación.
- El subtotal y el total se recalculan.
- Se muestra un estado vacío cuando no quedan productos.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-31 — Modificar cantidades
**Como** cliente,  
**quiero** aumentar o disminuir las cantidades de los productos,  
**para** ajustar mi compra.

**Criterios de aceptación:**
- El usuario puede modificar la cantidad de cada producto.
- No se permiten cantidades menores que uno.
- La cantidad no puede superar las existencias disponibles.
- Los subtotales y el total se recalculan automáticamente.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-32 — Calcular el total de compra
**Como** cliente,  
**quiero** visualizar el valor total de mi carrito,  
**para** conocer cuánto cuesta mi compra.

**Criterios de aceptación:**
- Cada subtotal corresponde al precio por la cantidad seleccionada.
- El total corresponde a la suma de los subtotales y los descuentos aplicables.
- Los valores se actualizan al cambiar cantidades o productos.
- Los cálculos utilizan reglas monetarias consistentes.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-33 — Conectar carrito y catálogo
**Como** cliente,  
**quiero** que el carrito esté conectado con el catálogo,  
**para** agregar productos directamente desde la tienda.

**Criterios de aceptación:**
- Los productos seleccionados desde el catálogo llegan al carrito.
- Se conserva la identificación y la información necesaria del producto.
- El usuario puede regresar al catálogo sin perder el contenido del carrito.
- Los cambios de disponibilidad se validan antes de finalizar la compra.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-34 — Persistencia del carrito
**Como** cliente,  
**quiero** conservar los productos de mi carrito al actualizar la página,  
**para** no perder mi selección.

**Criterios de aceptación:**
- El carrito se conserva al actualizar la página dentro del alcance definido.
- Se utiliza el mecanismo de almacenamiento establecido para el prototipo.
- Al recuperar el carrito, se validan los productos y cantidades.
- El usuario puede vaciar el carrito cuando lo desee.

**Prioridad:** Media  
**Estado:** Por hacer

### US-35 — Validar existencias
**Como** cliente,  
**quiero** conocer las existencias disponibles,  
**para** evitar seleccionar productos agotados.

**Criterios de aceptación:**
- El sistema muestra la disponibilidad del producto.
- No permite agregar cantidades superiores a las existencias.
- Los productos agotados se identifican y no pueden comprarse.
- La disponibilidad se vuelve a validar al confirmar el pedido.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-36 — Proceso de compra
**Como** cliente,  
**quiero** completar un proceso de compra simulado,  
**para** realizar un pedido dentro de la plataforma.

**Criterios de aceptación:**
- El flujo permite revisar el contenido del carrito antes de confirmar.
- Se validan los datos requeridos para el pedido.
- Se verifica la disponibilidad de los productos.
- El sistema genera un pedido de prueba sin realizar una transacción real.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-37 — Confirmación de compra
**Como** cliente,  
**quiero** recibir una confirmación de mi compra,  
**para** conocer el resultado de la operación.

**Criterios de aceptación:**
- Después de completar la compra simulada se muestra una confirmación.
- Se presenta un resumen con productos, cantidades y valor total.
- Se identifica el pedido mediante un número o código.
- Se informa el estado inicial del pedido.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-38 — Historial de pedidos
**Como** cliente,  
**quiero** consultar mis pedidos anteriores,  
**para** revisar mis compras realizadas.

**Criterios de aceptación:**
- Existe una sección de historial de pedidos.
- Se muestran fecha, identificador, valor y estado del pedido.
- Cada usuario consulta únicamente los pedidos que tiene permiso para ver.
- Se muestra un mensaje cuando no existen pedidos.

**Prioridad:** Media  
**Estado:** Por hacer

### US-39 — Detalles de pedidos
**Como** cliente,  
**quiero** consultar el detalle de cada pedido,  
**para** conocer los productos y cantidades compradas.

**Criterios de aceptación:**
- El usuario puede abrir un pedido desde el historial.
- Se muestran los artículos, cantidades, precios y total.
- La información corresponde al pedido seleccionado.
- No se permite consultar pedidos de otros usuarios sin autorización.

**Prioridad:** Media  
**Estado:** Por hacer

### US-40 — Simulación de pagos
**Como** cliente,  
**quiero** seleccionar un método de pago simulado,  
**para** completar el proceso de compra académico.

**Criterios de aceptación:**
- Se muestran los métodos de pago incluidos en el prototipo.
- El sistema simula una respuesta de pago aprobado o rechazado.
- El resultado se refleja en el estado del pedido.
- No se realizan cobros ni transacciones financieras reales.

**Prioridad:** Alta  
**Estado:** Por hacer

---

## Épica 5. Promociones y descuentos

### US-41 — Visualización de promociones
**Como** cliente,  
**quiero** consultar las promociones disponibles,  
**para** aprovechar los descuentos de la tienda.

**Criterios de aceptación:**
- Las promociones activas se muestran en la tienda.
- Cada promoción informa el beneficio correspondiente.
- Las promociones vencidas o inactivas no se presentan como disponibles.
- El usuario puede consultar las condiciones de cada promoción.

**Prioridad:** Media  
**Estado:** Por hacer

### US-42 — Aplicar descuentos
**Como** cliente,  
**quiero** aplicar descuentos a los productos,  
**para** reducir el valor de mi compra.

**Criterios de aceptación:**
- El sistema calcula el precio final aplicando el descuento válido.
- Se muestra el ahorro obtenido.
- No se aplican promociones que no cumplan sus condiciones.
- El total del carrito se actualiza después de aplicar el descuento.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-43 — Validar límite de descuentos
**Como** vendedor,  
**quiero** que el sistema controle los descuentos acumulados,  
**para** evitar superar el límite comercial establecido.

**Criterios de aceptación:**
- El descuento acumulado por producto no supera el 50 % de su precio original.
- El sistema valida el límite antes de confirmar el precio final.
- Si una combinación supera el límite, se ajusta o rechaza según la regla definida.
- El precio final se calcula de forma consistente en catálogo y carrito.

**Prioridad:** Alta  
**Estado:** Por hacer

### US-44 — Mostrar precios originales y finales
**Como** cliente,  
**quiero** visualizar el precio original y el precio con descuento,  
**para** comparar el ahorro obtenido.

**Criterios de aceptación:**
- Cuando hay descuento, se muestra el precio original.
- Se muestra claramente el precio final.
- El porcentaje de descuento corresponde al cálculo aplicado.
- Sin promoción, se muestra el precio normal sin información engañosa.

**Prioridad:** Media  
**Estado:** Por hacer

### US-45 — Aplicar cupones de descuento
**Como** cliente,  
**quiero** ingresar un cupón de descuento,  
**para** obtener beneficios adicionales en mi compra.

**Criterios de aceptación:**
- Existe un campo para ingresar el código del cupón.
- El sistema valida existencia, vigencia y condiciones del cupón.
- Se informa si el cupón fue aceptado o rechazado.
- La aplicación del cupón respeta el límite máximo de descuento del 50 %.

**Prioridad:** Media  
**Estado:** Por hacer

---

## Épica 6. Puntos y ruleta de recompensas

### US-46 — Acumular puntos por compras
**Como** cliente,  
**quiero** acumular puntos por mis compras válidas,  
**para** obtener recompensas dentro de la tienda.

**Criterios de aceptación:**
- Los puntos se calculan según las reglas comerciales configuradas.
- Los puntos se acreditan únicamente cuando se cumple la condición definida para la compra.
- La operación no duplica puntos por una misma compra.
- El saldo se actualiza después de acreditar los puntos.

**Prioridad:** Media  
**Estado:** Por hacer

### US-47 — Consultar saldo de puntos
**Como** cliente,  
**quiero** consultar mis puntos disponibles,  
**para** conocer cuántos puedo utilizar.

**Criterios de aceptación:**
- El saldo de puntos se muestra en un lugar visible.
- El valor corresponde a los movimientos registrados.
- El saldo se actualiza después de ganar o gastar puntos.
- Se muestra un valor inicial cuando el usuario aún no tiene puntos.

**Prioridad:** Media  
**Estado:** Por hacer

### US-48 — Descontar puntos por giros
**Como** cliente,  
**quiero** que se descuenten 100 puntos por cada giro de la ruleta,  
**para** utilizar correctamente mis recompensas.

**Criterios de aceptación:**
- Cada giro válido cuesta 100 puntos.
- No se permite girar si el usuario tiene menos de 100 puntos.
- Los puntos se descuentan una sola vez por giro.
- El saldo se actualiza después de la operación.

**Prioridad:** Media  
**Estado:** Por hacer

### US-49 — Girar ruleta de recompensas
**Como** cliente,  
**quiero** participar en una ruleta de premios,  
**para** obtener beneficios por mis puntos acumulados.

**Criterios de aceptación:**
- El usuario puede iniciar un giro si tiene al menos 100 puntos.
- Cada giro produce un resultado mediante las probabilidades configuradas.
- Las probabilidades corresponden a la configuración aprobada del proyecto.
- El resultado queda asociado al usuario o a la sesión de prueba según el alcance definido.

**Configuración inicial propuesta de premios:**
- Cupón de 5 %: 40 %.
- Cupón de 10 %: 25 %.
- 50 puntos: 20 %.
- Envío gratis: 10 %.
- Periférico sorpresa: 5 %.

**Prioridad:** Media  
**Estado:** Por hacer

### US-50 — Visualizar premios obtenidos
**Como** cliente,  
**quiero** visualizar el premio obtenido en la ruleta,  
**para** conocer el beneficio que recibí.

**Criterios de aceptación:**
- Al finalizar el giro se muestra el resultado.
- Se informa el tipo y valor del premio.
- Si se obtiene un cupón, se muestran sus condiciones.
- El premio queda registrado para su posterior consulta o canje.

**Prioridad:** Media  
**Estado:** Por hacer

### US-51 — Guardar premios y canjes
**Como** cliente,  
**quiero** conservar el historial de mis premios y canjes,  
**para** consultar las recompensas que he obtenido.

**Criterios de aceptación:**
- Cada premio obtenido queda registrado.
- El historial muestra tipo de premio, fecha y estado.
- Los premios utilizados se identifican como canjeados.
- No se muestran premios de otros usuarios sin autorización.

**Prioridad:** Media  
**Estado:** Por hacer

### US-52 — Canjear recompensas
**Como** cliente,  
**quiero** canjear mis recompensas disponibles,  
**para** utilizarlas en futuras compras.

**Criterios de aceptación:**
- El sistema verifica que el premio esté disponible.
- El canje se realiza de acuerdo con las condiciones del premio.
- Un mismo premio no puede canjearse más veces de las permitidas.
- El estado cambia después de completar el canje.

**Prioridad:** Media  
**Estado:** Por hacer

### US-53 — Revertir puntos por reembolsos
**Como** cliente,  
**quiero** que se ajusten mis puntos cuando se reembolsa una compra,  
**para** mantener correcto mi saldo.

**Criterios de aceptación:**
- El sistema identifica los puntos otorgados por la compra afectada.
- Se aplica la regla de reversión definida por el negocio.
- La reversión no se ejecuta dos veces para el mismo evento.
- El historial registra el ajuste realizado.

**Prioridad:** Baja  
**Estado:** Por hacer

---

## Épica 7. Licencias digitales y entregas

### US-54 — Comprar licencias digitales
**Como** cliente,  
**quiero** comprar licencias digitales,  
**para** adquirir productos virtuales desde la tienda.

**Criterios de aceptación:**
- Las licencias se identifican como productos digitales.
- Pueden agregarse al carrito.
- Forman parte del proceso de compra simulada.
- Se informa al usuario que la entrega es digital.

**Prioridad:** Media  
**Estado:** Por hacer

### US-55 — Enviar licencias simuladas por correo
**Como** cliente,  
**quiero** recibir mi licencia digital de prueba después de completar la compra,  
**para** obtener el producto adquirido.

**Criterios de aceptación:**
- El sistema identifica la licencia asociada al pedido.
- Se simula el envío al correo registrado o se muestra el resultado de la simulación.
- La licencia queda asociada al pedido correspondiente.
- El prototipo no debe enviar claves reales ni exponer información sensible.

**Prioridad:** Media  
**Estado:** Por hacer

### US-56 — Registrar canje de licencias
**Como** cliente,  
**quiero** marcar una licencia como canjeada,  
**para** mantener actualizado el estado de mis productos digitales.

**Criterios de aceptación:**
- Cada licencia tiene un estado identificable.
- El sistema permite registrar el canje cuando corresponda.
- Una licencia ya canjeada no puede volver a canjearse.
- El cambio de estado queda reflejado en el pedido o perfil correspondiente.

**Prioridad:** Baja  
**Estado:** Por hacer

### US-57 — Gestionar estados de entrega
**Como** vendedor,  
**quiero** actualizar el estado de entrega de los productos físicos,  
**para** informar el avance de los pedidos.

**Criterios de aceptación:**
- El vendedor autorizado puede consultar los pedidos que debe gestionar.
- Se pueden registrar los estados definidos, como pendiente, enviado y entregado.
- Los cambios quedan asociados al pedido.
- El cliente puede consultar el estado actualizado.

**Prioridad:** Media  
**Estado:** Por hacer

---

## Épica 8. Experiencia de usuario, seguridad y administración

### US-58 — Cambiar idioma
**Como** usuario,  
**quiero** seleccionar español, inglés o portugués,  
**para** utilizar la tienda en mi idioma preferido.

**Criterios de aceptación:**
- La interfaz ofrece los idiomas definidos para el proyecto.
- Al cambiar el idioma, los textos disponibles se actualizan.
- La selección se conserva durante la navegación según el mecanismo definido.
- No deben quedar textos principales mezclados entre idiomas.

**Prioridad:** Media  
**Estado:** Por hacer

### US-59 — Diseño adaptable
**Como** usuario,  
**quiero** utilizar la tienda desde computadores, tabletas y teléfonos,  
**para** navegar cómodamente desde cualquier dispositivo.

**Criterios de aceptación:**
- La interfaz se adapta a distintos tamaños de pantalla.
- Los elementos principales no se superponen ni quedan cortados.
- Los controles pueden utilizarse mediante interacción táctil o con ratón.
- El catálogo y el carrito siguen siendo utilizables en pantallas pequeñas.

**Prioridad:** Media  
**Estado:** Por hacer

### US-60 — Control de acceso por roles
**Como** administrador de la tienda,  
**quiero** que cada usuario tenga permisos según su rol,  
**para** proteger las funcionalidades administrativas.

**Criterios de aceptación:**
- El sistema identifica los roles definidos, como cliente, vendedor y administrador.
- Cada rol accede únicamente a las funcionalidades autorizadas.
- Las operaciones restringidas se validan también en la lógica del sistema, no solo ocultando botones.
- Los intentos de acceso no autorizado se rechazan de forma segura.

**Prioridad:** Alta  
**Estado:** Por hacer

---

# 4. Relación orientativa con Issues de GitHub

La siguiente tabla sirve como guía para relacionar las historias propuestas con los Issues existentes del repositorio. La correspondencia debe verificarse con el contenido actualizado de cada Issue antes de crear o cerrar tareas, para evitar duplicados.

| Issue existente | Historias relacionadas |
|---|---|
| #8 — Registro e inicio de sesión | US-01, US-02, US-03, US-04 |
| #10 — Perfil de cliente | US-05, US-06 |
| #11 — Panel de vendedor | US-08 |
| #12 — Publicar productos | US-12 |
| #13 — Editar y eliminar productos | US-13, US-14 |
| #14 — Productos desde base de datos | US-09, US-10 |
| #15 — Búsqueda de productos | US-16, US-17 |
| #16 — Filtros y orden | US-18, US-19, US-20 |
| #17 — Carrito y catálogo | US-29, US-30, US-31, US-32, US-33, US-34 |
| #18 — Existencias | US-35 |
| #19 — Compra simulada | US-36, US-37 |
| #20 — Pedidos y detalles | US-38, US-39 |
| #21 — Pagos simulados | US-40 |
| #22 — Cálculo de puntos | US-46, US-47 |
| #23 — Ruleta y puntos | US-48, US-49 |
| #24 — Premios y canjes | US-50, US-51, US-52, US-53 |
| #25 — Envío de licencias | US-54, US-55, US-56 |
| #26 — Traducciones | US-58 |

Las historias US-07, US-21 a US-28, US-41 a US-45, US-57, US-59 y US-60 pueden requerir Issues específicos, o pueden estar cubiertas parcialmente por otras tareas. Revisar el tablero antes de crear nuevos Issues. (TAREA)

---

# 5. Distribución propuesta por Sprint

Esta distribución es una sugerencia inicial para planificar el trabajo. No representa necesariamente la planificación histórica del equipo.

| Sprint | Objetivo | Historias |
|---|---|---|
| Sprint 1 | Usuarios y catálogo | US-01 a US-15 |
| Sprint 2 | Búsqueda, filtros y navegación | US-16 a US-28 |
| Sprint 3 | Carrito y compras | US-29 a US-40 |
| Sprint 4 | Promociones y recompensas | US-41 a US-53 |
| Sprint 5 | Licencias, entregas, idiomas y seguridad | US-54 a US-60 |

**Importante:** el número de historias por Sprint no determina por sí solo la capacidad del equipo. Antes de comprometer un Sprint, el equipo debe estimar esfuerzo, dependencias y disponibilidad.


(ESTO SE DEBE ORGANIZAR PROXIMAMENTE, YA ESTA CONFIRMADO POR CADA UNO DE LOS INTEGRANTES)
---



# 6. Definición general de terminado (Definition of Done)

Una historia de usuario podrá considerarse terminada cuando cumpla las condiciones acordadas por el equipo:

- [ ] La funcionalidad cumple los criterios de aceptación.
- [ ] El código fue integrado en la rama correspondiente.
- [ ] Se realizaron las pruebas necesarias.
- [ ] No quedan errores críticos conocidos relacionados con la historia.
- [ ] La interfaz mantiene coherencia con el diseño del proyecto.
- [ ] Se verificaron permisos y validaciones cuando corresponda.
- [ ] La documentación se actualizó si fue necesario.
- [ ] El Product Owner revisó el resultado y confirmó que cumple lo solicitado.

---

# 8. Recomendaciones para GitHub (VER PARA ENTENDER "TENER EN CUENTA PARA CADA QUE OBSERVE ESTE DOCUMENTO)

1. Mantener un identificador único para cada historia: `US-01`, `US-02`, etc.
2. Utilizar etiquetas como `user-story`, `frontend`, `backend`, `database`, `testing` y `priority: high`.
3. Vincular cada historia con su Issue o Pull Request correspondiente.
4. No crear un Issue duplicado si la funcionalidad ya está contemplada en uno existente.
5. Mantener actualizado el estado real de cada historia.
6. Registrar los bloqueos y cambios de alcance en los Issues.
7. Validar las historias con el Product Owner antes de moverlas a `Terminada`.

---

**Fin del documento 1.0 — User Stories de Tienda Online.**
