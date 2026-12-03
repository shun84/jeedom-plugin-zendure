<?php
/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

// Fonction exécutée automatiquement après l'installation du plugin
function zendure_install() {
}

// Fonction exécutée automatiquement après la mise à jour du plugin
function zendure_update() {
  // 0.4.1 : l'écoute du compteur passe par la classe principale
  if (class_exists('zendureRegulation')) {
    zendureRegulation::syncListener();
  }
  // 0.4.3 : historique précis (sans moyenne horaire) pour analyser la régulation
  if (class_exists('zendure')) {
    zendure::preciseHistory();
    // 0.4.4 : commandes de pause de la régulation
    foreach (eqLogic::byType('zendure') as $eqLogic) {
      $eqLogic->ensureRegulationCmds();
    }
  }
}

// Fonction exécutée automatiquement après la suppression du plugin
function zendure_remove() {
  if (class_exists('zendureRegulation')) {
    zendureRegulation::removeListeners();
  }
  // Rend à MQTT Manager les topics réclamés
  if (class_exists('mqtt2') && method_exists('mqtt2', 'removePluginTopicByPlugin')) {
    mqtt2::removePluginTopicByPlugin('zendure');
  }
}
