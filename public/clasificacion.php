<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Obtener parámetros de filtro
$time_filter = $_GET['time'] ?? 'all'; // all, week, month
$type_filter = $_GET['type'] ?? 'individual'; // individual, team

// Construir consulta según filtros de tiempo
$time_conditions = [
    'all' => '1=1',
    'week' => 'up.earned_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)',
    'month' => 'up.earned_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)'
];

$time_condition = $time_conditions[$time_filter] ?? $time_conditions['all'];

// Ranking individual
if ($type_filter === 'individual') {
    $ranking_stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.username,
            u.avatar_url,
            COALESCE(SUM(up.points), 0) as total_points,
            COUNT(DISTINCT ub.badge_id) as badges_count,
            COUNT(DISTINCT CASE WHEN t.status = 'completada' THEN t.id END) as completed_tasks,
            (SELECT COUNT(*) FROM projects WHERE created_by = u.id) as projects_created
        FROM users u
        LEFT JOIN user_points up ON u.id = up.user_id AND $time_condition
        LEFT JOIN user_badges ub ON u.id = ub.user_id
        LEFT JOIN task_assignments ta ON u.id = ta.user_id
        LEFT JOIN tasks t ON ta.task_id = t.id
        GROUP BY u.id, u.username, u.avatar_url
        ORDER BY total_points DESC, completed_tasks DESC, badges_count DESC
    ");
    $ranking_stmt->execute();
    $ranking = $ranking_stmt->fetchAll(PDO::FETCH_ASSOC);
} 
// Ranking por equipos
else {
    $ranking_stmt = $pdo->prepare("
        SELECT 
            t.id,
            t.name,
            t.description,
            COUNT(DISTINCT ut.user_id) as member_count,
            COUNT(DISTINCT p.id) as project_count,
            COALESCE(SUM(up.points), 0) as total_points,
            COUNT(DISTINCT CASE WHEN ts.status = 'completada' THEN ts.id END) as completed_tasks
        FROM teams t
        LEFT JOIN user_teams ut ON t.id = ut.team_id
        LEFT JOIN projects p ON t.id = p.team_id
        LEFT JOIN tasks ts ON p.id = ts.project_id
        LEFT JOIN user_points up ON ut.user_id = up.user_id AND $time_condition
        GROUP BY t.id, t.name, t.description
        HAVING total_points > 0
        ORDER BY total_points DESC, completed_tasks DESC, member_count DESC
    ");
    $ranking_stmt->execute();
    $ranking = $ranking_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Obtener posición del usuario actual
$user_position = 0;
if ($type_filter === 'individual') {
    foreach ($ranking as $index => $row) {
        if ($row['id'] == $user_id) {
            $user_position = $index + 1;
            break;
        }
    }
}

// Obtener estadísticas del usuario
$user_stats = getUserStats($user_id);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clasificación - TaskFlow</title>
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

        /* Filtros */
        .filters {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-group {
            display: flex;
            gap: 10px;
            align-items: center;
            background: rgba(255, 255, 255, 0.95);
            padding: 15px 20px;
            border-radius: 10px;
            backdrop-filter: blur(10px);
        }

        .filter-label {
            font-weight: 600;
            color: #374151;
            white-space: nowrap;
        }

        .filter-tabs {
            display: flex;
            gap: 5px;
            background: #f8fafc;
            padding: 4px;
            border-radius: 8px;
        }

        .filter-tab {
            padding: 8px 16px;
            background: transparent;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            white-space: nowrap;
        }

        .filter-tab.active {
            background: #4f46e5;
            color: white;
        }

        /* Estadísticas del Usuario */
        .user-stats {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
            border-left: 5px solid #4f46e5;
        }

        .stats-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .stats-title {
            font-size: 1.3em;
            font-weight: 600;
            color: #1f2937;
        }

        .user-position {
            background: #4f46e5;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 1.1em;
        }

        .user-position.top-1 { background: linear-gradient(135deg, #f59e0b, #d97706); }
        .user-position.top-2 { background: linear-gradient(135deg, #6b7280, #4b5563); }
        .user-position.top-3 { background: linear-gradient(135deg, #92400e, #78350f); }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }

        .stat-card {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            background: #f1f5f9;
            transform: translateY(-2px);
        }

        .stat-number {
            font-size: 2em;
            font-weight: bold;
            color: #4f46e5;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 0.875em;
            color: #6b7280;
            font-weight: 500;
        }

        /* Tabla de Clasificación */
        .ranking-table {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .table-header {
            display: grid;
            grid-template-columns: 80px 1fr 120px 120px 120px 120px;
            gap: 15px;
            padding: 15px 20px;
            background: #4f46e5;
            color: white;
            font-weight: 600;
            border-radius: 8px 8px 0 0;
        }

        .ranking-list {
            max-height: 600px;
            overflow-y: auto;
        }

        .ranking-item {
            display: grid;
            grid-template-columns: 80px 1fr 120px 120px 120px 120px;
            gap: 15px;
            padding: 20px;
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.3s ease;
            align-items: center;
        }

        .ranking-item:hover {
            background: #f8fafc;
        }

        .ranking-item.current-user {
            background: #f0f9ff;
            border-left: 4px solid #0ea5e9;
        }

        .rank-position {
            font-size: 1.2em;
            font-weight: bold;
            text-align: center;
            color: #6b7280;
        }

        .rank-position.top-1 { color: #f59e0b; font-size: 1.4em; }
        .rank-position.top-2 { color: #6b7280; font-size: 1.3em; }
        .rank-position.top-3 { color: #92400e; font-size: 1.3em; }

        .rank-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .rank-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #4f46e5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1em;
        }

        .rank-info h3 {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 2px;
        }

        .rank-info .role {
            font-size: 0.875em;
            color: #6b7280;
        }

        .rank-points {
            font-size: 1.1em;
            font-weight: 600;
            color: #4f46e5;
            text-align: center;
        }

        .rank-badges, .rank-tasks, .rank-projects {
            text-align: center;
            color: #6b7280;
            font-weight: 500;
        }

        .badge-count {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #fffbeb;
            color: #d97706;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.875em;
        }

        /* Para equipos */
        .team-rank .rank-user {
            flex-direction: column;
            align-items: flex-start;
            gap: 5px;
        }

        .team-members {
            font-size: 0.875em;
            color: #6b7280;
        }

        /* Empty State */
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

        /* Medallas para top 3 */
        .medal {
            font-size: 1.5em;
        }

        .medal-gold { color: #f59e0b; }
        .medal-silver { color: #6b7280; }
        .medal-bronze { color: #92400e; }

        @media (max-width: 1024px) {
            .table-header,
            .ranking-item {
                grid-template-columns: 60px 1fr 100px 100px 100px;
            }
            
            .rank-projects {
                display: none;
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
            
            .filters {
                flex-direction: column;
            }
            
            .table-header,
            .ranking-item {
                grid-template-columns: 50px 1fr 80px 80px;
                gap: 10px;
                padding: 15px 10px;
            }
            
            .rank-badges,
            .rank-projects {
                display: none;
            }
            
            .rank-user {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
            
            .rank-info h3 {
                font-size: 0.9em;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .table-header,
            .ranking-item {
                grid-template-columns: 40px 1fr 70px;
            }
            
            .rank-tasks {
                display: none;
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
                        <h1><i class="fas fa-trophy"></i> TaskFlow - Clasificación</h1>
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
                <a href="badges.php" class="btn">
                    <i class="fas fa-medal"></i> Ver Insignias
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Filtros -->
        <div class="filters">
            <div class="filter-group">
                <div class="filter-label">Tipo:</div>
                <div class="filter-tabs">
                    <button class="filter-tab <?= $type_filter === 'individual' ? 'active' : '' ?>" 
                            onclick="window.location.href='clasificacion.php?type=individual&time=<?= $time_filter ?>'">
                        Individual
                    </button>
                    <button class="filter-tab <?= $type_filter === 'team' ? 'active' : '' ?>" 
                            onclick="window.location.href='clasificacion.php?type=team&time=<?= $time_filter ?>'">
                        Por Equipos
                    </button>
                </div>
            </div>
            
            <div class="filter-group">
                <div class="filter-label">Período:</div>
                <div class="filter-tabs">
                    <button class="filter-tab <?= $time_filter === 'all' ? 'active' : '' ?>" 
                            onclick="window.location.href='clasificacion.php?type=<?= $type_filter ?>&time=all'">
                        Todo el Tiempo
                    </button>
                    <button class="filter-tab <?= $time_filter === 'month' ? 'active' : '' ?>" 
                            onclick="window.location.href='clasificacion.php?type=<?= $type_filter ?>&time=month'">
                        Este Mes
                    </button>
                    <button class="filter-tab <?= $time_filter === 'week' ? 'active' : '' ?>" 
                            onclick="window.location.href='clasificacion.php?type=<?= $type_filter ?>&time=week'">
                        Esta Semana
                    </button>
                </div>
            </div>
        </div>

        <!-- Estadísticas del Usuario (solo para ranking individual) -->
        <?php if ($type_filter === 'individual' && $user_position > 0): ?>
            <div class="user-stats">
                <div class="stats-header">
                    <div class="stats-title">Tu Posición en la Clasificación</div>
                    <div class="user-position top-<?= min($user_position, 3) ?>">
                        <?php if ($user_position <= 3): ?>
                            <i class="fas fa-trophy"></i>
                        <?php endif; ?>
                        #<?= $user_position ?>
                    </div>
                </div>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_stats['total_points'] ?></div>
                        <div class="stat-label">Puntos Totales</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_stats['completed_tasks'] ?></div>
                        <div class="stat-label">Tareas Completadas</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_stats['total_badges'] ?></div>
                        <div class="stat-label">Insignias</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_stats['total_projects'] ?></div>
                        <div class="stat-label">Proyectos</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Tabla de Clasificación -->
        <div class="ranking-table">
            <div class="table-header">
                <div>#</div>
                <div><?= $type_filter === 'individual' ? 'Usuario' : 'Equipo' ?></div>
                <div>Puntos</div>
                <div>Insignias</div>
                <div>Tareas</div>
                <?php if ($type_filter === 'individual'): ?>
                    <div>Proyectos</div>
                <?php else: ?>
                    <div>Miembros</div>
                <?php endif; ?>
            </div>
            
            <div class="ranking-list">
                <?php if (empty($ranking)): ?>
                    <div class="empty-state">
                        <i class="fas fa-trophy"></i>
                        <h3>No hay datos de clasificación</h3>
                        <p><?= $type_filter === 'individual' ? 'Completa tareas para aparecer en la clasificación' : 'Los equipos aparecerán cuando tengan puntos' ?></p>
                    </div>
                <?php else: ?>
                    <?php foreach($ranking as $index => $row): ?>
                        <?php
                        $position = $index + 1;
                        $is_current_user = ($type_filter === 'individual' && $row['id'] == $user_id);
                        $position_class = $position <= 3 ? "top-$position" : "";
                        ?>
                        <div class="ranking-item <?= $is_current_user ? 'current-user' : '' ?> <?= $type_filter === 'team' ? 'team-rank' : '' ?>">
                            <div class="rank-position <?= $position_class ?>">
                                <?php if ($position <= 3): ?>
                                    <div class="medal medal-<?= ['gold', 'silver', 'bronze'][$position-1] ?>">
                                        <i class="fas fa-trophy"></i>
                                    </div>
                                <?php else: ?>
                                    #<?= $position ?>
                                <?php endif; ?>
                            </div>
                            
                            <div class="rank-user">
                                <?php if ($type_filter === 'individual'): ?>
                                    <div class="rank-avatar">
                                        <?= strtoupper(substr($row['username'], 0, 2)) ?>
                                    </div>
                                    <div class="rank-info">
                                        <h3><?= htmlspecialchars($row['username']) ?></h3>
                                        <div class="role"><?= $user['role'] ?></div>
                                    </div>
                                <?php else: ?>
                                    <div class="rank-info">
                                        <h3><?= htmlspecialchars($row['name']) ?></h3>
                                        <div class="team-members">
                                            <?= $row['member_count'] ?> miembro<?= $row['member_count'] != 1 ? 's' : '' ?>
                                        </div>
                                        <?php if ($row['description']): ?>
                                            <div style="font-size: 0.875em; color: #6b7280; margin-top: 5px;">
                                                <?= htmlspecialchars($row['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="rank-points">
                                <?= number_format($row['total_points']) ?>
                            </div>
                            
                            <div class="rank-badges">
                                <?php if ($type_filter === 'individual'): ?>
                                    <span class="badge-count">
                                        <i class="fas fa-medal"></i>
                                        <?= $row['badges_count'] ?>
                                    </span>
                                <?php else: ?>
                                    <?= $row['project_count'] ?>
                                <?php endif; ?>
                            </div>
                            
                            <div class="rank-tasks">
                                <?= $type_filter === 'individual' ? $row['completed_tasks'] : $row['completed_tasks'] ?>
                            </div>
                            
                            <?php if ($type_filter === 'individual'): ?>
                                <div class="rank-projects">
                                    <?= $row['projects_created'] ?>
                                </div>
                            <?php else: ?>
                                <div class="rank-projects">
                                    <?= $row['member_count'] ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Animación para los items del ranking
        document.addEventListener('DOMContentLoaded', function() {
            const rankingItems = document.querySelectorAll('.ranking-item');
            rankingItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    item.style.transition = 'all 0.5s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Efecto de confeti para los top 3
        function celebrateTopThree() {
            const topItems = document.querySelectorAll('.ranking-item:not(:nth-child(n+4))');
            topItems.forEach(item => {
                item.style.animation = 'pulse 2s infinite';
            });
        }

        // Aplicar estilos CSS para la animación
        const style = document.createElement('style');
        style.textContent = `
            @keyframes pulse {
                0% { transform: scale(1); }
                50% { transform: scale(1.02); }
                100% { transform: scale(1); }
            }
        `;
        document.head.appendChild(style);

        // Ejecutar celebración después de cargar la página
        setTimeout(celebrateTopThree, 1000);
    </script>
</body>
</html>