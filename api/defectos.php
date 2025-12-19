<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Establecer headers para JSON
header('Content-Type: application/json');

// Conectar a la base de datos
$conn = conectarDB();

// Verificar parámetros de la solicitud
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Obtener defectos por reporte
    if (isset($_GET['reporte_id'])) {
        $reporte_id = (int)$_GET['reporte_id'];
        
        $query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                         s.ficha AS soldador_ficha, s.clave_soldador, s.nombre AS soldador_nombre, s.id as soldador_id,
                         ot.numero_ot, ot.nombre_equipo, ot.id as orden_trabajo_id,
                         td.nombre AS tipo_defecto, td.id as tipo_defecto_id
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
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $defectos[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $defectos
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar defectos',
                'error' => $conn->error
            ]);
        }
    }
    // Obtener defectos por soldador
    else if (isset($_GET['soldador_id'])) {
        $soldador_id = (int)$_GET['soldador_id'];
        $fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
        $fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
        
        $query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                         r.fecha_reporte, r.id as reporte_id,
                         s.ficha, s.clave_soldador, s.nombre as soldador_nombre,
                         ot.numero_ot, ot.nombre_equipo,
                         td.nombre as tipo_defecto
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  JOIN soldadores s ON dr.soldador_id = s.id
                  JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
                  JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
                  WHERE dr.soldador_id = ?";
        
        $params = [$soldador_id];
        $types = "i";
        
        if ($fecha_inicio) {
            $query .= " AND r.fecha_reporte >= ?";
            $params[] = $fecha_inicio;
            $types .= "s";
        }
        
        if ($fecha_fin) {
            $query .= " AND r.fecha_reporte <= ?";
            $params[] = $fecha_fin;
            $types .= "s";
        }
        
        $query .= " ORDER BY r.fecha_reporte DESC, ot.numero_ot";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $defectos = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $defectos[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $defectos
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar defectos del soldador',
                'error' => $conn->error
            ]);
        }
    }
    // Obtener defectos por orden de trabajo
    else if (isset($_GET['orden_trabajo_id'])) {
        $orden_trabajo_id = (int)$_GET['orden_trabajo_id'];
        $fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
        $fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
        
        $query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                         r.fecha_reporte, r.id as reporte_id,
                         s.ficha, s.clave_soldador, s.nombre as soldador_nombre,
                         ot.numero_ot, ot.nombre_equipo,
                         td.nombre as tipo_defecto
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  JOIN soldadores s ON dr.soldador_id = s.id
                  JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
                  JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
                  WHERE dr.orden_trabajo_id = ?";
        
        $params = [$orden_trabajo_id];
        $types = "i";
        
        if ($fecha_inicio) {
            $query .= " AND r.fecha_reporte >= ?";
            $params[] = $fecha_inicio;
            $types .= "s";
        }
        
        if ($fecha_fin) {
            $query .= " AND r.fecha_reporte <= ?";
            $params[] = $fecha_fin;
            $types .= "s";
        }
        
        $query .= " ORDER BY r.fecha_reporte DESC, s.nombre";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $defectos = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $defectos[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $defectos
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar defectos de la orden de trabajo',
                'error' => $conn->error
            ]);
        }
    }
    // Obtener todos los defectos con filtros
    else {
        $fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
        $fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
        $resuelto = isset($_GET['resuelto']) ? $_GET['resuelto'] : null;
        
        $query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
                         r.fecha_reporte, r.id as reporte_id,
                         s.ficha, s.clave_soldador, s.nombre as soldador_nombre,
                         ot.numero_ot, ot.nombre_equipo,
                         td.nombre as tipo_defecto
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  JOIN soldadores s ON dr.soldador_id = s.id
                  JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
                  JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
                  WHERE 1=1";
        
        $params = [];
        $types = "";
        
        if ($fecha_inicio) {
            $query .= " AND r.fecha_reporte >= ?";
            $params[] = $fecha_inicio;
            $types .= "s";
        }
        
        if ($fecha_fin) {
            $query .= " AND r.fecha_reporte <= ?";
            $params[] = $fecha_fin;
            $types .= "s";
        }
        
        if ($resuelto !== null) {
            $query .= " AND dr.resuelto = ?";
            $params[] = $resuelto;
            $types .= "i";
        }
        
        $query .= " ORDER BY r.fecha_reporte DESC, ot.numero_ot, s.nombre LIMIT 100";
        
        $stmt = $conn->prepare($query);
        
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $defectos = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $defectos[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $defectos
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar defectos',
                'error' => $conn->error
            ]);
        }
    }
}
// Actualizar estado de un defecto
else if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    // Decodificar los datos JSON
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (
        isset($data['id']) && is_numeric($data['id']) &&
        isset($data['resuelto']) && is_numeric($data['resuelto'])
    ) {
        $id = (int)$data['id'];
        $resuelto = (int)$data['resuelto'];
        $usuario_id = 1; // En un sistema real, esto vendría de la sesión
        
        // Obtener el estado actual
        $query = "SELECT resuelto FROM defectos_reporte WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $estado_anterior = (int)$row['resuelto'];
            
            // Iniciar transacción
            $conn->begin_transaction();
            
            try {
                // Actualizar el estado del defecto
                $query = "UPDATE defectos_reporte SET resuelto = ? WHERE id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("ii", $resuelto, $id);
                $stmt->execute();
                
                // Registrar el cambio en la auditoría
                $query = "INSERT INTO auditoria_resoluciones (defecto_reporte_id, usuario_id, estado_anterior, estado_nuevo)
                          VALUES (?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("iiii", $id, $usuario_id, $estado_anterior, $resuelto);
                $stmt->execute();
                
                // Confirmar transacción
                $conn->commit();
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Estado actualizado exitosamente'
                ]);
            } catch (Exception $e) {
                // Revertir transacción en caso de error
                $conn->rollback();
                
                echo json_encode([
                    'success' => false,
                    'message' => 'Error al actualizar el estado',
                    'error' => $e->getMessage()
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Defecto no encontrado'
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Datos incompletos o inválidos'
        ]);
    }
}
else {
    echo json_encode([
        'success' => false,
        'message' => 'Método no soportado'
    ]);
}

// Cerrar la conexión
$conn->close();
?>