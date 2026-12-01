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
</form>
