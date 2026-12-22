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
- **Eliminar un archivo con resoluciones aplicadas**: sale de la lista; lo aplicado sigue aplicado y se ve o se deshace en
  "Resoluciones aplicadas". Si se deshace, queda "eliminada", y la copia que se haya cargado en otro archivo pasa a pendiente.
- Sin cambios en la base de datos.

## Pendiente de decidir (Juan / Secretaría)

- Tarifas automáticas (por estrato, uso y avalúo en salarios mínimos): se diseñan y se revisan en una reunión con la Secretaría. Dicho
  en la llamada: el predio nuevo toma el estrato del anterior; urbano sin estrato, 3; si sigue siendo lote, por avalúo; las del 14 por
  mil no se cambian; siempre se puede corregir a mano. Falta la sección 3 de la tabla y qué letra del IGAC es cada uso.
- Los avalúos de 2027 que ya traen las resoluciones: el año 2027 no está creado en el sistema. Falta definir cuándo y cómo entran.
- Cómo se cobran los años en cobro coactivo que se quedan en un predio cancelado: la factura y el portal solo ven predios activos.

## Pruebas (carpeta `scripts_local`, no va al repositorio)

- `probar_2026_12_22_igac_vigencias.php` (71). Las suites del IGAC se corren una por una: en la misma base se bloquean entre sí.
- `probar_2026_12_07_roles.php` (43), `probar_2026_12_07_igac.php` (55, todo dentro de una transacción que se deshace),
  `probar_2026_11_30.php` (82).
