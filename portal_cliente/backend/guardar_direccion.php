<?php
// portal_cliente/backend/guardar_direccion.php
// El cliente agrega una dirección de entrega a su cuenta.
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();
$d = portalJson();

$titulo     = trim((string) ($d['titulo'] ?? ''));
$direccion  = trim((string) ($d['direccion'] ?? ''));
$barrio     = trim((string) ($d['barrio'] ?? ''));
$ciudad     = trim((string) ($d['ciudad'] ?? '')) ?: 'Santiago';
$referencia = trim((string) ($d['referencia'] ?? ''));

if (mb_strlen($direccion) < 5) { echo json_encode(['success' => false, 'message' => 'Escribe la dirección completa (calle y número).']); exit(); }
if (mb_strlen($titulo) > 40) { echo json_encode(['success' => false, 'message' => 'El nombre de la dirección puede tener hasta 40 caracteres.']); exit(); }
if (mb_strlen($direccion) > 200 || mb_strlen($barrio) > 100 || mb_strlen($ciudad) > 100 || mb_strlen($referencia) > 300) {
    echo json_encode(['success' => false, 'message' => 'Alguno de los campos es demasiado largo.']); exit();
}

try {
    $conexion->beginTransaction();
    $st = $conexion->prepare("INSERT INTO direcciones (titulo, direccion, barrio, ciudad, referencia) VALUES (:t, :d, :b, :c, :r) RETURNING id_direccion");
    $st->execute([':t' => $titulo ?: null, ':d' => $direccion, ':b' => $barrio ?: null, ':c' => $ciudad, ':r' => $referencia ?: null]);
    $id_dir = (int) $st->fetchColumn();

    $st = $conexion->prepare("SELECT COUNT(*) FROM cliente_direccion WHERE id_cliente = :id");
    $st->execute([':id' => $id_cliente]);
    $primera = ((int) $st->fetchColumn()) === 0;

    $ins = $conexion->prepare("INSERT INTO cliente_direccion (id_cliente, id_direccion, predeterminada) VALUES (:c, :d, :p)");
    $ins->bindValue(':c', $id_cliente, PDO::PARAM_INT);
    $ins->bindValue(':d', $id_dir, PDO::PARAM_INT);
    $ins->bindValue(':p', $primera, PDO::PARAM_BOOL);
    $ins->execute();

    $conexion->commit();
    echo json_encode(['success' => true, 'id_direccion' => $id_dir]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar la dirección.']);
}
