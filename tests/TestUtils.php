<?php
// tests/TestUtils.php
/**
 * Devuelve una instancia PDO para pruebas, usando SQLite en memoria.
 * Carga el esquema desde config/schema.sql.
 */
function get_test_pdo() {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $schema = file_get_contents(__DIR__ . '/../config/schema.sql');
    $pdo->exec($schema);
    return $pdo;
}
