<?php
try {
  require_once __DIR__ . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();
  require_once __DIR__ . '/../class/zendure.class.php';

  if (init('action') == 'test') {
    $data = zendureApi::report(init('host'));
    ajax::success(array(
      'product' => isset($data['product']) && is_string($data['product']) ? $data['product'] : '',
      'level' => isset($data['properties']['electricLevel']) && is_numeric($data['properties']['electricLevel']) ? $data['properties']['electricLevel'] + 0 : '?',
      'packs' => isset($data['packData']) && is_array($data['packData']) ? count($data['packData']) : 0
    ));
  }

  if (init('action') == 'absentPacks' || init('action') == 'cleanPacks') {
    $eqLogic = eqLogic::byId(init('id'));
    if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'zendure') {
      throw new Exception(__('Équipement introuvable', __FILE__));
    }
    if (init('action') == 'absentPacks') {
      $list = array();
      foreach ($eqLogic->getAbsentPacks() as $sn => $count) {
        $list[] = array('sn' => (string) $sn, 'count' => $count);
      }
      ajax::success($list);
    }
    $sns = json_decode(init('sns'), true);
    ajax::success($eqLogic->removeAbsentPacks(is_array($sns) ? array_filter($sns, 'is_string') : array()));
  }

  if (init('action') == 'search') {
    $listening = zendure::listenMqtt();
    $list = array();
    foreach (zendureDiscovery::search() as $device) {
      $existing = zendure::findExisting($device['sn'], $device['ip']);
      $list[] = array(
        'ip' => $device['ip'],
        'name' => zendure::productName($device['product']) . ' ' . substr($device['sn'], -4),
        'existing' => is_object($existing) ? $existing->getHumanName() : '',
        'moved' => is_object($existing) && $existing->getConfiguration('host') != $device['ip']
      );
    }
    foreach (zendure::mqttCandidates() as $device) {
      $list[] = array('ip' => 'MQTT', 'token' => $device['token'], 'name' => $device['name'], 'existing' => '', 'moved' => false);
    }
    ajax::success(array('devices' => $list, 'mqtt' => $listening));
  }

  if (init('action') == 'addMqttDevice') {
    ajax::success(zendure::addMqttDevice(init('token'))->getId());
  }

  if (init('action') == 'addDevice') {
    ajax::success(zendure::addDevice(init('ip'))->getId());
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
