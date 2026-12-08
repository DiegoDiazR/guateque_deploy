-- Roles con permisos (2026-12-07). Se puede correr varias veces: no repite nada.
-- Usuarios y Roles quedan solo para el Administrador (con ellas cualquiera podría darse más permisos).
-- 1) Tabla de acciones por rol.  2) Opción Administración > Roles para el Administrador.
-- 3) Operador: queda igual que hoy (sin acciones de Predios). Los demás tipos que existan reciben todas
--    las acciones, que es lo que podían hacer antes (el bloqueo solo era para el Operador).

IF OBJECT_ID('permisos_tipos_usuarios', 'U') IS NULL
BEGIN
    CREATE TABLE permisos_tipos_usuarios (
        id_tipo_usuario BIGINT NOT NULL,
        clave NVARCHAR(60) NOT NULL,
        created_at DATETIME NULL,
        CONSTRAINT PK_permisos_tipos_usuarios PRIMARY KEY (id_tipo_usuario, clave)
    );

    INSERT INTO permisos_tipos_usuarios (id_tipo_usuario, clave, created_at)
    SELECT t.id, c.clave, GETDATE()
    FROM tipos_usuarios t
    CROSS JOIN (VALUES ('predios.crear'), ('predios.editar'), ('predios.propietarios'), ('predios.anular'),
                       ('predios.abonos'), ('predios.procesos'), ('predios.consultas'), ('igac.aplicar')) c(clave)
    WHERE t.id NOT IN (1, 2);
END;

IF NOT EXISTS (SELECT 1 FROM opciones WHERE url = 'registro_roles')
BEGIN
    -- Va bajo el mismo padre de Usuarios (Administración), sea cual sea su id en este municipio.
    INSERT INTO opciones (titulo, url, opcion_padre, icono, color, estado, descripcion, created_at, updated_at)
    SELECT N'Roles', 'registro_roles', u.opcion_padre, 'fa fa-key', '', 'A', N'Roles y permisos', GETDATE(), GETDATE()
    FROM opciones u WHERE u.url = 'registro_usuarios';
END;

INSERT INTO opciones_tipos_usuarios (id_opcion, id_tipo_usuario, jerarquia, created_at, updated_at)
SELECT o.id, 1, 2, GETDATE(), GETDATE()
FROM opciones o
WHERE o.url = 'registro_roles'
  AND NOT EXISTS (SELECT 1 FROM opciones_tipos_usuarios x WHERE x.id_opcion = o.id AND x.id_tipo_usuario = 1);
