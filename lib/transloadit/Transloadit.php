<?php
namespace transloadit;

class Transloadit{
  public $key      = null;
  public $secret   = null;
  public $endpoint = 'https://api2.transloadit.com';

  public function __construct($attributes = array()) {
    foreach ($attributes as $key => $val) {
      $this->{$key} = $val;
    }
  }

  public function request($options = array(), $execute = true) {
    $options = $options + array(
      'key'      => $this->key,
      'secret'   => $this->secret,
      'endpoint' => $this->endpoint,
    );
    $request = new TransloaditRequest($options);
    return ($execute)
      ? $request->execute()
      : $request;
  }

  public static function response() {
    if (!empty($_POST['transloadit'])) {
      $json = $_POST['transloadit'];
      if (ini_get('magic_quotes_gpc') === '1') {
        $json = stripslashes($json);
      }

      $response = new TransloaditResponse();
      $response->data = json_decode($json, true);
      return $response;
    }

    $assemblyUrl = self::getAssemblyUrl(isset($_GET['assembly_url']) ? $_GET['assembly_url'] : null);
    if ($assemblyUrl) {
      $request = new TransloaditRequest(array(
        'url' => $assemblyUrl,
        // Stay at the checked URL.
        'curlOptions' => array(CURLOPT_FOLLOWLOCATION => false),
      ));
      return $request->execute();
    }
    return false;
  }

  // Returns the HTTPS URL if the value is the URL of an Assembly at Transloadit, otherwise null.
  private static function getAssemblyUrl($value) {
    // Transloadit uses an HTTP URL for the `assembly_url` that it adds to the `redirect_url`.
    $pattern = '~^https?://(api2(?:[.-][a-z0-9-]+)?\.transloadit\.com)/assemblies/([a-z0-9]{32})\z~';
    if (!is_string($value) || !preg_match($pattern, $value, $match)) {
      return null;
    }
    // The HTTP host api2.<instance>.transloadit.com is api2-<instance>.transloadit.com for HTTPS.
    $host = preg_replace('~^api2\.([a-z0-9-]+\.transloadit\.com)\z~', 'api2-$1', $match[1]);
    // Build the URL from the checked parts, so that nothing else reaches cURL.
    return 'https://' . $host . '/assemblies/' . $match[2];
  }

  // Returns the ID as exactly one segment of a path. Only encodes what a segment can't contain.
  private static function encodeId($id) {
    $id = (string) $id;
    if (in_array(str_ireplace('%2e', '.', $id), array('', '.', '..'), true)) {
      throw new \InvalidArgumentException('Invalid ID');
    }
    return preg_replace_callback("/[^A-Za-z0-9\-._~!$&'()*+,;=:@]/", function ($match) {
      return rawurlencode($match[0]);
    }, $id);
  }

  public function createAssemblyForm($options = array()) {
    $out = array();

    $customFormAttributes = array();
    if (array_key_exists('attributes', $options)) {
      $customFormAttributes = $options['attributes'];
      unset($options['attributes']);
    }

    $assembly = $this->request($options + array(
      'method' => 'POST',
      'path'   => '/assemblies',
    ), false);
    $assembly->prepare();

    $formAttributes = array(
      'action'  => $assembly->url,
      'method'  => $assembly->method,
      'enctype' => 'multipart/form-data',
    ) + $customFormAttributes;

    $formAttributeList = array();
    foreach ($formAttributes as $key => $val) {
      $formAttributeList[] = sprintf('%s="%s"', $key, htmlentities($val));
    }

    $out[] = '<form '.join(' ', $formAttributeList).'>';

    foreach ($assembly->fields as $field => $val) {
      $out[] = sprintf(
        '<input type="%s" name="%s" value="%s">',
        'hidden',
        $field,
        htmlentities($val)
      );
    }

    return join("\n", $out);
  }

  public function createAssembly($options) {
    // Before sending our assembly, we ask transloadit to recommend a
    // particular non-busy instance. This is not required, but it
    // can help to get our assembly executed faster.
    $boredInstance = $this->request(array(
      'method' => 'GET',
      'path'   => '/instances/bored',
    ), true);

    $error = $boredInstance->error();
    if ($error) {
      return $error;
    }

    return $this->request($options + array(
      'method'   => 'POST',
      'path'     => '/assemblies',
      'endpoint' => 'https://' . $boredInstance->data['api2_host'],
    ));
  }

  public function deleteAssembly($assembly_id) {
    // Look up the host for this assembly
    $response = $this->request(array(
      'method' => 'GET',
      'path'   => '/assemblies/' . self::encodeId($assembly_id),
    ), true);

    $error = $response->error();
    if ($error) {
      return $error;
    }

    $url = parse_url($response->data['assembly_url']);

    $response = $this->request(array(
      'method' => 'DELETE',
      'path'   => $url['path'],
      'host'   => $url['host'],
    ));

    $error = $response->error();
    if ($error) {
      return $error;
    } else {
      return $response;
    }
  }
}
