<?php
// Incluir archivo de configuración
require_once '../config/config.php';

// Conectar a la base de datos
$conn = conectarDB();

// Obtener estadísticas
$stats = [
   'soldadores' => 0,
   'ordenes_trabajo' => 0,
   'reportes_semana' => 0,
   'defectos_totales' => 0
];

// Obtener el número de soldadores
$query = "SELECT COUNT(*) AS total FROM soldadores WHERE activo = 1";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
   $stats['soldadores'] = $row['total'];
}

// Obtener el número de órdenes de trabajo
$query = "SELECT COUNT(*) AS total FROM ordenes_trabajo WHERE activo = 1";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
   $stats['ordenes_trabajo'] = $row['total'];
}

// Obtener el número de reportes (total)
$query = "SELECT COUNT(*) AS total FROM reportes";
$result = $conn->query($query);
if ($result && $row = $result->fetch_assoc()) {
   $stats['reportes_semana'] = $row['total'];
}

// Obtener el número total de defectos
$query = "SELECT SUM(cantidad) AS total FROM defectos_reporte";
$result = $conn->query($query);
if ($result && ($row = $result->fetch_assoc()) && isset($row['total'])) {
   $stats['defectos_totales'] = $row['total'] ?? 0;
} else {
   $stats['defectos_totales'] = 0;
}
// Obtener los 5 soldadores con más defectos
$query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre, 
                SUM(dr.cantidad) AS total_defectos
         FROM soldadores s
         JOIN defectos_reporte dr ON s.id = dr.soldador_id
         GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
         ORDER BY total_defectos DESC
         LIMIT 5";
$result = $conn->query($query);
$soldadores_top = [];
if ($result) {
   while ($row = $result->fetch_assoc()) {
       $soldadores_top[] = $row;
   }
}

// Obtener los tipos de defectos más comunes
$query = "SELECT td.nombre AS tipo_defecto, SUM(dr.cantidad) AS total
         FROM defectos_reporte dr
         JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
         GROUP BY td.nombre
         ORDER BY total DESC
         LIMIT 5";
$result = $conn->query($query);
$defectos_top = [];
if ($result) {
   while ($row = $result->fetch_assoc()) {
       $defectos_top[] = $row;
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
   <title>Panel de Vista - Sistema de Registro de Defectos</title>
   <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
   <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
   <nav class="navbar navbar-expand-lg navbar-dark">
       <div class="container">
           <a class="navbar-brand" href="index.php">
               <i class="fas fa-clipboard-check me-2"></i>Panel de Vista
           </a>
           <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
               <span class="navbar-toggler-icon"></span>
           </button>
           <div class="collapse navbar-collapse" id="navbarNav">
               <ul class="navbar-nav ms-auto">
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
               <h2 class="m-0"><i class="fas fa-tachometer-alt me-2"></i>Dashboard de Vista</h2>
           </div>
           <div class="card-body">
               <div class="row">
                   <!-- Estadísticas -->
                   <div class="col-md-3">
                       <div class="dashboard-stat stat-primary">
                           <h2><?php echo $stats['soldadores']; ?></h2>
                           <p>Soldadores Activos</p>
                           <i class="fas fa-users fa-2x"></i>
                       </div>
                   </div>
                   <div class="col-md-3">
                       <div class="dashboard-stat stat-secondary">
                           <h2><?php echo $stats['ordenes_trabajo']; ?></h2>
                           <p>Órdenes de Trabajo</p>
                           <i class="fas fa-clipboard-list fa-2x"></i>
                       </div>
                   </div>
                   <div class="col-md-3">
                       <div class="dashboard-stat stat-warning">
                           <h2><?php echo $stats['reportes_semana']; ?></h2>
                           <p>Reportes Totales</p>
                           <i class="fas fa-file-alt fa-2x"></i>
                       </div>
                   </div>
                   <div class="col-md-3">
                       <div class="dashboard-stat stat-success">
                           <h2><?php echo $stats['defectos_totales']; ?></h2>
                           <p>Defectos Totales</p>
                           <i class="fas fa-exclamation-triangle fa-2x"></i>
                       </div>
                   </div>
               </div>
           </div>
       </div>
   </div>
</div>

       <div class="row">
           <div class="col-md-6">
               <div class="card mb-4">
                   <div class="card-header">
                       <h3 class="m-0"><i class="fas fa-chart-bar me-2"></i>Reportes Disponibles</h3>
                   </div>
                   <div class="card-body">
                       <div class="list-group">
                           <a href="reportes/por_soldador.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-user me-2"></i>Reporte de Defectos por Soldador (Semanal)
                           </a>
                           <a href="reportes/defectossoldadoresxsemana.php" class="list-group-item list-group-item-action">
   <i class="fas fa-exclamation-circle me-2"></i>Defectos por todos los soldadores por Semana
</a>
                           <a href="reportes/soldadores_evaluados.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-clipboard-check me-2"></i>Reporte de Soldadores Evaluados
                           </a>
                           <a href="reportes/mensual_soldador.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-calendar-alt me-2"></i>Reporte Mensual por Soldador
                           </a>
                            <a href="reportes/consolidado_defectos.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-clipboard-check me-2"></i>Reporte de defectos mensual (todos los soldadores)
                           </a>
                           <a href="reportes/general.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-chart-line me-2"></i>Reporte General (Semana/Mes/Año)
                           </a>
                             <a href="reportes/por_inspector.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-user me-2"></i>Ver reportes por inspector 
                           </a>
                           <a href="reportes/por_orden_trabajo.php" class="list-group-item list-group-item-action">
                               <i class="fas fa-project-diagram me-2"></i>Reporte por Orden de Trabajo
                           </a>
                       </div>
                   </div>
               </div>
           </div>
           
           <div class="col-md-6">
               <div class="card mb-4">
                   <div class="card-header">
                       <h3 class="m-0"><i class="fas fa-chart-pie me-2"></i>Análisis Rápido</h3>
                   </div>
                   <div class="card-body">
                       <ul class="nav nav-tabs" id="analysisTabs" role="tablist">
                           <li class="nav-item" role="presentation">
                               <button class="nav-link active text-dark" id="soldadores-tab" data-bs-toggle="tab" data-bs-target="#soldadores" type="button" role="tab">
                                   Top Soldadores
                               </button>
                           </li>
                           <li class="nav-item" role="presentation">
                               <button class="nav-link text-dark" id="defectos-tab" data-bs-toggle="tab" data-bs-target="#defectos" type="button" role="tab">
                                   Top Defectos
                               </button>
                           </li>
                       </ul>
                       
                       <div class="tab-content p-3" id="analysisTabsContent">
                           <div class="tab-pane fade show active text-dark" id="soldadores" role="tabpanel">
                               <h4 class="mb-3">Soldadores con más defectos</h4>
                               
                               <?php if (count($soldadores_top) > 0): ?>
                                   <div class="chart-container mb-3">
                                       <canvas id="chart-soldadores"></canvas>
                                   </div>
                                   
                                   <div class="table-responsive">
                                       <table class="table table-sm">
                                           <thead>
                                               <tr>
                                                   <th>Ficha</th>
                                                   <th>Clave</th>
                                                   <th>Nombre</th>
                                                   <th>Total</th>
                                               </tr>
                                           </thead>
                                           <tbody>
                                               <?php foreach ($soldadores_top as $soldador): ?>
                                                   <tr>
                                                       <td><?php echo $soldador['ficha']; ?></td>
                                                       <td><?php echo $soldador['clave_soldador']; ?></td>
                                                       <td><?php echo $soldador['nombre']; ?></td>
                                                       <td>
                                                           <span class="badge bg-primary rounded-pill">
                                                               <?php echo $soldador['total_defectos']; ?>
                                                           </span>
                                                       </td>
                                                   </tr>
                                               <?php endforeach; ?>
                                           </tbody>
                                       </table>
                                   </div>
                               <?php else: ?>
                                   <div class="alert alert-info">
                                       No hay datos suficientes para mostrar este análisis.
                                   </div>
                               <?php endif; ?>
                           </div>
                           
                           <div class="tab-pane fade" id="defectos" role="tabpanel">
                               <h4 class="mb-3">Tipos de defectos más comunes</h4>
                               
                               <?php if (count($defectos_top) > 0): ?>
                                   <div class="chart-container mb-3">
                                       <canvas id="chart-defectos"></canvas>
                                   </div>
                                   
                                   <div class="table-responsive">
                                       <table class="table table-sm">
                                           <thead>
                                               <tr>
                                                   <th>Tipo de Defecto</th>
                                                   <th>Total</th>
                                                   <th>Porcentaje</th>
                                               </tr>
                                           </thead>
                                           <tbody>
                                               <?php 
                                               $total_defectos_top = array_sum(array_column($defectos_top, 'total'));
                                               foreach ($defectos_top as $defecto): 
                                                   $porcentaje = $total_defectos_top > 0 ? round(($defecto['total'] / $total_defectos_top) * 100, 2) : 0;
                                               ?>
                                                   <tr>
                                                       <td><?php echo $defecto['tipo_defecto']; ?></td>
                                                       <td><?php echo $defecto['total']; ?></td>
                                                       <td>
                                                           <?php echo $porcentaje; ?>%
                                                           <div class="progress" style="height: 5px;">
                                                               <div class="progress-bar progress-bar-custom" style="width: <?php echo $porcentaje; ?>%"></div>
                                                           </div>
                                                       </td>
                                                   </tr>
                                               <?php endforeach; ?>
                                           </tbody>
                                       </table>
                                   </div>
                               <?php else: ?>
                                   <div class="alert alert-info">
                                       No hay datos suficientes para mostrar este análisis.
                                   </div>
                               <?php endif; ?>
                           </div>
                       </div>
                   </div>
               </div>
           </div>
       </div>

       <div class="row">
           <div class="col-md-12">
               <div class="card">
                   <div class="card-header">
                       <h3 class="m-0"><i class="fas fa-search me-2"></i>Buscar Reportes</h3>
                   </div>
                   <div class="card-body">
                       <form action="buscar_reportes.php" method="get">
                           <div class="row g-3">
                               <div class="col-md-4">
                                   <label for="fecha_inicio" class="form-label">Fecha Inicio</label>
                                   <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio">
                               </div>
                               <div class="col-md-4">
                                   <label for="fecha_fin" class="form-label">Fecha Fin</label>
                                   <input type="date" class="form-control" id="fecha_fin" name="fecha_fin">
                               </div>
                               <div class="col-md-4 d-flex align-items-end">
                                   <button type="submit" class="btn btn-primary w-100">
                                       <i class="fas fa-search me-1"></i>Buscar
                                   </button>
                               </div>
                           </div>
                       </form>
                   </div>
               </div>
           </div>
       </div>
   </div>

   <footer class="bg-dark text-white text-center py-3 mt-5">
       <div class="container">
           <p class="mb-0">&copy; <?php echo date('Y'); ?> Sistema de Registro de Defectos. Todos los derechos reservados.</p>
       </div>
   </footer>

   <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
   <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
   <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
   
   <script>
       $(document).ready(function() {
           <?php if (count($soldadores_top) > 0): ?>
           // Gráfica de soldadores
           const soldadoresCtx = document.getElementById('chart-soldadores').getContext('2d');
           new Chart(soldadoresCtx, {
               type: 'bar',
               data: {
                   labels: [
                       <?php foreach ($soldadores_top as $soldador): ?>
                           '<?php echo $soldador['clave_soldador']; ?>',
                       <?php endforeach; ?>
                   ],
                   datasets: [{
                       label: 'Total de Defectos',
                       data: [
                           <?php foreach ($soldadores_top as $soldador): ?>
                               <?php echo $soldador['total_defectos']; ?>,
                           <?php endforeach; ?>
                       ],
                       backgroundColor: 'rgba(231, 76, 60, 0.7)',
                       borderColor: 'rgba(192, 57, 43, 1)',
                       borderWidth: 1
                   }]
               },
               options: {
                   responsive: true,
                   maintainAspectRatio: false,
                   scales: {
                       y: {
                           beginAtZero: true,
                           ticks: {
                               precision: 0
                           }
                       }
                   },
                   plugins: {
                       title: {
                           display: true,
                           text: 'Top 5 Soldadores con más Defectos'
                       }
                   }
               }
           });
           <?php endif; ?>

           <?php if (count($defectos_top) > 0): ?>
           // Gráfica de defectos
           const defectosCtx = document.getElementById('chart-defectos').getContext('2d');
           new Chart(defectosCtx, {
               type: 'pie',
               data: {
                   labels: [
                       <?php foreach ($defectos_top as $defecto): ?>
                           '<?php echo $defecto['tipo_defecto']; ?>',
                       <?php endforeach; ?>
                   ],
                   datasets: [{
                       data: [
                           <?php foreach ($defectos_top as $defecto): ?>
                               <?php echo $defecto['total']; ?>,
                           <?php endforeach; ?>
                       ],
                       backgroundColor: [
                           'rgba(231, 76, 60, 0.7)',
                           'rgba(52, 152, 219, 0.7)',
                           'rgba(46, 204, 113, 0.7)',
                           'rgba(155, 89, 182, 0.7)',
                           'rgba(243, 156, 18, 0.7)'
                       ],
                       borderColor: [
                           'rgba(192, 57, 43, 1)',
                           'rgba(41, 128, 185, 1)',
                           'rgba(39, 174, 96, 1)',
                           'rgba(142, 68, 173, 1)',
                           'rgba(211, 84, 0, 1)'
                       ],
                       borderWidth: 1
                   }]
               },
               options: {
                   responsive: true,
                   maintainAspectRatio: false,
                   plugins: {
                       title: {
                           display: true,
                           text: 'Distribución de Tipos de Defectos'
                       },
                       tooltip: {
                           callbacks: {
                               label: function(context) {
                                   const label = context.label || '';
                                   const value = context.formattedValue;
                                   const dataset = context.dataset;
                                   const total = dataset.data.reduce((a, b) => a + b, 0);
                                   const percentage = Math.round((context.raw / total) * 100);
                                   return `${label}: ${value} (${percentage}%)`;
                               }
                           }
                       }
                   }
               }
           });
           <?php endif; ?>
       });
   </script>
</body>
</html>