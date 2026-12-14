const operaciones = {
    maxCentavos: 9999999999,
    opcionesExportacion: { columns: ':visible:not(.columna-acciones):not(.columna-imagen)' },

    centavos(valor) {
        const partes = /^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/.exec(String(valor));
        if (!partes) return NaN;
        return Number(partes[1]) * 100 + Number((partes[2] || '').padEnd(2, '0'));
    },

    decimal(centavos) {
        const absoluto = Math.abs(centavos);
        return (centavos < 0 ? '-' : '') + Math.floor(absoluto / 100) + '.' + String(absoluto % 100).padStart(2, '0');
    },

    importe(centavos) {
        return window.POS_MONEDA + ' ' + this.decimal(centavos);
    },

    formateadorFecha(conHora = false) {
        const opciones = { timeZone: window.POS_ZONA_HORARIA, year: 'numeric', month: '2-digit', day: '2-digit' };
        if (conHora) {
            Object.assign(opciones, { hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
        }
        return new Intl.DateTimeFormat('es-GT', opciones);
    },

    fechaGeneracion(conHora = false) {
        return this.formateadorFecha(conHora).format();
    },

    fechaArchivo() {
        const partes = this.formateadorFecha().formatToParts();
        const { year, month, day } = Object.fromEntries(partes.map(({ type, value }) => [type, value]));
        return `${year}-${month}-${day}`;
    },

    habilitarExportacionConsulta(tabla, habilitar) {
        tabla.buttons('.buttons-collection, .buttons-copy, .buttons-csv, .buttons-excel, .buttons-pdf').enable(habilitar);
    },

    observarExportacionConsulta(campoEntidad) {
        const campos = ['fecha_inicio', 'fecha_fin', campoEntidad];
        $('#tbllistado').on('xhr.dt', (_evento, configuracion, respuesta) => {
            const tabla = new $.fn.dataTable.Api(configuracion);
            const filtros = tabla.ajax.params();
            const vigente = campos.every(campo => filtros?.[campo] === $('#' + campo).val());
            this.habilitarExportacionConsulta(tabla, vigente && Array.isArray(respuesta?.aaData));
        });
    },

    cargarDocumento(tipo = '', numero = '') {
        const $tipo = $('#tipodocumento');
        $tipo.find('[data-registrado]').remove();
        if (tipo && !$tipo.find('option').toArray().some(opcion => opcion.value === tipo)) {
            const opcion = new Option(`${tipo} (registrado)`, tipo);
            opcion.dataset.registrado = '';
            $tipo.append(opcion);
        }
        $tipo.val(tipo).selectpicker('refresh');
        $('#numdocumento').val(numero);
        this.actualizarDocumento();
    },

    actualizarDocumento(cambioDeTipo = false) {
        const tipo = $('#tipodocumento').val();
        const $numero = $('#numdocumento');
        const esConsumidorFinal = tipo === 'CF';
        const ejemplos = { DPI: '13 dígitos del CUI', NIT: 'Ejemplo 1234567-K', PASAPORTE: 'Número de pasaporte', CF: 'CF' };
        $numero.attr('placeholder', ejemplos[tipo] || 'Número de documento')
            .attr('inputmode', tipo === 'DPI' ? 'numeric' : 'text')
            .prop('readOnly', esConsumidorFinal);
        if (esConsumidorFinal) {
            $numero.val('CF');
        } else if (cambioDeTipo && $numero.val() === 'CF') {
            $numero.val('');
        }
    },

    avisar(mensaje) {
        bootbox.alert($('<div>').text(mensaje).html());
    },

    avisarError(peticion) {
        this.avisar(peticion.status === 422 ? peticion.responseText : 'No se pudo completar la operación.');
    },

    agregarDesdeCatalogo(agregar) {
        try {
            agregar();
            $('#myModal').modal('hide');
        } catch (error) {
            this.avisar(error.message);
        }
    },

    incrementarCantidad(campo, mensajeLimite, maximo = Number(campo.attr('max'))) {
        if (Number(campo.attr('max')) !== maximo) {
            campo.attr('max', maximo).trigger('input');
        }
        const cantidad = campo[0].valueAsNumber;
        if (!Number.isInteger(cantidad) || cantidad < 1) {
            throw new Error('Corrige la cantidad de la fila antes de agregar otra unidad.');
        }
        if (cantidad >= maximo) {
            throw new Error(mensajeLimite);
        }
        const nueva = cantidad + 1;
        campo.val(nueva).trigger('input');
        return nueva;
    },

    sucursales() {
        return $.get('../ajax/sucursal.php?op=selectOperacion');
    },
};

$('#tipodocumento').on('change', () => operaciones.actualizarDocumento(true));
