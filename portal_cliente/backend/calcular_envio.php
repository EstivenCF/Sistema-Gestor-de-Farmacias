<?php
// portal_cliente/backend/calcular_envio.php
// Costo de envío de una dirección del cliente. Usa la misma regla que el
// sistema interno: distancia real × costo por km (Configuración > Delivery),
// o el costo fijo por defecto si faltan coordenadas.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../../backend/delivery/_asignacion_automatica.php';
$id_cliente = portalCliente();

$suc = portalSucursalValida($conexion, (int) ($_GET['id_sucursal'] ?? 0));
$id_direccion = (int) ($_GET['id_direccion'] ?? 0);

try {
    // La dirección debe ser del cliente que pregunta.
    $st = $conexion->prepare("
        SELECT d.latitud, d.longitud FROM direcciones d
        JOIN cliente_direccion cd ON cd.id_direccion = d.id_direccion
        WHERE d.id_direccion = :d AND cd.id_cliente = :c AND d.activo = true");
    $st->execute([':d' => $id_direccion, ':c' => $id_cliente]);
    $dir = $st->fetch(PDO::FETCH_ASSOC);
    if (!$dir) { echo json_encode(['success' => false, 'message' => 'Elige una dirección de entrega.']); exit(); }

    require_once __DIR__ . '/../../backend/delivery/_costo_envio.php';
    $km = distanciaEnvioKm($conexion, (int) $suc, (int) $id_direccion);
    echo json_encode([
        'success' => true,
        'costo_envio' => costoEnvioOficial($conexion, (int) $suc, (int) $id_direccion),
        'km' => $km !== null ? round($km, 2) : null,
        'calculado' => $km !== null,
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudo calcular el envío.']);
}
