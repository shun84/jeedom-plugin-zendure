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

/**
 * Régulation zéro injection, en SIMULATION uniquement : calcule la consigne de chaque appareil à partir
 * du compteur (P1) et l'enregistre dans une commande « Consigne simulée ». Aucun ordre n'est envoyé.
 * Principe repris du Zendure Manager (Zendure-HA, mode « matching »), simplifié.
 */
class zendureRegulation {
  const INTERVAL = 4;          // secondes minimum entre deux calculs
  const POWER_START = 50;      // en dessous, pas de mise en route d'un appareil supplémentaire
  const DEADBAND = 10;         // consigne totale considérée comme nulle
  const FLIP_DELAY = 60;       // délai avant de passer de la décharge à la charge
  const METER_TIMEOUT = 300;   // compteur muet au-delà (secondes) : toutes les consignes simulées à 0
  const DISCHARGE_RAMP = 10;   // points au-dessus du seuil bas sur lesquels le plafond de décharge monte du solaire au maximum

  /** Crée ou supprime l'écoute du compteur selon la configuration. */
  public static function syncListener() {
    self::removeListeners();
    $cmdId = self::meterCmdId();
    if (config::byKey('regulation', 'zendure', 'off') != 'simulation' || $cmdId === null) {
      return false;
    }
    $listener = new listener();
    // Jeedom ne charge seule que la classe principale du plugin : l'écoute passe par elle
    $listener->setClass('zendure');
    $listener->setFunction('onMeter');
    $listener->emptyEvent();
    $listener->addEvent($cmdId);
    $listener->save();
    return true;
  }

  /** Jeedom renvoie une seule écoute à la fois : on boucle jusqu'à n'en plus trouver (ancien nom de classe compris). */
  public static function removeListeners() {
    foreach (array('zendure', 'zendureRegulation') as $class) {
      for ($i = 0; $i < 20 && is_object($listener = listener::byClassAndFunction($class, 'onMeter')); $i++) {
        $listener->remove();
      }
    }
  }

  /** Commande info numérique du compteur, ou null. */
  public static function meterCmdId() {
    // Saisie possible sous la forme #123# ou #[Objet][Equipement][Commande]#
    $id = str_replace('#', '', cmd::humanReadableToCmd((string) config::byKey('meterCmd', 'zendure', '')));
    if (!is_numeric($id)) {
      return null;
    }
    $cmd = cmd::byId($id);
    return is_object($cmd) && $cmd->getType() == 'info' && $cmd->getSubType() == 'numeric' ? (int) $id : null;
  }

  /** Appelé par Jeedom à chaque nouvelle valeur du compteur (positive = consommation sur le réseau). */
  public static function onMeter($_option) {
    if (config::byKey('regulation', 'zendure', 'off') != 'simulation' || !isset($_option['value']) || !is_numeric($_option['value'])) {
      return;
    }
    $lock = fopen(jeedom::getTmpFolder('zendure') . '/regulation', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
      return;
    }
    try {
      $state = cache::byKey('zendure::regulation')->getValue(array());
      $state = is_array($state) ? $state : array();
      $now = microtime(true);
      if (isset($state['time']) && $now - $state['time'] < self::INTERVAL && $now >= $state['time']) {
        return;
      }
      $state['time'] = $now;
      if (!empty($state['meterStale'])) {
        log::add('zendure', 'info', 'Simulation : le compteur envoie de nouveau ses mesures, reprise du calcul');
        unset($state['meterStale']);
      }
      $devices = self::devices();
      $state['offline'] = self::reportOffline($devices, isset($state['offline']) && is_array($state['offline']) ? $state['offline'] : array());
      $result = self::compute((float) $_option['value'], $devices, $state, $now);
      cache::set('zendure::regulation', $result['state']);
      // Tous les appareils activés : un appareil sans données récentes repasse à 0 au lieu de garder sa dernière consigne
      foreach (eqLogic::byType('zendure', true) as $eqLogic) {
        $id = $eqLogic->getId();
        $eqLogic->setSimulation(isset($devices[$id]) && isset($result['targets'][$id]) ? $result['targets'][$id] : 0);
      }
      log::add('zendure', 'debug', 'Simulation : compteur ' . round($_option['value']) . ' W, consigne ' . $result['setpoint'] . ' W, répartition ' . json_encode($result['targets']));
    } catch (Throwable $e) {
      log::add('zendure', 'debug', 'Simulation : ' . $e->getMessage());
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }
  }

  /**
   * Appelé chaque minute : si le compteur n'envoie plus rien depuis METER_TIMEOUT, plus aucun calcul n'a lieu
   * et les consignes resteraient figées. Elles passent à 0, avec un avertissement dans le log (une seule fois).
   */
  public static function watchdog($_now = null) {
    if (config::byKey('regulation', 'zendure', 'off') != 'simulation') {
      return;
    }
    $meterId = self::meterCmdId();
    if ($meterId === null) {
      return;
    }
    $now = $_now === null ? time() : $_now;
    $age = self::meterAge($meterId, $now);
    if ($age !== null && $age <= self::METER_TIMEOUT) {
      return;
    }
    $lock = fopen(jeedom::getTmpFolder('zendure') . '/regulation', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
      return;
    }
    try {
      $state = cache::byKey('zendure::regulation')->getValue(array());
      $state = is_array($state) ? $state : array();
      if (empty($state['meterStale'])) {
        $since = $age === null ? 'jamais reçu' : 'muet depuis ' . round($age / 60) . ' min';
        log::add('zendure', 'warning', 'Simulation : compteur ' . $since . ', consignes simulées mises à 0 jusqu\'à sa prochaine mesure');
        $state['meterStale'] = true;
        cache::set('zendure::regulation', $state);
      }
      foreach (eqLogic::byType('zendure', true) as $eqLogic) {
        $eqLogic->setSimulation(0);
      }
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }
  }

  /** Secondes depuis la dernière mesure reçue du compteur (répétitions comprises), null si aucune. */
  public static function meterAge($_cmdId, $_now) {
    $cmd = cmd::byId($_cmdId);
    if (!is_object($cmd)) {
      return null;
    }
    $collect = strtotime((string) $cmd->getCollectDate());
    return $collect === false ? null : max(0, $_now - $collect);
  }

  /** Signale dans le log les appareils qui disparaissent ou reviennent ; retourne la liste des absents. */
  private static function reportOffline($_devices, $_previous) {
    $offline = array();
    foreach (eqLogic::byType('zendure', true) as $eqLogic) {
      $id = $eqLogic->getId();
      if (isset($_devices[$id])) {
        if (in_array($id, $_previous)) {
          log::add('zendure', 'info', 'Simulation : ' . $eqLogic->getHumanName() . ' de nouveau disponible');
        }
        continue;
      }
      $offline[] = $id;
      if (!in_array($id, $_previous)) {
        log::add('zendure', 'warning', 'Simulation : ' . $eqLogic->getHumanName() . ' sans données récentes, consigne simulée à 0 et ignoré dans le calcul');
      }
    }
    return $offline;
  }

  /** État actuel de chaque appareil activé et en ligne, lu sans rien envoyer. */
  public static function devices() {
    $devices = array();
    foreach (eqLogic::byType('zendure', true) as $eqLogic) {
      try {
        $properties = $eqLogic->liveProperties();
      } catch (Throwable $e) {
        continue;
      }
      if (!is_array($properties)) {
        continue;
      }
      $p = zendure::normalizeSoc($properties);
      $num = function ($_key, $_default = null) use ($p) {
        return isset($p[$_key]) && is_numeric($p[$_key]) ? (float) $p[$_key] : $_default;
      };
      if ($num('electricLevel') === null) {
        continue;
      }
      $devices[$eqLogic->getId()] = array(
        'level' => $num('electricLevel'),
        'min' => $num('minSoc', 10),
        'max' => $num('socSet', 100),
        'in' => $num('gridInputPower', 0),
        'out' => $num('outputHomePower', 0),
        'solar' => $num('solarInputPower', 0),
        'pmax' => $num('inverseMaxPower', $eqLogic->isMqtt() ? 1200 : 800),
        'cmax' => $num('chargeMaxLimit', $num('chargeLimit', $eqLogic->isMqtt() ? 1200 : 800)),
        // En pause : compté dans la consommation de la maison, mais ne reçoit aucune consigne
        'paused' => $eqLogic->isRegulationPaused(),
        // Exclu de la recharge secteur : jamais de consigne de charge, la décharge reste possible
        'gridCharge' => $eqLogic->getConfiguration('noGridCharge', 0) != 1,
        // Batterie pleine : son solaire part vers la maison (option « exportation d'énergie » de Zendure Manager)
        'solarExport' => $eqLogic->getConfiguration('solarExport', 0) == 1
      );
    }
    return $devices;
  }

  /**
   * Consigne totale et répartition. $_meter : puissance au compteur (+ achat, - injection).
   * Retour : setpoint (+ décharge, - charge), targets [id => W], state.
   */
  public static function compute($_meter, $_devices, $_state, $_now) {
    // Ce que la maison consommerait sans les batteries = compteur + ce qu'elles fournissent - ce qu'elles prennent
    $setpoint = $_meter;
    foreach ($_devices as $device) {
      $setpoint += $device['out'] - $device['in'];
    }
    $setpoint = (int) round($setpoint);
    // Batteries pleines qui renvoient leur solaire : cette part est fixe, le reste est réparti normalement
    $exports = self::exports($_devices);
    $devices = $_devices;
    // Remontée depuis le seuil bas : marquée quand la batterie touche son seuil, levée DISCHARGE_RAMP points plus haut.
    // Seule une batterie qui remonte a un plafond de décharge progressif ; le soir, elle se vide à pleine puissance jusqu'au seuil
    $rising = isset($_state['rising']) && is_array($_state['rising']) ? $_state['rising'] : array();
    foreach ($devices as $id => $device) {
      if ($device['level'] <= $device['min']) {
        $rising[$id] = true;
      } elseif ($device['level'] >= $device['min'] + self::DISCHARGE_RAMP) {
        $rising[$id] = false;
      } elseif (!isset($rising[$id])) {
        $rising[$id] = true;
      }
      $devices[$id]['rising'] = $rising[$id];
    }
    $_state['rising'] = array_intersect_key($rising, $devices);
    foreach ($exports as $id => $power) {
      $devices[$id]['pmax'] = max(0, $devices[$id]['pmax'] - $power);
    }
    $rest = $setpoint - array_sum($exports);
    if (abs($rest) < self::DEADBAND) {
      $rest = 0;
    }
    if (abs($setpoint) < self::DEADBAND) {
      $setpoint = 0;
    }
    // Pas de bascule immédiate de la décharge vers la charge (passage d'un nuage...)
    $direction = $rest > 0 ? 1 : ($rest < 0 ? -1 : 0);
    if ($direction < 0 && (!isset($_state['direction']) || $_state['direction'] >= 0)) {
      $_state['chargeSince'] = isset($_state['chargeSince']) ? $_state['chargeSince'] : $_now;
      if ($_now - $_state['chargeSince'] < self::FLIP_DELAY) {
        $_state['direction'] = 0;
        $targets = array_fill_keys(array_keys($_devices), 0);
        foreach ($exports as $id => $power) {
          $targets[$id] = $power;
        }
        ksort($targets);
        return array('setpoint' => $setpoint, 'targets' => $targets, 'state' => $_state);
      }
    }
    if ($direction >= 0) {
      unset($_state['chargeSince']);
    }
    $_state['direction'] = $direction;
    $targets = $direction > 0 ? self::share($rest, $devices, 'discharge') : ($direction < 0 ? self::share($rest, $devices, 'charge') : array());
    foreach ($_devices as $id => $device) {
      $targets[$id] = (isset($targets[$id]) ? $targets[$id] : 0) + (isset($exports[$id]) ? $exports[$id] : 0);
    }
    ksort($targets);
    return array('setpoint' => $setpoint, 'targets' => $targets, 'state' => $_state);
  }

  /** Solaire renvoyé vers la maison par les batteries pleines qui ont l'option (W, plafonné à leur sortie). */
  public static function exports($_devices) {
    $exports = array();
    foreach ($_devices as $id => $device) {
      if (empty($device['paused']) && !empty($device['solarExport']) && $device['level'] >= $device['max'] && $device['solar'] > 0) {
        $exports[$id] = (int) min($device['pmax'], floor($device['solar']));
      }
    }
    return $exports;
  }

  /**
   * Répartition proportionnelle : en décharge selon le niveau, en charge selon la place restante.
   * Plafonnée par appareil ; un appareil qui recevrait moins de POWER_START est écarté si d'autres suffisent.
   */
  public static function share($_setpoint, $_devices, $_mode) {
    $eligible = array();
    foreach ($_devices as $id => $device) {
      if (!empty($device['paused'])) {
        continue;
      }
      if ($_mode == 'discharge' && $device['level'] > $device['min']) {
        // Poids : niveau au-dessus du seuil bas (en points) ; la batterie la plus pleine travaille d'abord, comme Zendure Manager
        // Batterie qui remonte depuis son seuil bas : le plafond monte progressivement de son solaire à sa puissance maximale,
        // comme Zendure Manager qui ménage une batterie presque vide le matin (sans indication, la batterie est considérée comme remontant)
        $above = $device['level'] - $device['min'];
        $cap = $device['pmax'];
        if ($above < self::DISCHARGE_RAMP && (!isset($device['rising']) || $device['rising'])) {
          $solar = min($device['pmax'], max(0, $device['solar']));
          $cap = (int) round($solar + ($device['pmax'] - $solar) * $above / self::DISCHARGE_RAMP);
        }
        $eligible[$id] = array('weight' => max(1, $above), 'cap' => $cap);
      } elseif ($_mode == 'discharge' && $device['solar'] > 0 && $device['level'] >= $device['min']) {
        // Au seuil bas : la batterie ne fournit plus rien, seul le solaire du moment peut passer vers la maison.
        // Sous le seuil (prise secours...), l'appareil garde son solaire pour remonter au seuil : rien ne lui est demandé
        $cap = min($device['pmax'], (int) floor($device['solar']));
        $eligible[$id] = array('weight' => $cap, 'cap' => $cap);
      } elseif ($_mode == 'charge' && $device['level'] < $device['max'] && (!isset($device['gridCharge']) || $device['gridCharge'])) {
        // Charge secteur : seulement la puissance de charge que le solaire de la batterie n'occupe pas déjà
        $room = max(0, (int) floor($device['cmax'] - $device['solar']));
        if ($room > 0) {
          $eligible[$id] = array('weight' => max(1, $device['max'] - $device['level']) * $room, 'cap' => $room);
        }
      }
    }
    $total = abs($_setpoint);
    while (true) {
      $targets = self::proportional($total, $eligible);
      // Écarter le plus petit s'il tourne trop bas et que les autres peuvent prendre sa part
      asort($targets);
      $smallest = key($targets);
      if (count($targets) > 1 && $targets[$smallest] < self::POWER_START) {
        $capacity = 0;
        foreach ($eligible as $id => $e) {
          $capacity += $id == $smallest ? 0 : $e['cap'];
        }
        if ($capacity >= $total) {
          unset($eligible[$smallest]);
          continue;
        }
      }
      break;
    }
    $sign = $_mode == 'discharge' ? 1 : -1;
    foreach ($targets as $id => $value) {
      $targets[$id] = $sign * $value;
    }
    return $targets;
  }

  /** Partage proportionnel aux poids, en respectant les plafonds (répartition du reste). */
  private static function proportional($_total, $_eligible) {
    $targets = array();
    $left = $_total;
    $open = $_eligible;
    while ($left > 0.5 && count($open) > 0) {
      $weights = 0;
      foreach ($open as $e) {
        $weights += $e['weight'];
      }
      $capped = false;
      foreach ($open as $id => $e) {
        $share = $weights > 0 ? $left * $e['weight'] / $weights : $left / count($open);
        if ((isset($targets[$id]) ? $targets[$id] : 0) + $share >= $e['cap']) {
          $left -= $e['cap'] - (isset($targets[$id]) ? $targets[$id] : 0);
          $targets[$id] = $e['cap'];
          unset($open[$id]);
          $capped = true;
        }
      }
      if (!$capped) {
        foreach ($open as $id => $e) {
          $targets[$id] = (isset($targets[$id]) ? $targets[$id] : 0) + ($weights > 0 ? $left * $e['weight'] / $weights : $left / count($open));
        }
        $left = 0;
      }
    }
    foreach ($_eligible as $id => $e) {
      $targets[$id] = (int) round(isset($targets[$id]) ? $targets[$id] : 0);
    }
    // Arrondis : l'écart (1 ou 2 W) va au plus gros qui a encore de la marge
    $gap = (int) round(min($_total, array_sum(array_column($_eligible, 'cap')))) - array_sum($targets);
    arsort($targets);
    foreach ($targets as $id => $value) {
      if ($gap == 0) {
        break;
      }
      $step = $gap > 0 ? min($gap, $_eligible[$id]['cap'] - $value) : max($gap, -$value);
      $targets[$id] += $step;
      $gap -= $step;
    }
    return $targets;
  }
}
