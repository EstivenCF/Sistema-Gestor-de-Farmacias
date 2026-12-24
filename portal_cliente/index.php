<?php
// portal_cliente/index.php — punto de entrada del portal.
// Con sesión va al catálogo; sin sesión, al login.
if (session_status() === PHP_SESSION_NONE) session_start();
header('Location: frontend/' . (isset($_SESSION['id_cliente_portal']) ? 'inicio.php' : 'login.php'));
exit();
