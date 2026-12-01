# Informe general, pestañas de Predios y vista del Operador (2026-11-30)

Pedido de la Alcaldía de Paipa. El código es el mismo para todos los municipios que usan este repositorio.

## 1. Informe general

Pantalla **Informes**, pestaña **Informe general** (la de Recaudo Predial y CAR sigue igual, en la segunda pestaña).
La persona arma el informe: de qué lo quiere, los filtros, las columnas, si lo agrupa y el orden. Lo ve en pantalla
y lo descarga en Excel o PDF.

| Pieza | Archivo |
|---|---|
| Lo que se puede pedir (fuentes, columnas, filtros, informes frecuentes) | `app/Support/Informes/Catalogo.php` |
| Valida la configuración y arma la consulta | `app/Support/Informes/Constructor.php` |
| Excel sin librerías (rápido con decenas de miles de filas) | `app/Support/Informes/XlsxSimple.php` |
| Rutas `POST /informes/general/{catalogo,vista,excel,pdf}` | `app/Http/Controllers/InformeGeneralController.php` |
| Pantalla | `resources/views/informes/_general.blade.php`, `public/theme/js/customjs/informe_general.js` |
| PDF | `resources/views/informes/generalPDF.blade.php` |

- **Fuentes**: *Predios* (una fila por predio, con el propietario principal y lo que debe) y *Vigencias* (una fila por
  predio y año de `predios_pagos`: lo liquidado, lo pagado y lo pendiente).
- **Estado de una vigencia**: anulada, prescrita, exenta, pagada o pendiente, en ese orden de decisión
  (`Catalogo::SQL_ESTADO_VIGENCIA`). Sin filtro de estado no entran las anuladas.
- **Valor pendiente** es `total_calculo` de la última liquidación guardada; los intereses al día se recalculan al
  facturar, así que la factura de hoy puede dar otro valor.
- **Conceptos**: las columnas `valor_concepto1..N` salen con el nombre que tienen en `conceptos_predio` del año más
  reciente (cada municipio los nombra a su manera).
- **Agrupado**: una fila por cada valor de la columna elegida, con la cantidad y la suma de las columnas de valores.
- **Topes**: Excel 150.000 filas y 2.500.000 celdas; PDF 2.000 filas y 12 columnas; 40 columnas y 20 filtros por informe.
- **Seguridad**: la pantalla solo manda claves del catálogo y valores. Las expresiones SQL viven en el servidor y los
  valores van siempre como parámetros. Solo lee.
- **Quién**: solo el Administrador (tipo de usuario 1). El informe deja descargar el padrón con nombres e
  identificaciones.

Para agregar una columna o un filtro: una línea en `Catalogo.php` (en `columnasPredio`, `filtrosPredio` o en la
fuente). No hay que tocar la pantalla.

## 2. Pantalla de Predios

- La pestaña "Opciones de predios" se llama **Predios** y va de primera; "Nuevo predio" va de segunda. La pantalla
  abre en Predios.
- El orden en el HTML no cambió (las pestañas se enlazan por posición con sus secciones): se cambió el orden en que
  se ven, con `order` en cada pestaña.

## 3. El Operador

El Operador (tipo de usuario 2) en Predios solo busca el predio y genera la **factura** y el **paz y salvo**:

- No ve "Nuevo predio", ni "Otras operaciones", ni los accesos de arriba (datos básicos, propietarios, abonos,
  procesos e históricos, estado de cuenta).
- En la fila solo salen Generar factura y Generar paz y salvo. Con el predio al día, solo el paz y salvo.
- El servidor lo hace cumplir con el filtro `nooperador` (`app/Http/Middleware/NoOperador.php`): crear, editar,
  anular y prescribir predios, y todos los `/store/predios_*`, le contestan con un rechazo.

## 4. Cómo son los roles en este sistema

- `tipos_usuarios`: 1 Administrador, 2 Operador, 100 EspecialPSE. Cada usuario (`usuarios.id_tipo_usuario`) tiene uno.
- `opciones`: las entradas del menú (Parametrización, Procesos, Administración y sus hijas), con su dirección.
- `opciones_tipos_usuarios`: qué opciones ve cada tipo de usuario y en qué orden. **Es lo único que distingue a un
  rol de otro**: el menú.
- No hay pantalla para administrar roles ni permisos: se cambian en esas tablas. La pantalla de Usuarios solo crea
  cuentas y les asigna el tipo.
- El menú **Informes** no está en `opciones`: está escrito en `resources/views/theme/menu.blade.php` y lo ven todos.
- Lo que este cambio restringe por tipo de usuario en el servidor: el filtro `nooperador` y el Informe general.
- Hoy el Operador ve casi todo el menú: toda la Parametrización, Predios, Registrar pagos, Resoluciones
  IGAC, prescripciones, exenciones, cambio de tarifa y acuerdos de pago. No ve Usuarios ni Nota a factura.

## Pruebas

`scripts_local/probar_2026_11_30.php` (82 pruebas; carpeta local, fuera del repositorio): permisos, todas las columnas
y agrupaciones, cifras contra la base, rechazos, Excel, PDF, pantallas y el filtro del Operador.
