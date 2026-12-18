-- Carga del archivo plano de resoluciones del IGAC (2026-12-07). Se puede correr varias veces: no repite nada.
-- Tres tablas con los tres tipos de registro del archivo, una por cargue y una por resolución (la que se aplica
-- a la tabla predios, con lo que había antes para poder deshacer).

IF OBJECT_ID('igac_cargues', 'U') IS NULL
CREATE TABLE igac_cargues (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    archivo NVARCHAR(255) NOT NULL,
    municipio NVARCHAR(10) NULL,
    lineas INT NOT NULL DEFAULT 0,
    lineas_malas INT NOT NULL DEFAULT 0,
    resoluciones INT NOT NULL DEFAULT 0,
    predios INT NOT NULL DEFAULT 0,
    estado NVARCHAR(20) NOT NULL DEFAULT 'cargando',
    id_usuario BIGINT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
);

IF OBJECT_ID('igac_registro1', 'U') IS NULL
CREATE TABLE igac_registro1 (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    id_cargue BIGINT NOT NULL,
    linea INT NOT NULL,
    resolucion NVARCHAR(25) NOT NULL,
    radicacion NVARCHAR(15) NULL,
    tipo_tramite NVARCHAR(2) NULL,
    clase_mutacion NVARCHAR(1) NULL,
    numero_predial NVARCHAR(25) NOT NULL,
    cancela_inscribe NCHAR(1) NOT NULL,
    orden INT NULL,
    total INT NULL,
    nombre NVARCHAR(100) NULL,
    estado_civil NVARCHAR(1) NULL,
    tipo_documento NVARCHAR(1) NULL,
    documento NVARCHAR(12) NULL,
    direccion NVARCHAR(100) NULL,
    comuna NVARCHAR(1) NULL,
    destino NVARCHAR(1) NULL,
    area_terreno DECIMAL(18,2) NULL,
    area_construida DECIMAL(18,2) NULL,
    avaluo DECIMAL(18,2) NULL,
    vigencia DATE NULL,
    predial_anterior NVARCHAR(15) NULL,
    nupre NVARCHAR(13) NULL
);

IF OBJECT_ID('igac_registro2', 'U') IS NULL
CREATE TABLE igac_registro2 (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    id_cargue BIGINT NOT NULL,
    linea INT NOT NULL,
    resolucion NVARCHAR(25) NOT NULL,
    radicacion NVARCHAR(15) NULL,
    tipo_tramite NVARCHAR(2) NULL,
    clase_mutacion NVARCHAR(1) NULL,
    numero_predial NVARCHAR(25) NOT NULL,
    cancela_inscribe NCHAR(1) NOT NULL,
    orden INT NULL,
    total INT NULL,
    matricula NVARCHAR(18) NULL,
    zona_fisica1 NVARCHAR(3) NULL,
    zona_economica1 NVARCHAR(3) NULL,
    area1 DECIMAL(18,2) NULL,
    zona_fisica2 NVARCHAR(3) NULL,
    zona_economica2 NVARCHAR(3) NULL,
    area2 DECIMAL(18,2) NULL,
    construcciones NVARCHAR(MAX) NULL,
    predial_anterior NVARCHAR(15) NULL
);

IF OBJECT_ID('igac_registro3', 'U') IS NULL
CREATE TABLE igac_registro3 (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    id_cargue BIGINT NOT NULL,
    linea INT NOT NULL,
    resolucion NVARCHAR(25) NOT NULL,
    radicacion NVARCHAR(15) NULL,
    tipo_tramite NVARCHAR(2) NULL,
    clase_mutacion NVARCHAR(1) NULL,
    numero_predial NVARCHAR(25) NOT NULL,
    cancela_inscribe NCHAR(1) NOT NULL,
    orden INT NULL,
    total INT NULL,
    decretos NVARCHAR(70) NULL,
    motivacion NVARCHAR(256) NULL,
    avaluo DECIMAL(18,2) NULL,
    vigencia DATE NULL
);

IF OBJECT_ID('igac_resoluciones', 'U') IS NULL
CREATE TABLE igac_resoluciones (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    id_cargue BIGINT NOT NULL,
    resolucion NVARCHAR(25) NOT NULL,
    radicacion NVARCHAR(15) NULL,
    tipo_tramite NVARCHAR(2) NULL,
    clase_mutacion NVARCHAR(1) NULL,
    fecha DATE NULL,
    asunto NVARCHAR(200) NULL,
    pdf NVARCHAR(255) NULL,
    predios INT NOT NULL DEFAULT 0,
    estado NVARCHAR(15) NOT NULL DEFAULT 'pendiente',
    id_resolucion BIGINT NULL,
    cambios NVARCHAR(MAX) NULL,
    id_usuario BIGINT NULL,
    aplicada_en DATETIME NULL,
    id_usuario_revierte BIGINT NULL,
    revertida_en DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_igac_registro1_cargue')
    CREATE INDEX IX_igac_registro1_cargue ON igac_registro1 (id_cargue, resolucion, numero_predial);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_igac_registro2_cargue')
    CREATE INDEX IX_igac_registro2_cargue ON igac_registro2 (id_cargue, resolucion, numero_predial);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_igac_registro3_cargue')
    CREATE INDEX IX_igac_registro3_cargue ON igac_registro3 (id_cargue, resolucion, numero_predial);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_igac_resoluciones_numero')
    CREATE INDEX IX_igac_resoluciones_numero ON igac_resoluciones (resolucion, estado);
-- Una resolución aparece una sola vez por cargue (si se cierra el cargue dos veces a la vez, la base frena el duplicado).
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_igac_resoluciones_cargue')
    CREATE UNIQUE INDEX UX_igac_resoluciones_cargue ON igac_resoluciones (id_cargue, resolucion);

-- Bitácora del archivo del IGAC (2026-12-17): quién eliminó un cargue o corrigió el asunto, la fecha o un dato del
-- archivo de una resolución, con lo que había antes y lo que quedó.
IF OBJECT_ID('igac_bitacora', 'U') IS NULL
CREATE TABLE igac_bitacora (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    id_cargue BIGINT NULL,
    id_resolucion_igac BIGINT NULL,
    accion NVARCHAR(30) NOT NULL,
    detalle NVARCHAR(MAX) NULL,
    id_usuario BIGINT NULL,
    created_at DATETIME NULL
);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_igac_bitacora_resolucion')
    CREATE INDEX IX_igac_bitacora_resolucion ON igac_bitacora (id_resolucion_igac);
