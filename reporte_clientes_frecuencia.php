<?php
require 'pdo.php';
header('Content-Type: text/html; charset=utf-8');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$days         = isset($_GET['days']) ? max(1, (int)$_GET['days']) : 90;
$limitClients = isset($_GET['limit_clients']) ? max(1, (int)$_GET['limit_clients']) : 20;
$topProducts  = isset($_GET['top_products']) ? max(1, (int)$_GET['top_products']) : 3;
$format       = isset($_GET['format']) ? $_GET['format'] : 'html';

$desde = (new DateTime())->modify("-{$days} days")->format('Y-m-d 00:00:00');
$hasta = (new DateTime())->format('Y-m-d H:i:s');

/* A) Top clientes por frecuencia */
$sqlClientes = "
SELECT
  v.documento,
  COALESCE(CONCAT(c.nombre, ' ', c.apellido), v.documento) AS cliente,
  COUNT(DISTINCT v.cont_venta)      AS compras,
  SUM(v.total_venta)                AS total_facturado,
  SUM(d.cantidad_productos)         AS unidades
FROM ventas v
JOIN detalle_venta d ON d.cont_venta = v.cont_venta
LEFT JOIN clientes c ON c.documento = v.documento
WHERE v.estado = 'activo'
  AND v.tiempo_registro BETWEEN :desde AND :hasta
GROUP BY v.documento, cliente
ORDER BY compras DESC, total_facturado DESC
LIMIT :limite
";
$stmt = $pdo->prepare($sqlClientes);
$stmt->bindValue(':desde', $desde);
$stmt->bindValue(':hasta', $hasta);
$stmt->bindValue(':limite', $limitClients, PDO::PARAM_INT);
$stmt->execute();
$clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$docs = array_column($clientes, 'documento');
$docsIn = implode(',', array_fill(0, count($docs), '?'));

/* B) Top N productos por cliente (MySQL 8 con window functions) */
$topByCliente = [];
if (!empty($docs)) {
  $sqlProd = "
  WITH base AS (
    SELECT
      v.documento,
      p.cont_producto,
      p.nombre AS producto,
      SUM(d.cantidad_productos) AS unidades,
      COUNT(DISTINCT v.cont_venta) AS compras_distintas
    FROM ventas v
    JOIN detalle_venta d ON d.cont_venta = v.cont_venta
    JOIN productos p     ON p.cont_producto = d.cont_producto
    WHERE v.estado = 'activo'
      AND v.tiempo_registro BETWEEN ? AND ?
      AND v.documento IN ($docsIn)
    GROUP BY v.documento, p.cont_producto, producto
  ),
  ranked AS (
    SELECT
      documento, cont_producto, producto, unidades, compras_distintas,
      ROW_NUMBER() OVER (PARTITION BY documento ORDER BY unidades DESC, compras_distintas DESC, producto ASC) AS rn
    FROM base
  )
  SELECT documento, cont_producto, producto, unidades, compras_distintas
  FROM ranked
  WHERE rn <= ?
  ORDER BY documento, unidades DESC, compras_distintas DESC, producto ASC
  ";
  $params = array_merge([$desde, $hasta], $docs, [$topProducts]);
  $stmt2 = $pdo->prepare($sqlProd);
  $stmt2->execute($params);
  $rows = $stmt2->fetchAll(PDO::FETCH_ASSOC);

  foreach ($rows as $r) {
    $topByCliente[$r['documento']][] = $r;
  }
}

if ($format === 'json') {
  echo json_encode([
    'params' => ['days'=>$days,'limit_clients'=>$limitClients,'top_products'=>$topProducts],
    'clientes' => $clientes,
    'top_productos_por_cliente' => $topByCliente
  ]);
  exit;
}

/* HTML simple */
function cop($n){ return '$'.number_format((float)$n, 0, ',', '.'); }
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Clientes más frecuentes</title>
<style>
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; padding:16px;}
  h1{margin:0 0 8px;}
  small{color:#666}
  table{width:100%; border-collapse:collapse; margin:12px 0;}
  th,td{border:1px solid #ddd; padding:8px; text-align:left;}
  th{background:#f6f6f6;}
  .muted{color:#666; font-size:12px}
  .pill{display:inline-block; background:#eef; border:1px solid #dde; padding:2px 6px; border-radius:8px; margin-right:6px}
  .sub{font-size:13px; color:#333; margin:4px 0 12px 0}
</style>
</head>
<body>
  <h1>Clientes que más compran</h1>
  <small class="muted">Periodo: <?=htmlspecialchars($desde)?> → <?=htmlspecialchars($hasta)?> · Top <?= (int)$limitClients ?> clientes · Top <?= (int)$topProducts ?> productos por cliente</small>

  <table>
    <thead>
      <tr>
        <th>Cliente</th>
        <th>Documento</th>
        <th>Compras</th>
        <th>Unidades</th>
        <th>Total facturado</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($clientes as $cli): ?>
      <tr>
        <td><?= htmlspecialchars($cli['cliente'] ?: $cli['documento']) ?></td>
        <td><?= htmlspecialchars($cli['documento']) ?></td>
        <td><?= (int)$cli['compras'] ?></td>
        <td><?= (int)$cli['unidades'] ?></td>
        <td><?= cop($cli['total_facturado']) ?></td>
      </tr>
      <tr>
        <td colspan="5">
          <?php
            $tops = $topByCliente[$cli['documento']] ?? [];
            if (!$tops) {
              echo '<div class="muted">Sin detalle de productos en el período.</div>';
            } else {
              echo '<div class="sub"><strong>Más comprados:</strong> ';
              foreach ($tops as $t) {
                echo '<span class="pill">'.htmlspecialchars($t['producto']).' · '.(int)$t['unidades'].' u.</span>';
              }
              echo '</div>';
            }
          ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
