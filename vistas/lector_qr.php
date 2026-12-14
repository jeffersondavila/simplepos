<div class="modal fade" id="modalLectorQr" tabindex="-1" role="dialog" aria-labelledby="tituloLectorQr" aria-describedby="ayudaLectorQr">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="tituloLectorQr">Escanear QR del artículo</h4>
      </div>
      <div class="modal-body">
        <p id="ayudaLectorQr">Muestra un QR a la vez. Para sumar otra unidad del mismo artículo, retira el QR y vuelve a mostrarlo.</p>
        <div class="form-group hidden" id="selectorCamaraQr">
          <label for="camaraQr">Cámara</label>
          <select class="form-control" id="camaraQr"></select>
        </div>
        <video class="center-block hidden" style="width: 100%; max-height: 50vh; object-fit: contain; background: #111" muted playsinline aria-hidden="true"></video>
        <p id="estadoLectorQr" role="status" aria-live="polite" class="help-block"></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" id="agregarManualQr">Agregar manualmente</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Terminar</button>
      </div>
    </div>
  </div>
</div>
