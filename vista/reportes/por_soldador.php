<?php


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
$soldador_id = isset($_GET['soldador_id']) ? (int)$_GET['soldador_id'] : 0;

// Calcular fechas de inicio y fin de la semana seleccionada
$fecha_inicio = new DateTime();
$fecha_inicio->setISODate($anio, $semana, 1); // 1 = lunes
$fecha_fin = clone $fecha_inicio;
$fecha_fin->modify('+6 days'); // +6 días = domingo

$fecha_inicio_str = $fecha_inicio->format('Y-m-d');
$fecha_fin_str = $fecha_fin->format('Y-m-d');

// Obtener lista de soldadores
$query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$soldadores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores[] = $row;
    }
}

// Obtener datos del reporte
$datos_reporte = [];
$datos_grafica = [];
$total_defectos = 0;
$defecto_mas_comun = null;
$defecto_menos_comun = null;

if ($soldador_id > 0) {
    // Obtener los datos del soldador seleccionado
   $query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE id = ?";
   $stmt = $conn->prepare($query);
   $stmt->bind_param("i", $soldador_id);
   $stmt->execute();
   $result = $stmt->get_result();

   if ($result->num_rows === 0) {
       // No se encontró el soldador
   } else {
       $soldador_actual = $result->fetch_assoc();
   }
    
    // Obtener defectos por tipo para el soldador en la semana seleccionada
    $query = "SELECT td.id, td.nombre AS tipo_defecto, 
                    SUM(dr.cantidad) AS total,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS resueltos
             FROM defectos_reporte dr
             JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
             JOIN reportes r ON dr.reporte_id = r.id
             WHERE dr.soldador_id = ? 
                   AND r.fecha_reporte BETWEEN ? AND ?
             GROUP BY td.id, td.nombre
             ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $datos_reporte[] = $row;
            $total_defectos += $row['total'];
            
            // Datos para la gráfica
            $datos_grafica[] = [
                'tipo' => $row['tipo_defecto'],
                'total' => (int)$row['total'],
                'resueltos' => (int)$row['resueltos'],
                'pendientes' => (int)$row['total'] - (int)$row['resueltos']
            ];
        }
        
        // Determinar el defecto más y menos común
        $defecto_mas_comun = $datos_reporte[0];
        $defecto_menos_comun = $datos_reporte[count($datos_reporte) - 1];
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
    <title>Reporte de Defectos por Soldador - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .chart-container {
            position: relative;
            height: 500px;
            width: 100%;
            margin: 0 auto;
        }
        
        /* Para hacer la gráfica scrolleable horizontalmente si hay muchos datos */
        @media (max-width: 992px) {
            .chart-container {
                overflow-x: auto;
                overflow-y: hidden;
                min-width: 800px; /* Asegura que la gráfica mantenga un ancho mínimo */
            }
            
            .card-body {
                overflow-x: auto;
                padding: 1rem 0.5rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="../index.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Vista
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">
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
                        <h2 class="m-0"><i class="fas fa-user me-2"></i>Reporte de Defectos por Soldador</h2>
                        <?php if ($soldador_id > 0): ?>
                            <a href="reporte_pdf.php?tipo=soldador&soldador_id=<?php echo $soldador_id; ?>&semana=<?php echo $semana; ?>&anio=<?php echo $anio; ?>" 
                               class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="soldador_id" class="form-label">Soldador</label>
                                    <select class="form-select" id="soldador_id" name="soldador_id" required>
                                        <option value="">Seleccione un soldador</option>
                                        <?php foreach ($soldadores as $soldador_item): ?>
                                            <option value="<?php echo $soldador_item['id']; ?>" <?php echo $soldador_id == $soldador_item['id'] ? 'selected' : ''; ?>>
                                                <?php echo $soldador_item['ficha'] . ' - ' . $soldador_item['clave_soldador'] . ' - ' . $soldador_item['nombre']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                               <div class="col-md-3">
    <label for="semana" class="form-label">Semana</label>
    <select class="form-select" id="semana" name="semana" required>
        <?php
        // Generar opciones para todas las semanas del año
        $max_semanas = date("W", mktime(0, 0, 0, 12, 28, $anio)); // Número máximo de semanas en el año
        
        for ($i = 1; $i <= $max_semanas; $i++) {
            // Calcular fecha inicio y fin de cada semana
            $fecha_inicio_sem = new DateTime();
            $fecha_inicio_sem->setISODate($anio, $i, 1); // 1 = lunes
            
            $fecha_fin_sem = clone $fecha_inicio_sem;
            $fecha_fin_sem->modify('+6 days'); // +6 días = domingo
            
            // Formatear fechas
            $periodo = $fecha_inicio_sem->format('d/m') . ' - ' . $fecha_fin_sem->format('d/m');
            
            // Crear opción
            $selected = ($semana == $i) ? 'selected' : '';
            echo "<option value=\"$i\" $selected>Semana $i ($periodo)</option>";
        }
        ?>
    </select>
</div>
                                <div class="col-md-3">
                                    <label for="anio" class="form-label">Año</label>
                                    <input type="number" class="form-control" id="anio" name="anio" min="2020" max="<?php echo date('Y'); ?>" value="<?php echo $anio; ?>" required>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if ($soldador_id > 0): ?>
                            
                            <div class="alert alert-info">
                                <h4 class="alert-heading">Reporte de soldadura diario</h4>
                                <p><strong>Soldador:</strong> <?php echo $soldador_actual['ficha'] . ' - ' . $soldador_actual['clave_soldador'] . ' - ' . $soldador_actual['nombre']; ?></p>
                                <p><strong>Periodo:</strong> <?php echo $fecha_inicio->format('d/m/Y'); ?> al <?php echo $fecha_fin->format('d/m/Y'); ?> (Semana <?php echo $semana; ?> del año <?php echo $anio; ?>)</p>
                            </div>

                            <?php if (count($datos_reporte) > 0): ?>
                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <h4>Resumen de Defectos</h4>
                                        <table class="table table-bordered">
                                            <tr>
                                                <th class="bg-light">Total de Defectos:</th>
                                                <td><?php echo $total_defectos; ?></td>
                                            </tr>
                                            <tr>
                                                <th class="bg-light">Defecto más común:</th>
                                                <td><?php echo $defecto_mas_comun['tipo_defecto'] . ' (' . $defecto_mas_comun['total'] . ')'; ?></td>
                                            </tr>
                                            <tr>
                                                <th class="bg-light">Defecto menos común:</th>
                                                <td><?php echo $defecto_menos_comun['tipo_defecto'] . ' (' . $defecto_menos_comun['total'] . ')'; ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <div class="card">
                                            <div class="card-header">
                                                <h4 class="m-0">Gráfica de Defectos</h4>
                                            </div>
                                            <div class="card-body">
                                                <div class="chart-container">
                                                    <canvas id="chart-defectos"></canvas>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h4>Detalle de Defectos</h4>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>Tipo de Defecto</th>
                                                <th>Total</th>
                                                <th>Resueltos</th>
                                                <th>Pendientes</th>
                                                <th>Porcentaje</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($datos_reporte as $dato): ?>
                                                <tr>
                                                    <td><?php echo $dato['tipo_defecto']; ?></td>
                                                    <td><?php echo $dato['total']; ?></td>
                                                    <td><?php echo $dato['resueltos']; ?></td>
                                                    <td><?php echo $dato['total'] - $dato['resueltos']; ?></td>
                                                    <td>
                                                        <?php echo round(($dato['total'] / $total_defectos) * 100, 2); ?>%
                                                        <div class="progress">
                                                            <div class="progress-bar progress-bar-custom" role="progressbar" 
                                                                 style="width: <?php echo ($dato['total'] / $total_defectos) * 100; ?>%"></div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>No se encontraron defectos para el soldador en el periodo seleccionado.
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>Seleccione un soldador para generar el reporte.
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
    
    <?php if ($soldador_id > 0 && count($datos_grafica) > 0): ?>
    <script>
        $(document).ready(function() {
            // Datos para la gráfica
            const datosGrafica = <?php echo json_encode($datos_grafica); ?>;
            
            // Preparar datos para Chart.js
            const labels = datosGrafica.map(item => item.tipo);
            const totales = datosGrafica.map(item => item.total);
            const resueltos = datosGrafica.map(item => item.resueltos);
            const pendientes = datosGrafica.map(item => item.pendientes);
            
            // Crear gráfica de barras
            const ctx = document.getElementById('chart-defectos').getContext('2d');
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Defectos Totales',
                            data: totales,
                            backgroundColor: 'rgba(231, 76, 60, 0.7)',
                            borderColor: 'rgba(192, 57, 43, 1)',
                            borderWidth: 1
                        },
                        {
                            label: 'Defectos Resueltos',
                            data: resueltos,
                            backgroundColor: 'rgba(46, 204, 113, 0.7)',
                            borderColor: 'rgba(39, 174, 96, 1)',
                            borderWidth: 1
                        },
                        {
                            label: 'Defectos Pendientes',
                            data: pendientes,
                            backgroundColor: 'rgba(243, 156, 18, 0.7)',
                            borderColor: 'rgba(211, 84, 0, 1)',
                            borderWidth: 1
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                font: {
                                    size: 14
                                }
                            }
                        },
                        title: {
                            display: true,
                            text: 'Defectos por Tipo',
                            font: {
                                size: 18,
                                weight: 'bold'
                            },
                            padding: {
                                top: 10,
                                bottom: 20
                            }
                        },
                        tooltip: {
                            titleFont: {
                                size: 14
                            },
                            bodyFont: {
                                size: 14
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                font: {
                                    size: 12
                                }
                            },
                            title: {
                                display: true,
                                text: 'Cantidad de Defectos',
                                font: {
                                    size: 14,
                                    weight: 'bold'
                                }
                            }
                        },
                        x: {
                            ticks: {
                                autoSkip: false,
                                maxRotation: 45,
                                minRotation: 45,
                                font: {
                                    size: 12
                                }
                            }
                        }
                    },
                    layout: {
                        padding: {
                            bottom: 30
                        }
                    }
                }
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>