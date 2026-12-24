<?php
// portal_cliente/backend/guardar_perfil.php
// El cliente actualiza su teléfono y su correo de contacto.
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();
$d = portalJson();

$tel = trim((string) ($d['telefono'] ?? ''));
$mail = trim((string) ($d['email'] ?? ''));

if ($tel !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $tel)) {
    echo json_encode(['success' => false, 'message' => 'El teléfono no parece válido. Usa solo números, por ejemplo 809-555-0123.']); exit();
}
if ($mail !== '' && (mb_strlen($mail) > 100 || !filter_var($mail, FILTER_VALIDATE_EMAIL))) {
    echo json_encode(['success' => false, 'message' => 'El correo no parece válido.']); exit();
}

try {
    $conexion->beginTransaction();

    if ($tel !== '') {
        $st = $conexion->prepare("SELECT t.id_telefono FROM cliente_telefono ct JOIN telefonos t ON t.id_telefono = ct.id_telefono
                                   WHERE ct.id_cliente = :c ORDER BY t.id_telefono LIMIT 1");
        $st->execute([':c' => $id_cliente]);
        $id_t = $st->fetchColumn();
        if ($id_t) {
            $conexion->prepare("UPDATE telefonos SET numero = :n WHERE id_telefono = :id")->execute([':n' => $tel, ':id' => $id_t]);
        } else {
            $st = $conexion->prepare("INSERT INTO telefonos (numero) VALUES (:n) RETURNING id_telefono");
            $st->execute([':n' => $tel]);
            $conexion->prepare("INSERT INTO cliente_telefono (id_cliente, id_telefono) VALUES (:c, :t)")
                     ->execute([':c' => $id_cliente, ':t' => $st->fetchColumn()]);
        }
    }

    if ($mail !== '') {
        $st = $conexion->prepare("SELECT co.id_correo FROM cliente_correo cc JOIN correos co ON co.id_correo = cc.id_correo
                                   WHERE cc.id_cliente = :c ORDER BY co.id_correo LIMIT 1");
        $st->execute([':c' => $id_cliente]);
        $id_m = $st->fetchColumn();
        if ($id_m) {
            $conexion->prepare("UPDATE correos SET email = :e, verificado = false WHERE id_correo = :id")->execute([':e' => $mail, ':id' => $id_m]);
        } else {
            $st = $conexion->prepare("INSERT INTO correos (email) VALUES (:e) RETURNING id_correo");
            $st->execute([':e' => $mail]);
            $conexion->prepare("INSERT INTO cliente_correo (id_cliente, id_correo) VALUES (:c, :m)")
                     ->execute([':c' => $id_cliente, ':m' => $st->fetchColumn()]);
        }
    }

    $conexion->commit();
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudieron guardar tus datos.']);
}
