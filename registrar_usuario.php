<?php
require 'pdo.php';
session_start();
date_default_timezone_set('America/Bogota');

// Mensajes (para mostrarlos en el HTML si corresponde)
$error_message   = $_SESSION['error_message']   ?? '';
$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['error_message'], $_SESSION['success_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // === Recoger datos del formulario (coherente con tu HTML) ===
        // OJO: usar el nombre correcto del select: tipo_doc
        $tipo_documento = $_POST['tipo_doc'] ?? $_POST['tipo_documento'] ?? '';
        $nombre         = trim($_POST['nombre']       ?? '');
        $apellido       = trim($_POST['apellido']     ?? '');
        $fecha_nacimiento = $_POST['fecha_nacimiento'] ?? '';
        $movil          = trim($_POST['celular']      ?? '');
        $documento      = trim($_POST['documento']    ?? '');
        $correo         = trim($_POST['correo']       ?? '');
        $ciudad         = trim($_POST['ciudad']       ?? '');
        $direccion      = trim($_POST['direccion']    ?? '');
        $contrasena     = (string)($_POST['contra']   ?? '');
        
        $rol            = trim($_POST['rol'] ?? ''); // Asegúrate de que el rol sea un campo del formulario

        $documento_operador = $_SESSION['documento'] ?? $documento; 

        $fecha_registro = date('Y-m-d H:i:s');

        // === Validaciones básicas ===
        $errores = [];
        if ($tipo_documento === '' || $documento === '' || $nombre === '' || $apellido === '') {
            $errores[] = 'Faltan datos obligatorios (tipo documento, documento, nombre, apellido).';
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'Correo inválido.';
        }
        if (strlen($contrasena) < 5) {
            $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
        }

        // Fecha de nacimiento
        if ($fecha_nacimiento === '' || $fecha_nacimiento === null) {
            $errores[] = 'La fecha de nacimiento es obligatoria.';
        } else {
            $fn = DateTime::createFromFormat('Y-m-d', $fecha_nacimiento);
            $errs = DateTime::getLastErrors();
            if (!$fn || $errs['warning_count'] > 0 || $errs['error_count'] > 0) {
                $errores[] = 'Fecha de nacimiento inválida.';
            } else {
                $edad = $fn->diff(new DateTime('today'))->y;
                if ($edad < 14) {
                    $errores[] = 'Debes ser mayor o igual de 14 años para poder registrarte';
                }
                $fecha_nacimiento = $fn->format('Y-m-d'); // normalizar
            }
        }

        if ($errores) {
            $_SESSION['error_message'] = implode(' ', $errores);
            if (!headers_sent()) { header('Location: registrar_usuario.php'); }
            exit;
        }

        // === ¿Usuario ya existe? (con paréntesis correctos) ===
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM usuarios 
            WHERE (documento = ? OR correo = ?) AND estado = 'activo'
        ");
        $stmt->execute([$documento, $correo]);
        $user_exists = (int)$stmt->fetchColumn();

        if ($user_exists > 0) {
            $_SESSION['error_message'] = 'Usuario ya está registrado.';
            if (!headers_sent()) { header('Location: registrar_usuario.php'); }
            exit;
        }

        // === Hash de la contraseña e INSERT ===
        $password_hash = password_hash($contrasena, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare("
            INSERT INTO usuarios(
                tipo_doc, documento, nombre, apellido, fecha_nacimiento,
                celular, ciudad, direccion, rol, correo, contra, documento_operador, tiempo_registro, estado
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ok = $stmt->execute([
            $tipo_documento, $documento, $nombre, $apellido,
            $fecha_nacimiento, $movil, $ciudad, $direccion,
            $rol, strtolower($correo), $password_hash, $documento_operador, $fecha_registro, 'activo'
        ]);

        if ($ok) {
            $_SESSION['success_message'] = 'Usuario registrado con éxito.';
            if (!headers_sent()) { header('Location: ver_usuarios.php'); }
            exit;
        }

        $_SESSION['error_message'] = 'Error al registrar el usuario. Inténtalo de nuevo.';
        if (!headers_sent()) { header('Location: registrar_usuario.php'); }
        exit;

    } catch (Throwable $e) {
        error_log("Error registrar_usuario: ".$e->getMessage());
        $_SESSION['error_message'] = "Error al registrar: ".$e->getMessage();
        if (!headers_sent()) { header('Location: registrar_usuario.php'); }
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.lineicons.com/5.0/lineicons.css" rel="stylesheet">
    <!-- <link href="https://cdn.lineicons.com/4.0/lineicons.css" rel="stylesheet"> -->
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel="stylesheet">
    <script src="js/menu.js"></script>
    <link rel="stylesheet" href="style/css/menu.css">
    <link rel="stylesheet" href="style/css/registrar_usuario.css">
    <title>Registro</title>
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
            <a id="" href="ver_ventas.php" class="tooltip" data-tooltip="Ventas">
                <div>
                    <i class='bx bx-receipt'></i>
                    <span class="option">Ventas</span>
                </div>
            </a>

            <a id="" href="ver_productos.php" class="tooltip" data-tooltip="Productos">
                <div>
                    <i class='bx bx-package'></i>
                    <span class="option">Productos</span>
                </div>
            </a>

            <a id="" href="ver_categorias.php" class="tooltip" data-tooltip="Categorias">
                <div>
                    <i class='bx bx-category-alt'></i>
                    <span class="option">Categorias</span>
                </div>
            </a>

            <a id="" href="ver_clientes.php" class="tooltip" data-tooltip="Clientes">
                <div>
                    <i class='bx bx-group'></i>
                    <span class="option">Clientes</span>
                </div>
            </a>

           <!--  <?php if ($_SESSION['rol'] === 'superadmin_1' || $_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_creditos.php" class="tooltip" data-tooltip="Creditos">
                    <div>
                        <i class='bx bx-wallet'></i>
                        <span class="option">Creditos</span>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($_SESSION['rol'] === 'superadmin_1' || $_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_abonos.php" class="tooltip" data-tooltip="Abonos">
                    <div>
                        <i class="lni lni-dollar-circle"></i>
                        <span class="option">Abonos</span>
                    </div>
                </a>
            <?php endif; ?> -->

            <?php if ($_SESSION['rol'] === 'superadmin_1' || $_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_compras_proveedores.php" class="tooltip" data-tooltip="Compras">
                    <div>
                        <i class='bx bxs-package'></i>
                        <span class="option">Compras Porveedores</span>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($_SESSION['rol'] === 'superadmin_1' || $_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_proveedores.php" class="tooltip" data-tooltip="Proveedores">
                    <div>
                        <i class='bx bxs-truck'></i>
                        <span class="option">Proveedores</span>
                    </div>
                </a>
            <?php endif; ?>
            
            <?php if ($_SESSION['rol'] === 'superadmin_1' || $_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_usuarios.php" class="tooltip" data-tooltip="Usuarios">
                    <div>
                        <i class='bx bx-user'></i>
                        <span class="option">Usuarios</span>
                    </div>
                </a>
            <?php endif; ?>

            <a class="links tooltip" href="logout.php"  data-tooltip="Cerrar sesión">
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
            </div>
        </section>   
        <!-- Mostrar el mensaje dentro de la sección principal -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger">
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success">
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        
        <section id="datos">
            <h3>REGISTRA UN NUEVO USUARIO</h3>
            <form action="registrar_usuario.php" method="post" id="info_registro">
                
                <div id="section_1" class="contenedores">  
                    <div class="dato_user">
                        <div id="nombre" class="campos">
                            <!-- <p>Nombre</p> -->
                            <i class="lni lni-user"></i>
                            <input type="text" name="nombre" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" placeholder="Nombre (s)" autofocus="" tabindex="1" required>
                        </div>
                        <div id="apellido" class="campos">
                            <!-- <p>Apellido</p> -->
                            <input type="text" name="apellido" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" placeholder="Apellido (s)" tabindex="2" required>
                        </div>

                    </div>
                        
                    <div class="dato_user">
                        <div class="campos">
                            <select name="tipo_documento" id="tipo_documento" class="campo_select" tabindex="3" required>
                                <option value="">Tipo de documento</option>
                                <option value="Cedula de Ciudadania">Cédula de ciudadanía</option>
                                <option value="Cedula de Extranjeria">Cédula de extranjería</option>
                                 <option value="Estatus de Proteccion Temporal">Estatus de protección temporal (PPT)</option>
                                <option value="Pasaporte">Pasaporte</option>
                                <option value="Tarjeta de Identidad">Tarjeta de Indentidad</option>
                               
                            </select>
                        </div>
                        <div id="num_doc" class="campos">
                            <!-- <p>Número de documento</p> -->
                            <i class="lni lni-postcard"></i>
                            <input type="text" name="documento" pattern="[0-9]{6,12}" maxlength="12" minlength="4" autocomplete="off" placeholder="Documento" tabindex="5" required>
                        </div>
                    </div>

                    <div class="dato_user">
                        <div id="ciudad" class="campos">
                            <!-- <p>ciudad</p> -->
                            <input type="text" name="ciudad" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,56}" placeholder="Ciudad" tabindex="5" required>
                        </div>
                        <div id="direccion" class="campos">
                            <i class='bx bxs-map'></i>
                            <input type="text" name="direccion" maxlength="60" minlength="10"
                            pattern="[a-zA-Z0-9#\- ]{10,60}" placeholder="Direccion" tabindex="6" required>
                        </div>

                    </div>

                    <div class="dato_user">
                        <div id="rol" class="campos">
                            <i class="lni lni-users"></i>
                            <select name="rol" id="" tabindex="7" required>
                                <option value="">Selecciona tu rol</option>
                                <option value="superadmin">Super Administrador</option>
                                <option value="administrador">Administrador</option>
                                <option value="almacenista">Almacenista</option>
                                <option value="vendedor">Vendedor</option>
                            </select>
                        </div> 
                    
                    
                        <!-- <div id="fecha_nac" class="campos">
                            <p class="letras">Fecha de nacimiento</p>
                            <input type="date" name="fecha_nacimiento"
                            tabindex="8" required>
                        </div> -->

                        <div id="fecha_nac" class="campos">
                            <p class="letras">Fecha de nacimiento</p>
                            <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" tabindex="8" required>
                            <small id="msg_fecha_nac" style="color:#b2040d; display:none;"></small>
                        </div>

                    </div>
                    <div class="dato_user">
                        <div id="num_movil" class="campos">
                            <!-- <p>Número de celular</p> -->
                            <i class='bx bx-phone'></i>
                            <input type="tel" name="celular" maxlength="10" pattern="[0-9]{10}" autocomplete="off" placeholder="Celular" tabindex="9" required>
                        </div>
                        <div id="correo" class="campos"> 
                            <!-- <p>Correo Electrónico</p> -->
                            <i class="lni lni-envelope"></i>
                            <input type="email" name="correo" inputmode="email" maxlength="56" placeholder="Correo Electronico" tabindex="10" required>
                        </div>                

                    </div>
                    
                    <div class="dato_user">
                        <div id="pssw" class="campos">
                           <input type="password" id="contrasena" name="contra"
                                placeholder="Ingrese su contraseña" required
                                minlength="5" maxlength="10"
                                pattern="^\d{5,10}$"
                                inputmode="numeric"
                                title="La contraseña debe contener solo números y tener entre 5 y 10 dígitos.">

                            <!-- Icono para mostrar/ocultar contraseña -->
                            <i class="bx bx-hide" id="togglePassword" style="cursor: pointer;"></i>
                        </div>
                    </div>
            </div>

            <div id="section_3" class="contenedores">
                <button type="submit" class="btn_registrar">Registrarme</button>      
            </div>
        </form>
    </section>
    </main>

   <script>
document.addEventListener('DOMContentLoaded', () => {
  const input = document.getElementById('fecha_nacimiento');
  const msg   = document.getElementById('msg_fecha_nac');

  // Utilidad
  const fmt = d => {
    const y = d.getFullYear();
    const m = String(d.getMonth()+1).padStart(2,'0');
    const da = String(d.getDate()).padStart(2,'0');
    return `${y}-${m}-${da}`;
  };

  // Límite máximo permitido = hoy - 14 años
  const hoy = new Date(); hoy.setHours(0,0,0,0);
  const limite = new Date(hoy.getFullYear()-14, hoy.getMonth(), hoy.getDate());

  // ✅ Asegura NO tener "min" extraño
  input.removeAttribute('min');
  // (Opcional) un mínimo muy antiguo para que el datepicker permita bajar años
  input.setAttribute('min', '1900-01-01');

  // ✅ Máximo correcto
  input.setAttribute('max', fmt(limite));

  // --- Validación para bloquear menores de 14 (sin perder datos) ---
  function validarEdad() {
    input.setCustomValidity('');
    msg.style.display = 'none';
    msg.textContent = '';

    if (!input.value) return true;

    const fNac = new Date(input.value + 'T00:00:00');
    fNac.setHours(0,0,0,0);

    if (fNac > limite) {
      const texto = 'Debes ser mayor o igual de 14 años para poder registrarte.';
      input.setCustomValidity(texto);
      input.reportValidity();
      msg.textContent = texto;
      msg.style.display = 'inline';
      input.focus();
      return false;
    }
    return true;
  }

  input.addEventListener('input', validarEdad);
  input.addEventListener('change', validarEdad);

  const form = input.closest('form');
  if (form) {
    form.addEventListener('submit', (e) => {
      if (!validarEdad()) e.preventDefault();
    });
  }
});
</script>
    <!-- Script apra darle moviento al ojo de contraseña -->
<script>
    const togglePassword = document.querySelector('#togglePassword');
    const passwordField = document.querySelector('#contrasena');

    togglePassword.addEventListener('click', function () {
        // Alternar el atributo 'type' entre 'password' y 'text'
        const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordField.setAttribute('type', type);
        
        // Alternar el ícono entre mostrar ('bx-show') y ocultar ('bx-hide')
        if (type === 'text') {
            this.classList.remove('bx-hide');
            this.classList.add('bx-show');
        } else {
            this.classList.remove('bx-show');
            this.classList.add('bx-hide');
        }
    });
</script>
</body>
</html>