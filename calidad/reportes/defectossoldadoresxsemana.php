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

// Obtener parámetros
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : date('n');
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : date('Y');
$semana = isset($_GET['semana']) ? (int)$_GET['semana'] : null;

// Definir nombres de los meses
$nombres_meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

// Obtener las semanas del mes seleccionado
$primer_dia_mes = new DateTime("$anio-$mes-01");
$ultimo_dia_mes = new DateTime($primer_dia_mes->format('Y-m-t'));

$semana_inicio = (int)$primer_dia_mes->format('W');
$semana_fin = (int)$ultimo_dia_mes->format('W');

// Ajustar para casos de fin/inicio de año
if ($mes == 12 && $semana_fin < $semana_inicio) {
    $semana_fin = 53; // Máximo número de semanas en un año
} elseif ($mes == 1 && $semana_inicio > 50) {
    // Caso especial: la primera semana del año puede estar en el año anterior
    $semana_inicio = 1;
}

// Si no hay semana seleccionada o está fuera del rango, usar la primera semana del mes
if ($semana === null || $semana < $semana_inicio || $semana > $semana_fin) {
    $semana = $semana_inicio;
}

// Obtener lista de semanas del mes para el select
$semanas_del_mes = [];
for ($s = $semana_inicio; $s <= $semana_fin; $s++) {
    // Calcular fecha inicial de cada semana
    $fecha_temp = new DateTime();
    $fecha_temp->setISODate($anio, $s, 1);
    $semanas_del_mes[$s] = "Semana $s (" . $fecha_temp->format('d/m') . " - ";
    $fecha_temp->modify('+6 days');
    $semanas_del_mes[$s] .= $fecha_temp->format('d/m') . ")";
}

// Calcular fechas de inicio y fin de la semana seleccionada
$fecha_inicio = new DateTime();
$fecha_inicio->setISODate($anio, $semana, 1); // 1 = lunes
$fecha_fin = clone $fecha_inicio;
$fecha_fin->modify('+6 days');

$fecha_inicio_str = $fecha_inicio->format('Y-m-d');
$fecha_fin_str = $fecha_fin->format('Y-m-d');

// Consulta para obtener defectos por soldador en la semana seleccionada
$query = "
    SELECT 
        s.id AS soldador_id,
        s.ficha,
        s.clave_soldador,
        s.nombre AS soldador_nombre,
        td.id AS defecto_id,
        td.nombre AS defecto_nombre,
        SUM(dr.cantidad) AS total_defectos,
        (
            SELECT td_sub.nombre
            FROM defectos_reporte dr_sub
            JOIN tipos_defectos td_sub ON dr_sub.tipo_defecto_id = td_sub.id
            JOIN reportes r_sub ON dr_sub.reporte_id = r_sub.id
            WHERE dr_sub.soldador_id = s.id
                AND r_sub.fecha_reporte BETWEEN ? AND ?
            GROUP BY dr_sub.tipo_defecto_id
            ORDER BY SUM(dr_sub.cantidad) DESC
            LIMIT 1
        ) AS defecto_principal,
        (
            SELECT SUM(dr_sub.cantidad)
            FROM defectos_reporte dr_sub
            JOIN reportes r_sub ON dr_sub.reporte_id = r_sub.id
            JOIN tipos_defectos td_max ON dr_sub.tipo_defecto_id = td_max.id
            WHERE dr_sub.soldador_id = s.id
                AND r_sub.fecha_reporte BETWEEN ? AND ?
                AND td_max.nombre = (
                    SELECT td_inner.nombre
                    FROM defectos_reporte dr_inner
                    JOIN tipos_defectos td_inner ON dr_inner.tipo_defecto_id = td_inner.id
                    JOIN reportes r_inner ON dr_inner.reporte_id = r_inner.id
                    WHERE dr_inner.soldador_id = s.id
                        AND r_inner.fecha_reporte BETWEEN ? AND ?
                    GROUP BY dr_inner.tipo_defecto_id
                    ORDER BY SUM(dr_inner.cantidad) DESC
                    LIMIT 1
                )
        ) AS cantidad_defecto_principal
    FROM soldadores s
    JOIN defectos_reporte dr ON s.id = dr.soldador_id
    JOIN reportes r ON dr.reporte_id = r.id
    JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
    WHERE r.fecha_reporte BETWEEN ? AND ?
    GROUP BY s.id
    ORDER BY total_defectos DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param("ssssssss", 
    $fecha_inicio_str, $fecha_fin_str, 
    $fecha_inicio_str, $fecha_fin_str, 
    $fecha_inicio_str, $fecha_fin_str, 
    $fecha_inicio_str, $fecha_fin_str
);
$stmt->execute();
$result = $stmt->get_result();

$soldadores_defectos = [];
$total_defectos_semana = 0;

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores_defectos[] = $row;
        $total_defectos_semana += $row['total_defectos'];
    }
}

// Ordenar por total de defectos de forma descendente
usort($soldadores_defectos, function($a, $b) {
    return $b['total_defectos'] - $a['total_defectos'];
});

// Cerrar la conexión
$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defectos por Soldador - Semana <?php echo $semana; ?> - <?php echo $anio; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .progress-bar-custom {
            background-color: #27ae60;
        }
        .table-container {
            overflow-x: auto;
        }
        .chart-container {
            height: 800px;
        }
        .table-fixed-layout {
            table-layout: fixed;
            width: 100%;
        }
        .table-fixed-layout th, .table-fixed-layout td {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .col-defecto {
            width: 25%;
        }
        .col-clave {
            width: 8%;
        }
        .col-soldador {
            width: 25%;
        }
        .col-total {
            width: 10%;
        }
        .report-header {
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
                        <h2 class="m-0"><i class="fas fa-exclamation-triangle me-2"></i>Defectos por Soldador - <?php echo $nombres_meses[$mes]; ?> <?php echo $anio; ?> - Semana <?php echo $semana; ?></h2>
                        <a href="reporte_pdf.php?tipo=defectos_semana&semana=<?php echo $semana; ?>&mes=<?php echo $mes; ?>&anio=<?php echo $anio; ?>" 
                           class="btn btn-secondary" target="_blank">
                            <i class="fas fa-file-pdf me-1"></i>Generar PDF
                        </a>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="mes" class="form-label">Mes</label>
                                    <select class="form-select" id="mes" name="mes" required>
                                        <?php
                                        foreach ($nombres_meses as $num => $nombre) {
                                            $selected = $mes == $num ? 'selected' : '';
                                            echo "<option value=\"$num\" $selected>$nombre</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="anio" class="form-label">Año</label>
                                    <input type="number" class="form-control" id="anio" name="anio" min="2020" max="<?php echo date('Y'); ?>" value="<?php echo $anio; ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="semana" class="form-label">Semana del Mes</label>
                                    <select class="form-select" id="semana" name="semana" required>
                                        <?php foreach ($semanas_del_mes as $num_semana => $texto_semana): ?>
                                            <option value="<?php echo $num_semana; ?>" <?php echo $semana == $num_semana ? 'selected' : ''; ?>>
                                                <?php echo $texto_semana; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Filtrar
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="report-header">
                            <h4>Periodo: <?php echo $fecha_inicio->format('d/m/Y'); ?> al <?php echo $fecha_fin->format('d/m/Y'); ?></h4>
                            <h5>Total de defectos en la semana: <?php echo $total_defectos_semana; ?></h5>
                        </div>

                        <?php if (count($soldadores_defectos) > 0): ?>
                            <div class="table-container mb-4">
                                <table class="table table-striped table-hover table-fixed-layout">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th class="col-defecto">DEFECTO (+) ALTO</th>
                                            <th class="col-clave">CLAVE</th>
                                            <th class="col-soldador">SOLDADORES</th>
                                            <th class="col-total">TOTAL DE DEFECTOS</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $contador = 1; ?>
                                        <?php foreach ($soldadores_defectos as $soldador): ?>
                                            <tr>
                                                <td><?php echo $contador++; ?></td>
                                                <td><?php echo $soldador['defecto_principal']; ?></td>
                                                <td><?php echo $soldador['clave_soldador']; ?></td>
                                                <td><?php echo $soldador['soldador_nombre']; ?></td>
                                                <td><?php echo $soldador['total_defectos']; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr class="table-dark">
                                            <td colspan="4" class="text-end"><strong>TOTAL DE DEFECTOS EN LA SEMANA</strong></td>
                                            <td><strong><?php echo $total_defectos_semana; ?></strong></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="row">
                                <div class="col-md-12">
                                    <h4>Gráfico Final por Soldador del Menor al Mayor cantidad de Defectos en la Semana</h4>
                                    <div class="chart-container">
                                        <canvas id="soldadoresChart"></canvas>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>No se encontraron datos para la semana seleccionada.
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
    
    <?php if (count($soldadores_defectos) > 0): ?>
    <script>
        $(document).ready(function() {
            // Invertir el array para mostrar de menor a mayor
            const soldadoresData = <?php echo json_encode(array_reverse($soldadores_defectos)); ?>;
            
            const ctx = document.getElementById('soldadoresChart').getContext('2d');
            
            // Preparar datos para el gráfico
            const labels = soldadoresData.map(item => item.soldador_nombre);
            const data = soldadoresData.map(item => item.total_defectos);
            
            // Crear gráfico
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Total de Defectos',
                        data: data,
                        backgroundColor: 'rgba(46, 204, 113, 0.8)',
                        borderColor: 'rgba(39, 174, 96, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return `Defectos: ${context.parsed.x}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            },
                            grid: {
                                display: true
                            }
                        },
                        y: {
                            grid: {
                                display: false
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