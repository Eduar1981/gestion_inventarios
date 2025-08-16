<?php
require 'pdo.php';
session_start();
date_default_timezone_set('America/Bogota');

// 🔎 Detectar AJAX
$isAjax = (
  isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
  strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) || isset($_POST['ajax']);

// Si es AJAX, devolvemos JSON
if ($isAjax) header('Content-Type: application/json');

// ✅ Roles permitidos para registrar clientes desde el carrito
$rolesPermitidos = ['superadmin', 'administrador', 'vendedor'];
if (!isset($_SESSION['documento']) || !in_array($_SESSION['rol'], $rolesPermitidos)) {
  if ($isAjax) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'No autorizado']); exit; }
  header('Location: index.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  if ($isAjax) { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Método no permitido']); exit; }
  header('Location: index.php'); exit;
}

// 🧾 Datos (vienen como FormData desde el modal)
$tipo_persona     = trim($_POST['tipo_persona']     ?? '');
$tipo_documento   = trim($_POST['tipo_documento']   ?? '');
$documento        = trim($_POST['documento']        ?? '');
$nombre           = trim($_POST['nombre']           ?? '');
$apellido         = trim($_POST['apellido']         ?? '');
$fecha_nacimiento = trim($_POST['fecha_nacimiento'] ?? '');
$celular          = trim($_POST['celular']          ?? '');
$correo           = trim($_POST['correo']           ?? '');
$ciudad           = trim($_POST['ciudad']           ?? '');        // aquí puedes guardar código DANE
$direccion        = trim($_POST['direccion']        ?? '');
$nom_comercial    = trim($_POST['nom_comercial']    ?? ($nombre.' '.$apellido));
$tributo_id       = $_POST['tributo_id']            ?? null;       // opcional (NULL permitido)

$requeridos = [
  'tipo_persona','tipo_documento','documento','nombre','apellido',
  'fecha_nacimiento','celular','correo','ciudad','direccion','nom_comercial'
];
foreach ($requeridos as $campo) {
  if (empty($$campo)) {
    $msg = "Falta campo obligatorio: $campo";
    if ($isAjax) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$msg]); exit; }
    $_SESSION['error'] = $msg; header('Location: registrar_cliente.php'); exit;
  }
}

// Validación edad ≥ 18
try {
  $fn = new DateTime($fecha_nacimiento);
  $edad = (new DateTime())->diff($fn)->y;
  if ($edad < 18) {
    $msg = "Debe ser mayor o igual a 18 años.";
    if ($isAjax) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$msg]); exit; }
    $_SESSION['error'] = $msg; header('Location: registrar_cliente.php'); exit;
  }
} catch (Throwable $e) {
  $msg = "Fecha de nacimiento inválida.";
  if ($isAjax) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$msg]); exit; }
  $_SESSION['error'] = $msg; header('Location: registrar_cliente.php'); exit;
}

// Evitar duplicado por documento
$existe = $pdo->prepare("SELECT 1 FROM clientes WHERE documento = ?");
$existe->execute([$documento]);
if ($existe->fetchColumn()) {
  if ($isAjax) { echo json_encode(['ok'=>true,'info'=>'Cliente ya existía']); exit; }
  $_SESSION['error'] = "Ya existe un cliente con ese documento."; header('Location: registrar_cliente.php'); exit;
}

try {
  $estado = 'activo';
  $tiempo_registro = date('Y-m-d H:i:s');
  $documento_operador = $_SESSION['documento'];

  // 👇 incluye tributo_id (NULL permitido); cont_venta lo dejas fuera (NULL)
  $sql = "INSERT INTO clientes
    (tipo_persona,tipo_documento,documento,nombre,apellido,fecha_nacimiento,
     celular,correo,ciudad,direccion,nom_comercial,tributo_id,
     tiempo_registro,documento_operador,estado)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

  $stmt = $pdo->prepare($sql);
  $stmt->execute([
    $tipo_persona,$tipo_documento,$documento,$nombre,$apellido,$fecha_nacimiento,
    $celular,$correo,$ciudad,$direccion,$nom_comercial,$tributo_id,
    $tiempo_registro,$documento_operador,$estado
  ]);

  if ($isAjax) {
    echo json_encode(['ok'=>true,'msg'=>'Cliente registrado']);
  } else {
    header('Location: ver_clientes.php');
  }
  exit;

} catch (Throwable $e) {
  if ($isAjax) { http_response_code(500); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); exit; }
  $_SESSION['error'] = "Error en la base de datos: ".$e->getMessage();
  header('Location: registrar_cliente.php'); exit;
}
