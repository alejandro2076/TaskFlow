-- Migración para soporte de 2FA (autenticación en dos factores)
ALTER TABLE users
ADD COLUMN twofa_secret VARCHAR(32) DEFAULT NULL,
ADD COLUMN twofa_enabled TINYINT(1) DEFAULT 0;
