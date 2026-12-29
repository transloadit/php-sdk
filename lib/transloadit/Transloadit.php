<?php

namespace transloadit;

class Transloadit {
  public $key      = null;
  public $secret   = null;
  public $signatureAlgorithm = 'sha384';
  public $endpoint = 'https://api2.transloadit.com';
  public $rateLimitRetries = null;

  public function __construct($attributes = []) {
    foreach ($attributes as $key => $val) {
      $this->{$key} = $val;
    }
  }

  public function request($options = [], $execute = true) {
    $options = $options + [
      'key'               => $this->key,
      'secret'            => $this->secret,
      'signatureAlgorithm' => $this->signatureAlgorithm,
      'endpoint'          => $this->endpoint,
      'waitForCompletion' => false,
      'rateLimitRetries'  => $this->rateLimitRetries,
    ];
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

    $assemblyUrl = self::getAssemblyUrl($_GET['assembly_url'] ?? null);
    if ($assemblyUrl) {
      $request = new TransloaditRequest([
        'url' => $assemblyUrl,
        // Stay at the checked URL.
        'curlOptions' => [CURLOPT_FOLLOWLOCATION => false],
      ]);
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
    if (in_array(str_ireplace('%2e', '.', $id), ['', '.', '..'], true)) {
      throw new \InvalidArgumentException('Invalid ID');
    }
    return preg_replace_callback("/[^A-Za-z0-9\-._~!$&'()*+,;=:@]/", function ($match) {
      return rawurlencode($match[0]);
    }, $id);
  }

  public function createAssemblyForm($options = []) {
    $out = [];

    $customFormAttributes = [];
    if (array_key_exists('attributes', $options)) {
      $customFormAttributes = $options['attributes'];
      unset($options['attributes']);
    }

    $assembly = $this->request($options + [
      'method' => 'POST',
      'path'   => '/assemblies',
    ], false);
    $assembly->prepare();

    $formAttributes = [
      'action'  => $assembly->url,
      'method'  => $assembly->method,
      'enctype' => 'multipart/form-data',
    ] + $customFormAttributes;

    $formAttributeList = [];
    foreach ($formAttributes as $key => $val) {
      $formAttributeList[] = sprintf('%s="%s"', $key, htmlentities($val));
    }

    $out[] = '<form ' . join(' ', $formAttributeList) . '>';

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
    return $this->request($options + [
      'method' => 'POST',
      'path'   => '/assemblies',
    ]);
  }

  // Leave this in for BC.
  public function getAssembly($assembly_id) {
    $response = $this->request([
      'method' => 'GET',
      'path'   => '/assemblies/' . self::encodeId($assembly_id),
    ], true);

    return $response;
  }

  public function deleteAssembly($assembly_id) {
    return $this->cancelAssembly($assembly_id);
  }

  public function cancelAssembly($assembly_id) {
    // Look up the host for this assembly
    $response = $this->request([
      'method' => 'GET',
      'path'   => '/assemblies/' . self::encodeId($assembly_id),
    ], true);

    $error = $response->error();
    if ($error) {
      return $error;
    }

    $url = parse_url($response->data['assembly_url']);

    $response = $this->request([
      'method' => 'DELETE',
      'path'   => $url['path'],
      'host'   => $url['host'],
    ]);

    $error = $response->error();
    if ($error) {
      return $error;
    } else {
      return $response;
    }
  }

  /**
   * Generates a signed URL for Transloadit's Smart CDN
   * https://transloadit.com/services/content-delivery/
   *
   * @param string $workspaceSlug The workspace slug
   * @param string $templateSlug The template slug
   * @param string $inputField The input field (optional)
   * @param array $params Additional parameters (optional)
   * @param int $expireAtMs Number of milliseconds since epoch at which the URL expires
   * @return string The signed URL
   */
  public function signedSmartCDNUrl(
      string $workspaceSlug,
      string $templateSlug,
      string $inputField = '',
      array $params = [],
      ?int $expireAtMs = null
  ): string {
    // Validate required fields
    if (!$workspaceSlug) {
      throw new \InvalidArgumentException('workspace is required');
    }
    if (!$templateSlug) {
      throw new \InvalidArgumentException('template is required');
    }
    if ($inputField === null) {
      throw new \InvalidArgumentException('input must be a string');
    }

    // Add auth parameters
    $queryParams = [];

    // Process params to match Node.js behavior
    foreach ($params as $key => $value) {
      if (is_array($value)) {
        foreach ($value as $val) {
          if ($val !== null) {
            $queryParams[$key][] = $val;
          }
        }
      } elseif ($value !== null) {
        $queryParams[$key] = $value;
      }
    }

    $queryParams['auth_key'] = $this->key;
    $queryParams['exp'] = (string)($expireAtMs ?? (time() * 1000 + 3600000)); // Default 1 hour

    // Sort parameters alphabetically
    ksort($queryParams);

    // Build query string manually to match Node.js behavior
    $queryParts = [];
    foreach ($queryParams as $key => $value) {
      if (is_array($value)) {
        foreach ($value as $val) {
          $queryParts[] = rawurlencode($key) . '=' . rawurlencode($val);
        }
      } else {
        $queryParts[] = rawurlencode($key) . '=' . rawurlencode($value);
      }
    }
    $queryString = implode('&', $queryParts);

    // Build the string to sign
    $stringToSign = sprintf(
      '%s/%s/%s?%s',
      rawurlencode($workspaceSlug),
      rawurlencode($templateSlug),
      rawurlencode($inputField),
      $queryString
    );

    // Generate signature
    $signature = hash_hmac('sha256', $stringToSign, $this->secret);

    // Add signature to query string
    $finalQueryString = $queryString . '&sig=' . rawurlencode('sha256:' . $signature);

    // Build final URL
    return sprintf(
      'https://%s.tlcdn.com/%s/%s?%s',
      rawurlencode($workspaceSlug),
      rawurlencode($templateSlug),
      rawurlencode($inputField),
      $finalQueryString
    );
  }
}
