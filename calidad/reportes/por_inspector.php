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

// Obtener valores predeterminados para filtros
$mes_actual = date('n');
$anio_actual = date('Y');

// Procesar el filtro
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : $mes_actual;
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : $anio_actual;
$inspector_id = isset($_GET['inspector_id']) ? (int)$_GET['inspector_id'] : 0;
$semana = isset($_GET['semana']) ? (int)$_GET['semana'] : 0;

// Obtener lista de inspectores
$query = "SELECT id, nombre FROM usuarios WHERE rol_id = 1 AND activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$inspectores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $inspectores[] = $row;
    }
}

// Función para obtener las semanas de un mes específico
function getSemanasMes($mes, $anio) {
    $semanas = [];
    
    // Primer día del mes
    $fecha = new DateTime("$anio-$mes-01");
    
    // Último día del mes
    $ultimoDia = new DateTime("$anio-$mes-" . $fecha->format('t'));
    
    // Mientras estemos en el mismo mes
    while ($fecha <= $ultimoDia) {
        $semanaActual = $fecha->format('W');
        
        // Inicio de la semana (lunes)
        $inicioSemana = clone $fecha;
        $inicioSemana->modify('monday this week');
        
        // Fin de la semana (domingo)
        $finSemana = clone $inicioSemana;
        $finSemana->modify('+6 days');
        
        // Agregar a la lista de semanas si no está ya
        if (!isset($semanas[$semanaActual])) {
            $semanas[$semanaActual] = [
                'numero' => $semanaActual,
                'inicio' => clone $inicioSemana,
                'fin' => clone $finSemana
            ];
        }
        
        // Avanzar al siguiente día
        $fecha->modify('+1 day');
    }
    
    return $semanas;
}

// Obtener las semanas del mes seleccionado
$semanas_mes = getSemanasMes($mes, $anio);

// Si hay una semana seleccionada, obtener sus fechas de inicio y fin
$fecha_inicio = null;
$fecha_fin = null;
if ($semana > 0 && isset($semanas_mes[$semana])) {
    $fecha_inicio = $semanas_mes[$semana]['inicio'];
    $fecha_fin = $semanas_mes[$semana]['fin'];
} else if (count($semanas_mes) > 0) {
    // Si no hay semana seleccionada pero hay semanas disponibles, usar la primera
    $primera_semana = reset($semanas_mes);
    $semana = $primera_semana['numero'];
    $fecha_inicio = $primera_semana['inicio'];
    $fecha_fin = $primera_semana['fin'];
}

// Obtener datos de reportes si hay un inspector y semana seleccionados
$reportes = [];
$total_defectos = 0;
$total_resueltos = 0;

if ($inspector_id > 0 && $semana > 0 && $fecha_inicio && $fecha_fin) {
    $fecha_inicio_str = $fecha_inicio->format('Y-m-d');
    $fecha_fin_str = $fecha_fin->format('Y-m-d');
    
    // Obtener los datos del inspector seleccionado
    $query = "SELECT nombre FROM usuarios WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $inspector_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $inspector = $result->fetch_assoc();
    
    // Obtener reportes del inspector en la semana seleccionada
    $query = "SELECT r.id, r.fecha_reporte, c.nombre as cuadrilla, 
              (SELECT COUNT(*) FROM defectos_reporte WHERE reporte_id = r.id) as total_defectos,
              (SELECT COUNT(*) FROM defectos_reporte WHERE reporte_id = r.id AND resuelto = 1) as defectos_resueltos
              FROM reportes r
              JOIN cuadrillas c ON r.cuadrilla_id = c.id
              WHERE r.inspector_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              ORDER BY r.fecha_reporte DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $inspector_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $reportes[] = $row;
            $total_defectos += $row['total_defectos'];
            $total_resueltos += $row['defectos_resueltos'];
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
    <title>Reportes por Inspector - Sistema de Registro de Defectos</title>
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
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-chart-bar me-1"></i>Reportes
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="por_soldador.php">Por Soldador</a></li>
                            <li><a class="dropdown-item" href="soldadores_evaluados.php">Soldadores Evaluados</a></li>
                            <li><a class="dropdown-item" href="mensual_soldador.php">Mensual por Soldador</a></li>
                            <li><a class="dropdown-item" href="general.php">General</a></li>
                            <li><a class="dropdown-item" href="por_orden_trabajo.php">Por Orden de Trabajo</a></li>
                            <li><a class="dropdown-item" href="por_inspector.php">Por Inspector</a></li>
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
                        <h2 class="m-0"><i class="fas fa-user-hard-hat me-2"></i>Reportes por Inspector</h2>
                        <?php if ($inspector_id > 0 && $semana > 0 && count($reportes) > 0): ?>
                            <a href="reporte_pdf.php?tipo=inspector&inspector_id=<?php echo $inspector_id; ?>&semana=<?php echo $semana; ?>&anio=<?php echo $anio; ?>" 
                               class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" class="mb-4" id="filtroForm">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="inspector_id" class="form-label">Inspector</label>
                                    <select class="form-select" id="inspector_id" name="inspector_id" required>
                                        <option value="">Seleccione un inspector</option>
                                        <?php foreach ($inspectores as $insp): ?>
                                            <option value="<?php echo $insp['id']; ?>" <?php echo $inspector_id == $insp['id'] ? 'selected' : ''; ?>>
                                                <?php echo $insp['nombre']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="mes" class="form-label">Mes</label>
                                    <select class="form-select" id="mes" name="mes" required>
                                        <option value="1" <?php echo $mes == 1 ? 'selected' : ''; ?>>Enero</option>
                                        <option value="2" <?php echo $mes == 2 ? 'selected' : ''; ?>>Febrero</option>
                                        <option value="3" <?php echo $mes == 3 ? 'selected' : ''; ?>>Marzo</option>
                                        <option value="4" <?php echo $mes == 4 ? 'selected' : ''; ?>>Abril</option>
                                        <option value="5" <?php echo $mes == 5 ? 'selected' : ''; ?>>Mayo</option>
                                        <option value="6" <?php echo $mes == 6 ? 'selected' : ''; ?>>Junio</option>
                                        <option value="7" <?php echo $mes == 7 ? 'selected' : ''; ?>>Julio</option>
                                        <option value="8" <?php echo $mes == 8 ? 'selected' : ''; ?>>Agosto</option>
                                        <option value="9" <?php echo $mes == 9 ? 'selected' : ''; ?>>Septiembre</option>
                                        <option value="10" <?php echo $mes == 10 ? 'selected' : ''; ?>>Octubre</option>
                                        <option value="11" <?php echo $mes == 11 ? 'selected' : ''; ?>>Noviembre</option>
                                        <option value="12" <?php echo $mes == 12 ? 'selected' : ''; ?>>Diciembre</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="anio" class="form-label">Año</label>
                                    <select class="form-select" id="anio" name="anio" required>
                                        <?php for ($i = 2020; $i <= date('Y'); $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $anio == $i ? 'selected' : ''; ?>>
                                                <?php echo $i; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="semana" class="form-label">Semana</label>
                                    <select class="form-select" id="semana" name="semana" required>
                                        <option value="">Seleccione una semana</option>
                                        <?php foreach ($semanas_mes as $sem): ?>
                                            <option value="<?php echo $sem['numero']; ?>" <?php echo $semana == $sem['numero'] ? 'selected' : ''; ?>>
                                                Semana <?php echo $sem['numero']; ?> (<?php echo $sem['inicio']->format('d/m/Y'); ?> - <?php echo $sem['fin']->format('d/m/Y'); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i>Ver Reportes
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if ($inspector_id > 0 && $semana > 0): ?>
                            <div class="alert alert-info">
                                <h4 class="alert-heading">Reportes del Inspector</h4>
                                <p><strong>Inspector:</strong> <?php echo isset($inspector['nombre']) ? $inspector['nombre'] : 'No encontrado'; ?></p>
                                <p><strong>Periodo:</strong> <?php echo $fecha_inicio->format('d/m/Y'); ?> al <?php echo $fecha_fin->format('d/m/Y'); ?> (Semana <?php echo $semana; ?>)</p>
                            </div>

                            <?php if (count($reportes) > 0): ?>
                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="dashboard-stat stat-primary">
                                            <h2><?php echo count($reportes); ?></h2>
                                            <p>Reportes Generados</p>
                                            <i class="fas fa-clipboard-list fa-2x"></i>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="dashboard-stat stat-warning">
                                            <h2><?php echo $total_defectos; ?></h2>
                                            <p>Defectos Registrados</p>
                                            <i class="fas fa-exclamation-triangle fa-2x"></i>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="dashboard-stat stat-success">
                                            <h2><?php echo $total_resueltos; ?> (<?php echo $total_defectos > 0 ? round(($total_resueltos / $total_defectos) * 100) : 0; ?>%)</h2>
                                            <p>Defectos Resueltos</p>
                                            <i class="fas fa-check-circle fa-2x"></i>
                                        </div>
                                    </div>
                                </div>

                                <h4>Detalle de Reportes</h4>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Fecha</th>
                                                <th>Cuadrilla</th>
                                                <th>Total Defectos</th>
                                                <th>Defectos Resueltos</th>
                                                <th>Estado</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reportes as $reporte): ?>
                                                <tr>
                                                    <td><?php echo $reporte['id']; ?></td>
                                                    <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                                    <td><?php echo $reporte['cuadrilla']; ?></td>
                                                    <td><?php echo $reporte['total_defectos']; ?></td>
                                                    <td><?php echo $reporte['defectos_resueltos']; ?></td>
                                                    <td>
                                                        <?php if ($reporte['total_defectos'] == 0): ?>
                                                            <span class="badge bg-secondary">Sin defectos</span>
                                                        <?php elseif ($reporte['defectos_resueltos'] == $reporte['total_defectos']): ?>
                                                            <span class="badge bg-success">Completo</span>
                                                        <?php elseif ($reporte['defectos_resueltos'] > 0): ?>
                                                            <span class="badge bg-warning text-dark">Parcial</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger">Pendiente</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <a href="../ver_reporte.php?id=<?php echo $reporte['id']; ?>" class="btn btn-sm btn-info">
                                                            <i class="fas fa-eye"></i> Ver
                                                        </a>
                                                        <a href="../reporte_pdf.php?id=<?php echo $reporte['id']; ?>" class="btn btn-sm btn-secondary" target="_blank">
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
                                    <i class="fas fa-exclamation-triangle me-2"></i>No se encontraron reportes para el inspector en el periodo seleccionado.
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>Seleccione un inspector, mes, año y semana para ver los reportes.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Actualizar semanas al cambiar mes o año
            $('#mes, #anio').change(function() {
                var mes = $('#mes').val();
                var anio = $('#anio').val();
                var inspectorId = $('#inspector_id').val();
                
                // Redireccionar con los nuevos parámetros pero sin semana
                window.location.href = 'por_inspector.php?inspector_id=' + inspectorId + '&mes=' + mes + '&anio=' + anio;
            });
            
            // Mostrar/ocultar opciones basadas en selecciones
            function updateFormState() {
                var inspectorSelected = $('#inspector_id').val() !== '';
                var mesSelected = $('#mes').val() !== '';
                var anioSelected = $('#anio').val() !== '';
                var semanaSelected = $('#semana').val() !== '';
                
                // Habilitar/deshabilitar el botón de filtro
                $('button[type="submit"]').prop('disabled', !inspectorSelected || !mesSelected || !anioSelected || !semanaSelected);
            }
            
            // Ejecutar al cargar y cuando cambian los selects
            updateFormState();
            $('#inspector_id, #mes, #anio, #semana').change(updateFormState);
        });
    </script>
</body>
</html>