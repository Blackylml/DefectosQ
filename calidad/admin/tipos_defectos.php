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
    // Crear nuevo tipo de defecto
    if (isset($_POST['accion']) && $_POST['accion'] === 'crear') {
        $nombre = limpiarDato($conn, $_POST['nombre']);
        $descripcion = isset($_POST['descripcion']) ? limpiarDato($conn, $_POST['descripcion']) : '';
        
        // Verificar si ya existe un tipo de defecto con el mismo nombre
        $query = "SELECT COUNT(*) as count FROM tipos_defectos WHERE nombre = ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $nombre);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe un tipo de defecto con el nombre '$nombre'";
            $tipo_mensaje = "danger";
        } else {
            // Insertar nuevo tipo de defecto
            $query = "INSERT INTO tipos_defectos (nombre, descripcion) VALUES (?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ss", $nombre, $descripcion);
            
            if ($stmt->execute()) {
                $mensaje = "Tipo de defecto creado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al crear el tipo de defecto: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Actualizar tipo de defecto
    else if (isset($_POST['accion']) && $_POST['accion'] === 'actualizar') {
        $id = (int)$_POST['id'];
        $nombre = limpiarDato($conn, $_POST['nombre']);
        $descripcion = isset($_POST['descripcion']) ? limpiarDato($conn, $_POST['descripcion']) : '';
        
        // Verificar si ya existe otro tipo de defecto con el mismo nombre
        $query = "SELECT COUNT(*) as count FROM tipos_defectos WHERE nombre = ? AND id != ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $nombre, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe otro tipo de defecto con el nombre '$nombre'";
            $tipo_mensaje = "danger";
        } else {
            // Actualizar tipo de defecto
            $query = "UPDATE tipos_defectos SET nombre = ?, descripcion = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ssi", $nombre, $descripcion, $id);
            
            if ($stmt->execute()) {
                $mensaje = "Tipo de defecto actualizado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar el tipo de defecto: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Eliminar tipo de defecto (desactivar)
    else if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar') {
        $id = (int)$_POST['id'];
        
        // Verificar si el tipo de defecto está siendo usado en algún reporte
        $query = "SELECT COUNT(*) as count FROM defectos_reporte WHERE tipo_defecto_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "No se puede eliminar el tipo de defecto porque está siendo utilizado en reportes";
            $tipo_mensaje = "warning";
        } else {
            // Desactivar el tipo de defecto (borrado lógico)
            $query = "UPDATE tipos_defectos SET activo = 0 WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $mensaje = "Tipo de defecto eliminado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar el tipo de defecto: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
}

// Obtener lista de tipos de defectos
$query = "SELECT id, nombre, descripcion, fecha_registro FROM tipos_defectos WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$tipos_defectos = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $tipos_defectos[] = $row;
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
    <title>Gestión de Tipos de Defectos - Sistema de Registro de Defectos</title>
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
                        <h2 class="m-0"><i class="fas fa-exclamation-triangle me-2"></i>Gestión de Tipos de Defectos</h2>
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalNuevoTipoDefecto">
                            <i class="fas fa-plus me-1"></i>Nuevo Tipo de Defecto
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Nombre</th>
                                        <th>Descripción</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($tipos_defectos) > 0): ?>
                                        <?php foreach ($tipos_defectos as $tipo): ?>
                                            <tr>
                                                <td><?php echo $tipo['id']; ?></td>
                                                <td><?php echo $tipo['nombre']; ?></td>
                                                <td><?php echo $tipo['descripcion']; ?></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($tipo['fecha_registro'])); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar"
                                                            data-id="<?php echo $tipo['id']; ?>"
                                                            data-nombre="<?php echo htmlspecialchars($tipo['nombre']); ?>"
                                                            data-descripcion="<?php echo htmlspecialchars($tipo['descripcion']); ?>">
                                                        <i class="fas fa-edit"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger btn-eliminar"
                                                            data-id="<?php echo $tipo['id']; ?>"
                                                            data-nombre="<?php echo htmlspecialchars($tipo['nombre']); ?>">
                                                        <i class="fas fa-trash"></i> Eliminar
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center">No hay tipos de defectos registrados</td>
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

    <!-- Modal Nuevo Tipo de Defecto -->
    <div class="modal fade" id="modalNuevoTipoDefecto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Nuevo Tipo de Defecto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="crear">
                        
                        <div class="mb-3">
                            <label for="nombre" class="form-label">Nombre del Tipo de Defecto</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="descripcion" class="form-label">Descripción</label>
                            <textarea class="form-control" id="descripcion" name="descripcion" rows="3"></textarea>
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

    <!-- Modal Editar Tipo de Defecto -->
    <div class="modal fade" id="modalEditarTipoDefecto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Editar Tipo de Defecto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="actualizar">
                        <input type="hidden" name="id" id="editar_id">
                        
                        <div class="mb-3">
                            <label for="editar_nombre" class="form-label">Nombre del Tipo de Defecto</label>
                            <input type="text" class="form-control" id="editar_nombre" name="nombre" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editar_descripcion" class="form-label">Descripción</label>
                            <textarea class="form-control" id="editar_descripcion" name="descripcion" rows="3"></textarea>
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

    <!-- Modal Eliminar Tipo de Defecto -->
    <div class="modal fade" id="modalEliminarTipoDefecto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-trash me-2"></i>Eliminar Tipo de Defecto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" id="eliminar_id">
                        
                        <p>¿Está seguro que desea eliminar el tipo de defecto <strong id="eliminar_nombre"></strong>?</p>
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
            // Manejar botón editar
            $('.btn-editar').click(function() {
                const id = $(this).data('id');
                const nombre = $(this).data('nombre');
                const descripcion = $(this).data('descripcion');
                
                $('#editar_id').val(id);
                $('#editar_nombre').val(nombre);
                $('#editar_descripcion').val(descripcion);
                
                $('#modalEditarTipoDefecto').modal('show');
            });
            
            // Manejar botón eliminar
            $('.btn-eliminar').click(function() {
                const id = $(this).data('id');
                const nombre = $(this).data('nombre');
                
                $('#eliminar_id').val(id);
                $('#eliminar_nombre').text(nombre);
                
                $('#modalEliminarTipoDefecto').modal('show');
            });
        });
    </script>
</body>
</html>