# Changelog

## [main](https://github.com/transloadit/php-sdk/tree/main)

diff: https://github.com/transloadit/php-sdk/compare/v3.5.0...main

## [3.5.0](https://github.com/transloadit/php-sdk/tree/v3.5.0)

- Custom `headers` no longer remove the default `Expect` and `Transloadit-Client` headers
- `DELETE` requests send their fields in the request body instead of the query string, as the API expects
- `$response->error()` returns `false` for successful list responses, which have `items` and no `ok` key
- Fix the deprecation message on PHP 8.4 for `signedSmartCDNUrl()`
- With `waitForCompletion`, the exception for a failed connection while creating the Assembly contains the connection error
- With `waitForCompletion`, the exception for an API error without an Assembly URL contains the error code and message of the API
- If creating an Assembly hits the rate limit, the SDK can now wait for as long as the API asks for and try again. With `waitForCompletion`, it does this up to 3 times by default, so the call can take longer than before, often up to a minute more per attempt. Set the new option `rateLimitRetries` to `0` to turn this off. Without `waitForCompletion`, nothing changes unless you set `rateLimitRetries`

diff: https://github.com/transloadit/php-sdk/compare/v3.4.1...v3.5.0

## [3.4.1](https://github.com/transloadit/php-sdk/tree/v3.4.1)

- `Transloadit::response()` only fetches an `assembly_url` that is the URL of an Assembly at `transloadit.com`, always over HTTPS and without following redirects. It returns `false` for any other value
- The examples for `redirect_url` show the status only, and the example for `notify_url` checks the signature and the Assembly ID
- IDs are now escaped in request addresses. An empty ID, `.` and `..` throw an `InvalidArgumentException`

diff: https://github.com/transloadit/php-sdk/compare/v3.4.0...v3.4.1

## [3.4.0](https://github.com/transloadit/php-sdk/tree/v3.4.0)

- Default request signatures to `sha384` with an algorithm prefix (`sha384:...`), allowing Auth Keys that require at least SHA-256 to authenticate
- Add client-level and request-level `signatureAlgorithm` configuration for legacy `sha1` compatibility
- Reject unsupported signature algorithms with `InvalidArgumentException` consistently across PHP versions
- Refresh development dependencies and pinned PHP and Node test runtimes while retaining PHP 7.4 support
- Harden CI for forked contributions and run Packagist notifications through Docker
- Extend tests to cover default `sha384` signing, legacy overrides, and Node CLI parity

diff: https://github.com/transloadit/php-sdk/compare/v3.3.0...v3.4.0

## [3.3.0](https://github.com/transloadit/php-sdk/tree/3.3.0)

- Replace the custom Node parity helper with the official `transloadit` CLI for Smart CDN signatures
- Add a Docker-based test harness and document the parity workflow
- Randomize system-test request signatures and document optional `auth.nonce` usage to avoid replay protection failures

diff: https://github.com/transloadit/php-sdk/compare/3.2.0...3.3.0

## [3.2.0](https://github.com/transloadit/php-sdk/tree/3.2.0)

- Implement `signedSmartCDNUrl`

diff: https://github.com/transloadit/php-sdk/compare/3.1.0...3.2.0

## [3.1.0](https://github.com/transloadit/php-sdk/tree/3.1.0)

- Pass down `curlOptions` when `TransloaditRequest` reinstantiates itself for `waitForCompletion`

diff: https://github.com/transloadit/php-sdk/compare/3.0.4-dev...3.1.0

## [3.0.4-dev](https://github.com/transloadit/php-sdk/tree/3.0.4-dev)

- Pass down `curlOptions` when `TransloaditRequest` reinstantiates itself for `waitForCompletion`

diff: https://github.com/transloadit/php-sdk/compare/3.0.4...3.0.4-dev

## [3.0.4](https://github.com/transloadit/php-sdk/tree/3.0.4)

- Ditch `v` prefix in versions as that's more idiomatic
- Bring back the getAssembly() function
- Implement Transloadit client header. Closes #25. (#28)
- Fix waitForCompletion
- Travis php & ubuntu version changes
- fix: remove deprecation warning
- Rename tl->deleteAssembly to cancelAssembly and add it to the Readme

diff: https://github.com/transloadit/php-sdk/compare/v2.0.0...3.0.4

## [v2.1.0](https://github.com/transloadit/php-sdk/tree/v2.1.0)

- Fix for CURL deprecated functions (thanks @ABerkhout)
- CI improvements (phpunit, travis, composer)
- Add example for fetching the assembly status
- Add ability to set additional curl_setopt (thanks @michaelkasper)

diff: https://github.com/transloadit/php-sdk/compare/v2.0.0...v2.1.0

## [v2.0.0](https://github.com/transloadit/php-sdk/tree/v2.0.0)

- Retire host + protocol in favor of one endpoint property,
  allow passing that on to the Request object.
- Improve readme (getting started)
- Don't rely on globally installed phpunit when we can ship it via Composer

diff: https://github.com/transloadit/php-sdk/compare/v1.0.1...v2.0.0

## [v1.0.1](https://github.com/transloadit/php-sdk/tree/v1.0.1)

- Fix broken examples
- Improve documentation (version changelogs)

diff: https://github.com/transloadit/php-sdk/compare/v1.0.0...v1.0.1

## [v1.0.0](https://github.com/transloadit/php-sdk/tree/v1.0.0)

A big thanks to [@nervetattoo](https://github.com/nervetattoo) for making this version happen!

- Add support for Composer
- Make phpunit run through Composer
- Change to namespaced PHP

diff: https://github.com/transloadit/php-sdk/compare/v0.10.0...v1.0.0

## [v0.10.0](https://github.com/transloadit/php-sdk/tree/v0.10.0)

- Add support for Strict mode
- Add support for more auth params
- Improve documentation
- Bug fixes
- Refactoring

diff: https://github.com/transloadit/php-sdk/compare/v0.9.1...v0.10.0

## [v0.9.1](https://github.com/transloadit/php-sdk/tree/v0.9.1)

- Improve documentation
- Better handling of errors & non-json responses
- Change directory layout

diff: https://github.com/transloadit/php-sdk/compare/v0.9...v0.9.1

## [v0.9](https://github.com/transloadit/php-sdk/tree/v0.9)

- Use markdown for docs
- Add support for signed GET requests
- Add support for HTTPS
- Simplified API
- Improve handling of magic quotes

diff: https://github.com/transloadit/php-sdk/compare/v0.2...v0.9

## [v0.2](https://github.com/transloadit/php-sdk/tree/v0.2)

- Add error handling

diff: https://github.com/transloadit/php-sdk/compare/v0.1...v0.2

## [v0.1](https://github.com/transloadit/php-sdk/tree/v0.1)

The very first version
