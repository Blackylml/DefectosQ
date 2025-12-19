<?php


// Incluir archivo de configuración
require_once '../../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Parámetros
$tipo_periodo = isset($_GET['tipo_periodo']) ? $_GET['tipo_periodo'] : 'semana';
$semana = isset($_GET['semana']) ? (int)$_GET['semana'] : date('W');
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : date('n');
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : date('Y');

// Obtener nombre del mes si es necesario
$nombres_meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

// Definir fechas según el periodo
$fecha_inicio = '';
$fecha_fin = '';
$etiqueta_periodo = '';

switch ($tipo_periodo) {
    case 'semana':
        $fecha_temp = new DateTime();
        $fecha_temp->setISODate($anio, $semana, 1); // 1 = lunes
        $fecha_inicio = $fecha_temp->format('Y-m-d');
        $fecha_temp->modify('+6 days');
        $fecha_fin = $fecha_temp->format('Y-m-d');
        $etiqueta_periodo = "Semana $semana del $anio";
        break;
        
    case 'mes':
        $fecha_inicio = "$anio-$mes-01";
        $fecha_fin = date('Y-m-t', strtotime($fecha_inicio));
        $etiqueta_periodo = $nombres_meses[$mes] . " de $anio";
        break;
        
    case 'anio':
        $fecha_inicio = "$anio-01-01";
        $fecha_fin = "$anio-12-31";
        $etiqueta_periodo = "Año $anio";
        break;
        
    default:
        $fecha_temp = new DateTime();
        $fecha_temp->setISODate($anio, $semana, 1);
        $fecha_inicio = $fecha_temp->format('Y-m-d');
        $fecha_temp->modify('+6 days');
        $fecha_fin = $fecha_temp->format('Y-m-d');
        $etiqueta_periodo = "Semana $semana del $anio";
        $tipo_periodo = 'semana';
        break;
}

// Obtener datos para el reporte
$stats = [
    'total_reportes' => 0,
    'total_defectos' => 0,
    'soldadores_evaluados' => 0,
    'ots_evaluadas' => 0
];

// Total de reportes en el periodo
$query = "SELECT COUNT(*) as total FROM reportes 
          WHERE fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $stats['ots_evaluadas'] = $row['total'];
}

// Top 5 soldadores con más defectos
$soldadores_top = [];
$query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre, 
                 SUM(dr.cantidad) as total_defectos
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          JOIN soldadores s ON dr.soldador_id = s.id
          WHERE r.fecha_reporte BETWEEN ? AND ?
          GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
          ORDER BY total_defectos DESC
          LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores_top[] = $row;
    }
}

// Top 5 tipos de defectos más comunes
$defectos_top = [];
$query = "SELECT td.id, td.nombre, SUM(dr.cantidad) as total
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
          WHERE r.fecha_reporte BETWEEN ? AND ?
          GROUP BY td.id, td.nombre
          ORDER BY total DESC
          LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $defectos_top[] = $row;
    }
}

// Top 5 órdenes de trabajo con más defectos
$ots_top = [];
$query = "SELECT ot.id, ot.numero_ot, ot.nombre_equipo, 
                 SUM(dr.cantidad) as total_defectos
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
          WHERE r.fecha_reporte BETWEEN ? AND ?
          GROUP BY ot.id, ot.numero_ot, ot.nombre_equipo
          ORDER BY total_defectos DESC
          LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $ots_top[] = $row;
    }
}

// Defectos por estado (resueltos vs pendientes)
$estados_defectos = [
    'resueltos' => 0,
    'pendientes' => 0
];
$query = "SELECT 
            SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) as resueltos,
            SUM(CASE WHEN dr.resuelto = 0 THEN dr.cantidad ELSE 0 END) as pendientes
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE r.fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $estados_defectos['resueltos'] = (int)$row['resueltos'];
    $estados_defectos['pendientes'] = (int)$row['pendientes'];
}

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte General - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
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
                        <h2 class="m-0"><i class="fas fa-chart-line me-2"></i>Reporte General</h2>
                        <a href="reporte_pdf.php?tipo=general&tipo_periodo=<?php echo $tipo_periodo; ?>&semana=<?php echo $semana; ?>&mes=<?php echo $mes; ?>&anio=<?php echo $anio; ?>" 
                           class="btn btn-secondary" target="_blank">
                            <i class="fas fa-file-pdf me-1"></i>Generar PDF
                        </a>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="tipo_periodo" class="form-label">Tipo de Periodo</label>
                                    <select class="form-select" id="tipo_periodo" name="tipo_periodo" required>
                                        <option value="semana" <?php echo $tipo_periodo == 'semana' ? 'selected' : ''; ?>>Semanal</option>
                                        <option value="mes" <?php echo $tipo_periodo == 'mes' ? 'selected' : ''; ?>>Mensual</option>
                                        <option value="anio" <?php echo $tipo_periodo == 'anio' ? 'selected' : ''; ?>>Anual</option>
                                    </select>
                                </div>
                                <div class="col-md-3 periodo-semana" <?php echo $tipo_periodo != 'semana' ? 'style="display:none;"' : ''; ?>>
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
                                <div class="col-md-3 periodo-mes" <?php echo $tipo_periodo != 'mes' ? 'style="display:none;"' : ''; ?>>
                                    <label for="mes" class="form-label">Mes</label>
                                    <select class="form-select" id="mes" name="mes">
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
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="alert alert-info">
                            <h4 class="alert-heading">Reporte general de defectos</h4>
                            <p><strong>Periodo:</strong> <?php echo $etiqueta_periodo; ?></p>
                            <p><strong>Fechas:</strong> <?php echo date('d/m/Y', strtotime($fecha_inicio)); ?> al <?php echo date('d/m/Y', strtotime($fecha_fin)); ?></p>
                        </div>

                        <!-- Estadísticas Generales -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-primary">
                                    <h2><?php echo $stats['total_reportes']; ?></h2>
                                    <p>Reportes Generados</p>
                                    <i class="fas fa-clipboard-list fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-warning">
                                    <h2><?php echo $stats['total_defectos']; ?></h2>
                                    <p>Defectos Registrados</p>
                                    <i class="fas fa-exclamation-triangle fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-secondary">
                                    <h2><?php echo $stats['soldadores_evaluados']; ?></h2>
                                    <p>Soldadores Evaluados</p>
                                    <i class="fas fa-users fa-2x"></i>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="dashboard-stat stat-success">
                                    <h2><?php echo $stats['ots_evaluadas']; ?></h2>
                                    <p>Órdenes de Trabajo</p>
                                    <i class="fas fa-tasks fa-2x"></i>
                                </div>
                            </div>
                        </div>

                        <!-- Estado de Defectos -->
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">Estado de Defectos</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container">
                                            <canvas id="chart-estados"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">Top 5 Tipos de Defectos</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container">
                                            <canvas id="chart-tipos"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Top Soldadores y OTs -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">Top 5 Soldadores con más Defectos</h4>
                                    </div>
                                    <div class="card-body">
                                        <?php if (count($soldadores_top) > 0): ?>
                                            <div class="table-responsive">
                                                <table class="table table-striped">
                                                    <thead>
                                                        <tr>
                                                            <th>Soldador</th>
                                                            <th>Clave</th>
                                                            <th>Total Defectos</th>
                                                            <th>Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($soldadores_top as $soldador): ?>
                                                            <tr>
                                                                <td>
                                                                    <strong><?php echo $soldador['ficha']; ?></strong><br>
                                                                    <?php echo $soldador['nombre']; ?>
                                                                </td>
                                                                <td><?php echo $soldador['clave_soldador']; ?></td>
                                                                <td>
                                                                    <span class="badge bg-primary rounded-pill">
                                                                        <?php echo $soldador['total_defectos']; ?>
                                                                    </span>
                                                                </td>
                                                                <td>
                                                                    <?php if ($tipo_periodo == 'semana'): ?>
                                                                        <a href="por_soldador.php?soldador_id=<?php echo $soldador['id']; ?>&semana=<?php echo $semana; ?>&anio=<?php echo $anio; ?>" 
                                                                           class="btn btn-sm btn-info">
                                                                            <i class="fas fa-search me-1"></i>Ver Detalle
                                                                        </a>
                                                                    <?php elseif ($tipo_periodo == 'mes'): ?>
                                                                        <a href="mensual_soldador.php?soldador_id=<?php echo $soldador['id']; ?>&mes=<?php echo $mes; ?>&anio=<?php echo $anio; ?>" 
                                                                           class="btn btn-sm btn-info">
                                                                            <i class="fas fa-search me-1"></i>Ver Detalle
                                                                        </a>
                                                                    <?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-warning">
                                                <i class="fas fa-exclamation-triangle me-2"></i>No hay datos para mostrar.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">Top 5 Órdenes de Trabajo con más Defectos</h4>
                                    </div>
                                    <div class="card-body">
                                        <?php if (count($ots_top) > 0): ?>
                                            <div class="table-responsive">
                                                <table class="table table-striped">
                                                    <thead>
                                                        <tr>
                                                            <th>Número OT</th>
                                                            <th>Equipo</th>
                                                            <th>Total Defectos</th>
                                                            <th>Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($ots_top as $ot): ?>
                                                            <tr>
                                                                <td><?php echo $ot['numero_ot']; ?></td>
                                                                <td><?php echo $ot['nombre_equipo']; ?></td>
                                                                <td>
                                                                    <span class="badge bg-primary rounded-pill">
                                                                        <?php echo $ot['total_defectos']; ?>
                                                                    </span>
                                                                </td>
                                                                <td>
                                                                    <a href="por_orden_trabajo.php?orden_trabajo_id=<?php echo $ot['id']; ?>&fecha_inicio=<?php echo $fecha_inicio; ?>&fecha_fin=<?php echo $fecha_fin; ?>" 
                                                                       class="btn btn-sm btn-info">
                                                                        <i class="fas fa-search me-1"></i>Ver Detalle
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-warning">
                                                <i class="fas fa-exclamation-triangle me-2"></i>No hay datos para mostrar.
                                            </div>
                                        <?php endif; ?>
                                    </div>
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
            // Mostrar/ocultar campos según el tipo de periodo
            $('#tipo_periodo').change(function() {
                const tipoPeriodo = $(this).val();
                
                if (tipoPeriodo === 'semana') {
                    $('.periodo-semana').show();
                    $('.periodo-mes').hide();
                } else if (tipoPeriodo === 'mes') {
                    $('.periodo-semana').hide();
                    $('.periodo-mes').show();
                } else {
                    $('.periodo-semana').hide();
                    $('.periodo-mes').hide();
                }
            });
            
            // Gráfica de estados de defectos
            const ctxEstados = document.getElementById('chart-estados').getContext('2d');
            new Chart(ctxEstados, {
                type: 'doughnut',
                data: {
                    labels: ['Resueltos', 'Pendientes'],
                    datasets: [{
                        data: [
                            <?php echo $estados_defectos['resueltos']; ?>, 
                            <?php echo $estados_defectos['pendientes']; ?>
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
                        title: {
                            display: true,
                            text: 'Estado de Defectos'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.formattedValue;
                                    const total = <?php echo $stats['total_defectos'] ?: 1; ?>;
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
                type: 'bar',
                data: {
                    labels: [
                        <?php foreach ($defectos_top as $defecto): ?>
                            '<?php echo $defecto['nombre']; ?>',
                        <?php endforeach; ?>
                    ],
                    datasets: [{
                        label: 'Cantidad de Defectos',
                        data: [
                            <?php foreach ($defectos_top as $defecto): ?>
                                <?php echo $defecto['total']; ?>,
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
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Tipos de Defectos más Comunes'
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
<?php
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $stats['total_reportes'] = $row['total'];
}

// Total de defectos en el periodo
$query = "SELECT SUM(dr.cantidad) as total 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE r.fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $stats['total_defectos'] = $row['total'] ?: 0;
}

// Soldadores evaluados en el periodo
$query = "SELECT COUNT(DISTINCT dr.soldador_id) as total 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE r.fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $stats['soldadores_evaluados'] = $row['total'];
}

// Órdenes de trabajo evaluadas en el periodo
$query = "SELECT COUNT(DISTINCT dr.orden_trabajo_id) as total 
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          WHERE r.fecha_reporte BETWEEN ? AND ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmt->execute();