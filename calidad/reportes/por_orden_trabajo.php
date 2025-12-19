<?php
session_start();

// Verificar si está autorizado
if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
    header('Location: ../index.php');
    exit;
}

// Incluir archivo de configuración
require_once '../../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Procesar el filtro
$orden_trabajo_id = isset($_GET['orden_trabajo_id']) ? (int)$_GET['orden_trabajo_id'] : 0;
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';

// Si no hay fechas especificadas, usar el mes actual
if (empty($fecha_inicio)) {
    $fecha_inicio = date('Y-m-01'); // Primer día del mes actual
}
if (empty($fecha_fin)) {
    $fecha_fin = date('Y-m-t'); // Último día del mes actual
}

// Obtener lista de órdenes de trabajo
$query = "SELECT id, numero_ot, nombre_equipo FROM ordenes_trabajo WHERE activo = 1 ORDER BY numero_ot";
$result = $conn->query($query);
$ordenes_trabajo = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $ordenes_trabajo[] = $row;
    }
}

// Datos para el reporte
$datos_ot = null;
$defectos_por_soldador = [];
$defectos_por_tipo = [];
$total_defectos = 0;
$defectos_resueltos = 0;
$defecto_mas_comun = null;

if ($orden_trabajo_id > 0) {
    // Obtener datos de la orden de trabajo
    $query = "SELECT numero_ot, nombre_equipo FROM ordenes_trabajo WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $orden_trabajo_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $datos_ot = $result->fetch_assoc();
    }
    
    // Consultar defectos por soldador
    $query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre,
                    SUM(dr.cantidad) as total,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) as resueltos,
                    COUNT(DISTINCT r.id) as total_reportes
             FROM defectos_reporte dr
             JOIN soldadores s ON dr.soldador_id = s.id
             JOIN reportes r ON dr.reporte_id = r.id
             WHERE dr.orden_trabajo_id = ? 
                   AND r.fecha_reporte BETWEEN ? AND ?
             GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
             ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $defectos_por_soldador[] = $row;
            $total_defectos += $row['total'];
            $defectos_resueltos += $row['resueltos'];
        }
    }
    
    // Consultar defectos por tipo
    $query = "SELECT td.id, td.nombre, 
                    SUM(dr.cantidad) as total,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) as resueltos
             FROM defectos_reporte dr
             JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
             JOIN reportes r ON dr.reporte_id = r.id
             WHERE dr.orden_trabajo_id = ?
                   AND r.fecha_reporte BETWEEN ? AND ?
             GROUP BY td.id, td.nombre
             ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $defectos_por_tipo[] = $row;
        }
        
        // Determinar el defecto más común
        if (count($defectos_por_tipo) > 0) {
            $defecto_mas_comun = $defectos_por_tipo[0];
        }
    }
    
    // Obtener los reportes que incluyen esta OT
    $query = "SELECT DISTINCT r.id, r.fecha_reporte, c.nombre as cuadrilla_nombre
              FROM defectos_reporte dr
              JOIN reportes r ON dr.reporte_id = r.id
              JOIN cuadrillas c ON r.cuadrilla_id = c.id
              WHERE dr.orden_trabajo_id = ?
                    AND r.fecha_reporte BETWEEN ? AND ?
              ORDER BY r.fecha_reporte DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $reportes = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $reportes[] = $row;
        }
    }
}

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte por Orden de Trabajo - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="../panel.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Calidad
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../panel.php">
                            <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="reportesDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-chart-bar me-1"></i>Reportes
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="por_soldador.php">Por Soldador</a></li>
                            <li><a class="dropdown-item" href="soldadores_evaluados.php">Soldadores Evaluados</a></li>
                            <li><a class="dropdown-item" href="mensual_soldador.php">Mensual por Soldador</a></li>
                            <li><a class="dropdown-item" href="general.php">General</a></li>
                            <li><a class="dropdown-item" href="por_orden_trabajo.php">Por Orden de Trabajo</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../logout.php">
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
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2 class="m-0"><i class="fas fa-project-diagram me-2"></i>Reporte por Orden de Trabajo</h2>
                        <?php if ($orden_trabajo_id > 0): ?>
                            <a href="reporte_pdf.php?tipo=ot&orden_trabajo_id=<?php echo $orden_trabajo_id; ?>&fecha_inicio=<?php echo $fecha_inicio; ?>&fecha_fin=<?php echo $fecha_fin; ?>" 
                               class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="orden_trabajo_id" class="form-label">Orden de Trabajo</label>
                                    <select class="form-select" id="orden_trabajo_id" name="orden_trabajo_id" required>
                                        <option value="">Seleccione una orden de trabajo</option>
                                        <?php foreach ($ordenes_trabajo as $ot): ?>
                                            <option value="<?php echo $ot['id']; ?>" <?php echo $orden_trabajo_id == $ot['id'] ? 'selected' : ''; ?>>
                                                <?php echo $ot['numero_ot'] . ' - ' . $ot['nombre_equipo']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="fecha_inicio" class="form-label">Fecha Inicio</label>
                                    <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="<?php echo $fecha_inicio; ?>" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="fecha_fin" class="form-label">Fecha Fin</label>
                                    <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="<?php echo $fecha_fin; ?>" required>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if ($orden_trabajo_id > 0 && $datos_ot): ?>
                            <div class="alert alert-info">
                                <h4 class="alert-heading">Reporte de defectos por orden de trabajo</h4>
                                <p><strong>Orden de Trabajo:</strong> <?php echo $datos_ot['numero_ot'] . ' - ' . $datos_ot['nombre_equipo']; ?></p>
                                <p><strong>Periodo:</strong> <?php echo date('d/m/Y', strtotime($fecha_inicio)); ?> al <?php echo date('d/m/Y', strtotime($fecha_fin)); ?></p>
                            </div>

                            <?php if ($total_defectos > 0): ?>
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <h4>Resumen</h4>
                                        <table class="table table-bordered">
                                            <tr>
                                                <th class="bg-light">Total de Defectos:</th>
                                                <td><?php echo $total_defectos; ?></td>
                                            </tr>
                                            <tr>
                                                <th class="bg-light">Defectos Resueltos:</th>
                                                <td>
                                                    <?php echo $defectos_resueltos; ?> 
                                                    (<?php echo $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0; ?>%)
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="bg-light">Reportes que incluyen esta OT:</th>
                                                <td><?php echo count($reportes); ?></td>
                                            </tr>
                                            <?php if ($defecto_mas_comun): ?>
                                                <tr>
                                                    <th class="bg-light">Defecto más común:</th>
                                                    <td><?php echo $defecto_mas_comun['nombre'] . ' (' . $defecto_mas_comun['total'] . ')'; ?></td>
                                                </tr>
                                            <?php endif; ?>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <h4>Estado de Defectos</h4>
                                        <div class="chart-container">
                                            <canvas id="chart-estado"></canvas>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <h4>Defectos por Soldador</h4>
                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Soldador</th>
                                                        <th>Clave</th>
                                                        <th>Total</th>
                                                        <th>Resueltos</th>
                                                        <th>Acciones</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($defectos_por_soldador as $soldador): ?>
                                                        <tr>
                                                            <td>
                                                                <strong><?php echo $soldador['ficha']; ?></strong><br>
                                                                <?php echo $soldador['nombre']; ?>
                                                            </td>
                                                            <td><?php echo $soldador['clave_soldador']; ?></td>
                                                            <td><?php echo $soldador['total']; ?></td>
                                                            <td>
                                                                <?php echo $soldador['resueltos']; ?>
                                                                (<?php echo $soldador['total'] > 0 ? round(($soldador['resueltos'] / $soldador['total']) * 100, 1) : 0; ?>%)
                                                            </td>
                                                            <td>
                                                                <a href="por_soldador.php?soldador_id=<?php echo $soldador['id']; ?>&fecha_inicio=<?php echo $fecha_inicio; ?>&fecha_fin=<?php echo $fecha_fin; ?>" 
                                                                   class="btn btn-sm btn-info">
                                                                    <i class="fas fa-search me-1"></i>Ver Detalle
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <h4>Defectos por Tipo</h4>
                                        <div class="chart-container mb-3">
                                            <canvas id="chart-tipos"></canvas>
                                        </div>
                                        
                                        <div class="table-responsive">
                                            <table class="table table-striped table-sm">
                                                <thead>
                                                    <tr>
                                                        <th>Tipo de Defecto</th>
                                                        <th>Total</th>
                                                        <th>Resueltos</th>
                                                        <th>Porcentaje</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($defectos_por_tipo as $defecto): ?>
                                                        <tr>
                                                            <td><?php echo $defecto['nombre']; ?></td>
                                                            <td><?php echo $defecto['total']; ?></td>
                                                            <td><?php echo $defecto['resueltos']; ?></td>
                                                            <td>
                                                                <?php 
                                                                    $porcentaje = $total_defectos > 0 ? round(($defecto['total'] / $total_defectos) * 100, 2) : 0;
                                                                    echo $porcentaje . '%';
                                                                ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <h4>Reportes que incluyen esta Orden de Trabajo</h4>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Fecha</th>
                                                <th>Cuadrilla</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reportes as $reporte): ?>
                                                <tr>
                                                    <td><?php echo $reporte['id']; ?></td>
                                                    <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                                    <td><?php echo $reporte['cuadrilla_nombre']; ?></td>
                                                    <td>
                                                        <a href="../ver_reporte.php?id=<?php echo $reporte['id']; ?>" class="btn btn-sm btn-info">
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
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>No se encontraron defectos para la orden de trabajo en el periodo seleccionado.
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>Seleccione una orden de trabajo para generar el reporte.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <?php if ($orden_trabajo_id > 0 && $total_defectos > 0): ?>
    <script>
        $(document).ready(function() {
            // Gráfica de estado de defectos
            const ctxEstado = document.getElementById('chart-estado').getContext('2d');
            new Chart(ctxEstado, {
                type: 'doughnut',
                data: {
                    labels: ['Resueltos', 'Pendientes'],
                    datasets: [{
                        data: [
                            <?php echo $defectos_resueltos; ?>, 
                            <?php echo $total_defectos - $defectos_resueltos; ?>
                        ],
                        backgroundColor: [
                            'rgba(46, 204, 113, 0.7)',
                            'rgba(243, 156, 18, 0.7)'
                        ],
                        borderColor: [
                            'rgba(39, 174, 96, 1)',
                            'rgba(211, 84, 0, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.formattedValue;
                                    const total = <?php echo $total_defectos; ?>;
                                    const percentage = Math.round((context.raw / total) * 100);
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
            
            // Gráfica de tipos de defectos
            const ctxTipos = document.getElementById('chart-tipos').getContext('2d');
            new Chart(ctxTipos, {
                type: 'pie',
                data: {
                    labels: [
                        <?php foreach ($defectos_por_tipo as $defecto): ?>
                            '<?php echo $defecto['nombre']; ?>',
                        <?php endforeach; ?>
                    ],
                    datasets: [{
                        data: [
                            <?php foreach ($defectos_por_tipo as $defecto): ?>
                                <?php echo $defecto['total']; ?>,
                            <?php endforeach; ?>
                        ],
                        backgroundColor: [
                            'rgba(231, 76, 60, 0.7)',
                            'rgba(52, 152, 219, 0.7)',
                            'rgba(46, 204, 113, 0.7)',
                            'rgba(155, 89, 182, 0.7)',
                            'rgba(243, 156, 18, 0.7)',
                            'rgba(26, 188, 156, 0.7)',
                            'rgba(41, 128, 185, 0.7)',
                            'rgba(230, 126, 34, 0.7)'
                        ],
                        borderColor: [
                            'rgba(192, 57, 43, 1)',
                            'rgba(41, 128, 185, 1)',
                            'rgba(39, 174, 96, 1)',
                            'rgba(142, 68, 173, 1)',
                            'rgba(211, 84, 0, 1)',
                            'rgba(22, 160, 133, 1)',
                            'rgba(34, 102, 153, 1)',
                            'rgba(192, 57, 43, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 15
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.formattedValue;
                                    const total = <?php echo $total_defectos; ?>;
                                    const percentage = Math.round((context.raw / total) * 100);
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>