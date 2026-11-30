# Minimarket A la Vuelta

Sistema PHP para administrar productos, inventario, proveedores, clientes y ventas en soles. La caja registra el cobro en MySQL o MariaDB, descuenta el stock y genera un ticket que puedes volver a imprimir desde el historial.

## Abrir la versión A la Vuelta en XAMPP

1. Para actualizar, copia el contenido de la carpeta `Minimarket` del ZIP en la carpeta del sistema que ya usas en `C:\xampp\htdocs\`. Para una instalación nueva, copia la carpeta completa y comprueba que `index.php` quede en `C:\xampp\htdocs\Minimarket\`.
2. Inicia **Apache** y **MySQL** desde el panel de XAMPP. Usa PHP **8.1 o superior**, con la extensión **mysqli**.
3. Abre `http://localhost/Minimarket/` para entrar al sistema de caja y administración. También puedes abrir `http://localhost/Minimarket/acceso.php`. La tienda pública está en la carpeta independiente `Tienda_A_la_Vuelta` y se abre desde `http://localhost/Tienda_A_la_Vuelta/`. Si tus carpetas tienen otros nombres, úsalos en las direcciones. Si tu sistema ya tiene el módulo de Caja funcionando, úsalo con tu base de datos existente.

La conexión predeterminada usa `localhost:3306`, usuario `root` y contraseña vacía. Si tu MySQL usa otros datos, ajusta `conexion.php` o configura las variables `MINIMARKET_DB_HOST`, `MINIMARKET_DB_PORT`, `MINIMARKET_DB_USER`, `MINIMARKET_DB_PASSWORD` y `MINIMARKET_DB_NAME`.

## Portada y catálogo

La carpeta independiente `Tienda_A_la_Vuelta` permite buscar productos por nombre o consultar una categoría. El catálogo muestra el precio de venta y las fotos de los productos activos con stock disponible. **Mi lista** guarda una selección en el navegador para preparar la compra en tienda. Cada carpeta tiene su propio `conexion.php`. Configura ambos con los datos de la misma base para mostrar los productos que administras en el sistema.

## Primera instalación o migración

En `http://localhost/phpmyadmin/`, abre **Importar** y elige el archivo según tu caso.

| Caso | Archivo |
| --- | --- |
| Primera instalación, sin tablas del minimarket | `database.sql` |
| Ya tienes el módulo de Caja funcionando | Usa tu base de datos existente. |
| Tienes la versión mejorada anterior al módulo de Caja | Exporta una copia de seguridad de `bd_minimarket` e importa solo `agregar_caja.sql` una vez. |
| Vienes directamente del ZIP original | Exporta una copia de seguridad de `bd_minimarket`. Importa primero `actualizar_base_existente.sql` y después `agregar_caja.sql`, una vez cada uno. |

Las cuentas y los registros de ejemplo se incluyen en la instalación nueva. Para la prueba local, ingresa con `admin` / `admin123` o con `cajero` / `cajero123`.

## Permisos de las cuentas

- **Administrador** accede al resumen general, crea usuarios, gestiona inventario, categorías, clientes y proveedores, y puede operar Caja y Punto de venta, consultar todas las ventas y revisar los cierres.
- **Cajero** entra al Punto de venta y usa Caja y Mis ventas. Puede abrir y cerrar el turno compartido, registrar ventas y reimprimir sus propios tickets. En Caja consulta los cierres de los turnos que abrió o cerró.

## Kardex

Entra como administrador y abre **Inventario → Kardex**. La primera vista resume todos los productos. Selecciona un producto y la **Desde** y **Hasta**, y pulsa **Consultar**. También puedes abrir el Kardex desde la fila del producto en **Productos**.

El Kardex registra cantidades: saldo de apertura, entradas por compras, salidas por ventas y ajustes de stock. Cada movimiento muestra la fecha y hora de registro, el comprobante o referencia, el usuario, las entradas, las salidas y el saldo. **Saldo final = saldo inicial + entradas − salidas**. Los filtros incluyen ambos días; el stock actual se muestra por separado del saldo histórico del período.

Al activar el módulo, el stock que ya tienes se conserva como **Saldo de apertura**, una sola vez. El seguimiento comienza desde esa activación. Las compras y ventas anteriores continúan en sus historiales y no se vuelven a aplicar al stock. Las entradas del período pueden incluir esta apertura, además de compras y ajustes.

Las compras se ordenan por la fecha y hora en que se registraron y aumentaron el stock; su fecha de emisión aparece en el detalle. El Kardex registra todas las ventas, cualquiera sea su medio de pago. Un reintento de la misma operación de cobro no duplica la salida.

Si cambias el stock desde **Productos → Editar**, la diferencia se guarda como ajuste de entrada o salida con tu usuario. Puedes escribir el motivo. Cambiar solo el nombre, precio, foto o estado no genera un movimiento de unidades. Los productos con historial se conservan; usa **INACTIVO** para retirarlos del catálogo.

Pulsa **Imprimir o guardar PDF** para imprimir el resumen de todos los productos o los movimientos del producto elegido. La impresión incluye todos los movimientos del rango, aunque la pantalla muestre varias páginas. Elige **Guardar como PDF** en la ventana del navegador.

La preparación de tablas es automática en XAMPP con la cuenta predeterminada. Si la cuenta de la base no tiene permiso para crear tablas, selecciona tu base existente en phpMyAdmin e importa **agregar_kardex.sql**; después vuelve al Kardex. No importes `database.sql` sobre una base que ya usas.

## Usuarios y contraseñas

Entra como administrador y abre **Administración → Usuarios**. En **Nuevo usuario**, escribe el nombre completo, el usuario y la contraseña, elige el perfil y pulsa **Crear usuario**. Cada persona ingresa con su propia cuenta. **Reportes de ventas → Ventas por empleado** muestra sus ventas y productos vendidos.

En **Usuarios registrados**, pulsa **Editar** junto a una cuenta para actualizar su nombre, usuario, perfil o estado. Pulsa **Guardar cambios**. El perfil y el estado de tu propia cuenta están protegidos para mantener tu acceso de administrador.

Para cambiar una contraseña, busca la cuenta en **Usuarios registrados** y pulsa **Editar**. Escribe la nueva clave dos veces y pulsa **Guardar cambios**. Usa el icono del ojo para mostrar u ocultar la clave mientras la escribes. La cuenta usará esa clave en su próximo inicio de sesión.

Para una demostración local, puedes importar **agregar_cajeros_prueba.sql** en la base existente **bd_minimarket** desde phpMyAdmin. El archivo agrega **cajero2** y **cajero3** cuando esos nombres están disponibles. Usa las claves entregadas con esta versión.

## Prueba rápida en caja

1. En el menú lateral, abre **Caja**, ingresa el fondo inicial y pulsa **Abrir turno**. Luego abre **Punto de venta** o presiona **F2**. En una instalación nueva, escribe `7750123456781` y presiona **Enter** para agregar un arroz de **S/ 4.80**.
2. En **Ticket Actual**, cada venta empieza **Sin IGV**. Puedes elegir **Con IGV incluido (18%)** antes de cobrar. En ambos casos el total usa el precio del catálogo. Deja seleccionado el cliente de público general, abre **Cobrar** o presiona **F10**, elige efectivo e ingresa **S/ 5.00**.
3. Pulsa **Registrar venta**. El ticket muestra **S/ 4.80** de total y **S/ 0.20** de vuelto. Puedes imprimirlo desde el navegador.
4. Busca por número de comprobante o por cliente en **Historial de ventas** si eres administrador o **Mis ventas** si eres cajero. Con la cuenta de administrador, en **Productos** puedes verificar que el stock haya bajado una unidad.
5. Vuelve a **Caja** y pulsa **Cerrar caja**. El sistema guarda el efectivo esperado automáticamente. En el historial figura como estimado, con S/ 0.00 y el estado «Cuadra (automático)». Si después quieres guardar un conteo físico de ese turno, puedes hacerlo una vez desde **Registrar conteo** en el historial. La diferencia se calcula con el efectivo esperado guardado al cierre. El turno es compartido entre los usuarios y sigue abierto hasta que se registre su cierre.

Para **Boleta**, ingresa el DNI de 8 dígitos. Para **Factura**, ingresa el RUC de 11 dígitos. Si el documento es nuevo, completa el nombre o la razón social desde el punto de venta. El documento aparece en el comprobante impreso.

Las ventas anteriores a la actualización siguen en el historial de ventas. En Caja se suman por separado el efectivo, Yape, Plin, tarjeta y transferencia de las ventas completadas de cada turno. El fondo inicial se usa para calcular el efectivo esperado, mientras que el total vendido suma únicamente los cobros. El historial de cierres permite desplegar el desglose de cobros sin efectivo.

El sistema registra los medios de pago que indique el cajero. Los tickets, boletas y facturas que genera son comprobantes internos. La impresión usa un ancho de hasta 72 mm en la hoja, adecuado para configurar papel térmico de 80 mm en el navegador.


## Reportes de ventas

Entra como administrador y abre **Reportes de ventas**. La vista inicial abarca el mes actual. El resumen muestra el total vendido, el empleado que más unidades vendió y el producto más vendido. Para consultar otras fechas, elige la **Fecha de inicio** y la **Fecha final** y pulsa **Consultar**. El reporte incluye ambos días. Pulsa **Mes actual** para volver al mes completo.

La tabla **Ventas por empleado** muestra las ventas completadas, las unidades y el importe de cada usuario. Abre **Ver productos** para consultar el desglose por empleado. El primer lugar se determina por unidades vendidas y puede compartirse si hay empate.

Las ventas anuladas figuran en la lista de ventas. Los totales y rankings usan las ventas completadas. Pulsa **Imprimir o guardar PDF** para exportar las tres secciones con sus periodos.

## Consultar e imprimir el historial de ventas

En **Historial de ventas** o **Mis ventas**, selecciona **Producto**, **Desde** y **Hasta** y pulsa **Consultar**. El rango incluye ambos días. También puedes buscar por número de comprobante o nombre del cliente. **Mes actual** restablece las fechas al inicio del mes y al día de hoy, conservando el producto y la búsqueda. **Limpiar filtros** vuelve a la consulta inicial.

Pulsa **Imprimir consulta / PDF** para imprimir los resultados del producto, las fechas y la búsqueda aplicados. La impresión incluye todos los registros de la consulta, aunque la pantalla tenga varias páginas. El reporte conserva comprobantes, fechas, clientes, cajeros, medios de pago, estados e importes. En la ventana del navegador elige una impresora o **Guardar como PDF**.

El resumen indica las ventas encontradas, cuántas están completadas y el total vendido de la consulta completa. El total suma únicamente las ventas completadas; las anuladas se muestran con su estado y no aumentan ese total. Si filtras por producto, se muestran los comprobantes que lo incluyen y el importe de cada comprobante completo. Una venta se cuenta una sola vez aunque tenga varias líneas del mismo producto o varios pagos.

El administrador consulta todas las ventas. Cada cajero consulta e imprime únicamente sus propias ventas; el selector muestra los productos que figuran en su historial. **Ver ticket** conserva la impresión individual de cada comprobante.

Esta actualización del historial no requiere importar SQL ni cambiar la base de datos. Copia los archivos actualizados dentro de la carpeta del sistema que ya usas y conserva tu configuración de conexión.

## Fotos de productos

El catálogo incluye imágenes de referencia para los ocho productos de ejemplo. Como administrador, entra a **Productos**, usa **Cambiar foto** (icono de imagen) en la fila del producto y sube un JPG, PNG o WebP de hasta 2 MB. La foto se muestra también en el Punto de venta.

En la instalación de XAMPP descrita arriba, las fotos que subas se guardan en `C:\xampp\minimarket_fotos`, fuera de la carpeta del sistema. Incluye esa carpeta en tus respaldos. Si usas otra ubicación, puedes configurar `MINIMARKET_PHOTO_DIR` con una ruta escribible por PHP y fuera de la carpeta pública.


## Consultar e imprimir el historial de compras

Entra como administrador y abre **Inventario → Historial de compras**. El filtro tiene el mismo formato que Kardex: **Producto**, **Desde**, **Hasta**, **Consultar** y **Mes actual**. También puedes buscar por serie, número de comprobante, proveedor o RUC. Pulsa **Consultar** después de elegir los filtros. Se incluyen ambos días del rango según la fecha de emisión de la compra.

Pulsa **Imprimir consulta / PDF** para imprimir exactamente la consulta aplicada: conserva el producto, las fechas y la búsqueda. La impresión incluye todos los resultados, aunque la tabla tenga varias páginas. En la ventana del navegador selecciona una impresora o **Guardar como PDF**. El encabezado impreso identifica el período, el producto y la búsqueda; el total corresponde a toda la consulta.

Al filtrar por producto se muestran los comprobantes que lo incluyen y el importe completo de cada compra. Un comprobante se cuenta una sola vez aunque tenga varias líneas del mismo producto.

El botón **PDF** de cada fila sigue abriendo la boleta o factura de compra individual. **Mes actual** restablece las fechas al inicio del mes y al día de hoy, conservando el producto y la búsqueda. **Limpiar filtros** vuelve a la consulta inicial.

Esta actualización del historial no requiere importar SQL ni cambiar la base de datos. Copia los archivos actualizados del sistema dentro de la carpeta que ya utilizas y conserva tu configuración de conexión.
