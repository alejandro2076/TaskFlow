<?php
require_once '../config/db.php';
requireAuth();

$user_id = $_SESSION['user_id'];
$user = getCurrentUser();

// Obtener todas las insignias
$badges_stmt = $pdo->prepare("
    SELECT b.*, 
           COUNT(ub.user_id) as users_earned,
           EXISTS(SELECT 1 FROM user_badges WHERE user_id = ? AND badge_id = b.id) as user_has_badge
    FROM badges b
    LEFT JOIN user_badges ub ON b.id = ub.badge_id
    GROUP BY b.id
    ORDER BY b.points_required DESC, b.tasks_required DESC
");
$badges_stmt->execute([$user_id]);
$all_badges = $badges_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener insignias del usuario
$user_badges_stmt = $pdo->prepare("
    SELECT b.*, ub.earned_at 
    FROM badges b
    JOIN user_badges ub ON b.id = ub.badge_id
    WHERE ub.user_id = ?
    ORDER BY ub.earned_at DESC
");
$user_badges_stmt->execute([$user_id]);
$user_badges = $user_badges_stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener estadísticas del usuario para el progreso
$user_stats = getUserStats($user_id);

// Calcular progreso para cada insignia
foreach ($all_badges as &$badge) {
    if ($badge['points_required'] > 0) {
        $badge['progress'] = min(100, ($user_stats['total_points'] / $badge['points_required']) * 100);
        $badge['remaining'] = max(0, $badge['points_required'] - $user_stats['total_points']);
        $badge['progress_type'] = 'points';
    } elseif ($badge['tasks_required'] > 0) {
        $badge['progress'] = min(100, ($user_stats['completed_tasks'] / $badge['tasks_required']) * 100);
        $badge['remaining'] = max(0, $badge['tasks_required'] - $user_stats['completed_tasks']);
        $badge['progress_type'] = 'tasks';
    } else {
        $badge['progress'] = $badge['user_has_badge'] ? 100 : 0;
        $badge['remaining'] = $badge['user_has_badge'] ? 0 : 1;
        $badge['progress_type'] = 'special';
    }
}
unset($badge); // Romper referencia
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Insignias - TaskFlow</title>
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

        .badge-count {
            background: #4f46e5;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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

        /* Pestañas */
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            background: rgba(255, 255, 255, 0.95);
            padding: 10px;
            border-radius: 10px;
            backdrop-filter: blur(10px);
        }

        .tab {
            padding: 12px 24px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #6b7280;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .tab.active {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }

        /* Grid de Insignias */
        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
        }

        .badge-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .badge-card.earned {
            border-left: 5px solid #10b981;
        }

        .badge-card.locked {
            border-left: 5px solid #6b7280;
            opacity: 0.8;
        }

        .badge-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #4f46e5, #7c3aed);
        }

        .badge-card.earned::before {
            background: linear-gradient(90deg, #10b981, #059669);
        }

        .badge-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .badge-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.8em;
            margin-right: 15px;
            flex-shrink: 0;
        }

        .badge-icon.earned {
            background: linear-gradient(135deg, #10b981, #059669);
        }

        .badge-icon.locked {
            background: linear-gradient(135deg, #6b7280, #4b5563);
        }

        .badge-info {
            flex: 1;
        }

        .badge-name {
            font-size: 1.3em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .badge-description {
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 10px;
        }

        .badge-stats {
            display: flex;
            gap: 15px;
            font-size: 0.875em;
            color: #6b7280;
        }

        .badge-stat {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .earned-badge {
            background: #10b981;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            font-weight: 600;
        }

        /* Progreso */
        .progress-section {
            margin-top: 15px;
        }

        .progress-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            font-size: 0.875em;
            color: #6b7280;
        }

        .progress-bar {
            background: #e5e7eb;
            border-radius: 10px;
            height: 8px;
            overflow: hidden;
        }

        .progress-fill {
            background: linear-gradient(90deg, #4f46e5, #7c3aed);
            height: 100%;
            transition: width 0.3s ease;
        }

        .progress-fill.earned {
            background: linear-gradient(90deg, #10b981, #059669);
        }

        .requirement {
            margin-top: 10px;
            padding: 10px;
            background: #f8fafc;
            border-radius: 6px;
            font-size: 0.875em;
            color: #6b7280;
        }

        .requirement i {
            color: #4f46e5;
            margin-right: 5px;
        }

        /* Logros Recientes */
        .recent-badges {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-top: 30px;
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

        .recent-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }

        .recent-badge {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .recent-badge:hover {
            background: #f1f5f9;
            transform: translateY(-2px);
        }

        .recent-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5em;
            margin: 0 auto 10px;
        }

        .recent-name {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .recent-date {
            font-size: 0.75em;
            color: #6b7280;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
            grid-column: 1 / -1;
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

        @media (max-width: 768px) {
            .header-top {
                flex-direction: column;
                gap: 15px;
            }
            
            .controls {
                justify-content: center;
            }
            
            .badges-grid {
                grid-template-columns: 1fr;
            }
            
            .badge-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .badge-icon {
                align-self: center;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .recent-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .recent-grid {
                grid-template-columns: 1fr;
            }
            
            .tabs {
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
                        <h1><i class="fas fa-medal"></i> TaskFlow - Insignias</h1>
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
                <a href="clasificacion.php" class="btn">
                    <i class="fas fa-trophy"></i> Clasificación
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Estadísticas del Usuario -->
        <div class="user-stats">
            <div class="stats-header">
                <div class="stats-title">Tu Progreso de Insignias</div>
                <div class="badge-count">
                    <?= count($user_badges) ?> / <?= count($all_badges ) ?> Obtenidas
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
                    <div class="stat-number"><?= $user_stats['total_projects'] ?></div>
                    <div class="stat-label">Proyectos Creados</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= count($user_badges) ?></div>
                    <div class="stat-label">Insignias Ganadas</div>
                </div>
            </div>
        </div>

        <!-- Pestañas -->
        <div class="tabs">
            <div class="tab active" onclick="showAllBadges()">
                Todas las Insignias
            </div>
            <div class="tab" onclick="showEarnedBadges()">
                Insignias Obtenidas
            </div>
            <div class="tab" onclick="showLockedBadges()">
                Por Desbloquear
            </div>
        </div>

        <!-- Grid de Insignias -->
        <div class="badges-grid" id="badgesContainer">
            <?php foreach($all_badges as $badge): ?>
                <?php
                $is_earned = (bool)$badge['user_has_badge'];
                $card_class = $is_earned ? 'earned' : 'locked';
                $icon_class = $is_earned ? 'earned' : 'locked';
                ?>
                <div class="badge-card <?= $card_class ?>" data-earned="<?= $is_earned ? 'true' : 'false' ?>">
                    <div class="badge-header">
                        <div class="badge-icon <?= $icon_class ?>">
                            <i class="fas fa-<?= $is_earned ? 'trophy' : 'lock' ?>"></i>
                        </div>
                        <div class="badge-info">
                            <div class="badge-name"><?= htmlspecialchars($badge['name']) ?></div>
                            <div class="badge-description">
                                <?= htmlspecialchars($badge['description']) ?>
                            </div>
                            <div class="badge-stats">
                                <div class="badge-stat">
                                    <i class="fas fa-users"></i>
                                    <?= $badge['users_earned'] ?> obtenidas
                                </div>
                                <?php if($is_earned): ?>
                                    <div class="earned-badge">
                                        <i class="fas fa-check"></i> Obtenida
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if(!$is_earned && $badge['progress_type'] != 'special'): ?>
                        <div class="progress-section">
                            <div class="progress-info">
                                <span>Progreso</span>
                                <span><?= number_format($badge['progress'], 1) ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?= $badge['progress'] ?>%"></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="requirement">
                        <i class="fas fa-bullseye"></i>
                        <?php if($badge['points_required'] > 0): ?>
                            Requiere <?= number_format($badge['points_required']) ?> puntos
                            <?php if(!$is_earned): ?>
                                (te faltan <?= number_format($badge['remaining']) ?>)
                            <?php endif; ?>
                        <?php elseif($badge['tasks_required'] > 0): ?>
                            Requiere <?= $badge['tasks_required'] ?> tareas completadas
                            <?php if(!$is_earned): ?>
                                (te faltan <?= $badge['remaining'] ?>)
                            <?php endif; ?>
                        <?php else: ?>
                            Logro especial
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Insignias Recientes -->
        <?php if(!empty($user_badges)): ?>
            <div class="recent-badges">
                <div class="section-header">
                    <div class="section-title">Tus Insignias Obtenidas</div>
                </div>
                <div class="recent-grid">
                    <?php 
                    $recent_badges = array_slice($user_badges, 0, 6);
                    foreach($recent_badges as $badge): 
                    ?>
                        <div class="recent-badge">
                            <div class="recent-icon">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <div class="recent-name"><?= htmlspecialchars($badge['name']) ?></div>
                            <div class="recent-date">
                                <?= date('d/m/Y', strtotime($badge['earned_at'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Filtrado de insignias
        function showAllBadges() {
            document.querySelectorAll('.badge-card').forEach(card => {
                card.style.display = 'block';
            });
            updateActiveTab('all');
        }

        function showEarnedBadges() {
            document.querySelectorAll('.badge-card').forEach(card => {
                if (card.dataset.earned === 'true') {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
            updateActiveTab('earned');
        }

        function showLockedBadges() {
            document.querySelectorAll('.badge-card').forEach(card => {
                if (card.dataset.earned === 'false') {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
            updateActiveTab('locked');
        }

        function updateActiveTab(activeType) {
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            const tabs = document.querySelectorAll('.tab');
            if (activeType === 'all') tabs[0].classList.add('active');
            if (activeType === 'earned') tabs[1].classList.add('active');
            if (activeType === 'locked') tabs[2].classList.add('active');
        }

        // Animación al cargar
        document.addEventListener('DOMContentLoaded', function() {
            const badges = document.querySelectorAll('.badge-card');
            badges.forEach((badge, index) => {
                badge.style.opacity = '0';
                badge.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    badge.style.transition = 'all 0.5s ease';
                    badge.style.opacity = '1';
                    badge.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Efecto de celebración para insignias obtenidas
        const earnedBadges = document.querySelectorAll('.badge-card.earned');
        earnedBadges.forEach(badge => {
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05) rotate(2deg)';
            });
            
            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1) rotate(0deg)';
            });
        });
    </script>
</body>
</html>