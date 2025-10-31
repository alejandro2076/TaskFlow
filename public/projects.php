<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Manejar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_project'])) {
        $name = sanitizeInput($_POST['name']);
        $description = sanitizeInput($_POST['description']);
        $team_id = !empty($_POST['team_id']) ? $_POST['team_id'] : null;
        $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        $is_public = isset($_POST['is_public']) ? 1 : 0;
        
        if (!empty($name)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO projects (name, description, created_by, team_id, due_date, is_public) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$name, $description, $user_id, $team_id, $due_date, $is_public]);
                
                // Otorgar insignia de líder de equipo si es el primer proyecto con equipo
                if ($team_id) {
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) as team_projects 
                        FROM projects 
                        WHERE created_by = ? AND team_id IS NOT NULL
                    ");
                    $stmt->execute([$user_id]);
                    $team_projects = $stmt->fetch(PDO::FETCH_ASSOC)['team_projects'];
                    
                    if ($team_projects == 1) {
                        $stmt = $pdo->prepare("SELECT id FROM badges WHERE name = 'Líder de Equipo'");
                        $stmt->execute();
                        $badge = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($badge) {
                            grantBadge($user_id, $badge['id']);
                        }
                    }
                }
                
                handleSuccess('Proyecto creado exitosamente', 'projects.php');
            } catch (PDOException $e) {
                handleError('Error al crear el proyecto: ' . $e->getMessage());
            }
        } else {
            handleError('El nombre del proyecto es requerido');
        }
    }
    
    if (isset($_POST['delete_project'])) {
        $project_id = $_POST['project_id'];
        
        // Verificar permisos
        $stmt = $pdo->prepare("SELECT created_by FROM projects WHERE id = ?");
        $stmt->execute([$project_id]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($project && ($project['created_by'] == $user_id || $user['role'] == 'administrador')) {
            try {
                $stmt = $pdo->prepare("DELETE FROM projects WHERE id = ?");
                $stmt->execute([$project_id]);
                handleSuccess('Proyecto eliminado exitosamente', 'projects.php');
            } catch (PDOException $e) {
                handleError('Error al eliminar el proyecto: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para eliminar este proyecto');
        }
    }
}

// Obtener filtros
$filter = $_GET['filter'] ?? 'all';
$search = $_GET['search'] ?? '';

// Construir consulta base
$sql = "
    SELECT p.*, t.name as team_name, u.username as creator_name,
           COUNT(task.id) as total_tasks,
           COUNT(CASE WHEN task.status = 'completada' THEN 1 END) as completed_tasks,
           COUNT(CASE WHEN task.status != 'completada' AND task.due_date < CURDATE() THEN 1 END) as overdue_tasks
    FROM projects p
    LEFT JOIN teams t ON p.team_id = t.id
    LEFT JOIN users u ON p.created_by = u.id
    LEFT JOIN tasks task ON p.id = task.project_id
    WHERE (p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?) OR p.is_public = 1)
";

$params = [$user_id, $user_id];

// Aplicar filtros
if ($filter === 'my') {
    $sql .= " AND p.created_by = ?";
    $params[] = $user_id;
} elseif ($filter === 'team') {
    $sql .= " AND p.team_id IS NOT NULL";
} elseif ($filter === 'personal') {
    $sql .= " AND p.team_id IS NULL";
}

if (!empty($search)) {
    $sql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
}

$sql .= " GROUP BY p.id ORDER BY p.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener equipos del usuario para el formulario
$teams_stmt = $pdo->prepare("
    SELECT t.* FROM teams t
    JOIN user_teams ut ON t.id = ut.team_id
    WHERE ut.user_id = ? AND ut.role = 'leader'
    ORDER BY t.name
");
$teams_stmt->execute([$user_id]);
$user_teams = $teams_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proyectos - TaskFlow</title>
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
            max-width: 1200px;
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

        .btn-danger {
            background: #ef4444;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .search-box {
            flex: 1;
            max-width: 400px;
        }

        .search-box input {
            width: 100%;
            padding: 12px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s ease;
        }

        .search-box input:focus {
            outline: none;
            border-color: #4f46e5;
        }

        .filter-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filter-tab {
            padding: 10px 20px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #6b7280;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .filter-tab:hover, .filter-tab.active {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }

        .projects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }

        .project-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 5px solid #4f46e5;
        }

        .project-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .project-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .project-title {
            font-size: 1.3em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .project-meta {
            display: flex;
            gap: 10px;
            font-size: 0.875em;
            color: #6b7280;
            margin-bottom: 15px;
        }

        .project-team {
            background: #4f46e5;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
        }

        .project-personal {
            background: #10b981;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
        }

        .project-description {
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .project-progress {
            margin-bottom: 20px;
        }

        .progress-bar {
            background: #e5e7eb;
            border-radius: 10px;
            height: 8px;
            overflow: hidden;
            margin-bottom: 8px;
        }

        .progress-fill {
            background: #4f46e5;
            height: 100%;
            transition: width 0.3s ease;
        }

        .progress-text {
            display: flex;
            justify-content: space-between;
            font-size: 0.875em;
            color: #6b7280;
        }

        .project-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 20px;
            text-align: center;
        }

        .stat {
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
        }

        .stat-number {
            font-size: 1.2em;
            font-weight: bold;
            color: #4f46e5;
        }

        .stat-label {
            font-size: 0.75em;
            color: #6b7280;
        }

        .project-actions {
            display: flex;
            gap: 10px;
            justify-content: space-between;
        }

        .action-btn {
            flex: 1;
            padding: 8px 16px;
            text-align: center;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.875em;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .action-btn.primary {
            background: #4f46e5;
            color: white;
        }

        .action-btn.primary:hover {
            background: #4338ca;
        }

        .action-btn.secondary {
            background: #f8fafc;
            color: #374151;
            border: 1px solid #e5e7eb;
        }

        .action-btn.secondary:hover {
            background: #f1f5f9;
        }

        .action-btn.danger {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .action-btn.danger:hover {
            background: #fecaca;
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

        .form-check {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-check-input {
            width: 18px;
            height: 18px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }

        .empty-state i {
            font-size: 4em;
            margin-bottom: 20px;
            color: #d1d5db;
        }

        .empty-state h3 {
            font-size: 1.5em;
            margin-bottom: 10px;
            color: #374151;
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
                align-items: stretch;
            }
            
            .controls {
                justify-content: center;
            }
            
            .projects-grid {
                grid-template-columns: 1fr;
            }
            
            .project-actions {
                flex-direction: column;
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
                        <h1><i class="fas fa-tasks"></i> TaskFlow - Proyectos</h1>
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
                <button class="btn" onclick="openModal('createProjectModal')">
                    <i class="fas fa-plus"></i> Nuevo Proyecto
                </button>
                
                <div class="search-box">
                    <form method="GET" action="projects.php">
                        <input type="text" name="search" placeholder="Buscar proyectos..." value="<?= htmlspecialchars($search) ?>">
                    </form>
                </div>
                
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Filtros -->
        <div class="filter-tabs">
            <a href="projects.php" class="filter-tab <?= $filter === 'all' ? 'active' : '' ?>">
                Todos los Proyectos
            </a>
            <a href="projects.php?filter=my" class="filter-tab <?= $filter === 'my' ? 'active' : '' ?>">
                Mis Proyectos
            </a>
            <a href="projects.php?filter=team" class="filter-tab <?= $filter === 'team' ? 'active' : '' ?>">
                Proyectos de Equipo
            </a>
            <a href="projects.php?filter=personal" class="filter-tab <?= $filter === 'personal' ? 'active' : '' ?>">
                Proyectos Personales
            </a>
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

        <!-- Grid de Proyectos -->
        <div class="projects-grid">
            <?php if (empty($projects)): ?>
                <div class="empty-state" style="grid-column: 1 / -1;">
                    <i class="fas fa-folder-open"></i>
                    <h3>No hay proyectos</h3>
                    <p><?= empty($search) ? 'Crea tu primer proyecto para comenzar' : 'No se encontraron proyectos con tu búsqueda' ?></p>
                    <button class="btn" onclick="openModal('createProjectModal')" style="margin-top: 20px;">
                        <i class="fas fa-plus"></i> Crear Proyecto
                    </button>
                </div>
            <?php else: ?>
                <?php foreach($projects as $project): ?>
                    <div class="project-card">
                        <div class="project-header">
                            <div>
                                <div class="project-title"><?= htmlspecialchars($project['name']) ?></div>
                                <div class="project-meta">
                                    <span>Creado por: <?= htmlspecialchars($project['creator_name']) ?></span>
                                    <span><?= date('d/m/Y', strtotime($project['created_at'])) ?></span>
                                </div>
                            </div>
                            <?php if($project['team_name']): ?>
                                <div class="project-team"><?= $project['team_name'] ?></div>
                            <?php else: ?>
                                <div class="project-personal">Personal</div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="project-description">
                            <?= htmlspecialchars($project['description'] ?: 'Sin descripción') ?>
                        </div>
                        
                        <div class="project-progress">
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?= $project['total_tasks'] > 0 ? ($project['completed_tasks'] / $project['total_tasks']) * 100 : 0 ?>%"></div>
                            </div>
                            <div class="progress-text">
                                <span>Progreso</span>
                                <span><?= $project['completed_tasks'] ?>/<?= $project['total_tasks'] ?> tareas</span>
                            </div>
                        </div>
                        
                        <div class="project-stats">
                            <div class="stat">
                                <div class="stat-number"><?= $project['total_tasks'] ?></div>
                                <div class="stat-label">Total</div>
                            </div>
                            <div class="stat">
                                <div class="stat-number"><?= $project['completed_tasks'] ?></div>
                                <div class="stat-label">Completadas</div>
                            </div>
                            <div class="stat">
                                <div class="stat-number"><?= $project['overdue_tasks'] ?></div>
                                <div class="stat-label">Vencidas</div>
                            </div>
                        </div>
                        
                        <div class="project-actions">
                            <a href="tasks.php?project_id=<?= $project['id'] ?>" class="action-btn primary">
                                <i class="fas fa-tasks"></i> Tareas
                            </a>
                            <a href="projects.php?edit=<?= $project['id'] ?>" class="action-btn secondary">
                                <i class="fas fa-edit"></i> Editar
                            </a>
                            <?php if($project['created_by'] == $user_id || $user['role'] == 'administrador'): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="project_id" value="<?= $project['id'] ?>">
                                    <button type="submit" name="delete_project" class="action-btn danger" 
                                            onclick="return confirm('¿Estás seguro de eliminar este proyecto?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Crear Proyecto -->
    <div id="createProjectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Crear Nuevo Proyecto</h2>
                <span class="close" onclick="closeModal('createProjectModal')">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <div class="form-group">
                        <label for="name">Nombre del Proyecto *</label>
                        <input type="text" id="name" name="name" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Descripción</label>
                        <textarea id="description" name="description" class="form-control" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="team_id">Equipo (Opcional)</label>
                        <select id="team_id" name="team_id" class="form-control">
                            <option value="">Proyecto Personal</option>
                            <?php foreach($user_teams as $team): ?>
                                <option value="<?= $team['id'] ?>"><?= htmlspecialchars($team['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="due_date">Fecha Límite</label>
                        <input type="date" id="due_date" name="due_date" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="is_public" name="is_public" class="form-check-input">
                            <label for="is_public">Proyecto Público</label>
                        </div>
                        <small style="color: #6b7280;">Los proyectos públicos son visibles para todos los usuarios</small>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('createProjectModal')">
                            Cancelar
                        </button>
                        <button type="submit" name="create_project" class="btn btn-success">
                            <i class="fas fa-plus"></i> Crear Proyecto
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

        // Auto-focus en el campo de búsqueda
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                searchInput.focus();
            }
        });
    </script>
</body>
</html>