<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Obtener parámetros
$project_id = $_GET['project_id'] ?? null;
$view = $_GET['view'] ?? 'list';
$status_filter = $_GET['status'] ?? 'all';

// Manejar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_task'])) {
        $title = sanitizeInput($_POST['title']);
        $description = sanitizeInput($_POST['description']);
        $project_id_post = $_POST['project_id'];
        $priority = $_POST['priority'];
        $due_date = $_POST['due_date'];
        $points_reward = $_POST['points_reward'] ?? 10;
        $assigned_to = $_POST['assigned_to'] ?? [];
        
        if (!empty($title) && !empty($project_id_post)) {
            try {
                $pdo->beginTransaction();
                
                // Crear tarea
                $stmt = $pdo->prepare("
                    INSERT INTO tasks (title, description, project_id, priority, due_date, points_reward, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$title, $description, $project_id_post, $priority, $due_date, $points_reward, $user_id]);
                $task_id = $pdo->lastInsertId();
                
                // Asignar usuarios
                foreach ($assigned_to as $assigned_user_id) {
                    $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)");
                    $stmt->execute([$task_id, $assigned_user_id]);
                }
                
                $pdo->commit();
                handleSuccess('Tarea creada exitosamente', "tasks.php?project_id=$project_id_post");
            } catch (PDOException $e) {
                $pdo->rollBack();
                handleError('Error al crear la tarea: ' . $e->getMessage());
            }
        } else {
            handleError('El título y proyecto son requeridos');
        }
    }
    
    if (isset($_POST['update_status'])) {
        $task_id = $_POST['task_id'];
        $new_status = $_POST['status'];
        
        if (canUserAccessTask($user_id, $task_id)) {
            try {
                $stmt = $pdo->prepare("UPDATE tasks SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $task_id]);
                
                // Si se completa la tarea, agregar puntos
                if ($new_status === 'completada') {
                    completeTask($task_id, $user_id);
                }
                
                handleSuccess('Estado actualizado exitosamente');
            } catch (PDOException $e) {
                handleError('Error al actualizar el estado: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para esta tarea');
        }
    }
    
    if (isset($_POST['delete_task'])) {
        $task_id = $_POST['task_id'];
        
        // Verificar permisos
        $stmt = $pdo->prepare("SELECT created_by FROM tasks WHERE id = ?");
        $stmt->execute([$task_id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($task && ($task['created_by'] == $user_id || $user['role'] == 'administrador')) {
            try {
                $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ?");
                $stmt->execute([$task_id]);
                handleSuccess('Tarea eliminada exitosamente');
            } catch (PDOException $e) {
                handleError('Error al eliminar la tarea: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para eliminar esta tarea');
        }
    }
}

// Obtener proyectos accesibles para el usuario
$projects_stmt = $pdo->prepare("
    SELECT p.* FROM projects p
    WHERE p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?) OR p.is_public = 1
    ORDER BY p.name
");
$projects_stmt->execute([$user_id, $user_id]);
$accessible_projects = $projects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener tareas según filtros
$sql = "
    SELECT t.*, p.name as project_name, p.id as project_id,
           GROUP_CONCAT(DISTINCT u.username) as assigned_users,
           TIMESTAMPDIFF(DAY, CURDATE(), t.due_date) as days_remaining
    FROM tasks t
    JOIN projects p ON t.project_id = p.id
    LEFT JOIN task_assignments ta ON t.id = ta.task_id
    LEFT JOIN users u ON ta.user_id = u.id
    WHERE (ta.user_id = ? OR t.created_by = ? OR p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?) OR p.is_public = 1)
";

$params = [$user_id, $user_id, $user_id, $user_id];

if ($project_id) {
    $sql .= " AND t.project_id = ?";
    $params[] = $project_id;
}

if ($status_filter !== 'all') {
    $sql .= " AND t.status = ?";
    $params[] = $status_filter;
}

$sql .= " GROUP BY t.id ORDER BY t.priority DESC, t.due_date ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener usuarios para asignación
$users_stmt = $pdo->prepare("SELECT id, username FROM users ORDER BY username");
$users_stmt->execute();
$all_users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Preparar datos para vista Kanban
$kanban_columns = [
    'pendiente' => ['title' => 'Pendiente', 'tasks' => []],
    'en_progreso' => ['title' => 'En Progreso', 'tasks' => []],
    'completada' => ['title' => 'Completada', 'tasks' => []],
    'bloqueada' => ['title' => 'Bloqueada', 'tasks' => []]
];

foreach ($tasks as $task) {
    $kanban_columns[$task['status']]['tasks'][] = $task;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tareas - TaskFlow</title>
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

        .btn-success {
            background: #10b981;
        }

        .btn-success:hover {
            background: #059669;
        }

        /* Filtros y Vistas */
        .view-controls {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .view-tabs {
            display: flex;
            gap: 10px;
            background: rgba(255, 255, 255, 0.95);
            padding: 10px;
            border-radius: 10px;
            backdrop-filter: blur(10px);
        }

        .view-tab {
            padding: 10px 20px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #6b7280;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .view-tab:hover, .view-tab.active {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }

        .filter-controls {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 10px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            background: white;
            font-size: 14px;
        }

        /* Vista Lista */
        .tasks-list {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .task-item {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 15px;
            border-left: 5px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .task-item:hover {
            background: #f1f5f9;
            transform: translateX(5px);
        }

        .task-item.priority-alta { border-left-color: #ef4444; }
        .task-item.priority-media { border-left-color: #f59e0b; }
        .task-item.priority-baja { border-left-color: #10b981; }

        .task-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .task-title {
            font-size: 1.2em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .task-meta {
            display: flex;
            gap: 15px;
            font-size: 0.875em;
            color: #6b7280;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }

        .task-project {
            color: #4f46e5;
            font-weight: 500;
        }

        .task-assigned {
            background: #4f46e5;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
        }

        .task-description {
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 15px;
        }

        .task-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .task-actions {
            display: flex;
            gap: 10px;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.875em;
            font-weight: 500;
        }

        .status-pendiente { background: #fef3c7; color: #92400e; }
        .status-en_progreso { background: #dbeafe; color: #1e40af; }
        .status-completada { background: #d1fae5; color: #065f46; }
        .status-bloqueada { background: #f3f4f6; color: #374151; }

        .days-remaining {
            font-weight: 600;
        }

        .days-remaining.urgent { color: #ef4444; }
        .days-remaining.warning { color: #f59e0b; }
        .days-remaining.normal { color: #10b981; }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 0.875em;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .action-btn.primary {
            background: #4f46e5;
            color: white;
        }

        .action-btn.success {
            background: #10b981;
            color: white;
        }

        .action-btn.danger {
            background: #ef4444;
            color: white;
        }

        /* Vista Kanban */
        .kanban-board {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .kanban-column {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .column-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e5e7eb;
        }

        .column-title {
            font-size: 1.1em;
            font-weight: 600;
            color: #1f2937;
        }

        .column-count {
            background: #4f46e5;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.875em;
        }

        .kanban-tasks {
            min-height: 200px;
        }

        .kanban-task {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 10px;
            border-left: 4px solid #e5e7eb;
            cursor: move;
            transition: all 0.3s ease;
        }

        .kanban-task:hover {
            background: #f1f5f9;
        }

        .kanban-task.priority-alta { border-left-color: #ef4444; }
        .kanban-task.priority-media { border-left-color: #f59e0b; }
        .kanban-task.priority-baja { border-left-color: #10b981; }

        .kanban-task-title {
            font-weight: 600;
            margin-bottom: 5px;
            color: #1f2937;
        }

        .kanban-task-meta {
            font-size: 0.75em;
            color: #6b7280;
            margin-bottom: 8px;
        }

        .kanban-task-actions {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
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
            max-width: 600px;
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
            max-height: 70vh;
            overflow-y: auto;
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

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: #4f46e5;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }

        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }

        .empty-state i {
            font-size: 3em;
            margin-bottom: 15px;
            color: #d1d5db;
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

        @media (max-width: 768px) {
            .header-top {
                flex-direction: column;
                gap: 15px;
            }
            
            .controls {
                justify-content: center;
            }
            
            .kanban-board {
                grid-template-columns: 1fr;
            }
            
            .task-footer {
                flex-direction: column;
                align-items: flex-start;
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
                        <h1><i class="fas fa-tasks"></i> TaskFlow - Tareas</h1>
                    </a>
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
                <button class="btn" onclick="openModal('createTaskModal')">
                    <i class="fas fa-plus"></i> Nueva Tarea
                </button>
                
                <a href="projects.php" class="btn btn-secondary">
                    <i class="fas fa-folder"></i> Proyectos
                </a>
                
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Controles de Vista y Filtros -->
        <div class="view-controls">
            <div class="view-tabs">
                <a href="tasks.php?view=list<?= $project_id ? "&project_id=$project_id" : '' ?>" 
                   class="view-tab <?= $view === 'list' ? 'active' : '' ?>">
                    <i class="fas fa-list"></i> Vista Lista
                </a>
                <a href="tasks.php?view=kanban<?= $project_id ? "&project_id=$project_id" : '' ?>" 
                   class="view-tab <?= $view === 'kanban' ? 'active' : '' ?>">
                    <i class="fas fa-columns"></i> Vista Kanban
                </a>
            </div>
            
            <div class="filter-controls">
                <select class="filter-select" onchange="window.location.href=this.value">
                    <option value="tasks.php?status=all<?= $project_id ? "&project_id=$project_id" : '' ?>">
                        Todos los estados
                    </option>
                    <option value="tasks.php?status=pendiente<?= $project_id ? "&project_id=$project_id" : '' ?>" 
                            <?= $status_filter === 'pendiente' ? 'selected' : '' ?>>
                        Pendiente
                    </option>
                    <option value="tasks.php?status=en_progreso<?= $project_id ? "&project_id=$project_id" : '' ?>" 
                            <?= $status_filter === 'en_progreso' ? 'selected' : '' ?>>
                        En Progreso
                    </option>
                    <option value="tasks.php?status=completada<?= $project_id ? "&project_id=$project_id" : '' ?>" 
                            <?= $status_filter === 'completada' ? 'selected' : '' ?>>
                        Completada
                    </option>
                </select>
                
                <select class="filter-select" onchange="window.location.href=this.value">
                    <option value="tasks.php">Todos los proyectos</option>
                    <?php foreach($accessible_projects as $proj): ?>
                        <option value="tasks.php?project_id=<?= $proj['id'] ?>" 
                                <?= $project_id == $proj['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($proj['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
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

        <!-- Contenido según vista -->
        <?php if ($view === 'list'): ?>
            <!-- Vista Lista -->
            <div class="tasks-list">
                <?php if (empty($tasks)): ?>
                    <div class="empty-state">
                        <i class="fas fa-tasks"></i>
                        <h3>No hay tareas</h3>
                        <p><?= $project_id ? 'No hay tareas en este proyecto' : 'No tienes tareas asignadas' ?></p>
                        <button class="btn" onclick="openModal('createTaskModal')" style="margin-top: 15px;">
                            <i class="fas fa-plus"></i> Crear Tarea
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach($tasks as $task): ?>
                        <div class="task-item priority-<?= strtolower($task['priority']) ?>">
                            <div class="task-header">
                                <div>
                                    <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                                    <div class="task-meta">
                                        <span class="task-project"><?= htmlspecialchars($task['project_name']) ?></span>
                                        <span>Prioridad: <?= ucfirst($task['priority']) ?></span>
                                        <span><?= $task['points_reward'] ?> puntos</span>
                                        <?php if($task['assigned_users']): ?>
                                            <span class="task-assigned">
                                                <i class="fas fa-user"></i> <?= $task['assigned_users'] ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="status-badge status-<?= $task['status'] ?>">
                                    <?= ucfirst(str_replace('_', ' ', $task['status'])) ?>
                                </div>
                            </div>
                            
                            <?php if($task['description']): ?>
                                <div class="task-description">
                                    <?= htmlspecialchars($task['description']) ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="task-footer">
                                <div>
                                    <?php if($task['due_date']): ?>
                                        <?php
                                        $days_class = 'normal';
                                        if ($task['days_remaining'] < 0) {
                                            $days_class = 'urgent';
                                        } elseif ($task['days_remaining'] <= 2) {
                                            $days_class = 'warning';
                                        }
                                        ?>
                                        <span class="days-remaining <?= $days_class ?>">
                                            <i class="fas fa-calendar"></i>
                                            <?= $task['days_remaining'] < 0 ? 'Vencida' : $task['days_remaining'] . ' días restantes' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="task-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                                        <select name="status" onchange="this.form.submit()" class="form-select" style="width: auto; padding: 6px;">
                                            <option value="pendiente" <?= $task['status'] === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                                            <option value="en_progreso" <?= $task['status'] === 'en_progreso' ? 'selected' : '' ?>>En Progreso</option>
                                            <option value="completada" <?= $task['status'] === 'completada' ? 'selected' : '' ?>>Completada</option>
                                            <option value="bloqueada" <?= $task['status'] === 'bloqueada' ? 'selected' : '' ?>>Bloqueada</option>
                                        </select>
                                        <input type="hidden" name="update_status" value="1">
                                    </form>
                                    
                                    <?php if($task['created_by'] == $user_id || $user['role'] == 'administrador'): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                                            <button type="submit" name="delete_task" class="action-btn danger" 
                                                    onclick="return confirm('¿Estás seguro de eliminar esta tarea?')">
                                                <i class="fas fa-trash"></i>
                                            </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
        <?php else: ?>
            <!-- Vista Kanban -->
            <div class="kanban-board">
                <?php foreach($kanban_columns as $status => $column): ?>
                    <div class="kanban-column">
                        <div class="column-header">
                            <div class="column-title"><?= $column['title'] ?></div>
                            <div class="column-count"><?= count($column['tasks']) ?></div>
                        </div>
                        <div class="kanban-tasks" id="kanban-<?= $status ?>">
                            <?php if (empty($column['tasks'])): ?>
                                <div class="empty-state" style="padding: 20px;">
                                    <i class="fas fa-inbox"></i>
                                    <p>No hay tareas</p>
                                </div>
                            <?php else: ?>
                                <?php foreach($column['tasks'] as $task): ?>
                                    <div class="kanban-task priority-<?= strtolower($task['priority']) ?>" 
                                         draggable="true" data-task-id="<?= $task['id'] ?>">
                                        <div class="kanban-task-title"><?= htmlspecialchars($task['title']) ?></div>
                                        <div class="kanban-task-meta">
                                            <?= htmlspecialchars($task['project_name']) ?> • 
                                            <?= $task['points_reward'] ?> puntos
                                        </div>
                                        <div class="kanban-task-actions">
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                                                <input type="hidden" name="status" value="<?= $status ?>">
                                                <button type="submit" name="update_status" class="action-btn primary" style="font-size: 0.7em;">
                                                    Mover
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal Crear Tarea -->
    <div id="createTaskModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Crear Nueva Tarea</h2>
                <span class="close" onclick="closeModal('createTaskModal')">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <div class="form-group">
                        <label for="title">Título de la Tarea *</label>
                        <input type="text" id="title" name="title" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Descripción</label>
                        <textarea id="description" name="description" class="form-control" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="project_id">Proyecto *</label>
                        <select id="project_id" name="project_id" class="form-select" required>
                            <option value="">Seleccionar proyecto...</option>
                            <?php foreach($accessible_projects as $project): ?>
                                <option value="<?= $project['id'] ?>" <?= $project_id == $project['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($project['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="priority">Prioridad</label>
                        <select id="priority" name="priority" class="form-select">
                            <option value="baja">Baja</option>
                            <option value="media" selected>Media</option>
                            <option value="alta">Alta</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="due_date">Fecha Límite</label>
                        <input type="date" id="due_date" name="due_date" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label for="points_reward">Puntos de Recompensa</label>
                        <input type="number" id="points_reward" name="points_reward" class="form-control" value="10" min="1" max="100">
                    </div>
                    
                    <div class="form-group">
                        <label>Asignar a:</label>
                        <div class="checkbox-group">
                            <?php foreach($all_users as $usr): ?>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="user_<?= $usr['id'] ?>" name="assigned_to[]" value="<?= $usr['id'] ?>">
                                    <label for="user_<?= $usr['id'] ?>"><?= htmlspecialchars($usr['username']) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('createTaskModal')">
                            Cancelar
                        </button>
                        <button type="submit" name="create_task" class="btn btn-success">
                            <i class="fas fa-plus"></i> Crear Tarea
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

        // Cerrar modal al hacer click fuera
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            }
        }

        // Drag and Drop para Kanban
        document.addEventListener('DOMContentLoaded', function() {
            const tasks = document.querySelectorAll('.kanban-task');
            const columns = document.querySelectorAll('.kanban-tasks');
            
            tasks.forEach(task => {
                task.addEventListener('dragstart', handleDragStart);
                task.addEventListener('dragend', handleDragEnd);
            });
            
            columns.forEach(column => {
                column.addEventListener('dragover', handleDragOver);
                column.addEventListener('drop', handleDrop);
            });
        });

        function handleDragStart(e) {
            e.dataTransfer.setData('text/plain', e.target.dataset.taskId);
            e.target.classList.add('dragging');
        }

        function handleDragEnd(e) {
            e.target.classList.remove('dragging');
        }

        function handleDragOver(e) {
            e.preventDefault();
        }

        function handleDrop(e) {
            e.preventDefault();
            const taskId = e.dataTransfer.getData('text/plain');
            const taskElement = document.querySelector(`[data-task-id="${taskId}"]`);
            const newStatus = e.target.closest('.kanban-tasks').id.replace('kanban-', '');
            
            // Actualizar estado via formulario
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            const taskIdInput = document.createElement('input');
            taskIdInput.name = 'task_id';
            taskIdInput.value = taskId;
            
            const statusInput = document.createElement('input');
            statusInput.name = 'status';
            statusInput.value = newStatus;
            
            const updateInput = document.createElement('input');
            updateInput.name = 'update_status';
            updateInput.value = '1';
            
            form.appendChild(taskIdInput);
            form.appendChild(statusInput);
            form.appendChild(updateInput);
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>
</html>