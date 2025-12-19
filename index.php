<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Registro de Defectos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-clipboard-check me-2"></i>Sistema de Registro de Defectos
            </a>
        </div>
    </nav>

    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card mb-4">
                    <div class="card-header">
                        <h2 class="text-center m-0">Bienvenido al Sistema de Registro de Defectos</h2>
                    </div>
                    <div class="card-body">
                        <p class="text-center">Por favor, seleccione su rol para continuar:</p>
                        
                        <div class="row justify-content-center">
                            <!-- ROL INSPECTOR -->
                            <div class="col-md-4">
                                <a href="inspector/" class="text-decoration-none">
                                    <div class="card role-card">
                                        <i class="fas fa-search"></i>
                                        <h3>Inspector</h3>
                                        <p>Registrar defectos y generar reportes</p>
                                    </div>
                                </a>
                            </div>
                            
                            <!-- ROL CALIDAD -->
                            <div class="col-md-4">
                                <a href="calidad/" class="text-decoration-none">
                                    <div class="card role-card">
                                        <i class="fas fa-chart-bar"></i>
                                        <h3>Calidad</h3>
                                        <p>Administrar sistema y consultar reportes</p>
                                    </div>
                                </a>
                            </div>
                            
                            <!-- ROL VISTA -->
                            <div class="col-md-4">
                                <a href="vista/" class="text-decoration-none">
                                    <div class="card role-card">
                                        <i class="fas fa-eye"></i>
                                        <h3>Vista</h3>
                                        <p>Visualizar reportes y generar PDFs</p>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="assets/js/scripts.js"></script>
</body>
</html>
