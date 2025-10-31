<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Obtener proyectos accesibles para el usuario
$projects_stmt = $pdo->prepare("
    SELECT p.*, t.name as team_name 
    FROM projects p
    LEFT JOIN teams t ON p.team_id = t.id
    WHERE p.created_by = ? OR p.team_id IN (SELECT team_id FROM user_teams WHERE user_id = ?) OR p.is_public = 1
    ORDER BY p.name
");
$projects_stmt->execute([$user_id, $user_id]);
$accessible_projects = $projects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener usuarios para asignación
$users_stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE id != ? ORDER BY username");
$users_stmt->execute([$user_id]);
$all_users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Manejar creación de tarea
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitizeInput($_POST['title']);
    $description = sanitizeInput($_POST['description']);
    $project_id = $_POST['project_id'];
    $priority = $_POST['priority'];
    $due_date = $_POST['due_date'];
    $points_reward = $_POST['points_reward'] ?? 10;
    $assigned_to = $_POST['assigned_to'] ?? [];
    
    $errors = [];
    
    // Validaciones
    if (empty($title)) {
        $errors[] = "El título de la tarea es requerido";
    }
    
    if (empty($project_id)) {
        $errors[] = "Debes seleccionar un proyecto";
    }
    
    if (!empty($due_date) && strtotime($due_date) < strtotime(date('Y-m-d'))) {
        $errors[] = "La fecha límite no puede ser en el pasado";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Crear tarea
            $stmt = $pdo->prepare("
                INSERT INTO tasks (title, description, project_id, priority, due_date, points_reward, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $description, $project_id, $priority, $due_date, $points_reward, $user_id]);
            $task_id = $pdo->lastInsertId();
            
            // Asignar usuarios si se seleccionaron
            foreach ($assigned_to as $assigned_user_id) {
                $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)");
                $stmt->execute([$task_id, $assigned_user_id]);
            }
            
            // Asignar automáticamente al creador si no se asignó a nadie
            if (empty($assigned_to)) {
                $stmt = $pdo->prepare("INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)");
                $stmt->execute([$task_id, $user_id]);
            }
            
            $pdo->commit();
            
            // Registrar actividad
            logActivity($user_id, 'task_create', "Tarea creada: $title");
            
            $_SESSION['success'] = 'Tarea creada exitosamente';
            header("Location: tasks.php?project_id=$project_id");
            exit;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Error al crear la tarea: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Tarea - TaskFlow</title>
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
            max-width: 800px;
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

        /* Form Card */
        .form-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .form-title {
            font-size: 1.8em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 10px;
        }

        .form-subtitle {
            color: #6b7280;
            font-size: 1.1em;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #374151;
        }

        .form-label .required {
            color: #ef4444;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8fafc;
        }

        .form-control:focus {
            outline: none;
            border-color: #4f46e5;
            background: white;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 100px;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            background: white;
            cursor: pointer;
        }

        .form-select:focus {
            outline: none;
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
            margin-top: 10px;
            max-height: 200px;
            overflow-y: auto;
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px;
            border-radius: 6px;
            transition: background 0.3s ease;
        }

        .checkbox-item:hover {
            background: #f1f5f9;
        }

        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .user-avatar-small {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #4f46e5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 0.8em;
        }

        .user-info-small {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .points-info {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 5px;
        }

        .points-badge {
            background: #f0f9ff;
            color: #0369a1;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.875em;
            font-weight: 500;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }

        .alert-error {
            background: #fef2f2;
            border-color: #ef4444;
            color: #991b1b;
        }

        .priority-indicator {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
        }

        .priority-baja { background: #10b981; }
        .priority-media { background: #f59e0b; }
        .priority-alta { background: #ef4444; }

        .project-info {
            font-size: 0.875em;
            color: #6b7280;
            margin-top: 5px;
        }

        .project-team {
            background: #4f46e5;
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.75em;
            margin-left: 8px;
        }

        @media (max-width: 768px) {
            .header-top {
                flex-direction: column;
                gap: 15px;
            }
            
            .controls {
                justify-content: center;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .checkbox-group {
                grid-template-columns: 1fr;
            }
        }

        /* Animaciones */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .form-card {
            animation: fadeIn 0.6s ease;
        }

        .form-group {
            animation: fadeIn 0.6s ease;
            animation-fill-mode: both;
        }

        .form-group:nth-child(1) { animation-delay: 0.1s; }
        .form-group:nth-child(2) { animation-delay: 0.2s; }
        .form-group:nth-child(3) { animation-delay: 0.3s; }
        .form-group:nth-child(4) { animation-delay: 0.4s; }
        .form-group:nth-child(5) { animation-delay: 0.5s; }
        .form-group:nth-child(6) { animation-delay: 0.6s; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="header-top">
                <div class="logo">
                    <a href="dashboard.php" style="text-decoration: none; color: inherit;">
                        <h1><i class="fas fa-tasks"></i> TaskFlow</h1>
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
                <a href="tasks.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Volver a Tareas
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-home"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Formulario -->
        <div class="form-card">
            <div class="form-header">
                <div class="form-title">Crear Nueva Tarea</div>
                <div class="form-subtitle">Organiza y asigna tareas para mejorar la productividad</div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php foreach($errors as $error): ?>
                        <div><?= $error ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="createTaskForm">
                <div class="form-grid">
                    <!-- Título y Proyecto -->
                    <div class="form-group full-width">
                        <label for="title" class="form-label">
                            Título de la Tarea <span class="required">*</span>
                        </label>
                        <input type="text" id="title" name="title" class="form-control" 
                               placeholder="Ej: Diseñar interfaz de usuario" required
                               value="<?= isset($_POST['title']) ? htmlspecialchars($_POST['title']) : '' ?>">
                    </div>

                    <div class="form-group">
                        <label for="project_id" class="form-label">
                            Proyecto <span class="required">*</span>
                        </label>
                        <select id="project_id" name="project_id" class="form-select" required>
                            <option value="">Seleccionar proyecto...</option>
                            <?php foreach($accessible_projects as $project): ?>
                                <option value="<?= $project['id'] ?>" 
                                        <?= (isset($_POST['project_id']) && $_POST['project_id'] == $project['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($project['name']) ?>
                                    <?php if($project['team_name']): ?>
                                        <span class="project-team"><?= $project['team_name'] ?></span>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="project-info">
                            Proyecto donde se creará la tarea
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="priority" class="form-label">Prioridad</label>
                        <select id="priority" name="priority" class="form-select">
                            <option value="baja" <?= (isset($_POST['priority']) && $_POST['priority'] == 'baja') ? 'selected' : '' ?>>
                                <span class="priority-indicator priority-baja"></span> Baja
                            </option>
                            <option value="media" <?= (isset($_POST['priority']) && $_POST['priority'] == 'media') ? 'selected' : '' ?>>
                                <span class="priority-indicator priority-media"></span> Media
                            </option>
                            <option value="alta" <?= (isset($_POST['priority']) && $_POST['priority'] == 'alta') ? 'selected' : '' ?>>
                                <span class="priority-indicator priority-alta"></span> Alta
                            </option>
                        </select>
                    </div>

                    <!-- Fecha y Puntos -->
                    <div class="form-group">
                        <label for="due_date" class="form-label">Fecha Límite</label>
                        <input type="date" id="due_date" name="due_date" class="form-control"
                               value="<?= isset($_POST['due_date']) ? htmlspecialchars($_POST['due_date']) : '' ?>"
                               min="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="form-group">
                        <label for="points_reward" class="form-label">Puntos de Recompensa</label>
                        <input type="number" id="points_reward" name="points_reward" class="form-control" 
                               value="<?= isset($_POST['points_reward']) ? htmlspecialchars($_POST['points_reward']) : '10' ?>"
                               min="1" max="100">
                        <div class="points-info">
                            <span class="points-badge">
                                <i class="fas fa-star"></i> Puntos por completar
                            </span>
                        </div>
                    </div>

                    <!-- Descripción -->
                    <div class="form-group full-width">
                        <label for="description" class="form-label">Descripción</label>
                        <textarea id="description" name="description" class="form-control" 
                                  placeholder="Describe los detalles de la tarea, requisitos, o información adicional..."
                                  rows="4"><?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?></textarea>
                    </div>

                    <!-- Asignación de Usuarios -->
                    <div class="form-group full-width">
                        <label class="form-label">Asignar a</label>
                        <div class="checkbox-group">
                            <?php if (empty($all_users)): ?>
                                <div style="color: #6b7280; text-align: center; padding: 20px;">
                                    No hay otros usuarios disponibles para asignar
                                </div>
                            <?php else: ?>
                                <?php foreach($all_users as $usr): ?>
                                    <div class="checkbox-item">
                                        <input type="checkbox" id="user_<?= $usr['id'] ?>" 
                                               name="assigned_to[]" value="<?= $usr['id'] ?>"
                                               <?= (isset($_POST['assigned_to']) && in_array($usr['id'], $_POST['assigned_to'])) ? 'checked' : '' ?>>
                                        <div class="user-info-small">
                                            <div class="user-avatar-small">
                                                <?= strtoupper(substr($usr['username'], 0, 2)) ?>
                                            </div>
                                            <div>
                                                <div style="font-weight: 500;"><?= htmlspecialchars($usr['username']) ?></div>
                                                <div style="font-size: 0.75em; color: #6b7280;"><?= htmlspecialchars($usr['email']) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="project-info">
                            Selecciona los usuarios responsables de esta tarea. Si no seleccionas ninguno, se te asignará automáticamente.
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="tasks.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-plus"></i> Crear Tarea
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Validaciones del formulario
        document.getElementById('createTaskForm').addEventListener('submit', function(e) {
            const title = document.getElementById('title').value.trim();
            const project = document.getElementById('project_id').value;
            const dueDate = document.getElementById('due_date').value;
            
            if (!title) {
                e.preventDefault();
                alert('Por favor ingresa un título para la tarea');
                document.getElementById('title').focus();
                return;
            }
            
            if (!project) {
                e.preventDefault();
                alert('Por favor selecciona un proyecto');
                document.getElementById('project_id').focus();
                return;
            }
            
            if (dueDate && new Date(dueDate) < new Date().setHours(0,0,0,0)) {
                e.preventDefault();
                alert('La fecha límite no puede ser en el pasado');
                document.getElementById('due_date').focus();
                return;
            }
            
            // Prevenir envío múltiple
            const btn = this.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creando...';
        });

        // Auto-seleccionar fecha mínima
        document.getElementById('due_date').min = new Date().toISOString().split('T')[0];

        // Contador de caracteres para descripción
        const description = document.getElementById('description');
        const charCount = document.createElement('div');
        charCount.style.fontSize = '0.875em';
        charCount.style.color = '#6b7280';
        charCount.style.textAlign = 'right';
        charCount.style.marginTop = '5px';
        description.parentNode.appendChild(charCount);

        description.addEventListener('input', function() {
            const count = this.value.length;
            charCount.textContent = `${count} caracteres`;
            
            if (count > 500) {
                charCount.style.color = '#ef4444';
            } else if (count > 300) {
                charCount.style.color = '#f59e0b';
            } else {
                charCount.style.color = '#6b7280';
            }
        });

        // Efectos de interacción
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.form-control, .form-select');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.style.background = 'white';
                });
                
                input.addEventListener('blur', function() {
                    if (!this.value) {
                        this.style.background = '#f8fafc';
                    }
                });
            });

            // Inicializar contador de caracteres
            const initialCount = description.value.length;
            charCount.textContent = `${initialCount} caracteres`;
        });

        // Seleccionar/deseleccionar todos los usuarios
        function toggleAllUsers(selectAll) {
            const checkboxes = document.querySelectorAll('input[name="assigned_to[]"]');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll;
            });
        }
    </script>
</body>
</html>