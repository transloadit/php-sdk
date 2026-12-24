<?php

namespace transloadit;

function curl_setopt_array($curl, $options) {
  $GLOBALS['fakeCurlOptions'] = $options;
  return true;
}

function curl_exec($curl) {
  return '{"ok":"ASSEMBLY_COMPLETED"}';
}
