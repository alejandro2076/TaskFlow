<?php
// /src/UserHelper.php

/**
 * Obtiene la lista de usuarios con el rol 'Miembro' (Estudiante)
 * para que el Profesor pueda asignarles tareas.
 *
 * @param PDO $pdo Objeto de conexión a la base de datos.
 * @return array Lista de usuarios (id, username).
 */
function get_assignable_users(PDO $pdo): array {
    // role_id = 3 es el rol de Miembro/Estudiante
    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE role_id = 3 ORDER BY username ASC');
    $stmt->execute();
    return $stmt->fetchAll();
}