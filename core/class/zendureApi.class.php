<?php
/**
 * Client de l'API HTTP locale Zendure (zenSDK).
 * https://github.com/Zendure/zenSDK
 */
class zendureApi {
  const MAX_SIZE = 65536;

  /** Adresse IPv4 ou nom d'hôte, port facultatif. Retourne l'adresse nettoyée. */
  public static function checkHost($_host) {
    $host = trim((string) $_host);
    $label = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?';
    if (strlen($host) > 259 || !preg_match('/^(' . $label . '(?:\.' . $label . ')*)(?::(\d{1,5}))?$/D', $host, $m)
      || (preg_match('/^[\d.]+$/D', $m[1]) && !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
      || (isset($m[2]) && ($m[2] < 1 || $m[2] > 65535))) {
      throw new Exception(__('Adresse invalide (attendu : 192.168.1.50)', __FILE__));
    }
    return $host;
  }

  /** $_post : corps JSON à envoyer, null pour une simple lecture. */
  private static function request($_host, $_path, $_post = null) {
    $body = '';
    $ch = curl_init('http://' . self::checkHost($_host) . $_path);
    if ($_post !== null) {
      curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $_post,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Expect:')
      ));
    }
    curl_setopt_array($ch, array(
      CURLOPT_CONNECTTIMEOUT => 3,
      CURLOPT_TIMEOUT => 6,
      CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_PROXY => '',
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
      CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
      CURLOPT_WRITEFUNCTION => function ($_ch, $_data) use (&$body) {
        $body .= $_data;
        return strlen($body) > zendureApi::MAX_SIZE ? 0 : strlen($_data);
      }
    ));
    $ok = curl_exec($ch);
    $error = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($ok === false) {
      throw new Exception(__('Appareil injoignable', __FILE__) . ' : ' . $error);
    }
    if ($code != 200) {
      throw new Exception(__('Réponse HTTP inattendue', __FILE__) . ' : ' . $code);
    }
    return json_decode($body, true);
  }

  /** Écrit des propriétés. L'appelant a déjà vérifié l'appareil et les bornes. */
  public static function write($_host, $_sn, $_properties) {
    $answer = self::request($_host, '/properties/write', json_encode(array('sn' => $_sn, 'properties' => $_properties)));
    if (is_array($answer) && isset($answer['success']) && $answer['success'] === false) {
      throw new Exception(__('Ordre refusé par l\'appareil', __FILE__));
    }
  }

  /** Lit toutes les propriétés de l'appareil. */
  public static function report($_host) {
    $data = self::request($_host, '/properties/report');
    if (!is_array($data) || !isset($data['properties']) || !is_array($data['properties'])) {
      throw new Exception(__('Réponse illisible : appareil non compatible zenSDK ou API locale désactivée', __FILE__));
    }
    return $data;
  }
}
