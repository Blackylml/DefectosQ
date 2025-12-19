<?php
// Iniciar sesión para usar verificación de inspector
session_start();

// Incluir archivo de configuración
require_once '../config/config.php';

// Verificar si el inspector está autenticado
$inspector_autenticado = isset($_SESSION['inspector_verificado']) && $_SESSION['inspector_verificado'] === true;
$inspector_id = $inspector_autenticado ? $_SESSION['inspector_id'] : 0;

// Si no está autenticado, redirigir a la página de login
if (!$inspector_autenticado) {
    header('Location: login.php');
    exit;
}

// Conectar a la base de datos
$conn = conectarDB();

// Obtener información del inspector
$nombre_inspector = '';
if ($inspector_id > 0) {
    $query = "SELECT nombre FROM usuarios WHERE id = ? AND rol_id = 1 AND activo = 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $inspector_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();
        $nombre_inspector = $row['nombre'];
    }
}

// Consultar reportes recientes del inspector autenticado
$query = "SELECT r.id, r.fecha_reporte, c.nombre as cuadrilla, 
          (SELECT COUNT(*) FROM defectos_reporte WHERE reporte_id = r.id) as total_defectos
          FROM reportes r
          JOIN cuadrillas c ON r.cuadrilla_id = c.id
          WHERE r.inspector_id = ?
          ORDER BY r.fecha_registro DESC
          LIMIT 10";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $inspector_id);
$stmt->execute();
$result = $stmt->get_result();
$reportes_recientes = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $reportes_recientes[] = $row;
    }
}

// Obtener estadísticas del inspector actual
$semana_actual = date('W');
$anio_actual = date('Y');

// Total de reportes de la semana del inspector
$query = "SELECT COUNT(*) as total FROM reportes 
          WHERE WEEK(fecha_reporte) = ? AND YEAR(fecha_reporte) = ? AND inspector_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $semana_actual, $anio_actual, $inspector_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$reportes_semana = $row['total'];

// Total de defectos de la semana del inspector
$query = "SELECT SUM(dr.cantidad) as total 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE WEEK(r.fecha_reporte) = ? AND YEAR(r.fecha_reporte) = ? AND r.inspector_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $semana_actual, $anio_actual, $inspector_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$defectos_semana = $row['total'] ?: 0;

// Total de soldadores evaluados esta semana por este inspector
$query = "SELECT COUNT(DISTINCT dr.soldador_id) as total 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE WEEK(r.fecha_reporte) = ? AND YEAR(r.fecha_reporte) = ? AND r.inspector_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $semana_actual, $anio_actual, $inspector_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$soldadores_evaluados = $row['total'];

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Inspector - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Inspector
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
                        <h2 class="m-0"><i class="fas fa-search me-2"></i>Panel de Inspector: <?php echo htmlspecialchars($nombre_inspector); ?></h2>
                    </div>
                    <div class="card-body">
                        <!-- Estadísticas -->
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="dashboard-stat stat-primary">
                                    <h2><?php echo $reportes_semana; ?></h2>
                                    <p>Reportes esta Semana</p>
                                    <i class="fas fa-clipboard-list fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="dashboard-stat stat-warning">
                                    <h2><?php echo $defectos_semana; ?></h2>
                                    <p>Defectos Registrados</p>
                                    <i class="fas fa-exclamation-triangle fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="dashboard-stat stat-success">
                                    <h2><?php echo $soldadores_evaluados; ?></h2>
                                    <p>Soldadores Evaluados</p>
                                    <i class="fas fa-users fa-2x"></i>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-4">
                            <div class="col-md-12 d-grid gap-2">
                                <a href="crear_reporte.php" class="btn btn-success btn-lg">
                                    <i class="fas fa-file-medical me-2"></i>Crear Nuevo Reporte
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h3 class="m-0"><i class="fas fa-clipboard-list me-2"></i>Mis Reportes Recientes</h3>
                    </div>
                    <div class="card-body">
                        <?php if (count($reportes_recientes) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Fecha</th>
                                            <th>Cuadrilla</th>
                                            <th>Total Defectos</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reportes_recientes as $reporte): ?>
                                            <tr>
                                                <td><?php echo $reporte['id']; ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                                <td><?php echo $reporte['cuadrilla']; ?></td>
                                                <td>
                                                    <span class="badge bg-primary rounded-pill">
                                                        <?php echo $reporte['total_defectos']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="ver_reporte.php?id=<?php echo $reporte['id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="fas fa-eye"></i> Ver
                                                    </a>
                                                    <a href="reporte_pdf.php?id=<?php echo $reporte['id']; ?>" class="btn btn-sm btn-secondary" target="_blank">
                                                        <i class="fas fa-file-pdf"></i> PDF
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="mt-3 text-end">
                                <a href="reportes_anteriores.php" class="btn btn-outline-primary">
                                    <i class="fas fa-list me-1"></i>Ver todos mis reportes
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>No has creado reportes recientes.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="../assets/js/scripts.js"></script>
</body>
</html>