/**
 * Scripts globales para el Sistema de Registro de Defectos
 */

// Configuración de AJAX para CSRF Token (si se implementa seguridad con tokens)
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
});

// Función para formatear números con separadores de miles
function formatearNumero(numero) {
    return numero.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Función para formatear fechas
function formatearFecha(fecha) {
    const opciones = { 
        year: 'numeric', 
        month: '2-digit', 
        day: '2-digit' 
    };
    
    return new Date(fecha).toLocaleDateString('es-MX', opciones);
}

// Validación de formularios
$(document).ready(function() {
    // Validación básica del lado del cliente
    $('form.needs-validation').on('submit', function(event) {
        if (this.checkValidity() === false) {
            event.preventDefault();
            event.stopPropagation();
        }
        
        $(this).addClass('was-validated');
    });
    
    // Inicializar tooltips de Bootstrap
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Inicializar popovers de Bootstrap
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    // Agregar comportamiento a alertas autodismisibles
    setTimeout(function() {
        $('.alert-dismissible.auto-dismiss').fadeOut('slow');
    }, 5000); // 5 segundos antes de ocultar
    
    // Inicializar selectores con búsqueda si Select2 está disponible
    if (typeof $.fn.select2 !== 'undefined') {
        $('.select2').select2({
            language: "es",
            placeholder: "Seleccione una opción",
            allowClear: true
        });
    }
    
    // Comportamiento para formularios con confirmación
    $('.form-confirm').on('submit', function(e) {
        if (!confirm('¿Está seguro de realizar esta acción?')) {
            e.preventDefault();
            return false;
        }
        return true;
    });
    
    // Añadir enlaces a filas de tablas
    $('tr[data-href]').on('click', function() {
        window.location = $(this).data('href');
    });
    
    // Manejar cambios de filtros automáticamente
    $('.auto-submit').on('change', function() {
        $(this).closest('form').submit();
    });
    
    // Contador de caracteres para textareas
    $('textarea[maxlength]').each(function() {
        const $textarea = $(this);
        const maxLength = $textarea.attr('maxlength');
        
        // Crear el contador
        $textarea.after('<small class="form-text text-muted caracteres-contador">' + 
                      'Caracteres restantes: <span>' + maxLength + '</span></small>');
        
        // Actualizar contador al escribir
        $textarea.on('input', function() {
            const remaining = maxLength - $textarea.val().length;
            const $counter = $textarea.next('.caracteres-contador').find('span');
            
            $counter.text(remaining);
            
            // Cambiar color si queda poco espacio
            if (remaining < 20) {
                $counter.addClass('text-danger');
            } else {
                $counter.removeClass('text-danger');
            }
        });
    });
    
    // Botón para volver arriba
    $(window).scroll(function() {
        if ($(this).scrollTop() > 200) {
            $('#btn-volver-arriba').fadeIn();
        } else {
            $('#btn-volver-arriba').fadeOut();
        }
    });
    
    $('#btn-volver-arriba').click(function() {
        $('html, body').animate({scrollTop: 0}, 'slow');
        return false;
    });
    
    // Previsualización de imágenes antes de subir
    $('input[type="file"].preview-image').on('change', function() {
        const file = this.files[0];
        const $preview = $(this).siblings('.image-preview');
        
        if (file) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                $preview.html('<img src="' + e.target.result + '" class="img-fluid rounded" alt="Vista previa">');
            }
            
            reader.readAsDataURL(file);
        } else {
            $preview.html('');
        }
    });
    
    // Alternar visibilidad de contraseñas
    $('.toggle-password').on('click', function() {
        const $input = $($(this).data('target'));
        const type = $input.attr('type') === 'password' ? 'text' : 'password';
        
        $input.attr('type', type);
        $(this).find('i').toggleClass('fa-eye fa-eye-slash');
    });
    
    // Filtrar tablas
    $('#buscar-tabla').on('keyup', function() {
        const value = $(this).val().toLowerCase();
        const targetTable = $(this).data('target');
        
        $(targetTable + ' tbody tr').filter(function() {
            $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1);
        });
    });
    
    // Manejar exportación a Excel si está disponible
    $('.export-excel').on('click', function(e) {
        e.preventDefault();
        
        const table = $(this).data('table');
        const filename = $(this).data('filename') || 'export';
        
        if (typeof XLSX !== 'undefined') {
            const wb = XLSX.utils.table_to_book(document.querySelector(table));
            XLSX.writeFile(wb, filename + '.xlsx');
        } else {
            alert('La biblioteca para exportar a Excel no está disponible.');
        }
    });
    
    // Confirmar eliminación
    $('.btn-eliminar-confirm').on('click', function(e) {
        if (!confirm('¿Está seguro de que desea eliminar este elemento? Esta acción no se puede deshacer.')) {
            e.preventDefault();
        }
    });
    
    // Manejo de errores AJAX
    $(document).ajaxError(function(event, jqxhr, settings, thrownError) {
        const errorMessage = 'Ha ocurrido un error al procesar la solicitud.';
        
        if (jqxhr.status === 401) {
            alert('Su sesión ha expirado. Por favor, inicie sesión nuevamente.');
            window.location.reload();
        } else if (jqxhr.status === 403) {
            alert('No tiene permisos para realizar esta acción.');
        } else if (jqxhr.status === 404) {
            alert('El recurso solicitado no se ha encontrado.');
        } else if (jqxhr.status === 500) {
            alert('Error interno del servidor. Por favor, inténtelo más tarde.');
        } else {
            alert(errorMessage);
        }
        
        console.error('Error AJAX:', thrownError);
    });
    
    // Funciones para validar campos específicos
    function validarNumeroEntero(input) {
        return /^\d+$/.test(input);
    }
    
    function validarDecimal(input) {
        return /^\d+(\.\d+)?$/.test(input);
    }
    
    function validarEmail(input) {
        return /^[\w-\.]+@([\w-]+\.)+[\w-]{2,4}$/.test(input);
    }
    
    // Validar campos específicos al perder el foco
    $('.validate-integer').on('blur', function() {
        const $input = $(this);
        const value = $input.val().trim();
        
        if (value !== '' && !validarNumeroEntero(value)) {
            $input.addClass('is-invalid');
            $input.next('.invalid-feedback').text('Por favor, ingrese un número entero válido.');
        } else {
            $input.removeClass('is-invalid');
        }
    });
    
    $('.validate-decimal').on('blur', function() {
        const $input = $(this);
        const value = $input.val().trim();
        
        if (value !== '' && !validarDecimal(value)) {
            $input.addClass('is-invalid');
            $input.next('.invalid-feedback').text('Por favor, ingrese un número decimal válido.');
        } else {
            $input.removeClass('is-invalid');
        }
    });
    
    $('.validate-email').on('blur', function() {
        const $input = $(this);
        const value = $input.val().trim();
        
        if (value !== '' && !validarEmail(value)) {
            $input.addClass('is-invalid');
            $input.next('.invalid-feedback').text('Por favor, ingrese un correo electrónico válido.');
        } else {
            $input.removeClass('is-invalid');
        }
    });
    
    // Mostrar notificación toast
    function mostrarNotificacion(mensaje, tipo = 'success') {
        const toastHTML = `
            <div class="toast align-items-center text-white bg-${tipo} border-0" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">
                        ${mensaje}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;
        
        const $toastContainer = $('.toast-container');
        
        if ($toastContainer.length === 0) {
            $('body').append('<div class="toast-container position-fixed top-0 end-0 p-3"></div>');
        }
        
        $('.toast-container').append(toastHTML);
        
        const toastElement = document.querySelector('.toast:last-child');
        const toast = new bootstrap.Toast(toastElement, {
            autohide: true,
            delay: 5000
        });
        
        toast.show();
    }
    
    // Función para formatear fechas en español
    function formatearFechaEspanol(fecha) {
        const meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        const dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        
        const fechaObj = new Date(fecha);
        const dia = fechaObj.getDate();
        const mes = meses[fechaObj.getMonth()];
        const anio = fechaObj.getFullYear();
        const diaSemana = dias[fechaObj.getDay()];
        
        return `${diaSemana}, ${dia} de ${mes} de ${anio}`;
    }
    
    // Actualizar todos los elementos con clase 'fecha-espanol'
    $('.fecha-espanol').each(function() {
        const fechaOriginal = $(this).text() || $(this).data('fecha');
        
        if (fechaOriginal) {
            $(this).text(formatearFechaEspanol(fechaOriginal));
        }
    });
    
    // Inicializar datos para la página actual
    function inicializarPagina() {
        const pagina = $('body').data('pagina');
        
        switch (pagina) {
            case 'dashboard':
                // Inicializar gráficas del dashboard
                break;
                
            case 'reporte':
                // Inicializar elementos específicos de reporte
                break;
                
            default:
                // Inicialización general
                break;
        }
    }
    
    // Llamar a la inicialización de la página
    inicializarPagina();
});
