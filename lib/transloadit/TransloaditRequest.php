<?php

namespace transloadit;

class TransloaditRequest extends CurlRequest {
  public $key      = null;
  public $secret   = null;
  public $protocol = 'https';

  public $endpoint = 'https://api2.transloadit.com';
  public $path     = null;
  public $host     = null;

  public $waitForCompletion = false;

  public $params   = [];
  public $expires  = '+2 hours';
  public $signatureAlgorithm = 'sha384';

  private const DEFAULT_HEADERS = [
    'Expect:',
    'Transloadit-Client: php-sdk:%s',
  ];

  public $headers  = self::DEFAULT_HEADERS;

  public function getCurlOptions() {
    $headers = $this->headers;
    $this->headers = $this->withDefaultHeaders((array) $headers);
    try {
      return parent::getCurlOptions();
    } finally {
      // Keep the headers of the caller, so that a header added later still replaces the default.
      $this->headers = $headers;
    }
  }

  // Adds the default headers that the caller didn't set. Header names are case-insensitive.
  private function withDefaultHeaders(array $headers) {
    $getName = function ($header) {
      return strtolower(trim(substr((string) $header, 0, strcspn((string) $header, ':;'))));
    };
    $names = array_map($getName, $headers);
    foreach (self::DEFAULT_HEADERS as $header) {
      if (!in_array($getName($header), $names, true)) {
        $headers[] = $header;
      }
    }
    return $headers;
  }

  public function setMethodAndPath($method, $path) {
    $this->method = $method;
    $this->path = $path;
  }

  public function getParamsString() {
    $params = $this->params;
    if (!isset($params['auth'])) {
      $params['auth'] = [];
    }

    if (!ini_get('date.timezone')) {
      date_default_timezone_set('Etc/UTC');
    }

    $params['auth'] = $params['auth'] + [
      'key'     => $this->key,
      'expires' => gmdate('Y/m/d H:i:s+00:00', strtotime($this->expires)),
    ];
    return json_encode($params);
  }

  public function signString($string, $algorithm = null) {
    if (empty($this->secret)) {
      return null;
    }

    $effectiveAlgorithm = strtolower((string) ($algorithm ?? $this->signatureAlgorithm ?? 'sha384'));
    if ($effectiveAlgorithm === '') {
      $effectiveAlgorithm = 'sha384';
    }

    // PHP 7 emits a warning for unknown algorithms before returning false.
    if (!in_array($effectiveAlgorithm, hash_hmac_algos(), true)) {
      throw new \InvalidArgumentException('Unsupported signature algorithm: ' . $effectiveAlgorithm);
    }

    try {
      $signature = hash_hmac($effectiveAlgorithm, $string, $this->secret);
    } catch (\ValueError $e) {
      throw new \InvalidArgumentException('Unsupported signature algorithm: ' . $effectiveAlgorithm, 0, $e);
    }

    if ($signature === false) {
      throw new \InvalidArgumentException('Unsupported signature algorithm: ' . $effectiveAlgorithm);
    }

    return $effectiveAlgorithm . ':' . $signature;
  }

  public function prepare() {
    $params = $this->getParamsString();
    $this->fields['params'] = $params;

    $signature = $this->signString($params);
    if ($signature) {
      $this->fields['signature'] = $signature;
    }

    $this->configureUrl();
  }

  public function configureUrl() {
    if (!empty($this->url)) {
      return;
    }

    $this->url = sprintf(
      '%s%s',
      $this->endpoint,
      $this->path
    );
  }

  public function execute($response = null) {
    // note: $response is not used here, only needed to keep PHP strict mode
    // happy.

    $this->prepare();
    $response = parent::execute(new TransloaditResponse());
    $response->parseJson();

    if ($this->path === '/assemblies' && $this->waitForCompletion) {
      return $this->_waitForCompletion($response);
    }
    return $response;
  }

  private function _waitForCompletion($response) {
    // Try assembly_ssl_url first, fall back to assembly_url
    $assemblyUrl = $response->data['assembly_ssl_url'] ?? $response->data['assembly_url'] ?? null;
    if (!$assemblyUrl) {
      if ($response->curlErrorNumber || isset($response->data['error'])) {
        throw new \RuntimeException('Could not create the Assembly: ' . $response->error());
      }
      throw new \RuntimeException('No assembly URL found in response. Response data: ' . json_encode($response->data));
    }

    $parts = parse_url($assemblyUrl);

    while (true) {
      $req = new TransloaditRequest();
      $req->endpoint = 'https://' . $parts['host'];
      $req->path = $parts['path'];
      $req->curlOptions = $this->curlOptions;
      $response = $req->execute();

      if (isset($response->data['ok'])) {
        if ($response->data['ok'] === 'ASSEMBLY_UPLOADING' || $response->data['ok'] === 'ASSEMBLY_EXECUTING') {
          sleep(1);
          continue;
        }
      }

      // If this is an unknown, erroneous or completed Assembly completion state, return right away.
      return $response;
    }
  }
}
