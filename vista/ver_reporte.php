<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Verificar que se proporcionó un ID de reporte
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$reporte_id = (int)$_GET['id'];

// Conectar a la base de datos
$conn = conectarDB();

// Obtener datos del reporte
$query = "SELECT r.id, r.fecha_reporte, r.comentarios, r.firma_digital, 
                 c.nombre AS cuadrilla_nombre,
                 u.nombre AS inspector_nombre
          FROM reportes r
          JOIN cuadrillas c ON r.cuadrilla_id = c.id
          JOIN usuarios u ON r.inspector_id = u.id
          WHERE r.id = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

// Verificar si el reporte existe
if ($result->num_rows === 0) {
    $conn->close();
    header('Location: index.php');
    exit;
}

$reporte = $result->fetch_assoc();

// Obtener los defectos del reporte
$query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                 s.ficha AS soldador_ficha, s.clave_soldador, s.nombre AS soldador_nombre, s.id as soldador_id,
                 ot.numero_ot, ot.nombre_equipo, ot.id as orden_trabajo_id,
                 td.nombre AS tipo_defecto, td.id as tipo_defecto_id
          FROM defectos_reporte dr
          JOIN soldadores s ON dr.soldador_id = s.id
          JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
          JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
          WHERE dr.reporte_id = ?
          ORDER BY ot.numero_ot, s.nombre, td.nombre";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

$defectos = [];
while ($row = $result->fetch_assoc()) {
    $defectos[] = $row;
}

// Obtener el total de defectos
$total_defectos = 0;
$defectos_resueltos = 0;
foreach ($defectos as $defecto) {
    $total_defectos += $defecto['cantidad'];
    if ($defecto['resuelto']) {
        $defectos_resueltos += $defecto['cantidad'];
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
    <title>Ver Reporte #<?php echo $reporte_id; ?> - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Vista
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">
                            <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">
                            <i class="fas fa-home me-1"></i>Inicio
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
                        <h2 class="m-0"><i class="fas fa-file-alt me-2"></i>Reporte de Defectos #<?php echo $reporte_id; ?></h2>
                        <div>
                            <a href="buscar_reportes.php" class="btn btn-primary">
                                <i class="fas fa-search me-1"></i>Buscar Reportes
                            </a>
                            <a href="generar_pdf.php?id=<?php echo $reporte_id; ?>" class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h4>Información General</h4>
                                <table class="table table-bordered">
                                    <tr>
                                        <th class="bg-light" width="40%">Fecha del Reporte:</th>
                                        <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Cuadrilla:</th>
                                        <td><?php echo $reporte['cuadrilla_nombre']; ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Inspector:</th>
                                        <td><?php echo $reporte['inspector_nombre']; ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Total de Defectos:</th>
                                        <td>
                                            <span class="badge bg-primary rounded-pill">
                                                <?php echo $total_defectos; ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Defectos Resueltos:</th>
                                        <td>
                                            <span class="badge bg-success rounded-pill">
                                                <?php echo $defectos_resueltos; ?> 
                                                (<?php echo $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0; ?>%)
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                                
                                <?php if (!empty($reporte['comentarios'])): ?>
                                    <h4 class="mt-4">Comentarios</h4>
                                    <div class="border p-3 rounded">
                                        <?php echo nl2br(htmlspecialchars($reporte['comentarios'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <?php if (!empty($reporte['firma_digital'])): ?>
                                    <h4>Firma del Supervisor</h4>
                                    <div class="border p-2 text-center">
                                        <img src="<?php echo $reporte['firma_digital']; ?>" alt="Firma Digital" class="img-fluid" style="max-height: 150px;">
                                    </div>
                                <?php endif; ?>
                                
                                <h4 class="mt-4">Gráfica de Progreso</h4>
                                <div class="chart-container">
                                    <canvas id="chart-progreso"></canvas>
                                </div>
                            </div>
                        </div>

                        <h4>Defectos Registrados</h4>
                        <?php if (count($defectos) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Orden de Trabajo</th>
                                            <th>Equipo</th>
                                            <th>Soldador</th>
                                            <th>Tipo de Defecto</th>
                                            <th>Cantidad</th>
                                            <th>Estado</th>
                                            <th>Comentario</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($defectos as $defecto): ?>
                                            <tr>
                                                <td><?php echo $defecto['numero_ot']; ?></td>
                                                <td><?php echo $defecto['nombre_equipo']; ?></td>
                                                <td>
                                                    <div><strong>Ficha:</strong> <?php echo $defecto['soldador_ficha']; ?></div>
                                                    <div><strong>Clave:</strong> <?php echo $defecto['clave_soldador']; ?></div>
                                                    <div><strong>Nombre:</strong> <?php echo $defecto['soldador_nombre']; ?></div>
                                                </td>
                                                <td><?php echo $defecto['tipo_defecto']; ?></td>
                                                <td class="text-center"><?php echo $defecto['cantidad']; ?></td>
                                                <td class="text-center">
                                                    <?php if ($defecto['resuelto']): ?>
                                                        <span class="badge bg-success">Resuelto</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark">Pendiente</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo $defecto['comentario']; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>No hay defectos registrados en este reporte.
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
    
    <script>
        $(document).ready(function() {
            // Gráfica de progreso
            const progresoCtx = document.getElementById('chart-progreso').getContext('2d');
            new Chart(progresoCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Resueltos', 'Pendientes'],
                    datasets: [{
                        data: [<?php echo $defectos_resueltos; ?>, <?php echo $total_defectos - $defectos_resueltos; ?>],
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
                        title: {
                            display: true,
                            text: 'Estado de Defectos'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.formattedValue;
                                    const total = <?php echo $total_defectos > 0 ? $total_defectos : 1; ?>;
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
</body>
</html>