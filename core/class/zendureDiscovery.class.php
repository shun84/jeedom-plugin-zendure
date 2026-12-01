<?php
require_once __DIR__ . '/zendureApi.class.php';

/**
 * Recherche des appareils Zendure sur le réseau local (mDNS).
 * La doc zenSDK annonce le service _zendure._tcp ; les SolarFlow 800 testés s'annoncent en _http._tcp,
 * sous un nom commençant par « Zendure- ».
 */
class zendureDiscovery {
  const SERVICE = '_zendure._tcp.local';
  const SERVICE_HTTP = '_http._tcp.local';
  const MAX_DEVICES = 20;

  /** Appareils trouvés et vérifiés par une lecture : [ip, product, sn]. */
  public static function search() {
    $ips = array_unique(array_merge(self::mdns(), self::avahi()));
    $devices = array();
    foreach (array_slice($ips, 0, self::MAX_DEVICES) as $ip) {
      try {
        $data = zendureApi::report($ip);
      } catch (Exception $e) {
        log::add('zendure', 'debug', 'Recherche, ' . $ip . ' : ' . $e->getMessage());
        continue;
      }
      if (isset($data['sn']) && is_string($data['sn']) && $data['sn'] != '') {
        $devices[$data['sn']] = array(
          'ip' => $ip,
          'product' => isset($data['product']) && is_string($data['product']) ? $data['product'] : '',
          'sn' => $data['sn']
        );
      }
    }
    return array_values($devices);
  }

  /** Adresse IPv4 privée (réseau local), hors boucle locale. */
  public static function isLocal($_ip) {
    return filter_var($_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
      && preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $_ip) === 1;
  }

  /** Requête mDNS envoyée depuis un port quelconque : les appareils répondent directement à ce port. */
  public static function mdns($_target = '224.0.0.251:5353', $_seconds = 4) {
    $socket = @stream_socket_server('udp://0.0.0.0:0', $errno, $error, STREAM_SERVER_BIND);
    if ($socket === false) {
      log::add('zendure', 'debug', 'mDNS : ' . $error);
      return array();
    }
    stream_set_blocking($socket, false);
    $found = array();
    $start = microtime(true);
    $nextSend = 0;
    while (($elapsed = microtime(true) - $start) < $_seconds) {
      // Un paquet UDP peut se perdre (Wi-Fi faible) : une requête par seconde
      if ($elapsed >= $nextSend) {
        @stream_socket_sendto($socket, self::query(self::SERVICE), 0, $_target);
        @stream_socket_sendto($socket, self::query(self::SERVICE_HTTP), 0, $_target);
        $nextSend += 1;
      }
      $read = array($socket);
      $write = null;
      $except = null;
      if (@stream_select($read, $write, $except, 0, 200000) > 0) {
        $packet = @stream_socket_recvfrom($socket, 9000, 0, $from);
        if (is_string($packet) && $packet !== '' && self::isAnswer($packet)) {
          $ip = preg_replace('/:\d+$/', '', (string) $from);
          $found[$ip] = $ip;
        }
      }
    }
    fclose($socket);
    return array_values(array_filter($found, function ($_ip) {
      return self::isLocal($_ip);
    }));
  }

  /** Renfort : avahi-browse, s'il est installé sur la machine. */
  private static function avahi() {
    $found = array();
    $lines = array();
    @exec('command -v avahi-browse >/dev/null 2>&1 && { timeout 6 avahi-browse -rtp _zendure._tcp; timeout 6 avahi-browse -rtp _http._tcp; } 2>/dev/null', $lines);
    foreach ($lines as $line) {
      $parts = explode(';', $line);
      if ($parts[0] == '=' && isset($parts[7]) && self::isLocal($parts[7]) && ($parts[4] == '_zendure._tcp' || stripos($parts[3], 'Zendure-') === 0)) {
        $found[$parts[7]] = $parts[7];
      }
    }
    return array_values($found);
  }

  public static function query($_service = self::SERVICE) {
    $packet = pack('n6', 0, 0, 1, 0, 0, 0);
    foreach (explode('.', $_service) as $label) {
      $packet .= chr(strlen($label)) . $label;
    }
    // Type PTR, classe IN
    return $packet . "\0" . pack('n2', 12, 1);
  }

  /** Vrai si le paquet est une réponse DNS annonçant un appareil Zendure. */
  public static function isAnswer($_packet) {
    if (strlen($_packet) < 12) {
      return false;
    }
    $header = unpack('nid/nflags/nqd/nan/nns/nar', $_packet);
    if (($header['flags'] & 0x8000) == 0) {
      return false;
    }
    $offset = 12;
    for ($i = 0; $i < min($header['qd'], 10); $i++) {
      if (self::name($_packet, $offset) === null) {
        return false;
      }
      $offset += 4;
    }
    for ($i = 0; $i < min($header['an'] + $header['ns'] + $header['ar'], 50); $i++) {
      $name = self::name($_packet, $offset);
      if ($name === null || $offset + 10 > strlen($_packet)) {
        return false;
      }
      $record = unpack('ntype/nclass/Nttl/nlength', substr($_packet, $offset, 10));
      $start = $offset + 10;
      $offset = $start + $record['length'];
      if ($record['type'] != 12) {
        continue;
      }
      if (strcasecmp($name, self::SERVICE) === 0) {
        return true;
      }
      $target = strcasecmp($name, self::SERVICE_HTTP) === 0 ? self::name($_packet, $start) : null;
      if ($target !== null && stripos($target, 'Zendure-') === 0) {
        return true;
      }
    }
    return false;
  }

  /** Lit un nom DNS (avec compression) et avance $_offset ; null si le paquet est invalide. */
  private static function name($_packet, &$_offset) {
    $labels = array();
    $position = $_offset;
    $jumped = false;
    for ($steps = 0; $steps < 64; $steps++) {
      if ($position >= strlen($_packet)) {
        return null;
      }
      $length = ord($_packet[$position]);
      if ($length == 0) {
        if (!$jumped) {
          $_offset = $position + 1;
        }
        return implode('.', $labels);
      }
      if (($length & 0xC0) == 0xC0) {
        if ($position + 1 >= strlen($_packet)) {
          return null;
        }
        if (!$jumped) {
          $_offset = $position + 2;
        }
        $jumped = true;
        $position = (($length & 0x3F) << 8) | ord($_packet[$position + 1]);
        continue;
      }
      if (($length & 0xC0) != 0 || $position + 1 + $length > strlen($_packet)) {
        return null;
      }
      $labels[] = substr($_packet, $position + 1, $length);
      $position += 1 + $length;
    }
    return null;
  }
}
