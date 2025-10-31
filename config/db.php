<?php
session_start();

// Configuración de la base de datos
$host = 'localhost';
$dbname = 'proyect_task2';
$username = 'root'; // Cambiar según tu configuración
$password = ''; // Cambiar según tu configuración

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

// Función para obtener el usuario actual
function getCurrentUser() {
    global $pdo;
    if(isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return null;
}

// Función para verificar autenticación
function requireAuth() {
    if(!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}

// Función para agregar puntos a un usuario
function addPoints($user_id, $points, $source = 'task', $task_id = null) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO user_points (user_id, points, source, task_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $points, $source, $task_id]);
        
        // Verificar insignias por puntos
        checkPointsBadges($user_id);
        // Verificar insignias por tareas completadas
        checkTasksBadges($user_id);
        
        return true;
    } catch(PDOException $e) {
        error_log("Error adding points: " . $e->getMessage());
        return false;
    }
}

// Función para verificar insignias por puntos
function checkPointsBadges($user_id) {
    global $pdo;
    
    // Obtener total de puntos del usuario
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(points), 0) as total_points FROM user_points WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_points = $stmt->fetch(PDO::FETCH_ASSOC)['total_points'];
    
    // Buscar insignias que cumplan el criterio de puntos
    $stmt = $pdo->prepare("SELECT * FROM badges WHERE points_required > 0 AND points_required <= ?");
    $stmt->execute([$total_points]);
    $badges = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($badges as $badge) {
        grantBadge($user_id, $badge['id']);
    }
}

// Función para verificar insignias por tareas completadas
function checkTasksBadges($user_id) {
    global $pdo;
    
    // Obtener total de tareas completadas
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as completed_tasks 
        FROM tasks t 
        JOIN task_assignments ta ON t.id = ta.task_id 
        WHERE ta.user_id = ? AND t.status = 'completada'
    ");
    $stmt->execute([$user_id]);
    $completed_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['completed_tasks'];
    
    // Buscar insignias que cumplan el criterio de tareas
    $stmt = $pdo->prepare("SELECT * FROM badges WHERE tasks_required > 0 AND tasks_required <= ?");
    $stmt->execute([$completed_tasks]);
    $badges = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($badges as $badge) {
        grantBadge($user_id, $badge['id']);
    }
}

// Función para otorgar una insignia a un usuario
function grantBadge($user_id, $badge_id) {
    global $pdo;
    
    try {
        // Verificar si el usuario ya tiene la insignia
        $stmt = $pdo->prepare("SELECT * FROM user_badges WHERE user_id = ? AND badge_id = ?");
        $stmt->execute([$user_id, $badge_id]);
        
        if(!$stmt->fetch()) {
            // Otorgar insignia
            $stmt = $pdo->prepare("INSERT INTO user_badges (user_id, badge_id) VALUES (?, ?)");
            $stmt->execute([$user_id, $badge_id]);
            return true;
        }
    } catch(PDOException $e) {
        error_log("Error granting badge: " . $e->getMessage());
    }
    return false;
}

// Función para completar una tarea
function completeTask($task_id, $user_id) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Actualizar estado de la tarea
        $stmt = $pdo->prepare("UPDATE tasks SET status = 'completada' WHERE id = ?");
        $stmt->execute([$task_id]);
        
        // Obtener puntos de recompensa de la tarea
        $stmt = $pdo->prepare("SELECT points_reward FROM tasks WHERE id = ?");
        $stmt->execute([$task_id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Agregar puntos al usuario
        if($task && $task['points_reward'] > 0) {
            addPoints($user_id, $task['points_reward'], 'task', $task_id);
        }
        
        $pdo->commit();
        return true;
    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Error completing task: " . $e->getMessage());
        return false;
    }
}

// Función para obtener estadísticas de usuario
function getUserStats($user_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            (SELECT COUNT(*) FROM tasks t 
             JOIN task_assignments ta ON t.id = ta.task_id 
             WHERE ta.user_id = ? AND t.status != 'completada') as pending_tasks,
            
            (SELECT COUNT(*) FROM tasks t 
             JOIN task_assignments ta ON t.id = ta.task_id 
             WHERE ta.user_id = ? AND t.status = 'en_progreso') as in_progress_tasks,
            
            (SELECT COUNT(*) FROM tasks t 
             JOIN task_assignments ta ON t.id = ta.task_id 
             WHERE ta.user_id = ? AND t.status = 'completada') as completed_tasks,
            
            (SELECT COALESCE(SUM(up.points), 0) FROM user_points up 
             WHERE up.user_id = ?) as total_points,
             
            (SELECT COUNT(*) FROM projects WHERE created_by = ? OR team_id IN 
             (SELECT team_id FROM user_teams WHERE user_id = ?)) as total_projects,
             
            (SELECT COUNT(DISTINCT ub.badge_id) FROM user_badges ub 
             WHERE ub.user_id = ?) as total_badges
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Función para obtener tareas del usuario
function getUserTasks($user_id, $status = null, $limit = null) {
    global $pdo;
    
    $sql = "
        SELECT t.*, p.name as project_name, 
               TIMESTAMPDIFF(DAY, CURDATE(), t.due_date) as days_remaining
        FROM tasks t
        JOIN task_assignments ta ON t.id = ta.task_id
        JOIN projects p ON t.project_id = p.id
        WHERE ta.user_id = ?
    ";
    
    $params = [$user_id];
    
    if($status) {
        $sql .= " AND t.status = ?";
        $params[] = $status;
    }
    
    $sql .= " ORDER BY t.priority DESC, t.due_date ASC";
    
    if($limit) {
        $sql .= " LIMIT ?";
        $params[] = $limit;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Función para obtener proyectos del usuario
function getUserProjects($user_id, $limit = null) {
    global $pdo;
    
    $sql = "
        SELECT p.*, t.name as team_name,
               COUNT(task.id) as total_tasks,
               COUNT(CASE WHEN task.status = 'completada' THEN 1 END) as completed_tasks
        FROM projects p
        LEFT JOIN teams t ON p.team_id = t.id
        LEFT JOIN tasks task ON p.id = task.project_id
        WHERE p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?)
        GROUP BY p.id
        ORDER BY p.created_at DESC
    ";
    
    $params = [$user_id, $user_id];
    
    if($limit) {
        $sql .= " LIMIT ?";
        $params[] = $limit;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Función para obtener ranking de usuarios
function getUserRanking($limit = 10) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT u.username, u.avatar_url, 
               COALESCE(SUM(up.points), 0) as total_points,
               COUNT(DISTINCT ub.badge_id) as badges_count
        FROM users u
        LEFT JOIN user_points up ON u.id = up.user_id
        LEFT JOIN user_badges ub ON u.id = ub.user_id
        GROUP BY u.id, u.username, u.avatar_url
        ORDER BY total_points DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Función para obtener insignias del usuario
function getUserBadges($user_id, $limit = null) {
    global $pdo;
    
    $sql = "
        SELECT b.*, ub.earned_at 
        FROM badges b
        JOIN user_badges ub ON b.id = ub.badge_id
        WHERE ub.user_id = ?
        ORDER BY ub.earned_at DESC
    ";
    
    $params = [$user_id];
    
    if($limit) {
        $sql .= " LIMIT ?";
        $params[] = $limit;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Función para verificar permisos de proyecto
function canUserAccessProject($user_id, $project_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT p.* 
        FROM projects p
        LEFT JOIN user_teams ut ON p.team_id = ut.team_id
        WHERE p.id = ? AND (p.created_by = ? OR ut.user_id = ? OR p.is_public = 1)
        LIMIT 1
    ");
    $stmt->execute([$project_id, $user_id, $user_id]);
    return $stmt->fetch() !== false;
}

// Función para verificar permisos de tarea
function canUserAccessTask($user_id, $task_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT t.* 
        FROM tasks t
        JOIN task_assignments ta ON t.id = ta.task_id
        JOIN projects p ON t.project_id = p.id
        LEFT JOIN user_teams ut ON p.team_id = ut.team_id
        WHERE t.id = ? AND (ta.user_id = ? OR p.created_by = ? OR ut.user_id = ? OR p.is_public = 1)
        LIMIT 1
    ");
    $stmt->execute([$task_id, $user_id, $user_id, $user_id]);
    return $stmt->fetch() !== false;
}

// Función para registrar actividad
function logActivity($user_id, $action, $details = null) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $action, $details]);
        return true;
    } catch(PDOException $e) {
        error_log("Error logging activity: " . $e->getMessage());
        return false;
    }
}

// Manejo de errores
function handleError($message, $redirect = null) {
    $_SESSION['error'] = $message;
    if($redirect) {
        header("Location: $redirect");
        exit;
    }
}

// Manejo de éxito
function handleSuccess($message, $redirect = null) {
    $_SESSION['success'] = $message;
    if($redirect) {
        header("Location: $redirect");
        exit;
    }
}

// Función para sanitizar entrada
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Función para validar email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Función para generar avatar URL
function generateAvatarUrl($username, $size = 50) {
    $initials = strtoupper(substr($username, 0, 2));
    $color = substr(md5($username), 0, 6);
    return "https://ui-avatars.com/api/?name=$initials&background=$color&color=fff&size=$size";
}

// Inicializar tabla de logs de actividad si no existe
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activity_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT,
            action VARCHAR(255) NOT NULL,
            details TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
} catch(PDOException $e) {
    // La tabla puede ya existir, ignorar error
}
?>