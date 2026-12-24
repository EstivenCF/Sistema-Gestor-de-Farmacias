<?php
// portal_cliente/backend/_columnas.php
// Agrega, una sola vez por sesión, las columnas que usa el portal y que las
// instalaciones antiguas todavía no tienen. Es seguro repetirlo (IF NOT EXISTS).

function portalAsegurarColumnas(PDO $conexion): void {
    if (!empty($_SESSION['pv_columnas_ok'])) return;
    try {
        $conexion->exec("ALTER TABLE direcciones ADD COLUMN IF NOT EXISTS titulo VARCHAR(40)");
        $conexion->exec("ALTER TABLE clientes ADD COLUMN IF NOT EXISTS foto_url VARCHAR(255)");
        $_SESSION['pv_columnas_ok'] = true;
    } catch (PDOException $e) {
        error_log('portal _columnas: ' . $e->getMessage());
    }
}
