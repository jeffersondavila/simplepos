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
        tabla.buttons('.buttons-collection:not(.buttons-colvis), .buttons-copy, .buttons-csv, .buttons-excel, .buttons-pdf').enable(habilitar);
    },

    observarExportacionConsulta(campoEntidad) {
        const campos = ['fecha_inicio', 'fecha_fin', campoEntidad];
        $('#tbllistado').on('draw.dt', (_evento, configuracion) => {
            const tabla = new $.fn.dataTable.Api(configuracion);
            const respuesta = tabla.ajax.json();
            const filtros = respuesta?.filtros;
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

    avisarErrorAlGuardar(peticion) {
        const respuesta = peticion.responseJSON;
        if (peticion.status !== 409 || !respuesta?.precios) {
            this.avisarError(peticion);
            return;
        }
        ['Unidad', 'Caja'].forEach(presentacion => {
            const precios = presentacion === 'Caja' ? respuesta.precios_caja : respuesta.precios;
            Object.entries(precios || {}).forEach(([id, precio]) => {
                $('#' + this.idRenglonArticulo(id, presentacion)).find('[name="precio_esperado[]"]').val(precio);
            });
        });
        this.avisar(respuesta.mensaje);
    },

    sucursalParaArticulos(selectorSucursal) {
        const sucursal = $(selectorSucursal);
        if (!sucursal.val()) {
            const control = sucursal.closest('.bootstrap-select').find('button.dropdown-toggle')[0] || sucursal[0];
            control.focus();
        }
        return sucursal.val();
    },

    prepararCatalogo(selectorSucursal, cargarProductos) {
        $('#myModal').on('show.bs.modal', evento => {
            if (this.sucursalParaArticulos(selectorSucursal)) cargarProductos();
            else evento.preventDefault();
        }).on('shown.bs.modal', () => $('#tblproductos').DataTable().columns.adjust());
    },

    actualizarAccionesArticulos(haySucursal, guardando) {
        $('#ayudaSucursalArticulos').toggle(!haySucursal);
        $('#btnAgregarArt, #btnAgregarProducto, #btnEscanearQr').prop('disabled', guardando);
    },

    cantidadArticulo(nombre, maximo = 2147483647) {
        return $('<input type="number" name="cantidad[]" class="form-control input-sm" inputmode="numeric" min="1" step="1" required>')
            .css('width', '7em').attr({max: maximo, 'aria-label': 'Cantidad de ' + nombre}).val(1);
    },

    idRenglonArticulo(id, presentacion) {
        return 'producto-' + id + (presentacion === 'Caja' ? '-caja' : '');
    },

    etiquetaPresentacion(presentacion, equivalencia) {
        return presentacion === 'Caja' ? 'Caja de ' + equivalencia : 'Unidad';
    },

    unidadesRenglon(fila) {
        const cantidad = fila.find('[name="cantidad[]"]')[0].valueAsNumber;
        if (!Number.isInteger(cantidad) || cantidad < 1) return NaN;
        return cantidad * Number(fila.find('[name="equivalencia_esperada[]"]').val());
    },

    existenciasSuficientes(filas) {
        const acumuladas = new Map();
        return filas.toArray().every(renglon => {
            const fila = $(renglon);
            const id = fila.data('producto');
            const unidades = this.unidadesRenglon(fila);
            const total = (acumuladas.get(id) || 0) + unidades;
            acumuladas.set(id, total);
            return Number.isInteger(unidades) && unidades > 0 && total <= fila.data('stock');
        });
    },

    agregarRenglonArticulo(datos, completarFila, actualizar, limitarStock = false) {
        const {idproducto, nombre, precio, stock, presentacion = 'Unidad'} = datos;
        const equivalencia = Number(datos.equivalencia ?? 1);
        const id = this.idRenglonArticulo(idproducto, presentacion);
        const filas = $('#detalles tbody');
        const existentes = filas.find('tr[data-producto="' + idproducto + '"]');
        const existente = existentes.filter('#' + id);
        const maximo = Math.floor(2147483647 / equivalencia);
        let disponible = maximo;
        const mensajeLimite = limitarStock ? 'No hay suficientes unidades disponibles de ' + nombre + '.' :
            'Se alcanzó la cantidad máxima de este artículo.';

        if (existente.length && Number(existente.find('[name="equivalencia_esperada[]"]').val()) !== equivalencia) {
            throw new Error('Cambió la equivalencia de Caja de ' + nombre + '. Quite esa fila y vuelva a agregarla.');
        }
        if (limitarStock) {
            const usadas = existentes.not(existente).toArray().reduce((total, fila) => total + this.unidadesRenglon($(fila)), 0);
            disponible = Math.min(maximo, Math.floor((Number(stock) - usadas) / equivalencia));
            existentes.data('stock', Number(stock)).find('.stock-actual').text(stock);
        }
        if (existente.length) {
            const campo = existente.find('[name="cantidad[]"]');
            const cantidad = campo[0].valueAsNumber;
            if (!Number.isInteger(cantidad) || cantidad < 1) {
                throw new Error('Corrija la cantidad de la fila antes de aumentarla.');
            }
            if (!(cantidad < disponible)) {
                actualizar();
                throw new Error(mensajeLimite);
            }
            campo.val(cantidad + 1);
            actualizar();
            return cantidad + 1;
        }
        if (!(disponible >= 1)) {
            actualizar();
            throw new Error(mensajeLimite);
        }

        const fila = $('<tr>').addClass('filas').attr({id, 'data-producto': idproducto}).data('stock', Number(stock));
        const quitar = $('<button type="button" class="btn btn-danger btn-xs" aria-label="Quitar producto">×</button>');
        quitar.on('click', () => {
            fila.remove();
            actualizar();
        });
        $('<td>').append(quitar).appendTo(fila);
        $('<td>').text(nombre).append($('<input type="hidden" name="idproducto[]">').val(idproducto)).appendTo(fila);
        $('<td>').text(this.etiquetaPresentacion(presentacion, equivalencia)).append(
            $('<input type="hidden" name="presentacion[]">').val(presentacion),
            $('<input type="hidden" name="equivalencia_esperada[]">').val(equivalencia)
        ).appendTo(fila);
        const nombreCantidad = presentacion === 'Caja' ? 'cajas de ' + nombre : nombre;
        $('<td>').append(this.cantidadArticulo(nombreCantidad, maximo)).appendTo(fila);
        completarFila(fila, nombre, precio, stock);
        fila.appendTo(filas);
        actualizar();
        return 1;
    },

    precioCatalogo(precio, etiqueta) {
        const centavos = this.centavos(precio);
        return $('<input type="text" name="precio_esperado[]" class="form-control input-sm" readonly>')
            .css('width', '8em').attr('aria-label', etiqueta).val(Number.isInteger(centavos) ? this.decimal(centavos) : precio);
    },

    qrArticulo(codigo) {
        qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
        const qr = qrcode(0, 'M');
        qr.addData(codigo);
        qr.make();
        return qr;
    },

    agregarDesdeCatalogo(agregar) {
        try {
            agregar();
            $('#myModal').modal('hide');
        } catch (error) {
            this.avisar(error.message);
        }
    },

    sucursales() {
        return $.get('../ajax/sucursal.php?op=selectOperacion');
    },
};

$('#tipodocumento').on('change', () => operaciones.actualizarDocumento(true));
