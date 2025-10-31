<?php
require_once 'config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Verificar si es administrador
if ($user['role'] !== 'administrador') {
    header("Location: dashboard.php");
    exit;
}

// Manejar acciones de administración
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_role'])) {
        $target_user_id = $_POST['user_id'];
        $new_role = $_POST['role'];
        
        try {
            $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->execute([$new_role, $target_user_id]);
            
            // Registrar actividad
            logActivity($user_id, 'admin_update_role', "Rol actualizado para usuario ID: $target_user_id");
            
            $_SESSION['success'] = 'Rol actualizado exitosamente';
        } catch (PDOException $e) {
            $_SESSION['error'] = 'Error al actualizar el rol: ' . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_user'])) {
        $target_user_id = $_POST['user_id'];
        
        // No permitir eliminarse a sí mismo
        if ($target_user_id == $user_id) {
            $_SESSION['error'] = 'No puedes eliminar tu propia cuenta';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$target_user_id]);
                
                // Registrar actividad
                logActivity($user_id, 'admin_delete_user', "Usuario eliminado ID: $target_user_id");
                
                $_SESSION['success'] = 'Usuario eliminado exitosamente';
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Error al eliminar usuario: ' . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['reset_password'])) {
        $target_user_id = $_POST['user_id'];
        
        try {
            $new_password = password_hash('password', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$new_password, $target_user_id]);
            
            // Registrar actividad
            logActivity($user_id, 'admin_reset_password', "Contraseña reseteada para usuario ID: $target_user_id");
            
            $_SESSION['success'] = 'Contraseña reseteada a "password"';
        } catch (PDOException $e) {
            $_SESSION['error'] = 'Error al resetear contraseña: ' . $e->getMessage();
        }
    }
}

// Obtener estadísticas del sistema
$stats_stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_users,
        COUNT(CASE WHEN role = 'administrador' THEN 1 END) as admin_users,
        COUNT(CASE WHEN role = 'profesor' THEN 1 END) as teacher_users,
        COUNT(CASE WHEN role = 'estudiante' THEN 1 END) as student_users,
        (SELECT COUNT(*) FROM projects) as total_projects,
        (SELECT COUNT(*) FROM tasks) as total_tasks,
        (SELECT COUNT(*) FROM teams) as total_teams,
        (SELECT COUNT(*) FROM user_points) as total_points_given
");
$stats_stmt->execute();
$system_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Obtener todos los usuarios
$users_stmt = $pdo->prepare("
    SELECT u.*, 
           COUNT(DISTINCT p.id) as projects_created,
           COUNT(DISTINCT t.id) as tasks_created,
           COUNT(DISTINCT ut.team_id) as teams_joined,
           COALESCE(SUM(up.points), 0) as total_points,
           COUNT(DISTINCT ub.badge_id) as badges_earned,
           MAX(up.earned_at) as last_activity
    FROM users u
    LEFT JOIN projects p ON u.id = p.created_by
    LEFT JOIN tasks t ON u.id = t.created_by
    LEFT JOIN user_teams ut ON u.id = ut.user_id
    LEFT JOIN user_points up ON u.id = up.user_id
    LEFT JOIN user_badges ub ON u.id = ub.user_id
    GROUP BY u.id
    ORDER BY u.created_at DESC
");
$users_stmt->execute();
$all_users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener actividad reciente
$activity_stmt = $pdo->prepare("
    SELECT al.*, u.username 
    FROM activity_log al
    JOIN users u ON al.user_id = u.id
    ORDER BY al.created_at DESC
    LIMIT 20
");
$activity_stmt->execute();
$recent_activity = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - TaskFlow</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 20px 30px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo h1 {
            color: #4f46e5;
            font-size: 28px;
            font-weight: 700;
        }

        .admin-badge {
            background: #ef4444;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
            font-weight: 600;
            margin-left: 10px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }

        .controls {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 24px;
            background: #4f46e5;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn:hover {
            background: #4338ca;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #6b7280;
        }

        .btn-secondary:hover {
            background: #374151;
        }

        .btn-danger {
            background: #ef4444;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-warning {
            background: #f59e0b;
        }

        .btn-warning:hover {
            background: #d97706;
        }

        /* Estadísticas del Sistema */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .stat-users .stat-number { color: #4f46e5; }
        .stat-projects .stat-number { color: #10b981; }
        .stat-tasks .stat-number { color: #f59e0b; }
        .stat-teams .stat-number { color: #ef4444; }

        .stat-label {
            font-size: 0.9em;
            color: #6b7280;
            font-weight: 500;
        }

        /* Layout Principal */
        .admin-layout {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 30px;
        }

        /* Tabla de Usuarios */
        .users-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .section-title {
            font-size: 1.5em;
            font-weight: 600;
            color: #1f2937;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
        }

        .users-table th {
            background: #f8fafc;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        .users-table td {
            padding: 15px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }

        .users-table tr:hover {
            background: #f8fafc;
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-avatar-small {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #4f46e5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 0.9em;
        }

        .user-info-small h4 {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 2px;
        }

        .user-info-small .email {
            font-size: 0.875em;
            color: #6b7280;
        }

        .role-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75em;
            font-weight: 600;
            text-transform: capitalize;
        }

        .role-administrador { background: #fef2f2; color: #dc2626; }
        .role-profesor { background: #f0f9ff; color: #0369a1; }
        .role-estudiante { background: #f0fdf4; color: #059669; }

        .user-stats {
            display: flex;
            gap: 15px;
            font-size: 0.875em;
            color: #6b7280;
        }

        .user-stat {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 0.75em;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .action-btn.primary {
            background: #4f46e5;
            color: white;
        }

        .action-btn.warning {
            background: #f59e0b;
            color: white;
        }

        .action-btn.danger {
            background: #ef4444;
            color: white;
        }

        /* Panel Lateral */
        .sidebar {
            display: flex;
            flex-direction: column;
            gap: 25px;
        }

        .activity-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .activity-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .activity-item {
            padding: 15px;
            border-left: 4px solid #4f46e5;
            background: #f8fafc;
            border-radius: 0 8px 8px 0;
            margin-bottom: 10px;
        }

        .activity-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }

        .activity-user {
            font-weight: 600;
            color: #1f2937;
        }

        .activity-time {
            font-size: 0.75em;
            color: #6b7280;
        }

        .activity-action {
            font-size: 0.875em;
            color: #6b7280;
        }

        .quick-actions {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .quick-action-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .quick-action-btn {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #374151;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .quick-action-btn:hover {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }

        .quick-action-icon {
            width: 40px;
            height: 40px;
            background: #4f46e5;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2em;
        }

        .quick-action-btn:hover .quick-action-icon {
            background: white;
            color: #4f46e5;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }

        .modal-content {
            background: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            padding: 20px 25px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            color: #1f2937;
            font-size: 1.5em;
            font-weight: 600;
        }

        .close {
            color: #6b7280;
            font-size: 1.5em;
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .close:hover {
            color: #374151;
        }

        .modal-body {
            padding: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #374151;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }

        /* Alert Styles */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }

        .alert-success {
            background: #f0fdf4;
            border-color: #10b981;
            color: #065f46;
        }

        .alert-error {
            background: #fef2f2;
            border-color: #ef4444;
            color: #991b1b;
        }

        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .header-top {
                flex-direction: column;
                gap: 15px;
            }
            
            .controls {
                justify-content: center;
            }
            
            .users-table {
                display: block;
                overflow-x: auto;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .user-stats {
                flex-direction: column;
                gap: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="header-top">
                <div class="logo">
                    <a href="dashboard.php" style="text-decoration: none; color: inherit;">
                        <h1><i class="fas fa-cogs"></i> Panel de Administración</h1>
                    </a>
                    <span class="admin-badge">ADMIN</span>
                </div>
                <div class="user-info">
                    <div class="user-avatar">
                        <?= strtoupper(substr($user['username'], 0, 2)) ?>
                    </div>
                    <div>
                        <strong><?= htmlspecialchars($user['username']) ?></strong>
                        <div style="color: #6b7280; font-size: 0.875em;"><?= $user['role'] ?></div>
                    </div>
                </div>
            </div>
            
            <div class="controls">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Volver al Dashboard
                </a>
                <a href="logout.php" class="btn btn-danger">
                    <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
                </a>
            </div>
        </div>

        <!-- Mensajes -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error'] ?>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Estadísticas del Sistema -->
        <div class="stats-grid">
            <div class="stat-card stat-users">
                <div class="stat-number"><?= $system_stats['total_users'] ?></div>
                <div class="stat-label">Usuarios Totales</div>
                <div style="font-size: 0.8em; color: #6b7280; margin-top: 10px;">
                    <?= $system_stats['admin_users'] ?> admin, 
                    <?= $system_stats['teacher_users'] ?> profesores, 
                    <?= $system_stats['student_users'] ?> estudiantes
                </div>
            </div>
            <div class="stat-card stat-projects">
                <div class="stat-number"><?= $system_stats['total_projects'] ?></div>
                <div class="stat-label">Proyectos</div>
            </div>
            <div class="stat-card stat-tasks">
                <div class="stat-number"><?= $system_stats['total_tasks'] ?></div>
                <div class="stat-label">Tareas</div>
            </div>
            <div class="stat-card stat-teams">
                <div class="stat-number"><?= $system_stats['total_teams'] ?></div>
                <div class="stat-label">Equipos</div>
            </div>
        </div>

        <div class="admin-layout">
            <!-- Contenido Principal -->
            <div>
                <!-- Gestión de Usuarios -->
                <div class="users-section">
                    <div class="section-header">
                        <div class="section-title">Gestión de Usuarios</div>
                    </div>
                    
                    <table class="users-table">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Rol</th>
                                <th>Estadísticas</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($all_users as $usr): ?>
                                <tr>
                                    <td>
                                        <div class="user-cell">
                                            <div class="user-avatar-small">
                                                <?= strtoupper(substr($usr['username'], 0, 2)) ?>
                                            </div>
                                            <div class="user-info-small">
                                                <h4><?= htmlspecialchars($usr['username']) ?></h4>
                                                <div class="email"><?= htmlspecialchars($usr['email']) ?></div>
                                                <div style="font-size: 0.75em; color: #6b7280;">
                                                    Registrado: <?= date('d/m/Y', strtotime($usr['created_at'])) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="role-badge role-<?= $usr['role'] ?>">
                                            <?= $usr['role'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="user-stats">
                                            <div class="user-stat">
                                                <i class="fas fa-folder"></i>
                                                <?= $usr['projects_created'] ?> proyectos
                                            </div>
                                            <div class="user-stat">
                                                <i class="fas fa-tasks"></i>
                                                <?= $usr['tasks_created'] ?> tareas
                                            </div>
                                            <div class="user-stat">
                                                <i class="fas fa-star"></i>
                                                <?= $usr['total_points'] ?> puntos
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="action-btn primary" 
                                                    onclick="openRoleModal(<?= $usr['id'] ?>, '<?= htmlspecialchars($usr['username']) ?>', '<?= $usr['role'] ?>')">
                                                <i class="fas fa-user-cog"></i> Rol
                                            </button>
                                            <button class="action-btn warning" 
                                                    onclick="resetPassword(<?= $usr['id'] ?>, '<?= htmlspecialchars($usr['username']) ?>')">
                                                <i class="fas fa-key"></i> Pass
                                            </button>
                                            <?php if($usr['id'] != $user_id): ?>
                                                <button class="action-btn danger" 
                                                        onclick="deleteUser(<?= $usr['id'] ?>, '<?= htmlspecialchars($usr['username']) ?>')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="sidebar">
                <!-- Actividad Reciente -->
                <div class="activity-section">
                    <div class="section-header">
                        <div class="section-title">Actividad Reciente</div>
                    </div>
                    <div class="activity-list">
                        <?php if (empty($recent_activity)): ?>
                            <div style="text-align: center; color: #6b7280; padding: 20px;">
                                No hay actividad reciente
                            </div>
                        <?php else: ?>
                            <?php foreach($recent_activity as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-header">
                                        <div class="activity-user"><?= htmlspecialchars($activity['username']) ?></div>
                                        <div class="activity-time"><?= date('H:i', strtotime($activity['created_at'])) ?></div>
                                    </div>
                                    <div class="activity-action"><?= htmlspecialchars($activity['action']) ?></div>
                                    <?php if($activity['details']): ?>
                                        <div style="font-size: 0.75em; color: #6b7280; margin-top: 5px;">
                                            <?= htmlspecialchars($activity['details']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Acciones Rápidas -->
                <div class="quick-actions">
                    <div class="section-header">
                        <div class="section-title">Acciones Rápidas</div>
                    </div>
                    <div class="quick-action-grid">
                        <a href="clasificacion.php" class="quick-action-btn">
                            <div class="quick-action-icon">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <div>
                                <div style="font-weight: 600;">Ver Ranking</div>
                                <div style="font-size: 0.875em; color: inherit;">Estadísticas de usuarios</div>
                            </div>
                        </a>
                        <a href="projects.php" class="quick-action-btn">
                            <div class="quick-action-icon">
                                <i class="fas fa-folder"></i>
                            </div>
                            <div>
                                <div style="font-weight: 600;">Gestionar Proyectos</div>
                                <div style="font-size: 0.875em; color: inherit;">Todos los proyectos</div>
                            </div>
                        </a>
                        <a href="teams.php" class="quick-action-btn">
                            <div class="quick-action-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div>
                                <div style="font-weight: 600;">Gestionar Equipos</div>
                                <div style="font-size: 0.875em; color: inherit;">Equipos y miembros</div>
                            </div>
                        </a>
                        <button class="quick-action-btn" onclick="exportData()">
                            <div class="quick-action-icon">
                                <i class="fas fa-download"></i>
                            </div>
                            <div>
                                <div style="font-weight: 600;">Exportar Datos</div>
                                <div style="font-size: 0.875em; color: inherit;">Backup del sistema</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para cambiar rol -->
    <div id="roleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="roleModalTitle">Cambiar Rol de Usuario</h2>
                <span class="close" onclick="closeModal('roleModal')">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" id="roleForm">
                    <input type="hidden" name="user_id" id="modalUserId">
                    <input type="hidden" name="update_role" value="1">
                    
                    <div class="form-group">
                        <label for="new_role">Seleccionar Nuevo Rol</label>
                        <select id="new_role" name="role" class="form-select" required>
                            <option value="estudiante">Estudiante</option>
                            <option value="profesor">Profesor</option>
                            <option value="administrador">Administrador</option>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('roleModal')">
                            Cancelar
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Actualizar Rol
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Funciones del modal
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function openRoleModal(userId, username, currentRole) {
            document.getElementById('modalUserId').value = userId;
            document.getElementById('roleModalTitle').textContent = `Cambiar Rol - ${username}`;
            document.getElementById('new_role').value = currentRole;
            openModal('roleModal');
        }

        function resetPassword(userId, username) {
            if (confirm(`¿Estás seguro de resetear la contraseña de "${username}" a "password"?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const userIdInput = document.createElement('input');
                userIdInput.name = 'user_id';
                userIdInput.value = userId;
                
                const resetInput = document.createElement('input');
                resetInput.name = 'reset_password';
                resetInput.value = '1';
                
                form.appendChild(userIdInput);
                form.appendChild(resetInput);
                document.body.appendChild(form);
                form.submit();
            }
        }

        function deleteUser(userId, username) {
            if (confirm(`¿Estás seguro de eliminar al usuario "${username}"? Esta acción no se puede deshacer.`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const userIdInput = document.createElement('input');
                userIdInput.name = 'user_id';
                userIdInput.value = userId;
                
                const deleteInput = document.createElement('input');
                deleteInput.name = 'delete_user';
                deleteInput.value = '1';
                
                form.appendChild(userIdInput);
                form.appendChild(deleteInput);
                document.body.appendChild(form);
                form.submit();
            }
        }

        function exportData() {
            alert('Función de exportación de datos en desarrollo...');
        }

        // Cerrar modal al hacer click fuera
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            }
        }

        // Auto-scroll para la actividad reciente
        document.addEventListener('DOMContentLoaded', function() {
            const activityList = document.querySelector('.activity-list');
            if (activityList) {
                activityList.scrollTop = 0;
            }
        });
    </script>
</body>
</html>