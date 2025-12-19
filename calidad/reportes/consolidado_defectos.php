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

// Obtener nombre del mes
$nombres_meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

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
$semanas_mes = [];
for ($semana = $semana_inicio; $semana <= $semana_fin; $semana++) {
    $semanas_mes[] = $semana;
}

// Datos para el reporte
$defectos_por_semana = [];
$defectos_por_soldador = [];
$total_defectos_mes = 0;

// Consultar defectos por semana para todos los soldadores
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
              WHERE r.fecha_reporte BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    $total_semana = (int)($row['total'] ?: 0);
    
    $defectos_por_semana[$semana] = [
        'total' => $total_semana,
        'inicio' => $fecha_inicio,
        'fin' => $fecha_fin,
        'aplicable' => $total_semana > 0 ? true : false
    ];
    
    $total_defectos_mes += $total_semana;
}

// Consultar defectos por soldador en el mes
$primer_dia_mes = "$anio-$mes-01";
$ultimo_dia_mes = date('Y-m-t', strtotime($primer_dia_mes));

$query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre, 
          SUM(dr.cantidad) as total_defectos
          FROM soldadores s
          LEFT JOIN defectos_reporte dr ON s.id = dr.soldador_id
          LEFT JOIN reportes r ON dr.reporte_id = r.id
          WHERE s.activo = 1 
          AND (r.fecha_reporte BETWEEN ? AND ? OR r.fecha_reporte IS NULL)
          GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
          ORDER BY total_defectos DESC, s.nombre ASC";

$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $primer_dia_mes, $ultimo_dia_mes);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $defectos_por_soldador[] = $row;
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
    <title>Reporte Mensual Consolidado - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .progress-bar-custom {
            background-color: #2ecc71;
        }
        .chart-container {
            height: 300px;
        }
        .icon-container {
            text-align: center;
            margin-bottom: 20px;
        }
        .icon-container img {
            max-width: 150px;
        }
        .defectos-title {
            background-color: #000;
            color: #fff;
            padding: 10px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: bold;
        }
        .semanas-table {
            border: 1px solid #4CAF50;
        }
        .semanas-table th {
            background-color: #f2f2f2;
            text-align: center;
        }
        .semanas-table td {
            text-align: center;
        }
        .soldadores-table {
            max-height: 500px;
            overflow-y: auto;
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
                            <li><a class="dropdown-item" href="mensual_consolidado.php">Mensual Consolidado</a></li>
                            <li><a class="dropdown-item" href="defectos_soldador_semana.php">Defectos por Soldador/Semana</a></li>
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
                        <h2 class="m-0"><i class="fas fa-calendar-alt me-2"></i>Reporte Mensual Consolidado</h2>
                        <a href="reporte_pdf.php?tipo=mensual_consolidado&mes=<?php echo $mes; ?>&anio=<?php echo $anio; ?>" 
                           class="btn btn-secondary" target="_blank">
                            <i class="fas fa-file-pdf me-1"></i>Generar PDF
                        </a>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label for="mes" class="form-label">Mes</label>
                                    <select class="form-select" id="mes" name="mes" required>
                                        <?php for ($i = 1; $i <= 12; $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $mes == $i ? 'selected' : ''; ?>>
                                                <?php echo $nombres_meses[$i]; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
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

                      
                            <div class="col-md-8">
                                <h3 class="defectos-title">DEFECTOS TOTALES DEL MES DE <?php echo strtoupper($nombres_meses[$mes]); ?></h3>
                                
                                <div class="table-responsive mb-4">
                                    <table class="table table-bordered semanas-table">
                                        <thead>
                                            <tr>
                                                <th>SEMANAS</th>
                                                <th>TOTAL DEFECTOS</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($defectos_por_semana as $semana => $datos): ?>
                                                <tr>
                                                    <td>SEMANA <?php echo $semana; ?></td>
                                                    <td>
                                                        <?php if ($datos['aplicable']): ?>
                                                            <?php echo number_format($datos['total'], 0, '.', ','); ?>
                                                        <?php else: ?>
                                                            NO APLICA
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <div class="chart-container mb-4">
                                    <canvas id="chart-mensual"></canvas>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <h4>Detalle de Defectos por Soldador</h4>
                                <div class="table-responsive soldadores-table">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>N°</th>
                                                <th>CLAVE DE SOLDADOR</th>
                                                <th>SOLDADORES ACTIVOS</th>
                                                <th>MES DE <?php echo strtoupper($nombres_meses[$mes]); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            $contador = 1;
                                            foreach ($defectos_por_soldador as $soldador): 
                                                // Solo mostramos soldadores con defectos o estados especiales (BAJA/NE)
                                                $total = (int)$soldador['total_defectos'];
                                                $mostrar_estado = false;
                                                $estado = '';
                                                
                                                if ($total > 0) {
                                                    $estado = $total;
                                                } else {
                                                    $estado = 'NE'; // No Evaluado
                                                    $mostrar_estado = true;
                                                }
                                            ?>
                                                <tr>
                                                    <td><?php echo $contador++; ?></td>
                                                    <td><?php echo $soldador['clave_soldador']; ?></td>
                                                    <td><?php echo $soldador['nombre']; ?></td>
                                                    <td>
                                                        <?php if ($mostrar_estado): ?>
                                                            <?php echo $estado; ?>
                                                        <?php else: ?>
                                                            <?php echo $total; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="table-dark">
                                                <td colspan="3" class="text-end"><strong>TOTAL DE DEFECTOS</strong></td>
                                                <td><strong><?php echo number_format($total_defectos_mes, 0, '.', ','); ?></strong></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <h4>Top 10 Soldadores con Mayor Número de Defectos</h4>
                                <div class="chart-container">
                                    <canvas id="chart-top-soldadores"></canvas>
                                </div>
                            </div>
                        </div>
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
            // Datos para la gráfica mensual
            const ctxMensual = document.getElementById('chart-mensual').getContext('2d');
            new Chart(ctxMensual, {
                type: 'bar',
                data: {
                    labels: ['MES DE <?php echo strtoupper($nombres_meses[$mes]); ?>'],
                    datasets: [{
                        label: 'TOTAL DEFECTOS',
                        data: [<?php echo $total_defectos_mes; ?>],
                        backgroundColor: 'rgba(46, 204, 113, 0.8)',
                        borderColor: 'rgba(39, 174, 96, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: 'y',
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom'
                        },
                        title: {
                            display: true,
                            text: 'TOTAL DEFECTOS\nMes de <?php echo $nombres_meses[$mes]; ?>',
                            font: {
                                size: 16
                            }
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)'
                            },
                            ticks: {
                                stepSize: 500
                            },
                            max: <?php echo max($total_defectos_mes * 1.1, 100); ?>
                        },
                        y: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
            
            // Datos para la gráfica de top soldadores
            const ctxTopSoldadores = document.getElementById('chart-top-soldadores').getContext('2d');
            
            // Filtrar solo soldadores con defectos y obtener los 10 primeros
            const soldadoresConDefectos = <?php 
                $soldadores_con_defectos = array_filter($defectos_por_soldador, function($s) { 
                    return (int)$s['total_defectos'] > 0; 
                });
                usort($soldadores_con_defectos, function($a, $b) {
                    return (int)$b['total_defectos'] - (int)$a['total_defectos'];
                });
                $top_soldadores = array_slice($soldadores_con_defectos, 0, 10);
                echo json_encode($top_soldadores);
            ?>;
            
            new Chart(ctxTopSoldadores, {
                type: 'bar',
                data: {
                    labels: soldadoresConDefectos.map(s => s.nombre),
                    datasets: [{
                        label: 'Defectos',
                        data: soldadoresConDefectos.map(s => s.total_defectos),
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
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Top 10 Soldadores por Número de Defectos'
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
        });
    </script>
</body>
</html>