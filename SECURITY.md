# Seguridad en MiniERP

Este documento resume qué protege el sistema, cómo y qué queda fuera de alcance.
Es un proyecto de portafolio: aplica las prácticas estándar de Laravel y OWASP, pero
**no ha pasado por una auditoría o prueba de penetración profesional**.

## Qué está cubierto

| Riesgo | Cómo se mitiga |
|---|---|
| Acceso indebido | Autenticación de Laravel y permisos con Spatie Permission. Cada ruta exige su permiso **y** cada componente Livewire lo vuelve a validar en `mount()` y en cada acción (`$this->authorize()`), además de registrar el middleware de permisos como persistente para las peticiones de Livewire. Probado en `tests/Feature/Erp/SecurityTest.php`. |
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
| Registro abierto | Desactivado en producción: las cuentas las crea un administrador. Solo existe en la demo (`APP_DEMO=true`) o con `MINIERP_REGISTRATION=true`. |
| Demo pública | Las cuentas demo no se pueden editar, borrar ni cambiar de rol, y los datos se restauran cada noche. |
| Trazabilidad | Bitácora de auditoría (spatie/activitylog): quién creó, cambió, vendió, cobró o recibió qué y cuándo. |
| Dependencias | `composer audit` y `npm audit` sin vulnerabilidades conocidas al momento de publicar. |
| Calidad del código | 105 pruebas automatizadas, Larastan nivel 5 y Laravel Pint en GitHub Actions. |

## Lo que queda fuera de alcance

- Autenticación de dos factores (2FA).
- Política CSP completa: Livewire/Alpine requieren estilos y evaluación en línea, así que solo se definen `frame-ancestors`, `base-uri`, `form-action` y `object-src`.
- Multiempresa: todos los usuarios ven los datos de la misma empresa (cada rol solo ve sus módulos).
- Prueba de penetración externa.

## Facturación electrónica

El XML del CFDI 4.0 y del complemento de pagos 2.0 se valida contra los **XSD oficiales del SAT**
y se **sella con un CSD** (por defecto el CSD de pruebas que publica el SAT). El sistema **no está
conectado al SAT ni a un PAC**, por lo que los comprobantes no tienen timbre fiscal (UUID) ni
validez fiscal. Un CSD real se configura con `MINIERP_CSD_CER`, `MINIERP_CSD_KEY` y
`MINIERP_CSD_PASSWORD`, fuera del repositorio.

## Reportar un problema

Si encuentras una vulnerabilidad, abre un issue privado o escríbeme en lugar de publicarla.
