<?php

namespace transloadit;

// Replaces the function that the SDK calls from its own namespace, so that tests don't wait.
function time_nanosleep($seconds, $nanoseconds) {
  $GLOBALS['fakeSleeps'][] = $seconds + $nanoseconds / 1e9;
  if (isset($GLOBALS['onFakeSleep'])) {
    $GLOBALS['onFakeSleep']();
  }
  return true;
}
