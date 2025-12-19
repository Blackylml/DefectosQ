<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Procesar el formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Obtener datos del formulario
    $nombre_cuadrilla = limpiarDato($conn, $_POST['nombre_cuadrilla']);
    $inspector_id = 1; // En un sistema real, esto vendría de la sesión del usuario autenticado
    
    // Iniciar transacción
    $conn->begin_transaction();
    
    try {
        // Insertar cuadrilla
        $query = "INSERT INTO cuadrillas (nombre, inspector_id) VALUES (?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $nombre_cuadrilla, $inspector_id);
        $stmt->execute();
        
        // Obtener ID de la cuadrilla recién creada
        $cuadrilla_id = $conn->insert_id;
        
        // Insertar miembros de la cuadrilla
        if (isset($_POST['soldador_id']) && is_array($_POST['soldador_id'])) {
            $query = "INSERT INTO miembros_cuadrilla (cuadrilla_id, soldador_id) VALUES (?, ?)";
            $stmt = $conn->prepare($query);
            
            foreach ($_POST['soldador_id'] as $soldador_id) {
                $stmt->bind_param("ii", $cuadrilla_id, $soldador_id);
                $stmt->execute();
            }
        }
        
        // Confirmar transacción
        $conn->commit();
        
        $mensaje = "Cuadrilla creada exitosamente";
        $tipo_mensaje = "success";
        
        // Opcional: redirigir a otra página
        // header("Location: index.php");
        // exit;
    } catch (Exception $e) {
        // Revertir transacción en caso de error
        $conn->rollback();
        $mensaje = "Error al crear la cuadrilla: " . $e->getMessage();
        $tipo_mensaje = "danger";
    }
}

// Obtener lista de soldadores
$query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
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
    <title>Crear Cuadrilla - Sistema de Registro de Defectos</title>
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
                    <div class="card-header">
                        <h2 class="m-0"><i class="fas fa-users me-2"></i>Crear Nueva Cuadrilla</h2>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="">
                            <div class="mb-3">
                                <label for="nombre_cuadrilla" class="form-label">Nombre de la Cuadrilla</label>
                                <input type="text" class="form-control" id="nombre_cuadrilla" name="nombre_cuadrilla" required>
                                <div class="form-text">Ejemplo: "Cuadrilla Turno Matutino" o "Equipo A"</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Seleccionar Soldadores</label>
                                <div class="table-responsive">
                                    <table class="table table-striped" id="tabla-soldadores">
                                        <thead>
                                            <tr>
                                                <th>Seleccionar</th>
                                                <th>Ficha</th>
                                                <th>Clave de Soldador</th>
                                                <th>Nombre</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (count($soldadores) > 0): ?>
                                                <?php foreach ($soldadores as $soldador): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="form-check">
                                                                <input class="form-check-input" type="checkbox" name="soldador_id[]" value="<?php echo $soldador['id']; ?>" id="soldador_<?php echo $soldador['id']; ?>">
                                                            </div>
                                                        </td>
                                                        <td><?php echo $soldador['ficha']; ?></td>
                                                        <td><?php echo $soldador['clave_soldador']; ?></td>
                                                        <td><?php echo $soldador['nombre']; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="4" class="text-center">No hay soldadores registrados</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <?php if (count($soldadores) == 0): ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle me-2"></i>No hay soldadores registrados en el sistema. Contacte al administrador de Calidad para agregar soldadores.
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <a href="index.php" class="btn btn-secondary">
                                    <i class="fas fa-times me-2"></i>Cancelar
                                </a>
                                <button type="submit" class="btn btn-primary" <?php echo count($soldadores) == 0 ? 'disabled' : ''; ?>>
                                    <i class="fas fa-save me-2"></i>Guardar Cuadrilla
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Función para filtrar soldadores
            $("#buscar-soldador").on("keyup", function() {
                var value = $(this).val().toLowerCase();
                $("#tabla-soldadores tbody tr").filter(function() {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
                });
            });
            
            // Verificar/desmarcar todos
            $("#seleccionar-todos").change(function() {
                var status = this.checked;
                $('input[name="soldador_id[]"]').each(function() {
                    this.checked = status;
                });
            });
        });
    </script>
</body>
</html>
