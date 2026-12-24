<?php
// portal_cliente/backend/cambiar_password.php
// El cliente cambia su contraseña del portal. Exige la contraseña actual.
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();
$d = portalJson();

$actual = (string) ($d['actual'] ?? '');
$nueva = (string) ($d['nueva'] ?? '');
$repite = (string) ($d['repite'] ?? '');

if ($actual === '' || $nueva === '') { echo json_encode(['success' => false, 'message' => 'Completa la contraseña actual y la nueva.']); exit(); }
if (strlen($nueva) < 8) { echo json_encode(['success' => false, 'message' => 'La contraseña nueva debe tener al menos 8 caracteres.']); exit(); }
if (strlen($nueva) > 72) { echo json_encode(['success' => false, 'message' => 'La contraseña nueva es demasiado larga (máximo 72 caracteres).']); exit(); }
if ($nueva !== $repite) { echo json_encode(['success' => false, 'message' => 'La confirmación no coincide con la contraseña nueva.']); exit(); }
if ($nueva === $actual) { echo json_encode(['success' => false, 'message' => 'La contraseña nueva debe ser distinta a la actual.']); exit(); }

try {
    $st = $conexion->prepare("SELECT contrasena_portal FROM clientes WHERE id_cliente = :id");
    $st->execute([':id' => $id_cliente]);
    $hash = $st->fetchColumn();
    if (!$hash || !password_verify($actual, $hash)) {
        echo json_encode(['success' => false, 'message' => 'La contraseña actual no es correcta.']); exit();
    }
    $conexion->prepare("UPDATE clientes SET contrasena_portal = :h WHERE id_cliente = :id")
             ->execute([':h' => password_hash($nueva, PASSWORD_DEFAULT), ':id' => $id_cliente]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudo cambiar la contraseña.']);
}
