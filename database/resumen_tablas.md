# Resumen de Base de Datos y Modelo Relacional en 3FN
## Laboratorio de Programación - PFG Informática UBV Sede Zulia

El sistema implementa una arquitectura de **Doble Base de Datos (MySQL y PostgreSQL)** sincronizada en tiempo real mediante la función dual `executeDual()`. La base de datos está estructurada estrictamente en **Tercera Forma Normal (3FN)** con exactamente 10 tablas:

---

### 1. `roles`
- **Propósito**: Define los perfiles y permisos de usuario dentro de la plataforma.
- **Campos**:
  - `id_rol` (INT, PK, Auto-increment)
  - `nombre_rol` (VARCHAR(50), Único) -> 'Administrador', 'Docente', 'Estudiante'.
- **3FN**: Cumple 1FN (valores atómicos), 2FN (dependencia total de la PK) y 3FN (sin dependencias transitivas).

### 2. `usuarios`
- **Propósito**: Almacena las credenciales, datos de identidad y estado de seguridad del usuario.
- **Campos**:
  - `id_usuario` (INT, PK, Auto-increment)
  - `cedula` (VARCHAR(20), Único)
  - `nombre` (VARCHAR(60))
  - `apellido` (VARCHAR(60))
  - `correo` (VARCHAR(100), Único)
  - `telefono` (VARCHAR(20))
  - `clave_hash` (VARCHAR(255))
  - `id_rol` (INT, FK -> roles.id_rol)
  - `intentos_fallidos` (INT, Default 0)
  - `bloqueado` (SMALLINT, Default 0)
- **3FN**: Cada atributo depende única y exclusivamente de la clave primaria `id_usuario`. El rol está aislado en su tabla correspondiente.

### 3. `preguntas_seguridad`
- **Propósito**: Gestión del mecanismo de validación de identidad para el restablecimiento de contraseñas.
- **Campos**:
  - `id_pregunta` (INT, PK, Auto-increment)
  - `id_usuario` (INT, FK -> usuarios.id_usuario, ON DELETE CASCADE)
  - `pregunta` (VARCHAR(150))
  - `respuesta_hash` (VARCHAR(255))
- **3FN**: Desacopla la seguridad de la tabla `usuarios`, permitiendo independencia de atributos.

### 4. `configuracion_usuario`
- **Propósito**: Personalización visual de la interfaz por usuario (variable CSS `--primary-color`).
- **Campos**:
  - `id_config` (INT, PK, Auto-increment)
  - `id_usuario` (INT, FK -> usuarios.id_usuario, Único, ON DELETE CASCADE)
  - `color_tema` (VARCHAR(20), Default '#0d6efd')
- **3FN**: Los ajustes de preferencia de interfaz no forman parte de los atributos esenciales de usuario, evitando dependencias transitivas.

### 5. `categorias`
- **Propósito**: Clasificación del área de conocimiento de las prácticas académicas de informática.
- **Campos**:
  - `id_categoria` (INT, PK, Auto-increment)
  - `nombre_categoria` (VARCHAR(60), Único) -> 'Programación', 'Base de Datos', 'Redes', 'Algorítmica', 'Sistemas Operativos'.
- **3FN**: Evita la redundancia de cadenas repetitivas en las actividades.

### 6. `trayectos`
- **Propósito**: Representación de los trayectos académicos oficiales del PFG de Informática UBV.
- **Campos**:
  - `id_trayecto` (INT, PK, Auto-increment)
  - `nombre_trayecto` (VARCHAR(50), Único) -> 'Trayecto I', 'Trayecto II', 'Trayecto III', 'Trayecto IV'.
- **3FN**: Elimina redundancias al vincular planes de estudio con materias.

### 7. `materias`
- **Propósito**: Catálogo curricular de unidades curriculares impartidas en el laboratorio.
- **Campos**:
  - `id_materia` (INT, PK, Auto-increment)
  - `codigo_materia` (VARCHAR(20), Único)
  - `nombre_materia` (VARCHAR(100))
  - `id_trayecto` (INT, FK -> trayectos.id_trayecto)
- **3FN**: La relación con el trayecto está normalizada sin dependencias parciales ni transitivas.

### 8. `secciones`
- **Propósito**: Grupos estudiantiles y turnos de horario académico.
- **Campos**:
  - `id_seccion` (INT, PK, Auto-increment)
  - `codigo_seccion` (VARCHAR(20), Único)
  - `turno` (VARCHAR(30)) -> 'Mañana', 'Tarde', 'Noche'.
- **3FN**: Identifica unívocamente la cohorte académica.

### 9. `dias_semana`
- **Propósito**: Días laborables en que se dictan prácticas y sesiones en el laboratorio.
- **Campos**:
  - `id_dia` (INT, PK, Auto-increment)
  - `nombre_dia` (VARCHAR(20), Único) -> 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'.
- **3FN**: Normaliza la dimensión temporal evitando variaciones de texto o errores tipográficos.

### 10. `actividades_laboratorio`
- **Propósito**: Tabla de hechos central del sistema donde se registra cada práctica o clase dictada en el laboratorio.
- **Campos**:
  - `id_actividad` (INT, PK, Auto-increment)
  - `id_usuario` (INT, FK -> usuarios.id_usuario) [Docente que imparte la práctica]
  - `id_materia` (INT, FK -> materias.id_materia)
  - `id_categoria` (INT, FK -> categorias.id_categoria)
  - `id_seccion` (INT, FK -> secciones.id_seccion)
  - `id_dia` (INT, FK -> dias_semana.id_dia)
  - `tema_practica` (VARCHAR(150))
  - `bloque_horario` (VARCHAR(50))
  - Restricción `UNIQUE (id_dia, bloque_horario)`: impide choques de horario en el laboratorio.
- **3FN**: Tabla transaccional pura. Todos los campos foráneos apuntan a sus respectivas entidades normalizadas sin almacenar datos descriptivos redundantes.
