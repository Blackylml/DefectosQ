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

// Obtener la semana actual si no se especifica
$semana_actual = date('W');
$anio_actual = date('Y');

// Procesar el filtro
$semana = isset($_GET['semana']) ? (int)$_GET['semana'] : $semana_actual;
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : $anio_actual;

// Calcular fechas de inicio y fin de la semana seleccionada
$fecha_inicio = new DateTime();
$fecha_inicio->setISODate($anio, $semana, 1); // 1 = lunes
$fecha_fin = clone $fecha_inicio;
$fecha_fin->modify('+6 days'); // +6 días = domingo

$fecha_inicio_str = $fecha_inicio->format('Y-m-d');
$fecha_fin_str = $fecha_fin->format('Y-m-d');

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Procesar el formulario para guardar razones de no evaluación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_razones'])) {
    // Recorrer las razones enviadas
    if (isset($_POST['razon']) && is_array($_POST['razon'])) {
        $usuario_calidad_id = 1; // En un sistema real, esto vendría de la sesión
        
        foreach ($_POST['razon'] as $soldador_id => $razon) {
            if (!empty($razon)) {
                // Verificar si ya existe una razón para este soldador en esta semana
                $query = "SELECT id FROM razones_no_evaluacion 
                          WHERE soldador_id = ? AND semana = ? AND año = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("iii", $soldador_id, $semana, $anio);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    // Actualizar razón existente
                    $row = $result->fetch_assoc();
                    $razon_id = $row['id'];
                    
                    $query = "UPDATE razones_no_evaluacion 
                              SET razon = ?, usuario_calidad_id = ?
                              WHERE id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->bind_param("sii", $razon, $usuario_calidad_id, $razon_id);
                } else {
                    // Insertar nueva razón
                    $query = "INSERT INTO razones_no_evaluacion 
                              (soldador_id, semana, año, razon, usuario_calidad_id)
                              VALUES (?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($query);
                    $stmt->bind_param("iiisi", $soldador_id, $semana, $anio, $razon, $usuario_calidad_id);
                }
                
                $stmt->execute();
            }
        }
        
        $mensaje = "Razones guardadas exitosamente";
        $tipo_mensaje = "success";
    }
}

// Obtener todos los soldadores activos
$query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$soldadores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores[] = $row;
    }
}

// Obtener los soldadores evaluados en la semana seleccionada
$query = "SELECT DISTINCT dr.soldador_id 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE r.fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio_str, $fecha_fin_str);
$stmt->execute();
$result = $stmt->get_result();

$soldadores_evaluados = [];
while ($row = $result->fetch_assoc()) {
    $soldadores_evaluados[] = $row['soldador_id'];
}

// Obtener razones de no evaluación
$query = "SELECT soldador_id, razon 
          FROM razones_no_evaluacion
          WHERE semana = ? AND año = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $semana, $anio);
$stmt->execute();
$result = $stmt->get_result();

$razones = [];
while ($row = $result->fetch_assoc()) {
    $razones[$row['soldador_id']] = $row['razon'];
}

// Calcular estadísticas
$total_soldadores = count($soldadores);
$total_evaluados = count($soldadores_evaluados);
$total_no_evaluados = $total_soldadores - $total_evaluados;
$porcentaje_evaluados = $total_soldadores > 0 ? round(($total_evaluados / $total_soldadores) * 100, 2) : 0;
$porcentaje_no_evaluados = 100 - $porcentaje_evaluados;

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Soldadores Evaluados - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .chart-container {
            position: relative;
            height: 400px;
            width: 100%;
            margin: 0 auto;
        }
        
        @media (max-width: 992px) {
            .chart-container {
                height: 350px;
            }
        }
        
        @media (max-width: 576px) {
            .chart-container {
                height: 300px;
            }
        }
    </style>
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
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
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
                        <h2 class="m-0"><i class="fas fa-clipboard-check me-2"></i>Reporte de Soldadores Evaluados</h2>
                        <a href="reporte_pdf.php?tipo=evaluados&semana=<?php echo $semana; ?>&anio=<?php echo $anio; ?>" 
                           class="btn btn-secondary" target="_blank">
                            <i class="fas fa-file-pdf me-1"></i>Generar PDF
                        </a>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="semana" class="form-label">Semana</label>
                                    <input type="number" class="form-control" id="semana" name="semana" min="1" max="53" value="<?php echo $semana; ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="anio" class="form-label">Año</label>
                                    <input type="number" class="form-control" id="anio" name="anio" min="2020" max="<?php echo date('Y'); ?>" value="<?php echo $anio; ?>" required>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="alert alert-info">
                            <h4 class="alert-heading">Reporte de soldadores evaluados</h4>
                            <p><strong>Periodo:</strong> <?php echo $fecha_inicio->format('d/m/Y'); ?> al <?php echo $fecha_fin->format('d/m/Y'); ?> (Semana <?php echo $semana; ?> del año <?php echo $anio; ?>)</p>
                        </div>

                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h4>Resumen</h4>
                                <table class="table table-bordered">
                                    <tr>
                                        <th class="bg-light">Total de Soldadores:</th>
                                        <td><?php echo $total_soldadores; ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Soldadores Evaluados:</th>
                                        <td>
                                            <?php echo $total_evaluados; ?> 
                                            (<?php echo $porcentaje_evaluados; ?>%)
                                        </td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Soldadores No Evaluados:</th>
                                        <td>
                                            <?php echo $total_no_evaluados; ?> 
                                            (<?php echo $porcentaje_no_evaluados; ?>%)
                                        </td>
                                    </tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h4>Gráfica</h4>
                                <div class="chart-container">
                                    <canvas id="chart-evaluados"></canvas>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Gráfica a pantalla completa -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h4 class="m-0">Proporción de Soldadores Evaluados vs No Evaluados</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container" style="height: 500px;">
                                            <canvas id="chart-evaluados-completo"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h4>Detalle de Soldadores</h4>
                        <form method="post" action="">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Ficha</th>
                                            <th>Clave de Soldador</th>
                                            <th>Nombre</th>
                                            <th>Estado</th>
                                            <th>Razón (si no fue evaluado)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($soldadores as $soldador): ?>
                                            <?php $evaluado = in_array($soldador['id'], $soldadores_evaluados); ?>
                                            <tr>
                                                <td><?php echo $soldador['ficha']; ?></td>
                                                <td><?php echo $soldador['clave_soldador']; ?></td>
                                                <td><?php echo $soldador['nombre']; ?></td>
                                                <td>
                                                    <?php if ($evaluado): ?>
                                                        <span class="badge bg-success">Evaluado</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">No Evaluado</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!$evaluado): ?>
                                                        <input type="text" class="form-control form-control-sm" 
                                                               name="razon[<?php echo $soldador['id']; ?>]" 
                                                               value="<?php echo isset($razones[$soldador['id']]) ? $razones[$soldador['id']] : ''; ?>"
                                                               placeholder="Ingrese la razón">
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-3">
                                <button type="submit" name="guardar_razones" value="1" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i>Guardar Razones
                                </button>
                            </div>
                        </form>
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
            // Configuración común para las gráficas
            const dataPie = {
                labels: ['Evaluados', 'No Evaluados'],
                datasets: [{
                    data: [<?php echo $total_evaluados; ?>, <?php echo $total_no_evaluados; ?>],
                    backgroundColor: [
                        'rgba(46, 204, 113, 0.7)',
                        'rgba(231, 76, 60, 0.7)'
                    ],
                    borderColor: [
                        'rgba(39, 174, 96, 1)',
                        'rgba(192, 57, 43, 1)'
                    ],
                    borderWidth: 1
                }]
            };
            
            const optionsPie = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            font: {
                                size: 14
                            }
                        }
                    },
                    tooltip: {
                        titleFont: {
                            size: 16
                        },
                        bodyFont: {
                            size: 14
                        },
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.formattedValue;
                                const dataset = context.dataset;
                                const total = dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((context.raw / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                }
            };
            
            // Crear gráfica pequeña original
            const ctx = document.getElementById('chart-evaluados').getContext('2d');
            new Chart(ctx, {
                type: 'pie',
                data: dataPie,
                options: {
                    ...optionsPie,
                    plugins: {
                        ...optionsPie.plugins,
                        title: {
                            display: false
                        }
                    }
                }
            });
            
            // Crear gráfica a pantalla completa
            const ctxCompleto = document.getElementById('chart-evaluados-completo').getContext('2d');
            new Chart(ctxCompleto, {
                type: 'doughnut', // Cambiamos a tipo doughnut para variedad visual
                data: dataPie,
                options: {
                    ...optionsPie,
                    plugins: {
                        ...optionsPie.plugins,
                        title: {
                            display: true,
                            text: 'Proporción de Soldadores Evaluados vs No Evaluados',
                            font: {
                                size: 18,
                                weight: 'bold'
                            },
                            padding: {
                                top: 10,
                                bottom: 20
                            }
                        },
                        datalabels: {
                            color: '#fff',
                            anchor: 'center',
                            align: 'center',
                            formatter: (value, ctx) => {
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${percentage}%`;
                            },
                            font: {
                                weight: 'bold',
                                size: 16
                            }
                        }
                    },
                    cutout: '50%',
                    radius: '90%',
                    layout: {
                        padding: 20
                    }
                }
            });
        });
    </script>
</body>
</html>