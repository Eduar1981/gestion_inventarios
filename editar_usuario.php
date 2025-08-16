<?php
// Backend de editar_usuario.php
require 'pdo.php';
session_start();
date_default_timezone_set('America/Bogota');

// 1) Permisos de acceso a esta pantalla
$permitidos = ['superadmin', 'superadmin_1', 'administrador'];
$rolSesion = $_SESSION['rol'] ?? '';
if (!in_array($rolSesion, $permitidos, true)) {
    $_SESSION['error'] = 'No tienes permisos para editar usuarios.';
    header('Location: ver_usuarios.php');
    exit();
}

// 2) Validar parámetro requerido
if (!isset($_GET['contador_usuarios'])) {
    $_SESSION['error'] = 'No se ha especificado el usuario a actualizar.';
    header('Location: ver_usuarios.php');
    exit();
}
$contador_usuarios = (int)$_GET['contador_usuarios'];

// 3) Consultar datos del usuario a editar
$stmt = $pdo->prepare("
    SELECT contador_usuarios, tipo_doc, documento, nombre, apellido,
           fecha_nacimiento, celular, ciudad, direccion, rol, correo
    FROM usuarios
    WHERE contador_usuarios = :id AND estado = 'activo'
");
$stmt->execute([':id' => $contador_usuarios]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    $_SESSION['error'] = 'No se encontró el usuario.';
    header('Location: ver_usuarios.php');
    exit();
}

// 4) Regla fuerte: SOLO superadmin_1 puede editar a un usuario superadmin_1
if ($usuario['rol'] === 'superadmin_1' && $rolSesion !== 'superadmin_1') {
    $_SESSION['error'] = 'No puedes editar a un usuario superadmin_1.';
    header('Location: ver_usuarios.php');
    exit();
}

// 5) Definir roles para el select (la vista usará $roles / $rolSesion)
$roles = [
    'superadmin_1'  => 'Superadmin_1',
    'superadmin'    => 'Superadmin',
    'administrador' => 'Administrador',
    'almacenista'   => 'Almacenista',
    'vendedor'      => 'Vendedor',
];

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualizar usuario</title>
    <link href="https://cdn.lineicons.com/4.0/lineicons.css" rel="stylesheet">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style/css/editar_usuario.css">
    <script src="js/menu.js"></script>
    <link rel="stylesheet" href="style/css/menu.css">
</head>
<body>
<aside class="aside active" id="aside">
        <div class="head">
            <div class="profile">
                <img src="style/images/logo_gestion.png" alt="Gestión de Inventario - Logo">
                <p id="logo-name">Pilidev</p>   
            </div>
            <i class='bx bx-menu' id="menu"></i>
        </div>
        <div class="options">
            <a id="" href="ver_ventas.php">
                <div>
                    <i class='bx bx-receipt'></i>
                    <span class="option">Ventas</span>
                </div>
            </a>

            <a id="" href="ver_productos.php">
                <div>
                    <i class='bx bx-package'></i>
                    <span class="option">Productos</span>
                </div>
            </a>

            <a id="" href="ver_categorias.php">
                <div>
                    <i class='bx bx-category-alt'></i>
                    <span class="option">Categorias</span>
                </div>
            </a>

            <a id="" href="ver_clientes.php">
                <div>
                    <i class='bx bx-group'></i>
                    <span class="option">Clientes</span>
                </div>
            </a>
            
            <?php if ($_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_usuarios.php">
                    <div>
                        <i class='bx bx-user'></i>
                        <span class="option">Usuarios</span>
                    </div>
                </a>
            <?php endif; ?>

            <a class="links" href="logout.php">
                <div>
                    <i class='bx bx-log-out'></i>
                    <span class="option">Cerrar sesión</span>
                </div>
            </a>
        </div>     
    </aside>

    <main id="inicio">
        <section id="barra">
            <div id="atras">
                <a href="ver_usuarios.php">
                    <i class="lni lni-arrow-left"></i>
                </a>
                <h4>ACTUALIZAR DATOS DEL USUARIO</h4>
            </div>
        </section>
        <section id="datos">
            <form action="actualizar_usuario.php" method="POST" id="info_registro">
                
                <input type="hidden" name="codigo" value="<?= htmlspecialchars($usuario['contador_usuarios']) ?>">

                <div id="section_1" class="contenedores">
                    <div class="dato_user">
                        <div id="nombre" class="campos">
                            <p class="letras">Nombre</p>
                            <i class="lni lni-user"></i>
                            <input type="text" name="nombre" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" value="<?= htmlspecialchars($usuario['nombre']) ?>" autofocus="" tabindex="1">
                        </div>
                        <div id="apellido" class="campos">
                            <p class="letras">Apellido</p>
                            <input type="text" name="apellido" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" value="<?= htmlspecialchars($usuario['apellido']) ?>" tabindex="2">
                        </div>
                    </div>

                    <div class="dato_user">
                         <div id="num_doc" class="campos">
                            <label for="tipo_documento" class="letras">Tipo de documento</label>
                            <select name="tipo_documento" id="tipo_documento" class="campo_select" tabindex="3">
                                <option value="estatus de proteccion temporal (PPT)" <?php if ($usuario['tipo_doc'] == 'estatus de proteccion temporal (PPT)') echo 'selected'; ?>>Estatus de Proteccion Temporal (PPT)</option>
                                <option value="cedula de ciudadania" <?php if($usuario['tipo_doc'] == 'cedula de ciudadania') echo 'selected'; ?>>Cedula de ciudadania</option>
                                <option value="cedula de extranjeria" <?php if ($usuario['tipo_doc'] == 'cedula de extranjeria') echo 'selected'; ?>>Cedula de extranjeria</option>
                                <option value="pasaporte" <?php if ($usuario['tipo_doc'] == 'pasaporte') echo 'selected'; ?>>Pasaporte</option>
                                <option value="tarjeta de identidad" <?php if ($usuario['tipo_doc'] == 'tarjeta de identidad') echo 'selected'; ?>>Tarjeta de Identidad</option>
                            </select>
                        </div>
                        
                        <div id="num_doc" class="campos">
                            <p class="letras">Número de documento</p>
                            <i class="lni lni-postcard"></i>
                            <input type="text" name="documento" pattern="[0-9]{6,12}" maxlength="12" minlength="6" autocomplete="off" value="<?= htmlspecialchars($usuario['documento']) ?>" tabindex="3">
                        </div>
                    </div>

                    <div class="dato_user">
                        <div id="" class="campos">
                            <p class="letras">Ciudad</p>
                            <input type="text" name="ciudad" maxlength="50" minlength="3" pattern="[a-zA-Z ]{3,50}" value="<?= htmlspecialchars($usuario['ciudad']) ?>" >
                        </div>
                        <div id="" class="campos">
                            <p class="letras">Dirección</p>
                            <i class='bx bxs-map'></i>
                            <input type="text" name="direccion" maxlength="50" minlength="7" pattern="[a-zA-Z0-9#°\- ]{7,50}" value="<?= htmlspecialchars($usuario['direccion']) ?>" >
                        </div>
                    
                    </div>
                    <div class="dato_user">

                        <!-- <div id="rol" class="campos">
                            <p class="letras">Rol</p>
                            <i class="lni lni-users"></i>
                            <select name="rol" id="" tabindex="6">
                                <option value="">Selecciona tu rol</option>
                                <option value="administrador" <?php if ($usuario['rol'] == 'administrador') echo 'selected'; ?>>Administrador</option>
                                <option value="almacenista" <?php if ($usuario['rol'] == 'almacenista') echo 'selected'; ?>>Almacenista</option>
                                <option value="vendedor" <?php if ($usuario['rol'] == 'vendedor') echo 'selected'; ?>>Vendedor</option>
                            </select>
                        </div> -->

                        <div id="rol" class="campos">
                            <p class="letras">Rol</p>
                            <i class="lni lni-users"></i>

                            <?php if ($usuario['rol'] === 'superadmin_1' && $rolSesion !== 'superadmin_1'): ?>
                                <div class="campo_readonly">Superadmin_1 (no editable por tu rol)</div>
                                <input type="hidden" name="rol" value="superadmin_1">
                            <?php else: ?>
                                <?php
                                $rolesParaMostrar = $roles;
                                if ($rolSesion !== 'superadmin_1') {
                                    unset($rolesParaMostrar['superadmin_1']);
                                }
                                ?>
                                <select name="rol" tabindex="6">
                                <option value="">Selecciona tu rol</option>
                                <?php foreach ($rolesParaMostrar as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= $usuario['rol'] === $value ? 'selected' : '' ?>>
                                    <?= $label ?>
                                    </option>
                                <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>

                        <div id="fecha_nac" class="campos">
                            <p class="letras">Fecha de nacimiento</p>
                            <input type="date" name="fecha_nacimiento" value="<?= htmlspecialchars($usuario['fecha_nacimiento']) ?>" tabindex="3">
                        </div>
                        

                    </div>

                    <div class="dato_user">

                        <div id="num_ficha" class="campos">
                            <p class="letras">Celular</p>
                            <i class='bx bx-phone'></i>
                            <input type="tel" id="campo_ficha" name="celular" maxlength="10" minlength="10" pattern="[0-9]{10}" value="<?= htmlspecialchars($usuario['celular']) ?>" tabindex="5">
                        </div>
                        
                        <div id="" class="campos">
                            <p class="letras">Correo</p>
                            <i class="lni lni-envelope"></i>
                            <input type="email" name="correo" inputmode="email" maxlength="56" value="<?= htmlspecialchars($usuario['correo']) ?>" tabindex="4">
                        </div>

                    </div>
            
                        <div id="section_3">
                            <button type="submit" class="btn_actualizar">Actualizar</button>
                        </div>
                            
                </div>
                    
                    
            </form>

        </section>
        
    </main>
</body>
</html>