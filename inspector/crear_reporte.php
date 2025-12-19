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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <title>Crear Reporte - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/signature-pad.css">
    <!-- Select2 para selección múltiple mejorada -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <style>
        /* Estilos generales responsivos */
        body {
            font-size: 16px;
            touch-action: manipulation;
        }
        @media (max-width: 768px) {
            body {
                font-size: 14px;
            }
        }
        
        /* Mejorar la navegación en móviles */
        .navbar-brand {
            font-size: 1.25rem;
        }
        @media (max-width: 576px) {
            .navbar-brand {
                font-size: 1rem;
            }
            .navbar-brand i {
                display: none;
            }
        }
        
        /* Estilos para tarjetas de soldador */
        .soldador-card {
            background-color: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #0d6efd;
            padding: 12px;
            margin-bottom: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: all 0.2s ease;
        }
        .soldador-card:hover {
            box-shadow: 0 3px 6px rgba(0,0,0,0.15);
        }
        
        /* Botón adaptable a diferentes tamaños */
        .defectos-btn {
            width: 100%;
            padding: 0.5rem;
            font-size: 0.9rem;
        }
        @media (max-width: 576px) {
            .defectos-btn {
                padding: 0.6rem 0.2rem;
                font-size: 0.85rem;
            }
        }
        
        /* Optimización del modal para dispositivos móviles */
        @media (max-width: 768px) {
            .modal-dialog {
                margin: 0.5rem;
                max-width: calc(100% - 1rem);
            }
            .modal-body {
                padding: 1rem;
            }
            .modal-title {
                font-size: 1.1rem;
            }
            .modal-title .small {
                font-size: 0.8rem;
            }
        }
        
        /* Mejoras a los grupos de defectos */
        .defecto-grupo {
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }
        .defecto-grupo:last-child {
            border-bottom: none;
        }
        .defecto-grupo h5 {
            font-size: 1rem;
            margin-bottom: 0.5rem;
        }
        @media (max-width: 576px) {
            .defecto-grupo h5 {
                font-size: 0.95rem;
            }
            .defecto-grupo p {
                font-size: 0.8rem;
            }
        }
        
        /* Tarjetas de órdenes de trabajo */
        .ot-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .ot-header {
            background-color: #f8f9fa;
            padding: 12px 15px;
            border-bottom: 1px solid #dee2e6;
            border-radius: 8px 8px 0 0;
            font-weight: bold;
            font-size: 0.95rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ot-body {
            padding: 15px;
        }
        @media (max-width: 576px) {
            .ot-header {
                font-size: 0.9rem;
                padding: 10px 12px;
            }
            .ot-body {
                padding: 10px;
            }
        }
        
        /* Badge y contadores */
        .defecto-badge {
            font-size: 0.75rem;
            padding: 0.35em 0.65em;
        }
        
        /* Ajustes para formularios en dispositivos móviles */
        @media (max-width: 768px) {
            .form-control, .form-select, .btn {
                font-size: 16px; /* Evita zoom automático en iOS */
                padding: 0.5rem 0.75rem;
            }
            .form-label {
                font-size: 0.9rem;
            }
            .select2-container--bootstrap-5 .select2-selection {
                min-height: 40px;
            }
        }
        
        /* Mejoras específicas para tablets */
        @media (min-width: 768px) and (max-width: 1024px) {
            .container {
                max-width: 96%;
            }
            .ot-card {
                margin-bottom: 15px;
            }
        }
        
        /* Mejoras en la firma digital */
        .signature-pad-container {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            height: 150px;
            margin-bottom: 10px;
        }
        @media (max-width: 576px) {
            .signature-pad-container {
                height: 120px;
            }
        }
        
        /* Mejoras en la accesibilidad del modal de defectos */
        @media (max-width: 576px) {
            .form-cantidad {
                height: 44px; /* Mayor área táctil */
            }
            .form-check-label, .form-check-input {
                cursor: pointer;
            }
            .form-check-input {
                width: 1.2em;
                height: 1.2em;
            }
        }
    </style>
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

    <div class="container py-3">
        <div class="row mb-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h2 class="m-0 fs-4"><i class="fas fa-file-medical me-2"></i>Crear Reporte de Defectos</h2>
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
                                    <h4 class="m-0 fs-5">Identifíquese como Inspector</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8 col-lg-6 mx-auto">
                                            <form id="form-inspector" method="post" action="">
                                                <input type="hidden" name="verificar_inspector" value="1">
                                                
                                                <div class="mb-3">
                                                    <label for="inspector_id" class="form-label">Seleccione su nombre de inspector</label>
                                                    <select class="form-select form-select-lg" id="inspector_id" name="inspector_id" required>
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
                                                    <input type="password" class="form-control form-control-lg" id="clave_inspector" name="clave_inspector" required>
                                                </div>
                                                
                                                <div class="d-grid">
                                                    <button type="submit" class="btn btn-primary btn-lg">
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
                                <div class="card mb-3">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0 fs-5">1. Información General</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label for="inspector" class="form-label">Inspector</label>
                                                <input type="text" class="form-control" id="inspector" value="<?php echo htmlspecialchars($nombre_inspector_verificado); ?>" readonly>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="nombre_cuadrilla" class="form-label">Nombre del Supervisor</label>
                                                <input type="text" class="form-control" id="nombre_cuadrilla" name="nombre_cuadrilla" 
                                                       value="" required>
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
                                <div class="card mb-3">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0 fs-5">2. Selección de Soldadores y Órdenes de Trabajo</h4>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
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

                                <!-- Sección 3: Nueva matriz de defectos con modales -->
                                <div class="card mb-3">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0 fs-5">3. Matriz de Defectos</h4>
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
                                <div class="card mb-3">
                                    <div class="card-header bg-light">
                                        <h4 class="m-0 fs-5">4. Comentarios y Firma</h4>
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
                                            <div class="d-flex">
                                                <button type="button" class="btn btn-secondary" id="signature-clear">
                                                    <i class="fas fa-eraser me-1"></i>Borrar Firma
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <a href="index.php" class="btn btn-secondary btn-lg">
                                        <i class="fas fa-times me-2"></i>Cancelar
                                    </a>
                                    <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar" <?php echo count($soldadores) == 0 || count($ordenes_trabajo) == 0 ? 'disabled' : ''; ?>>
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

    <!-- Modal para registrar defectos -->
    <div class="modal fade" id="defectosModal" tabindex="-1" aria-labelledby="defectosModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="defectosModalLabel">Registrar Defectos</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="defectos-form-container">
                        <!-- Aquí se generará el formulario de defectos -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" id="guardar-defectos">Guardar Defectos</button>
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
            // Inicializar select2 con configuración mejorada para móviles
            $('.select2').select2({
                theme: 'bootstrap-5',
                width: '100%',
                dropdownCssClass: 'select2-dropdown-large', // Clase para aumentar tamaño en móviles
                selectionCssClass: 'select2-selection-large', // Clase para aumentar área táctil
                closeOnSelect: false // No cerrar al seleccionar para permitir múltiples selecciones fácilmente
            });
            
            // Selector de inspector mejorado para móviles
            $('#inspector_id').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Seleccionar Inspector...',
                allowClear: true,
                dropdownCssClass: 'select2-dropdown-large'
            });

            <?php if ($inspector_verificado): ?>
            // Inicializar el pad de firma con opciones optimizadas
            const canvas = document.getElementById('signature-pad');
            const signaturePad = new SignaturePad(canvas, {
                backgroundColor: 'rgba(255, 255, 255, 0)',
                penColor: 'black',
                minWidth: 1,
                maxWidth: 4 // Grosor óptimo para pantallas táctiles
            });

            // Ajustar tamaño del canvas para responsividad
            function resizeCanvas() {
                const ratio = Math.max(window.devicePixelRatio || 1, 1);
                const parentWidth = canvas.parentElement.clientWidth;
                
                canvas.width = parentWidth * ratio;
                canvas.height = canvas.offsetHeight * ratio;
                canvas.getContext("2d").scale(ratio, ratio);
                
                // Mantener la firma si ya existe
                if (signaturePad.isEmpty()) {
                    signaturePad.clear(); 
                } else {
                    const data = signaturePad.toData();
                    signaturePad.clear();
                    signaturePad.fromData(data);
                }
            }

            // Redimensionar al cargar y cuando se cambia el tamaño de la ventana
            window.addEventListener('resize', resizeCanvas);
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
                
                $('.defecto-badge').each(function() {
                    if (parseInt($(this).text()) > 0) {
                        hayDefectos = true;
                        return false; // Salir del each
                    }
                });
                
                if (!hayDefectos) {
                    e.preventDefault();
                    alert('Debe registrar al menos un defecto para crear el reporte.');
                    return false;
                }
                
                // Mostrar indicador de carga para dar feedback durante el envío
                $('#btn-guardar').html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Guardando...').prop('disabled', true);
                
                return true;
            });

            // Objeto global para almacenar los defectos registrados
            window.defectosRegistrados = {};

            // Generar cards por orden de trabajo con soldadores (optimizado para móviles)
            function generarMatrizDefectos() {
                const soldadoresIds = $('#soldadores').val();
                const otsIds = $('#ordenes_trabajo').val();
                
                if (soldadoresIds && soldadoresIds.length > 0 && otsIds && otsIds.length > 0) {
                    let html = '';
                    
                    // Por cada orden de trabajo, generar una card
                    for (const otId of otsIds) {
                        const otText = $('#ordenes_trabajo option[value="' + otId + '"]').text();
                        const otNumero = otText.split(' - ')[0]; // Extraer solo el número de OT para móviles
                        
                        html += `<div class="ot-card">
                                    <div class="ot-header">
                                        <i class="fas fa-clipboard-list me-2"></i>OT: ${otNumero}
                                        <span class="d-none d-md-inline">- ${otText.split(' - ')[1]}</span>
                                    </div>
                                    <div class="ot-body">
                                        <div class="row g-2">`;
                        
                        // Por cada soldador, generar una card dentro de la OT
                        for (const soldadorId of soldadoresIds) {
                            const soldadorText = $('#soldadores option[value="' + soldadorId + '"]').text();
                            const soldadorClave = $('#soldadores option[value="' + soldadorId + '"]').data('clave');
                            const soldadorNombre = soldadorText.split(' - ')[2];
                            
                            // Inicializar el objeto de defectos para este soldador y OT
                            if (!window.defectosRegistrados[otId]) {
                                window.defectosRegistrados[otId] = {};
                            }
                            if (!window.defectosRegistrados[otId][soldadorId]) {
                                window.defectosRegistrados[otId][soldadorId] = {};
                            }
                            
                            // En móviles usar col-12 para que ocupe todo el ancho, en tablets y escritorio col-md-6
                            html += `<div class="col-12 col-md-6 mb-2">
                                        <div class="soldador-card">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <div class="text-truncate">
                                                    <strong>${soldadorClave}</strong> - <span class="text-truncate">${soldadorNombre}</span>
                                                </div>
                                                <span class="badge bg-secondary defecto-badge" id="badge-${otId}-${soldadorId}">0</span>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-primary defectos-btn" 
                                                    data-bs-toggle="modal" data-bs-target="#defectosModal" 
                                                    data-ot-id="${otId}" data-ot-name="${otText}" 
                                                    data-soldador-id="${soldadorId}" data-soldador-name="${soldadorNombre}" 
                                                    data-soldador-clave="${soldadorClave}">
                                                <i class="fas fa-edit me-1"></i>Registrar Defectos
                                            </button>
                                        </div>
                                    </div>`;
                        }
                        
                        html += `</div>
                                </div>
                            </div>`;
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
            
            // Modal para registrar defectos (optimizado para móviles)
            $(document).on('click', '.defectos-btn', function() {
                const otId = $(this).data('ot-id');
                const otName = $(this).data('ot-name');
                const soldadorId = $(this).data('soldador-id');
                const soldadorName = $(this).data('soldador-name');
                const soldadorClave = $(this).data('soldador-clave');
                
                // Actualizar título del modal - versión compacta para móviles
                $('#defectosModalLabel').html(`
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    ${soldadorClave} - ${soldadorName.length > 15 ? soldadorName.substring(0, 15) + '...' : soldadorName}
                    <div class="small text-muted">OT: ${otName.split(' - ')[0]}</div>
                `);
                
                // Generar el formulario de defectos
                let formHtml = `<div class="defectos-info mb-3">
                                    <p class="text-muted small mb-0">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Registre la cantidad de defectos encontrados. Marque "Resuelto" si el defecto ha sido corregido.
                                    </p>
                                </div>`;
                                
                // Obtener los defectos ya registrados para este soldador y OT
                const defectosRegistrados = window.defectosRegistrados[otId]?.[soldadorId] || {};
                
                // Agregar tipos de defectos al formulario
                <?php foreach ($tipos_defectos as $index => $defecto): ?>
                    formHtml += `<div class="defecto-grupo" id="defecto-grupo-<?php echo $defecto['id']; ?>">
                                    <h5 class="mb-2"><?php echo htmlspecialchars($defecto['nombre']); ?></h5>
                                    <p class="text-muted small mb-2 d-none d-md-block"><?php echo htmlspecialchars($defecto['descripcion']); ?></p>
                                    
                                    <div class="row g-2">
                                        <div class="col-4 col-md-3">
                                            <label for="cantidad-<?php echo $defecto['id']; ?>" class="form-label">Cantidad</label>
                                            <input type="number" class="form-control form-cantidad" 
                                                   id="cantidad-<?php echo $defecto['id']; ?>" 
                                                   name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][cantidad]" 
                                                   min="0" value="${defectosRegistrados[<?php echo $defecto['id']; ?>]?.cantidad || 0}" 
                                                   data-defecto-id="<?php echo $defecto['id']; ?>">
                                        </div>
                                        <div class="col-8 col-md-3">
                                            <div class="form-check mt-4">
                                                <input class="form-check-input" type="checkbox" 
                                                       id="resuelto-<?php echo $defecto['id']; ?>" 
                                                       name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][resuelto]"
                                                       ${defectosRegistrados[<?php echo $defecto['id']; ?>]?.resuelto ? 'checked' : ''}>
                                                <label class="form-check-label" for="resuelto-<?php echo $defecto['id']; ?>">
                                                    Resuelto
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <label for="comentario-<?php echo $defecto['id']; ?>" class="form-label">Comentario</label>
                                            <textarea class="form-control" id="comentario-<?php echo $defecto['id']; ?>" 
                                                      name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][comentario]" 
                                                      rows="1">${defectosRegistrados[<?php echo $defecto['id']; ?>]?.comentario || ''}</textarea>
                                        </div>
                                    </div>
                                </div>`;
                <?php endforeach; ?>
                
                // Actualizar el contenido del modal
                $('#defectos-form-container').html(formHtml);
                
                // Guardar referencia al soldador y OT actuales
                $('#defectosModal').data('current-ot', otId);
                $('#defectosModal').data('current-soldador', soldadorId);
            });
            
            // Guardar defectos desde el modal (optimizado para UX móvil)
            $('#guardar-defectos').on('click', function() {
                const otId = $('#defectosModal').data('current-ot');
                const soldadorId = $('#defectosModal').data('current-soldador');
                let totalDefectos = 0;
                
                // Mostrar indicador de guardado
                $(this).html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Guardando...').prop('disabled', true);
                
                // Recorrer todos los defectos del formulario
                <?php foreach ($tipos_defectos as $defecto): ?>
                    const cantidad<?php echo $defecto['id']; ?> = parseInt($('#cantidad-<?php echo $defecto['id']; ?>').val()) || 0;
                    const resuelto<?php echo $defecto['id']; ?> = $('#resuelto-<?php echo $defecto['id']; ?>').is(':checked');
                    const comentario<?php echo $defecto['id']; ?> = $('#comentario-<?php echo $defecto['id']; ?>').val();
                    
                    // Actualizar el objeto de defectos registrados
                    if (!window.defectosRegistrados[otId]) window.defectosRegistrados[otId] = {};
                    if (!window.defectosRegistrados[otId][soldadorId]) window.defectosRegistrados[otId][soldadorId] = {};
                    
                    window.defectosRegistrados[otId][soldadorId][<?php echo $defecto['id']; ?>] = {
                        cantidad: cantidad<?php echo $defecto['id']; ?>,
                        resuelto: resuelto<?php echo $defecto['id']; ?>,
                        comentario: comentario<?php echo $defecto['id']; ?>
                    };
                    
                    totalDefectos += cantidad<?php echo $defecto['id']; ?>;
                    
                    // Crear inputs ocultos en el formulario principal
                    if (cantidad<?php echo $defecto['id']; ?> > 0) {
                        // Verificar si ya existe el input oculto
                        const inputId = `hidden-defecto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`;
                        
                        if ($('#' + inputId).length === 0) {
                            $('#form-reporte').append(`
                                <input type="hidden" id="${inputId}" 
                                       name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][cantidad]" 
                                       value="${cantidad<?php echo $defecto['id']; ?>}">
                            `);
                        } else {
                            $('#' + inputId).val(cantidad<?php echo $defecto['id']; ?>);
                        }
                        
                        // Input para resuelto
                        const inputResueltoId = `hidden-defecto-resuelto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`;
                        
                        if ($('#' + inputResueltoId).length === 0 && resuelto<?php echo $defecto['id']; ?>) {
                            $('#form-reporte').append(`
                                <input type="hidden" id="${inputResueltoId}" 
                                       name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][resuelto]" 
                                       value="1">
                            `);
                        } else if ($('#' + inputResueltoId).length > 0 && !resuelto<?php echo $defecto['id']; ?>) {
                            $('#' + inputResueltoId).remove();
                        }
                        
                        // Input para comentario
                        const inputComentarioId = `hidden-defecto-comentario-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`;
                        
                        if ($('#' + inputComentarioId).length === 0 && comentario<?php echo $defecto['id']; ?>) {
                            $('#form-reporte').append(`
                                <input type="hidden" id="${inputComentarioId}" 
                                       name="defectos[<?php echo $defecto['id']; ?>][${soldadorId}][${otId}][comentario]" 
                                       value="${comentario<?php echo $defecto['id']; ?>}">
                            `);
                        } else if ($('#' + inputComentarioId).length > 0) {
                            $('#' + inputComentarioId).val(comentario<?php echo $defecto['id']; ?>);
                        }
                    } else {
                        // Si la cantidad es 0, eliminar los inputs ocultos si existen
                        $(`#hidden-defecto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`).remove();
                        $(`#hidden-defecto-resuelto-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`).remove();
                        $(`#hidden-defecto-comentario-<?php echo $defecto['id']; ?>-${soldadorId}-${otId}`).remove();
                    }
                <?php endforeach; ?>
                
                // Actualizar el badge con el total de defectos
                $(`#badge-${otId}-${soldadorId}`).text(totalDefectos);
                
                // Si hay defectos, cambiar el color del badge
                if (totalDefectos > 0) {
                    $(`#badge-${otId}-${soldadorId}`).removeClass('bg-secondary').addClass('bg-danger');
                } else {
                    $(`#badge-${otId}-${soldadorId}`).removeClass('bg-danger').addClass('bg-secondary');
                }
                
                // Pequeño retraso para mostrar el feedback visual (spinner) antes de cerrar
                setTimeout(function() {
                    // Restaurar botón y cerrar el modal
                    $('#guardar-defectos').html('Guardar Defectos').prop('disabled', false);
                    $('#defectosModal').modal('hide');
                    
                    // Mostrar notificación de éxito
                    const toastHtml = `
                        <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1056">
                            <div class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
                                <div class="d-flex">
                                    <div class="toast-body">
                                        <i class="fas fa-check-circle me-2"></i>Defectos guardados correctamente
                                    </div>
                                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    // Añadir y mostrar el toast
                    if (!$('.toast').length) {
                        $('body').append(toastHtml);
                        const toastEl = $('.toast');
                        const toast = new bootstrap.Toast(toastEl, {
                            autohide: true,
                            delay: 2000
                        });
                        toast.show();
                        
                        // Eliminar el toast después de ocultarse
                        toastEl.on('hidden.bs.toast', function() {
                            $(this).parent().remove();
                        });
                    }
                }, 300);
            });
            
            // Prevenir zoom táctil en iOS para formularios
            document.addEventListener('touchstart', function(event) {
                if (event.touches.length > 1) {
                    event.preventDefault();
                }
            }, { passive: false });
            
            // Eliminar el prevenir scroll general que estaba bloqueando
            // document.addEventListener('touchmove', function(event) {
            //    if (event.scale !== 1) { 
            //        event.preventDefault(); 
            //    }
            // }, { passive: false });
            
            // Fix para scroll en modales en dispositivos móviles
            $('.modal').on('show.bs.modal', function() {
                setTimeout(function () {
                    $('.modal-body').css({
                        'max-height': window.innerHeight * 0.7,
                        '-webkit-overflow-scrolling': 'touch',
                        'overflow-y': 'auto'
                    });
                    
                    // Prevenir que el body de la página se desplace mientras el modal está abierto
                    $('body').css('overflow', 'hidden');
                    
                    // Asegurar que el contenido del modal sea desplazable
                    $('.modal-content').css('overflow', 'hidden');
                    
                    // Permitir scroll solo dentro del modal
                    $('.modal-body').on('touchmove', function(e) {
                        e.stopPropagation();
                    });
                }, 100);
            });
            
            // Restaurar scroll cuando se cierra el modal
            $('.modal').on('hidden.bs.modal', function() {
                $('body').css('overflow', '');
            });
            
            // Adaptar altura de textarea al contenido
            $(document).on('input', 'textarea', function() {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });
            
            <?php endif; ?>
        });
    </script>
</body>
</html>