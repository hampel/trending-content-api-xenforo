# Trending Content API for XenForo 2.3

XenForo works out which content is trending and shows it in a widget, but its REST API does not
offer it. This add-on adds one read-only endpoint that does, for a website, app or script outside
the forum. The ranking is XenForo's own, so it follows the weights and half-life already set on the
forum, and covers every kind of content that can trend: threads, media, resources and whatever
other add-ons register.

Requires XenForo 2.3.0 or later and PHP 7.4 or later.

By [Simon Hampel](https://xenforo.com/community/members/sim.4264/)

## Setup

1. Install the add-on.
2. Give the API key the scope `hampel_trending_content:read`, under *Setup > API > API keys*. No
   other scope is needed.

## Options

Under *Setup > Options > Logging options*, beside XenForo's own trending content options:

| option | default | used when a request does not give |
|---|---|---|
| Trending content API: default order | Hot | `order` |
| Trending content API: default duration | 7 days | `duration` |

XenForo's *Activity log length* must not be 0, since the ranking is computed from that log, and a
duration longer than the log counts only the days the log holds.

## Request

```text
GET /api/trending-content/
```

| parameter | accepts | if omitted |
|---|---|---|
| `content_type` | a type that can trend, such as `thread`, `xfmg_media` or `resource` | every type together |
| `content_container_id` | the container to look in, such as a forum's node ID for threads; needs `content_type` | every container |
| `order` | `hot`, which favours recent activity, or `top` | the option |
| `duration` | days of activity to count, 1 to 365 | the option |
| `limit` | 1 to 200 | 20 |

```bash
curl -H "XF-Api-Key: $KEY" "https://forum.example.com/api/trending-content/?content_type=thread&limit=5"
```

## Response

Most trending first:

```json
{
    "results": [
        {
            "type": "thread",
            "id": 123,
            "result": {"thread_id": 123, "title": "An example", "view_url": "https://..."}
        }
    ],
    "order": "hot",
    "duration": 7,
    "result_date": 1797000000
}
```

| field | holds |
|---|---|
| `results` | each item's content type, its ID, and the content as XenForo's API returns it elsewhere; the same shape as XenForo's search results |
| `order`, `duration` | what was used, after the defaults |
| `result_date` | when the ranking was computed, or `null` if there is none |

- **`result` is `null` for a content type that has no API representation.**
- **Only what the key's user may view is returned**, a guest included. This holds even for a super
  user key bypassing permissions, as it does for XenForo's own trending widget.

### A `result_date` of `null` means ask again

XenForo computes a ranking in the background the first time it is asked for, keeps it for 15
minutes before refreshing it, and discards old ones once a day. So the first request for a
combination, and sometimes the first after the daily clean-up, has nothing to return yet: `results`
is empty and `result_date` is `null`. The request queues the computation, so a later one has it. A
caller keeping its own copy should keep it rather than replace it with that empty list.

An empty list with a date means nothing is trending that the key's user may view. If
`result_date` stays `null`, the activity log is switched off or the forum's jobs are not running.

## Errors

| status | code | when |
|---|---|---|
| 400 | `invalid_parameter` | a parameter is not one of the values above; `params` names it and what it accepts |
| 403 | `missing_scope` | the key lacks `hampel_trending_content:read` |
| 404 | `endpoint_not_found` | the add-on is not installed, or is disabled |

## Licence

MIT. See `LICENSE.md`.
