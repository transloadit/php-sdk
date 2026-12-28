<?php

namespace transloadit;

class TransloaditResponse extends CurlResponse {
  public $method;
  public $url;
  public $fields;

  public function error() {
    $error = parent::error();
    if ($error) {
      return $error;
    }

    if (!is_array($this->data)) {
      return sprintf('transloadit: bad response, no json: %s', $this->data);
    }

    if (array_key_exists('error', $this->data)) {
      $error = sprintf('transloadit: %s', $this->data['error']);

      if (array_key_exists('message', $this->data)) {
        $error .= sprintf(': %s', $this->data['message']);
      }

      if (array_key_exists('reason', $this->data)) {
        $error .= sprintf(': %s', $this->data['reason']);
      }

      return $error;
    }

    // Lists have an `items` array instead of an `ok` key.
    if (!array_key_exists('ok', $this->data) && !is_array($this->data['items'] ?? null)) {
      return 'transloadit: bad response data, no ok / error key included.';
    }

    return false;
  }
}
