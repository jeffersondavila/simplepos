## Ventas

Entra en **Ventas → Ventas** y pulsa **Agregar**. [Abrir Ventas](venta.php)

### Preparar y cobrar una venta

1. Elige **Cliente** (obligatorio) y **Sucursal** (obligatorio). Agrega al menos un **Producto** (obligatorio) con **Agregar Productos** para buscar en el catálogo de la sucursal o **Escanear QR** para añadir unidades.
2. Si aparece **Cámara** (opcional), puedes conservar la que seleccionó el lector. Cada lectura suma al renglón **Unidad**, incluso si ya existe un renglón de **Caja** del mismo artículo. Retira el código y vuelve a mostrarlo para sumar otra lectura. Pulsa **Terminar** para cerrar el lector.
3. En **Presentación** (obligatorio), selecciona **Unidad** o **Caja de N** cuando esté habilitada. **Cantidad** (obligatorio) debe ser un entero mayor que cero. Su valor se conserva al cambiar la presentación y se puede ajustar. Revisa **Precio por presentación**, **Subtotal** y **TOTAL**. El precio se toma de la ficha y el saldo debe alcanzar para las unidades de todos los renglones del artículo.
4. Elige **Método de pago** (obligatorio).
   - Si incluye efectivo, ingresa **Efectivo recibido** (obligatorio) y revisa **Cambio**.
   - Si el pago es por un único medio electrónico, su campo se completa automáticamente con el total.
   - En una combinación, ingresa el importe en cada campo electrónico que aparezca, ya sea **QR** (obligatorio), **Transferencia bancaria** (obligatorio), **Tarjeta de crédito** (obligatorio) o **Tarjeta de débito** (obligatorio). Si todos los pagos son electrónicos, sus importes deben sumar exactamente el total. Si la combinación incluye efectivo, el efectivo recibido debe cubrir el saldo pendiente y el sistema calcula el cambio.
5. Pulsa **Guardar**. La venta y sus pagos quedan registrados, se descuentan las unidades de la sucursal y la pantalla ofrece imprimir el ticket.

### Ver, reimprimir o anular

- En **Opciones**, usa el ojo para ver el detalle o el icono de documento para abrir el ticket. Una caja se identifica con su equivalencia, por ejemplo, «1 caja de 5».
- El ticket y los reportes conservan los precios, la equivalencia y los importes registrados. Los descuentos aplicados en ventas históricas se reflejan en sus importes.
- Para anular una venta aceptada, pulsa la X y confirma. Se registra la anulación de sus pagos y se devuelven las unidades originales una sola vez.
