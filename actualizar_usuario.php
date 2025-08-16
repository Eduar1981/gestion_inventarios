<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require 'pdo.php';
    session_start();

    $rolSesion = $_SESSION['rol'] ?? '';

    // 1) ID obligatorio
    $contador_usuarios = filter_input(INPUT_POST, 'codigo', FILTER_VALIDATE_INT);
    if (!$contador_usuarios) {
        $_SESSION['error'] = 'ID inválido.';
        header('Location: ver_usuarios.php'); exit();
    }

    // 2) Capturar campos (pueden venir vacíos)
    $nombre          = filter_input(INPUT_POST, 'nombre', FILTER_UNSAFE_RAW);        // evita SANITIZE_STRING (deprecado)
    $apellido        = filter_input(INPUT_POST, 'apellido', FILTER_UNSAFE_RAW);
    $fecha_nacimiento= filter_input(INPUT_POST, 'fecha_nacimiento', FILTER_UNSAFE_RAW);
    $tipo_doc        = filter_input(INPUT_POST, 'tipo_documento', FILTER_UNSAFE_RAW);
    $documento       = filter_input(INPUT_POST, 'documento', FILTER_UNSAFE_RAW);
    $correo          = filter_input(INPUT_POST, 'correo', FILTER_UNSAFE_RAW);
    $celular         = filter_input(INPUT_POST, 'celular', FILTER_UNSAFE_RAW);
    $ciudad          = filter_input(INPUT_POST, 'ciudad', FILTER_UNSAFE_RAW);
    $direccion       = filter_input(INPUT_POST, 'direccion', FILTER_UNSAFE_RAW);
    $rol             = filter_input(INPUT_POST, 'rol', FILTER_UNSAFE_RAW);

    // 3) Validar solo lo que venga con valor (no obligamos todos)
    $updates = [];
    $params  = [':id' => $contador_usuarios];

    // helper
    $add = function(string $campoSQL, $valor) use (&$updates, &$params) {
        if ($valor !== null && $valor !== '') {
            $updates[] = "`$campoSQL` = :$campoSQL";
            $params[":$campoSQL"] = $valor;
        }
    };

    // correo: si viene, validar formato
    if ($correo !== null && $correo !== '') {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Correo inválido.';
            header('Location: editar_usuario.php?contador_usuarios='.$contador_usuarios); exit();
        }
    }

    // regla de seguridad: solo superadmin_1 puede asignar superadmin_1
    if ($rol === 'superadmin_1' && $rolSesion !== 'superadmin_1') {
        $_SESSION['error'] = 'No puedes asignar el rol superadmin_1.';
        header('Location: editar_usuario.php?contador_usuarios='.$contador_usuarios); exit();
    }

    // Construcción dinámica
    $add('nombre',           $nombre);
    $add('apellido',         $apellido);
    $add('fecha_nacimiento', $fecha_nacimiento);
    $add('tipo_doc',         $tipo_doc);
    $add('documento',        $documento);
    $add('correo',           $correo);
    $add('celular',          $celular);
    $add('ciudad',           $ciudad);
    $add('direccion',        $direccion);
    $add('rol',              $rol);

    if (empty($updates)) {
        $_SESSION['mensaje'] = 'No hubo cambios para actualizar.';
        header('Location: ver_usuarios.php'); exit();
    }

    $sql = "UPDATE usuarios SET ".implode(', ', $updates)." WHERE contador_usuarios = :id";
    $stmt = $pdo->prepare($sql);

    if ($stmt->execute($params)) {
        $_SESSION['success_message'] = 'Usuario actualizado correctamente.';
        header('Location: ver_usuarios.php'); exit();
    } else {
        $_SESSION['error'] = 'Error al actualizar.';
        header('Location: editar_usuario.php?contador_usuarios='.$contador_usuarios); exit();
    }
}
