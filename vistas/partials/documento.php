<?php
require_once __DIR__ . '/../../config/documento.php';
$documentoRequerido = !($documentoOpcional ?? false);
?>
<div class="form-group col-lg-6 col-md-6 col-xs-12">
  <label for="tipodocumento">Tipo de documento<?php if ($documentoRequerido): ?> <span class="text-danger">(*)</span><?php endif; ?></label>
  <select name="tipodocumento" id="tipodocumento" class="form-control selectpicker"<?= $documentoRequerido ? ' required' : '' ?>>
    <option value="">Seleccione el tipo de documento</option>
    <?php foreach (tiposDocumento($admiteConsumidorFinal ?? false) as $codigo => $etiqueta): ?>
      <option value="<?= htmlspecialchars($codigo) ?>"><?= htmlspecialchars($etiqueta) ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div class="form-group col-lg-6 col-md-6 col-xs-12">
  <label for="numdocumento">Número de documento<?php if ($documentoRequerido): ?> <span class="text-danger">(*)</span><?php endif; ?></label>
  <input type="text" class="form-control" name="numdocumento" id="numdocumento" maxlength="20" placeholder="CUI, NIT o pasaporte"<?= $documentoRequerido ? ' required' : '' ?>>
</div>
