<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Verificar credenciales de inspector
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verificar_inspector'])) {
    $inspector_id = isset($_POST['inspector_id']) ? (int)$_POST['inspector_id'] : 0;
    $clave = isset($_POST['clave_inspector']) ? $_POST['clave_inspector'] : '';
    
    // Validar inspector
    $query = "SELECT clave FROM usuarios WHERE id = ? AND rol_id = 1 AND activo = 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $inspector_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $usuario = $result->fetch_assoc();
        if (password_verify($clave, $usuario['clave'])) {
            // Inspector verificado, guardar en sesión
            session_start();
            $_SESSION['inspector_verificado'] = true;
            $_SESSION['inspector_id'] = $inspector_id;
            
            // Redirigir a la misma página para continuar con el reporte
            header("Location: crear_reporte.php?inspector_verificado=1");
            exit;
        } else {
            $mensaje = "La contraseña ingresada es incorrecta";
            $tipo_mensaje = "danger";
        }
    } else {
        $mensaje = "Inspector no encontrado";
        $tipo_mensaje = "danger";
    }
}

// Procesar el formulario del reporte
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['verificar_inspector'])) {
    // Verificar que el inspector ha sido validado
    session_start();
    if (!isset($_SESSION['inspector_verificado']) || $_SESSION['inspector_verificado'] !== true) {
        $mensaje = "Debe verificar sus credenciales de inspector para crear el reporte";
        $tipo_mensaje = "danger";
    } else {
        // Obtener datos del formulario
        $nombre_cuadrilla = isset($_POST['nombre_cuadrilla']) ? limpiarDato($conn, $_POST['nombre_cuadrilla']) : '';
        $fecha_reporte = limpiarDato($conn, $_POST['fecha_reporte']);
        $comentarios = isset($_POST['comentarios']) ? limpiarDato($conn, $_POST['comentarios']) : '';
        $firma_digital = isset($_POST['firma_digital']) ? $_POST['firma_digital'] : '';
        
        // Usar el inspector verificado de la sesión
        $inspector_id = $_SESSION['inspector_id'];
        
        // Obtener soldadores y órdenes de trabajo seleccionados
        $soldadores_ids = isset($_POST['soldadores']) ? $_POST['soldadores'] : [];
        $ordenes_trabajo_ids = isset($_POST['ordenes_trabajo']) ? $_POST['ordenes_trabajo'] : [];
        
        // Matriz de defectos
        $matriz_defectos = isset($_POST['defectos']) ? $_POST['defectos'] : [];
        
        // Validar que haya al menos un soldador y una orden de trabajo
        if (empty($soldadores_ids)) {
            $mensaje = "Debe seleccionar al menos un soldador para crear el reporte";
            $tipo_mensaje = "danger";
        } else if (empty($ordenes_trabajo_ids)) {
            $mensaje = "Debe seleccionar al menos una orden de trabajo para crear el reporte";
            $tipo_mensaje = "danger";
        } else {
            // Iniciar transacción
            $conn->begin_transaction();
            
            try {
                // Crear la cuadrilla
                $query = "INSERT INTO cuadrillas (nombre, inspector_id) VALUES (?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("si", $nombre_cuadrilla, $inspector_id);
                $stmt->execute();
                
                // Obtener ID de la cuadrilla recién creada
                $cuadrilla_id = $conn->insert_id;
                
                // Insertar miembros de la cuadrilla
                $query = "INSERT INTO miembros_cuadrilla (cuadrilla_id, soldador_id) VALUES (?, ?)";
                $stmt = $conn->prepare($query);
                
                foreach ($soldadores_ids as $soldador_id) {
                    $stmt->bind_param("ii", $cuadrilla_id, $soldador_id);
                    $stmt->execute();
                }
                
                // Insertar reporte
                $query = "INSERT INTO reportes (inspector_id, cuadrilla_id, fecha_reporte, comentarios, firma_digital) 
                          VALUES (?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("iisss", $inspector_id, $cuadrilla_id, $fecha_reporte, $comentarios, $firma_digital);
                $stmt->execute();
                
                // Obtener ID del reporte recién creado
                $reporte_id = $conn->insert_id;
                
                // Procesar matriz de defectos
                if (!empty($matriz_defectos)) {
                    $query = "INSERT INTO defectos_reporte (reporte_id, soldador_id, orden_trabajo_id, tipo_defecto_id, cantidad, resuelto, comentario) 
                              VALUES (?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($query);
                    
                    foreach ($matriz_defectos as $tipo_defecto_id => $soldadores) {
                        foreach ($soldadores as $soldador_id => $ots) {
                            foreach ($ots as $ot_id => $datos) {
                                if (isset($datos['cantidad']) && $datos['cantidad'] > 0) {
                                    $cantidad = (int)$datos['cantidad'];
                                    $resuelto = isset($datos['resuelto']) ? 1 : 0;
                                    $comentario = isset($datos['comentario']) ? $datos['comentario'] : '';
                                    
                                    $stmt->bind_param("iiiiiss", $reporte_id, $soldador_id, $ot_id, $tipo_defecto_id, $cantidad, $resuelto, $comentario);
                                    $stmt->execute();
                                }
                            }
                        }
                    }
                }
                
                // Confirmar transacción
                $conn->commit();
                
                // Limpiar la sesión de verificación
                unset($_SESSION['inspector_verificado']);
                unset($_SESSION['inspector_id']);
                
                $mensaje = "Reporte creado exitosamente";
                $tipo_mensaje = "success";
                
                // Redireccionar a ver el reporte
                header("Location: ver_reporte.php?id=" . $reporte_id);
                exit;
            } catch (Exception $e) {
                // Revertir transacción en caso de error
                $conn->rollback();
                $mensaje = "Error al crear el reporte: " . $e->getMessage();
                $tipo_mensaje = "danger";
            }
        }
    }
}

// Verificar si el inspector ya fue validado para esta sesión
session_start();
$inspector_verificado = isset($_SESSION['inspector_verificado']) && $_SESSION['inspector_verificado'] === true;
$inspector_id_verificado = $inspector_verificado ? $_SESSION['inspector_id'] : 0;

// Obtener lista de soldadores
$query = "SELECT id, ficha, clave_soldador, nombre FROM soldadores WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$soldadores = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $soldadores[] = $row;
    }
}

// Obtener lista de órdenes de trabajo
$query = "SELECT id, numero_ot, nombre_equipo FROM ordenes_trabajo WHERE activo = 1 ORDER BY numero_ot";
$result = $conn->query($query);
$ordenes_trabajo = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $ordenes_trabajo[] = $row;
    }
}

// Obtener lista de tipos de defectos
$query = "SELECT id, nombre, descripcion FROM tipos_defectos WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$tipos_defectos = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $tipos_defectos[] = $row;
    }
}

// Obtener inspector verificado si existe
$nombre_inspector_verificado = '';
if ($inspector_verificado) {
    $query = "SELECT nombre FROM usuarios WHERE id = ? AND rol_id = 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $inspector_id_verificado);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();
        $nombre_inspector_verificado = $row['nombre'];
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
    <title>Crear Reporte - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/signature-pad.css">
    <!-- Select2 para selección múltiple mejorada -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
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
                        <h2 class="m-0"><i class="fas fa-file-medical me-2"></i>Crear Nuevo Reporte de Defectos</h2>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                                <?php echo $mensaje; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if (!$inspector_verificado): ?>
                            <!-- Selección de inspector y verificación de credenciales -->
                            <div class="card mb-4">
                                <div class="card-header bg-light">
                                    <h4 class="m-0">Identifíquese como Inspector</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 mx-auto">
                                            <form id="form-inspector" method="post" action="">
                                                <input type="hidden" name="verificar_inspector" value="1">
                                                
                                                <div class="mb-3">
                                                    <label for="inspector_id" class="form-label">Seleccione su nombre de inspector</label>
                                                    <select class="form-select" id="inspector_id" name="inspector_id" required>
                                                        <option value="">Seleccionar Inspector...</option>
                                                        <?php 
                                                        // Obtener lista de inspectores
                                                        $conn = conectarDB();
                                                        $query_inspectores = "SELECT id, nombre FROM usuarios WHERE rol_id = 1 AND activo = 1 ORDER BY nombre";
                                                        $result_inspectores = $conn->query($query_inspectores);
                                                        if ($result_inspectores) {
                                                            while ($inspector = $result_inspectores->fetch_assoc()) {
                                                                echo '<option value="'.$inspector['id'].'">'.$inspector['nombre'].'</option>';
                                                            }
                                                        }
                                                        $conn->close();
                                                        ?>
                                                    </select>
                                                </div>
                                                
                                                <div class="mb-3">
                                                    <label for="clave_inspector" class="form-label">Contraseña</label>
                                                    <input type="password" class="form-control" id="clave_inspector" name="clave_inspector" required>
                                                </div>
                                                
                                                <div class="text-center">
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="fas fa-user-check me-2"></i>Verificar Identidad
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <!-- Mostrar el formulario de reporte si el inspector ya ha sido verificado -->
                            <form method="post" action="" id="form-reporte">
                                <!-- Sección 1: Información general -->
                                <div class="card mb-4">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">1. Información General</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="row mb-3">
                                            <div class="col-md-4">
                                                <label for="inspector" class="form-label">Inspector</label>
                                                <input type="text" class="form-control" id="inspector" value="<?php echo htmlspecialchars($nombre_inspector_verificado); ?>" readonly>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="nombre_cuadrilla" class="form-label">Nombre del Supervisor</label>
                                                <input type="text" class="form-control" id="nombre_cuadrilla" name="nombre_cuadrilla" 
                                                       value="Cuadrilla <?php echo date('d/m/Y'); ?>" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="fecha_reporte" class="form-label">Fecha del Reporte</label>
                                                <input type="date" class="form-control" id="fecha_reporte" name="fecha_reporte" 
                                                       value="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sección 2: Selección de soldadores y OTS -->
                                <div class="card mb-4">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">2. Selección de Soldadores y Órdenes de Trabajo</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label for="soldadores" class="form-label">Seleccionar Soldadores</label>
                                                <select class="form-select select2" id="soldadores" name="soldadores[]" multiple="multiple" required>
                                                    <?php foreach ($soldadores as $soldador): ?>
                                                        <option value="<?php echo $soldador['id']; ?>" data-ficha="<?php echo $soldador['ficha']; ?>" 
                                                                data-clave="<?php echo $soldador['clave_soldador']; ?>">
                                                            <?php echo $soldador['ficha'] . ' - ' . $soldador['clave_soldador'] . ' - ' . $soldador['nombre']; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if (count($soldadores) == 0): ?>
                                                    <div class="form-text text-danger">
                                                        No hay soldadores disponibles. Contacte al administrador.
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ordenes_trabajo" class="form-label">Seleccionar Órdenes de Trabajo</label>
                                                <select class="form-select select2" id="ordenes_trabajo" name="ordenes_trabajo[]" multiple="multiple" required>
                                                    <?php foreach ($ordenes_trabajo as $ot): ?>
                                                        <option value="<?php echo $ot['id']; ?>">
                                                            <?php echo $ot['numero_ot'] . ' - ' . $ot['nombre_equipo']; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if (count($ordenes_trabajo) == 0): ?>
                                                    <div class="form-text text-danger">
                                                        No hay órdenes de trabajo disponibles. Contacte al administrador.
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sección 3: Matriz de defectos -->
                                <div class="card mb-4">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">3. Matriz de Defectos</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-info" id="instrucciones-matriz">
                                            <i class="fas fa-info-circle me-2"></i>Seleccione soldadores y órdenes de trabajo para generar la matriz de defectos.
                                        </div>
                                        <div id="matriz-container" style="display:none;">
                                            <!-- Aquí se generará dinámicamente la matriz de defectos -->
                                        </div>
                                    </div>
                                </div>

                                <!-- Sección 4: Comentarios y firma -->
                                <div class="card mb-4">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0">4. Comentarios y Firma</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label for="comentarios" class="form-label">Comentarios Generales</label>
                                            <textarea class="form-control" id="comentarios" name="comentarios" rows="3"></textarea>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Firma Digital del Supervisor</label>
                                            <div class="signature-pad-container">
                                                <canvas id="signature-pad" class="signature-pad"></canvas>
                                            </div>
                                            <input type="hidden" name="firma_digital" id="firma-digital-input">
                                            <button type="button" class="btn btn-secondary btn-sm" id="signature-clear">
                                                <i class="fas fa-eraser me-1"></i>Borrar Firma
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <a href="index.php" class="btn btn-secondary">
                                        <i class="fas fa-times me-2"></i>Cancelar
                                    </a>
                                    <button type="submit" class="btn btn-primary" id="btn-guardar" <?php echo count($soldadores) == 0 || count($ordenes_trabajo) == 0 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-save me-2"></i>Guardar Reporte
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
    <script>
        $(document).ready(function() {
            // Inicializar select2
            $('.select2').select2({
                theme: 'bootstrap-5',
                width: '100%'
            });
            
            // También aplicar select2 al selector de inspector
            $('#inspector_id').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Seleccionar Inspector...',
                allowClear: true
            });

            <?php if ($inspector_verificado): ?>
            // Inicializar el pad de firma
            const canvas = document.getElementById('signature-pad');
            const signaturePad = new SignaturePad(canvas, {
                backgroundColor: 'rgba(255, 255, 255, 0)',
                penColor: 'black'
            });

            // Ajustar tamaño del canvas
            function resizeCanvas() {
                const ratio = Math.max(window.devicePixelRatio || 1, 1);
                canvas.width = canvas.offsetWidth * ratio;
                canvas.height = canvas.offsetHeight * ratio;
                canvas.getContext("2d").scale(ratio, ratio);
                signaturePad.clear(); // Limpiar después de redimensionar
            }

            // Redimensionar al cargar y cuando se cambia el tamaño de la ventana
            window.onresize = resizeCanvas;
            resizeCanvas();

            // Botón para limpiar firma
            document.getElementById('signature-clear').addEventListener('click', function() {
                signaturePad.clear();
                document.getElementById('firma-digital-input').value = '';
            });

            // Actualizar el valor del input oculto con la firma
            $('#form-reporte').on('submit', function(e) {
                if (!signaturePad.isEmpty()) {
                    const firmaDigital = signaturePad.toDataURL();
                    $('#firma-digital-input').val(firmaDigital);
                }
                
                // Verificar que haya al menos un defecto registrado
                let hayDefectos = false;
                
                $('.cantidad-defecto').each(function() {
                    if (parseInt($(this).val()) > 0) {
                        hayDefectos = true;
                        return false; // Salir del each
                    }
                });
                
                if (!hayDefectos) {
                    e.preventDefault();
                    alert('Debe registrar al menos un defecto para crear el reporte.');
                    return false;
                }
                
                return true;
            });

            // Generar matriz de defectos cuando se seleccionan soldadores y OTs
            function generarMatrizDefectos() {
                const soldadoresIds = $('#soldadores').val();
                const otsIds = $('#ordenes_trabajo').val();
                
                if (soldadoresIds && soldadoresIds.length > 0 && otsIds && otsIds.length > 0) {
                    let html = '';
                    
                    // Por cada orden de trabajo
                    for (const otId of otsIds) {
                        const otText = $('#ordenes_trabajo option[value="' + otId + '"]').text();
                        
                        html += `<div class="orden-trabajo-section mb-4">`;
                        html += `<h5 class="border-bottom pb-2">Orden de Trabajo: ${otText}</h5>`;
                        
                        // Crear la tabla de matriz para esta OT
                        html += `<div class="table-responsive">`;
                        html += `<table class="table table-bordered table-sm matriz-defectos">`;
                        
                        // Encabezado con soldadores
                        html += `<thead><tr><th width="25%">Tipo de Defecto</th>`;
                        
                        for (const soldadorId of soldadoresIds) {
                            const soldadorText = $('#soldadores option[value="' + soldadorId + '"]').text();
                            const soldadorClave = $('#soldadores option[value="' + soldadorId + '"]').data('clave');
                            html += `<th width="${75 / soldadoresIds.length}%">${soldadorClave}<br><small>${soldadorText.split(' - ')[2]}</small></th>`;
                        }
                        
                        html += `</tr></thead><tbody>`;
                        
                        // Filas con tipos de defectos
                        <?php foreach ($tipos_defectos as $defecto): ?>
                        html += `<tr>
                                    <td>${<?php echo json_encode($defecto['nombre']); ?>}</td>`;
                            
                            for (const soldadorId of soldadoresIds) {
                                html += `<td>
                                    <div class="defecto-cell">
                                        <div class="mb-2">
                                            <label class="small mb-1">Cantidad:</label>
                                            <input type="number" class="form-control form-control-sm cantidad-defecto" 
                                                   name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][cantidad]" 
                                                   min="0" value="0">
                                        </div>
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" 
                                                   name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][resuelto]" 
                                                   id="resuelto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}">
                                            <label class="form-check-label small" for="resuelto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}">
                                                Resuelto
                                            </label>
                                        </div>
                                        <div>
                                            <label class="small mb-1">Comentario:</label>
                                            <textarea class="form-control form-control-sm" 
                                                      name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][comentario]" 
                                                      rows="1"></textarea>
                                        </div>
                                    </div>
                                </td>`;
                            }
                            
                        html += `</tr>`;
                        <?php endforeach; ?>
                        
                        html += `</tbody></table></div>`;
                        html += `</div>`;
                    }
                    
                    // Actualizar el contenedor
                    $('#matriz-container').html(html).show();
                    $('#instrucciones-matriz').hide();
                } else {
                    $('#matriz-container').hide();
                    $('#instrucciones-matriz').show();
                }
            }

            // Eventos para actualizar la matriz
            $('#soldadores, #ordenes_trabajo').on('change', function() {
                generarMatrizDefectos();
            });
            <?php endif; ?>
        });
    </script>
</body>
</html>