<?php
use PHPUnit\Framework\TestCase;

class AuthTest extends TestCase {
    public function testPasswordHashAndVerify() {
        $password = 'TestPassword123!';
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->assertTrue(password_verify($password, $hash));
        $this->assertFalse(password_verify('WrongPassword', $hash));
    }
}
