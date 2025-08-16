<?php
require 'pdo.php';
session_start();
date_default_timezone_set('America/Bogota');

/* =========================
   Seguridad (roles)
   ========================= */
$rolesPermitidos = ['superadmin', 'administrador'];

function is_ajax_request(): bool {
    return (isset($_POST['ajax']) && $_POST['ajax'] === '1')
        || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
}
function json_response(int $code, array $payload) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$isAjax = is_ajax_request();

if (!isset($_SESSION['documento']) || !in_array($_SESSION['rol'], $rolesPermitidos)) {
    if ($isAjax) {
        json_response(401, ['ok'=>false, 'error'=>['type'=>'auth','message'=>'No autorizado']]);
    } else {
        header('Location: index.php');
        exit();
    }
}

/* =========================
   SOLO PROCESAR SI ES POST
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* ===== Lectura de datos ===== */
    $origen   = $_POST['tipo_origen'] ?? ''; // 'compra' | 'donacion'
    $doc_proveedor = $_POST['doc_proveedor'][0] ?? null;

    // COMPRA
    $num_fact_comp        = trim($_POST['num_fact_comp'] ?? '');
    $fecha_compra         = $_POST['fecha_factura'] ?? null;
    $fecha_pago_fact_comp = $_POST['fecha_pago_fact_comp'] ?? null;

    // DONACIÓN
    $fecha_ingreso_donacion = $_POST['fecha_ingreso_donacion'] ?? null;

    // Arrays de productos
    $codigos       = $_POST['codigo_producto']    ?? [];
    $referencias   = $_POST['referencia']         ?? [];
    $nombres       = $_POST['nombre']             ?? [];
    $descripciones = $_POST['descripcion']        ?? [];
    $categorias    = $_POST['contador_categoria'] ?? [];
    $preciosComp   = $_POST['precio_compra']      ?? [];
    $conIvaArr     = $_POST['con_iva']            ?? [];
    $porcGananArr  = $_POST['porcentaje_ganancia']?? [];
    $preciosVenta  = $_POST['precio_venta']       ?? [];
    $cantidades    = $_POST['cantidad']           ?? [];
    $cantMinArr    = $_POST['cantidad_minima']    ?? [];

    $productos = count($codigos);

    $documento_operador = $_SESSION['documento'];
    $estado             = 'activo';
    $tiempo_registro    = date('Y-m-d H:i:s');

    /* ===== Validaciones mínimas ===== */
    if (!in_array($origen, ['compra','donacion'], true)) {
        if ($isAjax) json_response(422, ['ok'=>false,'error'=>['type'=>'validation','message'=>'Origen inválido']]);
        $_SESSION['mensaje'] = "<p style='color:red'>Origen inválido</p>";
        header('Location: registro_varios_productos.php');
        exit;
    }
    if ($productos <= 0) {
        if ($isAjax) json_response(422, ['ok'=>false,'error'=>['type'=>'validation','message'=>'Debe registrar al menos un producto.']]);
        $_SESSION['mensaje'] = "<p style='color:red'>Debe registrar al menos un producto.</p>";
        header('Location: registro_varios_productos.php');
        exit;
    }

    /* ===== Totalizar ===== */
    $precio_compra_total = 0;
    for ($i=0; $i<$productos; $i++) {
        $precio_unitario = (float) ($preciosComp[$i] ?? 0);
        $cantidad        = (int)   ($cantidades[$i] ?? 0);
        $precio_compra_total += ($precio_unitario * $cantidad);
    }

    try {
        $pdo->beginTransaction();

        // Valor que se guardará en productos.num_fact_comp
        $num_fact_comp_final = null;

        /* ===== Origen: COMPRA ===== */
        if ($origen === 'compra') {
            if ($num_fact_comp === '' || !$fecha_compra) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'=>'validation',
                            'field'=>'num_fact_comp',
                            'message'=>'Faltan datos de la factura (número o fecha).'
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>Faltan datos de la factura (número o fecha).</p>";
                    header('Location: registro_varios_productos.php');
                    exit;
                }
            }

            // Duplicado de factura por proveedor
            $verificarFactura = $pdo->prepare("
                SELECT COUNT(*) FROM factura_compra_proveedores
                WHERE num_fact_comp = ? AND doc_proveedor = ?
            ");
            $verificarFactura->execute([$num_fact_comp, $doc_proveedor]);
            if ($verificarFactura->fetchColumn() > 0) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'=>'duplicate_invoice',
                            'field'=>'num_fact_comp',
                            'message'=>'Ya existe una factura con ese número para ese proveedor.'
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>Ya existe una factura con ese número para ese proveedor.</p>";
                    header('Location: registro_varios_productos.php');
                    exit;
                }
            }

            // Validar que haya proveedor seleccionado
            if ($doc_proveedor === null || $doc_proveedor === '') {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'=>'validation',
                            'field'=>'proveedor_global',
                            'message'=>'Selecciona un proveedor de la lista.'
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>Selecciona un proveedor de la lista.</p>";
                    header('Location: registro_varios_productos.php');
                }
                exit;
            }

            // Evitar factura duplicada por proveedor + número
            $verificarFactura = $pdo->prepare("
                SELECT COUNT(*) 
                FROM factura_compra_proveedores
                WHERE num_fact_comp = ? AND doc_proveedor = ?
            ");
            $verificarFactura->execute([$num_fact_comp, $doc_proveedor]);
            if ($verificarFactura->fetchColumn() > 0) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $msg = "Ya existe una factura con el número \"{$num_fact_comp}\" para ese proveedor.";
                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'=>'duplicate_invoice',
                            'field'=>'num_fact_comp',
                            'message'=>$msg
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>{$msg}</p>";
                    header('Location: registro_varios_productos.php');
                }
                exit;
}


            // Insertar factura
            $insertFactura = $pdo->prepare("
                INSERT INTO factura_compra_proveedores (
                    num_fact_comp, fecha_compra, fecha_pago_fact_comp, doc_proveedor,
                    precio_compra_total, tiempo_registro, documento_operador, estado
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insertFactura->execute([
                $num_fact_comp,
                $fecha_compra,
                $fecha_pago_fact_comp ?: date('Y-m-d'),
                $doc_proveedor,
                $precio_compra_total,
                $tiempo_registro,
                $documento_operador,
                $estado
            ]);

            $num_fact_comp_final = $num_fact_comp;
        }

        /* ===== Origen: DONACIÓN ===== */
        if ($origen === 'donacion') {
            if (!$fecha_ingreso_donacion) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'=>'validation',
                            'field'=>'fecha_ingreso_donacion',
                            'message'=>'Falta la fecha de ingreso de la donación.'
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>Falta la fecha de ingreso de la donación.</p>";
                    header('Location: registro_varios_productos.php');
                    exit;
                }
            }

            // Insert donación (num_donacion queda NULL y luego se actualiza)
            $insertDonacion = $pdo->prepare("
                INSERT INTO donaciones (
                    fecha_ingreso_donacion, doc_proveedor, precio_compra,
                    tiempo_registro, documento_operador, estado
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insertDonacion->execute([
                $fecha_ingreso_donacion,
                $doc_proveedor,
                $precio_compra_total,
                $tiempo_registro,
                $documento_operador,
                $estado
            ]);

            // Generar código corto (VARCHAR(10)): D + 6 dígitos
            $cont_donacion = $pdo->lastInsertId();
            $num_donacion  = 'D' . str_pad($cont_donacion, 6, '0', STR_PAD_LEFT);

            // Guardarlo en donaciones
            $updateNum = $pdo->prepare("UPDATE donaciones SET num_donacion = ? WHERE cont_donacion = ?");
            $updateNum->execute([$num_donacion, $cont_donacion]);

            // Guardar en productos.num_fact_comp
            $num_fact_comp_final = $num_donacion;
        }

        /* ===== Insertar productos ===== */
        $stmtDup = $pdo->prepare("
            SELECT codigo_producto, referencia
            FROM productos
            WHERE codigo_producto = ? OR referencia = ?
            LIMIT 1
        ");
        $stmtProducto = $pdo->prepare("
            INSERT INTO productos (
                codigo_producto, num_fact_comp, referencia, nombre, descripcion, categoria,
                precio_compra, con_iva, porcentaje_ganancia, precio_venta, cantidad,
                cantidad_minima, origen, tiempo_registro, documento_operador, estado
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        for ($i=0; $i<$productos; $i++) {
            $codigo_producto      = $codigos[$i]        ?? '';
            $referencia           = $referencias[$i]    ?? '';
            $nombre               = $nombres[$i]        ?? '';
            $descripcion          = $descripciones[$i]  ?? '';
            $categoria            = $categorias[$i]     ?? null;
            $precio_compra_item   = $preciosComp[$i]    ?? 0;
            $con_iva              = isset($conIvaArr[$i]) ? 1 : 0;
            $porcentaje_ganancia  = $porcGananArr[$i]   ?? 0;
            $precio_venta_item    = isset($preciosVenta[$i])
                                    ? (int) str_replace(["$", ",", " "], "", $preciosVenta[$i])
                                    : 0;
            $cantidad_item        = $cantidades[$i]     ?? 0;
            $cantidad_minima_item = $cantMinArr[$i]     ?? 0;

            // Chequeo duplicado (saber qué campo chocó)
            // Chequeo de duplicados por fila (código o referencia)
            $stmtDup->execute([$codigo_producto, $referencia]);
            $dup = $stmtDup->fetch(PDO::FETCH_ASSOC);
            if ($dup) {
                if ($pdo->inTransaction()) $pdo->rollBack();

                $byCode         = ($dup['codigo_producto'] === $codigo_producto);
                $campoDuplicado = $byCode ? 'codigo_producto' : 'referencia';
                $valorDuplicado = $byCode ? $codigo_producto : $referencia;

                // Mensajes más humanos
                $label        = $byCode ? 'código' : 'referencia';
                $articulo     = $byCode ? 'el'     : 'la';
                $mensajeTop   = "Ya existe un producto con {$articulo} {$label} \"{$valorDuplicado}\".";
                $mensajeCampo = $byCode ? "Ese código ya está en uso." : "Esa referencia ya está en uso.";

                if ($isAjax) {
                    json_response(422, [
                        'ok'=>false,
                        'error'=>[
                            'type'         => 'duplicate_product',
                            'index'        => $i,
                            'field'        => $campoDuplicado,   // 'codigo_producto' | 'referencia'
                            'message'      => $mensajeTop,       // para la alerta superior
                            'fieldMessage' => $mensajeCampo,     // para debajo del input
                            'value'        => $valorDuplicado
                        ]
                    ]);
                } else {
                    $_SESSION['mensaje'] = "<p style='color:red'>{$mensajeTop}</p>";
                    header('Location: registro_varios_productos.php#fila_'.$i);
                }
                exit;
}


            // Insert producto
            $stmtProducto->execute([
                $codigo_producto,
                $num_fact_comp_final, // factura o código donación
                $referencia,
                $nombre,
                $descripcion,
                $categoria,
                $precio_compra_item,
                $con_iva,
                $porcentaje_ganancia,
                $precio_venta_item,
                $cantidad_item,
                $cantidad_minima_item,
                $origen,
                $tiempo_registro,
                $documento_operador,
                $estado
            ]);
        }

        $pdo->commit();

        if ($isAjax) {
            json_response(200, ['ok'=>true, 'redirect'=>'ver_productos.php']);
        } else {
            $_SESSION['mensaje'] = "Registro exitoso: " . ($origen === 'compra' ? "Factura y productos." : "Donación y productos.");
            header('Location: ver_productos.php');
        }
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();

        if ($isAjax) {
            json_response(422, [
                'ok'=>false,
                'error'=>[
                    'type'=>'server',
                    'message'=>"Error al registrar: " . $e->getMessage()
                ]
            ]);
        } else {
            $_SESSION['mensaje'] = "<p style='color: red;'>Error al registrar: " . $e->getMessage() . "</p>";
            header('Location: registro_varios_productos.php');
        }
        exit;
    }
}

// ⚠️ Si NO es POST, no hacemos nada aquí: dejamos que se renderice el HTML del formulario
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="js/menu.js"></script>
    <link rel="stylesheet" href="style/css/registro_varios_productos.css">
    <link rel="stylesheet" href="style/css/menu.css">

     <style>
/* Marcas de error simples */
.is-invalid { outline: 2px solid #e02424; }
.msg-error { color:#e02424; font-size:.9rem; margin-top:4px; }
.alerta   { background:#ffecec; color:#a30000; padding:8px 12px; border-radius:6px; margin-bottom:10px; display:none; }
</style>

</head>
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
            <a id="" href="ver_ventas.php" class="my-tooltip" data-tooltip="Ventas">
                <div>
                    <i class='bx bx-receipt'></i>
                    <span class="option">Ventas</span>
                </div>
            </a>

            <a id="" href="ver_productos.php" class="my-tooltip" data-tooltip="Productos">
                <div>
                    <i class='bx bx-package'></i>
                    <span class="option">Productos</span>
                </div>
            </a>

            <a id="" href="ver_categorias.php" class="my-tooltip" data-tooltip="Categorias">
                <div>
                    <i class='bx bx-category-alt'></i>
                    <span class="option">Categorias</span>
                </div>
            </a>

            <a id="" href="ver_clientes.php" class="my-tooltip" data-tooltip="Clientes">
                <div>
                    <i class='bx bx-group'></i>
                    <span class="option">Clientes</span>
                </div>
            </a>

            <?php if ($_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_compras_proveedores.php" class="my-tooltip" data-tooltip="Compras">
                    <div>
                        <i class='bx bxs-package'></i>
                        <span class="option">Compras Porveedores</span>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_proveedores.php" class="my-tooltip" data-tooltip="Proveedores">
                    <div>
                        <i class='bx bxs-truck'></i>
                        <span class="option">Proveedores</span>
                    </div>
                </a>
            <?php endif; ?>
            
            <?php if ($_SESSION['rol'] === 'superadmin' || $_SESSION['rol'] === 'administrador') : ?>
                <a id="" href="ver_usuarios.php" class="my-tooltip" data-tooltip="Usuarios">
                    <div>
                        <i class='bx bx-user'></i>
                        <span class="option">Usuarios</span>
                    </div>
                </a>
            <?php endif; ?>

            <a class="links my-tooltip" href="logout.php"  data-tooltip="Cerrar sesión">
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
                <a href="ver_productos.php">
                    <i class='bx bx-left-arrow-alt'></i>
                </a>
                <h4>REGISTRAR PRODUCTOS</h4>
            </div>  
        </section>

        <section id="datos">
            <?php if (isset($_SESSION['mensaje'])): ?>
                <div id="mensaje-alerta">
                    <?= $_SESSION['mensaje']; ?>
                    <?php unset($_SESSION['mensaje']); // Borrar el mensaje después de mostrarlo ?>
                </div>
            <?php endif; ?>

            <div id="alerta" class="alerta"></div>

            <form id="registro_prod" action="registro_varios_productos.php" method="POST">
                <input type="hidden" name="accion" id="accion" value="registrar_producto">

                <div id="productos">

                    <div class="">
                        <label for="tipo_origen">Origen del Producto</label>
                            <select name="tipo_origen" id="tipo_origen" required title="Selecciona el origen del producto">
                                <option value="">Selecciona el origen</option>
                                <option value="compra">Compra</option>
                                <option value="donacion">Donación</option>
                            </select>
                    </div>

                    <div class="producto" id="producto_1">
                        <h3 id="num_producto">Producto 1</h3>

                        <div id="bloque-fechas">
                            <div class="campos">
                                <label for="fecha_factura">Fecha de la Factura</label>
                                <input type="date" name="fecha_factura" id="fecha_factura" required>
                            </div>

                            <div class="campos">
                                <label for="fecha_pago_fact_comp">Fecha pago de Factura</label>
                                <input type="date" name="fecha_pago_fact_comp" id="fecha_pago_fact_comp" required>
                            </div>
                        </div>

                        <!-- Campo para DONACIÓN -->
                        <div class="campos">
                        <label for="fecha_ingreso_donacion">Fecha de ingreso (donación)</label>
                        <input type="date" name="fecha_ingreso_donacion" id="fecha_ingreso_donacion" style="display:none;">
                        </div>

                        <div class="campos" id="bloque-num-fact">
                            <input 
                                type="text" 
                                name="num_fact_comp" 
                                name="num_fact_comp[]"
                                id="num_fact_comp" 
                                placeholder="Número Factura Compra o donaciòn" 
                                required>
                        </div>

                        <div class="campos">
                            <input 
                                type="text" 
                                name="proveedor_global" 
                                id="proveedor_global" 
                                placeholder="Buscar proveedor..." 
                                required 
                                oninput="buscarProveedores('proveedor_global', 'sugerencias_proveedor_global')"
                            />
                            <input type="hidden" id="proveedor_global-hidden" name="doc_proveedor[]" />
                            <div id="sugerencias_proveedor_global" class="sugerencias_proveedor"></div>

                                <button type="button" id="new_proveedor" data-bs-toggle="modal" data-bs-target="#nuevoProveedorModal"> Nuevo Proveedor</button>
                        </div>

                        <div class="campos">
                            <input type="text" name="codigo_producto[]" required placeholder="Código">

                            <input type="text" name="referencia[]" required placeholder="Referencia">
                        </div>

                        <div class="campos">
                            <input type="text" name="nombre[]" required placeholder="Nombre">

                            <textarea name="descripcion[]" placeholder="Descripción"></textarea>
                        </div>

                        <div class="campos" id="campo_categoria">
                            <input type="text" 
                                name="categoria[]" 
                                class="campo_categoria" 
                                id="categoria_1"
                                placeholder="Busca la categoría..."
                                required
                                oninput="buscarCategorias('categoria_1', 'sugerencias_categoria_1')">

                                <input type="hidden" id="categoria_1-hidden" name="contador_categoria[]" value="" />

                            <div id="sugerencias_categoria_1" class="sugerencias"></div>
                                <button type="button" id="new_categoria" data-bs-toggle="modal" data-bs-target="#nuevaCategoriaModal"> Nueva Categoría</button>
                        </div>

                        <div class="campos">
                            <input type="text" step="0.01" name="precio_compra[]" placeholder="$ compra" class="precio_compra" oninput="formatearPrecio(this)" />

                            <div id="campo_iva">
                                <label for="con_iva[]">IVA:</label>
                                <input type="checkbox" name="con_iva[]" class="con_iva">
                            </div>
                
                            <!-- <label for="porcentaje_ganancia[]">Ganancia:</label> -->
                            <input type="number" step="0.01" name="porcentaje_ganancia[]" class="porcentaje_ganancia" placeholder="% ganancia">
                            
                        </div>
                        
                        <div class="campos">
                            <input type="text" step="0.01" name="precio_venta[]" class="precio_venta" required placeholder="Precio sugerido">
                        </div>

                        <div class="campos">
                            <input type="number" name="cantidad[]" required placeholder="Cantidad">

                            <input type="number" name="cantidad_minima[]" required placeholder="Cantidad mínima">
                        </div>
                    </div>

                    <div id="botones_html">
                        <button id="agregar_producto"><i class='bx bx-plus-circle'></i>Nuevo producto</button>
                        <button type="submit" id="registrar_productos">Registrar</button>
                    </div>
                </div>
            </form>
            
        </section>
    </main>

    <!-- Modal para Registrar Nueva Categoría -->
    <div class="modal fade" id="nuevaCategoriaModal" tabindex="-1" aria-labelledby="nuevaCategoriaModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="nuevaCategoriaModalLabel">Registrar Nueva Categoría</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form action="registrar_nueva_categoria.php" method="POST">
                        <div class="mb-3">
                            <label for="codigoCategoria" class="form-label">Código</label>
                            <input type="text" name="codigo" class="form-control" maxlength="25" minlength="2"  placeholder="Código" required>
                        </div>
                        <div class="mb-3">
                            <label for="nombreCategoria" class="form-label">Nombre Categoría</label>
                            <input type="text" name="nombre" class="form-control" maxlength="25" minlength="2"  placeholder="Nombre" required>
                        </div>
                        <button type="submit" class="btn btn-primary" id="registrar_categoria_ajax">Registrar Categoría</button>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>


    <!-- Modal para Registrar Nuevo Proveedor -->
    <div class="modal fade" id="nuevoProveedorModal" tabindex="-1" aria-labelledby="nuevoProveedorModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="nuevoProveedorModalLabel">Registrar Nuevo Proveedor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">

                    <form action="registrar_nuevo_proveedor.php" method="POST">

                        <div class="mb-3">
                            <i class="lni lni-user"></i>
                            <input type="text" name="nom_comercial" maxlength="50" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" placeholder="Nombre Comercial" autofocus="" tabindex="1" required>
                        </div>

                        <div class="mb-3">
                            <label for="tipo_persona">Tipo de persona</label>
                            <select name="tipo_persona" id="tipo_persona" class="campo_select" tabindex="2">
                                <option value="">Tipo Persona</option>
                                <option value="Natural">Natural</option>
                                <option value="Juridica">Juridica</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <i class="lni lni-user"></i>
                            <input type="text" name="nom_representante" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" placeholder="Nombre (s)"  tabindex="3" required>
                        </div>

                        <div class="mb-3">
                            <!-- <p>Apellido</p> -->
                            <input type="text" name="ape_representante" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,25}" placeholder="Apellido (s)" tabindex="4" required>
                        </div>

                        <div class="mb-3">
                            <select name="tipo_documento" id="tipo_documento" class="campo_select" tabindex="5">
                                <option value="">Tipo de documento</option>
                                <option value="NIT">NIT</option>
                                <option value="Cedula de Ciudadania">Cédula de ciudadanía</option>
                                <option value="Cedula de Extranjeria">Cédula de extranjería</option>
                                <option value="Pasaporte">Pasaporte</option>
                                <option value="Estatus de Proteccion Temporal">Estatus de protección temporal (PPT)</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <i class="lni lni-postcard"></i>
                            <input type="text" name="documento" pattern="[0-9]{6,12}" maxlength="12" minlength="6" autocomplete="off" placeholder="Documento" tabindex="6" required>
                        </div>

                        <div class="mb-3">
                            <!-- <p>ciudad</p> -->
                            <input type="text" name="ciudad" maxlength="25" minlength="2"
                            pattern="[a-zA-Z ]{2,56}" placeholder="Ciudad" tabindex="7" required>
                        </div>

                        <div class="mb-3">
                            <input type="text" name="direccion" maxlength="60" minlength="10"
                            pattern="[a-zA-Z0-9#\- ]{10,60}" placeholder="Direccion" tabindex="8" required>
                        </div>

                        <div class="mb-3">
                            <i class="lni lni-phone"></i>
                            <input type="tel" name="celular"  maxlength="10" minlength="10"  autocomplete="off" placeholder="Celular" tabindex="9" required>
                        </div>

                        <div class="mb-3">
                            <i class='bx bx-phone'></i>
                            <input type="tel" name="tel_fijo"  maxlength="10" placeholder="Telefono Fijo" tabindex="10">
                        </div>

                        <div class="mb-3">
                            <i class="lni lni-envelope"></i>
                            <input type="email" name="correo" inputmode="email" maxlength="56" placeholder="Correo" tabindex="11" required>
                        </div>

                        <button type="submit" class="btn btn-primary" id="registrar_proveedor_ajax">Registrar Proveedor</button>

                    </form>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>


<!-- SCRIPT para cultar o  no los input segun el origen del producto -->
<script>
(function () {
  const selOrigen      = document.getElementById('tipo_origen');

  const bloqueFechas   = document.getElementById('bloque-fechas');      // compra
  const fechaCompra    = document.getElementById('fecha_factura');
  const fechaPago      = document.getElementById('fecha_pago_fact_comp');

  const bloqueNumFact  = document.getElementById('bloque-num-fact');     // factura / código
  const numFactInput   = document.getElementById('num_fact_comp');

  const fechaDonacion  = document.getElementById('fecha_ingreso_donacion'); // donación

  function aplicarOrigen() {
    const esDonacion = selOrigen.value === 'donacion';

    // Mostrar/ocultar bloques
    bloqueFechas.style.display  = esDonacion ? 'none' : '';
    fechaDonacion.style.display = esDonacion ? '' : 'none';

    // Número de factura: visible solo en COMPRA
    bloqueNumFact.style.display = esDonacion ? 'none' : '';

    // Validación/envío de compra
    [fechaCompra, fechaPago, numFactInput].forEach(el => {
      el.required = !esDonacion;
      el.disabled = esDonacion;           // si está disabled NO se envía en POST
      if (esDonacion) el.value = '';      // limpia cuando pasas a donación
    });

    // Validación/envío de donación
    fechaDonacion.required = esDonacion;
    fechaDonacion.disabled = !esDonacion;
    if (!esDonacion) fechaDonacion.value = '';
  }

  selOrigen.addEventListener('change', aplicarOrigen);
  aplicarOrigen(); // al cargar
})();
</script>

<!-- SCRIPT para controlar que no se borren datos al encontrar dulicados -->
<script>
(function(){
  const form = document.getElementById('registro_prod'); // <-- pon el ID REAL de tu formulario
  if (!form) return;

  // Limpia marcas previas
  function clearErrors() {
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    document.querySelectorAll('.msg-error').forEach(el => el.remove());
    const alerta = document.getElementById('alerta');
    if (alerta) { alerta.style.display='none'; alerta.textContent=''; }
  }

  // Pinta error en un campo por índice (ej: codigo_producto_2)
  function markFieldError(field, index, message) {
    const input = document.getElementById(`${field}_${index}`);
    if (!input) return;
    input.classList.add('is-invalid');
    const msg = document.createElement('div');
    msg.className = 'msg-error';
    msg.textContent = message;
    input.insertAdjacentElement('afterend', msg);
    input.focus({ preventScroll:true });
    input.scrollIntoView({ behavior:'smooth', block:'center' });
  }

  // Mensaje arriba
  function showTopError(message) {
    const alerta = document.getElementById('alerta');
    if (!alerta) return;
    alerta.textContent = message;
    alerta.style.display = 'block';
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearErrors();

    // Si quieres mantener la validación nativa HTML5:
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    const fd = new FormData(form);
    // Señal al backend para que responda JSON
    fd.append('ajax', '1');

    try {
      const resp = await fetch(form.action, {
        method: 'POST',
        body: fd,
        headers: { 'Accept': 'application/json' } // ayuda al backend a detectar JSON
      });

      const data = await resp.json();

      if (!data.ok) {
        // Error controlado
        if (data.error?.type === 'duplicate_product') {
          // Ej: { type, index, field, message }
          showTopError(data.error.message || 'Corrige los errores del formulario.');
          markFieldError(data.error.field, data.error.index, data.error.message);
        } else if (data.error?.type === 'validation') {
          showTopError(data.error.message || 'Faltan datos requeridos.');
          // Si te devuelven un array de errores de campos, puedes iterar y marcarlos
          // data.error.fields?.forEach(({name, index, message}) => markFieldError(name, index, message));
        } else {
          showTopError(data.error?.message || 'Ocurrió un error inesperado.');
        }
        return; // No recargues
      }

      // Éxito -> redirigir manualmente
      window.location.href = data.redirect || 'ver_productos.php';

    } catch (err) {
      showTopError('Error de red: intenta nuevamente.');
      console.error(err);
    }
  });
})();
</script>


    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/js/bootstrap.bundle.min.js"></script>

<script src="js/regis_varios_produs.js"></script>

</body>
</html>
