<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Establecer headers para JSON
header('Content-Type: application/json');

// Conectar a la base de datos
$conn = conectarDB();

// Verificar parámetros de la solicitud
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    
    // Obtener soldadores de una cuadrilla
    if (isset($_GET['cuadrilla_id'])) {
        $cuadrilla_id = (int)$_GET['cuadrilla_id'];
        
        $query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre 
                  FROM soldadores s
                  JOIN miembros_cuadrilla mc ON s.id = mc.soldador_id
                  WHERE mc.cuadrilla_id = ? AND s.activo = 1
                  ORDER BY s.nombre";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $cuadrilla_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $soldadores = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $soldadores[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $soldadores
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar soldadores de la cuadrilla',
                'error' => $conn->error
            ]);
        }
    }
    // Obtener todos los soldadores activos
    else {
        $query = "SELECT id, ficha, clave_soldador, nombre 
                  FROM soldadores 
                  WHERE activo = 1 
                  ORDER BY nombre";
        
        $result = $conn->query($query);
        
        $soldadores = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $soldadores[] = $row;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $soldadores
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al consultar soldadores',
                'error' => $conn->error
            ]);
        }
    }
}
// Crear nuevo soldador
else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Decodificar los datos JSON
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (
        isset($data['ficha']) && !empty($data['ficha']) &&
        isset($data['clave_soldador']) && !empty($data['clave_soldador']) &&
        isset($data['nombre']) && !empty($data['nombre'])
    ) {
        $ficha = limpiarDato($conn, $data['ficha']);
        $clave_soldador = limpiarDato($conn, $data['clave_soldador']);
        $nombre = limpiarDato($conn, $data['nombre']);
        
        // Verificar si la ficha o clave de soldador ya existe en soldadores activos
        $query = "SELECT COUNT(*) as count FROM soldadores WHERE (ficha = ? OR clave_soldador = ?) AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $ficha, $clave_soldador);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'La ficha o clave de soldador ya existe en el sistema'
            ]);
            $conn->close();
            exit;
        }
        
        // Insertar nuevo soldador
        $query = "INSERT INTO soldadores (ficha, clave_soldador, nombre) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("sss", $ficha, $clave_soldador, $nombre);
        
        if ($stmt->execute()) {
            $soldador_id = $conn->insert_id;
            
            echo json_encode([
                'success' => true,
                'message' => 'Soldador creado exitosamente',
                'data' => [
                    'id' => $soldador_id,
                    'ficha' => $ficha,
                    'clave_soldador' => $clave_soldador,
                    'nombre' => $nombre
                ]
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al crear el soldador',
                'error' => $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Datos incompletos'
        ]);
    }
}
// Actualizar un soldador
else if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    // Decodificar los datos JSON
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (
        isset($data['id']) && is_numeric($data['id']) &&
        isset($data['ficha']) && !empty($data['ficha']) &&
        isset($data['clave_soldador']) && !empty($data['clave_soldador']) &&
        isset($data['nombre']) && !empty($data['nombre'])
    ) {
        $id = (int)$data['id'];
        $ficha = limpiarDato($conn, $data['ficha']);
        $clave_soldador = limpiarDato($conn, $data['clave_soldador']);
        $nombre = limpiarDato($conn, $data['nombre']);
        
        // Verificar si la ficha o clave ya existe para otro soldador activo
        $query = "SELECT COUNT(*) as count FROM soldadores WHERE (ficha = ? OR clave_soldador = ?) AND id != ? AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ssi", $ficha, $clave_soldador, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['count'] > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'La ficha o clave de soldador ya existe para otro soldador'
            ]);
            $conn->close();
            exit;
        }
        
        // Actualizar soldador
        $query = "UPDATE soldadores SET ficha = ?, clave_soldador = ?, nombre = ? WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("sssi", $ficha, $clave_soldador, $nombre, $id);
        
        if ($stmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Soldador actualizado exitosamente',
                'data' => [
                    'id' => $id,
                    'ficha' => $ficha,
                    'clave_soldador' => $clave_soldador,
                    'nombre' => $nombre
                ]
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al actualizar el soldador',
                'error' => $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Datos incompletos'
        ]);
    }
}
// Eliminar un soldador (desactivar)
else if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    // Obtener el ID del soldador de la URL
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $uri_parts = explode('/', $uri);
    $soldador_id = end($uri_parts);
    
    if (is_numeric($soldador_id)) {
        // Verificar si el soldador existe
        $query = "SELECT id FROM soldadores WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $soldador_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode([
                'success' => false,
                'message' => 'El soldador no existe'
            ]);
            $conn->close();
            exit;
        }
        
        // Desactivar el soldador (borrado lógico)
        $query = "UPDATE soldadores SET activo = 0 WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $soldador_id);
        
        if ($stmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Soldador eliminado exitosamente'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error al eliminar el soldador',
                'error' => $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'ID de soldador inválido'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Método no soportado'
    ]);
}

// Cerrar la conexión
$conn->close();
?>