<?php
// portal_cliente/backend/mi_perfil.php
// Datos del cliente para el checkout y la página de perfil: nombre, usuario,
// nivel y puntos, teléfono y correo, direcciones guardadas y sucursales.
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();

try {
    $st = $conexion->prepare("
        SELECT c.nombre, c.usuario_portal, c.foto_url, c.puntos_acumulados, c.fecha_registro,
               n.nombre AS nivel, n.descuento_porcentaje,
               (SELECT t.numero FROM cliente_telefono ct JOIN telefonos t ON t.id_telefono = ct.id_telefono
                 WHERE ct.id_cliente = c.id_cliente ORDER BY t.id_telefono LIMIT 1) AS telefono,
               (SELECT co.email FROM cliente_correo cc JOIN correos co ON co.id_correo = cc.id_correo
                 WHERE cc.id_cliente = c.id_cliente ORDER BY co.id_correo LIMIT 1) AS email
        FROM clientes c LEFT JOIN niveles_cliente n ON n.id_nivel = c.id_nivel
        WHERE c.id_cliente = :id");
    $st->execute([':id' => $id_cliente]);
    $cli = $st->fetch(PDO::FETCH_ASSOC);

    $st = $conexion->prepare("
        SELECT d.id_direccion, d.titulo, d.direccion, d.barrio, d.ciudad, d.referencia, cd.predeterminada
        FROM cliente_direccion cd
        JOIN direcciones d ON d.id_direccion = cd.id_direccion
        WHERE cd.id_cliente = :id AND d.activo = true
        ORDER BY cd.predeterminada DESC, d.id_direccion");
    $st->execute([':id' => $id_cliente]);
    $dirs = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($dirs as &$d) { $d['predeterminada'] = filter_var($d['predeterminada'], FILTER_VALIDATE_BOOLEAN); }
    unset($d);

    $sucs = $conexion->query("SELECT id_sucursal, nombre, direccion, telefono FROM sucursales WHERE estado = true ORDER BY id_sucursal")
                     ->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'cliente' => $cli, 'direcciones' => $dirs, 'sucursales' => $sucs]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar tu perfil.']);
}
