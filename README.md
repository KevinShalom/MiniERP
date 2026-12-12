<div align="center">

<img src="public/favicon.svg" width="64" alt="MiniERP">

# MiniERP

**ERP ligero para PyMEs mexicanas: inventario con kardex, ventas, cuentas por cobrar y pre-factura CFDI 4.0.**

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind-4-06B6D4?logo=tailwindcss&logoColor=white)
![Tests](https://img.shields.io/badge/tests-60%20passing-brightgreen)

[Funcionalidades](#-funcionalidades) · [Capturas](#-recorrido-por-la-app) · [Arquitectura](#-arquitectura) · [Instalación](#-instalación-local) · [API](#-api-rest) · [Pruebas](#-pruebas)

<img src="docs/screenshots/demo-venta.gif" alt="Demo: crear una venta, confirmarla y registrar un pago" width="900">

<sub>Vendedor crea una venta a crédito, la confirma (se descuenta el inventario y se asigna folio) y registra un pago parcial.</sub>

</div>

---

## ✨ Funcionalidades

| | Módulo | Qué hace |
|---|---|---|
| 📦 | **Inventario** | Catálogo con claves SAT, entradas, salidas y ajustes por conteo físico. Cada cambio queda en el **kardex** con el saldo resultante y recalcula el **costo promedio ponderado**. Alertas de stock mínimo. |
| 🛒 | **Ventas** | Cotización en borrador → venta confirmada con **folio**. El stock se descuenta en una sola transacción: si un producto no alcanza, no se descuenta nada. Cancelar regresa el inventario. |
| 💰 | **Cobranza** | Pagos parciales o totales, saldo por cliente y **antigüedad de saldos** (por vencer, 1–30, 31–60, +60 días). Los días de crédito del cliente definen vencimiento y método PUE/PPD. |
| 🧾 | **CFDI 4.0** | Genera el XML con la estructura del Anexo 20 (emisor, receptor, conceptos, traslados de IVA) y el PDF de la representación impresa. Sin sello ni timbre: listo para enviarse a un PAC. |
| 📊 | **Dashboard** | Ventas del mes vs. mismo periodo anterior, cartera vencida, valor del inventario, ventas de 6 meses y productos más vendidos. |
| 🔐 | **Roles** | `admin`, `vendedor` y `almacen` con Spatie Permission: el menú, los botones, las rutas y la API respetan el rol. |
| 🔌 | **API REST** | Tokens con Sanctum para consultar productos, clientes y ventas, y para crear y confirmar ventas. |

---

## 🖼️ Recorrido por la app

### Acceso con un clic por rol
Pensado para que cualquiera pruebe la demo sin escribir contraseñas. Un banner permite cambiar de rol en cualquier momento.

<img src="docs/screenshots/01-login.png" alt="Login con acceso demo por rol" width="100%">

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

### Ventas

<table>
<tr>
<td width="50%"><img src="docs/screenshots/08-venta-nueva.png" alt="Nueva venta"><br><sub><b>Nueva venta</b>: totales en vivo y aviso si una partida excede el stock.</sub></td>
<td width="50%"><img src="docs/screenshots/18-stock-insuficiente.png" alt="Stock insuficiente"><br><sub><b>Regla de negocio</b>: no deja confirmar si no hay existencias, y no descuenta nada.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/09-venta-detalle.png" alt="Detalle de venta"><br><sub><b>Detalle</b> con datos fiscales del cliente, condiciones y descargas PDF/XML.</sub></td>
<td><img src="docs/screenshots/07-ventas.png" alt="Listado de ventas"><br><sub><b>Listado</b> con filtros por estado, fechas, cliente y estado de cobranza.</sub></td>
</tr>
</table>

### Cobranza

<table>
<tr>
<td width="50%"><img src="docs/screenshots/10-cuentas-por-cobrar.png" alt="Cuentas por cobrar"><br><sub><b>Antigüedad de saldos</b>: cada tarjeta filtra la tabla.</sub></td>
<td width="50%"><img src="docs/screenshots/11-pago.png" alt="Registrar pago"><br><sub><b>Registrar pago</b> con forma de pago del SAT; no permite pagar más del saldo.</sub></td>
</tr>
</table>

### Pre-factura CFDI 4.0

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

### Roles, validaciones y más

<table>
<tr>
<td width="50%"><img src="docs/screenshots/14-rol-almacen.png" alt="Vista del rol almacén"><br><sub><b>Rol almacén</b>: sólo ve inventario; el dashboard oculta ventas y cobranza.</sub></td>
<td width="50%"><img src="docs/screenshots/13-usuarios.png" alt="Usuarios y roles"><br><sub><b>Usuarios y roles</b>: el admin cambia roles y ve los permisos de cada uno.</sub></td>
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
│   ├── InventoryService          Único punto donde cambia el stock (transacción + lockForUpdate)
│   ├── SaleService               Borrador → confirmada → pagos / cancelación
│   └── CfdiXmlBuilder            Venta → XML CFDI 4.0
├── Livewire/                 ← Pantallas (componentes de clase)
├── Http/Controllers/Api/     ← API REST + Resources
├── Enums/                    ← MovementType, SaleStatus, PaymentStatus
└── Exceptions/BusinessRuleException  ← La UI lo muestra como alerta; la API responde 422
```

**Decisiones técnicas**

- **El stock nunca se edita directo.** Todo pasa por `InventoryService::move()`, que bloquea la fila del producto (`lockForUpdate`), valida que no quede negativo y escribe el movimiento. Así el kardex siempre cuadra con el stock, aunque dos ventas lleguen al mismo tiempo.
- **Transacciones en la confirmación.** Una venta con 3 productos descuenta los 3 o ninguno.
- **Lógica fuera de la vista.** Livewire y la API usan los mismos servicios, por eso las reglas se prueban una sola vez.
- **Montos redondeados por partida**, como lo pide el SAT, para que `SubTotal + Impuestos = Total` en el XML.

### Modelo de datos

```mermaid
erDiagram
    categories ||--o{ products : agrupa
    products ||--o{ stock_movements : kardex
    products ||--o{ sale_items : ""
    customers ||--o{ sales : compra
    sales ||--|{ sale_items : contiene
    sales ||--o{ payments : recibe
    sales ||--o{ stock_movements : genera
    users ||--o{ sales : registra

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
        string type "entrada|salida|ajuste|venta|cancelacion"
        int quantity "con signo"
        int stock_after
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

Requisitos: PHP 8.2+ y Composer. Node 20+ sólo si vas a modificar estilos.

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

Abre http://127.0.0.1:8000 y usa los botones de acceso demo, o entra con:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@minierp.test` | `password` |
| Vendedor | `vendedor@minierp.test` | `password` |
| Almacén | `almacen@minierp.test` | `password` |

> Con `APP_DEMO=true` se muestran los accesos con un clic y `php artisan minierp:reset-demo` restaura los datos (se programa cada noche).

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

**60 pruebas** cubren:

- Kardex, costo promedio ponderado y ajustes por conteo
- Flujo de ventas: totales con IVA, confirmación, **rollback por stock insuficiente**, cancelación y pagos que exceden el saldo
- Estructura y totales del XML CFDI 4.0
- Permisos por rol en rutas, componentes Livewire y API
- Pantallas Livewire (alta de producto, venta, pago) y descargas PDF/XML

GitHub Actions corre las pruebas y Laravel Pint en cada push.

---

## 🗺️ Roadmap

- [ ] Compras y proveedores (órdenes de compra que generan entradas)
- [ ] Timbrado real con un PAC en modo sandbox
- [ ] Complemento de pago (REP) para ventas PPD
- [ ] Exportar reportes a Excel
- [ ] Multi-almacén

---

<sub>Las claves SAT del catálogo demo son aproximadas, los RFC de clientes son ficticios y el emisor usa el RFC de pruebas del SAT.</sub>

<div align="center"><sub>Hecho por <a href="https://github.com/KevinShalom">Kevin Herrera</a></sub></div>
