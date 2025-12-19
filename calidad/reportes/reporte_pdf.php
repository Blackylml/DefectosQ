<?php

session_start();

// Verificar si esta autorizado
if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
    header('Location: ../index.php');
    exit;
}

// Incluir archivo de configuracion
require_once '../../config/config.php';

// Incluir la libreria FPDF
require_once('../../vendor/setasign/fpdf/fpdf.php');

// Extender la clase FPDF para personalizar encabezados y pies de pagina
class MYPDF extends FPDF {
    // Encabezado de pagina
    public function Header() {
        // Logo
        $image_file = '../../assets/img/logo.png';
        if (file_exists($image_file)) {
            $this->Image($image_file, 10, 10, 30);
        }
        
        // Establecer fuente
        $this->SetFont('Arial', 'B', 14);
        
        // Titulo
        $this->Cell(0, 15, 'SISTEMA DE REGISTRO DE DEFECTOS', 0, 1, 'C');
        
        // Linea
        $this->Line(10, 25, $this->GetPageWidth() - 10, 25);
    }

    // Pie de pagina
    public function Footer() {
        // Posicion a 15 mm desde abajo
        $this->SetY(-15);
        
        // Establecer fuente
        $this->SetFont('Arial', 'I', 8);
        
        // Numero de pagina
        $this->Cell(0, 10, 'Pagina '.$this->PageNo().'/{nb}', 0, 0, 'C');
        
        // Fecha de generacion
        $this->Cell(0, 10, 'Generado el: '.date('d/m/Y H:i'), 0, 0, 'R');
    }
    
    // Funcion para agregar una celda con texto multilinea
    public function MultiCellBorder($w, $h, $txt, $border=0, $align='J', $fill=false) {
        $this->MultiCell($w, $h, $txt, $border, $align, $fill);
    }
    
    // Obtener ancho de pagina
    public function GetPageWidth() {
        return $this->w - $this->lMargin - $this->rMargin;
    }
}

// Conectar a la base de datos
$conn = conectarDB();

// Tipo de reporte
$tipo_reporte = isset($_GET['tipo']) ? $_GET['tipo'] : 'individual';

// Reporte individual de un reporte especifico
if ($tipo_reporte == 'individual' && isset($_GET['id'])) {
    generarReporteIndividual($conn, $_GET['id']);
}
// Reporte por soldador
else if ($tipo_reporte == 'soldador' && isset($_GET['soldador_id'])) {
    generarReportePorSoldador($conn, $_GET['soldador_id'], $_GET);
}
// Reporte mensual de soldador
else if ($tipo_reporte == 'mensual' && isset($_GET['soldador_id'])) {
    generarReporteMensual($conn, $_GET['soldador_id'], $_GET);
}
// Reporte por orden de trabajo
else if ($tipo_reporte == 'ot' && isset($_GET['orden_trabajo_id'])) {
    generarReportePorOT($conn, $_GET['orden_trabajo_id'], $_GET);
}
// Reporte de soldadores evaluados
else if ($tipo_reporte == 'evaluados') {
    generarReporteEvaluados($conn, $_GET);
}
// Reporte general
else if ($tipo_reporte == 'general') {
    generarReporteGeneral($conn, $_GET);
}
else if($tipo_reporte=='defectos_semana') {
            generarReporteSemanalDefectosPorSoldador($conn, $_GET);


}
else if($tipo_reporte=='mensual_consolidado') {
    generarReporteMensualConsolidado($conn, $_GET);


}
else {
    echo "Tipo de reporte no valido o parametros insuficientes.";
    exit;
}

// Cerrar la conexion
$conn->close();
// Función para el reporte PDF del reporte mensual consolidado
function generarReporteMensualConsolidado($conn, $params) {
    // Obtener parámetros
    $mes = isset($params['mes']) ? (int)$params['mes'] : date('n');
    $anio = isset($params['anio']) ? (int)$params['anio'] : date('Y');

    // Obtener nombre del mes
    $nombres_meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];

    // Calcular las semanas que caen dentro del mes
    $primer_dia = new DateTime("$anio-$mes-01");
    $ultimo_dia = new DateTime($primer_dia->format('Y-m-t'));
    
    $semana_inicio = (int)$primer_dia->format('W');
    $semana_fin = (int)$ultimo_dia->format('W');
    
    // Manejar el caso de fin de año donde la semana puede ser 1
    if ($mes == 12 && $semana_fin < $semana_inicio) {
        $semana_fin = 53;
    }

    // Obtener todas las semanas del mes
    $semanas_mes = [];
    for ($semana = $semana_inicio; $semana <= $semana_fin; $semana++) {
        $semanas_mes[] = $semana;
    }

    // Datos para el reporte
    $defectos_por_semana = [];
    $defectos_por_soldador = [];
    $total_defectos_mes = 0;

    // Consultar defectos por semana para todos los soldadores
    foreach ($semanas_mes as $semana) {
        // Calcular rango de fechas de la semana
        $fecha_semana = new DateTime();
        $fecha_semana->setISODate($anio, $semana, 1);
        
        $fecha_inicio = $fecha_semana->format('Y-m-d');
        $fecha_semana->modify('+6 days');
        $fecha_fin = $fecha_semana->format('Y-m-d');
        
        // Consulta para obtener el total de defectos por semana
        $query = "SELECT SUM(dr.cantidad) as total
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  WHERE r.fecha_reporte BETWEEN ? AND ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        $total_semana = (int)($row['total'] ?: 0);
        
        $defectos_por_semana[$semana] = [
            'total' => $total_semana,
            'inicio' => $fecha_inicio,
            'fin' => $fecha_fin,
            'aplicable' => $total_semana > 0 ? true : false
        ];
        
        $total_defectos_mes += $total_semana;
    }

    // Consultar defectos por soldador en el mes
    $primer_dia_mes = "$anio-$mes-01";
    $ultimo_dia_mes = date('Y-m-t', strtotime($primer_dia_mes));

    $query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre, 
              SUM(dr.cantidad) as total_defectos
              FROM soldadores s
              LEFT JOIN defectos_reporte dr ON s.id = dr.soldador_id
              LEFT JOIN reportes r ON dr.reporte_id = r.id
              WHERE s.activo = 1 
              AND (r.fecha_reporte BETWEEN ? AND ? OR r.fecha_reporte IS NULL)
              GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
              ORDER BY total_defectos DESC, s.nombre ASC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $primer_dia_mes, $ultimo_dia_mes);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $defectos_por_soldador[] = $row;
        }
    }

    // Crear nuevo documento PDF
    $pdf = new FPDF('P', 'mm', 'A4');

    // Establecer información del documento
    $pdf->SetTitle('Reporte Mensual Consolidado - ' . $nombres_meses[$mes] . ' ' . $anio);
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');

    // Agregar una página
    $pdf->AddPage();

    // Título del reporte
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'SISTEMA DE REGISTRO DE DEFECTOS', 0, 1, 'C');
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'DEFECTOS TOTALES DEL MES DE ' . strtoupper($nombres_meses[$mes]), 0, 1, 'C');
    $pdf->Ln(5);

    // Tabla de semanas
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetFillColor(220, 220, 220);
    
    // Encabezados
    $pdf->Cell(95, 8, 'SEMANAS', 1, 0, 'C', 1);
    $pdf->Cell(95, 8, 'TOTAL DEFECTOS', 1, 1, 'C', 1);
    
    // Filas
    $pdf->SetFont('Arial', '', 10);
    
    // Datos de las semanas
    foreach ($semanas_mes as $semana) {
        $pdf->Cell(95, 8, 'SEMANA ' . $semana, 1, 0, 'C');
        if ($defectos_por_semana[$semana]['aplicable']) {
            $pdf->Cell(95, 8, number_format($defectos_por_semana[$semana]['total'], 0, '.', ','), 1, 1, 'C');
        } else {
            $pdf->Cell(95, 8, 'NO APLICA', 1, 1, 'C');
        }
    }
    
    $pdf->Ln(10);

    // Gráfico de barras para el total de defectos
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'TOTAL DEFECTOS', 0, 1, 'C');
    $pdf->Cell(0, 8, 'Mes de ' . $nombres_meses[$mes], 0, 1, 'C');
    $pdf->Ln(5);
    
    // Crear gráfico de barras simple
    $ancho_barra = 150;
    $altura_barra = 20;
    $max_valor = max($total_defectos_mes, 100); // Para evitar divisiones por cero
    
    // Calcular ancho de barra proporcional
    $ancho_proporcional = ($total_defectos_mes / $max_valor) * $ancho_barra;
    
    // Etiqueta vertical
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(40, $altura_barra, 'MES DE ' . strtoupper($nombres_meses[$mes]), 0, 0, 'R');
    
    // Dibujar barra
    $pdf->SetFillColor(46, 204, 113); // Color verde
    $pdf->Rect(50, $pdf->GetY(), $ancho_proporcional, $altura_barra, 'F');
    
    // Valor en la barra
    $pdf->SetXY(50 + $ancho_proporcional + 5, $pdf->GetY());
    $pdf->Cell(20, $altura_barra, $total_defectos_mes, 0, 1, 'L');
    
    // Dibujar eje X
    $pdf->Line(50, $pdf->GetY(), 50 + $ancho_barra, $pdf->GetY());
    
    // Marcar intervalos en el eje X
    $intervalo = ceil($max_valor / 5);
    $pdf->SetFont('Arial', '', 8);
    
    for ($i = 0; $i <= 5; $i++) {
        $x = 50 + ($i * $ancho_barra / 5);
        $valor = $i * $intervalo;
        $pdf->Line($x, $pdf->GetY(), $x, $pdf->GetY() + 3);
        $pdf->SetXY($x - 10, $pdf->GetY() + 3);
        $pdf->Cell(20, 8, $valor, 0, 0, 'C');
    }
    
    $pdf->Ln(15);
    
    // Tabla de soldadores
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'DETALLE DE DEFECTOS POR SOLDADOR', 0, 1, 'C');
    
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetFillColor(220, 220, 220);
    
    // Encabezados
    $pdf->Cell(10, 8, 'N°', 1, 0, 'C', 1);
    $pdf->Cell(30, 8, 'CLAVE', 1, 0, 'C', 1);
    $pdf->Cell(110, 8, 'SOLDADORES ACTIVOS', 1, 0, 'C', 1);
    $pdf->Cell(40, 8, 'MES DE ' . strtoupper($nombres_meses[$mes]), 1, 1, 'C', 1);
    
    // Datos
    $pdf->SetFont('Arial', '', 9);
    $contador = 1;
    
    foreach ($defectos_por_soldador as $soldador) {
        $total = (int)$soldador['total_defectos'];
        $mostrar_estado = false;
        $estado = '';
        
        if ($total > 0) {
            $estado = $total;
        } else {
            $estado = 'NE'; // No Evaluado
            $mostrar_estado = true;
        }
        
        $pdf->Cell(10, 7, $contador++, 1, 0, 'C');
        $pdf->Cell(30, 7, $soldador['clave_soldador'], 1, 0, 'C');
        $pdf->Cell(110, 7, $soldador['nombre'], 1, 0, 'L');
        $pdf->Cell(40, 7, $estado, 1, 1, 'C');
        
        // Controlar el límite de la página
        if ($pdf->GetY() > 250) {
            $pdf->AddPage();
            
            // Reiniciar encabezados
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(10, 8, 'N°', 1, 0, 'C', 1);
            $pdf->Cell(30, 8, 'CLAVE', 1, 0, 'C', 1);
            $pdf->Cell(110, 8, 'SOLDADORES ACTIVOS', 1, 0, 'C', 1);
            $pdf->Cell(40, 8, 'MES DE ' . strtoupper($nombres_meses[$mes]), 1, 1, 'C', 1);
            $pdf->SetFont('Arial', '', 9);
        }
    }
    
    // Total
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(150, 8, 'TOTAL DE DEFECTOS', 1, 0, 'R', 1);
    $pdf->Cell(40, 8, number_format($total_defectos_mes, 0, '.', ','), 1, 1, 'C', 1);
    
    // Generar el PDF
    $pdf->Output('Reporte_Mensual_Consolidado_' . $nombres_meses[$mes] . '_' . $anio . '.pdf', 'I');
}

function generarReporteSemanalDefectosPorSoldador($conn, $params) {
    // Obtener parametros
    $semana = isset($params['semana']) ? (int)$params['semana'] : date('W');
    $mes = isset($params['mes']) ? (int)$params['mes'] : date('n');
    $anio = isset($params['anio']) ? (int)$params['anio'] : date('Y');

    // Calcular fechas de la semana
    $fecha_inicio = new DateTime();
    $fecha_inicio->setISODate($anio, $semana, 1); // 1 = lunes
    $fecha_fin = clone $fecha_inicio;
    $fecha_fin->modify('+6 days'); // +6 dias = domingo

    $fecha_inicio_str = $fecha_inicio->format('Y-m-d');
    $fecha_fin_str = $fecha_fin->format('Y-m-d');

    // Obtener datos de soldadores con defectos en la semana
    $query = "
        SELECT 
            s.id AS soldador_id,
            s.ficha,
            s.clave_soldador,
            s.nombre AS soldador_nombre,
            td.id AS defecto_id,
            td.nombre AS defecto_nombre,
            SUM(dr.cantidad) AS total_defectos,
            (
                SELECT td_sub.nombre
                FROM defectos_reporte dr_sub
                JOIN tipos_defectos td_sub ON dr_sub.tipo_defecto_id = td_sub.id
                JOIN reportes r_sub ON dr_sub.reporte_id = r_sub.id
                WHERE dr_sub.soldador_id = s.id
                    AND r_sub.fecha_reporte BETWEEN ? AND ?
                GROUP BY dr_sub.tipo_defecto_id
                ORDER BY SUM(dr_sub.cantidad) DESC
                LIMIT 1
            ) AS defecto_principal,
            (
                SELECT SUM(dr_sub.cantidad)
                FROM defectos_reporte dr_sub
                JOIN reportes r_sub ON dr_sub.reporte_id = r_sub.id
                JOIN tipos_defectos td_max ON dr_sub.tipo_defecto_id = td_max.id
                WHERE dr_sub.soldador_id = s.id
                    AND r_sub.fecha_reporte BETWEEN ? AND ?
                    AND td_max.nombre = (
                        SELECT td_inner.nombre
                        FROM defectos_reporte dr_inner
                        JOIN tipos_defectos td_inner ON dr_inner.tipo_defecto_id = td_inner.id
                        JOIN reportes r_inner ON dr_inner.reporte_id = r_inner.id
                        WHERE dr_inner.soldador_id = s.id
                            AND r_inner.fecha_reporte BETWEEN ? AND ?
                        GROUP BY dr_inner.tipo_defecto_id
                        ORDER BY SUM(dr_inner.cantidad) DESC
                        LIMIT 1
                    )
            ) AS cantidad_defecto_principal
        FROM soldadores s
        JOIN defectos_reporte dr ON s.id = dr.soldador_id
        JOIN reportes r ON dr.reporte_id = r.id
        JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
        WHERE r.fecha_reporte BETWEEN ? AND ?
        GROUP BY s.id
        ORDER BY total_defectos DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssssssss", 
        $fecha_inicio_str, $fecha_fin_str, 
        $fecha_inicio_str, $fecha_fin_str, 
        $fecha_inicio_str, $fecha_fin_str, 
        $fecha_inicio_str, $fecha_fin_str
    );
    $stmt->execute();
    $result = $stmt->get_result();

    $soldadores_defectos = [];
    $total_defectos_semana = 0;

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $soldadores_defectos[] = $row;
            $total_defectos_semana += $row['total_defectos'];
        }
    }

    // Crear nuevo documento PDF
    $pdf = new FPDF('L', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Defectos por Soldador - Semana '.$semana);
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');

    // Agregar una pagina
    $pdf->AddPage();

    // Informacion del reporte
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(40, 5, 'Semana: ' . $semana, 0, 0, 'L');
    $pdf->Ln();
    $pdf->Cell(100, 5, 'Periodo: ' . $fecha_inicio->format('d/m/Y') . ' - ' . $fecha_fin->format('d/m/Y'), 0, 0, 'L');
    $pdf->Ln(10);

    // Cabecera personalizada
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'SISTEMA DE REGISTRO DE DEFECTOS', 0, 1, 'C');
    $pdf->Ln(5);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'GRAFICO FINAL POR SOLDADOR DEL MENOR AL MAYOR CANTIDAD DE DEFECTOS', 0, 1, 'C');
    $pdf->Ln(5);
    
    // Invertir el array para mostrar de menor a mayor
    $soldadores_grafica = array_reverse($soldadores_defectos);
    
    // Obtener el valor maximo para la escala
    $max_defectos = 0;
    foreach ($soldadores_grafica as $soldador) {
        if ($soldador['total_defectos'] > $max_defectos) {
            $max_defectos = $soldador['total_defectos'];
        }
    }
    
    // Establecer escala para las marcas del eje X
    $escala_max = ceil($max_defectos / 5) * 5; // Redondear hacia arriba al multiplo de 5 mas cercano
    if ($escala_max < 5) $escala_max = 5;
    
    // Dibujar escala del eje X
    $pdf->SetFont('Arial', '', 10);
    $x_inicio = 40;
    $ancho_grafico = 180;
    $y_inicio = 60;
    
    // Dibujar linea del eje X
    $pdf->SetDrawColor(0);
    $pdf->Line($x_inicio, $y_inicio - 5, $x_inicio + $ancho_grafico, $y_inicio - 5);
    
    // Dibujar marcas y numeros en el eje X
    for ($i = 0; $i <= $escala_max; $i++) {
        if ($i % ($escala_max / 5) == 0 || $i == $escala_max) {
            $x_pos = $x_inicio + ($i / $escala_max) * $ancho_grafico;
            $pdf->Line($x_pos, $y_inicio - 5, $x_pos, $y_inicio - 8);
            $pdf->SetXY($x_pos - 3, $y_inicio - 12);
            $pdf->Cell(6, 6, $i, 0, 0, 'C');
        }
    }
    
    // Dibujar barras para cada soldador
    $altura_barra = 15;
    $espacio = 10;
    $y_actual = $y_inicio;
    
    // Limitar la cantidad de soldadores a mostrar si hay demasiados
    $soldadores_a_mostrar = count($soldadores_grafica) > 15 ? 
                           array_slice($soldadores_grafica, 0, 15) : 
                           $soldadores_grafica;
    
    foreach ($soldadores_a_mostrar as $soldador) {
        // Nombre del soldador a la izquierda
        $pdf->SetFont('Arial', '', 10);
        $pdf->SetXY(10, $y_actual + $altura_barra / 2 - 3);
        $pdf->Cell(25, 6, substr($soldador['soldador_nombre'], 0, 12), 0, 0, 'R');
        
        // Valor numerico dentro de la barra
        $ancho = ($soldador['total_defectos'] / $escala_max) * $ancho_grafico;
        $pdf->SetFillColor(46, 204, 113); // Color verde
        $pdf->Rect($x_inicio, $y_actual, $ancho, $altura_barra, 'F');
        
        // Numero en la barra
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetTextColor(0);
        if ($ancho > 20) {
            // Si la barra es suficientemente ancha, ponemos el numero dentro
            $pdf->SetXY($x_inicio + $ancho - 10, $y_actual + $altura_barra / 2 - 3);
            $pdf->Cell(8, 6, $soldador['total_defectos'], 0, 0, 'C');
        } else {
            // Si la barra es corta, ponemos el numero fuera
            $pdf->SetXY($x_inicio + $ancho + 2, $y_actual + $altura_barra / 2 - 3);
            $pdf->Cell(8, 6, $soldador['total_defectos'], 0, 0, 'L');
        }
        
        $y_actual += $altura_barra + $espacio;
    }
    
    // Agregar pagina con la tabla
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'SISTEMA DE REGISTRO DE DEFECTOS', 0, 1, 'C');
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'REPORTE DE DEFECTOS POR SOLDADOR - SEMANA ' . $semana, 0, 1, 'C');
    $pdf->Ln(5);
    
    // Tabla con los datos
    if (count($soldadores_defectos) > 0) {
        // Encabezados
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(220, 220, 220);
        
        $pdf->Cell(10, 8, '#', 1, 0, 'C', 1);
        $pdf->Cell(65, 8, 'DEFECTO (+) ALTO', 1, 0, 'C', 1);
        $pdf->Cell(20, 8, 'CLAVE', 1, 0, 'C', 1);
        $pdf->Cell(100, 8, 'SOLDADORES', 1, 0, 'C', 1);
        $pdf->Cell(30, 8, 'T. DEFECTOs', 1, 1, 'C', 1);
        
        // Filas
        $pdf->SetFont('Arial', '', 9);
        $contador = 1;
        
        foreach ($soldadores_defectos as $soldador) {
            $pdf->Cell(10, 7, $contador++, 1, 0, 'C');
            $pdf->Cell(65, 7, $soldador['defecto_principal'], 1, 0, 'L');
            $pdf->Cell(20, 7, $soldador['clave_soldador'], 1, 0, 'C');
            $pdf->Cell(100, 7, $soldador['soldador_nombre'], 1, 0, 'L');
            $pdf->Cell(30, 7, $soldador['total_defectos'], 1, 1, 'R');
        }
        
        // Total
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(195, 8, 'TOTAL DE DEFECTOS EN LA SEMANA', 1, 0, 'R', 1);
        $pdf->Cell(30, 8, $total_defectos_semana, 1, 1, 'R', 1);
    } else {
        $pdf->SetFont('Arial', 'I', 12);
        $pdf->Cell(0, 10, 'No se encontraron datos para la semana seleccionada.', 0, 1, 'C');
    }
    
    // Generar el PDF
    $pdf->Output('Defectos_Soldador_Semana_'.$semana.'_'.$anio.'.pdf', 'I');
}
/**
 * Genera un PDF de un reporte individual
 */
function generarReporteIndividual($conn, $reporte_id) {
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
        echo "Reporte no encontrado.";
        exit;
    }

    $reporte = $result->fetch_assoc();

    // Obtener los defectos del reporte
    $query = "SELECT dr.id, dr.cantidad, dr.resuelto, dr.comentario,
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

    // Obtener el total de defectos
    $total_defectos = 0;
    $defectos_resueltos = 0;
    foreach ($defectos as $defecto) {
        $total_defectos += $defecto['cantidad'];
        if ($defecto['resuelto']) {
            $defectos_resueltos += $defecto['cantidad'];
        }
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Defectos #'.$reporte_id);
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE DE DEFECTOS #'.$reporte_id, 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informacion General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Crear tabla de informacion
    $pdf->Cell(60, 7, 'Fecha del Reporte:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, date('d/m/Y', strtotime($reporte['fecha_reporte'])), 1, 1, 'L');

    $pdf->Cell(60, 7, 'Cuadrilla:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $reporte['cuadrilla_nombre'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Inspector:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $reporte['inspector_nombre'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Total de Defectos:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $total_defectos, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Defectos Resueltos:', 1, 0, 'L', 1);
    $porcentaje = $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0;
    $pdf->Cell(120, 7, $defectos_resueltos . ' (' . $porcentaje . '%)', 1, 1, 'L');

    $pdf->Ln(5);

    // Comentarios si existen
    if (!empty($reporte['comentarios'])) {
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 10, 'Comentarios', 0, 1, 'L');
        
        $pdf->SetFont('Arial', '', 10);
        $pdf->MultiCellBorder(0, 7, $reporte['comentarios'], 1, 'L');
        
        $pdf->Ln(5);
    }

    // Firma si existe
  // Firma si existe
if (!empty($reporte['firma_digital'])) {
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Firma del Supervisor', 0, 1, 'L');
    
    // Crear archivo temporal para la firma
    $img_data = str_replace('data:image/png;base64,', '', $reporte['firma_digital']);
    $img_data = str_replace(' ', '+', $img_data);
    $img_data = base64_decode($img_data);
    
    $temp_file = tempnam(sys_get_temp_dir(), 'signature') . '.png';
    file_put_contents($temp_file, $img_data);
    
    // Agregar la imagen de la firma con coordenadas especificas
    $pdf->Image($temp_file, 10, $pdf->GetY(), 60, 30);
    
    // Eliminar el archivo temporal
    unlink($temp_file);
    
    $pdf->Ln(35);
}

    // Lista de defectos
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Defectos Registrados', 0, 1, 'L');

    if (count($defectos) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(25, 7, 'Ficha', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Orden Trabajo', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
        $pdf->Cell(15, 7, 'Cantidad', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Estado', 1, 0, 'C', 1);
        $pdf->Cell(55, 7, 'Comentario', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 8);
        $fill = false;
        
        foreach ($defectos as $defecto) {
            // Verificar si necesitamos una nueva pagina para esta fila
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                
                // Repetir encabezados
                $pdf->SetFont('Arial', 'B', 9);
                $pdf->SetFillColor(230, 230, 230);
                
                $pdf->Cell(25, 7, 'Ficha', 1, 0, 'C', 1);
                $pdf->Cell(30, 7, 'Orden Trabajo', 1, 0, 'C', 1);
                $pdf->Cell(45, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
                $pdf->Cell(15, 7, 'Cantidad', 1, 0, 'C', 1);
                $pdf->Cell(20, 7, 'Estado', 1, 0, 'C', 1);
                $pdf->Cell(55, 7, 'Comentario', 1, 1, 'C', 1);
                
                $pdf->SetFont('Arial', '', 8);
            }
            
            $estado = $defecto['resuelto'] ? 'Resuelto' : 'Pendiente';
            
            $pdf->Cell(25, 7, $defecto['soldador_ficha'], 1, 0, 'C', $fill);
            $pdf->Cell(30, 7, $defecto['numero_ot'], 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $defecto['tipo_defecto'], 1, 0, 'L', $fill);
            $pdf->Cell(15, 7, $defecto['cantidad'], 1, 0, 'C', $fill);
            $pdf->Cell(20, 7, $estado, 1, 0, 'C', $fill);
            
            // Comentario con manejo de texto largo
            $comentario = empty($defecto['comentario']) ? '-' : $defecto['comentario'];
            
            $pdf->Cell(55, 7, $comentario, 1, 1, 'L', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay defectos registrados en este reporte.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_Defectos_'.$reporte_id.'.pdf', 'I');
}
/**
 * Genera un PDF con el reporte por soldador
 */
function generarReportePorSoldador($conn, $soldador_id, $params) {
    // Obtener la semana actual si no se especifica
    $semana = isset($params['semana']) ? (int)$params['semana'] : date('W');
    $anio = isset($params['anio']) ? (int)$params['anio'] : date('Y');

    // Calcular fechas de inicio y fin de la semana seleccionada
    $fecha_inicio = new DateTime();
    $fecha_inicio->setISODate($anio, $semana, 1); // 1 = lunes
    $fecha_fin = clone $fecha_inicio;
    $fecha_fin->modify('+6 days'); // +6 dias = domingo

    $fecha_inicio_str = $fecha_inicio->format('Y-m-d');
    $fecha_fin_str = $fecha_fin->format('Y-m-d');

    // Obtener datos del soldador
    $query = "SELECT ficha, clave_soldador, nombre FROM soldadores WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $soldador_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo "Soldador no encontrado.";
        exit;
    }
    
    $soldador = $result->fetch_assoc();

    // Obtener defectos por tipo para el soldador en la semana seleccionada
    $query = "SELECT td.id, td.nombre AS tipo_defecto, 
                     SUM(dr.cantidad) AS total,
                     SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS resueltos
              FROM defectos_reporte dr
              JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.soldador_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY td.id, td.nombre
              ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $defectos = [];
    $total_defectos = 0;
    $defectos_resueltos = 0;
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $defectos[] = $row;
            $total_defectos += $row['total'];
            $defectos_resueltos += $row['resueltos'];
        }
    }

    // Determinar el defecto mas y menos comun
    $defecto_mas_comun = null;
    $defecto_menos_comun = null;
    
    if (count($defectos) > 0) {
        $defecto_mas_comun = $defectos[0];
        $defecto_menos_comun = $defectos[count($defectos) - 1];
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Defectos por Soldador');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE DE DEFECTOS POR SOLDADOR', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informacion General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Crear tabla de informacion
    $pdf->Cell(60, 7, 'Soldador:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $soldador['ficha'] . ' - ' . $soldador['clave_soldador'] . ' - ' . $soldador['nombre'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Periodo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $fecha_inicio->format('d/m/Y') . ' al ' . $fecha_fin->format('d/m/Y') . ' (Semana ' . $semana . ' del ' . $anio . ')', 1, 1, 'L');

    $pdf->Cell(60, 7, 'Total de Defectos:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $total_defectos, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Defectos Resueltos:', 1, 0, 'L', 1);
    $porcentaje = $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0;
    $pdf->Cell(120, 7, $defectos_resueltos . ' (' . $porcentaje . '%)', 1, 1, 'L');

    if ($defecto_mas_comun) {
        $pdf->Cell(60, 7, 'Defecto mas comun:', 1, 0, 'L', 1);
        $pdf->Cell(120, 7, $defecto_mas_comun['tipo_defecto'] . ' (' . $defecto_mas_comun['total'] . ')', 1, 1, 'L');
    }

    if ($defecto_menos_comun) {
        $pdf->Cell(60, 7, 'Defecto menos comun:', 1, 0, 'L', 1);
        $pdf->Cell(120, 7, $defecto_menos_comun['tipo_defecto'] . ' (' . $defecto_menos_comun['total'] . ')', 1, 1, 'L');
    }

    $pdf->Ln(5);

    // Lista de defectos
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Detalle de Defectos', 0, 1, 'L');

    if (count($defectos) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(60, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Pendientes', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos as $defecto) {
            $pendientes = $defecto['total'] - $defecto['resueltos'];
            $porcentaje = $total_defectos > 0 ? round(($defecto['total'] / $total_defectos) * 100, 2) : 0;
            
            $pdf->Cell(60, 7, $defecto['tipo_defecto'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $defecto['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $defecto['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $pendientes, 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay defectos registrados para este soldador en el periodo seleccionado.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_Soldador_'.$soldador['ficha'].'_Semana_'.$semana.'.pdf', 'I');
}

/**
 * Genera un PDF con el reporte mensual de un soldador
 */
function generarReporteMensual($conn, $soldador_id, $params) {
    // Obtener el mes y año si no se especifican
    $mes = isset($params['mes']) ? (int)$params['mes'] : date('n');
    $anio = isset($params['anio']) ? (int)$params['anio'] : date('Y');

    // Calcular fechas de inicio y fin del mes seleccionado
    $fecha_inicio = new DateTime("$anio-$mes-01");
    $fecha_fin = clone $fecha_inicio;
    $fecha_fin->modify('last day of this month');

    $fecha_inicio_str = $fecha_inicio->format('Y-m-d');
    $fecha_fin_str = $fecha_fin->format('Y-m-d');

    // Obtener datos del soldador
    $query = "SELECT ficha, clave_soldador, nombre FROM soldadores WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $soldador_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo "Soldador no encontrado.";
        exit;
    }
    
    $soldador = $result->fetch_assoc();

    // Obtener defectos agrupados por semana para el soldador en el mes seleccionado
    $query = "SELECT 
                WEEK(r.fecha_reporte) as semana,
                DATE_FORMAT(
                  STR_TO_DATE(CONCAT(YEAR(r.fecha_reporte), ' ', WEEK(r.fecha_reporte), ' ', 1), '%X %V %w'), 
                  '%d/%m/%Y'
                ) as inicio_semana,
                DATE_FORMAT(
                  DATE_ADD(
                    STR_TO_DATE(CONCAT(YEAR(r.fecha_reporte), ' ', WEEK(r.fecha_reporte), ' ', 1), '%X %V %w'),
                    INTERVAL 6 DAY
                  ),
                  '%d/%m/%Y'
                ) as fin_semana,
                SUM(dr.cantidad) AS total,
                SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS resueltos
              FROM defectos_reporte dr
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.soldador_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY WEEK(r.fecha_reporte)
              ORDER BY WEEK(r.fecha_reporte)";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result_semanas = $stmt->get_result();
    
    $defectos_semana = [];
    $total_mensual = 0;
    $resueltos_mensual = 0;
    
    if ($result_semanas) {
        while ($row = $result_semanas->fetch_assoc()) {
            $defectos_semana[] = $row;
            $total_mensual += $row['total'];
            $resueltos_mensual += $row['resueltos'];
        }
    }

    // Obtener defectos por tipo para el soldador en el mes seleccionado
    $query = "SELECT td.id, td.nombre AS tipo_defecto, 
                     SUM(dr.cantidad) AS total,
                     SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS resueltos
              FROM defectos_reporte dr
              JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.soldador_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY td.id, td.nombre
              ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result_tipos = $stmt->get_result();
    
    $defectos_tipo = [];
    
    if ($result_tipos) {
        while ($row = $result_tipos->fetch_assoc()) {
            $defectos_tipo[] = $row;
        }
    }

    // Obtener ordenes de trabajo del soldador en el mes
    $query = "SELECT ot.id, ot.numero_ot, ot.nombre_equipo,
                     SUM(dr.cantidad) AS total_defectos,
                     SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS defectos_resueltos
              FROM defectos_reporte dr
              JOIN ordenes_trabajo ot ON dr.orden_trabajo_id = ot.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.soldador_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY ot.id, ot.numero_ot, ot.nombre_equipo
              ORDER BY total_defectos DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $soldador_id, $fecha_inicio_str, $fecha_fin_str);
    $stmt->execute();
    $result_ot = $stmt->get_result();
    
    $ordenes_trabajo = [];
    
    if ($result_ot) {
        while ($row = $result_ot->fetch_assoc()) {
            $ordenes_trabajo[] = $row;
        }
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte Mensual de Soldador');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE MENSUAL DE SOLDADOR', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informacion General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Nombres de meses en español
    $meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];

    // Crear tabla de informacion
    $pdf->Cell(60, 7, 'Soldador:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $soldador['ficha'] . ' - ' . $soldador['clave_soldador'] . ' - ' . $soldador['nombre'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Periodo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $meses[$mes] . ' ' . $anio, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Total de Defectos:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $total_mensual, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Defectos Resueltos:', 1, 0, 'L', 1);
    $porcentaje = $total_mensual > 0 ? round(($resueltos_mensual / $total_mensual) * 100, 1) : 0;
    $pdf->Cell(120, 7, $resueltos_mensual . ' (' . $porcentaje . '%)', 1, 1, 'L');

    $pdf->Ln(5);

    // Resumen por semana
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Resumen por Semana', 0, 1, 'L');

    if (count($defectos_semana) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(20, 7, 'Semana', 1, 0, 'C', 1);
        $pdf->Cell(70, 7, 'Periodo', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(40, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos_semana as $semana) {
            $porcentaje_semana = $semana['total'] > 0 ? round(($semana['resueltos'] / $semana['total']) * 100, 2) : 0;
            
            $pdf->Cell(20, 7, $semana['semana'], 1, 0, 'C', $fill);
            $pdf->Cell(70, 7, $semana['inicio_semana'] . ' - ' . $semana['fin_semana'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $semana['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $semana['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(40, 7, $porcentaje_semana . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay defectos registrados para este soldador en el mes seleccionado.', 0, 1, 'C');
    }

    $pdf->Ln(5);

    // Detalle por tipo de defecto
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Detalle por Tipo de Defecto', 0, 1, 'L');

    if (count($defectos_tipo) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(60, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Pendientes', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos_tipo as $defecto) {
            $pendientes = $defecto['total'] - $defecto['resueltos'];
            $porcentaje = $total_mensual > 0 ? round(($defecto['total'] / $total_mensual) * 100, 1) : 0;
            
            $pdf->Cell(60, 7, $defecto['tipo_defecto'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $defecto['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $defecto['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $pendientes, 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    }

    // Nueva pagina para ordenes de trabajo
    $pdf->AddPage();
    
    // ordenes de trabajo
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'ordenes de Trabajo', 0, 1, 'L');

    if (count($ordenes_trabajo) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(30, 7, 'OT', 1, 0, 'C', 1);
        $pdf->Cell(70, 7, 'Equipo', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Defectos', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($ordenes_trabajo as $ot) {
            $porcentaje = $ot['total_defectos'] > 0 ? round(($ot['defectos_resueltos'] / $ot['total_defectos']) * 100, 1) : 0;
            
            $pdf->Cell(30, 7, $ot['numero_ot'], 1, 0, 'C', $fill);
            $pdf->Cell(70, 7, $ot['nombre_equipo'], 1, 0, 'L', $fill);
            $pdf->Cell(30, 7, $ot['total_defectos'], 1, 0, 'C', $fill);
            $pdf->Cell(30, 7, $ot['defectos_resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(30, 7, $porcentaje . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay ordenes de trabajo para este soldador en el mes seleccionado.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_Mensual_Soldador_'.$soldador['ficha'].'_'.$meses[$mes].'_'.$anio.'.pdf', 'I');
}

/**
 * Genera un PDF con el reporte por orden de trabajo
 */
function generarReportePorOT($conn, $orden_trabajo_id, $params) {
    // Obtener el periodo si se especifica
    $fecha_inicio = isset($params['fecha_inicio']) ? $params['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
    $fecha_fin = isset($params['fecha_fin']) ? $params['fecha_fin'] : date('Y-m-d');

    // Obtener datos de la orden de trabajo
    $query = "SELECT id, numero_ot, nombre_equipo FROM ordenes_trabajo WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $orden_trabajo_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo "Orden de trabajo no encontrada.";
        exit;
    }
    
    $orden_trabajo = $result->fetch_assoc();
    $defectos_por_soldador = [];
    $defectos_por_tipo = [];
    $total_defectos = 0;
    $defectos_resueltos = 0;
    $defecto_mas_comun = null;

    // Consultar defectos por soldador
    $query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre,
                    SUM(dr.cantidad) as total,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) as resueltos,
                    COUNT(DISTINCT r.id) as total_reportes
             FROM defectos_reporte dr
             JOIN soldadores s ON dr.soldador_id = s.id
             JOIN reportes r ON dr.reporte_id = r.id
             WHERE dr.orden_trabajo_id = ? 
                   AND r.fecha_reporte BETWEEN ? AND ?
             GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
             ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $defectos_por_soldador[] = $row;
            $total_defectos += $row['total'];
            $defectos_resueltos += $row['resueltos'];
        }
    }
    
    // Consultar defectos por tipo
    $query = "SELECT td.id, td.nombre, 
                    SUM(dr.cantidad) as total,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) as resueltos
             FROM defectos_reporte dr
             JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
             JOIN reportes r ON dr.reporte_id = r.id
             WHERE dr.orden_trabajo_id = ?
                   AND r.fecha_reporte BETWEEN ? AND ?
             GROUP BY td.id, td.nombre
             ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $defectos_por_tipo[] = $row;
        }
        
        // Determinar el defecto mas comun
        if (count($defectos_por_tipo) > 0) {
            $defecto_mas_comun = $defectos_por_tipo[0];
        }
    }
    
    // Obtener los reportes que incluyen esta OT
    $query = "SELECT DISTINCT r.id, r.fecha_reporte, c.nombre as cuadrilla_nombre
              FROM defectos_reporte dr
              JOIN reportes r ON dr.reporte_id = r.id
              JOIN cuadrillas c ON r.cuadrilla_id = c.id
              WHERE dr.orden_trabajo_id = ?
                    AND r.fecha_reporte BETWEEN ? AND ?
              ORDER BY r.fecha_reporte DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $reportes = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $reportes[] = $row;
        }
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Orden de Trabajo');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE DE ORDEN DE TRABAJO', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informacion General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Crear tabla de informacion
    $pdf->Cell(60, 7, 'Orden de Trabajo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $orden_trabajo['numero_ot'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Equipo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $orden_trabajo['nombre_equipo'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Periodo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, date('d/m/Y', strtotime($fecha_inicio)) . ' al ' . date('d/m/Y', strtotime($fecha_fin)), 1, 1, 'L');

    $pdf->Cell(60, 7, 'Total de Defectos:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $total_defectos, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Defectos Resueltos:', 1, 0, 'L', 1);
    $porcentaje = $total_defectos > 0 ? round(($defectos_resueltos / $total_defectos) * 100, 1) : 0;
    $pdf->Cell(120, 7, $defectos_resueltos . ' (' . $porcentaje . '%)', 1, 1, 'L');

    // Descripcion de la OT si existe
    if (!empty($orden_trabajo['descripcion'])) {
        $pdf->Cell(60, 7, 'Descripcion:', 1, 0, 'L', 1);
        $pdf->Cell(120, 7, $orden_trabajo['descripcion'], 1, 1, 'L');
    }

    $pdf->Ln(5);

    // Defectos por soldador
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Defectos por Soldador', 0, 1, 'L');

    if (count($defectos_por_soldador) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(25, 7, 'Ficha', 1, 0, 'C', 1);
        $pdf->Cell(60, 7, 'Nombre', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos_por_soldador as $soldador) {
            $porcentaje_soldador = $soldador['total'] > 0 ? 
                round(($soldador['resueltos'] / $soldador['total']) * 100, 1) : 0;
            
            $pdf->Cell(25, 7, $soldador['ficha'], 1, 0, 'C', $fill);
            $pdf->Cell(60, 7, $soldador['nombre'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $soldador['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $soldador['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje_soldador . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay defectos registrados para esta orden de trabajo en el periodo seleccionado.', 0, 1, 'C');
    }

    $pdf->Ln(5);

    // Defectos por tipo
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Defectos por Tipo', 0, 1, 'L');

    if (count($defectos_por_tipo) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(60, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Pendientes', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos_por_tipo as $defecto) {
            $pendientes = $defecto['total'] - $defecto['resueltos'];
            $porcentaje = $total_defectos > 0 ? round(($defecto['total'] / $total_defectos) * 100, 1) : 0;
            
            $pdf->Cell(60, 7, $defecto['nombre'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $defecto['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $defecto['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $pendientes, 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    }

    // Nueva pagina para la lista de reportes
    $pdf->AddPage();
    
    // Lista de reportes
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Reportes donde aparece esta Orden de Trabajo', 0, 1, 'L');

    if (count($reportes) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(20, 7, 'ID', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Fecha', 1, 0, 'C', 1);
        $pdf->Cell(130, 7, 'Cuadrilla', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($reportes as $reporte) {
            $pdf->Cell(20, 7, $reporte['id'], 1, 0, 'C', $fill);
            $pdf->Cell(30, 7, date('d/m/Y', strtotime($reporte['fecha_reporte'])), 1, 0, 'C', $fill);
            $pdf->Cell(130, 7, $reporte['cuadrilla_nombre'], 1, 1, 'L', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay reportes asociados a esta orden de trabajo en el periodo seleccionado.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_OT_'.$orden_trabajo['numero_ot'].'.pdf', 'I');
}    // Obtener el periodo si se especifica
    $fecha_inicio = isset($params['fecha_inicio']) ? $params['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
    $fecha_fin = isset($params['fecha_fin']) ? $params['fecha_fin'] : date('Y-m-d');

    // Obtener datos de la orden de trabajo
    $query = "SELECT id, numero_ot, nombre_equipo, descripcion FROM ordenes_trabajo WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $orden_trabajo_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo "Orden de trabajo no encontrada.";
        exit;
    }
    
    $orden_trabajo = $result->fetch_assoc();

    // Obtener defectos por soldador para esta orden de trabajo
    $query = "SELECT s.id, s.ficha, s.clave_soldador, s.nombre,
                     SUM(dr.cantidad) AS total_defectos,
                     SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS defectos_resueltos
              FROM defectos_reporte dr
              JOIN soldadores s ON dr.soldador_id = s.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.orden_trabajo_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY s.id, s.ficha, s.clave_soldador, s.nombre
              ORDER BY total_defectos DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result_soldadores = $stmt->get_result();
    
    $soldadores = [];
    $total_defectos = 0;
    $total_resueltos = 0;
    
    if ($result_soldadores) {
        while ($row = $result_soldadores->fetch_assoc()) {
            $soldadores[] = $row;
            $total_defectos += $row['total_defectos'];
            $total_resueltos += $row['defectos_resueltos'];
        }
    }

    // Obtener defectos por tipo para esta orden de trabajo
    $query = "SELECT td.id, td.nombre AS tipo_defecto, 
                     SUM(dr.cantidad) AS total,
                     SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS resueltos
              FROM defectos_reporte dr
              JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE dr.orden_trabajo_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              GROUP BY td.id, td.nombre
              ORDER BY total DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result_tipos = $stmt->get_result();
    
    $defectos_tipo = [];
    
    if ($result_tipos) {
        while ($row = $result_tipos->fetch_assoc()) {
            $defectos_tipo[] = $row;
        }
    }

    // Obtener reportes donde se ha registrado esta OT
    $query = "SELECT DISTINCT r.id, r.fecha_reporte, u.nombre AS inspector_nombre, c.nombre AS cuadrilla_nombre
              FROM reportes r
              JOIN defectos_reporte dr ON dr.reporte_id = r.id
              JOIN usuarios u ON r.inspector_id = u.id
              JOIN cuadrillas c ON r.cuadrilla_id = c.id
              WHERE dr.orden_trabajo_id = ? 
                    AND r.fecha_reporte BETWEEN ? AND ?
              ORDER BY r.fecha_reporte DESC";
    
    $stmt = $conn->prepare($query);
$stmt = $conn->prepare($query);
    $stmt->bind_param("iss", $orden_trabajo_id, $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result_reportes = $stmt->get_result();
    
    $reportes = [];
    
    if ($result_reportes) {
        while ($row = $result_reportes->fetch_assoc()) {
            $reportes[] = $row;
        }
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Orden de Trabajo');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE DE ORDEN DE TRABAJO', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informacion General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Crear tabla de informacion
    $pdf->Cell(60, 7, 'Orden de Trabajo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $orden_trabajo['numero_ot'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Equipo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $orden_trabajo['nombre_equipo'], 1, 1, 'L');

    $pdf->Cell(60, 7, 'Periodo:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, date('d/m/Y', strtotime($fecha_inicio)) . ' al ' . date('d/m/Y', strtotime($fecha_fin)), 1, 1, 'L');

    $pdf->Cell(60, 7, 'Total de Defectos:', 1, 0, 'L', 1);
    $pdf->Cell(120, 7, $total_defectos, 1, 1, 'L');

    $pdf->Cell(60, 7, 'Defectos Resueltos:', 1, 0, 'L', 1);
    $porcentaje = $total_defectos > 0 ? round(($total_resueltos / $total_defectos) * 100, 1) : 0;
    $pdf->Cell(120, 7, $total_resueltos . ' (' . $porcentaje . '%)', 1, 1, 'L');

    // Descripcion de la OT si existe
    if (!empty($orden_trabajo['descripcion'])) {
        $pdf->Cell(60, 7, 'Descripcion:', 1, 0, 'L', 1);
        $pdf->Cell(120, 7, $orden_trabajo['descripcion'], 1, 1, 'L');
    }

    $pdf->Ln(5);

    // Defectos por soldador
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Defectos por Soldador', 0, 1, 'L');

    if (count($soldadores) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(25, 7, 'Ficha', 1, 0, 'C', 1);
        $pdf->Cell(60, 7, 'Nombre', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($soldadores as $soldador) {
            $porcentaje_soldador = $soldador['total_defectos'] > 0 ? 
                round(($soldador['defectos_resueltos'] / $soldador['total_defectos']) * 100, 1) : 0;
            
            $pdf->Cell(25, 7, $soldador['ficha'], 1, 0, 'C', $fill);
            $pdf->Cell(60, 7, $soldador['nombre'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $soldador['total_defectos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $soldador['defectos_resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje_soldador . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay defectos registrados para esta orden de trabajo en el periodo seleccionado.', 0, 1, 'C');
    }

    $pdf->Ln(5);

    // Defectos por tipo
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Defectos por Tipo', 0, 1, 'L');

    if (count($defectos_tipo) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(60, 7, 'Tipo de Defecto', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Pendientes', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Porcentaje', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($defectos_tipo as $defecto) {
            $pendientes = $defecto['total'] - $defecto['resueltos'];
            $porcentaje = $total_defectos > 0 ? round(($defecto['total'] / $total_defectos) * 100, 1) : 0;
            
            $pdf->Cell(60, 7, $defecto['tipo_defecto'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $defecto['total'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $defecto['resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $pendientes, 1, 0, 'C', $fill);
            $pdf->Cell(45, 7, $porcentaje . '%', 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    }

    // Nueva pagina para la lista de reportes
    $pdf->AddPage();
    
    // Lista de reportes
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Reportes donde aparece esta Orden de Trabajo', 0, 1, 'L');

    if (count($reportes) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(20, 7, 'ID', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Fecha', 1, 0, 'C', 1);
        $pdf->Cell(70, 7, 'Inspector', 1, 0, 'C', 1);
        $pdf->Cell(60, 7, 'Cuadrilla', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        
        foreach ($reportes as $reporte) {
            $pdf->Cell(20, 7, $reporte['id'], 1, 0, 'C', $fill);
            $pdf->Cell(30, 7, date('d/m/Y', strtotime($reporte['fecha_reporte'])), 1, 0, 'C', $fill);
            $pdf->Cell(70, 7, $reporte['inspector_nombre'], 1, 0, 'L', $fill);
            $pdf->Cell(60, 7, $reporte['cuadrilla_nombre'], 1, 1, 'L', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay reportes asociados a esta orden de trabajo en el periodo seleccionado.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_OT_'.$orden_trabajo['numero_ot'].'.pdf', 'I');


/**
 * Genera un PDF con el reporte de soldadores evaluados
 */
function generarReporteEvaluados($conn, $params) {
    // Obtener el periodo si se especifica
    $fecha_inicio = isset($params['fecha_inicio']) ? $params['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
    $fecha_fin = isset($params['fecha_fin']) ? $params['fecha_fin'] : date('Y-m-d');

    // Obtener todos los soldadores que han sido evaluados en el periodo
    $query = "SELECT DISTINCT s.id, s.ficha, s.clave_soldador, s.nombre
              FROM soldadores s
              JOIN defectos_reporte dr ON dr.soldador_id = s.id
              JOIN reportes r ON dr.reporte_id = r.id
              WHERE r.fecha_reporte BETWEEN ? AND ?
              ORDER BY s.nombre";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $soldadores = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $soldadores[] = $row;
        }
    }

    // Para cada soldador, obtener estadisticas
    foreach ($soldadores as &$soldador) {
        // Total de defectos
        $query = "SELECT 
                    SUM(dr.cantidad) AS total_defectos,
                    SUM(CASE WHEN dr.resuelto = 1 THEN dr.cantidad ELSE 0 END) AS defectos_resueltos,
                    COUNT(DISTINCT r.id) AS total_reportes,
                    COUNT(DISTINCT dr.orden_trabajo_id) AS total_ot
                  FROM defectos_reporte dr
                  JOIN reportes r ON dr.reporte_id = r.id
                  WHERE dr.soldador_id = ? 
                        AND r.fecha_reporte BETWEEN ? AND ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iss", $soldador['id'], $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $row = $result->fetch_assoc()) {
            $soldador['total_defectos'] = $row['total_defectos'] ?: 0;
            $soldador['defectos_resueltos'] = $row['defectos_resueltos'] ?: 0;
            $soldador['total_reportes'] = $row['total_reportes'] ?: 0;
            $soldador['total_ot'] = $row['total_ot'] ?: 0;
        }
        
        // Tipo de defecto mas comun
        $query = "SELECT td.nombre AS tipo_defecto, SUM(dr.cantidad) AS total
                  FROM defectos_reporte dr
                  JOIN tipos_defectos td ON dr.tipo_defecto_id = td.id
                  JOIN reportes r ON dr.reporte_id = r.id
                  WHERE dr.soldador_id = ? 
                        AND r.fecha_reporte BETWEEN ? AND ?
                  GROUP BY td.id, td.nombre
                  ORDER BY total DESC
                  LIMIT 1";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iss", $soldador['id'], $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $row = $result->fetch_assoc()) {
            $soldador['defecto_comun'] = $row['tipo_defecto'];
            $soldador['total_defecto_comun'] = $row['total'];
        } else {
            $soldador['defecto_comun'] = "N/A";
            $soldador['total_defecto_comun'] = 0;
        }
    }

    // Crear nuevo documento PDF
    $pdf = new MYPDF('L', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte de Soldadores Evaluados');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE DE SOLDADORES EVALUADOS', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion del periodo
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Periodo: ' . date('d/m/Y', strtotime($fecha_inicio)) . ' al ' . date('d/m/Y', strtotime($fecha_fin)), 0, 1, 'C');
    
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Total de Soldadores Evaluados: ' . count($soldadores), 0, 1, 'L');
    $pdf->Ln(5);

    // Lista de soldadores
    if (count($soldadores) > 0) {
        // Encabezados de la tabla
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        
        $pdf->Cell(20, 7, 'Ficha', 1, 0, 'C', 1);
        $pdf->Cell(50, 7, 'Nombre', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Total Def.', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Resueltos', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, '% Res.', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Reportes', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'OTs', 1, 0, 'C', 1);
        $pdf->Cell(60, 7, 'Defecto mas comun', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Cantidad', 1, 1, 'C', 1);
        
        // Contenido de la tabla
        $pdf->SetFont('Arial', '', 8);
        $fill = false;
        
        foreach ($soldadores as $soldador) {
            $porcentaje = $soldador['total_defectos'] > 0 ? 
                round(($soldador['defectos_resueltos'] / $soldador['total_defectos']) * 100, 1) : 0;
            
            $pdf->Cell(20, 7, $soldador['ficha'], 1, 0, 'C', $fill);
            $pdf->Cell(50, 7, $soldador['nombre'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $soldador['total_defectos'], 1, 0, 'C', $fill);
            $pdf->Cell(25, 7, $soldador['defectos_resueltos'], 1, 0, 'C', $fill);
            $pdf->Cell(20, 7, $porcentaje . '%', 1, 0, 'C', $fill);
            $pdf->Cell(20, 7, $soldador['total_reportes'], 1, 0, 'C', $fill);
            $pdf->Cell(20, 7, $soldador['total_ot'], 1, 0, 'C', $fill);
            $pdf->Cell(60, 7, $soldador['defecto_comun'], 1, 0, 'L', $fill);
            $pdf->Cell(25, 7, $soldador['total_defecto_comun'], 1, 1, 'C', $fill);
            
            $fill = !$fill;
        }
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No hay soldadores evaluados en el periodo seleccionado.', 0, 1, 'C');
    }

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_Soldadores_Evaluados_'.date('Y-m-d').'.pdf', 'I');
}

/**
 * Genera un PDF con el reporte general
 */
function generarReporteGeneral($conn, $params) {
    // Obtener el periodo si se especifica
    $fecha_inicio = isset($params['fecha_inicio']) ? $params['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
    $fecha_fin = isset($params['fecha_fin']) ? $params['fecha_fin'] : date('Y-m-d');

    // Crear nuevo documento PDF
    $pdf = new MYPDF('P', 'mm', 'A4');

    // Establecer informacion del documento
    $pdf->SetTitle('Reporte General de Defectos');
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de paginas
    $pdf->AliasNbPages();

    // Establecer margenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una pagina
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Titulo del reporte
    $pdf->Cell(0, 10, 'REPORTE GENERAL DE DEFECTOS', 0, 1, 'C');
    $pdf->Ln(5);

    // Informacion del periodo
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Periodo: ' . date('d/m/Y', strtotime($fecha_inicio)) . ' al ' . date('d/m/Y', strtotime($fecha_fin)), 0, 1, 'C');
    $pdf->Ln(5);

    // Mensaje de implementacion
    $pdf->SetFont('Arial', 'I', 12);
    $pdf->Cell(0, 10, 'Esta funcion no esta implementada completamente.', 0, 1, 'C');

    // Pie del reporte
    $pdf->SetY(-40);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 10, 'Este reporte es generado automaticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_General_'.date('Y-m-d').'.pdf', 'I');
}