<?php
// Archivo para cerrar sesión
session_start();

// Limpiar todas las variables de sesión
$_SESSION = array();

// Destruir la sesión
session_destroy();

// Redirigir al inicio
header("Location: login.php");
exit;
?>