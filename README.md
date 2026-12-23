<div align="center">

<img src="public/favicon.svg" width="64" alt="MiniERP">

# MiniERP

**ERP ligero para PyMEs mexicanas: inventario multialmacén con kardex, compras, ventas, cobranza, reportes y CFDI 4.0.**

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind-4-06B6D4?logo=tailwindcss&logoColor=white)
![Tests](https://img.shields.io/badge/tests-187%20passing-brightgreen)
![Larastan](https://img.shields.io/badge/Larastan-nivel%205-blueviolet)

[Funcionalidades](#-funcionalidades) · [Capturas](#-recorrido-por-la-app) · [Arquitectura](#-arquitectura) · [Instalación](#-instalación-local) · [API](#-api-rest) · [Pruebas](#-pruebas)

<img src="docs/screenshots/demo-venta.gif" alt="Demo: crear una venta con precio de lista, confirmarla y registrar un pago" width="900">

<sub>Vendedor crea una venta a crédito, la confirma (se descuenta el inventario y se asigna folio) y registra un pago parcial.</sub>

</div>

---

## ✨ Funcionalidades

| | Módulo | Qué hace |
|---|---|---|
| 📦 | **Inventario** | Catálogo con claves SAT, entradas, salidas y ajustes por conteo físico. Cada cambio queda en el **kardex** con el saldo del almacén y el total, y recalcula el **costo promedio ponderado**. |
| 🏬 | **Multialmacén** | Bodegas, sucursales y mostradores con **existencias, mínimo y ubicación por almacén**. **Traspasos** borrador → en tránsito → recibido (con cancelación que regresa la mercancía). Ventas surten desde un almacén y compras se reciben en otro. Alertas de stock bajo por almacén. |
| 🚚 | **Compras** | Proveedores y órdenes de compra: borrador → enviada (folio OC) → **recepción parcial o total**. Cada recepción entra al kardex y recalcula el costo. Botón para generar la OC con todos los productos en stock bajo. |
| 🛒 | **Ventas** | Cotización en borrador → venta confirmada con **folio**. El stock se descuenta en una sola transacción: si un producto no alcanza, no se descuenta nada. Cancelar regresa el inventario. Buscador de productos con autocompletado, PDF de cotización y envío por correo. |
| 🧮 | **Punto de venta** | Pantalla de mostrador: escanear o tocar productos, cobrar en efectivo (con cálculo de cambio), tarjeta o transferencia e **imprimir ticket de 80 mm**. Apertura de caja con fondo, entradas y retiros de efectivo y **corte de caja** con conteo de billetes y monedas, sobrante o faltante. Cada ticket es una venta real con folio, inventario y CFDI. |
| ↩️ | **Devoluciones** | Devolución parcial de una venta: lo que está en buen estado regresa al almacén y lo dañado queda como merma. Genera una **nota de crédito CFDI 4.0 tipo E** relacionada con la factura (TipoRelacion 01), sellada y validada. El importe baja primero el saldo pendiente y el resto se reembolsa. Los reportes descuentan las devoluciones. |
| 🏷️ | **Listas de precios y descuentos** | Listas como *Mayoreo* o *Constructoras* con un % general y **precios especiales por escalón** (por ejemplo $95 desde 1 pieza y $88 desde 12). Cada cliente tiene su lista y el precio sale solo en ventas y punto de venta: precio especial → % de la lista → precio base. Descuento por partida con **tope configurable para vendedores** (10 % por defecto); quien tiene el permiso de precios puede cambiar precios y dar más. El descuento viaja al **CFDI** (atributo `Descuento`) y a las notas de crédito. |
| 💰 | **Cobranza** | Pagos parciales o totales, saldo por cliente y **antigüedad de saldos** (por vencer, 1–30, 31–60, +60 días). Los días de crédito del cliente definen vencimiento y método PUE/PPD. |
| 💳 | **Cuentas por pagar** | Lo recibido de cada orden de compra se vuelve deuda con el proveedor, con vencimiento según sus días de crédito. Pagos parciales o totales, factura del proveedor, antigüedad (vence en 7 días, por vencer, vencido) y saldo por proveedor. |
| 🏦 | **Caja y bancos** | Cuentas de banco y cajas con saldo al día. **Cada cobro, pago a proveedor, corte de caja y reembolso crea su movimiento solo**, en la cuenta que corresponde a la forma de pago. Gastos (renta, nómina, servicios, impuestos), transferencias entre cuentas, **conciliación** contra el estado de cuenta y reporte de **flujo de efectivo** por mes y por categoría. De las cuentas solo se guardan los últimos 4 dígitos. |
| 🧾 | **CFDI 4.0** | XML de la factura (tipo I), de la **nota de crédito (tipo E)** y del **complemento de pago REP 2.0**, **validados contra los XSD oficiales del SAT** y **sellados con el CSD de pruebas del SAT** (cadena original con el XSLT oficial + firma RSA-SHA256). Solo falta el timbre de un PAC para tener validez fiscal. |
| 📈 | **Reportes** | Ventas por mes, por cliente y **margen por producto** (con el costo real al momento de vender), inventario valorizado, compras por proveedor y flujo de efectivo. Todo se **exporta a Excel** con formato. |
| 📥 | **Importar desde Excel** | Carga de **productos, clientes o existencias iniciales** con plantilla descargable. Antes de guardar muestra qué pasará con cada fila (nuevo, se actualiza, sin cambios) y **los errores por fila**: RFC inválido, claves del SAT inexistentes, SKU repetido o almacén sin acceso. Nada se guarda hasta confirmar, y todo entra en una transacción. |
| 🕵️ | **Bitácora** | Quién creó, editó, confirmó, canceló, cobró o recibió cada cosa y cuándo, con el antes y después de cada cambio. |
| 📊 | **Dashboard** | Ventas del mes netas de devoluciones (las mismas cifras que el reporte) vs. el mismo periodo del mes anterior, cuentas por cobrar y por pagar con lo vencido, saldo de caja y bancos, valor del inventario por almacén, ventas de 6 meses y productos más vendidos. Cada rol ve solo sus tarjetas. |
| 🔐 | **Roles y permisos** | **Por jerarquía**: el administrador crea roles con nombre y color, los ordena por jerarquía y a cada persona le da uno o varios (sus permisos se suman). Nadie puede dar, quitar ni editar roles a su nivel o arriba, ni otorgar permisos que no tiene. Todos tienen el rol base `@todos`. Cada módulo separa *ver* de *gestionar*, hay un permiso aparte para **costos y márgenes** y los usuarios pueden quedar **limitados a sus almacenes**. Menú, botones, rutas, acciones de Livewire y API respetan los permisos. |
| 🔌 | **API REST** | Tokens con Sanctum para consultar productos, clientes y ventas, y para crear y confirmar ventas. |

---

## 🖼️ Recorrido por la app

### Inicio de sesión
Cada persona entra con su correo y contraseña. No hay registro abierto: el administrador crea las cuentas y les asigna sus roles. Las cuentas demo están en la sección de [instalación](#-instalación-local).

<img src="docs/screenshots/01-login.png" alt="Inicio de sesión" width="100%">

### Dashboard
<img src="docs/screenshots/02-dashboard.png" alt="Dashboard con KPIs" width="100%">

### Inventario

<table>
<tr>
<td width="50%"><img src="docs/screenshots/03-productos.png" alt="Catálogo de productos"><br><sub><b>Catálogo</b> con búsqueda, filtros por categoría y stock bajo.</sub></td>
<td width="50%"><img src="docs/screenshots/04-producto-form.png" alt="Alta de producto"><br><sub><b>Alta de producto</b> con clave SAT, unidad, IVA y stock inicial (que entra al kardex).</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/05-kardex.png" alt="Kardex de producto"><br><sub><b>Kardex</b>: cada movimiento con su saldo, costo y quién lo hizo.</sub></td>
<td><img src="docs/screenshots/06-movimiento-ajuste.png" alt="Ajuste por conteo físico"><br><sub><b>Ajuste por conteo físico</b>: capturas lo que contaste y el sistema calcula la diferencia.</sub></td>
</tr>
</table>

### Compras

<table>
<tr>
<td width="50%"><img src="docs/screenshots/19-compras.png" alt="Órdenes de compra"><br><sub><b>Órdenes de compra</b> con avance de recepción y alertas de atraso.</sub></td>
<td width="50%"><img src="docs/screenshots/22-oc-sugerida.png" alt="OC sugerida"><br><sub><b>OC sugerida</b>: un clic agrega los productos en stock bajo con la cantidad para reabastecer.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/21-recepcion.png" alt="Recepción de mercancía"><br><sub><b>Recepción parcial</b>: capturas lo que llegó y lo demás queda pendiente.</sub></td>
<td><img src="docs/screenshots/20-compra-detalle.png" alt="Detalle de orden de compra"><br><sub><b>Detalle</b> con lo pedido vs. recibido y cada entrada al kardex.</sub></td>
</tr>
</table>

### Multialmacén

<table>
<tr>
<td width="50%"><img src="docs/screenshots/27-almacenes.png" alt="Almacenes"><br><sub><b>Almacenes</b> con valor, piezas, alertas de stock bajo y traspasos en camino.</sub></td>
<td width="50%"><img src="docs/screenshots/28-traspaso.png" alt="Traspaso en tránsito"><br><sub><b>Traspaso</b> con línea de tiempo: sale del origen, viaja y entra al destino.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/29-kardex-almacenes.png" alt="Existencias por almacén"><br><sub><b>Existencias por almacén</b> con mínimo, ubicación y lo que viene en camino; kardex con saldo por almacén y total.</sub></td>
<td><img src="docs/screenshots/30-traspasos.png" alt="Lista de traspasos"><br><sub><b>Traspasos</b> filtrables por estado y almacén.</sub></td>
</tr>
</table>

### Ventas

<table>
<tr>
<td width="50%"><img src="docs/screenshots/08-venta-nueva.png" alt="Nueva venta"><br><sub><b>Nueva venta</b>: buscador con autocompletado, totales en vivo y aviso si una partida excede el stock.</sub></td>
<td width="50%"><img src="docs/screenshots/18-stock-insuficiente.png" alt="Stock insuficiente"><br><sub><b>Regla de negocio</b>: no deja confirmar si no hay existencias, y no descuenta nada.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/09-venta-detalle.png" alt="Detalle de venta"><br><sub><b>Detalle</b> con descargas PDF/XML, envío por correo y el XML del complemento de pago de cada abono.</sub></td>
<td><img src="docs/screenshots/07-ventas.png" alt="Listado de ventas"><br><sub><b>Listado</b> con filtros por estado, fechas, cliente y estado de cobranza.</sub></td>
</tr>
</table>

### Listas de precios y descuentos

<table>
<tr>
<td width="50%"><img src="docs/screenshots/49-listas-de-precios.png" alt="Listas de precios"><br><sub><b>Listas de precios</b>: % general, precios especiales por escalón con ahorro y margen, y los clientes que usan cada lista.</sub></td>
<td width="50%"><img src="docs/screenshots/50-venta-con-descuento.png" alt="Venta con descuento"><br><sub><b>Venta con descuento</b>: precio de lista, % de descuento por partida y descuento total, igual en el PDF y en el CFDI.</sub></td>
</tr>
</table>

### Punto de venta y corte de caja

<table>
<tr>
<td width="50%"><img src="docs/screenshots/40-punto-de-venta.png" alt="Punto de venta"><br><sub><b>Mostrador</b>: productos más vendidos del almacén, búsqueda o escaneo por SKU, efectivo con montos rápidos y cambio. Atajos F2 y F9.</sub></td>
<td width="50%"><img src="docs/screenshots/41-cobro-cambio.png" alt="Venta cobrada"><br><sub><b>Venta cobrada</b>: cambio a entregar e impresión del ticket.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/46-corte-de-caja.png" alt="Corte de caja"><br><sub><b>Corte de caja</b>: conteo por denominación contra el efectivo esperado (fondo + ventas en efectivo + entradas − retiros − reembolsos).</sub></td>
<td><img src="docs/screenshots/43-cortes-de-caja.png" alt="Historial de cortes"><br><sub><b>Historial de cortes</b> para el supervisor, con faltantes y sobrantes; el cajero solo ve los suyos.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/44-detalle-corte.png" alt="Detalle de un turno"><br><sub><b>Detalle del turno</b>: tickets, formas de pago, retiros y reembolsos.</sub></td>
<td align="center"><img src="docs/screenshots/42-ticket.png" alt="Ticket" width="300"><br><sub><b>Ticket de 80 mm</b> listo para impresora térmica.</sub></td>
</tr>
</table>

### Devoluciones y notas de crédito

<table>
<tr>
<td width="50%"><img src="docs/screenshots/37-devolucion.png" alt="Devolución"><br><sub><b>Devolución parcial</b>: piezas por partida, regreso al almacén o merma, y vista previa de cuánto baja el saldo y cuánto se reembolsa.</sub></td>
<td width="50%"><img src="docs/screenshots/38-devoluciones.png" alt="Notas de crédito"><br><sub><b>Notas de crédito</b> con PDF y XML CFDI tipo E.</sub></td>
</tr>
</table>

### Cuentas por pagar

<table>
<tr>
<td width="50%"><img src="docs/screenshots/35-cuentas-por-pagar.png" alt="Cuentas por pagar"><br><sub><b>Antigüedad</b> de lo que se debe a proveedores y saldo por proveedor (vencido en rojo).</sub></td>
<td width="50%"><img src="docs/screenshots/36-pago-proveedor.png" alt="Pago a proveedor"><br><sub><b>Pago a proveedor</b> con referencia y factura del proveedor; no permite pagar más de lo recibido.</sub></td>
</tr>
</table>

### Caja y bancos

<table>
<tr>
<td width="50%"><img src="docs/screenshots/51-caja-y-bancos.png" alt="Caja y bancos"><br><sub><b>Saldos por cuenta</b>, flujo de 6 meses y movimientos con su origen (venta, pago, corte) y conciliación.</sub></td>
<td width="50%"><img src="docs/screenshots/52-registrar-gasto.png" alt="Registrar gasto"><br><sub><b>Registrar gasto</b> por categoría; no deja sacar más de lo que hay en la cuenta.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/53-flujo-de-efectivo.png" alt="Flujo de efectivo"><br><sub><b>Flujo de efectivo</b> por mes y por categoría, exportable a Excel.</sub></td>
<td><img src="docs/screenshots/54-importar-excel.png" alt="Importar desde Excel"><br><sub><b>Importar desde Excel</b>: vista previa con el resultado y los errores de cada fila antes de guardar.</sub></td>
</tr>
</table>

### Cobranza

<table>
<tr>
<td width="50%"><img src="docs/screenshots/10-cuentas-por-cobrar.png" alt="Cuentas por cobrar"><br><sub><b>Antigüedad de saldos</b>: cada tarjeta filtra la tabla.</sub></td>
<td width="50%"><img src="docs/screenshots/11-pago.png" alt="Registrar pago"><br><sub><b>Registrar pago</b> con forma de pago del SAT; no permite pagar más del saldo.</sub></td>
</tr>
</table>

### Reportes

<table>
<tr>
<td width="50%"><img src="docs/screenshots/23-reporte-ventas.png" alt="Reporte de ventas"><br><sub><b>Ventas por mes</b> con costo, margen bruto y ticket promedio.</sub></td>
<td width="50%"><img src="docs/screenshots/24-reporte-margen.png" alt="Margen por producto"><br><sub><b>Margen por producto</b> calculado con el costo vigente al vender.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/25-reporte-inventario.png" alt="Inventario valorizado"><br><sub><b>Inventario valorizado</b> a costo y a precio de venta.</sub></td>
<td><img src="docs/screenshots/26-bitacora.png" alt="Bitácora"><br><sub><b>Bitácora</b> filtrable por módulo y usuario.</sub></td>
</tr>
</table>

Cada reporte se descarga en Excel (Laravel Excel) con encabezados, filtros, fila congelada y formato de moneda.

### CFDI 4.0: factura y complemento de pago

> **¿Está conectado con el SAT?** No. El sistema genera el XML con la estructura del Anexo 20, lo valida contra los esquemas XSD oficiales del SAT (estructura, tipos y catálogos) y lo sella con el Certificado de Sello Digital de pruebas que publica el SAT. Lo único que falta para que una factura sea fiscalmente válida es el **timbrado**: enviarla a un PAC, que la valida y le asigna el folio fiscal (UUID). Ese paso requiere contratar un PAC y un CSD real.

```bash
php artisan minierp:validar-cfdi V-000012
# Estructura (XSD oficial del SAT): válida
# Sello digital (CSD): correcto
# Timbre fiscal (PAC): no aplica, el sistema no está conectado a un PAC
```


<table>
<tr>
<td width="50%"><img src="docs/screenshots/17-factura-pdf.png" alt="PDF de la factura"></td>
<td width="50%">

```xml
<cfdi:Comprobante Version="4.0" Serie="V" Folio="000067"
    FormaPago="99" MetodoPago="PPD" SubTotal="1150.00"
    Total="1334.00" Moneda="MXN" TipoDeComprobante="I"
    Exportacion="01" LugarExpedicion="44100">
  <cfdi:Emisor Rfc="EKU9003173C9" RegimenFiscal="601"/>
  <cfdi:Receptor Rfc="MIZ180705AB1" UsoCFDI="G01"
      DomicilioFiscalReceptor="45130"
      RegimenFiscalReceptor="601"/>
  <cfdi:Conceptos>
    <cfdi:Concepto ClaveProdServ="27112700"
        ClaveUnidad="H87" Cantidad="1"
        ValorUnitario="1150.00" Importe="1150.00"
        ObjetoImp="02"> … </cfdi:Concepto>
  </cfdi:Conceptos>
  <cfdi:Impuestos TotalImpuestosTrasladados="184.00"> … 
</cfdi:Comprobante>
```

</td>
</tr>
</table>

Por cada abono a una venta PPD se genera el **complemento de pago (REP 2.0)**:

```xml
<cfdi:Comprobante Version="4.0" TipoDeComprobante="P" Moneda="XXX" SubTotal="0" Total="0" …>
  <cfdi:Receptor … UsoCFDI="CP01"/>
  <cfdi:Complemento>
    <pago20:Pagos Version="2.0">
      <pago20:Totales MontoTotalPagos="500.00" TotalTrasladosBaseIVA16="431.03" TotalTrasladosImpuestoIVA16="68.97"/>
      <pago20:Pago FechaPago="2026-12-12T12:00:00" FormaDePagoP="03" MonedaP="MXN" Monto="500.00">
        <pago20:DoctoRelacionado IdDocumento="2C6FF7C5-…" Serie="V" Folio="000092" NumParcialidad="1"
            ImpSaldoAnt="883.92" ImpPagado="500.00" ImpSaldoInsoluto="383.92" ObjetoImpDR="02"> … </pago20:DoctoRelacionado>
        …
```

### Roles, permisos y control de vista

<table>
<tr>
<td width="50%"><img src="docs/screenshots/31-roles-permisos.png" alt="Roles y permisos"><br><sub><b>Roles por jerarquía</b> con su color y miembros; los permisos se activan con interruptores. Gestionar incluye ver.</sub></td>
<td width="50%"><img src="docs/screenshots/32-nuevo-rol.png" alt="Nuevo rol"><br><sub><b>Crear rol</b> al instante, con color y vista previa. Los cambios se guardan desde la barra de "cambios sin guardar".</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/47-rol-miembros.png" alt="Miembros del rol"><br><sub><b>Miembros del rol</b>: agregar o quitar personas desde el propio rol.</sub></td>
<td><img src="docs/screenshots/48-matriz-permisos.png" alt="Comparar roles"><br><sub><b>Comparar</b>: matriz de permisos de todos los roles.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/33-usuarios-almacenes.png" alt="Usuarios con varios roles"><br><sub><b>Usuarios</b>: varios roles por persona (con "+" para agregar y "×" para quitar), color de su rol más alto y almacenes donde opera.</sub></td>
<td><img src="docs/screenshots/34-vendedor-sin-costos.png" alt="Vendedor sin costos"><br><sub><b>Vendedor</b>: ve precios y existencias, pero no costos ni márgenes.</sub></td>
</tr>
<tr>
<td width="50%"><img src="docs/screenshots/14-rol-almacen.png" alt="Vista del rol almacén"><br><sub><b>Rol almacén</b>: inventario, compras y sus reportes; el dashboard oculta ventas y cobranza.</sub></td>
<td width="50%"><img src="docs/screenshots/45-dashboard-cajero.png" alt="Dashboard del cajero"><br><sub><b>Rol cajero</b>: solo caja, cortes y catálogo; el dashboard muestra su turno.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/12-cliente-validacion.png" alt="Validación de RFC"><br><sub><b>Validaciones en español</b>, incluido el formato del RFC.</sub></td>
<td><img src="docs/screenshots/15-dashboard-dark.png" alt="Modo oscuro"><br><sub><b>Modo oscuro</b> desde Configuración → Apariencia.</sub></td>
</tr>
</table>

<p align="center"><img src="docs/screenshots/16-movil.png" alt="Vista móvil" width="260"><br><sub>Diseño responsivo</sub></p>

---

## 🏗️ Arquitectura

```
app/
├── Services/                 ← Reglas de negocio (la UI y la API sólo las llaman)
│   ├── InventoryService          Único punto donde cambia el stock, por almacén (transacción + lockForUpdate)
│   ├── TransferService           Traspasos borrador → en tránsito → recibido / cancelado
│   ├── SaleService               Borrador → confirmada → pagos / cancelación
│   ├── PurchaseService           OC borrador → enviada → recepción parcial / total
│   ├── PayablesService           Pagos a proveedores sobre lo recibido
│   ├── ReturnService             Devolución parcial → nota de crédito, regreso a almacén o merma
│   ├── CashRegisterService       Apertura de caja, cobro en mostrador, retiros y corte
│   ├── PriceResolver             Precio especial por escalón → % de la lista → precio base
│   ├── TreasuryService           Movimientos de caja y bancos, transferencias, conciliación y flujo
│   ├── Import/ImportService      Excel → vista previa validada por fila → guardado en transacción
│   ├── CfdiXmlBuilder            Venta → XML CFDI 4.0 tipo I
│   ├── CreditNoteXmlBuilder      Nota de crédito → XML CFDI 4.0 tipo E
│   ├── PaymentComplementBuilder  Pago → XML REP (Pagos 2.0)
│   ├── Cfdi/CfdiSealer           Cadena original (XSLT del SAT) + sello RSA-SHA256 con el CSD
│   ├── Cfdi/CfdiValidator        Validación contra los XSD oficiales del SAT
│   └── AuditLog                  Eventos de negocio → bitácora (spatie/activitylog)
├── Support/Permissions       ← Catálogo único de permisos, permisos implícitos y roles base
├── Reports/ReportQueries     ← Una sola fuente para la pantalla y el Excel
├── Livewire/                 ← Pantallas (componentes de clase) + ProductPicker reutilizable
├── Http/Controllers/Api/     ← API REST + Resources
├── Enums/                    ← MovementType, SaleStatus, PaymentStatus
└── Exceptions/BusinessRuleException  ← La UI lo muestra como alerta; la API responde 422
```

**Decisiones técnicas**

- **El stock nunca se edita directo.** Todo pasa por `InventoryService::move()`, que bloquea la fila del producto y la de su existencia en el almacén (`lockForUpdate`, siempre en el mismo orden para evitar bloqueos cruzados), valida que ese almacén no quede negativo y escribe el movimiento. Así el kardex siempre cuadra y el total del producto es siempre la suma de sus almacenes.
- **Multialmacén sin duplicar lógica.** Ventas, compras, ajustes y traspasos llaman al mismo `move()` indicando el almacén. Un traspaso son dos movimientos (salida del origen al enviar, entrada al destino al recibir); mientras viaja, la mercancía no cuenta en ningún almacén. El costo promedio es por producto, igual en todos los almacenes.
- **Transacciones en la confirmación.** Una venta con 3 productos descuenta los 3 o ninguno.
- **Lógica fuera de la vista.** Livewire y la API usan los mismos servicios, por eso las reglas se prueban una sola vez.
- **Costo congelado al vender.** Cada partida guarda el costo promedio vigente al confirmar, así el margen histórico no cambia cuando entran compras nuevas.
- **Reportes con una sola fuente.** `ReportQueries` alimenta la pantalla y la exportación a Excel: lo que ves es lo que descargas.
- **CFDI verificable.** `CfdiValidator` valida contra los XSD del SAT, `CfdiSealer` genera la cadena original con el XSLT oficial y firma con el CSD; las pruebas comprueban que cualquier cambio al XML invalida el sello.
- **Permisos en un solo lugar.** `Support\Permissions` define el catálogo, qué permiso implica otro y los roles base; el seeder, el editor de roles y las pruebas leen de ahí. Las restricciones por almacén se validan también en los servicios que llama la API.
- **Una venta de mostrador es una venta normal.** El punto de venta llama a `SaleService` (folio, inventario, pago PUE) y solo agrega el turno de caja, así el corte cuadra con ventas, kardex y bitácora.
- **La nota de crédito no reescribe la venta.** Guarda su propio importe, lo aplica primero al saldo (`credited_total`) y los reportes la restan en el mes en que se emite; el REP considera las notas previas al calcular el saldo anterior.
- **El precio lo decide el servidor.** `PriceResolver` calcula el precio con la lista del cliente y `SaleService` ignora el precio que manda un vendedor sin permiso y recorta su descuento al tope, aunque alguien manipule la petición.
- **La tesorería se alimenta sola.** Cobros, pagos, cortes y reembolsos llaman a `TreasuryService` dentro de su misma transacción, con el documento como origen (relación polimórfica). Las ventas de mostrador no entran una por una: el corte deposita el efectivo neto en la caja y lo cobrado con tarjeta en el banco.
- **Importar en dos pasos.** `ImportService` primero analiza todo el archivo sin escribir nada; solo si ninguna fila tiene error guarda, en una transacción y usando los mismos servicios (las existencias entran por `InventoryService`, así quedan en el kardex).
- **Montos redondeados por partida**, como lo pide el SAT, para que `SubTotal + Impuestos = Total` en el XML.

### Modelo de datos

```mermaid
erDiagram
    categories ||--o{ products : agrupa
    warehouses ||--o{ product_stocks : guarda
    products ||--o{ product_stocks : existencias
    warehouses ||--o{ transfers : "origen / destino"
    transfers ||--|{ transfer_items : contiene
    transfers ||--o{ stock_movements : genera
    suppliers ||--o{ purchase_orders : surte
    purchase_orders ||--|{ purchase_order_items : contiene
    products ||--o{ purchase_order_items : ""
    purchase_orders ||--o{ stock_movements : genera
    products ||--o{ stock_movements : kardex
    products ||--o{ sale_items : ""
    customers ||--o{ sales : compra
    sales ||--|{ sale_items : contiene
    sales ||--o{ payments : recibe
    sales ||--o{ stock_movements : genera
    sales ||--o{ credit_notes : "devoluciones"
    credit_notes ||--|{ credit_note_items : contiene
    purchase_orders ||--o{ supplier_payments : "se paga"
    cash_sessions ||--o{ sales : "tickets"
    cash_sessions ||--o{ cash_movements : "entradas / retiros"
    price_lists ||--o{ price_list_items : "precios por escalón"
    price_lists ||--o{ customers : asigna
    bank_accounts ||--o{ bank_transactions : movimientos
    bank_transactions }o--o| payments : "origen (polimórfico)"
    users ||--o{ sales : registra
    users }o--o{ warehouses : "opera en"

    products {
        string sku UK
        string sat_product_key
        string sat_unit_key
        decimal cost "promedio ponderado"
        decimal price
        decimal tax_rate
        int stock
        int min_stock
    }
    stock_movements {
        string type "entrada|salida|ajuste|venta|compra|traspaso|cancelacion"
        int stock_after "saldo del almacén"
        int total_after "saldo total"
        int quantity "con signo"
        decimal unit_cost
    }
    customers {
        string rfc
        string tax_regime
        string cfdi_use
        string zip_code
        int credit_days
    }
    sales {
        string folio UK
        string status "borrador|confirmada|cancelada"
        date issued_at
        date due_date
        string payment_method "PUE|PPD"
        decimal total
        decimal paid_total
    }
```

---

## 🚀 Instalación local

Requisitos: PHP 8.2+ (con las extensiones `intl`, `gd`, `zip` y `xsl`; esta última se usa para sellar el CFDI) y Composer. Node 20+ para compilar los estilos.

```bash
git clone https://github.com/KevinShalom/MiniERP.git
cd MiniERP
composer install
cp .env.example .env          # Windows PowerShell: copy .env.example .env
php artisan key:generate
php artisan migrate --seed    # SQLite con 6 meses de datos demo
npm install && npm run build
php artisan serve
```

Abre http://127.0.0.1:8000 y entra con cualquiera de estas cuentas:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@minierp.test` | `password` |
| Vendedor | `vendedor@minierp.test` | `password` |
| Almacén | `almacen@minierp.test` | `password` |
| Cajero (solo mostrador) | `cajero@minierp.test` | `password` |
| Finanzas | `finanzas@minierp.test` | `password` |
| Gerente | `gerente@minierp.test` | `password` |
| Vendedor **y** Cajero, solo sucursal SUC | `sucursal@minierp.test` | `password` |

> Con `APP_DEMO=true` aparece un aviso de demo, los roles base quedan de solo lectura y `php artisan minierp:reset-demo` restaura los datos (se programa cada noche). El registro abierto está apagado; se activa con `MINIERP_REGISTRATION=true` y quien se registra entra solo con `@todos` hasta que un administrador le dé roles. El tope de descuento para vendedores se cambia con `MINIERP_MAX_DESCUENTO` (10 por defecto).

### Docker (MySQL)

```bash
php artisan key:generate --show   # copia el valor
APP_KEY=base64:... docker compose up --build
```

La app queda en http://localhost:8080 con MySQL 8.4 y datos demo.

---

## 🔌 API REST

```bash
php artisan minierp:token vendedor@minierp.test
```

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/api/products` | Lista (filtros `search`, `low_stock`, `category_id`) |
| GET | `/api/products/{id}` | Detalle |
| GET | `/api/customers` | Clientes |
| GET | `/api/sales` | Ventas (filtro `status`) |
| GET | `/api/sales/{id}` | Detalle con partidas |
| POST | `/api/sales` | Crea borrador |
| POST | `/api/sales/{id}/confirm` | Confirma (422 si no hay stock) |

```bash
curl -X POST http://127.0.0.1:8000/api/sales \
  -H "Authorization: Bearer <token>" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"customer_id":1,"items":[{"product_id":3,"quantity":2}]}'
```

---

## 🧪 Pruebas

```bash
php artisan test
```

**187 pruebas** cubren:

- Kardex, costo promedio ponderado y ajustes por conteo
- Flujo de ventas: totales con IVA, confirmación, **rollback por stock insuficiente**, cancelación y pagos que exceden el saldo
- Multialmacén: existencias por almacén, total = suma, traspasos (envío, recepción, cancelación, rollback por falta de stock), mínimos por almacén, ventas y compras ligadas a un almacén
- Compras: recepción parcial y total, costo promedio, no recibir de más, no cancelar con mercancía recibida, OC sugerida
- XML CFDI 4.0 y **complemento de pago** (parcialidad, saldos e IVA proporcional), **validados contra el XSD del SAT** y con verificación del sello
- Seguridad: permisos en acciones de Livewire, cabeceras HTTP, límite de peticiones a la API y cuentas demo protegidas
- Reportes (margen con costo congelado), exportación a Excel, cotización PDF y envío por correo
- Permisos por rol en rutas, componentes Livewire, reportes y API; buscador de productos; bitácora
- Roles por jerarquía: `@todos` automático, permisos que se suman entre varios roles, jerarquía (no administrar roles ni usuarios a tu nivel o arriba, no otorgar permisos que no tienes), crear, duplicar, reordenar y borrar roles, miembros; login por correo; costos ocultos en pantalla y en Excel, usuarios limitados a sus almacenes en Livewire y API
- Cuentas por pagar: deuda sobre lo recibido, vencimiento, pagos parciales, no pagar de más
- Devoluciones: regreso a almacén y merma, aplicación al saldo o reembolso, XML tipo E válido contra el XSD (también a público en general), REP con notas previas y reportes netos
- Listas de precios: escalones, % general, precio base sin lista, tope de descuento para vendedores, precio que no se puede alterar sin permiso y `Descuento` en el CFDI validado contra el XSD
- Caja y bancos: movimientos automáticos de cobros, pagos, cortes y reembolsos, transferencias, no sobregirar, conciliación y flujo de efectivo
- Importar desde Excel: crear y actualizar productos, errores por fila (RFC, claves SAT, SKU repetido, columnas faltantes), existencias por almacén, almacenes sin acceso y permisos por tipo
- Punto de venta: cobro con cambio, una caja por cajero, retiros, reembolsos en efectivo, corte con sobrante o faltante, tickets y permisos de supervisor

En cada push GitHub Actions corre las pruebas, **Larastan nivel 5** y Laravel Pint. La imagen Docker se probó con MySQL 8.4.

---

## 🔒 Seguridad

Permisos validados en rutas y en cada acción de Livewire, consultas parametrizadas, escape de salida, CSRF, transacciones con bloqueo de fila, límite de peticiones, cabeceras de seguridad, bitácora y dependencias sin vulnerabilidades conocidas. El detalle y lo que queda fuera de alcance está en [SECURITY.md](SECURITY.md).

## 🗺️ Roadmap

- [x] Compras y proveedores con recepción parcial
- [x] Complemento de pago (REP 2.0) para ventas PPD
- [x] Reportes exportables a Excel
- [x] Bitácora de auditoría
- [x] Sello digital con CSD y validación contra el XSD del SAT
- [ ] Timbrado real con un PAC en modo sandbox
- [x] Devoluciones y notas de crédito (CFDI tipo E)
- [x] Cuentas por pagar
- [x] Punto de venta con corte de caja
- [x] Roles personalizados, permiso de costos y usuarios por almacén
- [x] Listas de precios y descuentos
- [x] Caja y bancos (flujo de efectivo)
- [x] Importar productos, clientes y existencias desde Excel
- [x] Multialmacén con traspasos y ubicaciones
- [ ] Lotes, caducidades y escaneo de códigos de barras (WMS)

---

<sub>Las claves SAT del catálogo demo son aproximadas, los RFC de clientes son ficticios y el emisor usa el RFC y el CSD de pruebas que publica el SAT (EKU9003173C9).</sub>

<div align="center"><sub>Hecho por <a href="https://github.com/KevinShalom">Kevin Herrera</a></sub></div>
