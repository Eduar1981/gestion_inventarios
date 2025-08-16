<?php
require 'pdo.php'; // Conexión a la base de datos

session_start(); // 🔹 Iniciar sesión para obtener `documento_operador`

header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$documento_cliente = $data['documento_cliente'] ?? null;

if (!$documento_cliente) {
    echo json_encode(['error' => 'Debes escribir el documento del cliente']);
    exit;
}

if (!$data) {
    echo json_encode(['error' => 'Error al recibir JSON']);
    exit;
}

if (!isset($data['productos']) || !isset($data['metodo_pago'])) {
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

// 🔹 Obtener `documento_operador` desde la sesión
if (!isset($_SESSION['documento'])) {
    echo json_encode(['error' => 'Usuario no autenticado']);
    exit;
}

// 🔹 Validar que el rol sea 'administrador' o 'vendedor'
$rolesPermitidos = ['administrador', 'vendedor', 'superadmin'];
if (!in_array($_SESSION['rol'], $rolesPermitidos)) {
    echo json_encode(['error' => 'Acceso denegado. Solo administradores y vendedores pueden registrar ventas.']);
    exit;
}

try {
    
    $pdo->beginTransaction();

    $documento_cliente = $data['documento_cliente'] ?? null;
    $nombre_cliente = $data['nombre_cliente'] ?? null;
    $apellido_cliente = $data['apellido_cliente'] ?? null;
    $correo_cliente = $data['correo_cliente'] ?? null;
    $tipo_persona = $data['tipo_persona'] ?? null;
    $tipo_documento = $data['tipo_documento'] ?? null;
    $ciudad = $data['municipio_id'] ?? null;
    $tributo_id = $data['tributo_id'] ?? null;
    $direccion = $data['direccion'] ?? null;
    $celular = $data['celular'] ?? null;

    $fecha_nacimiento = $data['fecha_nacimiento'] ?? null;
    $nombre_comercial = $data['nombre_comercial'] ?? null;


    // Verificar si el cliente ya existe (evita duplicados)
    $stmtVerificar = $pdo->prepare("SELECT 1 FROM clientes WHERE documento = ?");
    $stmtVerificar->execute([$documento_cliente]);

    if ($stmtVerificar->rowCount() === 0 ) {
        
        if ($nombre_cliente && $apellido_cliente && $correo_cliente) {
            // Insertar cliente nuevo
            $documento_operador = $_SESSION['documento']; // ya lo tienes desde la sesión
            $estado = 'activo';

            $stmtInsertCliente = $pdo->prepare("INSERT INTO clientes (
                `tipo_persona`, `tipo_documento`, `documento`, `nombre`, `apellido`, `fecha_nacimiento`, `celular`, `correo`, `ciudad`, `direccion`, `nom_comercial`, `tributo_id`, `tiempo_registro`, `documento_operador`, `estado`
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?
            )");

            $stmtInsertCliente->execute([
                $tipo_persona,
                $tipo_documento,
                $documento_cliente,
                $nombre_cliente,
                $apellido_cliente,
                $fecha_nacimiento ?? null, // Asegúrate de que este campo sea opcional
                $celular,
                $correo_cliente,
                $ciudad,
                $direccion,
                $data['nombre_comercial'] ?? null, // Nombre comercial opcional
                $tributo_id,
                $documento_operador,
                $estado
            ]);

        } else {
            echo json_encode(['error' => 'Faltan datos para registrar el nuevo cliente.']);
            exit;
        }
    }

    function generarNumCredito($pdo) {
        $stmt = $pdo->query("SELECT MAX(num_credito) AS ultimo FROM creditos");
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
    
        if ($resultado && $resultado['ultimo']) {
            $ultimo = intval(substr($resultado['ultimo'], 2)); // CR001 → 1
            $nuevo = $ultimo + 1;
        } else {
            $nuevo = 1;
        }
    
        return 'CR' . str_pad($nuevo, 3, '0', STR_PAD_LEFT);
    }
    

    $productos = $data['productos'];
    $metodo_pago = $data['metodo_pago'];
    $documento_operador = $_SESSION['documento']; // ✅ Tomar documento del usuario en sesión
    $recibido = isset($data['recibido']) ? $data['recibido'] : null;
    $cambio = isset($data['cambio']) ? $data['cambio'] : null;
    $estado_venta = 'activo'; // ✅ Enviar estado = 'activo'

    // === Pago parcial: campos del frontend ===
    $pago_parcial_activo = !empty($data['pago_parcial_activo']);
    $p1_monto  = isset($data['pago_parcial_monto']) ? (int)$data['pago_parcial_monto'] : 0;
    $p1_metodo = isset($data['pago_parcial_metodo']) ? trim($data['pago_parcial_metodo']) : '';
    $p1_ref    = isset($data['pago_parcial_ref']) ? trim($data['pago_parcial_ref']) : '';

    $p2_monto  = isset($data['pago_resto_monto']) ? (int)$data['pago_resto_monto'] : 0;
    $p2_metodo = isset($data['pago_resto_metodo']) ? trim($data['pago_resto_metodo']) : '';
    $p2_ref    = isset($data['pago_resto_ref']) ? trim($data['pago_resto_ref']) : '';

    // === Total de la venta (ya lo calculas más abajo). OJO: validaremos después de calcular $total_venta ===


     // 🔹 Calcular total sin descuento
     // 🔹 Calcular total sin descuento (desde productos)
    $total_sin_descuento = array_reduce($productos, function ($total, $p) {
        return $total + ($p['cantidad'] * $p['precio']);
    }, 0);

    // 🔹 Descuento (del body)
    $descuento_valor = isset($data['descuento_en_pesos']) ? floatval($data['descuento_en_pesos']) : 0;

    // 🔹 Redondear todo a pesos (evita decimales “fantasma” usando FLOAT)
    $total_sin_descuento = round($total_sin_descuento, 0);
    $descuento_valor     = round($descuento_valor, 0);

    // 🔹 Total final con descuento
    $total_venta = $total_sin_descuento - $descuento_valor;
    $total_venta = round($total_venta, 0);

    if ($total_venta <= 0) {
        throw new Exception("Total a pagar inválido.");
    }

    // === Validaciones de pago ===
    if ($pago_parcial_activo) {
        if (!$p1_metodo || !$p2_metodo) throw new Exception("Debes indicar métodos para ambos pagos.");
        if ($p1_metodo === $p2_metodo)  throw new Exception("Los métodos del primer pago y del resto deben ser distintos.");
        if ($p1_monto <= 0)             throw new Exception("El monto del primer pago debe ser mayor a 0.");
        if ($p1_monto > $total_venta)   throw new Exception("El primer pago no puede superar el total.");

        if (($p1_metodo === 'nequi' || $p1_metodo === 'transferencia') && !$p1_ref) {
            throw new Exception("Referencia requerida en el primer pago.");
        }
        if (($p2_metodo === 'nequi' || $p2_metodo === 'transferencia') && !$p2_ref) {
            throw new Exception("Referencia requerida en el segundo pago.");
        }

        // Ajusta el resto si viene distinto
        if (($p1_monto + $p2_monto) !== $total_venta) {
            $p2_monto = max(0, $total_venta - $p1_monto);
        }
        if (($p1_monto + $p2_monto) !== $total_venta) {
            throw new Exception("La suma de los pagos no cuadra con el total.");
        }
    } else {
        // Flujo 1 método (tu validación actual)
        if ($metodo_pago === 'efectivo') {
            if ($recibido === null) throw new Exception("Falta 'recibido' en efectivo.");
            if ($recibido < $total_venta) throw new Exception("El monto recibido es inferior al total.");
            $cambio = $recibido - $total_venta;
        }
    }

    // 🔹 Para cabecera de ventas: 'mixto' si hay pago parcial
    $metodo_para_cabecera = $pago_parcial_activo ? 'mixto' : $metodo_pago;



    // 🔹 Aplicar descuento si existe
    $descuento_valor = isset($data['descuento_en_pesos']) ? floatval($data['descuento_en_pesos']) : 0; // mal nombre pero usémoslo igual
    $total_venta = $total_sin_descuento - $descuento_valor;


    // 🔹 Insertar en la tabla `ventas`
    $metodo_para_cabecera = $pago_parcial_activo ? 'mixto' : $metodo_pago;

    $stmt = $pdo->prepare("INSERT INTO ventas
    (descripcion, total_venta, descuento_pesos, metodo_pago, documento, tiempo_registro, documento_operador, estado, recibido, cambio)
    VALUES ('Venta de productos', ?, ?, ?, ?, NOW(), ?, ?, ?, ?)");

    $stmt->execute([
        $total_venta,                             // total final ya con descuento
        $descuento_valor,                         // << aquí guardas el descuento total
        $metodo_para_cabecera,
        $documento_cliente,
        $documento_operador,
        $estado_venta,
        (!$pago_parcial_activo && $metodo_pago === 'efectivo') ? $recibido : 0,
        (!$pago_parcial_activo && $metodo_pago === 'efectivo') ? $cambio   : 0
    ]);


    $cont_venta = $pdo->lastInsertId();

    // 🔹 Insertar productos en `detalle_venta`
    $stmtDetalle = $pdo->prepare("INSERT INTO detalle_venta (cont_venta, cont_producto, descripcion, cantidad_productos, sub_total, precio_unitario, descuento_en_pesos, tiempo_registro, documento_operador, estado) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'activo')");

                                  // === Insertar pagos ===
    $sqlPago = "INSERT INTO pagos_venta
                (cont_venta, metodo, monto, referencia, tiempo_registro, documento_operador, estado)
                VALUES
                (:cont_venta, :metodo, :monto, :referencia, NOW(), :operador, 'activo')";
    $stmtPago = $pdo->prepare($sqlPago);

    if ($pago_parcial_activo) {
        // Primer tramo
        $stmtPago->execute([
            ':cont_venta' => $cont_venta,
            ':metodo'     => $p1_metodo,
            ':monto'      => (float)round($p1_monto, 0),
            ':referencia' => $p1_ref ?: null,
            ':operador'   => $documento_operador
        ]);
        // Segundo tramo (resto)
        $stmtPago->execute([
            ':cont_venta' => $cont_venta,
            ':metodo'     => $p2_metodo,
            ':monto'      => (float)round($p2_monto, 0),
            ':referencia' => $p2_ref ?: null,
            ':operador'   => $documento_operador
        ]);
    } else {
        // Un solo tramo por el total
        $ref_unica = null;
        if ($metodo_pago === 'nequi' || $metodo_pago === 'transferencia') {
            $ref_unica = isset($data['referencia_unica']) ? trim($data['referencia_unica']) : null;
        }
        $stmtPago->execute([
            ':cont_venta' => $cont_venta,
            ':metodo'     => $metodo_pago,
            ':monto'      => (float)round($total_venta, 0),
            ':referencia' => $ref_unica,
            ':operador'   => $documento_operador
        ]);
    }


    foreach ($productos as $producto) {
        if (!isset($producto['cont_producto'])) {
            throw new Exception("Falta `cont_producto` en producto: " . json_encode($producto));
        }
        
        $stmtDetalle->execute([
            $cont_venta,
            $producto['cont_producto'],
            $producto['nombre'], // ✅ Guardar 'nombre' como descripción
            $producto['cantidad'],
            $producto['cantidad'] * $producto['precio'], // ✅ subtotal
            $producto['precio'],
            $data['descuento_en_pesos'],
            $documento_operador
        ]);

        // 🔹 Actualizar stock en la tabla `productos`
        $stmtUpdateStock = $pdo->prepare("UPDATE productos SET cantidad = cantidad - ? WHERE cont_producto = ?");
        $stmtUpdateStock->execute([$producto['cantidad'], $producto['cont_producto']]);
    }

    if (
        $metodo_pago === 'credito' &&
        isset($data['plazo_credito']) &&
        isset($data['observaciones']) &&
        $documento_cliente !== '22222222222'
    ) {
        $num_credito = generarNumCredito($pdo);
        $plazo = intval($data['plazo_credito']);
        $obs = trim($data['observaciones']);
        $valor_credito = $total_venta;
        $saldo = $valor_credito;
        $documento = $documento_cliente;
        $estado = 'activo';
    
        // Obtener último cont_detalle_venta de esta venta
        $stmtDet = $pdo->prepare("SELECT cont_detalle_venta FROM detalle_venta WHERE cont_venta = ? ORDER BY cont_detalle_venta DESC LIMIT 1");
        $stmtDet->execute([$cont_venta]);
        $cont_detalle_venta = $stmtDet->fetchColumn();
    
        $stmtCredito = $pdo->prepare("INSERT INTO creditos (
            num_credito, cont_detalle_venta, documento, valor_credito, abonos, saldo,
            plazo_credito, observaciones, tiempo_registro, documento_operador, estado
        ) VALUES (
            :num_credito, :cont_detalle_venta, :documento, :valor_credito, 0, :saldo,
            :plazo, :observaciones, NOW(), :documento_operador, :estado
        )");
    
        $stmtCredito->execute([
            ':num_credito' => $num_credito,
            ':cont_detalle_venta' => $cont_detalle_venta,
            ':documento' => $documento,
            ':valor_credito' => $valor_credito,
            ':saldo' => $saldo,
            ':plazo' => $plazo,
            ':observaciones' => $obs,
            ':documento_operador' => $documento_operador,
            ':estado' => $estado
        ]);
    }
    

    $pdo->commit();
    
    echo json_encode(['success' => 'Venta registrada con éxito', 'cont_venta' => $cont_venta]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['error' => 'Error en la transacción: ' . $e->getMessage()]);
}

require_once 'factus/enviar_factura_factus.php';

?>
