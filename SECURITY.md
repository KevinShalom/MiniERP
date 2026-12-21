# Seguridad en MiniERP

Este documento resume qué protege el sistema, cómo y qué queda fuera de alcance.
Es un proyecto de portafolio: aplica las prácticas estándar de Laravel y OWASP, pero
**no ha pasado por una auditoría o prueba de penetración profesional**.

## Qué está cubierto

| Riesgo | Cómo se mitiga |
|---|---|
| Acceso indebido | Autenticación de Laravel y permisos con Spatie Permission. Cada ruta exige su permiso **y** cada componente Livewire lo vuelve a validar en `mount()` y en cada acción (`$this->authorize()`), además de registrar el middleware de permisos como persistente para las peticiones de Livewire. Probado en `tests/Feature/Erp/SecurityTest.php`. |
| Control de vista | Cada módulo separa *ver* de *gestionar*: un rol de solo lectura ve las pantallas sin botones ni modales de edición, y las acciones fallan con 403 aunque se llamen a mano. El permiso `costos.ver` oculta costos, márgenes y valor del inventario en pantallas, reportes y exportaciones a Excel, y sin él el formulario de producto no puede cambiar el costo. |
| Acceso por almacén | Un usuario puede quedar limitado a ciertos almacenes: no ve ventas, compras, traspasos ni movimientos de otros, no abre su detalle ni sus PDF/XML (403), y no puede vender, recibir, traspasar, ajustar, devolver ni abrir caja ahí. Se valida en Livewire, en los documentos y en la API. |
| Roles y jerarquía | Solo con `usuarios.gestionar`. Nadie puede dar, quitar ni editar roles a su nivel o arriba de su rol más alto, ni editar usuarios con un rol igual o superior, ni otorgar permisos que no tiene. Solo un administrador nombra a otro administrador, nadie cambia sus propios roles y los roles base no se borran. Cada asignación y cambio de permisos queda en la bitácora. |
| Cuentas | No hay acceso con un clic ni registro abierto: cada persona entra con su correo y contraseña, y las cuentas las crea un administrador. |
| Caja | Una sola caja abierta por cajero; solo quien la abrió cobra en ella; el corte lo hace el cajero o un supervisor (`caja.supervisar`); no se puede retirar más efectivo del que hay. El cajero solo ve sus turnos y tickets. |
| Precios y descuentos | Sin `precios.gestionar` el precio lo pone el servidor con la lista del cliente (se ignora el que llegue en la petición) y el descuento por partida se recorta a `MINIERP_MAX_DESCUENTO`. Solo con ese permiso se editan listas y se asignan a clientes. |
| Caja y bancos | `bancos.ver` y `bancos.gestionar` por separado. Los movimientos automáticos no se capturan a mano, no se puede sacar más de lo que hay en una cuenta y de las cuentas solo se guardan los últimos 4 dígitos, nunca la CLABE ni el número completo. |
| Importación de archivos | Cada tipo pide su permiso (productos, clientes o inventario) y se vuelve a validar al confirmar. Solo .xlsx, .xls o .csv de hasta 2 MB y 1,000 filas; cada fila se valida como en el formulario (RFC, claves del SAT, almacenes permitidos) y todo se guarda en una transacción o nada. |
| Inyección SQL | Todas las consultas usan Eloquent / Query Builder con parámetros enlazados. No hay SQL armado con texto del usuario. |
| XSS | Blade escapa toda la salida (`{{ }}`); no se usa `{!! !!}` con datos de usuario. |
| CSRF | Token CSRF de Laravel en formularios y en las peticiones de Livewire. |
| Asignación masiva | Los modelos declaran `$fillable`; campos sensibles como `stock`, `folio`, `status` o `paid_total` solo los cambian los servicios. |
| Integridad de datos | El stock (por almacén y total), las ventas, compras, traspasos y pagos cambian solo dentro de transacciones con bloqueo de fila (`lockForUpdate`), así no hay sobreventa ni pagos duplicados por peticiones simultáneas. |
| Manipulación de componentes | Livewire firma el estado de cada componente (checksum); los modelos enlazados no se pueden cambiar desde el navegador. |
| Fuerza bruta | Límite de intentos en el login (5 por minuto) y en la API (60 peticiones por minuto por usuario o IP). |
| API | Tokens de Sanctum con expiración (30 días por defecto, `SANCTUM_EXPIRATION`) y permisos por endpoint. |
| Contraseñas | Bcrypt. En producción se exigen 10 caracteres con mayúsculas, minúsculas y números. |
| Cabeceras HTTP | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `frame-ancestors` y HSTS cuando hay HTTPS. |
| Registro abierto | Desactivado: solo existe con `MINIERP_REGISTRATION=true`, y quien se registra entra únicamente con el rol `@todos` hasta que un administrador le asigne roles. |
| Demo pública | En las cuentas demo no se cambia el correo ni la contraseña, los roles base son de solo lectura y los datos se restauran cada noche. |
| Trazabilidad | Bitácora de auditoría (spatie/activitylog): quién creó, cambió, vendió, cobró o recibió qué y cuándo. |
| Dependencias | `composer audit` y `npm audit` sin vulnerabilidades conocidas al momento de publicar. |
| Calidad del código | 186 pruebas automatizadas, Larastan nivel 5 y Laravel Pint en GitHub Actions. |

## Lo que queda fuera de alcance

- Autenticación de dos factores (2FA).
- Política CSP completa: Livewire/Alpine requieren estilos y evaluación en línea, así que solo se definen `frame-ancestors`, `base-uri`, `form-action` y `object-src`.
- Multiempresa: todos los usuarios ven los datos de la misma empresa (cada rol solo ve sus módulos).
- Prueba de penetración externa.

## Facturación electrónica

El XML del CFDI 4.0 (factura tipo I y nota de crédito tipo E) y del complemento de pagos 2.0 se valida contra los **XSD oficiales del SAT**
y se **sella con un CSD** (por defecto el CSD de pruebas que publica el SAT). El sistema **no está
conectado al SAT ni a un PAC**, por lo que los comprobantes no tienen timbre fiscal (UUID) ni
validez fiscal. Un CSD real se configura con `MINIERP_CSD_CER`, `MINIERP_CSD_KEY` y
`MINIERP_CSD_PASSWORD`, fuera del repositorio.

## Reportar un problema

Si encuentras una vulnerabilidad, abre un issue privado o escríbeme en lugar de publicarla.
