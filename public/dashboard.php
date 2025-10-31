<?php
require_once '../config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Obtener datos del usuario
$user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->execute([$user_id]);
$user = $user_stmt->fetch(PDO::FETCH_ASSOC);

// Obtener estadísticas generales
$stats_stmt = $pdo->prepare("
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
$stats_stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Obtener proyectos recientes
$projects_stmt = $pdo->prepare("
    SELECT p.*, t.name as team_name,
           COUNT(task.id) as total_tasks,
           COUNT(CASE WHEN task.status = 'completada' THEN 1 END) as completed_tasks
    FROM projects p
    LEFT JOIN teams t ON p.team_id = t.id
    LEFT JOIN tasks task ON p.id = task.project_id
    WHERE p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?)
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT 4
");
$projects_stmt->execute([$user_id, $user_id]);
$recent_projects = $projects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener tareas pendientes
$tasks_stmt = $pdo->prepare("
    SELECT t.*, p.name as project_name, 
           TIMESTAMPDIFF(DAY, CURDATE(), t.due_date) as days_remaining
    FROM tasks t
    JOIN task_assignments ta ON t.id = ta.task_id
    JOIN projects p ON t.project_id = p.id
    WHERE ta.user_id = ? AND t.status != 'completada'
    ORDER BY t.priority DESC, t.due_date ASC
    LIMIT 6
");
$tasks_stmt->execute([$user_id]);
$pending_tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener insignias del usuario
$badges_stmt = $pdo->prepare("
    SELECT b.*, ub.earned_at 
    FROM badges b
    JOIN user_badges ub ON b.id = ub.badge_id
    WHERE ub.user_id = ?
    ORDER BY ub.earned_at DESC
    LIMIT 6
");
$badges_stmt->execute([$user_id]);
$user_badges = $badges_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener ranking de usuarios (top 5)
$ranking_stmt = $pdo->prepare("
    SELECT u.username, u.avatar_url, 
           COALESCE(SUM(up.points), 0) as total_points,
           COUNT(DISTINCT ub.badge_id) as badges_count
    FROM users u
    LEFT JOIN user_points up ON u.id = up.user_id
    LEFT JOIN user_badges ub ON u.id = ub.user_id
    GROUP BY u.id, u.username, u.avatar_url
    ORDER BY total_points DESC
    LIMIT 5
");
$ranking_stmt->execute();
$user_ranking = $ranking_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskFlow - Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --light-0: #f8f9fa;
            --light-1: #e9ecef;
            --light-2: #dee2e6;
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --accent: #8b5cf6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --gray-0: #f8fafc;
            --gray-1: #e5e7eb;
            --gray-2: #6b7280;
            --dark-0: #495057;
            --dark-1: #343a40;
            --dark-2: #212529;
            --dark-accent: #7c3aed;
            --dark-success: #10b981;
            --dark-warning: #f59e0b;
            --dark-danger: #ef4444;
        }
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--light-0);
            transition: background 0.3s ease;
            color: #333;
        }

        body.dark {
            background: var(--dark-2);
            color: #f8f9fa;
        }

        .dashboard-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px 10px 40px 10px;
        }

        /* Header Styles */
        .header {
            background: rgba(255, 255, 255, 0.97);
            backdrop-filter: blur(10px);
            padding: 24px 20px;
            border-radius: 18px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.10);
            margin-bottom: 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo h1 {
            color: #4f46e5;
            font-size: 30px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .logo-icon {
            background: #4f46e5;
            color: white;
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 20px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 22px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.97);
            padding: 28px 18px 22px 18px;
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.10);
            backdrop-filter: blur(10px);
            text-align: center;
            transition: transform 0.3s ease;
            margin: 0 2px;
        }

        .stat-card:hover {
            transform: translateY(-5px) scale(1.03);
        }

        .stat-number {
            font-size: 2.6em;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .stat-pending .stat-number { color: #f59e0b; }
        .stat-progress .stat-number { color: #3b82f6; }
        .stat-completed .stat-number { color: #10b981; }
        .stat-points .stat-number { color: #8b5cf6; }

        /* Main Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 32px;
        }

        @media (max-width: 1100px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 700px) {
            .dashboard-container {
                padding: 8px 2px 20px 2px;
            }
            .header {
                flex-direction: column;
                gap: 18px;
                padding: 16px 6px;
            }
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 12px;
            }
        }

        @media (max-width: 500px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .section {
                padding: 12px 4px;
            }
        }

        /* Section Styles */
        .section {
            background: rgba(255, 255, 255, 0.97);
            backdrop-filter: blur(10px);
            padding: 28px 18px 22px 18px;
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.10);
            margin-bottom: 32px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 12px;
        }

        .section-header h2 {
            color: #374151;
            font-size: 1.3em;
            font-weight: 600;
            margin-left: 4px;
        }

        .view-all {
            color: #4f46e5;
            text-decoration: none;
            font-weight: 500;
            margin-right: 4px;
        }

        /* Task Items */
        .task-item {
            background: #f8fafc;
            padding: 18px 12px 12px 12px;
            border-radius: 12px;
            margin-bottom: 16px;
            border-left: 4px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .task-item:hover {
            background: #f1f5f9;
            transform: translateX(5px) scale(1.01);
        }

        .task-item.priority-alta { border-left-color: #ef4444; }
        .task-item.priority-media { border-left-color: #f59e0b; }
        .task-item.priority-baja { border-left-color: #10b981; }

        .task-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 8px;
        }

        .task-title {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 2px;
        }

        .task-meta {
            display: flex;
            gap: 15px;
            font-size: 0.93em;
            color: #6b7280;
            margin-top: 2px;
        }

        .task-project {
            color: #4f46e5;
            font-weight: 500;
        }

        .days-remaining {
            font-weight: 600;
        }

        .days-remaining.urgent { color: #ef4444; }
        .days-remaining.warning { color: #f59e0b; }
        .days-remaining.normal { color: #10b981; }

        /* Project Cards */
        .project-card {
            background: #f8fafc;
            padding: 22px 12px 16px 12px;
            border-radius: 12px;
            margin-bottom: 16px;
            border-left: 4px solid #4f46e5;
        }

        .project-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .project-title {
            font-weight: 600;
            color: #1f2937;
            font-size: 1.1em;
        }

        .project-team {
            background: #4f46e5;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
        }

        .project-progress {
            margin-top: 10px;
        }

        .progress-bar {
            background: #e5e7eb;
            border-radius: 10px;
            height: 8px;
            overflow: hidden;
        }

        .progress-fill {
            background: #4f46e5;
            height: 100%;
            transition: width 0.3s ease;
        }

        .progress-text {
            font-size: 0.93em;
            color: #6b7280;
            margin-top: 5px;
        }

        /* Badges Grid */
        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
            gap: 15px;
        }

        .badge-item {
            text-align: center;
        }

        .badge-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #f59e0b, #d97706);
            border-radius: 50%;
            margin: 0 auto 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5em;
        }

        .badge-name {
            font-size: 0.85em;
            font-weight: 500;
            color: #374151;
        }

        /* Ranking List */
        .ranking-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .ranking-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 6px;
            background: #f8fafc;
            border-radius: 10px;
            margin-bottom: 10px;
        }

        .rank-position {
            background: #4f46e5;
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.93em;
        }

        .rank-position.top-1 { background: linear-gradient(135deg, #f59e0b, #d97706); }
        .rank-position.top-2 { background: linear-gradient(135deg, #6b7280, #4b5563); }
        .rank-position.top-3 { background: linear-gradient(135deg, #92400e, #78350f); }

        .rank-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #4f46e5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }

        .rank-info {
            flex: 1;
        }

        .rank-name {
            font-weight: 600;
            color: #1f2937;
        }

        .rank-points {
            font-size: 0.93em;
            color: #6b7280;
        }

        /* Navigation */
        .nav-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }

        .nav-card {
            background: #4f46e5;
            color: white;
            padding: 20px 8px;
            border-radius: 10px;
            text-align: center;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .nav-card:hover {
            background: #4338ca;
            transform: translateY(-3px) scale(1.03);
        }

        .nav-icon {
            font-size: 2em;
            margin-bottom: 10px;
        }

        .nav-text {
            font-weight: 500;
        }

        /* Workspace Section */
        .workspaces {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }

        .workspace-card {
            background: #f8fafc;
            padding: 20px 8px;
            border-radius: 10px;
            text-align: center;
            border: 2px solid #e5e7eb;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .workspace-card:hover {
            border-color: #4f46e5;
            transform: translateY(-3px) scale(1.03);
        }

        .workspace-icon {
            font-size: 2em;
            color: #4f46e5;
            margin-bottom: 10px;
        }

        .workspace-name {
            font-weight: 600;
            color: #374151;
        }

        input#toggle-button {
            position: absolute;
            left: -9999px;
        }
        label[for="toggle-button"] {
            background: var(--light-2);
            border-radius: 20px;
            cursor: pointer;
            height: 38px;
            position: relative;
            width: 68px;
            display: inline-block;
            vertical-align: middle;
            margin-left: 18px;
        }
        #toggle-button:checked + label {
            background: var(--dark-0);
        }
        label .sun-moon {
            background: var(--light-1);
            border-radius: 50%;
            height: 30px;
            margin: 4px;
            transition: transform 0.3s ease, background 0.3s ease;
            width: 30px;
        }
        #toggle-button:checked + label .sun-moon {
            background: var(--dark-1);
            transform: translateX(30px);
        }
        /* Ajustes para los componentes en modo oscuro */
        body.dark .header,
        body.dark .section,
        body.dark .stat-card {
            background: var(--dark-1) !important;
            color: #f8f9fa !important;
        }
        body.dark .logo h1,
        body.dark .workspace-name,
        body.dark .rank-name,
        body.dark .badge-name {
            color: #f8f9fa !important;
        }
        body.dark .nav-card {
            background: var(--dark-0) !important;
            color: #f8f9fa !important;
        }
        body.dark .nav-card:hover {
            background: #222 !important;
        }
        body.dark .workspace-card {
            background: var(--dark-0) !important;
            color: #f8f9fa !important;
            border-color: var(--dark-1) !important;
        }
        body.dark .workspace-card:hover {
            border-color: #fff !important;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Header -->
        <div class="header">
            <div class="logo">
                <div class="logo-icon">
                    <i class="fas fa-tasks"></i>
                </div>
                <h1>TaskFlow</h1>
            </div>
            <div class="user-info">
                <div class="user-avatar">
                    <?= strtoupper(substr($user['username'], 0, 2)) ?>
                </div>
                <div>
                    <strong><?= htmlspecialchars($user['username']) ?></strong>
                    <div style="color: #6b7280; font-size: 0.875em;"><?= $user['role'] ?></div>
                </div>
                <a href="logout.php" style="margin-left:20px; background:#ef4444; color:#fff; padding:8px 16px; border-radius:8px; text-decoration:none; font-weight:500; transition:background 0.2s;" onmouseover="this.style.background='#b91c1c'" onmouseout="this.style.background='#ef4444'">
                    <i class="fas fa-sign-out-alt"></i> Cerrar sesión
                </a>
                <input id="toggle-button" type="checkbox" style="margin-left:24px;">
                <label for="toggle-button">
                  <div class="sun-moon"></div>
                </label>
            </div>
        </div>

        <!-- Estadísticas Principales -->
        <div class="stats-grid">
            <div class="stat-card stat-pending">
                <div class="stat-number"><?= $stats['pending_tasks'] ?></div>
                <div>Tareas Pendientes</div>
            </div>
            <div class="stat-card stat-progress">
                <div class="stat-number"><?= $stats['in_progress_tasks'] ?></div>
                <div>En Progreso</div>
            </div>
            <div class="stat-card stat-completed">
                <div class="stat-number"><?= $stats['completed_tasks'] ?></div>
                <div>Completadas</div>
            </div>
            <div class="stat-card stat-points">
                <div class="stat-number"><?= $stats['total_points'] ?></div>
                <div>Puntos Totales</div>
            </div>
        </div>

        <div class="content-grid">
            <!-- Columna Principal -->
            <div>
                <!-- Espacios de Trabajo -->
                <div class="section">
                    <div class="section-header">
                        <h2>Espacios de Trabajo</h2>
                        <a href="projects.php" class="view-all">Ver Todos</a>
                    </div>
                    <div class="workspaces">
                        <div class="workspace-card" onclick="location.href='projects.php?filter=development'">
                            <div class="workspace-icon">
                                <i class="fas fa-code"></i>
                            </div>
                            <div class="workspace-name">Desarrollo Web</div>
                        </div>
                        <div class="workspace-card" onclick="location.href='projects.php?filter=marketing'">
                            <div class="workspace-icon">
                                <i class="fas fa-bullhorn"></i>
                            </div>
                            <div class="workspace-name">Marketing</div>
                        </div>
                        <div class="workspace-card" onclick="location.href='projects.php'">
                            <div class="workspace-icon">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div class="workspace-name">Dashboard</div>
                        </div>
                        <div class="workspace-card" onclick="location.href='tasks.php?view=kanban'">
                            <div class="workspace-icon">
                                <i class="fas fa-columns"></i>
                            </div>
                            <div class="workspace-name">Vista Kanban</div>
                        </div>
                        <div class="workspace-card" onclick="location.href='calendar.php'">
                            <div class="workspace-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div class="workspace-name">Calendario</div>
                        </div>
                    </div>
                </div>

                <!-- Tareas Pendientes -->
                <div class="section">
                    <div class="section-header">
                        <h2>Tareas Pendientes</h2>
                        <a href="tasks.php" class="view-all">Ver Todas</a>
                    </div>
                    <?php foreach($pending_tasks as $task): ?>
                        <?php
                        $priority_class = 'priority-' . strtolower($task['priority']);
                        $days_class = 'normal';
                        if ($task['days_remaining'] < 0) {
                            $days_class = 'urgent';
                        } elseif ($task['days_remaining'] <= 2) {
                            $days_class = 'warning';
                        }
                        ?>
                        <div class="task-item <?= $priority_class ?>">
                            <div class="task-header">
                                <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                                <div class="days-remaining <?= $days_class ?>">
                                    <?= $task['days_remaining'] < 0 ? 'Vencida' : $task['days_remaining'] . ' días' ?>
                                </div>
                            </div>
                            <div class="task-meta">
                                <span class="task-project"><?= htmlspecialchars($task['project_name']) ?></span>
                                <span>Prioridad: <?= ucfirst($task['priority']) ?></span>
                                <span><?= $task['points_reward'] ?> puntos</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($pending_tasks)): ?>
                        <p style="text-align: center; color: #6b7280; padding: 20px;">
                            ¡No tienes tareas pendientes! Buen trabajo.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Proyectos Recientes -->
                <div class="section">
                    <div class="section-header">
                        <h2>Mis Proyectos</h2>
                        <a href="projects.php" class="view-all">Ver Todos</a>
                    </div>
                    <?php foreach($recent_projects as $project): ?>
                        <div class="project-card">
                            <div class="project-header">
                                <div class="project-title"><?= htmlspecialchars($project['name']) ?></div>
                                <?php if($project['team_name']): ?>
                                    <div class="project-team"><?= $project['team_name'] ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="project-description" style="color: #6b7280; margin-bottom: 15px;">
                                <?= htmlspecialchars($project['description']) ?>
                            </div>
                            <div class="project-progress">
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?= $project['total_tasks'] > 0 ? ($project['completed_tasks'] / $project['total_tasks']) * 100 : 0 ?>%"></div>
                                </div>
                                <div class="progress-text">
                                    <?= $project['completed_tasks'] ?>/<?= $project['total_tasks'] ?> tareas completadas
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($recent_projects)): ?>
                        <p style="text-align: center; color: #6b7280; padding: 20px;">
                            <a href="projects.php" style="color: #4f46e5; text-decoration: none;">
                                Crear mi primer proyecto
                            </a>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sidebar -->
            <div>
                <!-- Insignias -->
                <div class="section">
                    <div class="section-header">
                        <h2>Mis Insignias</h2>
                        <a href="badges.php" class="view-all">Ver Todas</a>
                    </div>
                    <div class="badges-grid">
                        <?php foreach($user_badges as $badge): ?>
                            <div class="badge-item">
                                <div class="badge-icon">
                                    <i class="fas fa-trophy"></i>
                                </div>
                                <div class="badge-name"><?= htmlspecialchars($badge['name']) ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if(empty($user_badges)): ?>
                            <p style="text-align: center; color: #6b7280; grid-column: 1 / -1;">
                                Completa tareas para ganar insignias
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Ranking -->
                <div class="section">
                    <div class="section-header">
                        <h2>Top Colaboradores</h2>
                        <a href="ranking.php" class="view-all">Ver Rankings</a>
                    </div>
                    <ul class="ranking-list">
                        <?php foreach($user_ranking as $index => $rank): ?>
                            <li class="ranking-item">
                                <div class="rank-position top-<?= $index + 1 ?>">
                                    <?= $index + 1 ?>
                                </div>
                                <div class="rank-avatar">
                                    <?= strtoupper(substr($rank['username'], 0, 2)) ?>
                                </div>
                                <div class="rank-info">
                                    <div class="rank-name"><?= htmlspecialchars($rank['username']) ?></div>
                                    <div class="rank-points"><?= $rank['total_points'] ?> puntos</div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Navegación Rápida -->
                <div class="section">
                    <div class="section-header">
                        <h2>Acciones Rápidas</h2>
                    </div>
                    <div class="nav-grid">
                        <a href="create_task.php" class="nav-card">
                            <div class="nav-icon">
                                <i class="fas fa-plus"></i>
                            </div>
                            <div class="nav-text">Nueva Tarea</div>
                        </a>
                        <a href="projects.php?action=create" class="nav-card">
                            <div class="nav-icon">
                                <i class="fas fa-folder-plus"></i>
                            </div>
                            <div class="nav-text">Nuevo Proyecto</div>
                        </a>
                        <a href="calendar.php" class="nav-card">
                            <div class="nav-icon">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div class="nav-text">Calendario</div>
                        </a>
                        <a href="teams.php" class="nav-card">
                            <div class="nav-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="nav-text">Equipos</div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Animaciones simples para los elementos
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.stat-card, .task-item, .project-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });

            // Modo claro/oscuro
            const toggleButton = document.getElementById('toggle-button');
            // Mantener preferencia en localStorage
            if (localStorage.getItem('theme') === 'dark') {
                document.body.classList.add('dark');
                toggleButton.checked = true;
            }
            // Evento toggle para el botón de modo claro/oscuro
            toggleButton.addEventListener('change', () => {
                document.body.classList.toggle('dark');
                // Aquí puedes agregar más código si lo necesitas :)
                if(document.body.classList.contains('dark')) {
                    localStorage.setItem('theme', 'dark');
                } else {
                    localStorage.setItem('theme', 'light');
                }
            });
        });
    </script>
</body>
</html>