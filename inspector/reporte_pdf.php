<?php

session_start();

// Verificar si está autorizado
if (!isset($_SESSION['calidad_autorizado']) || $_SESSION['calidad_autorizado'] !== true) {
    header('Location: ../index.php');
    exit;
}

// Incluir archivo de configuración
require_once '../config/config.php';

// Incluir la librería FPDF
require_once('../vendor/setasign/fpdf/fpdf.php');

// Extender la clase FPDF para personalizar encabezados y pies de página
class MYPDF extends FPDF {
    // Encabezado de página
    public function Header() {
        // Logo
        $image_file = '../../assets/img/logo.png';
        if (file_exists($image_file)) {
            $this->Image($image_file, 10, 10, 30);
        }
        
        // Establecer fuente
        $this->SetFont('Arial', 'B', 14);
        
        // Título
        $this->Cell(0, 15, 'SISTEMA DE REGISTRO DE DEFECTOS', 0, 1, 'C');
        
        // Línea
        $this->Line(10, 25, $this->GetPageWidth() - 10, 25);
    }

    // Pie de página
    public function Footer() {
        // Posición a 15 mm desde abajo
        $this->SetY(-15);
        
        // Establecer fuente
        $this->SetFont('Arial', 'I', 8);
        
        // Número de página
        $this->Cell(0, 10, 'Página '.$this->PageNo().'/{nb}', 0, 0, 'C');
        
        // Fecha de generación
        $this->Cell(0, 10, 'Generado el: '.date('d/m/Y H:i'), 0, 0, 'R');
    }
    
    // Función para agregar una celda con texto multilínea
    public function MultiCellBorder($w, $h, $txt, $border=0, $align='J', $fill=false) {
        $this->MultiCell($w, $h, $txt, $border, $align, $fill);
    }
    
    // Obtener ancho de página
    public function GetPageWidth() {
        return $this->w - $this->lMargin - $this->rMargin;
    }
}

// Conectar a la base de datos
$conn = conectarDB();

// Tipo de reporte
$tipo_reporte = isset($_GET['tipo']) ? $_GET['tipo'] : 'individual';

// Reporte individual de un reporte específico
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
else {
    echo "Tipo de reporte no válido o parámetros insuficientes.";
    exit;
}

// Cerrar la conexión
$conn->close();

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

    // Establecer información del documento
    $pdf->SetTitle('Reporte de Defectos #'.$reporte_id);
    $pdf->SetAuthor('Empresa');
    $pdf->SetCreator('Sistema de Registro de Defectos');
    
    // Agregar conteo de páginas
    $pdf->AliasNbPages();

    // Establecer márgenes
    $pdf->SetMargins(10, 30, 10);
    $pdf->SetAutoPageBreak(true, 25);

    // Agregar una página
    $pdf->AddPage();

    // Establecer fuente
    $pdf->SetFont('Arial', 'B', 16);

    // Título del reporte
    $pdf->Cell(0, 10, 'REPORTE DE DEFECTOS #'.$reporte_id, 0, 1, 'C');
    $pdf->Ln(5);

    // Información general
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Información General', 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->SetFillColor(240, 240, 240);

    // Crear tabla de información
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
    
    // Agregar la imagen de la firma con coordenadas específicas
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
            // Verificar si necesitamos una nueva página para esta fila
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
    $pdf->Cell(0, 10, 'Este reporte es generado automáticamente por el Sistema de Registro de Defectos.', 0, 1, 'C');
    $pdf->Cell(0, 10, 'Para cualquier consulta, contacte al departamento de Calidad.', 0, 1, 'C');

    // Generar el PDF
    $pdf->Output('Reporte_Defectos_'.$reporte_id.'.pdf', 'I');
}

// Las otras funciones de reportes (generarReportePorSoldador, generarReporteMensual, etc.)
// necesitarían cambios similares para adaptarse a FPDF