<?php
session_start();

// Verificar si está autorizado
if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
    header('Location: index.php');
    exit;
}

// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Consultar estadísticas
$stats = [
    'soldadores' => 0,
    'ordenes_trabajo' => 0,
    'tipos_defectos' => 0,
    'reportes_semana' => 0
];

// Obtener el número de soldadores
$query = "SELECT COUNT(*) AS total FROM soldadores WHERE activo = 1";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
    $stats['soldadores'] = $row['total'];
}

// Obtener el número de órdenes de trabajo
$query = "SELECT COUNT(*) AS total FROM ordenes_trabajo WHERE activo = 1";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
    $stats['ordenes_trabajo'] = $row['total'];
}

// Obtener el número de tipos de defectos
$query = "SELECT COUNT(*) AS total FROM tipos_defectos WHERE activo = 1";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
    $stats['tipos_defectos'] = $row['total'];
}

// Obtener la fecha actual con formato Y-m-d
$fecha_actual = date('Y-m-d');

// Obtener el primer día de la semana (lunes)
$primer_dia_semana = date('Y-m-d', strtotime('monday this week', strtotime($fecha_actual)));

// Obtener el último día de la semana (domingo)
$ultimo_dia_semana = date('Y-m-d', strtotime('sunday this week', strtotime($fecha_actual)));

// Consulta para obtener reportes de la semana actual usando rango de fechas
$query = "SELECT COUNT(*) AS total FROM reportes 
          WHERE fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $primer_dia_semana, $ultimo_dia_semana);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $stats['reportes_semana'] = $row['total'];
}

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Calidad - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="panel.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Calidad
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">
                            <i class="fas fa-home me-1"></i>Inicio
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i>Salir
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h2 class="m-0"><i class="fas fa-tachometer-alt me-2"></i>Dashboard de Calidad</h2>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <!-- Estadísticas -->
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-primary">
                                    <h2><?php echo $stats['soldadores']; ?></h2>
                                    <p>Soldadores Activos</p>
                                    <i class="fas fa-users fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-secondary">
                                    <h2><?php echo $stats['ordenes_trabajo']; ?></h2>
                                    <p>Órdenes de Trabajo</p>
                                    <i class="fas fa-clipboard-list fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-warning">
                                    <h2><?php echo $stats['tipos_defectos']; ?></h2>
                                    <p>Tipos de Defectos</p>
                                    <i class="fas fa-exclamation-triangle fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-success">
                                    <h2><?php echo $stats['reportes_semana']; ?></h2>
                                    <p>Reportes Esta Semana</p>
                                    <i class="fas fa-file-alt fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Módulo de Administración -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="m-0"><i class="fas fa-cog me-2"></i>Administración</h3>
                    </div>
                    <div class="card-body">
                        <div class="list-group">
                            <a href="admin/soldadores.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-user-hard-hat me-2"></i>Gestión de Soldadores
                            </a>
                            <a href="admin/ordenes_trabajo.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-clipboard-list me-2"></i>Gestión de Órdenes de Trabajo
                            </a>
                            <a href="admin/tipos_defectos.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-exclamation-triangle me-2"></i>Gestión de Tipos de Defectos
                            </a>
                            <a href="admin/usuarios.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-users-cog me-2"></i>Gestión de Usuarios
                            </a>
                            <a href="edicion_defectos.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-edit me-2"></i>Edición de Estados de Defectos
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Módulo de Reportes -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="m-0"><i class="fas fa-chart-bar me-2"></i>Reportes</h3>
                    </div>
                    <div class="card-body">
                        <div class="list-group">
                            <a href="reportes/por_soldador.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-user me-2"></i>Reporte de Defectos por Soldador (Semanal)
                            </a>
                            <a href="reportes/defectossoldadoresxsemana.php" class="list-group-item list-group-item-action">
    <i class="fas fa-exclamation-circle me-2"></i>Defectos por todos los soldadores por Semana
</a>
                            <a href="reportes/soldadores_evaluados.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-clipboard-check me-2"></i>Reporte de Soldadores Evaluados
                            </a>
                            <a href="reportes/mensual_soldador.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-calendar-alt me-2"></i>Reporte Mensual por Soldador
                            </a>
                             <a href="reportes/consolidado_defectos.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-clipboard-check me-2"></i>Reporte de defectos mensual (todos los soldadores)
                            </a>
                            <a href="reportes/general.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-chart-line me-2"></i>Reporte General (Semana/Mes/Año)
                            </a>
                              <a href="reportes/por_inspector.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-user me-2"></i>Ver reportes por inspector 
                            </a>
                            <a href="reportes/por_orden_trabajo.php" class="list-group-item list-group-item-action">
                                <i class="fas fa-project-diagram me-2"></i>Reporte por Orden de Trabajo
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="../assets/js/scripts.js"></script>
</body>
</html>