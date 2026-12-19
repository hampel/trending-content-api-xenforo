# CLAUDE.md

Standing instructions for a Claude Code session working in this repository: the add-on
`Hampel/TrendingContentApi`, one read-only API endpoint over XenForo's own trending content.

This directory is its own git repository inside a XenForo install. Where the install has an
`AGENTS.md` at its root, read it first; this file covers only what is specific to the add-on.
`README.md` is the contract callers rely on, so change it in the same commit as the response.

## Decisions

- **Items are wrapped as `type`, `id`, `result`, the shape of XenForo's own search results**
  (`XF\Search\Search::getResultSetApiResults()`). Putting the type inside the content's own fields
  was rejected, because a content type may already have a field of that name.
- **The scope is the add-on's own, not the content's.** Asserting `thread:read` for threads needs a
  map from content type to scope, and nothing in XenForo provides one for a type another add-on
  registers. `search:read` is core's precedent: one scope, every content type, the visitor's
  permissions deciding what is seen. The vendor prefix is so that a future core scope cannot clash.
- **The limit is applied after the permission filter**, by slicing what `getContent()` returns.
  Passing it to `getContent()` applies it first, and hidden content then shortens the list.
- **A missing result is reported, not computed on the spot.** `createResult()` in the request would
  let any key holder run an aggregate query over the activity log for each combination they try.
  `result_date` is `null` instead, and core's job does the work.
- **Values the repository would reject are checked first**, because it throws
  `InvalidArgumentException`, which would be a 500 and a server error log entry. Numbers are read as
  strings, since the `uint` filter turns `week` into 0.
- **No `:config` or `:validate` commands.** Both options are plain values on one screen, and nothing
  runs unattended that is not core's. Reconsider if either changes.
- **`Setup::onActiveChange()` rebuilds the API route cache**, which XenForo does not do, or a
  disabled add-on would go on answering.

## Commands

```bash
composer install                                    # first time; vendor/ is gitignored
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G        # level max, no baseline
php ../../../../cmd.php xf-dev:import --addon=Hampel/TrendingContentApi    # after editing _output/
```

**Never run `xf-dev:export`**: it writes the database over `_output/`.

**`xf-make:route --type=api` also creates a scope named after the route**, `trending_content:read`
here. It was deleted through its entity; delete it again if the route is ever scaffolded again.

## Tests

`TESTING.md` says what the suite covers and what it cannot. **Never call `emptyTable()` in a
test**: it is a `TRUNCATE`, which commits the test's transaction. On 2026-12-20 that left a forum
and two threads in the development database.
