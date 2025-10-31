<?php
function getUserRole() {
    return $_SESSION['role'] ?? 'estudiante';
}

function isProfessor() {
    return in_array(getUserRole(), ['profesor', 'administrador']);
}

function isStudent() {
    return getUserRole() === 'estudiante';
}

function isAdmin() {
    return getUserRole() === 'administrador';
}

function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function requireProfessor() {
    requireAuth();
    if (!isProfessor()) {
        header('Location: dashboard.php');
        exit;
    }
}

function requireAdmin() {
    requireAuth();
    if (!isAdmin()) {
        header('Location: dashboard.php');
        exit;
    }
}

function canEditProject($project_id, $pdo) {
    if (isAdmin()) return true;
    
    $user_id = $_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT created_by FROM projects WHERE id = ?");
    $stmt->execute([$project_id]);
    $project = $stmt->fetch();
    
    return $project && ($project['created_by'] == $user_id || isProfessor());
}

function requireAdmin() {
    requireAuth();
    if (!isAdmin()) {
        header('Location: dashboard.php');
        exit;
    }
}