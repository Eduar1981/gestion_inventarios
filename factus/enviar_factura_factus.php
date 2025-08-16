<?php
// ✅ archivo: enviar_factura_factus.php
// Este se incluye dentro de registrar_venta.php (al final, si todo sale bien)

function enviarAFactus($datosCliente, $productos, $metodo_pago, $total_venta)
{
    $payloadFactus = [
        "cliente" => [
            "tipo_persona"     => $datosCliente['tipo_persona'],
            "tipo_documento"   => $datosCliente['tipo_documento'],
            "documento"        => $datosCliente['documento'],
            "nombre"           => $datosCliente['nombre'],
            "apellido"         => $datosCliente['apellido'],
            "correo"           => $datosCliente['correo'],
            "ciudad"           => $datosCliente['ciudad'],
            "direccion"        => $datosCliente['direccion'],
            "telefono"         => $datosCliente['telefono'],
            "tributo"          => $datosCliente['tributo']
        ],
        "productos" => [],
        "metodo_pago" => $metodo_pago,
        "total" => $total_venta,
        "fecha" => date("Y-m-d")
    ];

    foreach ($productos as $p) {
        $payloadFactus["productos"][] = [
            "codigo" => "P" . $p["cont_producto"],
            "nombre" => $p["nombre"],
            "cantidad" => $p["cantidad"],
            "precio_unitario" => $p["precio"]
        ];
    }

    $ch = curl_init("https://api-sandbox.factus.com.co/api/factura");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payloadFactus));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "Client-ID: 9ea327c2-230e-4783-bd99-282cce71731b"
    ]);
    curl_setopt($ch, CURLOPT_USERPWD, "sandbox@factus.com.co:sandbox2024%");

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code !== 200) {
        error_log("Error al enviar a Factus: " . $response);
    } else {
        error_log("Factura enviada con éxito a Factus: " . $response);
    }
}

// Dentro de registrar_venta.php, al final:
// enviarAFactus($datosCliente, $productos, $metodo_pago, $total_venta);
