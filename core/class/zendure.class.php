<?php
/*
 * Plugin Zendure pour Jeedom
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/zendureApi.class.php';
require_once __DIR__ . '/zendureDiscovery.class.php';
require_once __DIR__ . '/zendureRegulation.class.php';

class zendure extends eqLogic {
  const MISSING_READS = 3;
  private $_lastFullManual = null;
  const CONFIRM_READS = 4;
  const CALIBRATION_DAYS = 30;
  const MAX_GAP = 300;

  // Les propriétés statiques commencent par _ : sinon Jeedom les prend pour des colonnes.

  // propriété => [nom, sous-type, unité, conversion, visible, historisée]
  public static $_properties = array(
    'electricLevel' => array('Niveau batterie', 'numeric', '%', '', 1, 1),
    'solarInputPower' => array('Puissance solaire', 'numeric', 'W', '', 1, 1),
    'outputPackPower' => array('Charge batterie', 'numeric', 'W', '', 1, 1),
    'packInputPower' => array('Décharge batterie', 'numeric', 'W', '', 1, 1),
    'outputHomePower' => array('Injection maison', 'numeric', 'W', '', 1, 1),
    'gridInputPower' => array('Entrée secteur', 'numeric', 'W', '', 1, 1),
    'gridOffPower' => array('Puissance prise secours', 'numeric', 'W', '', 0, 0),
    'solarPower1' => array('Solaire 1', 'numeric', 'W', '', 0, 0),
    'solarPower2' => array('Solaire 2', 'numeric', 'W', '', 0, 0),
    'solarPower3' => array('Solaire 3', 'numeric', 'W', '', 0, 0),
    'solarPower4' => array('Solaire 4', 'numeric', 'W', '', 0, 0),
    'solarPower5' => array('Solaire 5', 'numeric', 'W', '', 0, 0),
    'solarPower6' => array('Solaire 6', 'numeric', 'W', '', 0, 0),
    'packState' => array('Etat batterie', 'string', '', 'state', 1, 0),
    'packNum' => array('Nombre de batteries', 'numeric', '', '', 0, 0),
    'remainOutTime' => array('Autonomie restante', 'numeric', 'min', 'autonomy', 0, 0),
    'hyperTmp' => array('Température boîtier', 'numeric', '°C', 'kelvin', 1, 1),
    'BatVolt' => array('Tension batterie', 'numeric', 'V', 'centi', 0, 0),
    'acMode' => array('Mode AC', 'string', '', 'acmode', 1, 0),
    'inputLimit' => array('Limite de charge', 'numeric', 'W', '', 1, 0),
    'outputLimit' => array('Limite de sortie', 'numeric', 'W', '', 1, 0),
    'chargeMaxLimit' => array('Charge maximale', 'numeric', 'W', '', 0, 0),
    'inverseMaxPower' => array('Puissance max onduleur', 'numeric', 'W', '', 0, 0),
    'socSet' => array('Seuil haut', 'numeric', '%', '', 0, 0),
    'minSoc' => array('Seuil bas', 'numeric', '%', '', 0, 0),
    'smartMode' => array('Mode sans écriture flash', 'binary', '', '', 0, 0),
    'socStatus' => array('Calibration en cours', 'binary', '', '', 1, 1),
    'is_error' => array('Défaut', 'binary', '', '', 1, 0),
    'rssi' => array('Signal Wi-Fi', 'numeric', 'dBm', '', 0, 0),
    'socLimit' => array('Limite batterie', 'string', '', 'soclimit', 0, 0),
    'pass' => array('Bypass', 'numeric', '', '', 0, 0),
    'heatState' => array('Chauffage batterie', 'binary', '', '', 0, 0),
    'gridState' => array('Réseau électrique', 'binary', '', '', 0, 0),
    'faultLevel' => array('Niveau de défaut', 'numeric', '', '', 0, 0)
  );

  public static $_packProperties = array(
    'socLevel' => array('niveau', 'numeric', '%', '', 1, 0),
    'power' => array('puissance', 'numeric', 'W', '', 0, 0),
    'state' => array('état', 'string', '', 'state', 0, 0),
    'maxTemp' => array('température max', 'numeric', '°C', 'kelvin', 0, 0),
    'totalVol' => array('tension', 'numeric', 'V', 'packvolt', 0, 0),
    'batcur' => array('courant', 'numeric', 'A', 'int16deci', 0, 0),
    'cellDelta' => array('écart cellules', 'numeric', 'V', 'centi', 0, 0)
  );

  /*     * ***************************Tâches******************************* */

  public static function cron() {
    try {
      zendureRegulation::watchdog();
    } catch (Throwable $e) {
      log::add('zendure', 'debug', 'Simulation : ' . $e->getMessage());
    }
    foreach (eqLogic::byType('zendure', true) as $eqLogic) {
      if ($eqLogic->isMqtt()) {
        $eqLogic->checkMqttSilence();
        continue;
      }
      if ($eqLogic->getConfiguration('host') == '') {
        continue;
      }
      try {
        $eqLogic->refreshData();
      } catch (Throwable $e) {
        log::add('zendure', 'debug', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
      }
    }
  }

  /*     * *************************Recherche****************************** */

  /** « solarFlow800Pro » devient « SolarFlow 800 Pro ». */
  public static function productName($_product) {
    $name = trim(preg_replace('/(?<=[a-z])(?=\d)|(?<=\d)(?=[A-Z])|(?<=\d)(?=[A-Z][a-z])/', ' ', ucfirst((string) $_product)));
    return $name == '' ? 'Zendure' : mb_substr(preg_replace('/[^A-Za-z0-9 +-]/', '', $name), 0, 40);
  }

  /** Équipement déjà créé pour ce numéro de série ou cette adresse, sinon null. */
  public static function findExisting($_sn, $_ip) {
    foreach (eqLogic::byType('zendure') as $eqLogic) {
      if (($_sn != '' && $eqLogic->getConfiguration('sn') == $_sn) || ($eqLogic->getConfiguration('sn') == '' && $eqLogic->getConfiguration('host') == $_ip)) {
        return $eqLogic;
      }
    }
    return null;
  }

  /** Crée l'équipement d'un appareil trouvé ; le pilotage reste désactivé. */
  public static function addDevice($_ip) {
    if (!zendureDiscovery::isLocal($_ip)) {
      throw new Exception(__('Adresse invalide', __FILE__));
    }
    $data = zendureApi::report($_ip);
    $sn = isset($data['sn']) && is_string($data['sn']) ? $data['sn'] : '';
    if ($sn == '') {
      throw new Exception(__('Appareil sans numéro de série', __FILE__));
    }
    if (is_object(self::findExisting($sn, $_ip))) {
      throw new Exception(__('Cet appareil existe déjà', __FILE__));
    }
    $eqLogic = new zendure();
    $eqLogic->setName(self::productName(isset($data['product']) && is_string($data['product']) ? $data['product'] : '') . ' ' . substr($sn, -4));
    $eqLogic->setEqType_name('zendure');
    $eqLogic->setIsEnable(1);
    $eqLogic->setIsVisible(1);
    $eqLogic->setCategory('energy', 1);
    $eqLogic->setConfiguration('host', $_ip);
    $eqLogic->save();
    $eqLogic->refreshData();
    return $eqLogic;
  }

  /*     * *************************Conversions**************************** */

  /**
   * Seuils en % selon la doc, en dixièmes de % sur les appareils testés (firmware 2026).
   * socSet vaut 70 à 100 % : au-delà de 100, les deux seuils sont en dixièmes.
   */
  public static function normalizeSoc($_properties) {
    if (isset($_properties['socSet']) && is_numeric($_properties['socSet']) && $_properties['socSet'] > 100) {
      foreach (array('socSet', 'minSoc') as $key) {
        if (isset($_properties[$key]) && is_numeric($_properties[$key])) {
          $_properties[$key] = round($_properties[$key] / 10, 1);
        }
      }
    }
    return $_properties;
  }

  /** Retourne null si la valeur n'est pas exploitable. */
  public static function convert($_value, $_type) {
    if (!is_numeric($_value)) {
      return null;
    }
    $value = $_value + 0;
    switch ($_type) {
      case 'kelvin': // dixièmes de kelvin
        return $value > 0 ? round(($value - 2731) / 10, 1) : null;
      case 'autonomy': // 59940 min (999 h) : pas de décharge en cours, dernière valeur conservée
        return $value >= 59940 ? null : $value;
      case 'centi':
        return round($value / 100, 2);
      case 'packvolt': // V selon la doc ; au-delà de 1000, forcément des centièmes de V
        return $value > 1000 ? round($value / 100, 2) : $value;
      case 'int16deci':
        $value = (int) $value & 0xFFFF;
        return round(($value > 0x7FFF ? $value - 0x10000 : $value) / 10, 1);
      case 'state':
        $labels = array(0 => 'Veille', 1 => 'Charge', 2 => 'Décharge');
        return isset($labels[(int) $value]) ? $labels[(int) $value] : 'Inconnu (' . (int) $value . ')';
      case 'soclimit':
        $labels = array(0 => 'Normal', 1 => 'Charge bloquée', 2 => 'Décharge bloquée');
        return isset($labels[(int) $value]) ? $labels[(int) $value] : 'Inconnu (' . (int) $value . ')';
      case 'acmode':
        $labels = array(1 => 'Charge', 2 => 'Décharge');
        return isset($labels[(int) $value]) ? $labels[(int) $value] : 'Inconnu (' . (int) $value . ')';
    }
    return $value;
  }

  /*     * *********************Méthodes d'instance************************* */

  public function preSave() {
    if ($this->isMqtt()) {
      // Lecture seule : l'Hyper est piloté ailleurs (Zendure Manager)
      $this->setConfiguration('control', 0);
      $this->setConfiguration('host', '');
    }
    // Date de dernière charge complète saisie à la main (appareil non suivi à ce moment-là)
    $manual = trim((string) $this->getConfiguration('lastFullManual'));
    $this->setConfiguration('lastFullManual', '');
    $this->_lastFullManual = null;
    if ($manual != '') {
      $time = strtotime($manual);
      if ($time === false || $time > time() + 300 || $time < time() - 60 * 86400) {
        throw new Exception(__('Date de dernière charge complète invalide : entre les 60 derniers jours et maintenant', __FILE__));
      }
      if ($this->getIdentity() == '') {
        throw new Exception(__('Appareil pas encore identifié : attendez sa première lecture', __FILE__));
      }
      $this->_lastFullManual = $time;
    }
    $host = trim((string) $this->getConfiguration('host'));
    $host = $host == '' ? '' : zendureApi::checkHost($host);
    $this->setConfiguration('host', $host);
    foreach ((array) $this->getConfiguration() as $key => $value) {
      if (strpos($key, 'packName::') === 0 && is_string($value)) {
        $this->setConfiguration($key, mb_substr(trim(strip_tags($value)), 0, 30));
      }
    }
    // Nouvelle adresse : l'appareil sera identifié à nouveau
    $previous = $this->getId() == '' ? null : eqLogic::byId($this->getId());
    if (is_object($previous) && $previous->getConfiguration('host') != $host) {
      $this->setConfiguration('sn', '');
      $this->setConfiguration('product', '');
      $this->setConfiguration('control', 0);
    }
  }

  /** Après l'enregistrement des commandes par la page, qui renvoie leurs anciens noms. */
  public function postAjax() {
    $this->syncPackCmdNames();
  }

  public function postSave() {
    if ($this->_lastFullManual !== null) {
      config::save('lastFull::' . $this->getIdentity(), $this->_lastFullManual, 'zendure');
      log::add('zendure', 'info', $this->getHumanName() . ' : ' . __('dernière charge complète saisie', __FILE__) . ' ' . date('Y-m-d H:i', $this->_lastFullManual));
      $this->_lastFullManual = null;
      $this->updateCalibration($this->getIdentity(), array());
    }
    $this->ensureCmd('online', 'Connecté', 'info', 'binary', '', 1, 0);
    $this->ensureCmd('batteryPower', 'Puissance batterie', 'info', 'numeric', 'W', 1, 1);
    $this->ensureCmd('refresh', 'Rafraîchir', 'action', 'other', '', 1, 0);
    $this->ensureRegulationCmds();
  }

  /** Pause de la régulation (heures creuses, calibration...) : pilotée par scénario, n'envoie rien à l'appareil. */
  public function ensureRegulationCmds() {
    $this->ensureCmd('regPause', 'Régulation en pause', 'info', 'binary', '', 0, 1);
    $info = $this->getCmd('info', 'regPause');
    foreach (array('reg_pause' => 'Mettre en pause la régulation', 'reg_resume' => 'Reprendre la régulation') as $id => $name) {
      if (is_object($this->getCmd('action', $id))) {
        continue;
      }
      $this->ensureCmd($id, $name, 'action', 'other', '', 0, 0);
      $cmd = $this->getCmd('action', $id);
      if (is_object($info)) {
        $cmd->setValue($info->getId());
        $cmd->save();
      }
    }
  }

  public function isRegulationPaused() {
    $cmd = $this->getCmd('info', 'regPause');
    return is_object($cmd) && $cmd->execCmd() == 1;
  }

  public function setRegulationPause($_pause) {
    $this->ensureRegulationCmds();
    if ($this->isRegulationPaused() != (bool) $_pause) {
      log::add('zendure', 'info', $this->getHumanName() . ' : ' . ($_pause ? __('régulation en pause', __FILE__) : __('régulation reprise', __FILE__)));
    }
    $this->checkAndUpdateCmd('regPause', $_pause ? 1 : 0);
  }

  /** Crée la commande si elle manque, sans toucher aux réglages de l'utilisateur. */
  private function ensureCmd($_logicalId, $_name, $_type, $_subType, $_unit, $_visible, $_history) {
    if (is_object($this->getCmd($_type, $_logicalId))) {
      return;
    }
    // Jeedom refuse deux commandes du même nom sur un équipement
    if (is_object(cmd::byEqLogicIdCmdName($this->getId(), $_name))) {
      $parts = explode('::', $_logicalId);
      $_name .= ' (' . (count($parts) == 3 ? $parts[1] : $_logicalId) . ')';
    }
    $cmd = new zendureCmd();
    $cmd->setEqLogic_id($this->getId());
    $cmd->setEqType('zendure');
    $cmd->setLogicalId($_logicalId);
    $cmd->setName($_name);
    $cmd->setType($_type);
    $cmd->setSubType($_subType);
    $cmd->setUnite($_unit);
    $cmd->setIsVisible($_visible);
    $cmd->setIsHistorized($_history);
    if (in_array($_logicalId, self::$_preciseHistory)) {
      $cmd->setConfiguration('historizeMode', 'none');
      $cmd->setConfiguration('historyPurge', '-6 month');
    }
    $cmd->save();
  }

  /** Commandes dont l'historique garde chaque changement (sans moyenne horaire), pour analyser la régulation. */
  public static $_preciseHistory = array('simTarget', 'outputHomePower', 'gridInputPower', 'solarInputPower', 'electricLevel');

  /** Une seule fois : historique précis sur les commandes existantes ; un réglage choisi par l'utilisateur est conservé. */
  public static function preciseHistory() {
    if (config::byKey('preciseHistory', 'zendure', 0) == 1) {
      return 0;
    }
    $count = 0;
    foreach (eqLogic::byType('zendure') as $eqLogic) {
      foreach (self::$_preciseHistory as $logicalId) {
        $cmd = $eqLogic->getCmd('info', $logicalId);
        if (!is_object($cmd)) {
          continue;
        }
        if (in_array($cmd->getConfiguration('historizeMode', ''), array('', 'avg'))) {
          $cmd->setConfiguration('historizeMode', 'none');
        }
        if ($cmd->getConfiguration('historyPurge', '') == '') {
          $cmd->setConfiguration('historyPurge', '-6 month');
        }
        $cmd->save();
        $count++;
      }
    }
    config::save('preciseHistory', 1, 'zendure');
    return $count;
  }

  private function setValue($_logicalId, $_definition, $_raw, $_prefix = '') {
    list($name, $subType, $unit, $conversion, $visible, $history) = $_definition;
    $value = self::convert($_raw, $conversion);
    if ($value === null) {
      return;
    }
    $this->ensureCmd($_logicalId, $_prefix . $name, 'info', $subType, $unit, $visible, $history);
    $this->checkAndUpdateCmd($_logicalId, $value);
  }

  /** Lit l'appareil et vérifie que c'est le bon. */
  private function readReport() {
    try {
      $data = zendureApi::report($this->getConfiguration('host'));
      $sn = isset($data['sn']) && is_string($data['sn']) ? $data['sn'] : '';
      $known = $this->getConfiguration('sn');
      if ($known != '' && $sn != '' && $sn != $known) {
        throw new Exception(__('Un autre appareil répond à cette adresse', __FILE__));
      }
    } catch (Exception $e) {
      $this->setOffline($e->getMessage());
      throw $e;
    }
    return $data;
  }

  public function refreshData() {
    $this->applyReport($this->readReport());
  }

  /*     * ******************************MQTT******************************* */

  // Appareils sans API locale, lus via MQTT Manager ; clé produit => modèle
  public static $_mqttModels = array('gDa3tb' => 'Hyper 2000', 'ja72U0ha' => 'Hyper 2000', '8bM93H' => 'Ace 1500', 'A8yh63' => 'Hub 2000', '73bkTV' => 'Hub 1200', 'yWF7hV' => 'AIO 2400');
  const MQTT_ROOT = '';
  const MQTT_APPLY = 15;
  const MQTT_SILENCE = 600;

  /*     * ***************************Régulation**************************** */

  /** Écoute du compteur (voir zendureRegulation::syncListener). */
  public static function onMeter($_option) {
    zendureRegulation::onMeter($_option);
  }

  public static function postConfig_regulation($_value) {
    zendureRegulation::syncListener();
  }

  public static function postConfig_meterCmd($_value) {
    zendureRegulation::syncListener();
  }

  /** Propriétés actuelles, lues sans rien envoyer ; null si indisponibles. */
  public function liveProperties() {
    if ($this->isMqtt()) {
      $state = cache::byKey('zendure::mqtt::' . $this->getConfiguration('productKey') . '::' . $this->getConfiguration('deviceId'))->getValue(null);
      return is_array($state) && isset($state['seen']) && time() - $state['seen'] < 120 ? $state['properties'] : null;
    }
    if ($this->getConfiguration('host') == '') {
      return null;
    }
    $data = zendureApi::report($this->getConfiguration('host'));
    return isset($data['sn']) && $data['sn'] === $this->getConfiguration('sn') ? $data['properties'] : null;
  }

  /** Consigne calculée par la simulation : + décharge, - charge. Jamais envoyée à l'appareil. */
  public function setSimulation($_power) {
    $this->ensureCmd('simTarget', 'Consigne simulée', 'info', 'numeric', 'W', 0, 1);
    $this->checkAndUpdateCmd('simTarget', (int) $_power);
  }

  /** Identifiant sous lequel sont rangées calibration et énergies : numéro de série, ou deviceId en MQTT. */
  public function getIdentity() {
    return (string) $this->getConfiguration($this->isMqtt() ? 'deviceId' : 'sn');
  }

  public function isMqtt() {
    return $this->getConfiguration('transport') == 'mqtt';
  }

  public static function mqttAvailable() {
    return class_exists('mqtt2') && method_exists('mqtt2', 'addPluginTopic');
  }

  /**
   * Demande à MQTT Manager les topics commençant par « / » (racine vide), ceux des appareils Zendure.
   * Retourne 'on', 'new', 'busy' (racine déjà prise par un autre plugin) ou 'none' (MQTT Manager absent).
   */
  public static function listenMqtt() {
    if (!self::mqttAvailable()) {
      return 'none';
    }
    $owner = mqtt2::getPluginForTopic(self::MQTT_ROOT);
    if ($owner == 'zendure') {
      return 'on';
    }
    if ($owner != 'mqtt2') {
      return 'busy';
    }
    mqtt2::addPluginTopic('zendure', self::MQTT_ROOT);
    return 'new';
  }

  public static function validId($_id) {
    return is_string($_id) && preg_match('/^[A-Za-z0-9]{4,40}$/D', $_id) === 1;
  }

  /** Appelé par MQTT Manager : [racine => [clé produit => [appareil => [sous-topics...]]]]. */
  public static function handleMqttMessage($_message) {
    if (!isset($_message[self::MQTT_ROOT]) || !is_array($_message[self::MQTT_ROOT])) {
      return;
    }
    foreach ($_message[self::MQTT_ROOT] as $productKey => $devices) {
      if (!self::validId($productKey) || !is_array($devices)) {
        continue;
      }
      foreach ($devices as $deviceId => $topics) {
        if (!self::validId($deviceId) || !isset($topics['properties']['report']) || !is_array($topics['properties']['report'])) {
          continue;
        }
        try {
          self::mqttReport($productKey, $deviceId, $topics['properties']['report']);
        } catch (Throwable $e) {
          log::add('zendure', 'debug', 'MQTT ' . $productKey . ' : ' . $e->getMessage());
        }
      }
    }
  }

  /** Fusionne un rapport (souvent partiel) et l'applique à l'équipement, au plus toutes les MQTT_APPLY secondes. */
  public static function mqttReport($_productKey, $_deviceId, $_report, $_now = null) {
    $now = $_now === null ? time() : $_now;
    $key = 'zendure::mqtt::' . $_productKey . '::' . $_deviceId;
    $state = cache::byKey($key)->getValue(null);
    if (!is_array($state)) {
      $state = array('properties' => array(), 'packs' => array(), 'product' => '', 'seen' => 0, 'applied' => 0);
    }
    if (isset($_report['properties']) && is_array($_report['properties'])) {
      foreach ($_report['properties'] as $name => $value) {
        if (is_string($name) && strlen($name) <= 40 && (is_numeric($value) || is_string($value))) {
          $state['properties'][$name] = $value;
        }
      }
    }
    if (isset($_report['packData']) && is_array($_report['packData'])) {
      foreach ($_report['packData'] as $pack) {
        if (is_array($pack) && isset($pack['sn']) && is_string($pack['sn']) && preg_match('/^[A-Za-z0-9_-]{4,40}$/D', $pack['sn'])) {
          $state['packs'][$pack['sn']] = array_merge(isset($state['packs'][$pack['sn']]) ? $state['packs'][$pack['sn']] : array(), $pack);
        }
      }
    }
    if (isset($_report['product']) && is_string($_report['product'])) {
      $state['product'] = $_report['product'];
    }
    $state['seen'] = $now;
    $eqLogic = self::byMqttId($_productKey, $_deviceId);
    $apply = is_object($eqLogic) && $eqLogic->getIsEnable() == 1 && ($now - $state['applied'] >= self::MQTT_APPLY || $now < $state['applied']);
    if ($apply) {
      $state['applied'] = $now;
    }
    cache::set($key, $state);
    // Appareils vus, proposés par « Rechercher »
    $seen = cache::byKey('zendure::mqtt::seen')->getValue(array());
    $seen = is_array($seen) ? $seen : array();
    $seen[$_productKey . '/' . $_deviceId] = $now;
    cache::set('zendure::mqtt::seen', array_slice($seen, -20, null, true));
    if ($apply) {
      $eqLogic->applyMqtt($state);
    }
  }

  public static function byMqttId($_productKey, $_deviceId) {
    foreach (eqLogic::byType('zendure') as $eqLogic) {
      if ($eqLogic->isMqtt() && $eqLogic->getConfiguration('productKey') == $_productKey && $eqLogic->getConfiguration('deviceId') == $_deviceId) {
        return $eqLogic;
      }
    }
    return null;
  }

  private function applyMqtt($_state) {
    $this->applyReport(array(
      'sn' => $this->getConfiguration('deviceId'),
      'product' => $_state['product'],
      'properties' => $_state['properties'],
      // Pas de liste tant qu'aucune batterie n'a été annoncée : la présence n'est pas jugée
      'packData' => count($_state['packs']) > 0 ? array_values($_state['packs']) : null
    ));
  }

  /** Plus de message depuis MQTT_SILENCE : hors ligne (une seule fois). */
  public function checkMqttSilence() {
    $state = cache::byKey('zendure::mqtt::' . $this->getConfiguration('productKey') . '::' . $this->getConfiguration('deviceId'))->getValue(null);
    $seen = is_array($state) && isset($state['seen']) ? $state['seen'] : 0;
    if (time() - $seen > self::MQTT_SILENCE) {
      $this->setOffline(__('aucun message MQTT depuis plus de 10 minutes', __FILE__));
    }
  }

  /** Appareils MQTT vus récemment et pas encore ajoutés : [jeton, nom]. */
  public static function mqttCandidates() {
    $list = array();
    $seen = cache::byKey('zendure::mqtt::seen')->getValue(array());
    foreach (is_array($seen) ? $seen : array() as $id => $time) {
      list($productKey, $deviceId) = explode('/', $id);
      if (time() - $time > 3600 || is_object(self::byMqttId($productKey, $deviceId))) {
        continue;
      }
      $list[] = array('token' => substr(sha1($id), 0, 16), 'name' => (isset(self::$_mqttModels[$productKey]) ? self::$_mqttModels[$productKey] : 'Zendure ' . $productKey) . ' ' . substr($deviceId, -4));
    }
    return $list;
  }

  /** Crée l'équipement d'un appareil MQTT désigné par son jeton ; lecture seule. */
  public static function addMqttDevice($_token) {
    $seen = cache::byKey('zendure::mqtt::seen')->getValue(array());
    foreach (is_array($seen) ? $seen : array() as $id => $time) {
      if (!is_string($_token) || !hash_equals(substr(sha1($id), 0, 16), $_token)) {
        continue;
      }
      list($productKey, $deviceId) = explode('/', $id);
      if (is_object(self::byMqttId($productKey, $deviceId))) {
        throw new Exception(__('Cet appareil existe déjà', __FILE__));
      }
      $eqLogic = new zendure();
      $eqLogic->setName((isset(self::$_mqttModels[$productKey]) ? self::$_mqttModels[$productKey] : 'Zendure') . ' ' . substr($deviceId, -4));
      $eqLogic->setEqType_name('zendure');
      $eqLogic->setIsEnable(1);
      $eqLogic->setIsVisible(1);
      $eqLogic->setCategory('energy', 1);
      $eqLogic->setConfiguration('transport', 'mqtt');
      $eqLogic->setConfiguration('productKey', $productKey);
      $eqLogic->setConfiguration('deviceId', $deviceId);
      $eqLogic->setConfiguration('product', isset(self::$_mqttModels[$productKey]) ? self::$_mqttModels[$productKey] : '');
      $eqLogic->save();
      return $eqLogic;
    }
    throw new Exception(__('Appareil introuvable : relancez la recherche', __FILE__));
  }

  private function applyReport($data) {
    $sn = isset($data['sn']) && is_string($data['sn']) ? $data['sn'] : '';
    if (!$this->isMqtt()) {
      $this->saveIdentity($sn, isset($data['product']) && is_string($data['product']) ? $data['product'] : '');
    }

    $properties = self::normalizeSoc($data['properties']);
    foreach (self::$_properties as $key => $definition) {
      if (array_key_exists($key, $properties)) {
        $this->setValue($key, $definition, $properties[$key]);
      }
    }
    if ($this->getConfiguration('control', 0) == 1) {
      $this->ensureActions($properties);
    }
    $this->updateCalibration($sn, $properties);
    // Positif en charge, négatif en décharge
    if (isset($properties['outputPackPower'], $properties['packInputPower'])
      && is_numeric($properties['outputPackPower']) && is_numeric($properties['packInputPower'])) {
      $this->checkAndUpdateCmd('batteryPower', $properties['outputPackPower'] - $properties['packInputPower']);
    }
    $packs = isset($data['packData']) && is_array($data['packData']) ? $data['packData'] : array();
    $seen = array();
    foreach ($packs as $pack) {
      if (!is_array($pack) || !isset($pack['sn']) || !is_string($pack['sn']) || !preg_match('/^[A-Za-z0-9_-]{4,40}$/D', $pack['sn'])) {
        continue;
      }
      $seen[] = $pack['sn'];
      if (isset($pack['maxVol'], $pack['minVol']) && is_numeric($pack['maxVol']) && is_numeric($pack['minVol']) && $pack['minVol'] > 0) {
        $pack['cellDelta'] = $pack['maxVol'] - $pack['minVol'];
      }
      foreach (self::$_packProperties as $key => $definition) {
        if (array_key_exists($key, $pack)) {
          $this->setValue('pack::' . $pack['sn'] . '::' . $key, $definition, $pack[$key], 'Batterie ' . substr($pack['sn'], -4) . ' ');
        }
      }
    }
    // Liste manquante, ou vide alors que l'appareil annonce des batteries : on ne conclut rien
    $packNum = isset($properties['packNum']) && is_numeric($properties['packNum']) ? (int) $properties['packNum'] : 0;
    if (isset($data['packData']) && is_array($data['packData']) && (count($seen) > 0 || $packNum == 0)) {
      $this->updatePresence($seen);
    }
    $this->updateEnergy($sn, $properties, $seen);
    $this->syncPackCmdNames();
    if ($this->getCache('offline', 0) == 1) {
      log::add('zendure', 'info', $this->getHumanName() . ' : ' . __('de nouveau joignable', __FILE__));
      $this->setCache('offline', 0);
    }
    $this->checkAndUpdateCmd('online', 1);
  }

  /** Widget JavaScript (desktop/js/widget.js) dans le cadre standard de Jeedom, bureau et mobile */
  public function toHtml($_version = 'dashboard') {
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $version = jeedom::versionAlias($_version);
    $data = array('info' => array(), 'packs' => array(), 'mobile' => $version == 'mobile');
    $packs = array();
    foreach ($this->getCmd('info') as $cmd) {
      $key = $cmd->getLogicalId();
      if (preg_match('/^pack::([A-Za-z0-9_-]{4,40})::(\w+)$/', $key, $m)) {
        // Le numéro de série complet n'est pas envoyé à la page
        if (!isset($packs[$m[1]])) {
          $packs[$m[1]] = 'p' . count($packs);
          $data['packs'][] = array('key' => $packs[$m[1]], 'label' => $this->getPackName($m[1]));
        }
        $key = $packs[$m[1]] . '.' . $m[2];
      }
      $data['info'][$key] = array('id' => intval($cmd->getId()), 'value' => $cmd->execCmd(), 'history' => $cmd->getIsHistorized() == 1);
    }
    usort($data['packs'], function ($a, $b) {
      return strnatcasecmp($a['label'], $b['label']);
    });
    // Boutons : pilotage autorisé et utilisateur ayant le droit d'exécuter
    if ($this->getConfiguration('control', 0) == 1 && $this->hasRight('x')) {
      $data['actions'] = array();
      foreach (array('charge', 'discharge', 'stop', 'refresh') as $action) {
        $cmd = $this->getCmd('action', $action);
        if (is_object($cmd)) {
          $data['actions'][$action] = array('id' => intval($cmd->getId()), 'max' => intval($cmd->getConfiguration('maxValue', 0)));
        }
      }
    }
    $id = 'zendureW' . $this->getId() . '_' . mt_rand();
    $replace['#cmd#'] = '<div class="zw" id="' . $id . '"></div><script>' . file_get_contents(__DIR__ . '/../../desktop/js/widget.js')
      . "\nzendureWidget.init(" . json_encode($id) . ', ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>';
    $replace['#eqLogic_class#'] = 'eqLogic_layout_default';
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
  }

  /** Numéros de série des batteries ayant des commandes sur cet équipement. */
  private function getKnownPacks() {
    $known = array();
    foreach ($this->getCmd('info') as $cmd) {
      if (preg_match('/^pack::([A-Za-z0-9_-]{4,40})::/', $cmd->getLogicalId(), $m)) {
        $known[$m[1]] = $m[1];
      }
    }
    return array_values($known);
  }

  /** Modèle déduit du numéro de série, comme l'intégration officielle Zendure-HA ; vide si inconnu. */
  public static function packModel($_sn) {
    $fourth = substr($_sn, 3, 1);
    switch (substr($_sn, 0, 1)) {
      case 'A':
        return $fourth == '3' ? 'AIO2400' : 'AB1000';
      case 'B':
        return 'AB1000S';
      case 'C':
        return 'AB2000' . ($fourth == 'F' ? 'S' : ($fourth == 'E' ? 'X' : ''));
      case 'F':
        return 'AB3000';
      case 'G':
        return 'AB3000L';
      case 'J':
        return 'I2400';
    }
    return '';
  }

  /** Nom choisi par l'utilisateur, sinon modèle (numéroté si plusieurs), sinon fin du numéro de série. */
  public function getPackName($_sn) {
    $name = $this->getConfiguration('packName::' . $_sn);
    if (is_string($name) && $name != '') {
      return $name;
    }
    $model = self::packModel($_sn);
    if ($model == '') {
      return 'Batterie ' . substr($_sn, -4);
    }
    $same = array();
    foreach ($this->getKnownPacks() as $sn) {
      if (self::packModel((string) $sn) == $model) {
        $same[] = (string) $sn;
      }
    }
    sort($same, SORT_STRING);
    $rank = array_search((string) $_sn, $same, true);
    return $model . (count($same) > 1 && $rank !== false ? ' n°' . ($rank + 1) : '');
  }

  /**
   * Nomme les commandes des batteries d'après le nom de la batterie.
   * Une commande renommée par l'utilisateur n'est jamais modifiée.
   */
  public function syncPackCmdNames() {
    $suffixes = array('present' => 'présente');
    foreach (self::$_packProperties as $key => $definition) {
      $suffixes[$key] = $definition[0];
    }
    $taken = array();
    foreach ($this->getCmd() as $cmd) {
      $taken[$cmd->getName()] = true;
    }
    $rename = array();
    foreach ($this->getCmd('info') as $cmd) {
      if (!preg_match('/^pack::([A-Za-z0-9_-]{4,40})::(\w+)$/D', $cmd->getLogicalId(), $m) || !isset($suffixes[$m[2]])) {
        continue;
      }
      $current = $cmd->getName();
      // Noms déjà donnés par le plugin : « Batterie 0126 niveau », « AB2000X n°1 niveau », avec ou sans numéro de série
      $pattern = '/^(Batterie ' . preg_quote(substr($m[1], -4), '/') . '|(AIO|AB|I)\d{4}[A-Z]?( n°\d+)?) ' . preg_quote($suffixes[$m[2]], '/') . '( \(' . preg_quote($m[1], '/') . '\))?$/Du';
      if ($current != $cmd->getConfiguration('autoName') && !preg_match($pattern, $current)) {
        continue;
      }
      $clean = new zendureCmd();
      $clean->setName($this->getPackName($m[1]) . ' ' . $suffixes[$m[2]]);
      $rename[] = array('cmd' => $cmd, 'sn' => $m[1], 'name' => $clean->getName());
      unset($taken[$current]);
    }
    // Nom final de chacune, sans doublon
    $todo = array();
    foreach ($rename as $item) {
      if (isset($taken[$item['name']])) {
        $item['name'] .= ' (' . $item['sn'] . ')';
      }
      $taken[$item['name']] = true;
      if ($item['cmd']->getName() != $item['name'] || $item['cmd']->getConfiguration('autoName') != $item['name']) {
        $todo[] = $item;
      }
    }
    // Deux commandes peuvent échanger leurs noms : passage par un nom provisoire
    $current = array();
    foreach ($todo as $item) {
      $current[$item['cmd']->getName()] = $item['cmd']->getId();
    }
    foreach ($todo as $item) {
      if (isset($current[$item['name']]) && $current[$item['name']] != $item['cmd']->getId()) {
        $item['cmd']->setName('zendure ' . $item['cmd']->getId());
        $item['cmd']->setConfiguration('autoName', $item['cmd']->getName());
        $item['cmd']->save();
      }
    }
    foreach ($todo as $item) {
      $item['cmd']->setName($item['name']);
      $item['cmd']->setConfiguration('autoName', $item['name']);
      $item['cmd']->save();
    }
    if (count($todo) > 0) {
      $this->_cmds = array();
    }
    return count($todo);
  }

  /** Une batterie est absente après MISSING_READS lectures réussies sans elle. */
  private function updatePresence($_seen) {
    foreach (array_unique(array_merge($this->getKnownPacks(), $_seen)) as $sn) {
      $id = 'pack::' . $sn . '::present';
      $this->ensureCmd($id, 'Batterie ' . substr($sn, -4) . ' présente', 'info', 'binary', '', 0, 0);
      $missing = in_array($sn, $_seen, true) ? 0 : min(self::MISSING_READS, (int) $this->getCache('packMissing::' . $sn, 0) + 1);
      $this->setCache('packMissing::' . $sn, $missing);
      if ($missing == 0) {
        $this->checkAndUpdateCmd($id, 1);
      } elseif ($missing == self::MISSING_READS) {
        $cmd = $this->getCmd('info', $id);
        if ($cmd->execCmd() !== 0 && $cmd->execCmd() !== '0') {
          log::add('zendure', 'warning', $this->getHumanName() . ' : ' . __('batterie absente', __FILE__) . ' ' . substr($sn, -4));
        }
        $this->checkAndUpdateCmd($id, 0);
      }
    }
  }

  /** Batteries absentes : numéro de série => nombre de commandes. */
  public function getAbsentPacks() {
    $absent = array();
    foreach ($this->getKnownPacks() as $sn) {
      $cmd = $this->getCmd('info', 'pack::' . $sn . '::present');
      if (is_object($cmd) && (string) $cmd->execCmd() === '0' && (int) $this->getCache('packMissing::' . $sn, 0) >= self::MISSING_READS) {
        $absent[$sn] = count($this->getPackCmds($sn));
      }
    }
    return $absent;
  }

  private function getPackCmds($_sn) {
    $cmds = array();
    foreach ($this->getCmd('info') as $cmd) {
      if (strpos($cmd->getLogicalId(), 'pack::' . $_sn . '::') === 0) {
        $cmds[] = $cmd;
      }
    }
    return $cmds;
  }

  /** Supprime les commandes des batteries demandées, seulement si elles sont toujours absentes. */
  public function removeAbsentPacks($_sns) {
    $removed = 0;
    foreach (array_intersect(array_map('strval', array_keys($this->getAbsentPacks())), $_sns) as $sn) {
      foreach ($this->getPackCmds($sn) as $cmd) {
        $cmd->remove();
        $removed++;
      }
      $this->setCache('packMissing::' . $sn, 0);
      $this->setConfiguration('packName::' . $sn, null);
    }
    if ($removed > 0) {
      $this->save(true);
    }
    // getCmd garde les commandes en mémoire, même supprimées
    $this->_cmds = array();
    return $removed;
  }

  /*     * ****************************Actions****************************** */

  /** Actions de pilotage : [nom, sous-type, commande info liée, unité]. */
  public static $_actions = array(
    'charge' => array('Charger à', 'slider', 'inputLimit', 'W'),
    'discharge' => array('Décharger à', 'slider', 'outputLimit', 'W'),
    'set_outputLimit' => array('Régler limite de sortie', 'slider', 'outputLimit', 'W'),
    'set_inputLimit' => array('Régler limite de charge', 'slider', 'inputLimit', 'W'),
    'set_acMode' => array('Choisir mode AC', 'select', 'acMode', ''),
    'set_socSet' => array('Régler seuil haut', 'slider', 'socSet', '%'),
    'set_minSoc' => array('Régler seuil bas', 'slider', 'minSoc', '%'),
    'stop' => array('Arrêter', 'other', '', '')
  );

  /** Bornes [min, max] d'un réglage, d'après ce que l'appareil annonce ; null si inconnues. */
  public static function bounds($_key, $_properties) {
    $limits = array('outputLimit' => 'inverseMaxPower', 'inputLimit' => 'chargeMaxLimit');
    if (isset($limits[$_key])) {
      $max = isset($_properties[$limits[$_key]]) ? $_properties[$limits[$_key]] : null;
      return is_numeric($max) && $max > 0 ? array(0, (int) $max) : null;
    }
    $fixed = array('acMode' => array(1, 2), 'socSet' => array(70, 100), 'minSoc' => array(0, 50));
    return isset($fixed[$_key]) ? $fixed[$_key] : null;
  }

  /** Crée les actions des réglages présents sur l'appareil ; $_properties : seuils en %. */
  private function ensureActions($_properties) {
    foreach (self::$_actions as $id => $definition) {
      list($name, $subType, $info, $unit) = $definition;
      $bounds = $info == '' ? null : self::bounds($info, $_properties);
      if (is_object($this->getCmd('action', $id)) || ($info != '' && (!isset($_properties[$info]) || $bounds === null))) {
        continue;
      }
      $this->ensureCmd($id, $name, 'action', $subType, $unit, 0, 0);
      $cmd = $this->getCmd('action', $id);
      if ($subType == 'slider') {
        $cmd->setConfiguration('minValue', $bounds[0]);
        $cmd->setConfiguration('maxValue', $bounds[1]);
      } elseif ($subType == 'select') {
        $cmd->setConfiguration('listValue', '1|Charge;2|Décharge');
      }
      $linked = $info == '' ? null : $this->getCmd('info', $info);
      if (is_object($linked)) {
        $cmd->setValue($linked->getId());
      }
      $cmd->save();
    }
  }

  /** Exécute une action de pilotage (clé de $_actions). */
  public function order($_action, $_value = null) {
    if ($this->isMqtt()) {
      throw new Exception(__('Pilotage non disponible pour cet appareil (MQTT, lecture seule)', __FILE__));
    }
    if (!isset(self::$_actions[$_action])) {
      throw new Exception(__('Action inconnue', __FILE__));
    }
    if ($this->getIsEnable() != 1 || $this->getConfiguration('control', 0) != 1) {
      throw new Exception(__('Pilotage désactivé sur cet équipement', __FILE__));
    }
    // Un seul ordre à la fois par appareil
    $lock = fopen(jeedom::getTmpFolder('zendure') . '/order_' . intval($this->getId()), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
      throw new Exception(__('Verrou indisponible', __FILE__));
    }
    try {
      $this->runOrder($_action, $_value);
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }
  }

  private function runOrder($_action, $_value) {
    $data = $this->readReport();
    $sn = isset($data['sn']) && is_string($data['sn']) ? $data['sn'] : '';
    if ($sn == '' || $sn != $this->getConfiguration('sn')) {
      throw new Exception(__('Appareil non identifié : ordre refusé', __FILE__));
    }
    $write = $this->buildOrder($_action, $_value, $data['properties']);
    log::add('zendure', 'info', $this->getHumanName() . ' : ' . __('ordre', __FILE__) . ' ' . json_encode($write));
    $error = '';
    try {
      zendureApi::write($this->getConfiguration('host'), $sn, $write);
    } catch (Exception $e) {
      // L'ordre a pu passer malgré l'erreur : la relecture tranche, sans jamais renvoyer l'ordre
      $error = $e->getMessage();
    }
    $expected = $write;
    unset($expected['smartMode']);
    $wrong = array();
    for ($i = 0; $i < self::CONFIRM_READS; $i++) {
      sleep(1);
      try {
        $data = $this->readReport();
      } catch (Exception $e) {
        $wrong = array($e->getMessage());
        continue;
      }
      $wrong = array();
      foreach ($expected as $key => $value) {
        $read = isset($data['properties'][$key]) ? $data['properties'][$key] : null;
        if (!is_numeric($read) || (int) $read !== $value) {
          $wrong[] = $key . ' = ' . json_encode($read) . ' (' . __('attendu', __FILE__) . ' ' . $value . ')';
        }
      }
      if (count($wrong) == 0) {
        break;
      }
    }
    if (count($wrong) > 0) {
      $message = __('Ordre non confirmé', __FILE__) . ' : ' . implode(', ', $wrong) . ($error == '' ? '' : ' - ' . $error);
      log::add('zendure', 'error', $this->getHumanName() . ' : ' . $message);
      throw new Exception($message);
    }
    $this->applyReport($data);
  }

  /** Propriétés à écrire, dans l'unité de l'appareil ; $_raw : propriétés brutes qu'il vient d'envoyer. */
  private function buildOrder($_action, $_value, $_raw) {
    if ($_action == 'stop') {
      // Comme Zendure-HA : réglages mémorisés à l'arrêt, sauf si la prise secours consomme
      $offGrid = isset($_raw['gridOffPower']) && is_numeric($_raw['gridOffPower']) ? $_raw['gridOffPower'] : 0;
      return array('smartMode' => $offGrid == 0 ? 0 : 1, 'acMode' => 2, 'outputLimit' => 0, 'inputLimit' => 0);
    }
    $key = self::$_actions[$_action][2];
    $properties = self::normalizeSoc($_raw);
    if (!isset($properties[$key])) {
      throw new Exception(__('Réglage absent de cet appareil', __FILE__));
    }
    $bounds = self::bounds($key, $properties);
    if ($bounds === null) {
      throw new Exception(__('Limites inconnues : ordre refusé', __FILE__));
    }
    if (filter_var($_value, FILTER_VALIDATE_INT) === false) {
      throw new Exception(__('Valeur entière attendue', __FILE__));
    }
    $value = (int) $_value;
    if ($value < $bounds[0] || $value > $bounds[1]) {
      throw new Exception(__('Valeur hors limites', __FILE__) . ' : ' . $value . ' (' . $bounds[0] . ' - ' . $bounds[1] . ')');
    }
    if ($key == 'socSet' || $key == 'minSoc') {
      $tenths = isset($_raw['socSet']) && is_numeric($_raw['socSet']) && $_raw['socSet'] > 100;
      if (!$tenths && $key == 'minSoc' && !isset($_raw['socSet'])) {
        throw new Exception(__('Unité des seuils inconnue : ordre refusé', __FILE__));
      }
      return array($key => $tenths ? $value * 10 : $value);
    }
    // Ordre complet : mode et les deux limites ensemble, comme Zendure-HA
    if ($_action == 'charge' || $_action == 'discharge') {
      if ($value == 0) {
        return $this->buildOrder('stop', null, $_raw);
      }
      return $_action == 'charge'
        ? array('smartMode' => 1, 'acMode' => 1, 'outputLimit' => 0, 'inputLimit' => $value)
        : array('smartMode' => 1, 'acMode' => 2, 'outputLimit' => $value, 'inputLimit' => 0);
    }
    // smartMode 1 : pas d'écriture en mémoire flash
    return array('smartMode' => 1, $key => $value);
  }

  /**
   * Date de la dernière charge complète et prochaine calibration estimée.
   * L'appareil n'annonce pas cette date : même estimation que Zendure-HA (30 jours après un niveau à 100 %
   * ou la fin d'une calibration). Conservée par numéro de série.
   */
  public function updateCalibration($_sn, $_properties, $_now = null) {
    if ($_sn == '') {
      return;
    }
    $now = $_now === null ? time() : $_now;
    $key = 'lastFull::' . $_sn;
    $last = (int) config::byKey($key, 'zendure', 0);
    $status = isset($_properties['socStatus']) && is_numeric($_properties['socStatus']) ? (int) $_properties['socStatus'] : null;
    $previous = $this->getCache('socStatus', null);
    $full = isset($_properties['electricLevel']) && is_numeric($_properties['electricLevel']) && $_properties['electricLevel'] >= 100;
    $ended = $status === 0 && (string) $previous === '1';
    if ($status !== null) {
      $this->setCache('socStatus', $status);
    }
    // À 100 % pendant des heures : une écriture toutes les 30 minutes suffit
    if ($ended || ($full && ($last == 0 || $now - $last >= 1800))) {
      $last = $now;
      config::save($key, $last, 'zendure');
    }
    $this->ensureCmd('lastFull', 'Dernière charge complète', 'info', 'string', '', 0, 0);
    $this->ensureCmd('nextCalibration', 'Prochaine calibration (estimée)', 'info', 'string', '', 0, 0);
    $this->ensureCmd('calibrationDays', 'Jours avant calibration (estimés)', 'info', 'numeric', 'j', 0, 0);
    if ($last > 0) {
      $next = $last + self::CALIBRATION_DAYS * 86400;
      $this->checkAndUpdateCmd('lastFull', date('Y-m-d H:i', $last));
      $this->checkAndUpdateCmd('nextCalibration', date('Y-m-d', $next));
      $this->checkAndUpdateCmd('calibrationDays', (int) floor(($next - $now) / 86400));
    }
  }

  /*     * ****************************Energie****************************** */

  // clé => [nom de commande, propriété de puissance]
  public static $_energies = array(
    'energyCharge' => array('Energie chargée', 'outputPackPower'),
    'energyDischarge' => array('Energie déchargée', 'packInputPower'),
    'energySolar' => array('Energie solaire', 'solarInputPower'),
    'energyHome' => array('Energie vers maison', 'outputHomePower'),
    'energyGrid' => array('Energie du secteur', 'gridInputPower')
  );

  /** Capacité en kWh d'après le modèle, comme Zendure-HA ; 0 si inconnue. */
  public static function packCapacity($_sn) {
    $capacities = array('AIO2400' => 2.4, 'AB1000' => 0.96, 'AB1000S' => 0.96, 'AB2000' => 1.92, 'AB2000S' => 1.92,
      'AB2000X' => 1.92, 'AB3000' => 2.88, 'AB3000L' => 2.88, 'I2400' => 2.4);
    $model = self::packModel($_sn);
    return isset($capacities[$model]) ? $capacities[$model] : 0;
  }

  /**
   * Compteurs d'énergie calculés à partir des puissances lues (l'appareil ne les fournit pas), énergie disponible,
   * temps restant et rendement estimés. Un trou de lecture de plus de MAX_GAP n'est pas compté.
   */
  public function updateEnergy($_sn, $_properties, $_packs, $_now = null) {
    if ($_sn == '') {
      return;
    }
    $now = $_now === null ? microtime(true) : $_now;
    $numeric = function ($_key) use ($_properties) {
      return isset($_properties[$_key]) && is_numeric($_properties[$_key]) ? (float) $_properties[$_key] : null;
    };
    // Cron et rafraîchissement manuel simultanés : ne pas compter deux fois le même intervalle
    $lock = fopen(jeedom::getTmpFolder('zendure') . '/energy_' . intval($this->getId()), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
      return;
    }
    try {
      $key = 'energy::' . $_sn;
      $state = cache::byKey('zendure::' . $key)->getValue(null);
      if (!is_array($state)) {
        // config::byKey décode lui-même le JSON
        $state = config::byKey($key, 'zendure', '', true);
        $state = is_array($state) && isset($state['total'], $state['power'], $state['time'], $state['saved']) ? $state : array('total' => array(), 'power' => array(), 'time' => 0, 'saved' => 0);
      }
      $gap = $now - $state['time'];
      if ($gap < 0) {
        $gap = self::MAX_GAP + 1;
      }
      foreach (self::$_energies as $id => $definition) {
        $power = $numeric($definition[1]);
        if ($power === null) {
          unset($state['power'][$id]);
          continue;
        }
        $power = max(0, $power);
        if (!isset($state['total'][$id])) {
          $state['total'][$id] = 0;
        }
        if (isset($state['power'][$id]) && $gap <= self::MAX_GAP) {
          $state['total'][$id] += ($state['power'][$id] + $power) / 2 * $gap / 3600000;
        }
        $state['power'][$id] = $power;
      }
      $state['time'] = $now;

      $level = $numeric('electricLevel');
      $capacity = 0;
      foreach ($_packs as $sn) {
        $one = self::packCapacity($sn);
        if ($one == 0) {
          $capacity = 0;
          break;
        }
        $capacity += $one;
      }
      // Autre jeu de batteries : le rendement repart de zéro
      if ($capacity > 0 && $level !== null && (!isset($state['ref']['capacity']) || abs($state['ref']['capacity'] - $capacity) > 0.01)) {
        $state['ref'] = array('capacity' => $capacity, 'level' => $level,
          'charge' => isset($state['total']['energyCharge']) ? $state['total']['energyCharge'] : 0,
          'discharge' => isset($state['total']['energyDischarge']) ? $state['total']['energyDischarge'] : 0);
      }
      if ($now - $state['saved'] >= 300 || $now < $state['saved']) {
        $state['saved'] = $now;
        config::save($key, json_encode($state), 'zendure');
      }
      cache::set('zendure::' . $key, $state);
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }

    foreach (self::$_energies as $id => $definition) {
      if (isset($state['total'][$id])) {
        $this->ensureCmd($id, $definition[0], 'info', 'numeric', 'kWh', 0, 1);
        $cmd = $this->getCmd('info', $id);
        if (is_object($cmd) && $cmd->getConfiguration('historizeMode') == '') {
          $cmd->setConfiguration('historizeMode', 'max');
          $cmd->save();
        }
        $this->checkAndUpdateCmd($id, round($state['total'][$id], 3));
      }
    }
    if ($capacity == 0 || $level === null) {
      return;
    }
    $min = $numeric('minSoc');
    $max = $numeric('socSet');
    $this->ensureCmd('capacity', 'Capacité totale', 'info', 'numeric', 'kWh', 0, 0);
    $this->checkAndUpdateCmd('capacity', round($capacity, 2));
    if ($min !== null) {
      $this->ensureCmd('availableEnergy', 'Energie disponible', 'info', 'numeric', 'kWh', 0, 1);
      $this->checkAndUpdateCmd('availableEnergy', round(max(0, $capacity * ($level - $min) / 100), 2));
    }
    $charge = $numeric('outputPackPower');
    $discharge = $numeric('packInputPower');
    if ($min !== null && $max !== null && $charge !== null && $discharge !== null) {
      list($text, $minutes) = self::remaining($capacity, $level, $min, $max, $charge - $discharge);
      $this->ensureCmd('remainingText', 'Temps restant', 'info', 'string', '', 0, 0);
      $this->ensureCmd('remainingMinutes', 'Temps restant (minutes)', 'info', 'numeric', 'min', 0, 0);
      $this->checkAndUpdateCmd('remainingText', $text);
      $this->checkAndUpdateCmd('remainingMinutes', $minutes);
    }
    $efficiency = self::efficiency($state, $capacity, $level);
    if ($efficiency !== null) {
      $this->ensureCmd('efficiency', 'Rendement estimé', 'info', 'numeric', '%', 0, 1);
      $this->checkAndUpdateCmd('efficiency', $efficiency);
    }
  }

  /** [texte, minutes] avant les seuils, à puissance constante ; moins de 20 W : au repos. */
  public static function remaining($_capacity, $_level, $_min, $_max, $_power) {
    if (abs($_power) < 20) {
      return array('Au repos', 0);
    }
    $gap = $_power > 0 ? $_max - $_level : $_level - $_min;
    if ($gap <= 0) {
      return array($_power > 0 ? 'Plein' : 'Au seuil bas', 0);
    }
    $minutes = (int) round($_capacity * 600 * $gap / abs($_power));
    if ($minutes > 5940) {
      return array('Plus de 99 h', 5940);
    }
    return array(($_power > 0 ? 'Plein dans ' : 'Vide dans ') . floor($minutes / 60) . ' h ' . sprintf('%02d', $minutes % 60), $minutes);
  }

  /** Énergie déchargée / énergie chargée, corrigée de ce qui reste stocké ; null tant qu'il n'y a pas 5 kWh. */
  public static function efficiency($_state, $_capacity, $_level) {
    if (!isset($_state['ref'], $_state['total']['energyCharge'], $_state['total']['energyDischarge'])) {
      return null;
    }
    $stored = $_capacity * ($_level - $_state['ref']['level']) / 100;
    $charged = $_state['total']['energyCharge'] - $_state['ref']['charge'] - $stored;
    $discharged = $_state['total']['energyDischarge'] - $_state['ref']['discharge'];
    if ($charged < 5 || $discharged < 5) {
      return null;
    }
    $result = round($discharged / $charged * 100, 1);
    return $result > 0 && $result <= 100 ? $result : null;
  }

  private function saveIdentity($_sn, $_product) {
    if (($_sn == '' || $_sn == $this->getConfiguration('sn')) && ($_product == '' || $_product == $this->getConfiguration('product'))) {
      return;
    }
    if ($_sn != '') {
      $this->setConfiguration('sn', $_sn);
    }
    if ($_product != '') {
      $this->setConfiguration('product', $_product);
    }
    $this->save(true);
  }

  /** Un seul avertissement et une seule mise à jour par panne, pour laisser courir l'alerte de communication. */
  private function setOffline($_message) {
    if ($this->getCache('offline', 0) == 1) {
      return;
    }
    $this->setCache('offline', 1);
    log::add('zendure', 'warning', $this->getHumanName() . ' : ' . $_message);
    $this->checkAndUpdateCmd('online', 0);
  }
}

class zendureCmd extends cmd {
  public function execute($_options = array()) {
    if ($this->getLogicalId() == 'refresh') {
      if ($this->getEqLogic()->isMqtt()) {
        return;
      }
      $this->getEqLogic()->refreshData();
      return;
    }
    if (in_array($this->getLogicalId(), array('reg_pause', 'reg_resume'))) {
      $this->getEqLogic()->setRegulationPause($this->getLogicalId() == 'reg_pause');
      return;
    }
    $actions = zendure::$_actions;
    if (isset($actions[$this->getLogicalId()])) {
      $keys = array('slider' => 'slider', 'select' => 'select');
      $key = isset($keys[$this->getSubType()]) ? $keys[$this->getSubType()] : '';
      $this->getEqLogic()->order($this->getLogicalId(), $key != '' && isset($_options[$key]) ? $_options[$key] : null);
    }
  }
}
