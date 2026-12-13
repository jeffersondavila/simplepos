<?php require_once __DIR__ . '/../../config/documento.php'; ?>
<div class="form-group col-lg-6 col-md-6 col-xs-12">
  <label for="tipodocumento">Tipo de documento <span class="text-danger">(*)</span></label>
  <select name="tipodocumento" id="tipodocumento" class="form-control selectpicker" required>
    <option value="">Seleccione el tipo de documento</option>
    <?php foreach (tiposDocumento($admiteConsumidorFinal ?? false) as $codigo => $etiqueta): ?>
      <option value="<?= htmlspecialchars($codigo) ?>"><?= htmlspecialchars($etiqueta) ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div class="form-group col-lg-6 col-md-6 col-xs-12">
  <label for="numdocumento">Número de documento <span class="text-danger">(*)</span></label>
  <input type="text" class="form-control" name="numdocumento" id="numdocumento" maxlength="20" placeholder="CUI, NIT o pasaporte" required>
</div>
