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
    // Crear nuevo soldador
    if (isset($_POST['accion']) && $_POST['accion'] === 'crear') {
        $ficha = limpiarDato($conn, $_POST['ficha']);
        $clave_soldador = limpiarDato($conn, $_POST['clave_soldador']);
        $nombre = limpiarDato($conn, $_POST['nombre']);
        
        // Verificar si ya existe un soldador con la misma ficha o clave
        $query = "SELECT COUNT(*) as count FROM soldadores WHERE (ficha = ? OR clave_soldador = ?) AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $ficha, $clave_soldador);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe un soldador con la ficha '$ficha' o clave '$clave_soldador'";
            $tipo_mensaje = "danger";
        } else {
            // Insertar nuevo soldador
            $query = "INSERT INTO soldadores (ficha, clave_soldador, nombre) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sss", $ficha, $clave_soldador, $nombre);
            
            if ($stmt->execute()) {
                $mensaje = "Soldador creado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al crear el soldador: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Actualizar soldador
    else if (isset($_POST['accion']) && $_POST['accion'] === 'actualizar') {
        $id = (int)$_POST['id'];
        $ficha = limpiarDato($conn, $_POST['ficha']);
        $clave_soldador = limpiarDato($conn, $_POST['clave_soldador']);
        $nombre = limpiarDato($conn, $_POST['nombre']);
        
        // Verificar si ya existe otro soldador con la misma ficha o clave
        $query = "SELECT COUNT(*) as count FROM soldadores WHERE (ficha = ? OR clave_soldador = ?) AND id != ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ssi", $ficha, $clave_soldador, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "Ya existe otro soldador con la ficha '$ficha' o clave '$clave_soldador'";
            $tipo_mensaje = "danger";
        } else {
            // Actualizar soldador
            $query = "UPDATE soldadores SET ficha = ?, clave_soldador = ?, nombre = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sssi", $ficha, $clave_soldador, $nombre, $id);
            
            if ($stmt->execute()) {
                $mensaje = "Soldador actualizado exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar el soldador: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
    // Eliminar soldador (desactivar)
    else if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar') {
        $id = (int)$_POST['id'];
        
        // Verificar si el soldador está siendo usado en algún reporte
        $query = "SELECT COUNT(*) as count FROM defectos_reporte WHERE soldador_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            $mensaje = "No se puede eliminar el soldador porque está siendo utilizado en reportes";
            $tipo_mensaje = "warning";
        } else {
            // Desactivar el soldador (borrado lógico) - ahora se puede dar de baja aunque esté en cuadrillas
            $query = "UPDATE soldadores SET activo = 0 WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $mensaje = "Soldador dado de baja exitosamente";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al dar de baja el soldador: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
}

// Obtener lista de soldadores
$query = "SELECT id, ficha, clave_soldador, nombre, fecha_registro FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$soldadores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores[] = $row;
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
    <title>Gestión de Soldadores - Sistema de Registro de Defectos</title>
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
                        <h2 class="m-0"><i class="fas fa-user-hard-hat me-2"></i>Gestión de Soldadores</h2>
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalNuevoSoldador">
                            <i class="fas fa-plus me-1"></i>Nuevo Soldador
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
                                    <input type="text" class="form-control" id="buscar-soldador" placeholder="Buscar por ficha, clave o nombre...">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover" id="tabla-soldadores">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Ficha</th>
                                        <th>Clave de Soldador</th>
                                        <th>Nombre</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($soldadores) > 0): ?>
                                        <?php foreach ($soldadores as $soldador): ?>
                                            <tr>
                                                <td><?php echo $soldador['id']; ?></td>
                                                <td><?php echo $soldador['ficha']; ?></td>
                                                <td><?php echo $soldador['clave_soldador']; ?></td>
                                                <td><?php echo $soldador['nombre']; ?></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($soldador['fecha_registro'])); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar"
                                                            data-id="<?php echo $soldador['id']; ?>"
                                                            data-ficha="<?php echo htmlspecialchars($soldador['ficha']); ?>"
                                                            data-clave="<?php echo htmlspecialchars($soldador['clave_soldador']); ?>"
                                                            data-nombre="<?php echo htmlspecialchars($soldador['nombre']); ?>">
                                                        <i class="fas fa-edit"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger btn-eliminar"
                                                            data-id="<?php echo $soldador['id']; ?>"
                                                            data-ficha="<?php echo htmlspecialchars($soldador['ficha']); ?>"
                                                            data-nombre="<?php echo htmlspecialchars($soldador['nombre']); ?>">
                                                        <i class="fas fa-user-times"></i> Dar de Baja
                                                    </button>
                                                    <a href="../reportes/por_soldador.php?soldador_id=<?php echo $soldador['id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="fas fa-chart-bar"></i> Reporte
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center">No hay soldadores registrados</td>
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

    <!-- Modal Nuevo Soldador -->
    <div class="modal fade" id="modalNuevoSoldador" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Nuevo Soldador</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="crear">
                        
                        <div class="mb-3">
                            <label for="ficha" class="form-label">Número de Ficha</label>
                            <input type="text" class="form-control" id="ficha" name="ficha" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="clave_soldador" class="form-label">Clave de Soldador</label>
                            <input type="text" class="form-control" id="clave_soldador" name="clave_soldador" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="nombre" class="form-label">Nombre Completo</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" required>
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

    <!-- Modal Editar Soldador -->
    <div class="modal fade" id="modalEditarSoldador" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Editar Soldador</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="actualizar">
                        <input type="hidden" name="id" id="editar_id">
                        
                        <div class="mb-3">
                            <label for="editar_ficha" class="form-label">Número de Ficha</label>
                            <input type="text" class="form-control" id="editar_ficha" name="ficha" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editar_clave_soldador" class="form-label">Clave de Soldador</label>
                            <input type="text" class="form-control" id="editar_clave_soldador" name="clave_soldador" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editar_nombre" class="form-label">Nombre Completo</label>
                            <input type="text" class="form-control" id="editar_nombre" name="nombre" required>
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

    <!-- Modal Eliminar Soldador -->
    <div class="modal fade" id="modalEliminarSoldador" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-times me-2"></i>Dar de Baja Soldador</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" id="eliminar_id">
                        
                        <p>¿Está seguro que desea dar de baja al soldador <strong id="eliminar_ficha"></strong> - <strong id="eliminar_nombre"></strong>?</p>
                        <p class="text-warning">El soldador ya no aparecerá disponible para asignar a reportes, pero se mantendrá el historial existente.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger">Dar de Baja</button>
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
            $("#buscar-soldador").on("keyup", function() {
                var value = $(this).val().toLowerCase();
                $("#tabla-soldadores tbody tr").filter(function() {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
                });
            });
            
            // Manejar botón editar
            $('.btn-editar').click(function() {
                const id = $(this).data('id');
                const ficha = $(this).data('ficha');
                const clave = $(this).data('clave');
                const nombre = $(this).data('nombre');
                
                $('#editar_id').val(id);
                $('#editar_ficha').val(ficha);
                $('#editar_clave_soldador').val(clave);
                $('#editar_nombre').val(nombre);
                
                $('#modalEditarSoldador').modal('show');
            });
            
            // Manejar botón eliminar
            $('.btn-eliminar').click(function() {
                const id = $(this).data('id');
                const ficha = $(this).data('ficha');
                const nombre = $(this).data('nombre');
                
                $('#eliminar_id').val(id);
                $('#eliminar_ficha').text(ficha);
                $('#eliminar_nombre').text(nombre);
                
                $('#modalEliminarSoldador').modal('show');
            });
        });
    </script>
</body>
</html>