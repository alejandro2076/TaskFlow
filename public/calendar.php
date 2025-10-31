<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Obtener mes y año actual
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

// Ajustar navegación de meses
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'prev') {
        $month--;
        if ($month < 1) {
            $month = 12;
            $year--;
        }
    } elseif ($_GET['action'] === 'next') {
        $month++;
        if ($month > 12) {
            $month = 1;
            $year++;
        }
    } elseif ($_GET['action'] === 'today') {
        $month = date('n');
        $year = date('Y');
    }
}

// Obtener tareas del usuario para el mes
$start_date = "$year-$month-01";
$end_date = date('Y-m-t', strtotime($start_date));

$tasks_stmt = $pdo->prepare("
    SELECT t.*, p.name as project_name, 
           p.id as project_id,
           GROUP_CONCAT(DISTINCT u.username) as assigned_users
    FROM tasks t
    JOIN projects p ON t.project_id = p.id
    LEFT JOIN task_assignments ta ON t.id = ta.task_id
    LEFT JOIN users u ON ta.user_id = u.id
    WHERE (ta.user_id = ? OR t.created_by = ? OR p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?) OR p.is_public = 1)
    AND t.due_date BETWEEN ? AND ?
    GROUP BY t.id
    ORDER BY t.due_date, t.priority DESC
");

$tasks_stmt->execute([$user_id, $user_id, $user_id, $user_id, $start_date, $end_date]);
$month_tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

// Organizar tareas por día
$tasks_by_day = [];
foreach ($month_tasks as $task) {
    $day = date('j', strtotime($task['due_date']));
    if (!isset($tasks_by_day[$day])) {
        $tasks_by_day[$day] = [];
    }
    $tasks_by_day[$day][] = $task;
}

// Información del calendario
$first_day = date('N', strtotime($start_date)); // Día de la semana (1=lunes, 7=domingo)
$days_in_month = date('t', strtotime($start_date));
$month_name = date('F', strtotime($start_date));
$today = date('j');

// Obtener eventos próximos (próximos 7 días)
$upcoming_start = date('Y-m-d');
$upcoming_end = date('Y-m-d', strtotime('+7 days'));

$upcoming_stmt = $pdo->prepare("
    SELECT t.*, p.name as project_name,
           TIMESTAMPDIFF(DAY, CURDATE(), t.due_date) as days_remaining
    FROM tasks t
    JOIN projects p ON t.project_id = p.id
    JOIN task_assignments ta ON t.id = ta.task_id
    WHERE ta.user_id = ? 
    AND t.due_date BETWEEN ? AND ?
    AND t.status != 'completada'
    ORDER BY t.due_date ASC, t.priority DESC
    LIMIT 10
");

$upcoming_stmt->execute([$user_id, $upcoming_start, $upcoming_end]);
$upcoming_tasks = $upcoming_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendario - TaskFlow</title>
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

        .calendar-container {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 30px;
        }

        /* Calendario Principal */
        .calendar-main {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .calendar-title {
            font-size: 1.5em;
            font-weight: 600;
            color: #1f2937;
        }

        .calendar-nav {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .nav-btn {
            padding: 8px 16px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .nav-btn:hover {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }

        /* Grid del Calendario */
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background: #e5e7eb;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
        }

        .calendar-day-header {
            background: #4f46e5;
            color: white;
            padding: 15px 10px;
            text-align: center;
            font-weight: 600;
            font-size: 0.9em;
        }

        .calendar-day {
            background: white;
            min-height: 120px;
            padding: 10px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .calendar-day:hover {
            background: #f8fafc;
        }

        .calendar-day.other-month {
            background: #f9fafb;
            color: #9ca3af;
        }

        .calendar-day.today {
            background: #f0f9ff;
            border: 2px solid #0ea5e9;
        }

        .day-number {
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 0.9em;
        }

        .day-tasks {
            max-height: 80px;
            overflow-y: auto;
        }

        .day-task {
            font-size: 0.75em;
            padding: 4px 6px;
            margin-bottom: 4px;
            border-radius: 4px;
            background: #f8fafc;
            border-left: 3px solid #e5e7eb;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .day-task:hover {
            background: #f1f5f9;
            transform: translateX(2px);
        }

        .day-task.priority-alta { border-left-color: #ef4444; }
        .day-task.priority-media { border-left-color: #f59e0b; }
        .day-task.priority-baja { border-left-color: #10b981; }

        .task-title {
            font-weight: 500;
            margin-bottom: 2px;
        }

        .task-project {
            font-size: 0.7em;
            color: #6b7280;
        }

        /* Sidebar */
        .calendar-sidebar {
            display: flex;
            flex-direction: column;
            gap: 25px;
        }

        .sidebar-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e5e7eb;
        }

        .section-title {
            font-size: 1.2em;
            font-weight: 600;
            color: #1f2937;
        }

        /* Tareas Próximas */
        .upcoming-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .upcoming-item {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .upcoming-item:hover {
            background: #f1f5f9;
            transform: translateX(5px);
        }

        .upcoming-item.priority-alta { border-left-color: #ef4444; }
        .upcoming-item.priority-media { border-left-color: #f59e0b; }
        .upcoming-item.priority-baja { border-left-color: #10b981; }

        .upcoming-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 8px;
        }

        .upcoming-title {
            font-weight: 600;
            color: #1f2937;
            font-size: 0.9em;
        }

        .upcoming-date {
            font-size: 0.8em;
            color: #6b7280;
            white-space: nowrap;
            margin-left: 10px;
        }

        .upcoming-project {
            font-size: 0.8em;
            color: #4f46e5;
            font-weight: 500;
        }

        .days-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 0.7em;
            font-weight: 600;
        }

        .days-badge.urgent { background: #fef2f2; color: #dc2626; }
        .days-badge.warning { background: #fffbeb; color: #d97706; }
        .days-badge.normal { background: #f0fdf4; color: #059669; }

        /* Estadísticas Rápidas */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        .stat-card {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }

        .stat-number {
            font-size: 1.5em;
            font-weight: bold;
            color: #4f46e5;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 0.8em;
            color: #6b7280;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .action-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #374151;
            transition: all 0.3s ease;
        }

        .action-btn:hover {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
            transform: translateY(-2px);
        }

        .action-icon {
            width: 30px;
            height: 30px;
            background: #4f46e5;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.9em;
        }

        .action-btn:hover .action-icon {
            background: white;
            color: #4f46e5;
        }

        /* Modal para detalles de tarea */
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

        .task-detail {
            margin-bottom: 15px;
        }

        .task-detail label {
            font-weight: 600;
            color: #374151;
            display: block;
            margin-bottom: 5px;
        }

        .task-detail .value {
            color: #6b7280;
        }

        .empty-state {
            text-align: center;
            padding: 30px 20px;
            color: #6b7280;
        }

        .empty-state i {
            font-size: 3em;
            margin-bottom: 15px;
            color: #d1d5db;
        }

        @media (max-width: 1024px) {
            .calendar-container {
                grid-template-columns: 1fr;
            }
            
            .calendar-sidebar {
                order: -1;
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
            
            .calendar-day {
                min-height: 80px;
                padding: 5px;
            }
            
            .day-tasks {
                max-height: 60px;
            }
            
            .day-task {
                font-size: 0.6em;
                padding: 2px 4px;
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
                        <h1><i class="fas fa-calendar-alt"></i> TaskFlow - Calendario</h1>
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
                <a href="tasks.php" class="btn">
                    <i class="fas fa-tasks"></i> Ver Tareas
                </a>
                <a href="projects.php" class="btn btn-secondary">
                    <i class="fas fa-folder"></i> Proyectos
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <div class="calendar-container">
            <!-- Calendario Principal -->
            <div class="calendar-main">
                <div class="calendar-header">
                    <div class="calendar-title">
                        <?= ucfirst(strftime('%B %Y', strtotime($start_date))) ?>
                    </div>
                    <div class="calendar-nav">
                        <a href="calendar.php?action=prev&month=<?= $month ?>&year=<?= $year ?>" class="nav-btn">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                        <a href="calendar.php?action=today" class="nav-btn">Hoy</a>
                        <a href="calendar.php?action=next&month=<?= $month ?>&year=<?= $year ?>" class="nav-btn">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </div>
                </div>

                <div class="calendar-grid">
                    <!-- Encabezados de días -->
                    <div class="calendar-day-header">Lun</div>
                    <div class="calendar-day-header">Mar</div>
                    <div class="calendar-day-header">Mié</div>
                    <div class="calendar-day-header">Jue</div>
                    <div class="calendar-day-header">Vie</div>
                    <div class="calendar-day-header">Sáb</div>
                    <div class="calendar-day-header">Dom</div>

                    <!-- Días del mes anterior -->
                    <?php
                    $prev_month_days = $first_day - 1;
                    $prev_month = $month - 1;
                    $prev_year = $year;
                    if ($prev_month < 1) {
                        $prev_month = 12;
                        $prev_year--;
                    }
                    $prev_month_days_count = date('t', strtotime("$prev_year-$prev_month-01"));
                    
                    for ($i = $prev_month_days_count - $prev_month_days + 1; $i <= $prev_month_days_count; $i++): ?>
                        <div class="calendar-day other-month">
                            <div class="day-number"><?= $i ?></div>
                        </div>
                    <?php endfor; ?>

                    <!-- Días del mes actual -->
                    <?php for ($day = 1; $day <= $days_in_month; $day++): ?>
                        <?php
                        $is_today = ($day == $today && $month == date('n') && $year == date('Y'));
                        $day_tasks = $tasks_by_day[$day] ?? [];
                        ?>
                        <div class="calendar-day <?= $is_today ? 'today' : '' ?>">
                            <div class="day-number"><?= $day ?></div>
                            <div class="day-tasks">
                                <?php foreach($day_tasks as $task): ?>
                                    <div class="day-task priority-<?= strtolower($task['priority']) ?>" 
                                         onclick="openTaskModal(<?= htmlspecialchars(json_encode($task)) ?>)">
                                        <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                                        <div class="task-project"><?= htmlspecialchars($task['project_name']) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endfor; ?>

                    <!-- Días del mes siguiente -->
                    <?php
                    $total_cells = 42; // 6 semanas * 7 días
                    $filled_cells = $prev_month_days + $days_in_month;
                    $next_month_days = $total_cells - $filled_cells;
                    
                    for ($day = 1; $day <= $next_month_days; $day++): ?>
                        <div class="calendar-day other-month">
                            <div class="day-number"><?= $day ?></div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="calendar-sidebar">
                <!-- Tareas Próximas -->
                <div class="sidebar-section">
                    <div class="section-header">
                        <div class="section-title">Próximas Tareas</div>
                    </div>
                    <div class="upcoming-list">
                        <?php if (empty($upcoming_tasks)): ?>
                            <div class="empty-state" style="padding: 20px;">
                                <i class="fas fa-check-circle"></i>
                                <p>No hay tareas próximas</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($upcoming_tasks as $task): ?>
                                <?php
                                $days_class = 'normal';
                                if ($task['days_remaining'] < 0) {
                                    $days_class = 'urgent';
                                } elseif ($task['days_remaining'] <= 2) {
                                    $days_class = 'warning';
                                }
                                ?>
                                <div class="upcoming-item priority-<?= strtolower($task['priority']) ?>" 
                                     onclick="openTaskModal(<?= htmlspecialchars(json_encode($task)) ?>)">
                                    <div class="upcoming-header">
                                        <div class="upcoming-title"><?= htmlspecialchars($task['title']) ?></div>
                                        <div class="days-badge <?= $days_class ?>">
                                            <?= $task['days_remaining'] < 0 ? 'Vencida' : $task['days_remaining'] . ' días' ?>
                                        </div>
                                    </div>
                                    <div class="upcoming-project"><?= htmlspecialchars($task['project_name']) ?></div>
                                    <div class="upcoming-date">
                                        <?= date('d/m/Y', strtotime($task['due_date'])) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Estadísticas Rápidas -->
                <div class="sidebar-section">
                    <div class="section-header">
                        <div class="section-title">Este Mes</div>
                    </div>
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?= count($month_tasks) ?></div>
                            <div class="stat-label">Total Tareas</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number">
                                <?= count(array_filter($month_tasks, function($task) { 
                                    return $task['status'] === 'completada'; 
                                })) ?>
                            </div>
                            <div class="stat-label">Completadas</div>
                        </div>
                    </div>
                </div>

                <!-- Acciones Rápidas -->
                <div class="sidebar-section">
                    <div class="section-header">
                        <div class="section-title">Acciones Rápidas</div>
                    </div>
                    <div class="quick-actions">
                        <a href="create_task.php" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-plus"></i>
                            </div>
                            <span>Nueva Tarea</span>
                        </a>
                        <a href="projects.php?action=create" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-folder-plus"></i>
                            </div>
                            <span>Nuevo Proyecto</span>
                        </a>
                        <a href="tasks.php?view=kanban" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-columns"></i>
                            </div>
                            <span>Vista Kanban</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para detalles de tarea -->
    <div id="taskModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTaskTitle">Detalles de Tarea</h2>
                <span class="close" onclick="closeModal('taskModal')">&times;</span>
            </div>
            <div class="modal-body">
                <div id="modalTaskContent">
                    <!-- Los detalles se cargan via JavaScript -->
                </div>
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

        // Mostrar detalles de tarea
        function openTaskModal(task) {
            const modalContent = document.getElementById('modalTaskContent');
            const modalTitle = document.getElementById('modalTaskTitle');
            
            modalTitle.textContent = task.title;
            
            const statusLabels = {
                'pendiente': 'Pendiente',
                'en_progreso': 'En Progreso', 
                'completada': 'Completada',
                'bloqueada': 'Bloqueada'
            };
            
            const priorityLabels = {
                'baja': 'Baja',
                'media': 'Media',
                'alta': 'Alta'
            };
            
            modalContent.innerHTML = `
                <div class="task-detail">
                    <label>Descripción:</label>
                    <div class="value">${task.description || 'Sin descripción'}</div>
                </div>
                <div class="task-detail">
                    <label>Proyecto:</label>
                    <div class="value">${task.project_name}</div>
                </div>
                <div class="task-detail">
                    <label>Estado:</label>
                    <div class="value">${statusLabels[task.status] || task.status}</div>
                </div>
                <div class="task-detail">
                    <label>Prioridad:</label>
                    <div class="value">${priorityLabels[task.priority] || task.priority}</div>
                </div>
                <div class="task-detail">
                    <label>Fecha Límite:</label>
                    <div class="value">${task.due_date ? new Date(task.due_date).toLocaleDateString('es-ES') : 'No especificada'}</div>
                </div>
                <div class="task-detail">
                    <label>Puntos:</label>
                    <div class="value">${task.points_reward || 0} puntos</div>
                </div>
                ${task.assigned_users ? `
                <div class="task-detail">
                    <label>Asignado a:</label>
                    <div class="value">${task.assigned_users}</div>
                </div>
                ` : ''}
                <div style="margin-top: 20px; display: flex; gap: 10px;">
                    <a href="tasks.php?project_id=${task.project_id}" class="btn" style="text-decoration: none;">
                        <i class="fas fa-tasks"></i> Ver Tareas
                    </a>
                    <button class="btn btn-secondary" onclick="closeModal('taskModal')">
                        Cerrar
                    </button>
                </div>
            `;
            
            openModal('taskModal');
        }

        // Navegación con teclado
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal('taskModal');
            }
        });
    </script>
</body>
</html>