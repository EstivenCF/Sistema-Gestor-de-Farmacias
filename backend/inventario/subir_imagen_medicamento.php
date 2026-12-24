<?php
// backend/inventario/subir_imagen_medicamento.php
// Guarda la foto de un medicamento (la que se ve en el catálogo del portal
// de clientes). Se llama después de guardar_medicamento.php.
// Recibe multipart: id_medicamento + imagen (JPG, PNG o WEBP, máx. 3 MB).

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['usuario'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no iniciada']); exit();
}
require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../_permisos.php';
exigirPermisoBackend($conexion, 'medicamentos');

$id_medicamento = (int) ($_POST['id_medicamento'] ?? 0);
if ($id_medicamento <= 0) { echo json_encode(['success' => false, 'message' => 'Falta el medicamento.']); exit(); }
if (empty($_FILES['imagen']) || $_FILES['imagen']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No se recibió la imagen.']); exit();
}
if ($_FILES['imagen']['size'] > 3 * 1024 * 1024) {
    echo json_encode(['success' => false, 'message' => 'La imagen supera los 3 MB.']); exit();
}

// El tipo se comprueba con el contenido real del archivo, no con su nombre.
$info = @getimagesize($_FILES['imagen']['tmp_name']);
$tipos = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
if (!$info || !isset($tipos[$info[2]])) {
    echo json_encode(['success' => false, 'message' => 'Formato no permitido. Usa JPG, PNG o WEBP.']); exit();
}

try {
    $st = $conexion->prepare("SELECT p.id_producto, p.imagen_url FROM medicamentos m JOIN productos p ON p.id_producto = m.id_producto WHERE m.id_medicamento = :id");
    $st->execute([':id' => $id_medicamento]);
    $prod = $st->fetch(PDO::FETCH_ASSOC);
    if (!$prod) { echo json_encode(['success' => false, 'message' => 'Medicamento no encontrado.']); exit(); }

    $dir = __DIR__ . '/../../assets/img/medicamentos/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nombre = 'med_' . $id_medicamento . '_' . bin2hex(random_bytes(5)) . '.' . $tipos[$info[2]];
    if (!move_uploaded_file($_FILES['imagen']['tmp_name'], $dir . $nombre)) {
        echo json_encode(['success' => false, 'message' => 'No se pudo guardar la imagen.']); exit();
    }
    $ruta = 'assets/img/medicamentos/' . $nombre;
    $conexion->prepare("UPDATE productos SET imagen_url = :r WHERE id_producto = :p")->execute([':r' => $ruta, ':p' => $prod['id_producto']]);

    // Borra la foto anterior solo si era una de las que se guardan en esta carpeta.
    $vieja = (string) $prod['imagen_url'];
    if (strpos($vieja, 'assets/img/medicamentos/') !== false) {
        $archivoViejo = $dir . basename($vieja);
        if (is_file($archivoViejo)) @unlink($archivoViejo);
    }
    echo json_encode(['success' => true, 'ruta' => $ruta]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar la imagen.']);
}
