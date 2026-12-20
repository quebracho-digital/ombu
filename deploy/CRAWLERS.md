# Crawlers: the second line of defence (not applied)

The site already tells crawlers how to read it (`/sitemap.xml`, `robots.txt`,
canonical on filtered markdown views, `noindex` on filtered HTML ones, "How to crawl Ombú" in `/llms.txt`),
answers `410` to any URL with two or more filters together
(`apache-market-filters.conf`, disallowed in robots.txt too; until 2026-12-08 a
`429` that kept old queued combinations coming back every day), and answers
`429` to a crawler that asks for too many filtered views
(`CrawlerThrottleSubscriber`, `ombu.crawler`). That last part is courtesy: it
counts by user agent, which a client chooses. A rate limit in front of Drupal
costs the site nothing per request. These are the two places to put one; none
is applied by this repository.

## What the module's throttle cannot do

Said plainly, so nobody counts on more than it gives:

- It counts by the user agent a client *says*. Anyone can send
  `User-Agent: Googlebot` twenty times with filtered URLs and get the real
  Googlebot a `429` for the rest of the window, and again after it. The edge
  rate limit below does not have this problem if it keys on the address.
- Any `PAYMENT-SIGNATURE` header, with any value, skips it (a request that
  pays must never be turned away, and the header is checked only for being
  there). So it stops a crawler that behaves, not one that does not.
- Drupal's page cache answers a filtered URL it already has before the
  throttle sees the request, so a repeated identical URL is neither counted
  nor stopped. That is cheap for the site, and intended.
- Each crawler's share is kept by its name (`Googlebot`, `ElevenlabsCrawler`),
  the word of its user agent that says bot, crawler or spider; one without
  such a word is counted by a hash of its whole user agent. A request that is
  refused leaves no row, but each one let through does, for as long as the
  window: cron clears them.

## Host and address behind the tunnel

Every address in `/sitemap.xml` is built from the host that was asked for, so
production has to accept only its own: `deploy/settings.prod.php` sets
`trusted_host_patterns` to `OMBU_HOST` (default `ombu.quebracho.digital`) and
the node's LAN address. Keep both when moving the site, or a request with
another `Host` header gets its own name into a sitemap that is cached for it
(the cache varies by `url.site`, so it cannot reach anyone else, but it is
still noise). The same file trusts `X-Forwarded-For` from the proxy's
addresses (SER5's Caddy), so Drupal sees the visitor's address: a limit per address is
possible in the module, and was not chosen because a crawler uses many.

## Meta's indexer is blocked in Caddy

`meta-webindexer` kept requesting combined `/market.md` filters after
`robots.txt` and the 410 (984 requests in 40 minutes on 2026-12-20). SER5's
`ombu.caddy` answers it 403 before Apache. Link previews
(`facebookexternalhit`) are not matched.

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
key is the user agent, as in the module.

**Unverified:** neither this Caddy block nor the Cloudflare expression above
has been run. Check the `query` matcher's combination of wildcards against
your Caddy version (`caddy validate`), and whether the free Cloudflare plan
accepts `matches` (regular expressions) in a rate limiting rule; if it does
not, use `contains "category="` and the other names joined with `or`.

## Checking either

```
for i in $(seq 1 40); do curl -s -o /dev/null -w '%{http_code} ' -A 'TestBot/1.0' 'https://ombu.quebracho.digital/market.md?category=Infrastructure'; done; echo
```

The first 20 are `200`, then `429`. The same with `/market.md?offset=50` is
all `200`.
