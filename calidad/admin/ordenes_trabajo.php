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

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Procesamiento de formularios
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Crear nueva orden de trabajo
    if (isset($_POST['accion']) && $_POST['accion'] === 'crear') {
        $numero_ot = limpiarDato($conn, $_POST['numero_ot']);
        $nombre_equipo = limpiarDato($conn, $_POST['nombre_equipo']);
        
        // Verificar si ya existe una orden de trabajo con el mismo número
        $query = "SELECT COUNT(*) as count FROM ordenes_trabajo WHERE numero_ot = ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $numero_ot);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe una orden de trabajo con el número '$numero_ot'";
            $tipo_mensaje = "danger";
        } else {
            // Insertar nueva orden de trabajo
            $query = "INSERT INTO ordenes_trabajo (numero_ot, nombre_equipo) VALUES (?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ss", $numero_ot, $nombre_equipo);
            
            if ($stmt->execute()) {
                $mensaje = "Orden de trabajo creada exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al crear la orden de trabajo: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Actualizar orden de trabajo
    else if (isset($_POST['accion']) && $_POST['accion'] === 'actualizar') {
        $id = (int)$_POST['id'];
        $numero_ot = limpiarDato($conn, $_POST['numero_ot']);
        $nombre_equipo = limpiarDato($conn, $_POST['nombre_equipo']);
        
        // Verificar si ya existe otra orden de trabajo con el mismo número
        $query = "SELECT COUNT(*) as count FROM ordenes_trabajo WHERE numero_ot = ? AND id != ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $numero_ot, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe otra orden de trabajo con el número '$numero_ot'";
            $tipo_mensaje = "danger";
        } else {
            // Actualizar orden de trabajo
            $query = "UPDATE ordenes_trabajo SET numero_ot = ?, nombre_equipo = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ssi", $numero_ot, $nombre_equipo, $id);
            
            if ($stmt->execute()) {
                $mensaje = "Orden de trabajo actualizada exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar la orden de trabajo: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Eliminar orden de trabajo (desactivar)
    else if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar') {
        $id = (int)$_POST['id'];
        
        // Verificar si la orden de trabajo está siendo usada en algún reporte
        $query = "SELECT COUNT(*) as count FROM defectos_reporte WHERE orden_trabajo_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "No se puede eliminar la orden de trabajo porque está siendo utilizada en reportes";
            $tipo_mensaje = "warning";
        } else {
            // Desactivar la orden de trabajo (borrado lógico)
            $query = "UPDATE ordenes_trabajo SET activo = 0 WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $mensaje = "Orden de trabajo eliminada exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar la orden de trabajo: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
}

// Obtener lista de órdenes de trabajo
$query = "SELECT id, numero_ot, nombre_equipo, fecha_registro FROM ordenes_trabajo WHERE activo = 1 ORDER BY numero_ot";
$result = $conn->query($query);
$ordenes_trabajo = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $ordenes_trabajo[] = $row;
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
    <title>Gestión de Órdenes de Trabajo - Sistema de Registro de Defectos</title>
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
                            <i class="fas fa-cog me-1"></i>Administración
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="soldadores.php">Soldadores</a></li>
                            <li><a class="dropdown-item" href="ordenes_trabajo.php">Órdenes de Trabajo</a></li>
                            <li><a class="dropdown-item" href="tipos_defectos.php">Tipos de Defectos</a></li>
                            <li><a class="dropdown-item" href="usuarios.php">Usuarios</a></li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="reportesDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-chart-bar me-1"></i>Reportes
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="../reportes/por_soldador.php">Por Soldador</a></li>
                            <li><a class="dropdown-item" href="../reportes/soldadores_evaluados.php">Soldadores Evaluados</a></li>
                            <li><a class="dropdown-item" href="../reportes/mensual_soldador.php">Mensual por Soldador</a></li>
                            <li><a class="dropdown-item" href="../reportes/general.php">General</a></li>
                            <li><a class="dropdown-item" href="../reportes/por_orden_trabajo.php">Por Orden de Trabajo</a></li>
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
                        <h2 class="m-0"><i class="fas fa-clipboard-list me-2"></i>Gestión de Órdenes de Trabajo</h2>
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalNuevaOrdenTrabajo">
                            <i class="fas fa-plus me-1"></i>Nueva Orden de Trabajo
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <!-- Filtro de búsqueda -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="buscar-ot" placeholder="Buscar por número OT o nombre de equipo...">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover" id="tabla-ordenes">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Número OT</th>
                                        <th>Nombre del Equipo</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($ordenes_trabajo) > 0): ?>
                                        <?php foreach ($ordenes_trabajo as $ot): ?>
                                            <tr>
                                                <td><?php echo $ot['id']; ?></td>
                                                <td><?php echo $ot['numero_ot']; ?></td>
                                                <td><?php echo $ot['nombre_equipo']; ?></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($ot['fecha_registro'])); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar"
                                                            data-id="<?php echo $ot['id']; ?>"
                                                            data-numero-ot="<?php echo htmlspecialchars($ot['numero_ot']); ?>"
                                                            data-nombre-equipo="<?php echo htmlspecialchars($ot['nombre_equipo']); ?>">
                                                        <i class="fas fa-edit"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger btn-eliminar"
                                                            data-id="<?php echo $ot['id']; ?>"
                                                            data-numero-ot="<?php echo htmlspecialchars($ot['numero_ot']); ?>">
                                                        <i class="fas fa-trash"></i> Eliminar
                                                    </button>
                                                    <a href="../reportes/por_orden_trabajo.php?orden_trabajo_id=<?php echo $ot['id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="fas fa-chart-bar"></i> Reporte
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center">No hay órdenes de trabajo registradas</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Nueva Orden de Trabajo -->
    <div class="modal fade" id="modalNuevaOrdenTrabajo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Nueva Orden de Trabajo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="crear">
                        
                        <div class="mb-3">
                            <label for="numero_ot" class="form-label">Número de Orden de Trabajo</label>
                            <input type="text" class="form-control" id="numero_ot" name="numero_ot" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="nombre_equipo" class="form-label">Nombre del Equipo</label>
                            <input type="text" class="form-control" id="nombre_equipo" name="nombre_equipo" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Editar Orden de Trabajo -->
    <div class="modal fade" id="modalEditarOrdenTrabajo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Editar Orden de Trabajo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="actualizar">
                        <input type="hidden" name="id" id="editar_id">
                        
                        <div class="mb-3">
                            <label for="editar_numero_ot" class="form-label">Número de Orden de Trabajo</label>
                            <input type="text" class="form-control" id="editar_numero_ot" name="numero_ot" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editar_nombre_equipo" class="form-label">Nombre del Equipo</label>
                            <input type="text" class="form-control" id="editar_nombre_equipo" name="nombre_equipo" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Actualizar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Eliminar Orden de Trabajo -->
    <div class="modal fade" id="modalEliminarOrdenTrabajo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-trash me-2"></i>Eliminar Orden de Trabajo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" id="eliminar_id">
                        
                        <p>¿Está seguro que desea eliminar la orden de trabajo <strong id="eliminar_numero_ot"></strong>?</p>
                        <p class="text-danger">Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger">Eliminar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Filtro de búsqueda
            $("#buscar-ot").on("keyup", function() {
                var value = $(this).val().toLowerCase();
                $("#tabla-ordenes tbody tr").filter(function() {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
                });
            });
            
            // Manejar botón editar
            $('.btn-editar').click(function() {
                const id = $(this).data('id');
                const numeroOt = $(this).data('numero-ot');
                const nombreEquipo = $(this).data('nombre-equipo');
                
                $('#editar_id').val(id);
                $('#editar_numero_ot').val(numeroOt);
                $('#editar_nombre_equipo').val(nombreEquipo);
                
                $('#modalEditarOrdenTrabajo').modal('show');
            });
            
            // Manejar botón eliminar
            $('.btn-eliminar').click(function() {
                const id = $(this).data('id');
                const numeroOt = $(this).data('numero-ot');
                
                $('#eliminar_id').val(id);
                $('#eliminar_numero_ot').text(numeroOt);
                
                $('#modalEliminarOrdenTrabajo').modal('show');
            });
        });
    </script>
</body>
</html>