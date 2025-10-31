<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/email.php';

class NotificationTest extends TestCase
{
    private $pdo;

    protected function setUp(): void
    {
        $this->pdo = require __DIR__ . '/../src/db.php';
        // Limpiar notificaciones de test
        $this->pdo->exec('DELETE FROM notifications WHERE message LIKE "[TEST]%"');
    }

    public function testNotifyUsersInsertsNotifications()
    {
        $userId = 1; // Asegúrate de que exista este usuario en tu base de datos de test
        $message = '[TEST] Notificación de prueba';
        notify_users($this->pdo, [$userId], $message);
        $stmt = $this->pdo->prepare('SELECT * FROM notifications WHERE user_id=? AND message=?');
        $stmt->execute([$userId, $message]);
        $notif = $stmt->fetch();
        $this->assertNotFalse($notif, 'La notificación debe existir en la base de datos');
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('DELETE FROM notifications WHERE message LIKE "[TEST]%"');
    }
}
