<?php

namespace transloadit\test\simple;

use transloadit\Transloadit;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class RateLimitTest extends \PHPUnit\Framework\TestCase {
  private const OK = [200, ['ok' => 'ASSEMBLY_EXECUTING']];

  private $server;
  private $address;
  private $log;
  private $upload;

  public function setUp(): void {
    require __DIR__ . '/../fixture/fake-sleep.php';
    $GLOBALS['fakeSleeps'] = [];
    $this->log = tempnam(sys_get_temp_dir(), 'log');
    $this->upload = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($this->upload, 'content');

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $this->address = stream_socket_get_name($socket, false);
    fclose($socket);
    $command = [PHP_BINARY, '-S', $this->address, __DIR__ . '/../fixture/rate-limit-server.php'];
    $output = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
    $this->server = proc_open($command, $output, $pipes, null, ['RATE_LIMIT_TEST_LOG' => $this->log] + getenv());
    for ($i = 0; $i < 100 && !@fsockopen('tcp://' . $this->address); $i++) {
      usleep(50000);
    }
  }

  public function tearDown(): void {
    proc_terminate($this->server);
    proc_close($this->server);
    @unlink($this->log);
    @unlink($this->upload);
  }

  private static function limited($retryIn = 41, $status = 429) {
    return [$status, [
      'error' => 'RATE_LIMIT_REACHED',
      'message' => 'Request limit reached',
      'info' => ['retryIn' => $retryIn],
    ]
    ];
  }

  // Creates an Assembly at a server that sends these answers. The last one is repeated.
  private function create(array $answers, array $options = [], array $attributes = []) {
    file_put_contents($this->log, '');
    $GLOBALS['fakeSleeps'] = [];
    $transloadit = new Transloadit($attributes + ['key' => 'key', 'secret' => 'secret']);
    return $transloadit->createAssembly($options + ['url' => $this->getUrl($answers)]);
  }

  private function getUrl(array $answers) {
    return 'http://' . $this->address . '/?' . http_build_query([
      'answers' => json_encode($answers),
    ]);
  }

  private function getRequests() {
    return array_map(function ($line) {
      return json_decode($line, true);
    }, file($this->log));
  }

  private function assertWaits(array $expected) {
    $this->assertCount(count($expected), $GLOBALS['fakeSleeps']);
    foreach ($expected as $i => $seconds) {
      $this->assertGreaterThanOrEqual($seconds + 0.5, $GLOBALS['fakeSleeps'][$i]);
      $this->assertLessThanOrEqual($seconds + 1.5, $GLOBALS['fakeSleeps'][$i]);
    }
  }

  public function testWaitsAndTriesAgain() {
    $response = $this->create([self::limited(41), self::limited(2.5, 413), self::OK], ['rateLimitRetries' => 3]);

    $this->assertFalse($response->error());
    $this->assertCount(3, $this->getRequests());
    $this->assertWaits([41, 2.5]);
  }

  public function testUsesDefaultForBadRetryIn() {
    $noInfo = [429, ['error' => 'RATE_LIMIT_REACHED']];
    $badInfo = [429, ['error' => 'RATE_LIMIT_REACHED', 'info' => 'soon']];
    $answers = [$noInfo, $badInfo, self::limited(null), self::limited(-1), self::limited(3601), self::limited('soon')];
    foreach ($answers as $answer) {
      $this->assertFalse($this->create([$answer, self::OK], ['rateLimitRetries' => 1])->error());
      $this->assertWaits([60]);
    }
    $this->create([self::limited(0), self::limited(3600), self::OK], ['rateLimitRetries' => 2]);
    $this->assertWaits([0, 3600]);
  }

  public function testDefaultWithoutWaitForCompletionIsOff() {
    $response = $this->create([self::limited(), self::OK]);

    $this->assertSame('transloadit: RATE_LIMIT_REACHED: Request limit reached', $response->error());
    $this->assertCount(1, $this->getRequests());
    $this->assertWaits([]);
  }

  public function testDefaultWithWaitForCompletionIsThree() {
    foreach ([[[], 3], [['rateLimitRetries' => 0], 0]] as [$options, $retries]) {
      try {
        $this->create([self::limited()], ['waitForCompletion' => true] + $options);
        $this->fail('No exception');
      } catch (\RuntimeException $e) {
        $this->assertSame(
          'Could not create the Assembly: transloadit: RATE_LIMIT_REACHED: Request limit reached',
          $e->getMessage()
        );
      }
      $this->assertCount($retries + 1, $this->getRequests());
      $this->assertWaits(array_fill(0, $retries, 41));
    }
  }

  public function testWaitForCompletionPollsAfterRetry() {
    $created = [200, ['ok' => 'ASSEMBLY_EXECUTING', 'assembly_ssl_url' => 'https://api2.invalid/assemblies/foo']];
    $response = $this->create([self::limited(), $created], ['waitForCompletion' => true]);

    // The status request goes to the Assembly URL, where no server exists.
    $this->assertStringContainsString('api2.invalid', $response->error());
    $this->assertCount(2, $this->getRequests());
  }

  public function testReturnsApiErrorAfterLastRetry() {
    $response = $this->create([self::limited()], ['rateLimitRetries' => 3]);

    $this->assertSame('transloadit: RATE_LIMIT_REACHED: Request limit reached', $response->error());
    $this->assertCount(4, $this->getRequests());
    $this->assertWaits([41, 41, 41]);
  }

  public function testOptionOfTransloaditObject() {
    $this->create([self::limited()], [], ['rateLimitRetries' => 2]);
    $this->assertCount(3, $this->getRequests());

    $this->create([self::limited()], ['rateLimitRetries' => 0], ['rateLimitRetries' => 2]);
    $this->assertCount(1, $this->getRequests());
  }

  public function testRetryCountIsANumber() {
    foreach ([[true, 1], ['2', 2], ['', 0], [-1, 0]] as [$value, $retries]) {
      // The last answer is no rate limit, so that a wrong count can't run forever.
      $answers = array_fill(0, 5, self::limited());
      $this->create(array_merge($answers, [self::OK]), ['rateLimitRetries' => $value]);
      $this->assertCount($retries + 1, $this->getRequests());
    }
  }

  public function testOtherAnswersAreReturnedAtOnce() {
    $answers = [
      [413, '<html>Too large</html>'],
      [429, ''],
      [429, '"RATE_LIMIT_REACHED"'],
      [429, ['error' => 'ASSEMBLY_STATUS_FETCHING_RATE_LIMIT_REACHED']],
      [413, ['error' => 'MAX_SIZE_EXCEEDED']],
      [200, ['ok' => 'ASSEMBLY_COMPLETED', 'message' => 'RATE_LIMIT_REACHED']],
    ];
    foreach ($answers as $answer) {
      $response = $this->create([$answer, self::OK], ['rateLimitRetries' => 3]);
      $this->assertCount(1, $this->getRequests());
      $this->assertWaits([]);
      $this->assertNotSame(self::OK[1], $response->data);
    }
  }

  public function testConnectionErrorIsNotRetried() {
    // No server listens here.
    $response = $this->create([], ['url' => 'http://127.0.0.1:1', 'rateLimitRetries' => 3]);
    $this->assertStringStartsWith('curl: 7: ', $response->error());
    $this->assertWaits([]);
  }

  public function testOnlyCreateAndReplayAreRetried() {
    $cases = [
      ['POST', '/assemblies/foo/replay', 2],
      ['GET', '/assemblies', 1],
      ['DELETE', '/assemblies/foo', 1],
      ['POST', '/templates', 1],
      ['POST', '/assembly_notifications/foo/replay', 1],
    ];
    foreach ($cases as [$method, $path, $count]) {
      // For GET, the SDK adds its own query string.
      $url = $this->getUrl([self::limited(), self::OK]) . '&a=';
      file_put_contents($this->log, '');
      (new Transloadit())->request([
        'method' => $method,
        'path' => $path,
        'url' => $url,
        'rateLimitRetries' => 3,
      ]);
      $this->assertCount($count, $this->getRequests(), "$method $path");
    }
  }

  public function testEachAttemptIsAFreshRequest() {
    // Takes a second of real time, so that the expiry changes.
    $GLOBALS['onFakeSleep'] = function () {
      usleep(1100000);
    };
    $this->create([self::limited(), self::OK], [
      'rateLimitRetries' => 3,
      'fields' => ['foo' => 'bar'],
      'files' => ['my_file' => $this->upload],
      'params' => ['template_id' => 'baz'],
    ]);

    [$first, $second] = $this->getRequests();
    $expires = [];
    foreach ([$first, $second] as $request) {
      $this->assertSame(['foo', 'params', 'signature'], array_keys($request['fields']));
      $this->assertSame('bar', $request['fields']['foo']);
      $this->assertSame(['my_file' => 'content'], $request['files']);
      $params = $request['fields']['params'];
      $this->assertSame('sha384:' . hash_hmac('sha384', $params, 'secret'), $request['fields']['signature']);
      $this->assertSame('baz', json_decode($params, true)['template_id']);
      $expires[] = json_decode($params, true)['auth']['expires'];
    }
    $this->assertGreaterThan($expires[0], $expires[1]);
  }

  public function testCurlFileInFieldsIsSentAgain() {
    $this->create([self::limited(), self::OK], [
      'rateLimitRetries' => 3,
      'fields' => ['my_file' => new \CURLFile($this->upload)],
    ]);
    $this->assertSame(['content', 'content'], array_column(array_column($this->getRequests(), 'files'), 'my_file'));
  }

  public function testDataThatCannotBeReadAgainIsNotSentAgain() {
    $stream = fopen($this->upload, 'r');
    $cases = [
      ['curlOptions' => [CURLOPT_INFILE => $stream]],
      ['curlOptions' => [CURLOPT_READFUNCTION => function () {
        return '';
      }
      ]
      ],
      // Exists, but is not a regular file. The same applies to pipes.
      ['files' => ['/dev/null']],
      ['fields' => ['my_file' => new \CURLFile('/dev/null')]],
    ];
    foreach ($cases as $options) {
      $response = $this->create([self::limited(), self::OK], $options + ['rateLimitRetries' => 3]);
      $this->assertSame('transloadit: RATE_LIMIT_REACHED: Request limit reached', $response->error());
      $this->assertCount(1, $this->getRequests());
      $this->assertWaits([]);
    }
  }

  public function testFileRemovedWhileWaiting() {
    $GLOBALS['onFakeSleep'] = function () {
      // Another process removes the file, so PHP's own cache still has it.
      exec('rm ' . escapeshellarg($this->upload));
    };
    $response = $this->create([self::limited(), self::OK], ['rateLimitRetries' => 3, 'files' => [$this->upload]]);

    $this->assertSame('transloadit: RATE_LIMIT_REACHED: Request limit reached', $response->error());
    $this->assertCount(1, $this->getRequests());
  }

  public function testFormDoesNotChange() {
    $options = ['params' => ['auth' => ['expires' => '2030/01/01 00:00:00+00:00']]];
    $attributes = ['key' => 'key', 'secret' => 'secret'];
    $form = (new Transloadit($attributes))->createAssemblyForm($options);

    $transloadit = new Transloadit($attributes + ['rateLimitRetries' => 3]);
    $this->assertSame($form, $transloadit->createAssemblyForm($options));
    $this->assertSame(2, substr_count($form, '<input'));
  }
}
