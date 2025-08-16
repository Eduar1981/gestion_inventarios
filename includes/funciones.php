<?php
// includes/funciones.php
function registrarAuditoria($pdo, $tabla, $accion, $idRegistro, array $antes = [], array $despues = []) {
    if (session_status() === PHP_SESSION_NONE) session_start();

    $usuario = $_SESSION['nombre'] ?? ($_SESSION['usuario'] ?? 'desconocido');
    $rol     = $_SESSION['rol'] ?? 'desconocido';
    $ip      = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua      = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // Si es INSERT/DELETE guardamos todo el snapshot en un solo registro
    if ($accion === 'INSERT') {
        $sql = "INSERT INTO auditoria (usuario, rol, tabla_afectada, campo_modificado, valor_anterior, valor_nuevo, fecha_cambio, accion, id_registro, ip, user_agent)
                VALUES (?, ?, ?, 'SNAPSHOT', NULL, ?, NOW(), 'INSERT', ?, ?, ?)";
        $pdo->prepare($sql)->execute([$usuario, $rol, $tabla, json_encode($despues, JSON_UNESCAPED_UNICODE), $idRegistro, $ip, $ua]);
        return;
    }
    if ($accion === 'DELETE') {
        $sql = "INSERT INTO auditoria (usuario, rol, tabla_afectada, campo_modificado, valor_anterior, valor_nuevo, fecha_cambio, accion, id_registro, ip, user_agent)
                VALUES (?, ?, ?, 'SNAPSHOT', ?, NULL, NOW(), 'DELETE', ?, ?, ?)";
        $pdo->prepare($sql)->execute([$usuario, $rol, $tabla, json_encode($antes, JSON_UNESCAPED_UNICODE), $idRegistro, $ip, $ua]);
        return;
    }

    // UPDATE: registrar solo campos que cambiaron
    $cambios = array();
    foreach ($despues as $campo => $nuevo) {
        if (!array_key_exists($campo, $antes)) continue;
        $viejo = $antes[$campo];

        // Comparación flexible (null, tipos y trims)
        $v = is_string($viejo) ? trim((string)$viejo) : $viejo;
        $n = is_string($nuevo) ? trim((string)$nuevo) : $nuevo;

        if ($v !== $n) {
            $cambios[$campo] = ['antes' => $viejo, 'despues' => $nuevo];
        }
    }

    if (!$cambios) return; // Nada cambió

    $sql = "INSERT INTO auditoria (usuario, rol, tabla_afectada, campo_modificado, valor_anterior, valor_nuevo, fecha_cambio, accion, id_registro, ip, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), 'UPDATE', ?, ?, ?)";
    $stmt = $pdo->prepare($sql);

    foreach ($cambios as $campo => $vals) {
        $stmt->execute([
            $usuario, $rol, $tabla, $campo,
            (is_array($vals['antes']) || is_object($vals['antes'])) ? json_encode($vals['antes'], JSON_UNESCAPED_UNICODE) : (string)$vals['antes'],
            (is_array($vals['despues']) || is_object($vals['despues'])) ? json_encode($vals['despues'], JSON_UNESCAPED_UNICODE) : (string)$vals['despues'],
            $idRegistro, $ip, $ua
        ]);
    }
}
