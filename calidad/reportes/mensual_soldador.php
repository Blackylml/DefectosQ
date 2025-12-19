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

// Obtener el mes y año actuales si no se especifican
$mes_actual = date('n');
$anio_actual = date('Y');

// Procesar el filtro
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : $mes_actual;
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : $anio_actual;
$soldador_id = isset($_GET['soldador_id']) ? (int)$_GET['soldador_id'] : 0;

// Obtener nombre del mes
$nombres_meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

// Obtener lista de soldadores
$query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$soldadores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores[] = $row;
    }
}

// Datos para el reporte
$datos_soldador = null;
$semanas_mes = [];
$defectos_por_semana = [];
$defectos_por_tipo = [];
$total_defectos = 0;
$defecto_mas_comun = null;

if ($soldador_id > 0) {
    // Obtener datos del soldador
    $query = "SELECT ficha, clave_soldador, nombre FROM soldadores WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $soldador_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $datos_soldador = $result->fetch_assoc();
    }
    
    // Calcular las semanas que caen dentro del mes
    $primer_dia = new DateTime("$anio-$mes-01");
    $ultimo_dia = new DateTime($primer_dia->format('Y-m-t'));
    
    $semana_inicio = (int)$primer_dia->format('W');
    $semana_fin = (int)$ultimo_dia->format('W');
    
    // Manejar el caso de fin de año donde la semana puede ser 1
    if ($mes == 12 && $semana_fin < $semana_inicio) {
        $semana_fin = 53; // Máximo número de semanas
    }
    
    // Obtener todas las semanas del mes
    for ($semana = $semana_inicio; $semana <= $semana_fin; $semana++) {
        $semanas_mes[] = $semana;
    }
    
    // Consultar defectos por semana
    foreach ($semanas_mes as $semana) {
        // Calcular el primer día de la semana
        $fecha_semana = new DateTime();
        $fecha_semana->setISODate($anio, $semana, 1); // 1 = lunes
        
        $fecha_inicio = $fecha_semana->format('Y-m-d');
        $fecha_semana->modify('+6 days');
        $fecha_fin = $fecha_semana->format('Y-m-d');
        
        // Consulta para obtener el total de defectos por semana
        $query = "SELECT SUM(dr.cantidad) as total
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  WHERE dr.soldador_id = ?
                        AND r.fecha_reporte BETWEEN ? AND ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iss", $soldador_id, $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        $defectos_por_semana[$semana] = [
            'total' => (int)($row['total'] ?: 0),
            'inicio' => $fecha_inicio,
            'fin' => $fecha_fin
        ];
        
        $total_defectos += $defectos_por_semana[$semana]['total'];
    }
    
    // Consultar defectos por tipo para todo el mes
    $primer_dia_mes = "$anio-$mes-01";
    $ultimo_dia_mes = date('Y-m-t', strtotime($primer_dia_mes));
    
    $query = "SELECT td.id, td.nombre, SUM(dr.cantidad) as total
              FROM defectos_reporte dr
              JOIN reportes r ON dr.reporte_id = r.id
              JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
              WHERE dr.soldador_id = ?
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY td.id, td.nombre
              ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $primer_dia_mes, $ultimo_dia_mes);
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
}

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Mensual por Soldador - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .chart-container {
            position: relative;
            height: 400px;
            width: 100%;
            margin-bottom: 20px;
        }
        .defectos-chart-container {
            position: relative;
            height: 700px; /* Altura significativamente mayor para el gráfico de defectos */
            width: 100%;
            margin-bottom: 20px;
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
                        <h2 class="m-0"><i class="fas fa-calendar-alt me-2"></i>Reporte Mensual por Soldador</h2>
                        <?php if ($soldador_id > 0): ?>
                            <a href="reporte_pdf.php?tipo=mensual&soldador_id=<?php echo $soldador_id; ?>&mes=<?php echo $mes; ?>&anio=<?php echo $anio; ?>" 
                               class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="soldador_id" class="form-label">Soldador</label>
                                    <select class="form-select" id="soldador_id" name="soldador_id" required>
                                        <option value="">Seleccione un soldador</option>
                                        <?php foreach ($soldadores as $soldador): ?>
                                            <option value="<?php echo $soldador['id']; ?>" <?php echo $soldador_id == $soldador['id'] ? 'selected' : ''; ?>>
                                                <?php echo $soldador['ficha'] . ' - ' . $soldador['clave_soldador'] . ' - ' . $soldador['nombre']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="mes" class="form-label">Mes</label>
                                    <select class="form-select" id="mes" name="mes" required>
                                        <?php for ($i = 1; $i <= 12; $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $mes == $i ? 'selected' : ''; ?>>
                                                <?php echo $nombres_meses[$i]; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="anio" class="form-label">Año</label>
                                    <input type="number" class="form-control" id="anio" name="anio" min="2020" max="<?php echo date('Y'); ?>" value="<?php echo $anio; ?>" required>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if ($soldador_id > 0 && $datos_soldador): ?>
                            <div class="alert alert-info">
                                <h4 class="alert-heading">Reporte mensual de soldadura</h4>
                                <p><strong>Soldador:</strong> <?php echo $datos_soldador['ficha'] . ' - ' . $datos_soldador['clave_soldador'] . ' - ' . $datos_soldador['nombre']; ?></p>
                                <p><strong>Periodo:</strong> <?php echo $nombres_meses[$mes]; ?> de <?php echo $anio; ?></p>
                            </div>

                            <?php if ($total_defectos > 0): ?>
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <h4>Resumen</h4>
                                        <table class="table table-bordered">
                                            <tr>
                                                <th class="bg-light">Total de Defectos en el Mes:</th>
                                                <td><?php echo $total_defectos; ?></td>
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
                                        <h4>Gráfica de Defectos por Semana</h4>
                                        <div class="chart-container">
                                            <canvas id="chart-semanal"></canvas>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <h4>Defectos por Semana</h4>
                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Semana</th>
                                                        <th>Periodo</th>
                                                        <th>Total de Defectos</th>
                                                        <th>Porcentaje</th>
                                                        <th>Acciones</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($defectos_por_semana as $semana => $datos): ?>
                                                        <tr>
                                                            <td>Semana <?php echo $semana; ?></td>
                                                            <td>
                                                                <?php echo date('d/m/Y', strtotime($datos['inicio'])); ?> 
                                                                al 
                                                                <?php echo date('d/m/Y', strtotime($datos['fin'])); ?>
                                                            </td>
                                                            <td><?php echo $datos['total']; ?></td>
                                                            <td>
                                                                <?php 
                                                                    $porcentaje = $total_defectos > 0 ? round(($datos['total'] / $total_defectos) * 100, 2) : 0;
                                                                    echo $porcentaje . '%';
                                                                ?>
                                                                <div class="progress">
                                                                    <div class="progress-bar progress-bar-custom" role="progressbar" 
                                                                         style="width: <?php echo $porcentaje; ?>%"></div>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <a href="por_soldador.php?soldador_id=<?php echo $soldador_id; ?>&semana=<?php echo $semana; ?>&anio=<?php echo $anio; ?>" 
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
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <h4>Defectos por Tipo</h4>
                                        <div class="table-responsive">
                                            <table class="table table-striped table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Tipo de Defecto</th>
                                                        <th>Total</th>
                                                        <th>Porcentaje</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($defectos_por_tipo as $defecto): ?>
                                                        <tr>
                                                            <td><?php echo $defecto['nombre']; ?></td>
                                                            <td><?php echo $defecto['total']; ?></td>
                                                            <td>
                                                                <?php 
                                                                    $porcentaje = $total_defectos > 0 ? round(($defecto['total'] / $total_defectos) * 100, 2) : 0;
                                                                    echo $porcentaje . '%';
                                                                ?>
                                                                <div class="progress">
                                                                    <div class="progress-bar progress-bar-custom" role="progressbar" 
                                                                         style="width: <?php echo $porcentaje; ?>%"></div>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Nueva sección dedicada exclusivamente a la gráfica de defectos por tipo -->
                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <div class="card">
                                            <div class="card-header bg-danger text-white">
                                                <h4 class="m-0">Distribución de Defectos por Tipo</h4>
                                            </div>
                                            <div class="card-body">
                                                <div class="defectos-chart-container">
                                                    <canvas id="chart-tipos"></canvas>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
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
    
    <?php if ($soldador_id > 0 && $total_defectos > 0): ?>
    <script>
        $(document).ready(function() {
            // Gráfica de defectos por semana
            const ctxSemanal = document.getElementById('chart-semanal').getContext('2d');
            new Chart(ctxSemanal, {
                type: 'bar',
                data: {
                    labels: [
                        <?php foreach ($defectos_por_semana as $semana => $datos): ?>
                            'Semana <?php echo $semana; ?>',
                        <?php endforeach; ?>
                    ],
                    datasets: [{
                        label: 'Defectos por Semana',
                        data: [
                            <?php foreach ($defectos_por_semana as $datos): ?>
                                <?php echo $datos['total']; ?>,
                            <?php endforeach; ?>
                        ],
                        backgroundColor: 'rgba(231, 76, 60, 0.7)',
                        borderColor: 'rgba(192, 57, 43, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                        title: {
                            display: true,
                            text: 'Evolución de Defectos por Semana'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
            
            // Gráfica de tipos de defectos - VERSIÓN BARRAS HORIZONTALES
            const ctxTipos = document.getElementById('chart-tipos').getContext('2d');

            // Organizamos los datos de mayor a menor para mejor visualización
            const defectosDatos = [
                <?php foreach ($defectos_por_tipo as $defecto): ?>
                {
                    nombre: '<?php echo $defecto['nombre']; ?>',
                    total: <?php echo $defecto['total']; ?>
                },
                <?php endforeach; ?>
            ];

            // Ordenar de mayor a menor
            defectosDatos.sort((a, b) => b.total - a.total);

            // Crear la gráfica
            new Chart(ctxTipos, {
                type: 'bar',
                data: {
                    labels: defectosDatos.map(d => d.nombre),
                    datasets: [{
                        label: 'Cantidad de Defectos',
                        data: defectosDatos.map(d => d.total),
                        backgroundColor: 'rgba(231, 76, 60, 0.7)',
                        borderColor: 'rgba(192, 57, 43, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    indexAxis: 'y',  // Esto hace que las barras sean horizontales
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Distribución de Tipos de Defectos',
                            font: {
                                size: 20,
                                weight: 'bold'
                            },
                            padding: {
                                top: 10,
                                bottom: 30
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const value = context.formattedValue;
                                    const total = <?php echo $total_defectos; ?>;
                                    const percentage = Math.round((context.raw / total) * 100);
                                    return `${value} defectos (${percentage}%)`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Cantidad de Defectos',
                                font: {
                                    size: 14,
                                    weight: 'bold'
                                }
                            }
                        },
                        y: {
                            ticks: {
                                font: {
                                    size: 14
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