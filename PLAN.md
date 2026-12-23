# Plan del proyecto MiniERP

## Estado

| Fase | Contenido | Estado |
|---|---|---|
| 1. Inventario | Categorías, productos con claves SAT, kardex, entradas/salidas/ajustes, costo promedio | ✅ |
| 2. Ventas | Borrador, confirmación con folio y descuento de stock, cancelación | ✅ |
| 3. Roles | Por jerarquía: varios roles por persona, colores y @todos; permisos ver/gestionar, permiso de costos, usuarios por almacén; login por correo | ✅ |
| 4. Cobranza | Pagos parciales, saldos, antigüedad de saldos | ✅ |
| 5. Dashboard | KPIs, gráfica de 6 meses, top productos, stock bajo | ✅ |
| 6. CFDI | XML 4.0 (sin timbrar) y PDF | ✅ |
| 7. API | Sanctum + Resources + comando para generar tokens | ✅ |
| 8. Calidad | 187 pruebas, Larastan nivel 5, Pint, GitHub Actions, Docker probado con MySQL | ✅ |
| 9b. Compras | Proveedores, OC con recepción parcial, OC sugerida por stock bajo | ✅ |
| 9c. Reportes | Ventas, margen, inventario valorizado, compras; Excel; cotización PDF y correo | ✅ |
| 9d. REP y bitácora | Complemento de pago 2.0, bitácora con spatie/activitylog, buscador de productos | ✅ |
| 9e. CFDI y seguridad | Validación con XSD del SAT, sello con CSD de pruebas, endurecimiento de seguridad y SECURITY.md | ✅ |
| 9f. Multialmacén | Almacenes, existencias/mínimo/ubicación por almacén, traspasos con tránsito, ventas y compras por almacén | ✅ |
| 9g. Cuentas por pagar | Deuda sobre lo recibido, vencimiento, pagos a proveedores, antigüedad | ✅ |
| 9h. Devoluciones | Devolución parcial, merma, nota de crédito CFDI tipo E, reportes netos | ✅ |
| 9i. Punto de venta | Caja con fondo, cobro con cambio, ticket 80 mm, retiros, corte con conteo | ✅ |
| 9j. Listas de precios | Listas con % general y precios por escalón, precio automático por cliente, descuento con tope, `Descuento` en el CFDI | ✅ |
| 9k. Caja y bancos | Cuentas y cajas, movimientos automáticos, gastos, transferencias, conciliación, flujo de efectivo | ✅ |
| 9l. Importar desde Excel | Productos, clientes y existencias con plantilla, vista previa y errores por fila | ✅ |
| 9. Presentación | Acceso demo por rol, landing, capturas y GIF en el README | ✅ |
| 10. Deploy | Subir a GitHub y publicar una demo en línea | ⏳ |

## Siguientes pasos sugeridos

1. Subir el repo a GitHub (`KevinShalom/MiniERP`) y revisar que el workflow de tests pase en verde.
2. Publicar la demo (Railway, Render o un VPS) con `APP_DEMO=true` para que los reclutadores entren con los usuarios demo.
3. Si cambias pantallas, vuelve a tomar las capturas de `docs/screenshots`.
4. Siguientes mejoras: avisos automáticos con colas (stock bajo, facturas por vencer), timbrado con un PAC en modo pruebas y lotes con caducidad.

## Para explicarlo en una entrevista

- **¿Por qué servicios?** Las reglas de negocio viven en `app/Services`. Livewire y la API llaman a los mismos métodos, así que se prueban una vez y no hay lógica duplicada.
- **¿Cómo evitas que dos ventas vendan el mismo último producto?** `InventoryService::move()` usa una transacción con `lockForUpdate()` sobre el producto. La segunda venta espera, ve el stock actualizado y falla con stock insuficiente.
- **¿Qué pasa si falla la tercera partida de una venta?** Todo está dentro de `DB::transaction`, se hace rollback y no se descuenta nada.
- **¿Cómo manejas varios almacenes?** Cada producto tiene una existencia por almacén (`product_stocks`) y el total vive en `products.stock`. `InventoryService::move()` recibe el almacén, bloquea las dos filas y actualiza ambas en la misma transacción, así el total siempre es la suma. Un traspaso son dos movimientos: salida del origen al enviar y entrada al destino al recibir.
- **¿Es un WMS?** No. Es control de inventario multialmacén con ubicación informativa. Un WMS agregaría lotes, caducidades, surtido por rutas y escaneo de códigos de barras.
- **¿Cómo evitas que un vendedor cambie precios?** El precio lo calcula `PriceResolver` en el servidor con la lista del cliente. Si el usuario no tiene `precios.gestionar`, `SaleService` ignora el precio que llegue y recorta el descuento al tope, aunque la petición venga manipulada.
- **¿De dónde salen los movimientos del banco?** Cada cobro, pago, corte y reembolso llama a `TreasuryService` dentro de su propia transacción y guarda el documento de origen con una relación polimórfica. Si la venta falla, tampoco queda el movimiento.
- **¿Cómo importas sin romper datos?** En dos pasos: primero se analiza todo el archivo sin escribir nada y se muestran los errores por fila; solo si no hay errores se guarda en una transacción, usando los mismos servicios que la pantalla.
- **¿Qué es el kardex?** El historial de movimientos de un producto con el saldo después de cada uno. El stock del producto siempre es igual al último `stock_after`.
- **¿Cómo calculas el costo?** Costo promedio ponderado: `(stock × costo actual + cantidad × costo nuevo) / stock nuevo`.
- **¿PUE vs PPD?** PUE es pago en una sola exhibición (contado). PPD es en parcialidades o diferido (crédito), lleva forma de pago 99 y en la vida real requiere complemento de pago.
- **¿Qué es el complemento de pago?** Un CFDI tipo P que se emite por cada abono a una factura PPD. Relaciona el UUID de la factura, el número de parcialidad, el saldo anterior y el insoluto, y desglosa el IVA proporcional al monto pagado.
- **¿Cómo calculas el margen?** Al confirmar la venta se guarda el costo promedio vigente en cada partida. Si después entra una compra más cara, el margen de ventas pasadas no cambia.
- **¿Está conectado con el SAT?** No, y hay que decirlo así. El XML se valida contra los XSD oficiales del SAT y se sella con el CSD de pruebas (cadena original con el XSLT oficial, firma RSA-SHA256). Lo que falta es el timbrado: mandarlo a un PAC (Finkok, Facturama, SW Sapien…), que lo valida y le asigna el UUID. Eso requiere contratar un PAC y un CSD real, por eso no está en un proyecto de portafolio.
- **¿Cómo sabes que el XML está bien?** Hay pruebas automáticas que lo validan contra el XSD del SAT (estructura, tipos y catálogos) y verifican el sello. Si alguien cambia un solo dato del XML, el sello deja de coincidir; también hay una prueba para eso. El comando `php artisan minierp:validar-cfdi V-000012` lo muestra en vivo.
- **¿Qué validaciones hace el PAC que tú no?** Reglas de negocio del Anexo 20 que no están en el XSD: que el RFC y el nombre del receptor existan en la lista del SAT con ese código postal y régimen, que los totales cuadren exactamente, la vigencia del CSD, etc. El sistema ya aplica varias (nombre sin régimen societario, InformacionGlobal para público en general, PPD con forma de pago 99).
- **¿Es seguro?** Ningún sistema es "completamente seguro", y menos sin una auditoría externa. Lo que sí puedes decir: permisos validados en la ruta y en cada acción de Livewire, consultas parametrizadas (sin inyección SQL), Blade escapa la salida (XSS), CSRF, transacciones con bloqueo para evitar sobreventa, límite de peticiones, cabeceras de seguridad, bitácora y dependencias auditadas. Todo está en SECURITY.md y tiene pruebas.
- **¿Cómo controlas qué ve cada quien?** Cada módulo tiene un permiso de *ver* y otro de *gestionar*, y gestionar implica ver (está en `Support\Permissions`). La ruta pide ver, la pantalla oculta botones y modales sin gestionar, y cada acción vuelve a validar. Los costos son un permiso aparte que también se respeta en el Excel. Además un usuario puede quedar limitado a sus almacenes, y eso se valida también en la API.
- **¿Qué es una nota de crédito?** Un CFDI tipo E que disminuye una factura: por devolución, descuento o bonificación. Se relaciona con la factura original con TipoRelacion 01, siempre es PUE y el receptor usa el uso G02. Si la factura aún tenía saldo, la nota lo reduce (forma de pago 17, compensación); si ya estaba pagada, se le reembolsa al cliente.
- **¿Cómo cuadra el corte de caja?** Efectivo esperado = fondo inicial + ventas en efectivo + entradas − retiros − reembolsos en efectivo. Las ventas con tarjeta o transferencia no entran a la caja física. El cajero cuenta billetes y monedas y la diferencia queda como sobrante o faltante en la bitácora.
- **¿Las ventas de mostrador son otra tabla?** No: son ventas normales (folio, inventario, pago PUE, CFDI) ligadas a un turno de caja. Así el kardex, los reportes y la bitácora no necesitan nada especial.
- **¿Cómo funcionan los roles?** Por jerarquía. Una persona puede tener varios roles y sus permisos se suman. Los roles tienen un orden: solo puedes asignar, quitar o editar roles que estén por debajo de tu rol más alto, y no puedes dar permisos que tú no tienes. Todos tienen `@todos`, cuyos permisos aplican a cualquiera. Así una empresa puede tener un rol de Recursos Humanos que da de alta vendedores pero no puede volverse gerente.

