-- =====================================================================
-- Base de Datos Dual: PostgreSQL - db_laboratorio
-- Laboratorio de Programación del PFG de Informática - UBV Sede Zulia
-- Estructura 10 Tablas Normalizadas (3FN) con Claves Foráneas y Datos Actuales
-- =====================================================================

DROP TABLE IF EXISTS actividades_laboratorio CASCADE;
DROP TABLE IF EXISTS configuracion_usuario CASCADE;
DROP TABLE IF EXISTS preguntas_seguridad CASCADE;
DROP TABLE IF EXISTS usuarios CASCADE;
DROP TABLE IF EXISTS materias CASCADE;
DROP TABLE IF EXISTS dias_semana CASCADE;
DROP TABLE IF EXISTS secciones CASCADE;
DROP TABLE IF EXISTS trayectos CASCADE;
DROP TABLE IF EXISTS categorias CASCADE;
DROP TABLE IF EXISTS roles CASCADE;

-- 1. TABLA: roles
CREATE TABLE roles (
    id_rol SERIAL PRIMARY KEY,
    nombre_rol VARCHAR(50) NOT NULL UNIQUE
);

-- 2. TABLA: categorias
CREATE TABLE categorias (
    id_categoria SERIAL PRIMARY KEY,
    nombre_categoria VARCHAR(60) NOT NULL UNIQUE
);

-- 3. TABLA: trayectos
CREATE TABLE trayectos (
    id_trayecto SERIAL PRIMARY KEY,
    nombre_trayecto VARCHAR(50) NOT NULL UNIQUE
);

-- 4. TABLA: secciones
CREATE TABLE secciones (
    id_seccion SERIAL PRIMARY KEY,
    codigo_seccion VARCHAR(20) NOT NULL UNIQUE,
    turno VARCHAR(30) NOT NULL
);

-- 5. TABLA: dias_semana
CREATE TABLE dias_semana (
    id_dia SERIAL PRIMARY KEY,
    nombre_dia VARCHAR(20) NOT NULL UNIQUE
);

-- 6. TABLA: materias
CREATE TABLE materias (
    id_materia SERIAL PRIMARY KEY,
    codigo_materia VARCHAR(20) NOT NULL UNIQUE,
    nombre_materia VARCHAR(100) NOT NULL,
    id_trayecto INT NOT NULL,
    CONSTRAINT fk_materias_trayecto FOREIGN KEY (id_trayecto) REFERENCES trayectos (id_trayecto) ON UPDATE CASCADE ON DELETE RESTRICT
);

-- 7. TABLA: usuarios
CREATE TABLE usuarios (
    id_usuario SERIAL PRIMARY KEY,
    cedula VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL,
    apellido VARCHAR(60) NOT NULL,
    correo VARCHAR(100) NOT NULL UNIQUE,
    telefono VARCHAR(20) NOT NULL,
    clave_hash VARCHAR(255) NOT NULL,
    id_rol INT NOT NULL,
    intentos_fallidos INT DEFAULT 0,
    bloqueado SMALLINT DEFAULT 0,
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (id_rol) REFERENCES roles (id_rol) ON UPDATE CASCADE ON DELETE RESTRICT
);

-- 8. TABLA: preguntas_seguridad
CREATE TABLE preguntas_seguridad (
    id_pregunta SERIAL PRIMARY KEY,
    id_usuario INT NOT NULL,
    pregunta VARCHAR(150) NOT NULL,
    respuesta_hash VARCHAR(255) NOT NULL,
    CONSTRAINT fk_preguntas_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
);

-- 9. TABLA: configuracion_usuario
CREATE TABLE configuracion_usuario (
    id_config SERIAL PRIMARY KEY,
    id_usuario INT NOT NULL UNIQUE,
    color_tema VARCHAR(20) DEFAULT '#0d6efd',
    CONSTRAINT fk_config_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
);

-- 10. TABLA: actividades_laboratorio
CREATE TABLE actividades_laboratorio (
    id_actividad SERIAL PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_materia INT NOT NULL,
    id_categoria INT NOT NULL,
    id_seccion INT NOT NULL,
    id_dia INT NOT NULL,
    tema_practica VARCHAR(150) NOT NULL,
    bloque_horario VARCHAR(50) NOT NULL,
    CONSTRAINT fk_actividades_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_actividades_materia FOREIGN KEY (id_materia) REFERENCES materias (id_materia) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_actividades_categoria FOREIGN KEY (id_categoria) REFERENCES categorias (id_categoria) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_actividades_seccion FOREIGN KEY (id_seccion) REFERENCES secciones (id_seccion) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_actividades_dia FOREIGN KEY (id_dia) REFERENCES dias_semana (id_dia) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT uq_horario_laboratorio UNIQUE (id_dia, bloque_horario)
);

-- =====================================================================
-- INSERCIÓN DE DATOS ACTUALES
-- =====================================================================

-- Datos: roles
INSERT INTO roles (id_rol, nombre_rol) VALUES
(1, 'Administrador'),
(2, 'Docente'),
(3, 'Estudiante');

-- Datos: categorias
INSERT INTO categorias (id_categoria, nombre_categoria) VALUES
(4, 'Algorítmica'),
(2, 'Base de Datos'),
(1, 'Programación'),
(3, 'Redes'),
(5, 'Sistemas Operativos');

-- Datos: trayectos
INSERT INTO trayectos (id_trayecto, nombre_trayecto) VALUES
(1, 'Trayecto I'),
(2, 'Trayecto II'),
(3, 'Trayecto III'),
(4, 'Trayecto IV');

-- Datos: secciones
INSERT INTO secciones (id_seccion, codigo_seccion, turno) VALUES
(1, 'INF-101', 'Mañana'),
(2, 'INF-201', 'Tarde'),
(3, 'INF-301', 'Noche'),
(4, 'INF-401', 'Mañana'),
(5, 'INF-501', 'Tarde'),
(6, 'INF-105', 'Mañana');

-- Datos: dias_semana
INSERT INTO dias_semana (id_dia, nombre_dia) VALUES
(4, 'Jueves'),
(1, 'Lunes'),
(2, 'Martes'),
(3, 'Miércoles'),
(6, 'Sábado'),
(5, 'Viernes');

-- Datos: materias
INSERT INTO materias (id_materia, codigo_materia, nombre_materia, id_trayecto) VALUES
(1, 'MAT-101', 'Algorítmica y Programación', 1),
(2, 'MAT-102', 'Arquitectura del Computador', 1),
(3, 'MAT-201', 'Base de Datos I', 2),
(4, 'MAT-202', 'Programación Orientada a Objetos', 2),
(5, 'MAT-301', 'Redes y Telecomunicaciones', 3),
(6, 'MAT-401', 'Programación Web Avanzada', 4),
(7, 'MAT-402', 'Inteligencia Artificial', 4),
(8, 'JPJ-123', 'BASE DE DATOS', 1);

-- Datos: usuarios
INSERT INTO usuarios (id_usuario, cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado) VALUES
(1, '12345678', 'Administrador', 'UBV', 'admin@ubv.edu.ve', '04141234567', '$2y$10$BSxAUb39Ra8EvwD7/dHCI.TEPUyeRnWPsuvpiyZXbEvVFV0zqrpyG', 1, 0, 0),
(2, '18500200', 'Roberto', 'González', 'prof.gonzalez@ubv.edu.ve', '04245678901', '$2y$10$40XyHMusPnQi/rvu6Sb6bumHrFc0Ql3roIQOVMwJn7/GvbLQX/vPe', 2, 0, 0),
(3, '20111222', 'Mariana', 'Mendoza', 'prof.mendoza@ubv.edu.ve', '04169876543', '$2y$10$40XyHMusPnQi/rvu6Sb6bumHrFc0Ql3roIQOVMwJn7/GvbLQX/vPe', 2, 0, 0),
(4, '27888999', 'Carlos', 'Villalobos', 'estudiante@ubv.edu.ve', '04123456789', '$2y$10$eQuwBh2oRuhkiooBplg.LuL4UyLg3BhwOn0mePVxZ53h8hIRMLZg6', 3, 0, 0),
(5, '20947927', 'Roxelys', 'Diaz', 'roxe@gmail.com', '04121000001', '$2y$10$LrXI02beCq3SCXc2yzi9seuqvG3V7O7XZ3MOW5AudFIY3KZWP0lNG', 3, 0, 0),
(8, '29842252', 'Victor', 'Gonzalez', 'victoralezg@gmail.com', '04246129478', '$2y$10$3gYmuHeCsNHqqj8aaXO8ce5fSttHKn3AZHpMiL3gsFQX4qm290Poy', 3, 0, 0),
(9, '34085631', 'yosireth', 'chacin', 'yosi@gmail.com', '04145556688', '$2y$10$nMyTl8j7Sml8DrY6SqRp.eDmuYwExfEAYqnS9awqPbFT1EApihnTO', 3, 0, 0);

-- Datos: preguntas_seguridad
INSERT INTO preguntas_seguridad (id_pregunta, id_usuario, pregunta, respuesta_hash) VALUES
(1, 1, '¿Clave de respaldo del sistema?', '$2y$10$PFHI0n4sygi0CT5T6sCQiu9x7kZzOPyey/TQT3yY7dQxov5PBLPWu'),
(2, 2, '¿Ciudad natal donde realizaste tus estudios?', '$2y$10$iGpVVwW04xyEkTdAMIGvzueiwdVE3BdzU2cLKB2uaJ4SCWl3lAT6e'),
(3, 3, '¿Ciudad natal donde realizaste tus estudios?', '$2y$10$iGpVVwW04xyEkTdAMIGvzueiwdVE3BdzU2cLKB2uaJ4SCWl3lAT6e'),
(4, 4, '¿Ciudad natal donde realizaste tus estudios?', '$2y$10$iGpVVwW04xyEkTdAMIGvzueiwdVE3BdzU2cLKB2uaJ4SCWl3lAT6e'),
(5, 5, '¿Nombre de tu primera mascota?', '$2y$10$DjvWhzW/mOk9ITlYkmMc/ejJBTbh/g4chT7JLqeigpnDJoNYuEk0K'),
(8, 8, '¿Nombre de tu primera mascota?', '$2y$10$p4L8H8K2J4fVCVJA9f7dNOuvVFZ8oDSZqnnvY9S9tMkNqNmC9Ykdi'),
(9, 9, '¿Cuál es tu color o comida favorita?', '$2y$10$cyZyDWPrZ2Dc1zGp7XhN0On9mqn/AmsZMbVheLt1azlgxPVBkr4z6');

-- Datos: configuracion_usuario
INSERT INTO configuracion_usuario (id_config, id_usuario, color_tema) VALUES
(1, 1, '#0d6efd'),
(2, 2, '#0d6efd'),
(3, 3, '#198754'),
(4, 4, '#0d6efd'),
(5, 5, '#d97706'),
(8, 8, '#0d6efd'),
(9, 9, '#0d6efd');

-- Datos: actividades_laboratorio
INSERT INTO actividades_laboratorio (id_actividad, id_usuario, id_materia, id_categoria, id_seccion, id_dia, tema_practica, bloque_horario) VALUES
(1, 2, 1, 4, 1, 1, 'Taller Práctico: Estructuras Condicionales y Bucles en C++', '08:00 - 10:00'),
(2, 2, 3, 2, 2, 2, 'Laboratorio: Creación de Esquemas Relacionales y DDL en PostgreSQL', '10:00 - 12:00'),
(3, 2, 4, 1, 1, 3, 'Práctica guiada: Paradigma POO, Clases y Encapsulamiento en Java', '14:00 - 16:00'),
(4, 2, 5, 3, 3, 4, 'Configuración de Subredes IPv4 y Enrutamiento Estático en Packet Tracer', '16:00 - 18:00'),
(5, 2, 6, 1, 4, 5, 'Desarrollo de Servicios Web RESTful con PHP PDO y JSON', '08:00 - 10:00');

-- Actualizar secuencias de PostgreSQL
SELECT setval('roles_id_rol_seq', (SELECT COALESCE(MAX(id_rol), 1) FROM roles));
SELECT setval('categorias_id_categoria_seq', (SELECT COALESCE(MAX(id_categoria), 1) FROM categorias));
SELECT setval('trayectos_id_trayecto_seq', (SELECT COALESCE(MAX(id_trayecto), 1) FROM trayectos));
SELECT setval('secciones_id_seccion_seq', (SELECT COALESCE(MAX(id_seccion), 1) FROM secciones));
SELECT setval('dias_semana_id_dia_seq', (SELECT COALESCE(MAX(id_dia), 1) FROM dias_semana));
SELECT setval('materias_id_materia_seq', (SELECT COALESCE(MAX(id_materia), 1) FROM materias));
SELECT setval('usuarios_id_usuario_seq', (SELECT COALESCE(MAX(id_usuario), 1) FROM usuarios));
SELECT setval('preguntas_seguridad_id_pregunta_seq', (SELECT COALESCE(MAX(id_pregunta), 1) FROM preguntas_seguridad));
SELECT setval('configuracion_usuario_id_config_seq', (SELECT COALESCE(MAX(id_config), 1) FROM configuracion_usuario));
SELECT setval('actividades_laboratorio_id_actividad_seq', (SELECT COALESCE(MAX(id_actividad), 1) FROM actividades_laboratorio));
