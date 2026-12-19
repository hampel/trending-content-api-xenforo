# Testing

What the suite proves, and what has to be checked on a forum.

## Automated

`vendor/bin/phpunit` covers the ranked order and shape, the defaults and their overrides, the
permission filter and the limit, a missing result, the activity log switched off, a ranking computed
by XenForo itself, every refused parameter, the scope, the secrets declaration and `Setup.php`.

It dispatches the controller directly, so it does not reach the API key header or JSON output, and
its content is all threads.

## Over HTTP

Run on 2026-12-20 on XenForo 2.3.14 and PHP 8.5, with a guest key holding only this scope: 200 with
threads, 200 with `result_date` `null` on the first request, 400 for three bad parameters, 403
without the scope. Against a stored ranking of 180 threads, 75 of them visible to a guest, a
request with `limit=200` took 0.07 seconds.

## Not yet proved

- **Media and resources.** The forum used had none.
- **XenForo 2.3.0, the declared floor.** Its repository and result entity were compared with
  2.3.14's and offer the same methods, but the add-on has not been run there.
- **PHP 7.4.** PHPStan analyses the code as 7.4; nothing has run on it.

## Never upgrade in place over a checkout

`postUpgrade()` queues XenForo's file clean-up, which may delete anything in the add-on's directory
that is not in the release's `hashes.json`. Test an upgrade on a throwaway installation.
