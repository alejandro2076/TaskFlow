-- =============================================
-- SISTEMA DE GESTIÓN COLABORATIVA - SCHEMA COMPLETO
-- =============================================

DROP DATABASE IF EXISTS proyect_task2;
CREATE DATABASE proyect_task2;
USE proyect_task2;

-- =============================================
-- TABLAS BASE DEL SISTEMA
-- =============================================

-- Tabla de usuarios del sistema
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('estudiante', 'profesor', 'administrador') DEFAULT 'estudiante',
    avatar_url VARCHAR(500) DEFAULT 'assets/avatar_default.png',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de equipos para trabajo colaborativo
CREATE TABLE teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    leader_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (leader_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Tabla de relación usuarios-equipos (muchos a muchos)
CREATE TABLE user_teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    team_id INT,
    role ENUM('leader', 'member') DEFAULT 'member',
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    UNIQUE KEY (user_id, team_id)
);

-- Tabla de proyectos
CREATE TABLE projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_by INT,
    team_id INT NULL, -- NULL para proyectos personales
    is_public BOOLEAN DEFAULT FALSE,
    due_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
);

-- =============================================
-- TABLAS DE GESTIÓN DE TAREAS
-- =============================================

-- Tabla de tareas principales
CREATE TABLE tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    status ENUM('pendiente', 'en_progreso', 'completada', 'bloqueada') DEFAULT 'pendiente',
    priority ENUM('baja', 'media', 'alta') DEFAULT 'media',
    due_date DATE,
    project_id INT,
    points_reward INT DEFAULT 10, -- Puntos por completar la tarea
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabla de asignación de tareas a usuarios (muchos a muchos)
CREATE TABLE task_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT,
    user_id INT,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY (task_id, user_id)
);

-- =============================================
-- TABLAS DE COLABORACIÓN
-- =============================================

-- Tabla de comentarios en tareas
CREATE TABLE comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    content TEXT NOT NULL,
    user_id INT,
    task_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
);

-- =============================================
-- TABLAS DE GAMIFICACIÓN
-- =============================================

-- Tabla de puntos de usuarios
CREATE TABLE user_points (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    points INT NOT NULL,
    source ENUM('task', 'achievement', 'bonus') DEFAULT 'task',
    task_id INT NULL,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL
);

-- Tabla de insignias/logros
CREATE TABLE badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    image_url VARCHAR(500),
    points_required INT DEFAULT 0,
    tasks_required INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de relación usuarios-insignias
CREATE TABLE user_badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    badge_id INT,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (badge_id) REFERENCES badges(id) ON DELETE CASCADE,
    UNIQUE KEY (user_id, badge_id)
);

-- =============================================
-- DATOS INICIALES DEL SISTEMA
-- =============================================

-- Usuarios por defecto (contraseña: 'password')
INSERT INTO users (username, email, password, role) VALUES 
('admin', 'admin@taskflow.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'administrador'),
('profesor1', 'profesor@taskflow.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesor'),
('estudiante1', 'estudiante@taskflow.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'estudiante'),
('maria', 'maria@taskflow.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'estudiante');

-- Equipos iniciales
INSERT INTO teams (name, description, leader_id) VALUES 
('Equipo Desarrollo', 'Equipo de desarrollo de software', 1),
('Equipo Investigación', 'Equipo de investigación académica', 2),
('Equipo Diseño', 'Equipo de diseño UX/UI', 3);

-- Asignación de usuarios a equipos
INSERT INTO user_teams (user_id, team_id, role) VALUES 
(1, 1, 'leader'),
(2, 2, 'leader'),
(3, 3, 'leader'),
(4, 1, 'member'),
(3, 1, 'member'),
(4, 2, 'member');

-- Proyectos de ejemplo
INSERT INTO projects (name, description, created_by, team_id, due_date) VALUES 
('Sistema de Gestión Escolar', 'Desarrollo de plataforma para gestión académica', 1, 1, '2024-04-30'),
('Aplicación Móvil Educativa', 'App para aprendizaje interactivo', 2, 2, '2024-05-15'),
('Investigación Científica', 'Proyecto de investigación estudiantil', 3, 3, '2024-04-20'),
('Proyecto Personal María', 'Mi proyecto personal de tareas', 4, NULL, '2024-03-30');

-- Tareas de ejemplo
INSERT INTO tasks (title, description, status, priority, due_date, project_id, points_reward, created_by) VALUES 
('Diseñar base de datos', 'Crear esquema de base de datos para el sistema', 'completada', 'alta', '2024-03-15', 1, 15, 1),
('Desarrollo frontend', 'Implementar interfaz de usuario responsive', 'en_progreso', 'media', '2024-03-20', 1, 10, 1),
('Documentación API', 'Documentar endpoints del sistema', 'pendiente', 'baja', '2024-03-25', 1, 8, 1),
('Investigación mercado', 'Analizar competencia en apps educativas', 'pendiente', 'alta', '2024-03-18', 2, 12, 2),
('Diseño wireframes', 'Crear prototipos de la aplicación', 'en_progreso', 'media', '2024-03-22', 3, 10, 3),
('Tarea personal', 'Mi primera tarea personal', 'pendiente', 'baja', '2024-03-17', 4, 5, 4);

-- Asignaciones de tareas
INSERT INTO task_assignments (task_id, user_id) VALUES 
(1, 1), (1, 3),  -- Tarea 1 asignada a admin y estudiante1
(2, 4),          -- Tarea 2 asignada a maria
(3, 3),          -- Tarea 3 asignada a estudiante1
(4, 2), (4, 4),  -- Tarea 4 asignada a profesor1 y maria
(5, 3),          -- Tarea 5 asignada a estudiante1
(6, 4);          -- Tarea 6 asignada a maria

-- Insignias del sistema
INSERT INTO badges (name, description, image_url, points_required, tasks_required) VALUES 
('Primeros Pasos', 'Completa tu primera tarea', 'assets/badges/first_steps.png', 0, 1),
('Productivo', 'Completa 10 tareas', 'assets/badges/productive.png', 0, 10),
('Super Estrella', 'Completa 50 tareas', 'assets/badges/super_star.png', 0, 50),
('Líder de Equipo', 'Crea tu primer equipo', 'assets/badges/team_leader.png', 0, 0),
('Puntuación Alta', 'Alcanza 500 puntos', 'assets/badges/high_score.png', 500, 0),
('Colaborador', 'Participa en 5 proyectos de equipo', 'assets/badges/collaborator.png', 0, 5),
('Cumplidor', 'Completa todas las tareas a tiempo por una semana', 'assets/badges/on_time.png', 0, 7);

-- Puntos iniciales (ejemplo de tarea completada)
INSERT INTO user_points (user_id, points, source, task_id) VALUES 
(1, 15, 'task', 1),
(3, 15, 'task', 1);

-- Insignias ganadas (ejemplo)
INSERT INTO user_badges (user_id, badge_id) VALUES 
(1, 1), (1, 4),  -- admin tiene "Primeros Pasos" y "Líder de Equipo"
(3, 1);          -- estudiante1 tiene "Primeros Pasos"

-- Comentarios de ejemplo
INSERT INTO comments (content, user_id, task_id) VALUES 
('He terminado el diseño de la base de datos. ¿Pueden revisarlo?', 1, 1),
('Excelente trabajo! He revisado el diseño y está correcto.', 2, 1),
('Voy a comenzar con el frontend esta semana.', 4, 2);

-- =============================================
-- VISTAS ÚTILES PARA EL SISTEMA
-- =============================================

-- Vista para ranking de usuarios
CREATE VIEW user_ranking AS
SELECT 
    u.id,
    u.username,
    u.avatar_url,
    COALESCE(SUM(up.points), 0) as total_points,
    COUNT(DISTINCT ub.badge_id) as badges_count
FROM users u
LEFT JOIN user_points up ON u.id = up.user_id
LEFT JOIN user_badges ub ON u.id = ub.user_id
GROUP BY u.id, u.username, u.avatar_url
ORDER BY total_points DESC;

-- Vista para estadísticas de proyectos
CREATE VIEW project_stats AS
SELECT 
    p.id,
    p.name,
    p.due_date,
    COUNT(t.id) as total_tasks,
    COUNT(CASE WHEN t.status = 'completada' THEN 1 END) as completed_tasks,
    COUNT(CASE WHEN t.status != 'completada' AND t.due_date < CURDATE() THEN 1 END) as overdue_tasks
FROM projects p
LEFT JOIN tasks t ON p.id = t.project_id
GROUP BY p.id, p.name, p.due_date;

-- =============================================
-- ÍNDICES PARA MEJOR RENDIMIENTO
-- =============================================

CREATE INDEX idx_tasks_project_id ON tasks(project_id);
CREATE INDEX idx_tasks_status ON tasks(status);
CREATE INDEX idx_tasks_due_date ON tasks(due_date);
CREATE INDEX idx_user_points_user_id ON user_points(user_id);
CREATE INDEX idx_task_assignments_user_id ON task_assignments(user_id);
CREATE INDEX idx_comments_task_id ON comments(task_id);

-- =============================================
-- MENSAJE FINAL
-- =============================================

SELECT '✅ Base de datos creada exitosamente!' as message;
SELECT '📊 Usuarios creados: 4' as info;
SELECT '🏆 Equipos creados: 3' as info;
SELECT '📋 Proyectos creados: 4' as info;
SELECT '✅ Tareas creadas: 6' as info;
SELECT '🎯 Insignias disponibles: 7' as info;