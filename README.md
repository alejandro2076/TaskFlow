# Proyecto de Gestión de Proyectos y Tareas

## Descripción
Aplicación web colaborativa para la gestión de proyectos y tareas, con roles, auditoría, notificaciones y vistas avanzadas (Kanban, Dashboard, Calendario). Desarrollada en PHP (PDO), Bootstrap y buenas prácticas de seguridad.

## Estructura de Carpetas
- `/public`: Archivos públicos (index.php, login, register, assets)
- `/src`: Lógica de negocio (controladores, modelos, helpers)
- `/views`: Vistas HTML/PHP
- `/config`: Configuración (base de datos, constantes)
- `/logs`: Auditoría y logs

## Base de Datos
Tablas principales:
- `users`: Usuarios, roles, autenticación segura (password_hash)
- `workspaces`: Espacios de trabajo
- `projects`: Proyectos dentro de espacios
- `tasks`: Tareas con asignados, prioridad, estado, deadline
- `comments`: Comentarios en tareas
- `attachments`: Archivos adjuntos
- `roles`: Permisos y jerarquía
- `notifications`: Alertas y avisos
- `audit_log`: Registro de acciones críticas

## Funcionalidades
- Registro y login seguro (password_hash, validaciones, roles)
- CRUD de espacios de trabajo, proyectos y tareas
- Asignación de roles y permisos
- Vistas: Kanban, Dashboard, Calendario
- Comentarios, adjuntos y notificaciones
- Auditoría de acciones (logs)
- Sistema de gamificación: puntos, insignias, ranking
- Modo claro/oscuro con persistencia y switch visual
- Mejoras visuales y responsivas en todas las páginas principales
- Animaciones suaves en tarjetas y botones
- Feedback visual en acciones y formularios
- Selección de rol en registro
- Cierre de sesión seguro

## Buenas Prácticas
- Validaciones del lado del servidor y cliente
- Uso de prepared statements (PDO)
- Manejo de sesiones seguro
- Auditoría de acciones críticas
- Código modular y documentado
- Paleta de colores extendida y consistente en todo el sistema

## Puntos de Mejora
- Implementar autenticación 2FA
- Integrar API de correo para notificaciones
- Mejorar la UI con animaciones y feedback (ya implementado en gran parte)
- Soporte para integración con apps externas (Google Calendar, Slack)
- Tests automatizados (PHPUnit)
- Buscador global y filtros avanzados
- Preferencias de usuario personalizables
- Soporte multilenguaje

## Instalación y Uso
1. Clonar el repositorio
2. Configurar la base de datos en `/config/db.php`
3. Instalar dependencias (si aplica)
4. Levantar el servidor local (XAMPP, WAMP, etc.)
5. Acceder vía navegador a `/public/index.php`

---

**Documenta cada módulo y función. Mantén el código seguro y auditable.**


## Nuevas implementaciones-----------------------------

      # 📋 TaskFlow - Sistema de Gestión Colaborativa

## 🚀 Descripción

TaskFlow es un sistema completo de gestión de tareas y proyectos colaborativos con elementos de gamificación diseñado para equipos educativos y profesionales. Incluye sistema de puntos, insignias, ranking y herramientas de colaboración en tiempo real.

## ✨ Características Principales

### 🎯 Gestión de Proyectos y Tareas
- **Proyectos ilimitados** con descripción y fechas límite
- **Tareas con prioridades** (Alta, Media, Baja)
- **Sistema de asignación** múltiple de usuarios
- **Vistas múltiples**: Lista, Kanban y Calendario
- **Seguimiento de progreso** con barras visuales

### 👥 Trabajo en Equipo
- **Creación de equipos** colaborativos
- **Roles de miembros** (Líder, Miembro)
- **Proyectos de equipo** vs proyectos personales
- **Gestión de permisos** y accesos

### 🏆 Sistema de Gamificación
- **Puntos por tareas completadas**
- **Insignias y logros** desbloqueables
- **Ranking individual** y por equipos
- **Estadísticas de productividad**

### 📊 Dashboard Intuitivo
- **Resumen de actividades**
- **Tareas pendientes** y próximas
- **Progreso de proyectos**
- **Insignias obtenidas**
- **Ranking de usuarios**
- **Modo claro/oscuro con switch visual y persistencia**
- **Animaciones y feedback visual en acciones**

## 🛠️ Tecnologías Utilizadas

- **Backend**: PHP 7.4+
- **Base de Datos**: MySQL
- **Frontend**: HTML5, CSS3, JavaScript
- **Estilos**: CSS Personalizado + Font Awesome
- **Características**: Responsive Design, AJAX, Session Management

## 📦 Estructura del Proyecto

```
proyect-task2/
├── config/
│   └── db.php                 # Configuración de base de datos
├── assets/                    # Recursos (imágenes, CSS, JS)
├── index.php                  # Página de inicio pública
├── login.php                  # Autenticación de usuarios
├── register.php               # Registro de nuevos usuarios
├── logout.php                 # Cierre de sesión
├── dashboard.php              # Dashboard principal
├── projects.php               # Gestión de proyectos
├── tasks.php                  # Gestión de tareas (lista + Kanban)
├── create_task.php            # Creación de nuevas tareas
├── calendar.php               # Vista de calendario
├── teams.php                  # Gestión de equipos
├── clasificacion.php          # Sistema de ranking
├── badges.php                 # Sistema de insignias
├── ranking.php                # Ranking de usuarios (nuevo)
├── admin_users.php            # Panel de administración
└── README.md                  # Este archivo
```

## 🗄️ Estructura de la Base de Datos

### Tablas Principales:
- **users** - Usuarios del sistema
- **teams** - Equipos de trabajo
- **user_teams** - Relación usuarios-equipos
- **projects** - Proyectos (personales o de equipo)
- **tasks** - Tareas con puntos de recompensa
- **task_assignments** - Asignación de tareas
- **user_points** - Sistema de puntos
- **badges** - Insignias disponibles
- **user_badges** - Insignias obtenidas
- **comments** - Comentarios en tareas
- **activity_log** - Registro de actividades

## 🚀 Instalación

### Requisitos Previos
- Servidor web (Apache, Nginx)
- PHP 7.4 o superior
- MySQL 5.7 o superior
- Extensiones PHP: PDO, MySQLi, session

### Pasos de Instalación

1. **Clonar o descargar el proyecto**
   ```bash
   git clone [url-del-repositorio]
   cd proyect-task2
   ```

2. **Configurar la base de datos**
   - Crear una base de datos MySQL
   - Importar el archivo `schema.sql`
   - Configurar credenciales en `config/db.php`

3. **Configurar el servidor web**
   - Punto raíz del proyecto al directorio principal
   - Asegurar permisos de escritura si es necesario

4. **Acceder al sistema**
   - Abrir `http://tudominio.com` en el navegador
   - Usar credenciales de demo o registrar nuevo usuario

## 👤 Cuentas de Demo

El sistema incluye cuentas preconfiguradas:

- **Administrador**: 
  - Email: `admin@taskflow.com`
  - Contraseña: `password`
  - Acceso completo al sistema

- **Profesor**:
  - Email: `profesor@taskflow.com` 
  - Contraseña: `password`
  - Puede crear proyectos y asignar tareas

- **Estudiante**:
  - Email: `estudiante@taskflow.com`
  - Contraseña: `password`
  - Usuario regular del sistema

## 🎮 Uso del Sistema

### Para Nuevos Usuarios
1. **Registrarse** en `register.php` (con selección de rol)
2. **Completar perfil** y explorar el dashboard
3. **Crear primer proyecto** o unirse a equipos existentes
4. **Comenzar a gestionar** tareas y ganar puntos

### Flujo de Trabajo Típico
1. **Crear proyecto** (personal o de equipo)
2. **Añadir tareas** con descripción y fechas
3. **Asignar tareas** a miembros del equipo
4. **Seguir progreso** en vista Kanban o calendario
5. **Completar tareas** para ganar puntos e insignias
6. **Revisar ranking** y estadísticas en el dashboard

## 🏆 Sistema de Gamificación

### Puntos
- **Tareas completadas**: 10 puntos base
- **Tareas de alta prioridad**: +5 puntos extra
- **Tareas completadas antes de fecha**: +2 puntos bonus

### Insignias Disponibles
- 🥇 **Primeros Pasos** - Primera tarea completada
- 🚀 **Productivo** - 10 tareas completadas  
- ⭐ **Super Estrella** - 50 tareas completadas
- 👑 **Líder de Equipo** - Crear primer equipo
- 🏅 **Puntuación Alta** - Alcanzar 500 puntos
- 🤝 **Colaborador** - Participar en 5 proyectos de equipo

## 🔧 Personalización

### Configuración de Puntos
Editar en `..*config/db.php` las funciones de gamificación:
```php
// En la función addPoints()
$points_reward = $task['points_reward']; // Configurable por tarea
```

### Nuevas Insignias
Agregar en la tabla `badges`:
```sql
INSERT INTO badges (name, description, points_required, tasks_required) 
VALUES ('Nueva Insignia', 'Descripción', 1000, 0);
```

## 🐛 Solución de Problemas

### Problemas Comunes

1. **Error de conexión a BD**
   - Verificar credenciales en `../config/db.php`
   - Asegurar que la base de datos existe

2. **Páginas en blanco**
   - Revisar logs de errores de PHP
   - Verificar que todas las dependencias estén cargadas

3. **Problemas de sesión**
   - Verificar configuración de session en PHP
   - Asegurar que cookies estén habilitadas

### Logs y Debug
- El sistema registra actividad en `activity_log`
- Errores se registran vía `error_log` de PHP

## 📈 Próximas Características

- [x] Modo claro/oscuro con switch visual y persistencia
- [x] Mejoras visuales y responsivas en todas las páginas principales
- [x] Animaciones suaves en tarjetas y botones
- [x] Feedback visual en acciones y formularios
- [x] Selección de rol en registro
- [x] Cierre de sesión seguro
- [x] Ranking de usuarios funcional y visual
- [ ] Notificaciones en tiempo real
- [ ] Integración con correo electrónico
- [ ] API REST para integraciones
- [ ] Aplicación móvil
- [ ] Informes avanzados y analytics
- [ ] Sistema de comentarios en tiempo real

## 📄 Licencia

Este proyecto está bajo la Licencia MIT - ver el archivo [LICENSE](LICENSE) para detalles.
---

**¡TaskFlow - Haciendo la gestión de proyectos más productiva y divertida!** 🚀

