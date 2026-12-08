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

## Pendiente de decidir (Juan / Secretaría)

- El avalúo de los predios que ya existen no se cambia. El registro I trae el avalúo de la vigencia siguiente
  (01/01/2027 en el archivo de diciembre) y los registros 3 los avalúos por vigencia (en Paipa, 2026 duplica a 2025
  por la actualización catastral). Falta decidir si se reliquidan las vigencias sin pagar.
- Qué pasa con la deuda de un predio que la resolución cancela.
- Tarifa y vigencia desde la que debe un predio nuevo (hoy las escribe quien aplica).

## Pruebas (carpeta `scripts_local`, no va al repositorio)

- `probar_2026_12_07_roles.php` (43), `probar_2026_12_07_igac.php` (56, todo dentro de una transacción que se deshace),
  `probar_2026_11_30.php` (82).
