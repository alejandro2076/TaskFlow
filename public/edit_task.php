<?php
// edit_task.php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$task_id = $_GET['id'] ?? 0;
$user_id = $_SESSION['user_id'];

// Obtener información de la tarea
$stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ?");
$stmt->execute([$task_id, $user_id]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    header("Location: tasks.php");
    exit();
}

// Procesar el formulario de edición
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $due_date = $_POST['due_date'];
    $priority = $_POST['priority'];
    $status = $_POST['status'];
    
    $errors = [];
    
    // Validaciones
    if (empty($title)) {
        $errors[] = "El título es obligatorio";
    }
    
    if (empty($due_date)) {
        $errors[] = "La fecha de vencimiento es obligatoria";
    }
    
    if (empty($errors)) {
        // Actualizar la tarea
        $stmt = $pdo->prepare("UPDATE tasks SET title = ?, description = ?, due_date = ?, priority = ?, status = ?, updated_at = NOW() WHERE id = ? AND user_id = ?");
        
        if ($stmt->execute([$title, $description, $due_date, $priority, $status, $task_id, $user_id])) {
            $_SESSION['success'] = "Tarea actualizada correctamente";
            header("Location: tasks.php");
            exit();
        } else {
            $errors[] = "Error al actualizar la tarea";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Tarea</title>
    <style>
        .error { color: red; margin-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; }
        input, select, textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; }
        button { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; }
        button:hover { background: #0056b3; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Editar Tarea</h1>
        
        <?php if (!empty($errors)): ?>
            <div class="error">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label for="title">Título:</label>
                <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($task['title']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="description">Descripción:</label>
                <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($task['description']); ?></textarea>
            </div>
            
            <div class="form-group">
                <label for="due_date">Fecha de Vencimiento:</label>
                <input type="date" id="due_date" name="due_date" value="<?php echo htmlspecialchars($task['due_date']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="priority">Prioridad:</label>
                <select id="priority" name="priority" required>
                    <option value="low" <?php echo $task['priority'] === 'low' ? 'selected' : ''; ?>>Baja</option>
                    <option value="medium" <?php echo $task['priority'] === 'medium' ? 'selected' : ''; ?>>Media</option>
                    <option value="high" <?php echo $task['priority'] === 'high' ? 'selected' : ''; ?>>Alta</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="status">Estado:</label>
                <select id="status" name="status" required>
                    <option value="pending" <?php echo $task['status'] === 'pending' ? 'selected' : ''; ?>>Pendiente</option>
                    <option value="in_progress" <?php echo $task['status'] === 'in_progress' ? 'selected' : ''; ?>>En Progreso</option>
                    <option value="completed" <?php echo $task['status'] === 'completed' ? 'selected' : ''; ?>>Completada</option>
                </select>
            </div>
            
            <button type="submit">Actualizar Tarea</button>
            <a href="tasks.php" style="margin-left: 10px;">Cancelar</a>
        </form>
    </div>
</body>
</html>