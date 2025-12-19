<?php
session_start();

// Verificar si está autorizado
if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
    header('Location: index.php');
    exit;
}

// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Procesar cambios de estado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_cambios'])) {
    if (isset($_POST['estado']) && is_array($_POST['estado'])) {
        // Obtener el ID del usuario actual de la sesión (o usar un valor predeterminado si no está disponible)
        $usuario_id = isset($_SESSION['usuario_id']) ? $_SESSION['usuario_id'] : 1;
        $cambios_realizados = 0;
        
        foreach ($_POST['estado'] as $agrupacion => $nuevo_estado) {
            // Decodificar la agrupación en sus componentes
            list($soldador_id, $orden_trabajo_id, $tipo_defecto_id, $reporte_id) = explode('-', $agrupacion);
            $nuevo_estado = (int)$nuevo_estado;
            
            // Iniciar transacción
            $conn->begin_transaction();
            
            try {
                // Actualizar el estado de todos los defectos que coinciden con la agrupación
                $query = "UPDATE defectos_reporte SET resuelto = ? 
                          WHERE soldador_id = ? AND orden_trabajo_id = ? AND tipo_defecto_id = ? AND reporte_id = ? AND resuelto != ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("iiiiii", $nuevo_estado, $soldador_id, $orden_trabajo_id, $tipo_defecto_id, $reporte_id, $nuevo_estado);
                $stmt->execute();
                
                // Obtener el número de filas afectadas
                $filas_afectadas = $stmt->affected_rows;
                
                if ($filas_afectadas > 0) {
                    // Obtener los IDs de los defectos actualizados para registrar en la auditoría
                    $query_defectos = "SELECT id FROM defectos_reporte 
                                      WHERE soldador_id = ? AND orden_trabajo_id = ? AND tipo_defecto_id = ? AND reporte_id = ? AND resuelto = ?";
                    $stmt_defectos = $conn->prepare($query_defectos);
                    $stmt_defectos->bind_param("iiiii", $soldador_id, $orden_trabajo_id, $tipo_defecto_id, $reporte_id, $nuevo_estado);
                    $stmt_defectos->execute();
                    $result_defectos = $stmt_defectos->get_result();
                    
                    while ($row_defecto = $result_defectos->fetch_assoc()) {
                        // Registrar el cambio en la auditoría para cada defecto
                        $defecto_id = $row_defecto['id'];
                        $estado_anterior = $nuevo_estado == 1 ? 0 : 1; // El estado anterior es el opuesto al nuevo
                        
                        $query_auditoria = "INSERT INTO auditoria_resoluciones (defecto_reporte_id, usuario_id, estado_anterior, estado_nuevo)
                                          VALUES (?, ?, ?, ?)";
                        $stmt_auditoria = $conn->prepare($query_auditoria);
                        $stmt_auditoria->bind_param("iiii", $defecto_id, $usuario_id, $estado_anterior, $nuevo_estado);
                        $stmt_auditoria->execute();
                    }
                    
                    $cambios_realizados += $filas_afectadas;
                }
                
                // Confirmar transacción
                $conn->commit();
            } catch (Exception $e) {
                // Revertir transacción en caso de error
                $conn->rollback();
                $mensaje = "Error al actualizar el estado: " . $e->getMessage();
                $tipo_mensaje = "danger";
                break;
            }
        }
        
        if ($cambios_realizados > 0) {
            $mensaje = "Se actualizaron $cambios_realizados defecto(s) exitosamente";
            $tipo_mensaje = "success";
            
            // Si viene de un reporte específico, mantener el filtro después de guardar
            if (isset($_POST['reporte_id']) && is_numeric($_POST['reporte_id'])) {
                $reporte_id = (int)$_POST['reporte_id'];
                header("Location: edicion_defectos.php?reporte_id=$reporte_id&resuelto=pendientes");
                exit;
            }
        } elseif (empty($mensaje)) {
            $mensaje = "No se realizaron cambios";
            $tipo_mensaje = "info";
        }
    }
}

// Parámetros de filtrado
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';
$soldador_id = isset($_GET['soldador_id']) ? (int)$_GET['soldador_id'] : 0;
$orden_trabajo_id = isset($_GET['orden_trabajo_id']) ? (int)$_GET['orden_trabajo_id'] : 0;
$resuelto = isset($_GET['resuelto']) ? $_GET['resuelto'] : 'pendientes'; // Por defecto, mostrar pendientes
$reporte_id = isset($_GET['reporte_id']) ? (int)$_GET['reporte_id'] : 0;

// Si llega desde ver_reporte.php, filtrar automáticamente por pendientes
if ($reporte_id > 0 && isset($_GET['resuelto']) && $_GET['resuelto'] === 'pendientes') {
    $resuelto = 'pendientes';
}

// Consulta base para obtener defectos agrupados
$query = "SELECT 
             dr.soldador_id,
             dr.orden_trabajo_id,
             dr.tipo_defecto_id,
             dr.reporte_id,
             r.fecha_reporte,
             s.ficha, 
             s.clave_soldador, 
             s.nombre as soldador_nombre,
             ot.numero_ot, 
             ot.nombre_equipo,
             td.nombre as tipo_defecto,
             SUM(dr.cantidad) as cantidad_total,
             MIN(dr.resuelto) as hay_pendientes,
             GROUP_CONCAT(DISTINCT dr.comentario SEPARATOR ' | ') as comentarios
          FROM defectos_reporte dr
          JOIN reportes r ON dr.reporte_id = r.id
          JOIN soldadores s ON dr.soldador_id = s.id
          JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
          JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
          WHERE 1=1";

$params = [];
$param_types = '';

// Aplicar filtros
if (!empty($fecha_inicio)) {
    $query .= " AND r.fecha_reporte >= ?";
    $params[] = $fecha_inicio;
    $param_types .= 's';
}

if (!empty($fecha_fin)) {
    $query .= " AND r.fecha_reporte <= ?";
    $params[] = $fecha_fin;
    $param_types .= 's';
}

if ($soldador_id > 0) {
    $query .= " AND dr.soldador_id = ?";
    $params[] = $soldador_id;
    $param_types .= 'i';
}

if ($orden_trabajo_id > 0) {
    $query .= " AND dr.orden_trabajo_id = ?";
    $params[] = $orden_trabajo_id;
    $param_types .= 'i';
}

if ($resuelto !== 'todos') {
    $resuelto_val = ($resuelto === 'resueltos') ? 1 : 0;
    $query .= " AND dr.resuelto = ?";
    $params[] = $resuelto_val;
    $param_types .= 'i';
}

// Aplicar filtro de reporte específico si viene desde ver_reporte.php
if ($reporte_id > 0) {
    $query .= " AND r.id = ?";
    $params[] = $reporte_id;
    $param_types .= 'i';
}

// Agrupar por los campos relevantes
$query .= " GROUP BY dr.soldador_id, dr.orden_trabajo_id, dr.tipo_defecto_id, dr.reporte_id, r.fecha_reporte";
$query .= " ORDER BY r.fecha_reporte DESC, r.id DESC, s.nombre";

// Depuración - guardar la consulta y parámetros para verificación
$debug_info = "Query: $query, Params: " . implode(", ", $params) . ", Types: $param_types";

$stmt = $conn->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($param_types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Verificar si hay errores en la consulta
if (!$result) {
    $mensaje = "Error en la consulta: " . $conn->error;
    $tipo_mensaje = "danger";
}

$defectos = [];
while ($result && $row = $result->fetch_assoc()) {
    // Si estamos filtrando por pendientes, solo incluir grupos que tienen al menos un defecto pendiente
    if ($resuelto === 'pendientes' && $row['hay_pendientes'] != 0) {
        continue;
    }
    // Si estamos filtrando por resueltos, solo incluir grupos que tienen todos los defectos resueltos
    if ($resuelto === 'resueltos' && $row['hay_pendientes'] == 0) {
        continue;
    }
    
    $defectos[] = $row;
}

// Obtener lista de soldadores para el filtro
$query_soldadores = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result_soldadores = $conn->query($query_soldadores);
$soldadores = [];
if ($result_soldadores) {
    while ($row = $result_soldadores->fetch_assoc()) {
        $soldadores[] = $row;
    }
}

// Obtener lista de órdenes de trabajo para el filtro
$query_ot = "SELECT id, numero_ot, nombre_equipo FROM ordenes_trabajo WHERE activo = 1 ORDER BY numero_ot";
$result_ot = $conn->query($query_ot);
$ordenes_trabajo = [];
if ($result_ot) {
    while ($row = $result_ot->fetch_assoc()) {
        $ordenes_trabajo[] = $row;
    }
}

// Obtener información del reporte si aplica
$nombre_reporte = "";
if ($reporte_id > 0) {
    $query_reporte = "SELECT CONCAT('Reporte #', id, ' - ', DATE_FORMAT(fecha_reporte, '%d/%m/%Y')) AS nombre 
                     FROM reportes WHERE id = ?";
    $stmt = $conn->prepare($query_reporte);
    $stmt->bind_param("i", $reporte_id);
    $stmt->execute();
    $result_reporte = $stmt->get_result();
    if ($result_reporte->num_rows > 0) {
        $nombre_reporte = $result_reporte->fetch_assoc()['nombre'];
    }
}

// Verificar si el reporte tiene defectos en general (sin filtro de estado)
$tiene_defectos = false;
$tiene_pendientes = false;
if ($reporte_id > 0) {
    $query_verificar = "SELECT COUNT(*) as total, SUM(CASE WHEN resuelto = 0 THEN 1 ELSE 0 END) as pendientes 
                       FROM defectos_reporte WHERE reporte_id = ?";
    $stmt = $conn->prepare($query_verificar);
    $stmt->bind_param("i", $reporte_id);
    $stmt->execute();
    $result_verificar = $stmt->get_result();
    if ($row_verificar = $result_verificar->fetch_assoc()) {
        $tiene_defectos = ($row_verificar['total'] > 0);
        $tiene_pendientes = ($row_verificar['pendientes'] > 0);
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
    <title>Edición de Estados de Defectos - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="panel.php">
                <i class="fas fa-clipboard-check me-2"></i>Panel de Calidad
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="panel.php">
                            <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-cog me-1"></i>Administración
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="admin/soldadores.php">Soldadores</a></li>
                            <li><a class="dropdown-item" href="admin/ordenes_trabajo.php">Órdenes de Trabajo</a></li>
                            <li><a class="dropdown-item" href="admin/tipos_defectos.php">Tipos de Defectos</a></li>
                            <li><a class="dropdown-item" href="admin/usuarios.php">Usuarios</a></li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="reportesDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-chart-bar me-1"></i>Reportes
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="reportes/por_soldador.php">Por Soldador</a></li>
                            <li><a class="dropdown-item" href="reportes/soldadores_evaluados.php">Soldadores Evaluados</a></li>
                            <li><a class="dropdown-item" href="reportes/mensual_soldador.php">Mensual por Soldador</a></li>
                            <li><a class="dropdown-item" href="reportes/general.php">General</a></li>
                            <li><a class="dropdown-item" href="reportes/por_orden_trabajo.php">Por Orden de Trabajo</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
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
                        <div>
                            <h2 class="m-0"><i class="fas fa-edit me-2"></i>Edición de Estados de Defectos</h2>
                            <?php if (!empty($nombre_reporte)): ?>
                                <div class="text-muted mt-1"><?php echo $nombre_reporte; ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if ($reporte_id > 0): ?>
                            <a href="ver_reporte.php?id=<?php echo $reporte_id; ?>" class="btn btn-outline-secondary">
                                <i class="fas fa-arrow-left me-1"></i>Volver al Reporte
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <!-- Filtros -->
                        <form method="get" action="" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-2">
                                    <label for="fecha_inicio" class="form-label">Fecha Inicio</label>
                                    <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="<?php echo $fecha_inicio; ?>">
                                </div>
                                <div class="col-md-2">
                                    <label for="fecha_fin" class="form-label">Fecha Fin</label>
                                    <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="<?php echo $fecha_fin; ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="soldador_id" class="form-label">Soldador</label>
                                    <select class="form-select" id="soldador_id" name="soldador_id">
                                        <option value="0">Todos los soldadores</option>
                                        <?php foreach ($soldadores as $soldador): ?>
                                            <option value="<?php echo $soldador['id']; ?>" <?php echo $soldador_id == $soldador['id'] ? 'selected' : ''; ?>>
                                                <?php echo $soldador['ficha'] . ' - ' . $soldador['nombre']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="orden_trabajo_id" class="form-label">Orden de Trabajo</label>
                                    <select class="form-select" id="orden_trabajo_id" name="orden_trabajo_id">
                                        <option value="0">Todas las órdenes</option>
                                        <?php foreach ($ordenes_trabajo as $ot): ?>
                                            <option value="<?php echo $ot['id']; ?>" <?php echo $orden_trabajo_id == $ot['id'] ? 'selected' : ''; ?>>
                                                <?php echo $ot['numero_ot'] . ' - ' . $ot['nombre_equipo']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="resuelto" class="form-label">Estado</label>
                                    <select class="form-select" id="resuelto" name="resuelto">
                                        <option value="todos" <?php echo $resuelto == 'todos' ? 'selected' : ''; ?>>Todos</option>
                                        <option value="pendientes" <?php echo $resuelto == 'pendientes' ? 'selected' : ''; ?>>Pendientes</option>
                                        <option value="resueltos" <?php echo $resuelto == 'resueltos' ? 'selected' : ''; ?>>Resueltos</option>
                                    </select>
                                </div>
                            </div>
                            <!-- Campo oculto para mantener el reporte_id en los filtros -->
                            <?php if ($reporte_id > 0): ?>
                                <input type="hidden" name="reporte_id" value="<?php echo $reporte_id; ?>">
                            <?php endif; ?>
                            <div class="row mt-3">
                                <div class="col-md-12 d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter me-1"></i>Filtrar
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if (count($defectos) > 0): ?>
                            <form method="post" action="">
                                <!-- Campo oculto para mantener el reporte_id en POST -->
                                <?php if ($reporte_id > 0): ?>
                                    <input type="hidden" name="reporte_id" value="<?php echo $reporte_id; ?>">
                                <?php endif; ?>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>Reporte</th>
                                                <th>Fecha</th>
                                                <th>Soldador</th>
                                                <th>Orden de Trabajo</th>
                                                <th>Tipo de Defecto</th>
                                                <th>Cantidad</th>
                                                <th>Estado</th>
                                                <th>Comentario</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($defectos as $defecto): ?>
                                                <tr>
                                                    <td>
                                                        <a href="ver_reporte.php?id=<?php echo $defecto['reporte_id']; ?>" 
                                                           class="btn btn-sm btn-outline-primary">
                                                            #<?php echo $defecto['reporte_id']; ?>
                                                        </a>
                                                    </td>
                                                    <td><?php echo date('d/m/Y', strtotime($defecto['fecha_reporte'])); ?></td>
                                                    <td>
                                                        <strong><?php echo $defecto['ficha']; ?></strong><br>
                                                        <?php echo $defecto['soldador_nombre']; ?>
                                                    </td>
                                                    <td>
                                                        <strong><?php echo $defecto['numero_ot']; ?></strong><br>
                                                        <?php echo $defecto['nombre_equipo']; ?>
                                                    </td>
                                                    <td><?php echo $defecto['tipo_defecto']; ?></td>
                                                    <td class="text-center">
                                                        <span class="badge bg-primary rounded-pill">
                                                            <?php echo $defecto['cantidad_total']; ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php 
                                                        // Crear una clave única para la agrupación
                                                        $agrupacion_key = $defecto['soldador_id'] . '-' . $defecto['orden_trabajo_id'] . '-' . $defecto['tipo_defecto_id'] . '-' . $defecto['reporte_id'];
                                                        ?>
                                                        <select class="form-select form-select-sm" name="estado[<?php echo $agrupacion_key; ?>]">
                                                            <option value="0" <?php echo $defecto['hay_pendientes'] == 0 ? 'selected' : ''; ?>>Pendiente</option>
                                                            <option value="1" <?php echo $defecto['hay_pendientes'] == 1 ? 'selected' : ''; ?>>Resuelto</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <?php 
                                                        // Mostrar los comentarios concatenados, si hay más de uno
                                                        echo $defecto['comentarios']; 
                                                        ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-3">
                                    <button type="submit" name="guardar_cambios" value="1" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i>Guardar Cambios
                                    </button>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <?php if ($reporte_id > 0 && $resuelto == 'pendientes' && $tiene_defectos && !$tiene_pendientes): ?>
                                    No hay defectos pendientes para este reporte. Todos los defectos han sido resueltos.
                                <?php elseif ($reporte_id > 0 && !$tiene_defectos): ?>
                                    Este reporte no tiene defectos registrados.
                                <?php else: ?>
                                    No se encontraron defectos con los criterios especificados.
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($reporte_id > 0 && $resuelto == 'pendientes' && $tiene_defectos && !$tiene_pendientes): ?>
                                <div class="mt-3">
                                    <a href="edicion_defectos.php?reporte_id=<?php echo $reporte_id; ?>&resuelto=todos" class="btn btn-outline-primary">
                                        <i class="fas fa-eye me-1"></i>Ver todos los defectos de este reporte
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($_GET['debug']) && $_GET['debug'] == 1): ?>
        <div class="container">
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            <h3>Información de Depuración</h3>
                        </div>
                        <div class="card-body">
                            <pre><?php echo $debug_info; ?></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Resaltar cambios de estado
            $('select[name^="estado"]').change(function() {
                $(this).addClass('bg-warning');
            });
        });
    </script>
</body>
</html>