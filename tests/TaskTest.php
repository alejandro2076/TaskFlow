<?php
// tests/TaskTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/email.php';
require_once __DIR__ . '/TestUtils.php';

class TaskTest extends TestCase {
    private $pdo;
    private $testUserId;
    private $testProjectId;

    protected function setUp(): void {
        $this->pdo = get_test_pdo(); // Debe devolver PDO a una BD de test
        // Crear usuario de test
        $this->pdo->exec("INSERT INTO users (username, email, password, role_id) VALUES ('testuser', 'test@local', '123', 3)");
        $this->testUserId = $this->pdo->lastInsertId();
        // Crear proyecto de test
        $this->pdo->exec("INSERT INTO projects (workspace_id, name, description, leader_id) VALUES (1, 'Test Project', 'Desc', {$this->testUserId})");
        $this->testProjectId = $this->pdo->lastInsertId();
    }

    public function testCreateTaskValid() {
        $stmt = $this->pdo->prepare('INSERT INTO tasks (project_id, title, description, priority, status, deadline) VALUES (?, ?, ?, ?, ?, ?)');
        $ok = $stmt->execute([
            $this->testProjectId,
            'Tarea test',
            'Descripción',
            'Media',
            'Pendiente',
            date('Y-m-d')
        ]);
        $this->assertTrue($ok);
        $taskId = $this->pdo->lastInsertId();
        // Asignar usuario
        $this->pdo->prepare('INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)')->execute([$taskId, $this->testUserId]);
        // Notificar
        $notified = notify_users($this->pdo, [$this->testUserId], 'Test notificación');
        $this->assertNull($notified); // La función no retorna nada
    }

    public function testCreateTaskInvalid() {
        $this->expectException(PDOException::class);
        $stmt = $this->pdo->prepare('INSERT INTO tasks (project_id, title, description, priority, status, deadline) VALUES (?, ?, ?, ?, ?, ?)');
        // Falta título
        $stmt->execute([$this->testProjectId, '', 'Desc', 'Media', 'Pendiente', date('Y-m-d')]);
    }
}
