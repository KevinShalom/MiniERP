# Archivos oficiales del SAT

- `xsd/`: esquemas del CFDI 4.0 (`cfdv40.xsd`), catálogos (`catCFDI.xsd`), tipos de datos (`tdCFDI.xsd`)
  y complemento de pagos 2.0 (`Pagos20.xsd`, `catPagos.xsd`), descargados de sat.gob.mx.
  Solo se cambiaron los `schemaLocation` para que apunten a los archivos locales.
- `xslt/`: XSLT de la cadena original del CFDI 4.0. Se dejaron únicamente los `include` de
  `utilerias.xslt` y `Pagos20.xslt` (los complementos que usa el proyecto) y se declaró
  `version="1.0"`, porque PHP (libxslt) procesa XSLT 1.0; el SAT solo usa funciones de 1.0.
- `xsd/cfdi40-pagos20.xsd`: esquema contenedor propio que importa el CFDI y el complemento de pagos.
- `csd-pruebas/`: CSD de pruebas publicado por el SAT.
