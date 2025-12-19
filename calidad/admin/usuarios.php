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
    // Crear nuevo inspector
    if (isset($_POST['accion']) && $_POST['accion'] === 'crear') {
        $nombre = limpiarDato($conn, $_POST['nombre']);
        $usuario = limpiarDato($conn, $_POST['usuario']);
        $clave = password_hash($_POST['clave'], PASSWORD_DEFAULT);
        $rol_id = 1; // Inspector
        
        // Verificar si ya existe un usuario con el mismo nombre de usuario
        $query = "SELECT COUNT(*) as count FROM usuarios WHERE usuario = ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $usuario);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe un usuario con ese nombre de usuario";
            $tipo_mensaje = "danger";
        } else {
            // Insertar nuevo inspector
            $query = "INSERT INTO usuarios (nombre, usuario, clave, rol_id) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sssi", $nombre, $usuario, $clave, $rol_id);
            
            if ($stmt->execute()) {
                $mensaje = "Inspector creado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al crear el inspector: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Actualizar inspector
    else if (isset($_POST['accion']) && $_POST['accion'] === 'actualizar') {
        $id = (int)$_POST['id'];
        $nombre = limpiarDato($conn, $_POST['nombre']);
        $usuario = limpiarDato($conn, $_POST['usuario']);
        $cambiar_clave = isset($_POST['cambiar_clave']) && $_POST['cambiar_clave'] === '1';
        
        // Verificar si ya existe otro usuario con el mismo nombre de usuario
        $query = "SELECT COUNT(*) as count FROM usuarios WHERE usuario = ? AND id != ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $usuario, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe otro usuario con ese nombre de usuario";
            $tipo_mensaje = "danger";
        } else {
            // Actualizar inspector con o sin cambio de clave
            if ($cambiar_clave && !empty($_POST['clave'])) {
                $clave = password_hash($_POST['clave'], PASSWORD_DEFAULT);
                $query = "UPDATE usuarios SET nombre = ?, usuario = ?, clave = ? WHERE id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssi", $nombre, $usuario, $clave, $id);
            } else {
                $query = "UPDATE usuarios SET nombre = ?, usuario = ? WHERE id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("ssi", $nombre, $usuario, $id);
            }
            
            if ($stmt->execute()) {
                $mensaje = "Inspector actualizado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar el inspector: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Eliminar inspector (desactivar)
    else if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar') {
        $id = (int)$_POST['id'];
        
        // Verificar si el inspector está siendo usado en algún reporte
        $query = "SELECT COUNT(*) as count FROM reportes WHERE inspector_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "No se puede eliminar el inspector porque está asociado a reportes existentes";
            $tipo_mensaje = "warning";
        } else {
            // Desactivar el inspector (borrado lógico)
            $query = "UPDATE usuarios SET activo = 0 WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $mensaje = "Inspector eliminado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar el inspector: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
}

// Obtener lista de inspectores
$query = "SELECT id, nombre, usuario, fecha_registro FROM usuarios WHERE rol_id = 1 AND activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$inspectores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $inspectores[] = $row;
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
    <title>Gestión de Inspectores - Sistema de Registro de Defectos</title>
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
                            <li><a class="dropdown-item" href="inspectores.php">Inspectores</a></li>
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
                        <h2 class="m-0"><i class="fas fa-user-hard-hat me-2"></i>Gestión de Inspectores</h2>
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalNuevoInspector">
                            <i class="fas fa-plus me-1"></i>Nuevo Inspector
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
                                    <input type="text" class="form-control" id="buscar-inspector" placeholder="Buscar por nombre o usuario...">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover" id="tabla-inspectores">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Nombre</th>
                                        <th>Usuario</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($inspectores) > 0): ?>
                                        <?php foreach ($inspectores as $inspector): ?>
                                            <tr>
                                                <td><?php echo $inspector['id']; ?></td>
                                                <td><?php echo $inspector['nombre']; ?></td>
                                                <td><?php echo $inspector['usuario']; ?></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($inspector['fecha_registro'])); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar"
                                                            data-id="<?php echo $inspector['id']; ?>"
                                                            data-nombre="<?php echo htmlspecialchars($inspector['nombre']); ?>"
                                                            data-usuario="<?php echo htmlspecialchars($inspector['usuario']); ?>">
                                                        <i class="fas fa-edit"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger btn-eliminar"
                                                            data-id="<?php echo $inspector['id']; ?>"
                                                            data-nombre="<?php echo htmlspecialchars($inspector['nombre']); ?>">
                                                        <i class="fas fa-trash"></i> Eliminar
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center">No hay inspectores registrados</td>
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

    <!-- Modal Nuevo Inspector -->
    <div class="modal fade" id="modalNuevoInspector" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Nuevo Inspector</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="crear">
                        
                        <div class="mb-3">
                            <label for="nombre" class="form-label">Nombre Completo</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="usuario" class="form-label">Nombre de Usuario</label>
                            <input type="text" class="form-control" id="usuario" name="usuario" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="clave" class="form-label">Contraseña</label>
                            <input type="password" class="form-control" id="clave" name="clave" required>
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

    <!-- Modal Editar Inspector -->
    <div class="modal fade" id="modalEditarInspector" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Editar Inspector</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="actualizar">
                        <input type="hidden" name="id" id="editar_id">
                        
                        <div class="mb-3">
                            <label for="editar_nombre" class="form-label">Nombre Completo</label>
                            <input type="text" class="form-control" id="editar_nombre" name="nombre" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editar_usuario" class="form-label">Nombre de Usuario</label>
                            <input type="text" class="form-control" id="editar_usuario" name="usuario" required>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="cambiar_clave" name="cambiar_clave" value="1">
                            <label class="form-check-label" for="cambiar_clave">Cambiar Contraseña</label>
                        </div>
                        
                        <div class="mb-3" id="div_clave" style="display: none;">
                            <label for="editar_clave" class="form-label">Nueva Contraseña</label>
                            <input type="password" class="form-control" id="editar_clave" name="clave">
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

    <!-- Modal Eliminar Inspector -->
    <div class="modal fade" id="modalEliminarInspector" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-trash me-2"></i>Eliminar Inspector</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" id="eliminar_id">
                        
                        <p>¿Está seguro que desea eliminar al inspector <strong id="eliminar_nombre"></strong>?</p>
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
            $("#buscar-inspector").on("keyup", function() {
                var value = $(this).val().toLowerCase();
                $("#tabla-inspectores tbody tr").filter(function() {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
                });
            });
            
            // Manejar botón editar
            $('.btn-editar').click(function() {
                const id = $(this).data('id');
                const nombre = $(this).data('nombre');
                const usuario = $(this).data('usuario');
                
                $('#editar_id').val(id);
                $('#editar_nombre').val(nombre);
                $('#editar_usuario').val(usuario);
                $('#cambiar_clave').prop('checked', false);
                $('#div_clave').hide();
                
                $('#modalEditarInspector').modal('show');
            });
            
            // Mostrar/ocultar campo de contraseña al editar
            $('#cambiar_clave').change(function() {
                if($(this).is(':checked')) {
                    $('#div_clave').show();
                    $('#editar_clave').attr('required', true);
                } else {
                    $('#div_clave').hide();
                    $('#editar_clave').attr('required', false);
                }
            });
            
            // Manejar botón eliminar
            $('.btn-eliminar').click(function() {
                const id = $(this).data('id');
                const nombre = $(this).data('nombre');
                
                $('#eliminar_id').val(id);
                $('#eliminar_nombre').text(nombre);
                
                $('#modalEliminarInspector').modal('show');
            });
        });
    </script>
</body>
</html>