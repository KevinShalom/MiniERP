# CSD de pruebas del SAT

Certificado de sello digital **de pruebas** que el SAT publica para el RFC `EKU9003173C9`
(ESCUELA KEMPER URGATE SA DE CV). Es público, no tiene validez fiscal y solo sirve para
desarrollar y probar. Contraseña de la llave: `12345678a`.

Fuente: portal del SAT, "Certificados de prueba" (RFC-PAC-SC.zip).

Para usar un CSD real define en `.env`:

```
MINIERP_CSD_CER=/ruta/segura/certificado.cer
MINIERP_CSD_KEY=/ruta/segura/llave.key
MINIERP_CSD_PASSWORD=...
```

Nunca subas al repositorio un CSD real.
