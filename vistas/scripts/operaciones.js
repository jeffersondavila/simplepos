const operaciones = {
    maxCentavos: 9999999999,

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
        return window.SIMPLEPOS_MONEDA + ' ' + this.decimal(centavos);
    },

    avisar(mensaje) {
        bootbox.alert($('<div>').text(mensaje).html());
    },

    avisarError(peticion) {
        this.avisar(peticion.status === 422 ? peticion.responseText : 'No se pudo completar la operación.');
    },

    sucursales() {
        return $.get('../ajax/sucursal.php?op=selectOperacion');
    },
};
