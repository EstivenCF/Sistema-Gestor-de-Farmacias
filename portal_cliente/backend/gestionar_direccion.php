<?php
// portal_cliente/backend/gestionar_direccion.php
// Acciones sobre una dirección del cliente: marcarla como predeterminada o quitarla.
// Recibe JSON: {accion: 'predeterminada' | 'eliminar', id_direccion: n}
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();
$d = portalJson();
$accion = (string) ($d['accion'] ?? '');
$id_dir = (int) ($d['id_direccion'] ?? 0);

try {
    // La dirección tiene que ser de este cliente.
    $st = $conexion->prepare("SELECT predeterminada FROM cliente_direccion WHERE id_cliente = :c AND id_direccion = :d");
    $st->execute([':c' => $id_cliente, ':d' => $id_dir]);
    $fila = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fila) { echo json_encode(['success' => false, 'message' => 'No encontramos esa dirección en tu cuenta.']); exit(); }

    $conexion->beginTransaction();
    if ($accion === 'predeterminada') {
        $conexion->prepare("UPDATE cliente_direccion SET predeterminada = false WHERE id_cliente = :c")->execute([':c' => $id_cliente]);
        $conexion->prepare("UPDATE cliente_direccion SET predeterminada = true WHERE id_cliente = :c AND id_direccion = :d")
                 ->execute([':c' => $id_cliente, ':d' => $id_dir]);
    } elseif ($accion === 'eliminar') {
        $conexion->prepare("DELETE FROM cliente_direccion WHERE id_cliente = :c AND id_direccion = :d")->execute([':c' => $id_cliente, ':d' => $id_dir]);
        // Si ya nadie más usa esa dirección, se desactiva (no se borra, por el historial).
        $st = $conexion->prepare("SELECT COUNT(*) FROM cliente_direccion WHERE id_direccion = :d");
        $st->execute([':d' => $id_dir]);
        if ((int) $st->fetchColumn() === 0) {
            $conexion->prepare("UPDATE direcciones SET activo = false WHERE id_direccion = :d")->execute([':d' => $id_dir]);
        }
        // Si era la predeterminada, otra toma su lugar.
        if (filter_var($fila['predeterminada'], FILTER_VALIDATE_BOOLEAN)) {
            $conexion->prepare("UPDATE cliente_direccion SET predeterminada = true
                                 WHERE id_cliente = :c AND id_direccion = (SELECT MIN(id_direccion) FROM cliente_direccion WHERE id_cliente = :c2)")
                     ->execute([':c' => $id_cliente, ':c2' => $id_cliente]);
        }
    } else {
        $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => 'Acción no válida.']); exit();
    }
    $conexion->commit();
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudo completar la acción.']);
}
