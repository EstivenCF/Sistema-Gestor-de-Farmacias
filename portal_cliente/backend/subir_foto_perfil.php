<?php
// portal_cliente/backend/subir_foto_perfil.php
// El cliente sube o quita su foto de perfil.
// POST multipart: foto (JPG, PNG o WEBP, máx. 2 MB)  — o accion=quitar.
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();

// Un formulario de otro sitio no puede mandar esta cabecera sin permiso (evita CSRF).
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
    echo json_encode(['success' => false, 'message' => 'Petición no válida.']); exit();
}

$dir = __DIR__ . '/../assets/img/perfiles/';
if (!is_dir($dir)) mkdir($dir, 0755, true);

function borrarFotoAnterior(string $dir, ?string $archivo): void {
    // Solo se borra lo que cumple el patrón que genera este mismo script.
    if ($archivo && preg_match('/^cli_\d+_[a-f0-9]{10}\.(jpg|png|webp)$/', $archivo) && is_file($dir . $archivo)) @unlink($dir . $archivo);
}

try {
    $st = $conexion->prepare("SELECT foto_url FROM clientes WHERE id_cliente = :c");
    $st->execute([':c' => $id_cliente]);
    $anterior = $st->fetchColumn() ?: null;

    if (($_POST['accion'] ?? '') === 'quitar') {
        $conexion->prepare("UPDATE clientes SET foto_url = NULL WHERE id_cliente = :c")->execute([':c' => $id_cliente]);
        borrarFotoAnterior($dir, $anterior);
        $_SESSION['foto_cliente_portal'] = null;
        echo json_encode(['success' => true, 'foto' => null]); exit();
    }

    if (empty($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'No se recibió la foto. Intenta con otra imagen.']); exit();
    }
    if ($_FILES['foto']['size'] > 2 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'La foto pesa más de 2 MB. Elige una más liviana.']); exit();
    }
    // El tipo se comprueba con el contenido real del archivo, no con su nombre.
    $info = @getimagesize($_FILES['foto']['tmp_name']);
    $tipos = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($tipos[$info[2]])) {
        echo json_encode(['success' => false, 'message' => 'Formato no permitido. Usa JPG, PNG o WEBP.']); exit();
    }

    $nombre = 'cli_' . $id_cliente . '_' . bin2hex(random_bytes(5)) . '.' . $tipos[$info[2]];
    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $dir . $nombre)) {
        echo json_encode(['success' => false, 'message' => 'No se pudo guardar la foto en el servidor.']); exit();
    }
    $conexion->prepare("UPDATE clientes SET foto_url = :f WHERE id_cliente = :c")->execute([':f' => $nombre, ':c' => $id_cliente]);
    borrarFotoAnterior($dir, $anterior);
    $_SESSION['foto_cliente_portal'] = $nombre;
    echo json_encode(['success' => true, 'foto' => $nombre]);
} catch (PDOException $e) {
    error_log('portal subir_foto_perfil: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar la foto.']);
}
