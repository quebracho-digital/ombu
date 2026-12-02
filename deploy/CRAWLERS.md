# Crawlers: the second line of defence (not applied)

The site already tells crawlers how to read it (`/sitemap.xml`, `robots.txt`,
canonical and `noindex` on filtered views, "How to crawl Ombú" in `/llms.txt`)
and answers `429` to a crawler that asks for too many filtered views
(`CrawlerThrottleSubscriber`, `ombu.crawler`). That last part is courtesy: it
counts by user agent, which a client chooses. A rate limit in front of Drupal
costs the site nothing per request. These are the two places to put one; none
is applied by this repository.

## Cloudflare (preferred: the request never reaches the node)

Security → WAF → Rate limiting rules → Create rule (the free plan allows one,
with a 10-second window):

- If: `http.host eq "ombu.quebracho.digital" and (http.request.uri.path in {"/market.md" "/market.json"}) and http.request.uri.query ne "" and not http.request.uri.query matches "^(offset|limit)=[0-9]+(&(offset|limit)=[0-9]+)?$"`
- Same characteristics: IP (one crawler is many addresses, so also try
  `cf.bot_management.verified_bot` / the user agent where the plan has them).
- Requests: 20 per 10 seconds. Action: Block for 10 seconds, response `429`
  with `Retry-After: 10`.

That keeps paging (`offset`, `limit`) free and limits every filtered view.

## Caddy (on the node)

Needs the `mholt/caddy-ratelimit` module, which the node's Caddy may not have
(`caddy list-modules | grep rate_limit`). In the Ombú site block:

```caddy
@filtered {
	path /market.md /market.json
	query category=* network=* provider=* payment=* tag=* seller=* wallet=* search=* retired=*
}
rate_limit @filtered {
	zone filtered_views {
		key    {http.request.header.User-Agent}
		events 20
		window 1m
	}
}
```

(A `query` matcher is an OR of its name=value pairs: any of the filters.) The
key is the user agent, for the same reason as in the module: the client
address is the proxy's.

## Checking either

```
for i in $(seq 1 40); do curl -s -o /dev/null -w '%{http_code} ' -A 'TestBot/1.0' 'https://ombu.quebracho.digital/market.md?category=Infrastructure'; done; echo
```

The first 20 are `200`, then `429`. The same with `/market.md?offset=50` is
all `200`.
