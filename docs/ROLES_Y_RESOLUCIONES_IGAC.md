# Roles con permisos y archivo de resoluciones del IGAC (2026-12-07)

Hecho y probado en la copia local (base de Guateque + archivo de Paipa de diciembre). No está publicado.

## Para publicar en un municipio

1. Correr en su base, en este orden (los dos se pueden correr varias veces):
   - `database/sql_manual/2026_12_07_roles_permisos.sql`
   - `database/sql_manual/2026_12_07_igac_resoluciones.sql`
2. Subir el código. La carpeta `storage/app/igac/` se crea sola (ahí quedan los PDF).
3. Sin el paso 1 la plataforma sigue como antes: el Operador no puede cambiar predios y la pantalla del IGAC avisa que faltan las tablas.

## Roles (Administración > Roles)

- Cada rol tiene las pantallas del menú que ve y las acciones que puede hacer (Predios y Resoluciones IGAC).
- El Administrador siempre puede todo y no se edita. El Operador queda igual que hoy.
- Las pantallas que no están en el menú del rol ya no se abren escribiendo la dirección (antes sí).
- Los roles nuevos entran con la vista del Operador; se asignan en Usuarios.

## Archivo del IGAC (Procesos > Resoluciones IGAC > Archivo del IGAC)

- Se sube el TXT (por bloques desde el navegador, sin chocar con el límite de 2 MB del servidor) y los PDF.
- El TXT queda en tres tablas, una por tipo de registro: `igac_registro1` (propietarios y datos del predio),
  `igac_registro2` (matrícula, zonas y construcciones) e `igac_registro3` (avalúos por vigencia).
- La fecha y el asunto de cada resolución salen del PDF.
- Cada resolución se revisa (cómo está el predio y cómo queda) y se aplica a `predios`; queda en `resoluciones` y
  `resoluciones_predios` como las demás actualizaciones, y se puede deshacer.
- C e I = cambio (propietarios, dirección, destino, áreas, código anterior); solo I = predio nuevo (pide tarifa,
  último año pagado y zona); solo C = el predio se anula.
- Botón para aplicar de una vez las que no necesitan revisión (con fecha, sin predios nuevos y sin avisos de orden).
  Con el archivo de Paipa: 198 de 227 (con los predios sembrados en la prueba).

## Acordado con la Secretaría de Hacienda de Paipa (2026-12-22)

- **Predio que se cancela**: muestra su estado de cuenta por año (avalúo, valor, factura) y en qué va: cobro coactivo
  (`predios_pagos.estado_moroso` = 5), determinación o acuerdo de pago.
- **Predios nuevos: qué vigencias se crean** (`vigenciasPorCrear`, `vigenciasElegidas`, `crearVigencias`): si el cancelado debe algo,
  quien aplica marca los años que pasan a cada predio nuevo. Se propone todo menos lo que está en cobro coactivo o en acuerdo de pago,
  que se queda en el cancelado. El año en curso sin liquidar va siempre en el nuevo. El último año pagado sale solo: el anterior al
  primero marcado. Un año del medio sin marcar queda en $0, porque el sistema no admite huecos.
- Cada vigencia se liquida con `SP_CALCULO_PREDIAL`, año por año y con el avalúo del IGAC de ESE año (si el archivo no lo trae, se
  escribe). Comprobado en local: un predio nuevo da al peso lo mismo que uno de siempre con los mismos avalúos y tarifa. El SP no se tocó.
- **Los años que pasan se anulan en el predio cancelado** (`anularVigencias`, `predios_pagos.anulada` = -1); los que no se marcan
  siguen debiéndose ahí. Un año pasa a todos los nuevos del mismo predio o a ninguno (la pantalla los marca juntos). Lo que está en
  acuerdo de pago no puede pasar: se cobraría dos veces. Si hay una factura sin pagar de esos años, sale un aviso; si la factura
  cubre años que pasan y años que se quedan, no se aplica hasta quitarle los que pasan (si la pagan, el pago entraría por todos).
- Un año con exención, nota o abono se dice y no se propone: en el nuevo se liquidaría completo.
- Un predio que se cancela debiendo y del que no sale ningún predio nuevo lleva un aviso, y la resolución no entra en "Aplicar las que
  no necesitan revisión": esa deuda se queda en un predio anulado.
- **Año en curso** (`anioEnCurso`): el de la fecha, o el último creado en la tabla `anios` si el nuevo todavía no existe (enero).
- Un `cambio` no se deshace si después se facturó o se pagó con el avalúo o la tarifa nuevos.
- El pago manual (`PagosController::store`) ya no busca ni marca vigencias anuladas, igual que la carga del archivo del banco.
- Lo que pagó el de origen en el año en curso se conserva, como antes. Queda anotado qué pasó y qué se quedó (`cambios.traslado`,
  `cambios.anuladas` y `resoluciones_predios`). Deshacer quita las vigencias creadas y devuelve las anuladas, si nadie las movió.
- **Avalúo de los que cambian**: el predio queda con el de la vigencia en curso que trae la resolución. Ojo: el SP vuelve a liquidar el
  año en curso sin pagar con el avalúo del predio, aunque ya tenga factura; por eso, con una factura sin pagar, sale un aviso y la
  resolución no entra en "Aplicar las que no necesitan revisión".
- **Tarifa de los que cambian**: se puede escribir al aplicar. Si el predio pasa de lote a construido (o al revés) sale un aviso.
- **Buscar un predio** (`GET igac/buscar`): por código, código anterior o matrícula, en qué resolución se canceló, nació o cambió.
- Sin cambios en la base de datos.

## Pedido en la reunión del 2026-12-28 (solo Paipa, 2026-12-29)

- **Una sola lista con lo que está por revisar** (`porRevisar`), de todos los archivos cargados, en orden de expedición. Ya no hay
  selector de archivo. Lo aplicado solo sale abajo, en "Resoluciones aplicadas".
- **Cargar otra vez es sobrescribir**: se reconoce por el número de la resolución, aunque el archivo tenga otro nombre. La copia anterior
  queda "reemplazada" y no se lista. Si ya estaba aplicada no se carga otra vez, y la pantalla lo dice (`resumenCargue`).
- **Eliminar al lado de Revisar** (`POST igac/resolucion/{id}/eliminar`, `eliminarPendiente`): solo lo que está por revisar. Una aplicada no
  se elimina, se deshace. Si un archivo trajo varias, hay un botón para eliminar todas las suyas por revisar (`eliminarCargue`).
  Al eliminar ya no vuelve a salir la copia anterior. No se borra nada de la base: queda "eliminada", con quién y cuándo en `igac_bitacora`.
- **Un solo buscador**, en las aplicadas: número, asunto, código del predio, código anterior o matrícula.
- **Avalúos**: se muestran los de la lista "VIGENCIA FISCAL" hasta el año en curso. El del encabezado, que rige desde el año siguiente,
  solo sale si la resolución no trae otro, y se dice desde cuándo rige. Es solo lo que se muestra: el avalúo que se escribe en el predio no cambió.
- **Último pago e histórico** (`pagosDe`): antes de los avalúos sale el último año pagado, el día y el valor; debajo, los últimos 5 años
  (avalúo, día y valor, o si está sin pagar). En un predio nuevo, los del predio de donde viene. Solo se muestran: no se copia ningún pago.
- El orden ("Primero hay que aplicar...") y "Aplicar las que no necesitan revisión" miran todos los archivos, no uno solo. Si una más nueva
  ya se aplicó al mismo predio, la vieja sale con un aviso y no entra en "Aplicar las que no necesitan revisión": la decide una persona.
- Al cargar otra vez pasan la fecha y el asunto escritos a mano, tenga o no PDF. Si la resolución ya estaba aplicada y le faltaba el PDF, el
  PDF que se suba queda en la aplicada.
- "Agregar PDF" (`POST igac/pdf`) busca la resolución por el número del nombre del PDF.
- Sin cambios en la base de datos.

## Años en cobro coactivo de un predio cancelado (2026-12-29)

- Pantalla `predios_cancelados/coactivo` ("Predios > Otras operaciones > Predios cancelados en cobro coactivo"), **solo para el
  Administrador**: está en `Permisos::SOLO_ADMINISTRADOR`, así que ningún rol la puede recibir. También se llega desde la tarjeta del predio
  cancelado de una resolución aplicada. `App\Support\CoactivoCancelados` decide qué se puede facturar; no necesita cambios en la base.
- Se factura lo que está pendiente, en cobro coactivo (`estado_moroso = 5`), sin anular ni prescribir y sin acuerdo de pago. Los años que
  comparten una factura van juntos y conservan su número, salvo que ese número también lo tengan otros años (prescritos o que pasaron al
  predio nuevo) u otro predio: ahí salen con uno nuevo, porque el pago marca todo lo que tenga el número. Los que no tienen factura se
  escogen, aunque no sean seguidos. No deja facturar si ese número ya tiene un pago o si el año tiene un pago a medias.
- La factura es la de siempre (`PrediosController::facturaPredioCancelado` llama a `generate_factura_pdf_vigencias` con las vigencias
  exactas). El cálculo recorre todo el rango: `sinTocarLosDemas` deja como estaban los años que no van en la factura.
- El pago entra por el número de la factura, como cualquier otro. El Administrador puede reimprimir desde Pagos una que ya se pagó.
- La pantalla Predios y el portal de pagos no cambian: siguen viendo solo predios activos.
- Con "¿Facturar vigencias específicas?" (predios activos), la primera impresión toma el total de la fila del último año, que se vuelve a
  leer después del cálculo: queda igual en la vista previa, la primera impresión y las siguientes (2026-12-30).
- Prueba: `probar_2026_12_29_coactivo_cancelados.php`.

## Pendiente de decidir (Juan / Secretaría)

- Tarifas automáticas (por estrato, uso y avalúo en salarios mínimos): se diseñan y se revisan en una reunión con la Secretaría. Dicho
  en la llamada: el predio nuevo toma el estrato del anterior; urbano sin estrato, 3; si sigue siendo lote, por avalúo; las del 14 por
  mil no se cambian; siempre se puede corregir a mano. Falta la sección 3 de la tabla y qué letra del IGAC es cada uso.
- Los avalúos de 2027 que ya traen las resoluciones: el año 2027 no está creado en el sistema. Falta definir cuándo y cómo entran.
- Resolución 864 (251 predios que pasan de lote a construidos y solo traen el avalúo de 2027): si queda para 2027 y con qué tarifa.
- Histórico de los últimos 5 años en los predios nuevos: ya se muestra el del predio anterior; falta saber si además hay que copiarlo.

## Pruebas (carpeta `scripts_local`, no va al repositorio)

- `probar_2026_12_29_igac_lista.php` (57) y `probar_2026_12_22_igac_vigencias.php` (71). Las suites del IGAC se corren una por una: en la misma base se bloquean entre sí.
- `probar_2026_12_07_roles.php` (43), `probar_2026_12_07_igac.php` (55, todo dentro de una transacción que se deshace),
  `probar_2026_11_30.php` (82).
