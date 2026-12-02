<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal">
  <div class="alert alert-info">{{Aucun compte Zendure n'est nécessaire : le plugin interroge les appareils sur le réseau local. Le pilotage est désactivé par défaut et s'autorise équipement par équipement. Renseignez l'adresse IP dans chaque équipement.}}</div>
  <legend><i class="fas fa-balance-scale"></i> {{Régulation (zéro injection)}}</legend>
  <div class="alert alert-warning">{{Simulation uniquement : le plugin calcule la consigne de chaque appareil et l'enregistre dans la commande « Consigne simulée », sans rien envoyer. Le pilotage réel reste à votre système actuel.}}</div>
  <div class="form-group">
    <label class="col-md-4 control-label">{{Mode}}</label>
    <div class="col-md-3">
      <select class="configKey form-control" data-l1key="regulation">
        <option value="off">{{Désactivée}}</option>
        <option value="simulation">{{Simulation (aucun ordre envoyé)}}</option>
      </select>
    </div>
  </div>
  <div class="form-group">
    <label class="col-md-4 control-label">{{Compteur}}
      <sup><i class="fas fa-question-circle tooltips" title="{{Puissance mesurée au compteur général, en W : positive quand la maison achète au réseau, négative quand elle injecte.}}"></i></sup>
    </label>
    <div class="col-md-3">
      <div class="input-group">
        <input class="configKey form-control roundedLeft" data-l1key="meterCmd" placeholder="#123#">
        <span class="input-group-btn"><a class="btn btn-default roundedRight" id="bt_zendureMeter"><i class="fas fa-list-alt"></i></a></span>
      </div>
    </div>
  </div>
</form>
<script>
document.getElementById('bt_zendureMeter')?.addEventListener('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, function (result) {
    document.querySelector('.configKey[data-l1key=meterCmd]').value = result.human
  })
})
</script>
