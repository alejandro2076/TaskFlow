<?php
// tests/ProjectTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/TestUtils.php';

class ProjectTest extends TestCase {
    private $pdo;
    private $testUserId;
    private $testWorkspaceId;

    protected function setUp(): void {
        $this->pdo = get_test_pdo(); // Debe devolver PDO a una BD de test
        // Crear usuario de test
        $this->pdo->exec("INSERT INTO users (username, email, password, role_id) VALUES ('projuser', 'proj@local', '123', 2)");
        $this->testUserId = $this->pdo->lastInsertId();
        // Crear workspace de test
        $this->pdo->exec("INSERT INTO workspaces (name, description, owner_id) VALUES ('WS Test', 'Desc', {$this->testUserId})");
        $this->testWorkspaceId = $this->pdo->lastInsertId();
    }

    public function testCreateProjectValid() {
        $stmt = $this->pdo->prepare('INSERT INTO projects (workspace_id, name, description, leader_id) VALUES (?, ?, ?, ?)');
        $ok = $stmt->execute([
            $this->testWorkspaceId,
            'Proyecto test',
            'Descripción',
            $this->testUserId
        ]);
        $this->assertTrue($ok);
    }

    public function testCreateProjectInvalid() {
        $this->expectException(PDOException::class);
        $stmt = $this->pdo->prepare('INSERT INTO projects (workspace_id, name, description, leader_id) VALUES (?, ?, ?, ?)');
        // Falta nombre
        $stmt->execute([$this->testWorkspaceId, '', 'Desc', $this->testUserId]);
    }
}
