<?php
// backend/ventas/generar_factura.php
// Asigna un comprobante fiscal (NCF) a una venta que todavía no lo tiene.
// Lo llama el botón "Generar factura fiscal" de Historial de Ventas.
// POST JSON: { id_venta, tipo_comprobante: 'FACTURA' | 'CREDITO_FISCAL', rnc_cliente }
//
// OJO: el número se genera aquí, con una secuencia propia del sistema
// (tabla secuencias_ncf). No se envía a la DGII ni es un comprobante autorizado.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if (!isset($_SESSION['usuario'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no iniciada']);
    exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../_permisos.php';
exigirPermisoBackend($conexion, 'facturacion');

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$id_venta = (int) ($d['id_venta'] ?? 0);
$tipo_ui  = (string) ($d['tipo_comprobante'] ?? 'FACTURA');
$rnc      = preg_replace('/\D/', '', (string) ($d['rnc_cliente'] ?? ''));

// Serie de la DGII: B02 = consumo, B01 = crédito fiscal.
$series = ['FACTURA' => 'B02', 'CREDITO_FISCAL' => 'B01'];
if ($id_venta <= 0 || !isset($series[$tipo_ui])) {
    echo json_encode(['success' => false, 'message' => 'Datos de la factura no válidos.']);
    exit();
}
$serie = $series[$tipo_ui];

// El crédito fiscal exige el RNC (9 dígitos) o la cédula (11) del comprador.
if ($tipo_ui === 'CREDITO_FISCAL' && !in_array(strlen($rnc), [9, 11], true)) {
    echo json_encode(['success' => false, 'message' => 'Para un crédito fiscal escribe el RNC (9 dígitos) o la cédula (11 dígitos) del cliente.']);
    exit();
}
if ($rnc !== '' && !in_array(strlen($rnc), [9, 11], true)) {
    echo json_encode(['success' => false, 'message' => 'El RNC debe tener 9 dígitos, o 11 si es una cédula.']);
    exit();
}

try {
    // La secuencia se crea sola la primera vez.
    $conexion->exec("CREATE TABLE IF NOT EXISTS secuencias_ncf (
        tipo VARCHAR(5) PRIMARY KEY,
        ultimo BIGINT NOT NULL DEFAULT 0
    )");

    $conexion->beginTransaction();

    $st = $conexion->prepare("SELECT ncf, estado_fiscal FROM ventas WHERE id_venta = :v FOR UPDATE");
    $st->execute([':v' => $id_venta]);
    $venta = $st->fetch(PDO::FETCH_ASSOC);
    if (!$venta) { $conexion->rollBack(); echo json_encode(['success' => false, 'message' => 'La venta no existe.']); exit(); }
    if (!empty($venta['ncf'])) { $conexion->rollBack(); echo json_encode(['success' => false, 'message' => 'Esta venta ya tiene comprobante: ' . $venta['ncf']]); exit(); }
    if ($venta['estado_fiscal'] === 'ANULADO') { $conexion->rollBack(); echo json_encode(['success' => false, 'message' => 'La venta está anulada.']); exit(); }

    // Número siguiente de la serie (atómico: dos cajeros no pueden sacar el mismo).
    $st = $conexion->prepare("INSERT INTO secuencias_ncf (tipo, ultimo) VALUES (:t, 1)
                              ON CONFLICT (tipo) DO UPDATE SET ultimo = secuencias_ncf.ultimo + 1
                              RETURNING ultimo");
    $st->execute([':t' => $serie]);
    $ncf = $serie . str_pad((string) $st->fetchColumn(), 8, '0', STR_PAD_LEFT);

    $conexion->prepare("UPDATE ventas SET ncf = :n, tipo_comprobante = :t, rnc_cliente = :r, estado_fiscal = 'EMITIDO'
                        WHERE id_venta = :v")
             ->execute([':n' => $ncf, ':t' => $serie, ':r' => $rnc !== '' ? $rnc : null, ':v' => $id_venta]);

    $conexion->commit();
    echo json_encode(['success' => true, 'ncf' => $ncf]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('generar_factura: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo generar la factura.']);
}
