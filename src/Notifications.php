<?php

function mailStorageDirectory(): string {
    return getenv('AYUKI_STORAGE_DIR') ?: sys_get_temp_dir() . '/ayuki-' . substr(hash('sha256', AYUKI_ROOT . DIRECTORY_SEPARATOR . 'aplicacion'), 0, 16);
}

function sendCustomerNotificationEmail(string $toEmail, string $subject, string $bodyText): bool {
    $toEmail = strtolower(trim($toEmail));
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) return false;
    $settings = getRestaurantSettings();
    $fromEmail = !empty($settings['public_email']) && filter_var($settings['public_email'], FILTER_VALIDATE_EMAIL)
        ? $settings['public_email']
        : 'notificaciones@ayuki.local';
    $headers = "From: " . ($settings['restaurant_name'] ?: REST_NAME) . " <{$fromEmail}>\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";
    $sent = false;
    if (function_exists('mail') && trim((string)ini_get('SMTP')) !== '') {
        $sent = @mail($toEmail, $subject, $bodyText, $headers);
    }
    // Solo metadatos en un directorio FUERA del webroot. Nunca se guarda el cuerpo del mensaje.
    $logDir = mailStorageDirectory();
    if (!is_dir($logDir)) @mkdir($logDir, 0750, true);
    $entry = sprintf(
        "[%s] TO_HASH: %s | SUBJECT_LEN: %d | ACCEPTED: %s\n",
        date('Y-m-d H:i:s'),
        substr(hash('sha256', $toEmail), 0, 16),
        strlen($subject),
        $sent ? 'yes' : 'no'
    );
    @file_put_contents($logDir . '/mail_events.log', $entry, FILE_APPEND);
    // true solo si el MTA aceptó el mensaje. Un fallo no debe revertir el pedido/reserva.
    return $sent;
}
