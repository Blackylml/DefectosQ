<?php
// config.php - Archivo de configuración de la base de datos
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', 'fami123.');
define('DB_NAME', 'sistema_defectos_soldadura');

// Crear conexión
function conectarDB() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    // Verificar conexión
    if ($conn->connect_error) {
        die("Error de conexión: " . $conn->connect_error);
    }
    
    // Establecer charset
    $conn->set_charset("utf8");
    
    return $conn;
}

// Función para limpiar entradas
function limpiarDato($conn, $dato) {
    return $conn->real_escape_string(trim($dato));
}

// Función para verificar si es usuario de calidad
function esUsuarioCalidad() {
    session_start();
    if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
        return false;
    }
    return true;
}

// Función para verificar si es usuario inspector
function esUsuarioInspector() {
    session_start();
    if (!isset($_SESSION['inspector_autorizado']) || $_SESSION['inspector_autorizado'] !== true) {
        return false;
    }
    return true;
}

// Función para obtener la semana del año de una fecha
function obtenerNumeroSemana($fecha) {
    return date('W', strtotime($fecha));
}

// Función para obtener el mes de una fecha
function obtenerNumeroMes($fecha) {
    return date('n', strtotime($fecha));
}

// Función para obtener el año de una fecha
function obtenerAnio($fecha) {
    return date('Y', strtotime($fecha));
}

// Función para formatear fecha
function formatearFecha($fecha) {
    return date('d/m/Y', strtotime($fecha));
}
?>