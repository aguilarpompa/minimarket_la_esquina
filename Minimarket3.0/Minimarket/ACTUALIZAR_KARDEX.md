# Kardex · Minimarket A la Vuelta

## Cómo instalar esta actualización

1. Copia el contenido de la carpeta `Minimarket3.0` de este ZIP dentro de la carpeta del sistema que ya usas en `C:\xampp\htdocs\`, reemplazando los archivos de la aplicación. Conserva los datos de tu conexión si los personalizaste.
2. Inicia Apache y MySQL en XAMPP. No borres tu base de datos ni vuelvas a importar `database.sql` si ya usas el sistema.
3. Entra con una cuenta de administrador y abre **Inventario → Kardex**. También puedes usar el botón **Kardex** de la pantalla Productos.
4. El módulo prepara sus tablas y toma el stock existente como saldo de apertura una sola vez. Si tu cuenta de la base no puede crear tablas, selecciona la base existente en phpMyAdmin e importa únicamente `agregar_kardex.sql`. Luego vuelve al Kardex.

## Cómo usarlo

- Deja **Todos los productos** para consultar el resumen, o elige un producto para ver sus movimientos.
- Selecciona **Desde** y **Hasta**, y pulsa **Consultar**. Se incluyen ambos días.
- Las compras registran entradas y las ventas registran salidas automáticamente, cualquiera sea su medio de pago. El Kardex muestra comprobante, usuario y saldo después de cada movimiento.
- Al editar el stock de un producto, la diferencia se registra como ajuste. Puedes escribir el motivo del cambio. Editar únicamente datos o precios conserva las cantidades.
- **Imprimir o guardar PDF** imprime todos los movimientos del rango, incluyendo los de otras páginas. En la ventana del navegador elige **Guardar como PDF** o tu impresora.

## Cómo leer los saldos

**Saldo final = saldo inicial + entradas − salidas.** Los importes del Kardex se expresan en unidades de producto.

El saldo inicial del período corresponde a los movimientos anteriores a la fecha de inicio. El saldo final corresponde al término del rango. **Stock actual** muestra las existencias de hoy, que pueden ser diferentes si consultas fechas pasadas.

La apertura conserva el stock existente al activar el módulo; no es una compra nueva. Las compras y ventas anteriores permanecen en sus historiales. El seguimiento detallado empieza desde la activación del Kardex.

La fecha de un movimiento es la fecha y hora en que se registró y cambió el stock. En las compras se muestra también la fecha de emisión del comprobante.

## Comprobación rápida

1. Anota el stock de un producto y abre su Kardex.
2. Registra una compra de 5 unidades: aparece una entrada de 5 y el stock aumenta 5.
3. Registra una venta de 2 unidades: aparece una salida de 2 y el saldo disminuye 2.
4. Edita el stock para corregir una unidad: aparece un ajuste con tu usuario y el motivo.
5. Filtra las fechas de estas operaciones e imprime el Kardex.

El módulo es visible solo para administradores. Para retirar del catálogo un producto con historial, cambia su estado a **INACTIVO**.
