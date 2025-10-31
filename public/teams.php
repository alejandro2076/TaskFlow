<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Manejar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_team'])) {
        $name = sanitizeInput($_POST['name']);
        $description = sanitizeInput($_POST['description']);
        
        if (!empty($name)) {
            try {
                $pdo->beginTransaction();
                
                // Crear equipo
                $stmt = $pdo->prepare("INSERT INTO teams (name, description, leader_id) VALUES (?, ?, ?)");
                $stmt->execute([$name, $description, $user_id]);
                $team_id = $pdo->lastInsertId();
                
                // Agregar creador como líder del equipo
                $stmt = $pdo->prepare("INSERT INTO user_teams (user_id, team_id, role) VALUES (?, ?, 'leader')");
                $stmt->execute([$user_id, $team_id]);
                
                // Otorgar insignia de líder de equipo
                $stmt = $pdo->prepare("SELECT id FROM badges WHERE name = 'Líder de Equipo'");
                $stmt->execute();
                $badge = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($badge) {
                    grantBadge($user_id, $badge['id']);
                }
                
                $pdo->commit();
                handleSuccess('Equipo creado exitosamente', 'teams.php');
            } catch (PDOException $e) {
                $pdo->rollBack();
                handleError('Error al crear el equipo: ' . $e->getMessage());
            }
        } else {
            handleError('El nombre del equipo es requerido');
        }
    }
    
    if (isset($_POST['add_member'])) {
        $team_id = $_POST['team_id'];
        $member_id = $_POST['member_id'];
        
        // Verificar que el usuario es líder del equipo
        $stmt = $pdo->prepare("SELECT * FROM user_teams WHERE user_id = ? AND team_id = ? AND role = 'leader'");
        $stmt->execute([$user_id, $team_id]);
        
        if ($stmt->fetch()) {
            try {
                // Verificar si el usuario ya es miembro
                $stmt = $pdo->prepare("SELECT * FROM user_teams WHERE user_id = ? AND team_id = ?");
                $stmt->execute([$member_id, $team_id]);
                
                if (!$stmt->fetch()) {
                    $stmt = $pdo->prepare("INSERT INTO user_teams (user_id, team_id, role) VALUES (?, ?, 'member')");
                    $stmt->execute([$member_id, $team_id]);
                    handleSuccess('Miembro agregado exitosamente');
                } else {
                    handleError('El usuario ya es miembro del equipo');
                }
            } catch (PDOException $e) {
                handleError('Error al agregar miembro: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para agregar miembros a este equipo');
        }
    }
    
    if (isset($_POST['remove_member'])) {
        $team_id = $_POST['team_id'];
        $member_id = $_POST['member_id'];
        
        // Verificar permisos (solo líder puede remover miembros, y no puede removerse a sí mismo)
        $stmt = $pdo->prepare("SELECT * FROM user_teams WHERE user_id = ? AND team_id = ? AND role = 'leader'");
        $stmt->execute([$user_id, $team_id]);
        
        if ($stmt->fetch() && $member_id != $user_id) {
            try {
                $stmt = $pdo->prepare("DELETE FROM user_teams WHERE user_id = ? AND team_id = ?");
                $stmt->execute([$member_id, $team_id]);
                handleSuccess('Miembro removido exitosamente');
            } catch (PDOException $e) {
                handleError('Error al remover miembro: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para realizar esta acción');
        }
    }
    
    if (isset($_POST['leave_team'])) {
        $team_id = $_POST['team_id'];
        
        // Verificar que no es el único líder
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as leader_count 
            FROM user_teams 
            WHERE team_id = ? AND role = 'leader' AND user_id != ?
        ");
        $stmt->execute([$team_id, $user_id]);
        $leader_count = $stmt->fetch(PDO::FETCH_ASSOC)['leader_count'];
        
        if ($leader_count > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM user_teams WHERE user_id = ? AND team_id = ?");
                $stmt->execute([$user_id, $team_id]);
                handleSuccess('Has abandonado el equipo exitosamente');
            } catch (PDOException $e) {
                handleError('Error al abandonar el equipo: ' . $e->getMessage());
            }
        } else {
            handleError('No puedes abandonar el equipo siendo el único líder. Asigna otro líder primero.');
        }
    }
    
    if (isset($_POST['delete_team'])) {
        $team_id = $_POST['team_id'];
        
        // Verificar que el usuario es líder del equipo
        $stmt = $pdo->prepare("SELECT * FROM user_teams WHERE user_id = ? AND team_id = ? AND role = 'leader'");
        $stmt->execute([$user_id, $team_id]);
        
        if ($stmt->fetch()) {
            try {
                $stmt = $pdo->prepare("DELETE FROM teams WHERE id = ?");
                $stmt->execute([$team_id]);
                handleSuccess('Equipo eliminado exitosamente', 'teams.php');
            } catch (PDOException $e) {
                handleError('Error al eliminar el equipo: ' . $e->getMessage());
            }
        } else {
            handleError('No tienes permisos para eliminar este equipo');
        }
    }
}

// Obtener equipos del usuario
$teams_stmt = $pdo->prepare("
    SELECT t.*, ut.role as user_role,
           COUNT(DISTINCT ut2.user_id) as member_count,
           COUNT(DISTINCT p.id) as project_count
    FROM teams t
    JOIN user_teams ut ON t.id = ut.team_id
    LEFT JOIN user_teams ut2 ON t.id = ut2.team_id
    LEFT JOIN projects p ON t.id = p.team_id
    WHERE ut.user_id = ?
    GROUP BY t.id
    ORDER BY t.created_at DESC
");
$teams_stmt->execute([$user_id]);
$user_teams = $teams_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener miembros para cada equipo donde el usuario es líder
$team_members = [];
foreach ($user_teams as $team) {
    if ($team['user_role'] === 'leader') {
        $members_stmt = $pdo->prepare("
            SELECT u.id, u.username, u.email, ut.role, ut.joined_at
            FROM users u
            JOIN user_teams ut ON u.id = ut.user_id
            WHERE ut.team_id = ?
            ORDER BY ut.role DESC, u.username
        ");
        $members_stmt->execute([$team['id']]);
        $team_members[$team['id']] = $members_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Obtener todos los usuarios para agregar miembros
$all_users_stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE id != ? ORDER BY username");
$all_users_stmt->execute([$user_id]);
$all_users = $all_users_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipos - TaskFlow</title>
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

        /* Grid de Equipos */
        .teams-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .team-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 5px solid #4f46e5;
        }

        .team-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .team-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .team-title {
            font-size: 1.3em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .team-role {
            background: #4f46e5;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75em;
        }

        .team-role.leader { background: #f59e0b; }
        .team-role.member { background: #6b7280; }

        .team-description {
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .team-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        .team-stat {
            text-align: center;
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

        .team-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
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
            border: none;
            cursor: pointer;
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

        /* Lista de Miembros */
        .members-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .section-title {
            font-size: 1.3em;
            font-weight: 600;
            color: #1f2937;
        }

        .members-list {
            display: grid;
            gap: 10px;
        }

        .member-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #f8fafc;
            border-radius: 8px;
            border-left: 4px solid #e5e7eb;
        }

        .member-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .member-avatar {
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

        .member-details h4 {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 2px;
        }

        .member-details .email {
            font-size: 0.875em;
            color: #6b7280;
        }

        .member-role {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75em;
            font-weight: 500;
        }

        .member-role.leader { background: #fffbeb; color: #d97706; }
        .member-role.member { background: #f0f9ff; color: #0369a1; }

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
            }
            
            .controls {
                justify-content: center;
            }
            
            .teams-grid {
                grid-template-columns: 1fr;
            }
            
            .team-actions {
                flex-direction: column;
            }
            
            .member-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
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
                        <h1><i class="fas fa-users"></i> TaskFlow - Equipos</h1>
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
                <button class="btn" onclick="openModal('createTeamModal')">
                    <i class="fas fa-plus"></i> Nuevo Equipo
                </button>
                
                <a href="projects.php" class="btn btn-secondary">
                    <i class="fas fa-folder"></i> Proyectos
                </a>
                
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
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

        <!-- Grid de Equipos -->
        <div class="teams-grid">
            <?php if (empty($user_teams)): ?>
                <div class="empty-state" style="grid-column: 1 / -1;">
                    <i class="fas fa-users"></i>
                    <h3>No perteneces a ningún equipo</h3>
                    <p>Crea tu primer equipo para comenzar a colaborar</p>
                    <button class="btn" onclick="openModal('createTeamModal')" style="margin-top: 20px;">
                        <i class="fas fa-plus"></i> Crear Equipo
                    </button>
                </div>
            <?php else: ?>
                <?php foreach($user_teams as $team): ?>
                    <div class="team-card">
                        <div class="team-header">
                            <div>
                                <div class="team-title"><?= htmlspecialchars($team['name']) ?></div>
                                <div style="font-size: 0.875em; color: #6b7280;">
                                    Creado: <?= date('d/m/Y', strtotime($team['created_at'])) ?>
                                </div>
                            </div>
                            <div class="team-role <?= $team['user_role'] ?>">
                                <?= ucfirst($team['user_role']) ?>
                            </div>
                        </div>
                        
                        <div class="team-description">
                            <?= htmlspecialchars($team['description'] ?: 'Sin descripción') ?>
                        </div>
                        
                        <div class="team-stats">
                            <div class="team-stat">
                                <div class="stat-number"><?= $team['member_count'] ?></div>
                                <div class="stat-label">Miembros</div>
                            </div>
                            <div class="team-stat">
                                <div class="stat-number"><?= $team['project_count'] ?></div>
                                <div class="stat-label">Proyectos</div>
                            </div>
                        </div>
                        
                        <div class="team-actions">
                            <a href="projects.php?team_id=<?= $team['id'] ?>" class="action-btn primary">
                                <i class="fas fa-folder"></i> Proyectos
                            </a>
                            
                            <?php if($team['user_role'] === 'leader'): ?>
                                <button class="action-btn secondary" 
                                        onclick="openMemberModal(<?= $team['id'] ?>, '<?= htmlspecialchars($team['name']) ?>')">
                                    <i class="fas fa-user-plus"></i> Miembros
                                </button>
                            <?php endif; ?>
                            
                            <?php if($team['user_role'] === 'leader'): ?>
                                <form method="POST" style="display: inline; flex: 1;">
                                    <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
                                    <button type="submit" name="delete_team" class="action-btn danger" 
                                            onclick="return confirm('¿Estás seguro de eliminar este equipo? Se perderán todos los proyectos asociados.')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            <?php else: ?>
                                <form method="POST" style="display: inline; flex: 1;">
                                    <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
                                    <button type="submit" name="leave_team" class="action-btn danger" 
                                            onclick="return confirm('¿Estás seguro de abandonar este equipo?')">
                                        <i class="fas fa-sign-out-alt"></i> Salir
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Secciones de Miembros para equipos donde el usuario es líder -->
        <?php foreach($user_teams as $team): ?>
            <?php if($team['user_role'] === 'leader' && isset($team_members[$team['id']])): ?>
                <div class="members-section">
                    <div class="section-header">
                        <div class="section-title">
                            Miembros de "<?= htmlspecialchars($team['name']) ?>"
                        </div>
                        <button class="btn" onclick="openMemberModal(<?= $team['id'] ?>, '<?= htmlspecialchars($team['name']) ?>')">
                            <i class="fas fa-user-plus"></i> Agregar Miembro
                        </button>
                    </div>
                    
                    <div class="members-list">
                        <?php foreach($team_members[$team['id']] as $member): ?>
                            <div class="member-item">
                                <div class="member-info">
                                    <div class="member-avatar">
                                        <?= strtoupper(substr($member['username'], 0, 2)) ?>
                                    </div>
                                    <div class="member-details">
                                        <h4><?= htmlspecialchars($member['username']) ?></h4>
                                        <div class="email"><?= htmlspecialchars($member['email']) ?></div>
                                        <div style="font-size: 0.75em; color: #6b7280;">
                                            Unido: <?= date('d/m/Y', strtotime($member['joined_at'])) ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="member-actions">
                                    <span class="member-role <?= $member['role'] ?>">
                                        <?= ucfirst($member['role']) ?>
                                    </span>
                                    <?php if($member['role'] === 'member'): ?>
                                        <form method="POST" style="display: inline; margin-left: 10px;">
                                            <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
                                            <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                                            <button type="submit" name="remove_member" class="action-btn danger" 
                                                    onclick="return confirm('¿Estás seguro de remover a <?= htmlspecialchars($member['username']) ?> del equipo?')">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <!-- Modal Crear Equipo -->
    <div id="createTeamModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Crear Nuevo Equipo</h2>
                <span class="close" onclick="closeModal('createTeamModal')">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <div class="form-group">
                        <label for="name">Nombre del Equipo *</label>
                        <input type="text" id="name" name="name" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Descripción</label>
                        <textarea id="description" name="description" class="form-control" rows="3"></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('createTeamModal')">
                            Cancelar
                        </button>
                        <button type="submit" name="create_team" class="btn btn-success">
                            <i class="fas fa-plus"></i> Crear Equipo
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Agregar Miembro -->
    <div id="memberModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="memberModalTitle">Agregar Miembro</h2>
                <span class="close" onclick="closeModal('memberModal')">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" id="memberForm">
                    <input type="hidden" name="team_id" id="modalTeamId">
                    
                    <div class="form-group">
                        <label for="member_id">Seleccionar Usuario</label>
                        <select id="member_id" name="member_id" class="form-control" required>
                            <option value="">Seleccionar usuario...</option>
                            <?php foreach($all_users as $usr): ?>
                                <option value="<?= $usr['id'] ?>">
                                    <?= htmlspecialchars($usr['username']) ?> (<?= htmlspecialchars($usr['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('memberModal')">
                            Cancelar
                        </button>
                        <button type="submit" name="add_member" class="btn btn-success">
                            <i class="fas fa-user-plus"></i> Agregar Miembro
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

        function openMemberModal(teamId, teamName) {
            document.getElementById('modalTeamId').value = teamId;
            document.getElementById('memberModalTitle').textContent = 'Agregar Miembro - ' + teamName;
            openModal('memberModal');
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

        // Auto-focus en el campo de nombre al abrir modal de crear equipo
        document.getElementById('createTeamModal').addEventListener('shown', function() {
            document.getElementById('name').focus();
        });
    </script>
</body>
</html>