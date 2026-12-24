<?php
// backend/delivery/_costo_envio.php
// Costo de envío OFICIAL: es el mismo cálculo que backend/ventas/calcular_costo_envio.php
// (km entre la sucursal y la dirección por el costo por km configurado; si faltan coordenadas,
// el costo fijo por defecto). procesar_venta.php lo usa para no confiar en el costo que manda el navegador.

require_once __DIR__ . '/_asignacion_automatica.php';

// Distancia en km entre la sucursal y la dirección, o null si a alguna le faltan las coordenadas.
function distanciaEnvioKm(PDO $conexion, int $id_sucursal, int $id_direccion): ?float
{
    $stmt = $conexion->prepare("SELECT latitud, longitud FROM sucursales WHERE id_sucursal = :id");
    $stmt->execute([':id' => $id_sucursal]);
    $sucursal = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("SELECT latitud, longitud FROM direcciones WHERE id_direccion = :id");
    $stmt->execute([':id' => $id_direccion]);
    $direccion = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($sucursal && $direccion
        && $sucursal['latitud'] !== null && $sucursal['longitud'] !== null
        && $direccion['latitud'] !== null && $direccion['longitud'] !== null) {
        return haversineKm((float) $sucursal['latitud'], (float) $sucursal['longitud'], (float) $direccion['latitud'], (float) $direccion['longitud']);
    }
    return null;
}

function costoEnvioOficial(PDO $conexion, int $id_sucursal, int $id_direccion): float
{
    $config = [];
    $stmt = $conexion->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('costo_por_km', 'costo_envio_default')");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) { $config[$c['clave']] = $c['valor']; }
    $costoPorKm = isset($config['costo_por_km']) ? (float) $config['costo_por_km'] : 15.0;
    $costoDefecto = isset($config['costo_envio_default']) ? (float) $config['costo_envio_default'] : 100.0;

    $km = distanciaEnvioKm($conexion, $id_sucursal, $id_direccion);
    return $km !== null ? round($km * $costoPorKm, 2) : round($costoDefecto, 2);
}
