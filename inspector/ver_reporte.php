<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Verificar que se proporcionó un ID de reporte
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$reporte_id = (int)$_GET['id'];

// Conectar a la base de datos
$conn = conectarDB();

// Obtener datos del reporte
$query = "SELECT r.id, r.fecha_reporte, r.comentarios, r.firma_digital, 
                 c.nombre AS cuadrilla_nombre,
                 u.nombre AS inspector_nombre
          FROM reportes r
          JOIN cuadrillas c ON r.cuadrilla_id = c.id
          JOIN usuarios u ON r.inspector_id = u.id
          WHERE r.id = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

// Verificar si el reporte existe
if ($result->num_rows === 0) {
    $conn->close();
    header('Location: index.php');
    exit;
}

$reporte = $result->fetch_assoc();

// Obtener las órdenes de trabajo del reporte
$query = "SELECT ot.id, ot.numero_ot, ot.nombre_equipo
          FROM reportes_ordenes_trabajo rot
          JOIN ordenes_trabajo ot ON rot.orden_trabajo_id = ot.id
          WHERE rot.reporte_id = ?
          ORDER BY ot.numero_ot";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

$ordenes_trabajo = [];
while ($row = $result->fetch_assoc()) {
    $ordenes_trabajo[] = $row;
}

// Obtener los soldadores del reporte (miembros de la cuadrilla)
$query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre
          FROM miembros_cuadrilla mc
          JOIN soldadores s ON mc.soldador_id = s.id
          JOIN reportes r ON mc.cuadrilla_id = r.cuadrilla_id
          WHERE r.id = ?
          ORDER BY s.nombre";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

$soldadores = [];
while ($row = $result->fetch_assoc()) {
    $soldadores[] = $row;
}

// Obtener los defectos del reporte
$query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                 dr.soldador_id, dr.orden_trabajo_id, dr.tipo_defecto_id,
                 s.ficha AS soldador_ficha, s.clave_soldador, s.nombre AS soldador_nombre,
                 ot.numero_ot, ot.nombre_equipo,
                 td.nombre AS tipo_defecto
          FROM defectos_reporte dr
          JOIN soldadores s ON dr.soldador_id = s.id
          JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
          JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
          WHERE dr.reporte_id = ?
          ORDER BY ot.numero_ot, s.nombre, td.nombre";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reporte_id);
$stmt->execute();
$result = $stmt->get_result();

$defectos = [];
while ($row = $result->fetch_assoc()) {
    $defectos[] = $row;
}

// Organizar los defectos por orden de trabajo y tipo para la matriz
$defectos_matriz = [];
foreach ($defectos as $defecto) {
    $ot_id = $defecto['orden_trabajo_id'];
    $tipo_id = $defecto['tipo_defecto_id'];
    $soldador_id = $defecto['soldador_id'];
    
    if (!isset($defectos_matriz[$ot_id])) {
        $defectos_matriz[$ot_id] = [
            'info' => [
                'numero_ot' => $defecto['numero_ot'],
                'nombre_equipo' => $defecto['nombre_equipo']
            ],
            'defectos' => []
        ];
    }
    
    if (!isset($defectos_matriz[$ot_id]['defectos'][$tipo_id])) {
        $defectos_matriz[$ot_id]['defectos'][$tipo_id] = [
            'nombre' => $defecto['tipo_defecto'],
            'soldadores' => []
        ];
    }
    
    $defectos_matriz[$ot_id]['defectos'][$tipo_id]['soldadores'][$soldador_id] = [
        'cantidad' => $defecto['cantidad'],
        'resuelto' => $defecto['resuelto'],
        'comentario' => $defecto['comentario'],
        'ficha' => $defecto['soldador_ficha'],
        'clave_soldador' => $defecto['clave_soldador'],
        'nombre' => $defecto['soldador_nombre']
    ];
}

// Obtener los tipos de defectos para usar en la matriz
$query = "SELECT id, nombre FROM tipos_defectos WHERE activo = 1 ORDER BY nombre";
$result = $conn->query($query);
$tipos_defectos = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $tipos_defectos[] = $row;
    }
}

// Obtener el total de defectos
$total_defectos = 0;
$defectos_resueltos = 0;
foreach ($defectos as $defecto) {
    $total_defectos += $defecto['cantidad'];
    if ($defecto['resuelto']) {
        $defectos_resueltos += $defecto['cantidad'];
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
    <title>Ver Reporte #<?php echo $reporte_id; ?> - Sistema de Registro de Defectos</title>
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
                        <h2 class="m-0"><i class="fas fa-file-alt me-2"></i>Reporte de Defectos #<?php echo $reporte_id; ?></h2>
                        <div>
                            <a href="crear_reporte.php" class="btn btn-success">
                                <i class="fas fa-plus me-1"></i>Nuevo Reporte
                            </a>
                            <a href="reporte_pdf.php?id=<?php echo $reporte_id; ?>" class="btn btn-secondary" target="_blank">
                                <i class="fas fa-file-pdf me-1"></i>Generar PDF
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h4>Información General</h4>
                                <table class="table table-bordered">
                                    <tr>
                                        <th class="bg-light" width="40%">Fecha del Reporte:</th>
                                        <td><?php echo date('d/m/Y', strtotime($reporte['fecha_reporte'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Cuadrilla:</th>
                                        <td><?php echo $reporte['cuadrilla_nombre']; ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Inspector:</th>
                                        <td><?php echo $reporte['inspector_nombre']; ?></td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Total de Defectos:</th>
                                        <td>
                                            <span class="badge bg-primary rounded-pill">
                                                <?php echo $total_defectos; ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th class="bg-light">Defectos Resueltos:</th>
                                        <td>
                                            <span class="badge bg-success rounded-pill">
                                                <?php echo $defectos_resueltos; ?> 
                                                (<?php echo $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0; ?>%)
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                                
                                <?php if (!empty($reporte['comentarios'])): ?>
                                    <h4 class="mt-4">Comentarios</h4>
                                    <div class="border p-3 rounded">
                                        <?php echo nl2br(htmlspecialchars($reporte['comentarios'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <?php if (!empty($reporte['firma_digital'])): ?>
                                    <h4>Firma del Supervisor</h4>
                                    <div class="border p-2 text-center">
                                        <img src="<?php echo $reporte['firma_digital']; ?>" alt="Firma Digital" class="img-fluid" style="max-height: 150px;">
                                    </div>
                                <?php endif; ?>
                                
                                <h4 class="mt-4">Órdenes de Trabajo</h4>
                                <ul class="list-group">
                                    <?php foreach ($ordenes_trabajo as $ot): ?>
                                        <li class="list-group-item">
                                            <strong><?php echo $ot['numero_ot']; ?></strong> - <?php echo $ot['nombre_equipo']; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                
                                <h4 class="mt-4">Soldadores Evaluados</h4>
                                <div class="row">
                                    <?php foreach ($soldadores as $soldador): ?>
                                        <div class="col-md-6 mb-2">
                                            <div class="border rounded p-2">
                                                <div><strong>Ficha:</strong> <?php echo $soldador['ficha']; ?></div>
                                                <div><strong>Clave:</strong> <?php echo $soldador['clave_soldador']; ?></div>
                                                <div><strong>Nombre:</strong> <?php echo $soldador['nombre']; ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <h4>Matriz de Defectos por Orden de Trabajo</h4>
                        <?php if (count($defectos_matriz) > 0): ?>
                            <?php foreach ($defectos_matriz as $ot_id => $ot_data): ?>
                                <div class="card mb-4">
                                    <div class="card-header bg-light">
                                        <h5 class="m-0">OT: <?php echo $ot_data['info']['numero_ot']; ?> - <?php echo $ot_data['info']['nombre_equipo']; ?></h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-sm matriz-defectos">
                                                <thead>
                                                    <tr>
                                                        <th width="25%">Tipo de Defecto</th>
                                                        <?php foreach ($soldadores as $soldador): ?>
                                                            <th width="<?php echo 75 / count($soldadores); ?>%">
                                                                <?php echo $soldador['clave_soldador']; ?><br>
                                                                <small><?php echo $soldador['nombre']; ?></small>
                                                            </th>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($tipos_defectos as $tipo): ?>
                                                        <tr>
                                                            <td><?php echo $tipo['nombre']; ?></td>
                                                            <?php foreach ($soldadores as $soldador): ?>
                                                                <td>
                                                                    <?php 
                                                                    if (isset($ot_data['defectos'][$tipo['id']]['soldadores'][$soldador['id']])) {
                                                                        $defecto = $ot_data['defectos'][$tipo['id']]['soldadores'][$soldador['id']];
                                                                        if ($defecto['cantidad'] > 0) {
                                                                            echo "<div><strong>Cantidad:</strong> " . $defecto['cantidad'] . "</div>";
                                                                            echo "<div><strong>Estado:</strong> " . ($defecto['resuelto'] ? '<span class="badge bg-success">Resuelto</span>' : '<span class="badge bg-warning text-dark">Pendiente</span>') . "</div>";
                                                                            if (!empty($defecto['comentario'])) {
                                                                                echo "<div><strong>Comentario:</strong> " . $defecto['comentario'] . "</div>";
                                                                            }
                                                                        } else {
                                                                            echo "-";
                                                                        }
                                                                    } else {
                                                                        echo "-";
                                                                    }
                                                                    ?>
                                                                </td>
                                                            <?php endforeach; ?>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>No hay defectos registrados en este reporte.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</body>
</html>