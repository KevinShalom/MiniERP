# Plan del proyecto MiniERP

## Estado

| Fase | Contenido | Estado |
|---|---|---|
| 1. Inventario | Categorías, productos con claves SAT, kardex, entradas/salidas/ajustes, costo promedio | ✅ |
| 2. Ventas | Borrador, confirmación con folio y descuento de stock, cancelación | ✅ |
| 3. Roles | admin / vendedor / almacen con Spatie Permission | ✅ |
| 4. Cobranza | Pagos parciales, saldos, antigüedad de saldos | ✅ |
| 5. Dashboard | KPIs, gráfica de 6 meses, top productos, stock bajo | ✅ |
| 6. CFDI | XML 4.0 (sin timbrar) y PDF | ✅ |
| 7. API | Sanctum + Resources + comando para generar tokens | ✅ |
| 8. Calidad | 80 pruebas, Larastan nivel 5, Pint, GitHub Actions, Docker probado con MySQL | ✅ |
| 9b. Compras | Proveedores, OC con recepción parcial, OC sugerida por stock bajo | ✅ |
| 9c. Reportes | Ventas, margen, inventario valorizado, compras; Excel; cotización PDF y correo | ✅ |
| 9d. REP y bitácora | Complemento de pago 2.0, bitácora con spatie/activitylog, buscador de productos | ✅ |
| 9. Presentación | Acceso demo por rol, landing, capturas y GIF en el README | ✅ |
| 10. Deploy | Subir a GitHub y publicar una demo en línea | ⏳ |

## Siguientes pasos sugeridos

1. Subir el repo a GitHub (`KevinShalom/MiniERP`) y revisar que el workflow de tests pase en verde.
2. Publicar la demo (Railway, Render o un VPS) con `APP_DEMO=true` para que los reclutadores entren con los usuarios demo.
3. Si cambias pantallas, vuelve a tomar las capturas de `docs/screenshots`.
4. Elegir una mejora del roadmap y hacerla tú solo: **devoluciones / notas de crédito** es la más natural (reusa `InventoryService` y el builder de CFDI).

## Para explicarlo en una entrevista

- **¿Por qué servicios?** Las reglas de negocio viven en `app/Services`. Livewire y la API llaman a los mismos métodos, así que se prueban una vez y no hay lógica duplicada.
- **¿Cómo evitas que dos ventas vendan el mismo último producto?** `InventoryService::move()` usa una transacción con `lockForUpdate()` sobre el producto. La segunda venta espera, ve el stock actualizado y falla con stock insuficiente.
- **¿Qué pasa si falla la tercera partida de una venta?** Todo está dentro de `DB::transaction`, se hace rollback y no se descuenta nada.
- **¿Qué es el kardex?** El historial de movimientos de un producto con el saldo después de cada uno. El stock del producto siempre es igual al último `stock_after`.
- **¿Cómo calculas el costo?** Costo promedio ponderado: `(stock × costo actual + cantidad × costo nuevo) / stock nuevo`.
- **¿PUE vs PPD?** PUE es pago en una sola exhibición (contado). PPD es en parcialidades o diferido (crédito), lleva forma de pago 99 y en la vida real requiere complemento de pago.
- **¿Qué es el complemento de pago?** Un CFDI tipo P que se emite por cada abono a una factura PPD. Relaciona el UUID de la factura, el número de parcialidad, el saldo anterior y el insoluto, y desglosa el IVA proporcional al monto pagado.
- **¿Cómo calculas el margen?** Al confirmar la venta se guarda el costo promedio vigente en cada partida. Si después entra una compra más cara, el margen de ventas pasadas no cambia.
- **¿Por qué el XML no tiene validez?** Falta sellarlo con el CSD del emisor y timbrarlo con un PAC. El builder genera la estructura; el timbrado sería el siguiente paso.
