<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Parámetros de paginación
$registros_por_pagina = 10;
$pagina_actual = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
$inicio = ($pagina_actual - 1) * $registros_por_pagina;

// Parámetros de filtrado
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';
$cuadrilla = isset($_GET['cuadrilla']) ? $_GET['cuadrilla'] : '';

// Construir la consulta base
$query_base = "FROM reportes r
               JOIN cuadrillas c ON r.cuadrilla_id = c.id
               JOIN usuarios u ON r.inspector_id = u.id";

$where_clauses = [];
$params = [];
$param_types = '';

// Aplicar filtros si existen
if (!empty($fecha_inicio)) {
    $where_clauses[] = "r.fecha_reporte >= ?";
    $params[] = $fecha_inicio;
    $param_types .= 's';
}

if (!empty($fecha_fin)) {
    $where_clauses[] = "r.fecha_reporte <= ?";
    $params[] = $fecha_fin;
    $param_types .= 's';
}

if (!empty($cuadrilla)) {
    $where_clauses[] = "c.nombre LIKE ?";
    $params[] = "%$cuadrilla%";
    $param_types .= 's';
}

// Construir la cláusula WHERE si hay filtros
$where_clause = '';
if (!empty($where_clauses)) {
    $where_clause = " WHERE " . implode(' AND ', $where_clauses);
}

// Consulta para contar el total de registros
$query_count = "SELECT COUNT(*) as total " . $query_base . $where_clause;
$stmt_count = $conn->prepare($query_count);

if (!empty($params)) {
    $stmt_count->bind_param($param_types, ...$params);
}

$stmt_count->execute();
$result_count = $stmt_count->get_result();
$row_count = $result_count->fetch_assoc();
$total_registros = $row_count['total'];

// Calcular el total de páginas
$total_paginas = ceil($total_registros / $registros_por_pagina);

// Consulta para obtener los reportes con paginación
$query = "SELECT r.id, r.fecha_reporte, c.nombre as cuadrilla_nombre, u.nombre as inspector_nombre,
                 (SELECT COUNT(*) FROM defectos_reporte WHERE reporte_id = r.id) as total_defectos
          " . $query_base . $where_clause . "
          ORDER BY r.fecha_reporte DESC, r.id DESC
          LIMIT ?, ?";

$stmt = $conn->prepare($query);

// Agregar parámetros de paginación
$params[] = $inicio;
$params[] = $registros_por_pagina;
$param_types .= 'ii';

$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$reportes = [];
while ($row = $result->fetch_assoc()) {
    $reportes[] = $row;
}

// Obtener lista de cuadrillas para el filtro
$query_cuadrillas = "SELECT DISTINCT c.nombre
                     FROM cuadrillas c
                     JOIN reportes r ON c.id = r.cuadrilla_id
                     ORDER BY c.nombre";
$result_cuadrillas = $conn->query($query_cuadrillas);
$cuadrillas = [];
if ($result_cuadrillas) {
    while ($row = $result_cuadrillas->fetch_assoc()) {
        $cuadrillas[] = $row['nombre'];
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
    <title>Reportes Anteriores - Sistema de Registro de Defectos</title>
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
                        <a class="nav-link" href="index.php">
                            <i class="fas fa-tachometer-alt me-1"></i>Panel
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
                        <h2 class="m-0"><i class="fas fa-history me-2"></i>Reportes Anteriores</h2>
                        <a href="crear_reporte.php" class="btn btn-success">
                            <i class="fas fa-plus me-1"></i>Nuevo Reporte
                        </a>
                    </div>
                    <div class="card-body">
                        <!-- Filtros -->
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="fecha_inicio" class="form-label">Fecha Inicio</label>
                                    <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="<?php echo $fecha_inicio; ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="fecha_fin" class="form-label">Fecha Fin</label>
                                    <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="<?php echo $fecha_fin; ?>">
                                </div>
                                <div class="col-md-4">
                                    <label for="cuadrilla" class="form-label">Cuadrilla</label>
                                    <input type="text" class="form-control" id="cuadrilla" name="cuadrilla" list="lista-cuadrillas" value="<?php echo $cuadrilla; ?>">
                                    <datalist id="lista-cuadrillas">
                                        <?php foreach ($cuadrillas as $c): ?>
                                            <option value="<?php echo $c; ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <div class="d-grid gap-2 w-100">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-filter me-1"></i>Filtrar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>

                        <!-- Tabla de reportes -->
                        <?php if (count($reportes) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Fecha</th>
                                            <th>Cuadrilla</th>
                                            <th>Inspector</th>
                                            <th>Total Defectos</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reportes as $reporte): ?>
                                            <tr>
                                                <td><?php echo $reporte['id']; ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                                <td><?php echo $reporte['cuadrilla_nombre']; ?></td>
                                                <td><?php echo $reporte['inspector_nombre']; ?></td>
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

                            <!-- Paginación -->
                            <?php if ($total_paginas > 1): ?>
                                <nav aria-label="Paginación de reportes" class="mt-4">
                                    <ul class="pagination justify-content-center">
                                        <?php if ($pagina_actual > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?pagina=1<?php echo !empty($fecha_inicio) ? '&fecha_inicio='.$fecha_inicio : ''; ?><?php echo !empty($fecha_fin) ? '&fecha_fin='.$fecha_fin : ''; ?><?php echo !empty($cuadrilla) ? '&cuadrilla='.$cuadrilla : ''; ?>">
                                                    <i class="fas fa-angle-double-left"></i>
                                                </a>
                                            </li>
                                            <li class="page-item">
                                                <a class="page-link" href="?pagina=<?php echo $pagina_actual - 1; ?><?php echo !empty($fecha_inicio) ? '&fecha_inicio='.$fecha_inicio : ''; ?><?php echo !empty($fecha_fin) ? '&fecha_fin='.$fecha_fin : ''; ?><?php echo !empty($cuadrilla) ? '&cuadrilla='.$cuadrilla : ''; ?>">
                                                    <i class="fas fa-angle-left"></i>
                                                </a>
                                            </li>
                                        <?php endif; ?>

                                        <?php
                                        $rango = 2;
                                        $desde = max(1, $pagina_actual - $rango);
                                        $hasta = min($total_paginas, $pagina_actual + $rango);

                                        if ($desde > 1) {
                                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                        }

                                        for ($i = $desde; $i <= $hasta; $i++):
                                        ?>
                                            <li class="page-item <?php echo $i == $pagina_actual ? 'active' : ''; ?>">
                                                <a class="page-link" href="?pagina=<?php echo $i; ?><?php echo !empty($fecha_inicio) ? '&fecha_inicio='.$fecha_inicio : ''; ?><?php echo !empty($fecha_fin) ? '&fecha_fin='.$fecha_fin : ''; ?><?php echo !empty($cuadrilla) ? '&cuadrilla='.$cuadrilla : ''; ?>">
                                                    <?php echo $i; ?>
                                                </a>
                                            </li>
                                        <?php endfor;

                                        if ($hasta < $total_paginas) {
                                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                        }
                                        ?>

                                        <?php if ($pagina_actual < $total_paginas): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?pagina=<?php echo $pagina_actual + 1; ?><?php echo !empty($fecha_inicio) ? '&fecha_inicio='.$fecha_inicio : ''; ?><?php echo !empty($fecha_fin) ? '&fecha_fin='.$fecha_fin : ''; ?><?php echo !empty($cuadrilla) ? '&cuadrilla='.$cuadrilla : ''; ?>">
                                                    <i class="fas fa-angle-right"></i>
                                                </a>
                                            </li>
                                            <li class="page-item">
                                                <a class="page-link" href="?pagina=<?php echo $total_paginas; ?><?php echo !empty($fecha_inicio) ? '&fecha_inicio='.$fecha_inicio : ''; ?><?php echo !empty($fecha_fin) ? '&fecha_fin='.$fecha_fin : ''; ?><?php echo !empty($cuadrilla) ? '&cuadrilla='.$cuadrilla : ''; ?>">
                                                    <i class="fas fa-angle-double-right"></i>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </nav>
                            <?php endif; ?>

                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>No se encontraron reportes con los criterios especificados.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</body>
</html>