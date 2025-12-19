<?php
// Crear archivo de inicio de sesión para inspectores
session_start();

// Incluir archivo de configuración
require_once '../config/config.php';

// Variable para mensajes
$mensaje = '';
$tipo_mensaje = '';

// Procesar formulario de login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? limpiarDato($conn = conectarDB(), $_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    
    if (empty($username) || empty($password)) {
        $mensaje = "Por favor ingrese nombre de usuario y contraseña";
        $tipo_mensaje = "warning";
    } else {
        // Conectar a la base de datos
        $conn = conectarDB();
        
        // Verificar las credenciales
        $query = "SELECT id, nombre, clave FROM usuarios WHERE usuario = ? AND rol_id = 1 AND activo = 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $row = $result->fetch_assoc();
            
            // Verificar la contraseña
            if (password_verify($password, $row['clave'])) {
                // Credenciales correctas, guardar datos en sesión
                $_SESSION['inspector_verificado'] = true;
                $_SESSION['inspector_id'] = $row['id'];
                $_SESSION['inspector_nombre'] = $row['nombre'];
                
                // Redirigir al panel
                header("Location: index.php");
                exit;
            } else {
                $mensaje = "Contraseña incorrecta";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "Usuario no encontrado o no es un inspector";
            $tipo_mensaje = "danger";
        }
        
        // Cerrar la conexión
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .login-container {
            max-width: 450px;
            margin: 0 auto;
        }
        
        .login-card {
            margin-top: 100px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .login-header {
            background-color: #d34836;
            color: white;
            padding: 20px;
            border-radius: 10px 10px 0 0;
            text-align: center;
        }
        
        .login-body {
            padding: 30px;
        }
        
        .login-footer {
            text-align: center;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 0 0 10px 10px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="login-container">
            <div class="card login-card">
                <div class="login-header">
                    <h2><i class="fas fa-clipboard-check me-2"></i>Sistema de Registro de Defectos</h2>
                    <p class="mb-0">Acceso para Inspectores</p>
                </div>
                <div class="login-body">
                    <?php if ($mensaje): ?>
                        <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show mb-4">
                            <?php echo $mensaje; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post" action="">
                        <div class="mb-3">
                            <label for="username" class="form-label">Nombre de Usuario</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" class="form-control" id="username" name="username" required autofocus>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label for="password" class="form-label">Contraseña</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-sign-in-alt me-2"></i>Iniciar Sesión
                            </button>
                        </div>
                    </form>
                </div>
                <div class="login-footer">
                    <a href="../index.php" class="text-decoration-none">
                        <i class="fas fa-arrow-left me-1"></i>Volver a Inicio
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</body>
</html>