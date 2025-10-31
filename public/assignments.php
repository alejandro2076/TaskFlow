<?php
require_once '../src/auth.php';
require_once '../src/db.php';
require_once '../src/roles.php';

requireAuth();
$pdo = require '../src/db.php';
$user_id = $_SESSION['user_id'];
$user_role = getUserRole();

// PROFESOR: Crear nueva asignación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_assignment']) && isProfessor()) {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $project_id = $_POST['project_id'] ?? null;
    $assigned_to = $_POST['assigned_to'] ?? null;
    $due_date = $_POST['due_date'] ?? '';
    
    if (!empty($title) && $project_id && $assigned_to && $due_date) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO assignments (title, description, project_id, assigned_by, assigned_to, due_date) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $description, $project_id, $user_id, $assigned_to, $due_date]);
            
            header('Location: assignments.php?success=created');
            exit;
        } catch (PDOException $e) {
            $error = "Error al crear asignación: " . $e->getMessage();
        }
    } else {
        $error = "Todos los campos son obligatorios";
    }
}

// ESTUDIANTE: Entregar asignación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assignment']) && isStudent()) {
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    $submission_text = trim($_POST['submission_text'] ?? '');
    
    if ($assignment_id && !empty($submission_text)) {
        try {
            // Actualizar estado de la asignación
            $stmt = $pdo->prepare("UPDATE assignments SET status = 'entregado' WHERE id = ? AND assigned_to = ?");
            $stmt->execute([$assignment_id, $user_id]);
            
            // Guardar entrega
            $stmt = $pdo->prepare("
                INSERT INTO submissions (assignment_id, student_id, submission_text) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$assignment_id, $user_id, $submission_text]);
            
            header('Location: assignments.php?success=submitted');
            exit;
        } catch (PDOException $e) {
            $error = "Error al entregar: " . $e->getMessage();
        }
    } else {
        $error = "Debes escribir tu entrega";
    }
}

// PROFESOR: Calificar asignación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['grade_assignment']) && isProfessor()) {
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    $grade = floatval($_POST['grade'] ?? 0);
    $feedback = trim($_POST['feedback'] ?? '');
    
    if ($assignment_id && $grade >= 0 && $grade <= 100) {
        try {
            $stmt = $pdo->prepare("UPDATE assignments SET grade = ?, feedback = ?, status = 'calificado' WHERE id = ?");
            $stmt->execute([$grade, $feedback, $assignment_id]);
            
            header('Location: assignments.php?success=graded');
            exit;
        } catch (PDOException $e) {
            $error = "Error al calificar: " . $e->getMessage();
        }
    } else {
        $error = "La calificación debe ser entre 0 y 100";
    }
}

// Obtener datos según el rol
if (isAdmin()) {
    // Admin ve todo
    $assignments = $pdo->query("
        SELECT a.*, 
               u1.username as professor_name, 
               u2.username as student_name,
               p.name as project_name,
               s.submission_text,
               s.submitted_at
        FROM assignments a 
        JOIN users u1 ON a.assigned_by = u1.id 
        JOIN users u2 ON a.assigned_to = u2.id 
        JOIN projects p ON a.project_id = p.id 
        LEFT JOIN submissions s ON a.id = s.assignment_id AND s.student_id = a.assigned_to
        ORDER BY a.due_date ASC
    ")->fetchAll();
    
    $students = $pdo->query("SELECT id, username FROM users WHERE role = 'estudiante' ORDER BY username")->fetchAll();
    $projects = $pdo->query("SELECT id, name FROM projects ORDER BY name")->fetchAll();
    $professors = $pdo->query("SELECT id, username FROM users WHERE role IN ('profesor', 'administrador') ORDER BY username")->fetchAll();
    
} elseif (isProfessor()) {
    // Profesor ve sus asignaciones
    $stmt = $pdo->prepare("
        SELECT a.*, 
               u.username as student_name,
               p.name as project_name,
               s.submission_text,
               s.submitted_at
        FROM assignments a 
        JOIN users u ON a.assigned_to = u.id 
        JOIN projects p ON a.project_id = p.id 
        LEFT JOIN submissions s ON a.id = s.assignment_id AND s.student_id = a.assigned_to
        WHERE a.assigned_by = ?
        ORDER BY a.due_date ASC
    ");
    $stmt->execute([$user_id]);
    $assignments = $stmt->fetchAll();
    
    $students = $pdo->query("SELECT id, username FROM users WHERE role = 'estudiante' ORDER BY username")->fetchAll();
    $projects = $pdo->prepare("SELECT id, name FROM projects WHERE created_by = ? ORDER BY name")->execute([$user_id]);
    $projects = $pdo->fetchAll();
    
} else {
    // Estudiante ve sus asignaciones
    $stmt = $pdo->prepare("
        SELECT a.*, 
               u.username as professor_name,
               p.name as project_name,
               s.submission_text,
               s.submitted_at
        FROM assignments a 
        JOIN users u ON a.assigned_by = u.id 
        JOIN projects p ON a.project_id = p.id 
        LEFT JOIN submissions s ON a.id = s.assignment_id AND s.student_id = a.assigned_to
        WHERE a.assigned_to = ?
        ORDER BY a.due_date ASC
    ");
    $stmt->execute([$user_id]);
    $assignments = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asignaciones - TaskFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

        .assignment-card { transition: transform 0.2s; }
        .assignment-card:hover { transform: translateY(-2px); }
        .submission-box { background: #f8f9fa; border-radius: 8px; padding: 1rem; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold text-primary" href="dashboard.php">
                <i class="fas fa-tasks me-2"></i>TaskFlow
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="projects.php">Proyectos</a>
                <a class="nav-link" href="tasks.php">Tareas</a>
                <a class="nav-link active" href="assignments.php">Asignaciones</a>
                <a class="nav-link" href="logout.php">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2>Sistema de Asignaciones</h2>
                        <p class="text-muted">
                            <?php 
                            if (isAdmin()) echo "Gestión completa de asignaciones del sistema";
                            elseif (isProfessor()) echo "Tus asignaciones creadas a estudiantes";
                            else echo "Tus asignaciones recibidas de profesores";
                            ?>
                        </p>
                    </div>
                    <?php if (isAdmin() || isProfessor()): ?>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createAssignmentModal">
                        <i class="fas fa-plus me-1"></i>Nueva Asignación
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php
            switch ($_GET['success']) {
                case 'created': echo "Asignación creada exitosamente"; break;
                case 'submitted': echo "Asignación entregada exitosamente"; break;
                case 'graded': echo "Asignación calificada exitosamente"; break;
                default: echo "Operación completada";
            }
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row">
            <?php if (empty($assignments)): ?>
            <div class="col-12">
                <div class="text-center py-5">
                    <i class="fas fa-book fa-4x text-muted mb-3"></i>
                    <h4 class="text-muted">No hay asignaciones</h4>
                    <p class="text-muted">
                        <?php
                        if (isStudent()) echo "No tienes asignaciones pendientes";
                        else echo "Comienza creando tu primera asignación";
                        ?>
                    </p>
                    <?php if (isAdmin() || isProfessor()): ?>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createAssignmentModal">
                        <i class="fas fa-plus me-1"></i>Crear Primera Asignación
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
                <?php foreach ($assignments as $assignment): ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100 assignment-card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0"><?php echo htmlspecialchars($assignment['title']); ?></h5>
                            <span class="badge bg-<?php 
                                switch($assignment['status']) {
                                    case 'pendiente': echo 'warning'; break;
                                    case 'en_progreso': echo 'info'; break;
                                    case 'entregado': echo 'success'; break;
                                    case 'calificado': echo 'primary'; break;
                                    default: echo 'secondary';
                                }
                            ?>"><?php echo ucfirst($assignment['status']); ?></span>
                        </div>
                        <div class="card-body">
                            <p class="card-text"><?php echo htmlspecialchars($assignment['description']); ?></p>
                            
                            <div class="mb-3">
                                <small class="text-muted">
                                    <strong>Proyecto:</strong> <?php echo htmlspecialchars($assignment['project_name']); ?><br>
                                    <?php if (isStudent()): ?>
                                    <strong>Profesor:</strong> <?php echo htmlspecialchars($assignment['professor_name']); ?><br>
                                    <?php else: ?>
                                    <strong>Estudiante:</strong> <?php echo htmlspecialchars($assignment['student_name']); ?><br>
                                    <?php endif; ?>
                                    <strong>Fecha de entrega:</strong> <?php echo date('d/m/Y', strtotime($assignment['due_date'])); ?><br>
                                    <strong>Asignada:</strong> <?php echo date('d/m/Y', strtotime($assignment['created_at'])); ?>
                                </small>
                            </div>

                            <?php if ($assignment['grade']): ?>
                            <div class="alert alert-info">
                                <strong>Calificación: <?php echo $assignment['grade']; ?>/100</strong>
                                <?php if ($assignment['feedback']): ?>
                                <br><small><strong>Feedback:</strong> <?php echo htmlspecialchars($assignment['feedback']); ?></small>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <!-- Entrega del estudiante -->
                            <?php if ($assignment['submission_text']): ?>
                            <div class="submission-box mb-3">
                                <h6 class="mb-2">Entrega del estudiante:</h6>
                                <p class="mb-2"><?php echo htmlspecialchars($assignment['submission_text']); ?></p>
                                <small class="text-muted">
                                    Entregado: <?php echo date('d/m/Y H:i', strtotime($assignment['submitted_at'])); ?>
                                </small>
                            </div>
                            <?php endif; ?>

                            <!-- Acciones según rol y estado -->
                            <div class="mt-3">
                                <?php if (isStudent() && $assignment['status'] === 'pendiente'): ?>
                                <!-- Formulario de entrega para estudiantes -->
                                <form method="post">
                                    <input type="hidden" name="assignment_id" value="<?php echo $assignment['id']; ?>">
                                    <div class="mb-2">
                                        <label class="form-label small">Tu entrega:</label>
                                        <textarea class="form-control" name="submission_text" rows="3" 
                                                  placeholder="Describe tu trabajo o pega el enlace a tu entrega..." required></textarea>
                                    </div>
                                    <button type="submit" name="submit_assignment" class="btn btn-success btn-sm">
                                        <i class="fas fa-paper-plane me-1"></i>Entregar Asignación
                                    </button>
                                </form>
                                
                                <?php elseif (isProfessor() && $assignment['status'] === 'entregado' && !$assignment['grade']): ?>
                                <!-- Formulario de calificación para profesores -->
                                <form method="post">
                                    <input type="hidden" name="assignment_id" value="<?php echo $assignment['id']; ?>">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label small">Calificación (0-100):</label>
                                            <input type="number" class="form-control form-control-sm" name="grade" 
                                                   min="0" max="100" step="0.1" required>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small">Feedback:</label>
                                            <input type="text" class="form-control form-control-sm" name="feedback" 
                                                   placeholder="Comentarios sobre la entrega">
                                        </div>
                                    </div>
                                    <button type="submit" name="grade_assignment" class="btn btn-primary btn-sm mt-2">
                                        <i class="fas fa-check me-1"></i>Calificar
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Crear Asignación -->
    <?php if (isAdmin() || isProfessor()): ?>
    <div class="modal fade" id="createAssignmentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h5 class="modal-title">Crear Nueva Asignación</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Título *</label>
                                    <input type="text" class="form-control" name="title" required 
                                           placeholder="Ej: Investigación sobre Machine Learning">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Fecha de Entrega *</label>
                                    <input type="date" class="form-control" name="due_date" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Descripción *</label>
                            <textarea class="form-control" name="description" rows="4" required 
                                      placeholder="Describe detalladamente la asignación, requisitos y criterios de evaluación..."></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Proyecto *</label>
                                    <select class="form-select" name="project_id" required>
                                        <option value="">Seleccionar proyecto</option>
                                        <?php foreach ($projects as $project): ?>
                                        <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Asignar a Estudiante *</label>
                                    <select class="form-select" name="assigned_to" required>
                                        <option value="">Seleccionar estudiante</option>
                                        <?php foreach ($students as $student): ?>
                                        <option value="<?php echo $student['id']; ?>"><?php echo htmlspecialchars($student['username']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="create_assignment" class="btn btn-primary">Crear Asignación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>