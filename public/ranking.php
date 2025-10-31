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

// Obtener ranking de usuarios (top 20)
$ranking_stmt = $pdo->prepare("
    SELECT u.username, u.avatar_url, COALESCE(SUM(up.points), 0) as total_points, COUNT(DISTINCT ub.badge_id) as badges_count
    FROM users u
    LEFT JOIN user_points up ON u.id = up.user_id
    LEFT JOIN user_badges ub ON u.id = ub.user_id
    GROUP BY u.id, u.username, u.avatar_url
    ORDER BY total_points DESC
    LIMIT 20
");
$ranking_stmt->execute();
$user_ranking = $ranking_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ranking de Usuarios - TaskFlow</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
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
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--gray-0);
            color: #333;
            margin: 0;
            padding: 0;
        }
        .container {
            max-width: 700px;
            margin: 40px auto;
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.10);
            padding: 32px 24px;
        }
        h1 {
            color: var(--primary);
            text-align: center;
            margin-bottom: 32px;
        }
        .ranking-list {
            list-style: none;
            padding: 0;
        }
        .ranking-item {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 18px 8px;
            background: var(--gray-0);
            border-radius: 12px;
            margin-bottom: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            transition: box-shadow 0.3s;
        }
        .ranking-item:hover {
            box-shadow: 0 4px 16px rgba(79,70,229,0.10);
        }
        .rank-position {
            background: var(--primary);
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1em;
        }
        .rank-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.1em;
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
            color: var(--gray-2);
        }
        .rank-badges {
            font-size: 0.93em;
            color: var(--warning);
            margin-left: 8px;
        }
        @media (max-width: 600px) {
            .container { padding: 12px 2px; }
            .ranking-item { flex-direction: column; align-items: flex-start; gap: 8px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Ranking de Usuarios</h1>
        <ul class="ranking-list">
            <?php foreach($user_ranking as $index => $rank): ?>
                <li class="ranking-item">
                    <div class="rank-position"> <?= $index + 1 ?> </div>
                    <div class="rank-avatar"> <?= strtoupper(substr($rank['username'], 0, 2)) ?> </div>
                    <div class="rank-info">
                        <div class="rank-name"> <?= htmlspecialchars($rank['username']) ?> </div>
                        <div class="rank-points"> <?= $rank['total_points'] ?> puntos <span class="rank-badges"><i class="fas fa-trophy"></i> <?= $rank['badges_count'] ?></span></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</body>
</html>
