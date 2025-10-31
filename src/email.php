<?php
// src/email.php
// Configuración y función para enviar correos de notificación
// Usa PHPMailer si está instalado via Composer, si no, hace fallback a mail().

// Intentar cargar autoload de Composer si está disponible
$autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

// Leer configuración desde variables de entorno (recomendado)
$EMAIL_FROM = getenv('EMAIL_FROM') ?: 'no-reply@taskflow.local';
$EMAIL_FROM_NAME = getenv('EMAIL_FROM_NAME') ?: 'TaskFlow';
$SMTP_HOST = getenv('SMTP_HOST') ?: '';
$SMTP_PORT = getenv('SMTP_PORT') ?: 587;
$SMTP_USER = getenv('SMTP_USER') ?: '';
$SMTP_PASS = getenv('SMTP_PASS') ?: '';
$SMTP_SECURE = getenv('SMTP_SECURE') ?: 'tls'; // 'tls'|'ssl'|''

/**
 * Enviar notificación por correo.
 * Retorna true si se envió correctamente, false en caso contrario.
 */
function send_email_notification($to, $subject, $body) {
    global $EMAIL_FROM, $EMAIL_FROM_NAME, $SMTP_HOST, $SMTP_PORT, $SMTP_USER, $SMTP_PASS, $SMTP_SECURE;

    $htmlBody = render_email_template($subject, nl2br(htmlspecialchars($body)));
    $logPath = __DIR__ . '/../logs/email_errors.log';

    // Usar PHPMailer si está disponible
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            // Solo configurar SMTP si se han proporcionado credenciales/host
            if (!empty($SMTP_HOST)) {
                $mail->Host = $SMTP_HOST;
                $mail->SMTPAuth = !empty($SMTP_USER);
                if (!empty($SMTP_USER)) {
                    $mail->Username = $SMTP_USER;
                    $mail->Password = $SMTP_PASS;
                }
                if (!empty($SMTP_SECURE)) {
                    if (strtolower($SMTP_SECURE) === 'ssl') {
                        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                    } else {
                        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    }
                }
                $mail->Port = (int)$SMTP_PORT;
            } else {
                // No SMTP configurado -> intentar envío por la función mail() interna de PHPMailer
                $mail->isMail();
            }

            $mail->setFrom($EMAIL_FROM, $EMAIL_FROM_NAME);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $body;

            $mail->send();
            return true;
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            file_put_contents($logPath, date('c') . " PHPMailer: " . $e->getMessage() . "\n", FILE_APPEND);
            return false;
        } catch (\Exception $e) {
            file_put_contents($logPath, date('c') . " Exception: " . $e->getMessage() . "\n", FILE_APPEND);
            return false;
        }
    }

    // Fallback simple a mail()
    $headers = "From: " . $EMAIL_FROM_NAME . " <" . $EMAIL_FROM . ">\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    try {
        $ok = mail($to, $subject, $htmlBody, $headers);
        if (!$ok) {
            file_put_contents($logPath, date('c') . " mail(): fallo al enviar a $to\n", FILE_APPEND);
        }
        return $ok;
    } catch (\Throwable $e) {
        file_put_contents($logPath, date('c') . " mail() Exception: " . $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}

/**
 * Cargar plantilla HTML para emails y reemplazar variables.
 */
function render_email_template($subject, $body) {
    $template_path = __DIR__ . '/email_template.html';
    if (file_exists($template_path)) {
        $template = file_get_contents($template_path);
        $template = str_replace(['{{subject}}', '{{body}}'], [htmlspecialchars($subject), $body], $template);
        return $template;
    }
    // Fallback: solo body plano
    return nl2br(htmlspecialchars($body));
}
