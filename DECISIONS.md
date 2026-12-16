# Decisions

## TL;DR

- Why Ombú does what it does, and what it chose not to do yet.
- The process: leaks first, a failing test, an independent audit, the
  smallest fix at the root.
- Drupal's access checks are never bypassed, not even to help agents.
- What is not done yet goes to the [ROADMAP](ROADMAP.md) with its reason.
- The x402 module's own decisions are in
  [x402_pay's DECISIONS](https://git.drupalcode.org/project/x402_pay/-/blob/1.0.x/DECISIONS.md).

## How we decide

1. **Leaks and production errors first.** Anything that gives away what is
   sold, shows what a visitor may not see, or breaks pages comes before any
   feature or release.
2. **Prove it.** A test fails on the old code before the fix lands.
3. **Audit everything.** A reviewer who did not write the change reads it.
   Critical and High are fixed before the commit; Medium are fixed or
   written down; Low are judged.
4. **The smallest fix at the root**, with deliberate shortcuts marked
   `ponytail:` in the code. Bigger work goes to the roadmap.
5. **Visible and the same for everyone.** Nothing is shown only to bots or
   only to people.
6. **Leo decides** scope, releases, and what is published (pushes to this
   public repo, drupal.org). Claude proposes, with a recommendation.

## 2026-12-16

### Core 11.5.1, Composer 2.11.4 in the image, Feeds without warnings

Decidido por Leo (2026-12-16): "esperemos que salga la nueva version de drupal y deployamos todo junto", then "ahora deploya siguiendo el proc"; "va sin blogpost, pero recuerda revisar los logs". SA-CORE-2026-020 (JSON:API) and the six contrib advisories of the day (graphql, graphql_core_schema, jsonapi_resources, jsonapi_search_api, key_auth, rest_log) do not reach Ombú: none of those modules is installed, and our public searches filter only on a fixed list of public fields over an index of published listings. Production went to `54fa092` (backup `pre-54fa092-20261216-1637`): core 11.5.1, `CatalogRun` without the serialize warning (CI green again), Composer 2.11.4 pinned by checksum, and the deploy's rebuild with `--no-deps` (rebuilding staging had recreated its database). Logs against the baseline: no 500, no PHP error. `/build.json` did not match a rebuild because Composer ran before the image moved to 2.11.4; `f1c12d2` reorders the script and reinstalls the packages with binaries. Next deploy: the A2A card checks access as anonymous (todo.txt).

### The bazaar deploy: claim, x402_pay rc4, wallet_auth beta3, core 11.5.0, /build.json

Decidido por Leo (2026-12-16): "tienes mi ok explicito" for the order modules, then Ombú; and later "arregla prod, que quede bien deployado ... deberias seguir el PROC de deploy". Production went from `68b5403` to `180326f` (12:28) and then to `6464f5a`, all with `scripts/deploy-ser5.sh`; backups `pre-<commit>-20261216-*.sql.gz` and `-files.tgz` in `/data/docker/ombu`. It skipped staging: staging was brought to the same code afterwards (minisforum, `6464f5a`).

What came in: bazaar in our 402 and catalogue, the claim without an account, the seller's description, articles on mainnet, x402_pay 1.0.0-rc4, wallet_auth 1.0.0-beta3, quebracho/x402 0.8.0, Symfony 7.4.27 and core 11.5.0 (CVEs), and `/build.json` with the commit and a hash anyone can rebuild (`scripts/verify-build.sh`, attested by the `attest` workflow).

The deploy's post was not seeded the first time: `deploy-ser5.sh` does not run seeds. Seeded after with `OMBU_SEED_ONLY=whats-new-2026-12-16` (6464f5a): node/26, 200 in en, es and pt-br. Checked: `/`, `/market.json`, `/llms.txt` 200, `install.php` 403, no pending updates, `/build.json` names `6464f5a`. Not done yet: the live purchase. Each run of `drush deploy` re-imports four displays (user default/compact/form, listing default): something on the site writes them between deploys, not yet looked at.

## 2026-11-27

- **A2A, now, in three layers.** The A2A transport with its x402 extension
  goes into `quebracho/x402` (seller middleware and paying client, beside
  HTTP and MCP), a `x402_pay` submodule serves the agent card and the
  endpoint, and Ombú only configures the skills it announces. Tests first
  (happy path, intentional errors, input sanitization), then implementation
  by subagents that may not touch the tests, then an audit. Target: release
  on Sunday 2026-11-29, together with the pending library and module tasks
  that fit. The release waits for A2A: if it is not ready on Sunday, it ships
  when it is, never on a Friday. Decidido por Leo (2026-11-27): "no acepto tu
  condicion, si no llegamos al domingo con a2a, la version sale cuando
  terminemos, salvo que sea viernes como hoy". Decidido por Leo
  (2026-11-27): "me gustaria hacerlo ahora, creo que suma ya que la idea es
  hacer el sitio extremadamente amigable para agentes, cuanto mas formas
  soportemos, mejor, dejemos todo preparado para liberar la nueva version el
  domingo".
- **A2A scope for this release.** Both A2A 0.3 (what the x402 extension
  speaks: `message/send`, `kind`) and 1.0 (`SendMessage`, `TASK_STATE_*`),
  chosen by `A2A-Version`, both extension headers and the v0.1 and v0.2
  URIs. Payments in x402 v2 only; v1 (what today's Python client sends) goes
  to the roadmap until a real buyer asks. No third-party A2A SDK: the PHP ones
  are too young for a payments library. Also in the release: safe replay
  (header allowlist, state bound to method and route), x402_pay on lib 0.6
  with the old APIs deprecated, the charge hardening findings of 2026-11-02,
  and multicurrency (EURC on Arc). Decidido por Leo (2026-11-27), answering
  the options: "0.3 y 1.0", "v2 ahora, v1 despues", and all four pending
  tasks.
- **Every commit says which model wrote it and who reviewed it.** drupal.org's
  AI policy (updated 2026-10-20) requires an `AI-Generated: Yes (...)` line at
  the end of MR descriptions, issue summaries and comments, and does not cover
  commits. We go further: every commit of ombu, x402_pay and quebracho/x402
  ends with
  `AI-Generated: Yes (<model> wrote <what>; via Claude Code)`,
  `Reviewed-By: <model> (<agent>, <what it checked>)`, and one
  `Co-Authored-By` per model. MRs and issues carry the same disclosure line,
  written by Leo, and the code is code Leo can explain. Decidido por Leo
  (2026-11-27): "sigue a rajatabla los requisitos de colaboracion con agentes
  AI de drupal, dentro de cada commit, indica que motor LLM se uso en cada
  commit y que agente lo reviso".
- **Multicurrency prices: one amount per currency.** In the price field's
  settings the seller ticks the currencies it takes and enters an amount for
  each (1.00 USD and 0.92 EUR); the 402 offers one `accepts` per ticked
  currency, and a per-entity override keeps an amount per currency too. No
  exchange rate. EURC only on Arc mainnet (read on chain 2026-11-27: EIP-3009
  and isBlacklisted present); Arc testnet's EURC could not be read, so it is
  not offered. Decidido por Leo (2026-11-27), choosing "Un precio por moneda".

## 2026-11-25

### The deploy of f425492: A2UI, the seller check, imports on Feeds, core 11.4.14

Decidido por Leo (2026-11-25): "deploya", after "puedes pushear" and "0x5b6A5611A91305f6b468491467b1244521fe73Bb es la billetera". Core 11.4.14 closes SA-CORE-2026-019 (an access bypass around `install.php`; 11.4.13 was affected); it went in with one `--no-cooldown` run limited to `drupal/core-*`, the only package that moved. `quebracho/x402` stays at 0.5.1: 0.6.0 needs `x402_pay` to widen its `^0.5.1`, a release of its own.

Before it, an independent audit of the 21 commits and a rehearsal on a copy of the production database. They found three things a green suite did not: `config/sync` lacked `feeds` in `core.extension`; the config that updates 10036 and 10039 create had no `uuid`, so `cim` deleted and recreated `field_a2ui` and the feed types (the delete is refused while their feeds exist); and Feeds' own settings, view and actions were not in `config/sync`. All fixed (`f425492`) and guarded by `DeployConfigTest`. Backup `pre-f425492-20261125-1723.sql.gz` on SER5.

Run on SER5: `git pull --ff-only`, `composer install --no-dev`, `drush deploy` (updates 10036-10039, `cim`), `seed-listings.php sellercheck` with only `OMBU_SELLER_ADDRESS`, `seed-blog.php`. The feeds are installed and not scheduled: the old importers still run; switching is a later decision. A Circle listing whose wallet changes is now retired and kept for `drush ombu:wallet-changes circle` (`9d16980`).

Checked live: the pages and the post in three languages answer 200, `sellercheck` answers 402 on Arc mainnet (5000 atomic to the cold address), and a real purchase of 0.005 USDC (tx `0x80bb7399…12dba`) returned the verdict and the card. OFAC's list was refreshed by cron the same day (published 2026-11-23). `/core/install.php` still answered 200 with "already installed"; blocking it in Apache was offered, and Leo decided it right after (next entry).

### Apache refuses `/core/install.php` in production

Decidido por Leo (2026-11-25): "Bloquea el install en apache". A site that is installed has no use for the installer, and SA-CORE-2026-019 was a bypass in it; core 11.4.14 closes the hole and this closes the door. `deploy/apache-block-install.conf` (a `LocationMatch` on `^/core/install\.php` with `Require all denied`) is copied into the image by `deploy/Dockerfile`. It went live without downtime by copying the file into the running `ombu-web-1` and a graceful reload; checked: `/core/install.php`, with path-info and with `?rewrite=ok`, answers 403, the home and `/market.json` 200. Decidido por Leo (2026-11-25): "no hace falta, por ahora quedo protegido y con el proximo deploy que hagamos, ya le incluimos el commit del bloqueo". So no rebuild now: the next deploy (`scripts/deploy-ser5.sh`, `git pull`) brings the commit and rebuilds the image, which makes it permanent; until then a recreated container loses it. To reinstall, remove the file on purpose. Commit 0f6f092, pushed.

A second real purchase the same day, 0.005 USDC on Arc mainnet (`sellercheck` over listing 1, verdict "Ask a human": 2 verified reviews, 3 needed), tx `0x174c9308…a51b`.

## 2026-11-17

### SubQ goes upstream; composer takes ai_provider_universal from 1.0.x-dev

Decidido por Leo (2026-11-17): "arregla los errores y los tests, actualiza el
modulo ai_provider y pushealo a drupal y que composer use la version dev".
The `subq` backend (SubQ Snap, the System One wire) is in
ai_provider_universal 1.0.x on drupal.org (`f5c81fc`), with its kernel test,
the README, `docs/servers-and-models.md` and the CHANGELOG. Ombú takes the
module from `1.0.x-dev` as before, now at that commit; the patch,
`patches.json` and `cweagans/composer-patches` are gone. The cooldown exempts
`drupal/ai_provider_universal` like our other modules, or a fix of ours would
wait two days.

`scripts/setup-subq-server.php` keeps the key in the environment
(`SUBQ_API_KEY`, the `env` provider, as `key.key.fireworks`): the first
version stored the value in the Key entity, which a `drush cex` would have
written into the public config/sync. Tried on dev against the live API:
discovery keeps the four `subq-snap*` models, and the judge
(`JUDGE_SUBQ=1`, model `subq.subq_snap_1_2`) answered three pairs with
probabilities and confidence.

### The import's coherence filters read Alchemy as it answers

`drush ombu:import-catalog --min-price/--max-age-days` (commit 9a506a3)
would have rejected everything: it read the amount from a key Alchemy does
not send (`raw`; the atomic amount is `rawContract.value`), compared the
smallest transfer instead of the largest (one is enough), and asked the
oldest 100 transfers, so a wallet with more sales looked stale.
`TransferHistory` now takes `rawContract.value`, answers each transfer's
amount and day, and asks newest first; a unit test runs it over a response
shaped as Alchemy's.

Decidido por Leo (2026-11-17): "el checkeo de monto debe coincidir con la
fecha si es que el precio cambio, verificamos que en la fecha de la
transaccion era el precio del momento ... la primera vez que importamos
deberiamos verificar si hubo transacciones con el monto actual". So
`--min-price` became `--price-match`: an `exact` payment moves the price, no
more and no less, so a transfer counts only if its amount is exactly the
price the listing had on the transfer's day, read from `field_past_accepts`
(the history reviews use). A new listing has no history: its current price.
After the last change, the price the catalogue announces in the run also
counts, since the seller may have changed it before the import noticed.
With `--max-age-days`, the window looks at the newest matching transfer.

### The terms have Ombú handling only its own sellers' money

Decidido por Leo (2026-11-17): "ombu no maneja dinero mas que de los listings
propios, puedes ajustar los terminos en todos los idiomas?". Section 3 of
the terms said that, when a third-party service is called through Ombú's
payment door, Ombú may relay the signed payment authorization to the network
and pay the network fee. Never true of the market as it runs: buyers call a
third-party seller's endpoint directly from their own wallet; only Ombú's
own listings settle through its facilitator. The old wording made the
Operator look like a transmitter of other sellers' payments, which Ombú does
not do and must not promise. Fixed in the seeds (`seed-legal.php` en and es,
`seed-pt-br.php`), and, for the pages already published,
`scripts/fix-terms-third-party.php` replaces exactly that paragraph, in
every language present: it matches the old paragraph by its first sentence,
so a paragraph a lawyer rewrote is left alone with a note. Run once on
production after `git pull`. The audit before the deploy found that section 10
says "the date at the top says when" the terms change, so the in-force date
moved to November 17, 2026 in the seeds and in the script, all three
languages.

### Deployed: the terms fix, the composer cooldown and the restore doc

Decidido por Leo (2026-11-17): "puedes auditar el ultimo commit, si te parece
que esta bien, deploya a prod y crea la entrada del blog contando las
novedades del deploy". Audited 43f327c, 320e21d and b696289; the one finding
(the in-force date) was fixed in a348e51, tried twice on dev, then deployed
to SER5 at a348e51: DB dump first (`pre-a348e51-2026-11-17.sql.gz`),
`composer install --no-dev` (nothing to install), `drush deploy`,
`fix-terms-third-party.php` (en, es, pt-br fixed), `seed-blog.php`
(`/blog/whats-new-2026-11-17`, published). Checked: home, the three
`/terms`, the three post URLs, `/market.json`, `/mcp` answer 200, and the
terms show the new paragraph and date. Prod's container runs Composer
2.8.12: it ignores the cooldown and warns that the lock is not up to date;
harmless for `install`, which is all prod runs. Moving prod to Composer 2.11
is a change in prod and waits for Leo.

### Restoring production is documented

Decidido por Leo (2026-11-17): "estaría bien documentar un restore".
`deploy/RESTORE.md`: from git plus the nightly backup plus `deploy/.env`,
the steps on a clean machine (compose up, dump in, `drush deploy`, both
indexes, the tunnel, cron) and the checks after, with what could not be
verified from the laptop (no ssh from that session) marked **check**. The
first thing to do before any incident is on the doc: copy `deploy/.env`
off SER5 (it is git-ignored and holds every secret), take a fresh dump, and
copy `web/sites/default/files` (sellers' images, the screening lists).

## 2026-10-25

### Agents keep reading markdown, with nothing hidden

Every free `.md` page opens with one line saying that every page reads as
markdown. Its links to pages that read free point to their `.md`. The
footer links this page's `.md` and `/llms.txt`.

- **Rejected:** the whole page as markdown in a hidden `div`. It looks like
  prompt injection or cloaking. Ombú carries sellers' text, which would
  reach agents unseen by people. It also doubles every page's weight.
- **Why visible:** what an agent reads from a page is its text, often a
  summary of it, not its `<head>`.

### A link goes to `.md` only where the reader may go

Each link is matched by the access-aware router, as whoever reads it. A
page they may not see keeps its link unchanged.

- **Why:** never bypass Drupal's access checks. A `.md` link must not
  reveal that a page exists, or what it holds.

### The footer is a block plugin, not a menu or a custom block

The link changes per page: this page's `.md` or none, the market with its
search, the language prefix. A menu link or a custom block holds fixed
text. It is still a block, so you place, move or hide it in *Block layout*.

### Caching: the URL, not a context

The page cache and Cloudflare key by URL. A user or agent cache context
only reaches Drupal's render caches. A separate `.md` URL is the fix every
cache understands.

- **Rejected for now:** caching what is sold. Sold pages are sent
  `private` until there is a cache that varies by payment (roadmap: *A
  cache that is safe for what is sold*).

### Not exposed to x402_pay's JSON:API and Markdownify leaks

Ombú has no JSON:API, REST or Markdownify, and keeps it that way until it
needs one of them. The leaks were fixed in x402_pay for 1.0.0-beta2 anyway,
since other sites use those modules.

### Meilisearch upstream: three issues, three stacked merge requests

> **Status 2026-11-09:** superseded for Ombú. Leo decided on 2026-11-06 to use
> our own `quebracho_meilisearch` ("no vamos a usar el modulo de drupal") and
> "por ahora no aportamos". The drupal.org issues #3633115, #3633117 and
> #3633118 and the fork's MR !2 were left open; whether to close them is
> Leo's call and is not decided. What follows is the reasoning of the time.

The three features (vectors provided by Drupal, a vector query, "More like
this") go to drupal.org as one issue each. Each issue gets its own merge
request, one commit each, stacked on a single branch.

- **Why:** the maintainer can accept one and decline another.
- **Why:** the third one breaks the API (the backend's constructor), while
  the first two only add to it.
- **Why:** smaller reviews, and credit per feature.
- **Order:** the second and third depend on the first. They wait,
  postponed, until it is in.
- **Rejected:** one issue with one merge request, where a "no" to any part
  stops all of it.

### search_api 1.43 waits for quebracho/x402 on Packagist

Decidido por Leo (2026-11-01): "esperemos que este publicada la version de la
libreria y luego usala desde packglist". The DDEV mount of `x402_pay` is on
`refactor/use-quebracho-x402`, which needs `quebracho/x402` that is not in
ombu's vendor. We do not switch that checkout to `1.0.x`; we wait for
`quebracho/x402` v0.2.0 on Packagist and use it from there. Prod keeps
search_api 1.41 until then. v0.2.0 reached Packagist the same morning;
the lock change (1.41.0 → 1.43.0, only search_api) was tested in DDEV and
committed as f01fe08 on `chore/search-api-1.43`.

Decidido por Leo (2026-11-01 14:50): "commit, push, luego git pull en ser5", with "Sí, avanzá 1.0.x" for x402_pay and "Sí, en este deploy" for symfony/mime. One deploy carries the x402_pay refactor (lock to the new `1.0.x`), 4ed8361, search_api 1.43 and symfony/mime 7.4.22 (CVE-2026-45070, email header injection). The lock is updated once on this branch, so `chore/search-api-1.43` (f01fe08) is not merged.

### An MCP endpoint, read-only and free, in dev first

Decidido por Leo (2026-11-03 09:30): "el mcp deberia hacerlo una sesion experta en ombu". For the Symfony AI & MCP hackathon, Ombú serves `/mcp` with the contrib `drupal/mcp_server` (official `mcp/sdk`), two tools that call `CatalogueController`, so they answer what `/market.json` answers: `ombu_search_services` and `ombu_get_service`. Anonymous may use them: the module's `access mcp server` permission is granted to the anonymous role, which is safe only because both tools are read-only over what anonymous already sees. Any tool that writes or charges must check its own access.

The module and that permission were first enabled in DDEV only, outside `config/sync`. Turning it on in SER5 was Leo's call, and he made it: see the next entry; `config/sync` carries it since 2026-11-03, because a deploy's `cim` had switched it off.

Decidido por Leo (2026-11-03): "si, agrega mis listados al mcp" (answering whether to sell our own listings over MCP, charging with `quebracho/x402`), and the footer and `/llms.txt` link to it. One paid tool, `ombu_call_service`, instead of one per seller: any listing with a `field_service` is sold through it, so a new seller needs no code. The payment is the library's `X402McpMiddleware` wired in `McpPayments` with the site's facilitators, claims and payment log, so a sale over MCP counts for reviews like one over HTTP. The tool runs only for a call that middleware admitted: Drush's STDIO transport has no middleware and sells nothing. `/llms.txt` mentions the MCP only where `mcp_server` is on (`_ombu_llms_txt()`); the footer link follows the route.

Decidido por Leo (2026-11-03): "podemos actualizar ombu para que use los modulos x composer en lugar de mapear el volumen?". DDEV no longer mounts `x402_pay`, `wallet_auth` or `ai_provider_universal`: they run from `web/modules/contrib`, as in prod. The mounts stay available in `.ddev/docker-compose.dev-modules.yaml.example` for working on a module.


### /market runs on Meilisearch, with `matching_strategy: last`

Decidido por Leo (2026-11-09 16:09): "1 last 2 commit y deploy", answering whether the search should keep `matching_strategy: last` (more results, best first) or `all` (an AND, as the database did), and whether to move `/market` to Meilisearch. So the `market` view has `listings_meilisearch` as its base table (3e5502a), that index has the `role_access` processor, and several words are no longer an AND. Deployed to SER5 the same day: backup `/data/docker/ombu/pre-3e5502a-20261109-1606.sql.gz`, maintenance mode, `git pull --ff-only`, `drush deploy`, `search-api:reset-tracker` and `search-api:index` on `listings_meilisearch` (2,831 of 2,831), maintenance off. Checked after: `/`, `/market` (with a typo, which finds results), `/market.json`, `/mcp` and `/blog` answer 200, no errors in the log; the only 503 was a crawler during maintenance. The 136 tests of the Ombú suite passed first. `listings` and `market_db` stay for the catalogue JSON and the MCP tools.

### The listings index keeps who may view each item

Decidido por Leo (2026-11-03): "puedes ajustar los indices de search_api para que no indexen no publicados y respeten los niveles de permisos?". Unpublished listings were already out of the index (`entity_status`, with `index_directly`). The `listings` index now also has Search API's `role_access` processor: it stores, per item, the roles whose entity access allows `view`, and every query is filtered by the current user's roles. Its hidden field `role_access` is in the index config (`config/sync` and the module's `config/optional`); importing the processor alone does not add it, because `preIndexSave()` only runs when the index is saved through its form or code.

Caveat: the roles are decided when an item is indexed. Changing who can view listings (a permission, a role) needs `drush search-api:reset-tracker listings && drush search-api:index listings` (about a minute for 2,800 listings). So does the deploy that first brings the processor: until then the items have no roles and the market is empty. The Meilisearch index is not touched.

The link to `/mcp` in the footer is a link of the `footer` menu (`ombu.links.menu.yml`), so the menu system checks access, caches and translates it; `AgentHooks` removes it where `mcp_server` is not installed.

Decidido por Leo (2026-11-03 11:30): enabled the MCP in SER5 himself, giving `access mcp server` to the anonymous role (he asked which permissions; the answer was that one only, not the prompts one): "ya lo habilite, podes probarlo". Claude tested `https://ombu.quebracho.digital/mcp` right after (`initialize`, `tools/list`, `ombu_search_services`, and an unpaid `ombu_call_service` returning the PaymentRequired). `/llms.txt` already announces it. A `drush deploy` right after switched it off, because `config/sync` did not carry the module; Leo turned it on again and asked for production's configuration to be exported into `config/sync` ("exporta la configuracion actual de ser5 a config/sync asi el proximo deploy no rompe nada"), so the next deploy keeps it.

## 2026-11-06

### 8004scan: an importer next to Circle's, measured first

Decidido por Leo (2026-11-06): "creo que cambie de opinion, quizas si podamos hacer el importer de 8004 y que conviva con el de arc y los que vayamos agregando, entonces tambien tendria sentido agregar los campos o un campo general json y actualizar sus valores con el importer de arc?" Then: "consulta cuantos agentes tienen endpoints y cuantos tienen reviews verificados", and a detailed prompt for jcode (`prompt_jcode_8004scan.md`, not tracked).

What 8004scan's documentation says (site, API page, OpenAPI file, ERC-8004 spec, still a Draft):

- The REST API (`https://api.8004scan.io/api/v1`, key in `X-API-Key`) lists agents, filters them by `owner_address` and lists feedback. Anonymous use is 30 requests a minute and 1,000 a day; a free key is 600 and 100,000. It documents no way to register an agent or send feedback; those are on-chain.
- An agent's endpoints are in its detail (`GET /agents/{chain_id}/{token_id}`), not in the list.
- `giveFeedback` needs no permission from the agent (anyone but its owner or operator). The optional feedback file has a `proofOfPayment` (`fromAddress`, `toAddress`, `chainId`, `txHash`) that can carry an x402 payment.

What was measured on 2026-11-06:

- 2,332,699 agents; 415,854 with `x402_supported`; 145,092 of those on mainnet; **77** of those with a verified endpoint (41 on Base, 4 on Arc); 7,403 on mainnet with at least one feedback.
- Verified reviews: none found in a sample of the 100 latest feedbacks (no `offchain_data`, no `proofOfPayment`). A small sample; phase 0 widens it.

Decided:

- **An importer for 8004scan that lives beside Circle's.** It reuses `upsert($item, $source)` and the multi-catalogue `field_markets`; what assumes `'circle'` (`block()`, `retireMissing()`, `unmarkMissing()`, the published status) is generalized so one importer never retires another's listings.
- **Only agents with a callable endpoint.** An agent becomes a listing only if its endpoint answers 402 with valid `accepts` (`SellerProbe`). No "discovery" listings: they cannot be sold or tested.
- **One general JSON field, `field_registry`, one key per registry** (`erc8004` first). It is outside `field_source_hash`, and Circle's `upsert()` does not overwrite it. A separate enrichment step fills it by matching `field_seller_address` with `owner_address` (EVM only); the import command can call it.
- **Measure first.** Phase 0 is a read-only drush survey; if fewer than 5 agents pass the 402 probe, the work stops for Leo's look.
- **The label is "Registered on ERC-8004", never "verified".** 8004scan's `is_verified` is self-declared; Ombú's `field_verified` means something else.
- **One contract for every importer.** Decidido por Leo (2026-11-06): "utiliza la funcionalidad de la libreria Quebracho/x402 para checkear listas negras y agrega ese chequeo en los listings de arc tambien, deberia estar definido en la interface de los importers". A `CatalogImporterInterface` declares the blacklist check, so no importer, today's or a future one, can exist without it. It uses `quebracho/x402`'s `AddressCheck` and `TokenBlacklist` on every `payTo`, for Circle's listings too. The library asks only the tokens it lists (an asset not in its `TOKENS` passes), so the USDC of the networks we import is added through `$tokens`. A node that cannot answer counts as unchecked: nothing is imported and nothing is retired.
- **Only verified endpoints and the free plan's rate limit.** Decidido por Leo (2026-11-06): "ponle un rate limit que se ajuste al plan gratuito, solo importamos listing con endpoint verificados y que no esten en ninguna lista negra". About 500 requests a minute and 90,000 a day, through Drupal's `flood` service, below the free plan's 600 and 100,000.
- **Reviews only when the transaction's receipt matches the wallets.** Decidido por Leo (2026-11-06): "solo se importan los comentarios donde el recibo de la transaccion coincida con las wallets". A feedback becomes a review only if its payment transaction has a USDC transfer from the wallet that signed the feedback to the listing's `payTo`; `ReviewVerifier` already knows how to read that receipt. One transaction backs one review. A revoked feedback, or one without proof of payment, is not imported. Few or none may pass; the rule is not relaxed to fill the list.
- **Work order (superseded 2026-11-06 13:07, see below):** the 8004scan importer is stopped. The phases in `prompt_jcode_8004scan.md` do not continue for 8004scan.

- **Source: the x402 catalogues, not 8004scan.** Decidido por Leo (2026-11-06 13:07): "vamos por la opcion C, que es Bazaar/PayAI?". Read as: stop the 8004scan importer and take the next source from the CDP Bazaar (`GET https://api.cdp.coinbase.com/platform/v2/x402/discovery/resources`) and PayAI (`https://facilitator.payai.network/discovery/resources`). Each resource must answer 402 with valid `accepts` through `SellerProbe` and pass the blacklist before it becomes a listing. Measured on 2026-11-06: 17 of 23 unique Bazaar resources answered 402 with `accepts`; 0 of 40 sampled `payTo` wallets are registered on 8004scan. The 8004scan survey stays in the repo as a measurement.
- **Measured 2026-11-06 (wider sample, read-only, not in the repo):** the catalogues are much bigger than the first 23. Bazaar reports 36,302 resources (x402 v2) and PayAI 18,560 (v1). The first 2,000 of each were fetched and 150 random unique resources per catalogue probed with an unpaid GET:
  - Bazaar: 2,000 unique resources on 656 hosts, 684 `payTo`; networks mostly Base (2,248 accepts), Solana (757), Polygon, Arbitrum, Arc (`eip155:5042`, 106). Probe: 124 of 150 answered 402 with a `PAYMENT-REQUIRED` header, on 97 hosts; 11 gave 404, 9 gave 405 (POST-only), 3 gave 200.
  - PayAI: 1,995 unique resources on only 162 hosts and 200 `payTo`; a few hosts dominate (agent402.tools 599, a pinggy tunnel 397, writerslogic 199). Probe: 122 of 150 answered 402 (121 by header, 1 with `accepts` in the body), on 28 hosts; 24 did not connect.
  - Then validated with `drush ombu:catalog-survey --pages=20 --sample=150 --seed=7` (SellerProbe; live `accepts` must match the catalogue's network, asset, payTo and amount; payTo asked to Circle's USDC contract through Alchemy on Ethereum, Base, Polygon, Arbitrum, OP and Avalanche). Bazaar: 71 importable, 59 importable with payTo unchecked (Solana, Arc mainnet and other tokens), 10 whose live 402 differs from the catalogue, 6 malformed or a bad amount, 4 failed the probe; on 100 hosts. PayAI: 21 importable, 26 with payTo unchecked, 51 differ from the catalogue, 22 malformed or not `exact`, 23 resolve to private addresses (tunnels), 7 failed the probe; on 22 hosts. No sampled payTo was frozen. The mainnet USDC addresses in the command were written from memory and are still to be confirmed against Circle's list.
  - Superseded by the line above: the header's `accepts` was not decoded and validated, and the blacklist was not run. Hosts with hundreds of resources, and tunnels like pinggy, call for deduplicating by host and `payTo` before importing, so listings aren't flooded.

- **The decision model classifies; the origin of each tag is kept.** Decidido por Leo (2026-11-06 13:26): "podemos agregar un campo de multples valores a un vocabulario tipo tags con dos campos origen y valor, onda circle, mcp? solo para que quede registrado, pero la categoria final la decide nuestro llm decision model?" and "Si, usamos la IA de ombu". So a multi-value field of pairs (origin, value), like Circle's or MCP's tags, records where each tag came from. The final category is chosen by the decision model from the closed taxonomy, Circle's listings included.

- **Injection means quarantine, not import.** Decidido por Leo (2026-11-06 13:26): "si el llm detecta inyection, ese listing no se importa o lo deja en cuarentena para analizar? ... ombu es un safe place para agentes!!! cero tolerancia!!". A listing the model flags as injection is not imported and is kept in quarantine for analysis; it is never published. A model answer alone cannot admit a listing: anything not clearly passed stays out.

- **Amount and payer checked against `accepts`, in the importer's interface.** Decidido por Leo (2026-11-06 13:26): "Acepto comparar monto y remitente con accepts, deberia ser parte de la interface del importer, circle tambien deberia implementarlo, asi no tenemos tanta basura". The check goes in `CatalogImporterInterface` with the blacklist, and Circle implements it too.

- **On-chain verification, with a rate-limit plan.** Decidido por Leo (2026-11-06 13:26): "Verificamos on chain". The public RPC rate-limited us; the plan (failover, cache, keyed provider only if Leo creates the account) is still to be decided. Leo asked whether accounts are needed; that is his decision.

- **Experimental decision model.** `ai_provider_universal_decision` is marked experimental and its operation is still changing upstream; any use goes behind an Ombú interface, with a pinned version and a fail-closed answer. Decidido por Leo (2026-11-06 13:47): "el modulo es nuestro, soy el manteiner (somos)". The label stays because the upstream AI core's Decision operation (AI 1.6) is still moving, not because the module belongs to someone else.

- **Alchemy first for on-chain checks.** Decidido por Leo (2026-11-06 13:47): "vamos con Alchemy primero". App `ombu.quebracho.digital` (Marketplace), with the Node API and the chains Base, Ethereum, OP, Polygon, Solana, Arbitrum and Avalanche. The key is in `.ddev/.env` as `ALCHEMY_API_KEY` (git-ignored), never in the repo or in chat. Seven chains answered `eth_blockNumber` / `getSlot` with the key on 2026-11-06. Leo paid the plan and redeemed the $1,000 credit himself. The credit expires 90 days after redemption, on 2027-02-04, and is applied to the monthly invoices until spent or expired (Alchemy's mail). Leo (2026-12-08): after it expires, downgrade the plan from Pay As You Go.

- **jcode stopped after the survey; the survey was fixed.** Decidido por Leo (2026-11-06 12:22): "jcode no paro, yo lo detuve, ya habia arrancado la fase 1" (no phase 1 file exists on disk or in any branch, checked the same day). Decidido por Leo (2026-11-06 12:22): "puedes corregir los 4 puntos. mueve a un branch nuevo". The four review points are fixed in `f95d46c`; jcode's two commits moved from `feat/blog` to `feat/8004scan-importer`, which is based on the `feat/blog` tip (`7589498`) so DDEV keeps its enabled modules.

- **Measured 2026-11-06, with the fixed survey (`drush ombu:8004scan-survey`):** 77 candidates (the earlier 20 was the API's default page size, not the candidate count), 0 with a 402 and valid `accepts`, 0 wallet matches, 0 feedbacks with a resolvable proof. The failures: 44 answered 200 (web pages), 17 have no http endpoint, 6 answered 404, 4 timed out, the rest redirected. Phase 0's stop rule applies: fewer than 5 pass the 402, so the work stops for Leo.
- **Rules for the developer session (jcode):** drupal.org's AI policy (disclosure line, a human responsible), and look for what Drupal's API already offers before writing any function of our own.

Not decided, Leo's call: registering Ombú listings as ERC-8004 agents or publishing verified-purchase reviews as feedback (on-chain, costs gas, goes out under Ombú's name); badges; a cron; the push of this work to the public repo.

Unverified: how many of the 77 pass the 402 probe, and how many agents carry proof of payment. Phase 0 answers both.

### A blog inside Ombú, its posts seeded from files

Decidido por Leo (2026-11-06): "vamos a crear un blog dentro de ombu, antes que nada, snapshot de lo que hay ahora, config y db, luego agrega el blog, crea una primera entrada en todos los idiomas contando como empezo ombu, con listados propios de quebracho y con los del market de arc". Before the change: the DDEV database and the active config were saved in `~/backups/ombu/2026-11-06_0901/` (plus a DDEV snapshot, `pre-blog-2026-11-06_0901`).

- **A new content type `blog`**, not the existing `article`: `article` is the paid x402 demo (priced, summarised), and a blog post is free and public. Translated in English, Spanish and Portuguese like the pages; `/blog/[title]` aliases through Pathauto; `/blog` is a view that lists only the posts in the visitor's language. All of it is in `config/sync`.
- **The link is the module's, not a menu entry in the database:** `ombu.blog` in `ombu.links.menu.yml`, in the main menu (it was first in the footer).
- **Posts are content, so they live in the database, not in config.** Each post is a file in `scripts/blog/` (one array: date, and a title and body per language); `scripts/seed-blog.php` creates or updates them, idempotently, and leaves alone a post that was edited on the site (`OMBU_SEED_FORCE=1` to overwrite). That is how a post reaches production: `drush php:script ../scripts/seed-blog.php`, as with `seed-pages.php`.
- **A post names a listing by its SKU (`{{ours-ping}}`, `{{circle-…}}`), never by its id.** Ids differ between databases; SKUs do not. The seed turns each into the listing's URL in the post's language and stops with an error if no listing has that SKU.
- **Not done:** RSS, and a mention in `/llms.txt`. The blog's list is answered as markdown since 2026-11-06 (`/blog.md`, `BlogMarkdownSubscriber`, commit `28559a3`); its Spanish date line still shows English month names.

Decidido por Leo (2026-11-06): "agrega blog al menu principal, usa el blog como home, modifica el post para darle mas onda, usa fotos libres de derechos. luego agrega otro post contando como es el proceso de importacion de listings del market de arc".

- **The blog is the home page** (`system.site` `page.front: /blog`, in `config/sync`). The market stays one click away, in the main menu. The old home was `/market`.
- **The home shows cards, not an entity list.** `/blog` is a view of fields (photo, date, title, teaser), styled by `css/blog.css`, attached from the existing `views_pre_render` hook. The rendered entity showed the author's avatar and "Submitted by admin", so posts no longer show an author (`display_submitted` off) and carry their date as the first line of the body.
- **Each post has a photo, `field_image`, for its card.** The seed copies the module's file as a managed file. The post carries its own photo with a caption in the body. Translatable, so each language has its own alt text.
- **Photos are public domain or CC0**, from Wikimedia Commons, kept in the module (`images/blog/`) with their authors and licences in `CREDITS.md`. In the repo, not in `sites/default/files`, so a deploy carries them. One candidate was dropped: an old photo of an ombú with identifiable children in it.
- **Second post:** how Circle's catalogue is imported (`scripts/blog/how-the-arc-market-gets-in.php`). Every claim in it was checked against `CircleCatalogImporter`; it says nothing of what is not deployed yet (the 8004scan importer, the blacklist).
- **Known:** the menu now has "Home" and "Blog", which lead to the same page.


### Our own Meilisearch module, not the contrib one

Decidido por Leo (2026-11-06 15:21): "no vamos a usar el modulo de drupal, vamos a crear nuestro propio modulo custom que quizas lo hagamos contrib en base a nuestro fork". So `quebracho_meilisearch` (from our fork, commit `02951a5`) is the module; the contrib `drupal/meilisearch` is not a dependency, and the tests enable `quebracho_meilisearch`, not `meilisearch`. Whether it becomes contrib later is a decision for Leo, not for the tests.

- **Tests:** namespace `Drupal\Tests\quebracho_meilisearch`, the test module's config names match its IDs, and the Meilisearch key comes from `MEILISEARCH_TEST_KEY`.
- **Server:** DDEV's Meilisearch is in `.ddev/docker-compose.meilisearch.yaml`. Checked 2026-11-06: there is no key mismatch. The container runs with the addon's default `ddev`, and `settings.php` gives Drupal the same key under DDEV; the "26" was the size of `.ddev/.env.meilisearch`, which holds only `MEILISEARCH_TAG`. Production needs its own server and key.
- **Config in `config/sync` (2026-11-06):** the server, the `listings_meilisearch` index and `ombu_similar_meilisearch` moved from `config/meilisearch/`, and `quebracho_meilisearch` is in `core.extension`. Uninstalling the contrib `meilisearch` had deleted DDEV's server (it depended on that module) and disabled the index; the server now depends on `quebracho_meilisearch`, the three files were imported alone (`cim --partial --source=../config/meilisearch`) and the 2,814 listings re-indexed. `Similar` pings the server first, so a site without Meilisearch serves the database view.

### The blog's list reads as markdown

Decidido por Leo (2026-11-06 15:21): "los listados de blog tambien deberian poder verse en .md". `/blog.md` and `Accept: text/markdown` on `/blog` answer with the published posts (commit `28559a3`), because x402_pay does not render view pages as markdown.

### No merge until every test passes; the verifier agent is Claude's design

Decidido por Leo (2026-11-06 15:50): "no se mergea hasta que no den todos los tests ok, tu decide sobre el agente verificador". So `feat/blog` (today this branch's tip) does not reach `main` while any suite of ombu or quebracho_meilisearch fails (21 failures and 2 errors in Meilisearch at the time).

The verifier, as Claude decided it on Leo's delegation:

- **One service, `ResourceVerifier`, for the importers and the paid product.** The importers run the same checks before a listing exists; the paid agent sells them. The checks: the live 402 and its `accepts` match the catalogue (`SellerProbe`); payTo not frozen by the token (`TokenBlacklist`); payTo not on OFAC's SDN list (Chainalysis' sanctions oracle, `0x40C5…C8fb`, `isSanctioned`, asked on Ethereum for every EVM address, since the list is the same everywhere: it answered on Ethereum, Polygon, Arbitrum, OP and Avalanche, not on Base, on 2026-11-06); payTo has received USDC before (Alchemy transfers, a count, informational); payTo or owner registered on ERC-8004 (8004scan, informational). Anything that cannot be asked is reported "unchecked", never as clean.
- **Paid by x402 in two parts, per URL checked.** $0.003 when the job is started (it returns an id; at most 20 URLs per job), $0.007 per URL when the report is fetched; a job not finished answers 202 and charges nothing; a job that failed charges nothing more. $0.01 per URL in all.
- **First the service with tests, then the paid route, then an MCP tool.** Built on `feat/catalog-importer`, in dev only; nothing is deployed without Leo's OK.

### quebracho_meilisearch gets its own repository

Decidido por Leo (2026-11-06): "puedes separar el repo del modulo quebracho_meilisearch? y lo comiteamos a un repo de github bajo quebracho? ... quizas en algun momento lo aportemos como contrib a drupal", and public when asked ("Público"). So the module is at https://github.com/quebracho-digital/quebracho_meilisearch (local clone `~/Proyects/quebracho_meilisearch`). Its history is the contrib module's up to our three proposals, then one commit with the rename; composer name `quebracho/quebracho_meilisearch`, and the README and `.info.yml` say it is a fork, not the official package. Its suite passes on its own (112 tests, 988 assertions, `scripts/test.sh`).

Decidido por Leo (2026-11-06): "por ahora no aportamos, vamos a darle unos dias mas al de meilisearch ... cuando deployemos a ser5, deberia usar el modulo custom", and, asked how: "Por composer desde GitHub". So Ombú drops its copy in `web/modules/custom/quebracho_meilisearch` and requires `quebracho/quebracho_meilisearch` from the GitHub repository, pinned to `dev-main#7b0e45a`; it installs into `web/modules/contrib/`. No drupal.org contribution for now: the upstream maintainer gets a few more days to answer. With the module from Composer: quebracho_meilisearch 112 tests, 988 assertions, 0 failures (against DDEV's Meilisearch, `MEILISEARCH_TEST_URL` set; `ddev test` alone skips 60 of them).

### The home is a view

Leo (2026-11-06 14:04) asked for "una home con una view" with blocks (market hero with "Try our sellers", latest posts, latest sales, featured, newest and best rated listings), a template per display, and for agents too; on 2026-11-06 he corrected a controller: "porque un controlador? no ibas a hacer una view para la home?". So `ombu_home` was a view (superseded 2026-11-08, see the end of this file): its blocks are still views displays, and Best rated still sorts by `ombu_rating`. Not done: a markdown version of the home, and tests of its own for the sort and the view.

### No import from 8004scan; Meilisearch in production; publish without the pt-br review

Decidido por Leo (2026-11-08): "pense que no ibamos a importar de 8004scan, no habia nada serio como importar, por eso vamos a importar desde otros catalogos". So 8004scan stays a survey command; the next importer reads the x402 catalogues.

Decidido por Leo (2026-11-08): "instala meilisearch en prod antes de deployar". So `deploy/compose.yaml` runs Meilisearch v1.55.0 beside web and db, its master key `MEILI_MASTER_KEY` in `deploy/.env`, handed to the search_api server by `settings.prod.php`.

Decidido por Leo (2026-11-08): "Publica y traduce a todos los idiomas, es la primera vez que me pides revision del pt". The posts ship in en, es and pt-br without a native pt-br review. The first post keeps a record of Tameion and Arc Microgrants (the twenty winners by name, Ombú live on mainnet with no mention or feedback).

### Bazaar and PayAI importers: only what has verified activity on chain

Decidido por Leo (2026-11-08 17:20): "creo que no vamos a usar 8004scan para nada, no era muy util ni tienen nada verificado, puedes comenzar con los importers de Bazaar y PayAI? vamos a importar solo listados que tengan actividad verificada en la blockchain monto y payTo contra accepts". So 8004scan is dropped altogether (its survey command stays only as a measurement), and `DiscoveryCatalogImporter` (one class, two services: `ombu.bazaar_importer`, `ombu.payai_importer`) lists a resource only when `ResourceVerifier` passes it and payTo has received USDC on chain:

- The live 402 must list the network, asset, payTo and amount the catalogue announced; payTo is not frozen by the token nor on OFAC's list; at least `$minTransfers` (1) incoming USDC transfers to payTo (Alchemy). Only the `exact` requirements on the six EVM mainnets whose USDC is checked are judged; Solana and Arc are not imported (no verified contract here).
- What cannot be asked (a node, the seller) is not imported and, if it was, not retired; only a "no" retires. A listing whose entry did not change is not asked again; a run verifies at most 200 new or changed resources (`$budget`).
- By hand only (`drush ombu:import-catalog bazaar|payai`, narrowed with `--only-tags`, `--price-match` and `--max-age-days` since 2026-11-17), not from cron. Not deployed. Circle does not run these checks yet; moving them into `CatalogImporterInterface` and into Circle is still open.

### Metatag writes the tags; the home moves to Layout Builder

Decidido por Leo (2026-11-08): "pasa la home a layout builder. creo que es buena idea instalar metatag y configurarlo para mandar extra info para agentes sobre cada pagina y como navegarla mas amigablemente". Metatag (with Open Graph and Twitter cards) replaces the hand-written tags of `SocialHooks`; the module keeps only the values that depend on the page, as tokens (`[current-page:ombu-url|type|description|image|markdown]`, `MetatagHooks`). For agents it writes three links on every page: the Markdown twin (market searches; a post and a listing already get theirs from x402_pay), `llms.txt` as `describedby`, and `/openapi.json` as `service-desc`, each with its media type. The share links of `Share` stay as plain links: the contrib sharing modules load third-party scripts.

The home is a node of the `home` type (`scripts/seed-home.php`, address `/home`, front page) whose layout lives in config: Structure > Content types > Home page > Manage display > Manage layout. Blocks: the views blocks of `ombu_home` (featured, latest, top) and `blog:home`, and `HomePartBlock` for the hero, the sales and the strip for agents. Reorder, add or remove them there and export the display. Not done: the layout is one column; the home has no editable text of its own.

Not done in the importers, found by the review of 2026-11-08 and left for the contract work (the maximum age of a check was added on 2026-11-16, see the stop switch section): a POST resource is verified by the 402 its GET answers; a "no" on an existing listing retires it only at the end of a complete run; and one transfer of any amount is enough activity.

### The home stays as it is; the next step is a module for humans and agents

Decidido por Leo (2026-11-08 19:39): "Por ahora dejemos asi la home, ya la vamos a sofisticar, quizas podamos hacer un modulo de home que permita personalizar la home para humanos y para agentes?". So the home stays a Layout Builder page of the `home` type, its layout in config (the order Leo set on the production site is the one in the repo, `724caba`..`09c26fd`). A module that lets one customise the home for people and for agents is an idea for later; Canvas is the candidate to look at (not checked against Drupal 11.4). Leo asked whether to recycle the `page` type with a layout per content item instead: left open, with its cost noted (the layout would live in the database, not in config, and every existing page would change).

Decidido por Leo (2026-11-08 19:39): "habria que mejorar un poco la pagina de edicion de productos, pero por ahora zafa". The product edit form stays as is for now; the idea is to group its fields with field_group and hide the technical ones from sellers.

Decidido por Leo (2026-11-08 19:39): "quedo muy bien, deploya, este es un deploy menor, creo que no amerita entrada de blog". The deploy of the home's spacing and the unified "What's new" went to SER5 (`09c26fd`) with no new post. Earlier the same day: "si, haz esa revision, luego deploya y luego crea un nuevo post" (the deploy of `ecdfcab`, fixed by `90d23f0`), and "quizas se puedan unificar" (one "What's new" for 8 November under /blog/whats-new-2026-11-08; the evening-only post is unpublished).

Featured services: the home's block exists but only shows listings with "Featured on the home page" ticked on their edit form. Leo added some from the admin on 2026-11-08.

### Apache's access logs go to a volume, detailed; GoAccess comes after

Decidido por Leo (2026-11-08 21:26): "empecemos por configurar los logs del apache en un volumen que no se pierdan, luego ponemos la aplicacion, no concozco goaccess, pero suena bien, por ahora configura docker compose y que guarde logs detallados". So `deploy/` writes a file a day, `access-YYYY-MM-DD.log`, to the `logs` volume (`/var/log/ombu`) in a richer format (visitor address from Cloudflare's header when the connection comes from a private address, time taken, host, country, Accept, Cloudflare's request id), and `logs-prune` deletes files older than `LOG_DAYS` (90). The docker log keeps its default copy. The analysis application (GoAccess) is the next step; not installed. Leo also asked whether Ombú goes down if the Minisforum does, and whether SER5's own tunnel with Caddy could carry it: left as a question for him (see the answer given on 2026-11-09).

Decidido por Leo (2026-11-08 21:36): "llevalo a produccion y domani temprano, a primera hora, cambiamos el tunel para que use el de ser5". The access-log change was deployed to SER5 (`96906ad`): the `logs` volume (`ombu_logs`) holds `access-YYYY-MM-DD.log`, with the visitor's real address (checked on the production site with a request of Leo's own), the country, the time taken, what the client accepts and Cloudflare's request id; `logs-prune` runs. Tomorrow's change, for the session that does it: Ombú's tunnel moves from the Minisforum's to SER5's (both run `cloudflared`, which tunnel carries `ombu.quebracho.digital` is set in Cloudflare's dashboard, not in a file). The service behind it must be `http://192.168.1.66:8097` (the port is bound to that address only): the proxy then connects from `192.168.1.66`, which `reverse_proxy_addresses` in `deploy/settings.prod.php` already trusts, and the log's rewrite trusts any private address. Not needed: Caddy. Check afterwards that the home answers 200 over https, that the log shows the visitors' own addresses and that a paid route answers 402 with an https resource.

Decidido por Leo (2026-11-08 21:38): "los logs se rotan? dejemoslos un poco mas de 90 dias, podemos zipear los logs anteriores?". Apache already starts a file a day; `logs-prune` now gzips the files a day old or more and deletes the compressed ones older than `LOG_DAYS`, 120 by default (was 90). The retention counts from the day a file is compressed, a day or two after its own date.

Decidido por Leo (2026-11-08 21:41): "podemos dejarlos 6 meses si ocupa tan poco, pero quizas, con suerte, crezca el trafico", and "habria que monitorear como crece el uso del disco con los logs". So `LOG_DAYS` defaults to 180, and `logs-prune` adds a line a day to `/logs/size.csv` (date, files, kilobytes) in the `ombu_logs` volume to see the growth. "deploya el cambio de logs": deployed to SER5 the same day. A disk alert for the host (Beszel) is still to set.

### The stop switch, the library's 0.5.1 and what else it offers

Decidido por Leo (2026-11-15): "crea la funcionalidad de stop switch en ombu usando los metodos de la libreria, el stop switch, primero pone la libreria en pausa y luego el sitio completo en solo lectura ocultando toda billetera y reemplazando el 402 por un error temporal". Done on the branch `chore/x402-0.5.1`, with `drupal/x402_pay` 1.0.0-beta5 and `quebracho/x402` ^0.5.1 (the upgrade of `HANDOFF-x402-0.5.1.md`). `Drupal\ombu\Stop` pauses payments with x402_pay's switch (library file first, then state) and then marks the site stopped; `StopSubscriber` answers 503 to every write and every payment, hides every wallet in every response with one filter by pattern (EVM and Solana addresses become `[hidden]`; staff see the site as it is) and turns a 402 into `503 payments_paused`. The MCP sale (`McpPayments`) did not look at any switch before: it now asks both and passes the library's to its middleware. README, "The stop switch".

Decidido por Leo (2026-11-16 00:24): "acepto tu propuesta de los comandos drush". So `drush x402:stop` pauses payments alone and `drush ombu:stop on|off|status` does both. A site stopped refuses payments by itself, even if x402_pay's switch is resumed alone.

Decidido por Leo (2026-11-16 00:24): "agrega una funcionalidad para publicar una entrada nueva del blog cada vez que el sitio se para o reactiva todo templetizado con la categoria, título, cuerpo con el motivo, en todos los idiomas". `StopPosts` publishes one post per stop and per resume, translated into every language of the site, from the templates of config `ombu.stop` (category "Service status", titles, bodies with `{reason}` and `{date}`; editable at `/admin/config/services/ombu-stop`). The reason is public and escaped; one per language can be given (`--es`, `--pt-br`, or the form), else the main one. A failure to write the post never undoes the stop.

Decidido por Leo (2026-11-16 00:24): "implementa todas las candidatas de la libreria, primero los test y si el código no los pasa, avisame y propón solución". Done, tests first:

- `Field`: `ResourceVerifier` judged a payTo with a pattern ending in `$`, which lets a final line break through (the defect of the library's audit, in our own code). The new test failed on the old code; it now uses `Field::is(Field::ADDRESS, …)`.
- `PayeeAllowlist` (the task of 2026-11-05): a listing that already exists is verified against the wallets it came in with (`field_pay_to` and the payTo of its `field_accepts`); a catalogue entry or a live 402 that names another one fails `payto_not_allowed` and the listing is retired, until staff accept the new wallet (below). Sellers cannot edit payTo, so editing needed nothing.
- `ChainalysisOracle` replaces the hand-written call to the sanctions oracle in `ResourceVerifier`.
- `Screening`: our own allow and deny lists of wallets, asked in every sale (HTTP and MCP) through `AddressCheck`; `drush ombu:screen`. `ChainalysisApi` is asked too when `CHAINALYSIS_API_KEY` is set, and a sale goes on if it does not answer (OFAC's list is asked locally first).
- `PayingHttpClient`: `scripts/lib/buyer.php` no longer uses x402_pay's deprecated `Buyer`, `Signer`, `Eip712` and `Networks`; it buys inside a `Budget` (`BUYER_MAX_USDC` per network and run, 1 by default), which the old one did not have.

Not taken: the library's `Reconciler` and ledgers (x402_pay's own `Reconciler` already runs on them), `PayingMcpClient` (no script of ours buys over MCP), `CasperExact` and `NearExact` (no new chains now).

Decidido por Leo (2026-11-16 00:24): "solo espera mi aprobación para el deploy". Nothing of this is in production. Not tried: a real purchase (DDEV prices on Arc mainnet, real money) and the malformed payment of the audit against a live paid URL (`scripts/check-newline-payment.php`: in DDEV a paid URL answers 502 without `X402_GAS_KEY`, which the dev environment never had); run it against production after the deploy.

Decidido por Leo (2026-11-16 05:07): "puedes resolver el cambio de billetera del catalogo? tienes forma de identificar univocamente cada listado sin usar la billetera?". Yes to both. A listing of a catalogue is named by its source, its URL and its HTTP method (`field_source`, `field_endpoint`, `field_http_method`; the SKU is a hash of them): the wallet was never part of it, so a seller that changes wallet keeps the listing, its id and its reviews. Two things were missing and are done:

- A check has a maximum age (`DiscoveryCatalogImporter::MAX_AGE`, a week): an entry the catalogue did not change is asked again once its last check is older, within the run's budget. Before, a seller whose own answer named a new wallet while the catalogue said the same was never asked again.
- A listing refused for its wallet alone is kept in a list for staff: `drush ombu:wallet-changes bazaar` shows it (old and new wallet), and `--accept=<id>` runs every other check again on the new wallet (freeze list, sanctions, activity) and, on a pass, takes it. The listing comes back on the next run, when it is compared with the catalogue. Nobody accepts a wallet automatically: a changed address is also what an attack in the middle looks like.

Decidido por Leo (2026-11-16 05:26): "puedes pushear". The branch `chore/x402-0.5.1` is on GitHub; the deploy still waits for his word.

Decidido por Leo (2026-11-16 05:26): "los listados deberia guardar el historial de billeteras para habilitar comentarios, mismo que la billetera cambie, un comprador que uso la vieja, deberia poder dejar comentarios". Done: a listing keeps the wallets it stops paying in `field_past_accepts` (JSON: network, asset, payTo, until), written on every save by `ReviewVerifier::remember()` (hook `commerce_product_presave`), whoever changes the wallet: an importer, staff accepting a new one, a seller's key. A review's purchase is accepted if it paid a wallet of now or of then. The history gives no rights: who manages a listing (`sells()`, `listingsOf()`) is still who it pays today. Limit: a wallet changed before this field existed is not in any history.


Decidido por Leo (2026-11-16 05:48): "ten en cuenta que para comentar necesita coincidir la billetera con el monto en la fecha de la transacción y una vez hecho el comentario, esa transacción no se debe poder volver a usar para comentar en ningún otro listado". So the history is dated and complete: at each change of a listing's offers (a wallet, a price, a network) `field_past_accepts` gets everything it offered until then, with the time. A review's purchase is judged by the block's time: it must pay the wallet the listing had that day, at least the price of that day (`ReviewVerifier::at()`). A payment to the old wallet made after the change, or to the new one at the old price, is refused. A transaction whose time the node does not give is judged by today's offers. The second rule was already so and now has a test: a transaction that backs a review backs no other, on any listing, however its hash is written. Our own listings were and are tied to the sale in `x402_pay_log`, which names the listing.

Decidido por Leo (2026-11-16 05:58): "podemos agregar una faceta que muestre listados por billetera?", and to the proposal of a filter linked from each listing, "ok, hazlo". The indexes had no wallet until now. A Search API processor (`ombu_wallets`) adds the wallets a listing pays today as the field `wallet` of both indexes (`listings`, `listings_meilisearch`). `/market?wallet[]=…` and `/market.json?wallet=…` filter by it (an EVM address however it is written), the MCP search takes `wallet`, and it is a facet: the wallets with most listings (30 in the JSON, 10 on the page). Every listing links to "Other services paid to the same wallet". Only today's wallets are indexed, not the history. Production needs both indexes indexed again after the deploy.

Decidido por Leo (2026-11-16 07:03): "pense que ya tenias claro que cada deploy va con un blogpost, porque mierda no queda publicado". Every deploy goes with its post, published: `scripts/blog/whats-new-2026-11-16.php` is no longer a draft and the seed of the deploy publishes it. No post of a deploy is left as a draft again.

Decidido por Leo (2026-11-16 07:09): "ok, ya mergee a main, deploya y ten en cuenta que debes publicar el blog en produccion". Deployed to SER5 the same morning, `3e5502a` to `9113344`: `drupal/x402_pay` 1.0.0-beta5, `quebracho/x402` 0.5.1, the stop switch, the wallets we refuse, the wallet history and the reviews by the day of the purchase, the search by wallet, and the post of the deploy, published in the three languages (`/blog/whats-new-2026-11-16`). The pull request was merged before the commit that publishes the post, so that commit went to `main` by itself (`9113344`). Database backed up first (`pre-9113344-20261116-0705.sql.gz` on SER5); the site was in maintenance from the pull to the end of the indexing, a few minutes.

Checked on the production site after it: the home, the blog, the post in each language, `/market` and `/mcp` answer 200; an unpaid call to a paid URL answers 402; a payment whose nonce ends in a line break answers `402 invalid_payload` (it was the 500 of the audit; `scripts/check-newline-payment.php`, no money moves); `/market.json` has the wallet facet (30 wallets) and `?wallet=` the first of them gives its own count; both indexes are at 100 %; `drush ombu:stop status` says running; no error in the log. Not tried in production: stopping the site, a real purchase, a review against a wallet history. The import of config also brought `views.view.ombu_home`, the blog teaser display and the listing form display back to what the repository holds.

### An admin dashboard for the vitals, and the actions behind them

Decidido por Leo (2026-11-16): "Agregar dashboard de admin de quebracho desde donde se pueda operar facilmente, poner en pausa, agregar o consultar blacklists, blogs, comentarios, mensajes, etc...". `/admin/ombu` (permission *View the Ombú dashboard*) is read-only and draws one card per vital: stop switch, sales, search, cron and queues, imports, the screening lists, changed wallets, errors from dblog, moderation and blog. A strip above the grid links to every card in attention; the cards are the same `Vitals` service whether the page, a Layout Builder block or the Views area renders them, so a kernel test can assert the numbers without a browser.

The actions live in their own Drupal forms; the dashboard only links to them. Every one carries CSRF protection and leaves a line in the `ombu` logger with the user, what changed and the target.

- The stop card links to the existing `/admin/config/services/ombu-stop` (permission *Stop and resume Ombú*), now shown as a button and only to someone who can use it.
- `ScreeningLists` is shared by `drush ombu:screen` and `/admin/ombu/screening` (permission *Manage the Ombú screening lists*): the deny list is seen, added to and removed from with a confirmation, and the allow list is read-only. Addresses are validated as EVM or Solana; the command inherits the check.
- `WalletChanges` is shared by `drush ombu:wallet-changes` and `/admin/ombu/wallet-changes/{id}/accept` (permission *Accept changed wallets on Ombú listings*). The confirmation shows the wallet on file and the new one; accepting calls `DiscoveryCatalogImporter::acceptWallet()`, prints every verifier check and only a pass replaces the wallet. The permission is separate from the screening lists: this action rewrites a listing, not just a list.
- Blog, comments and contact are links to Drupal's own screens; the dashboard has no editor or moderation form of its own.

Errors and the blog span the full grid; the other cards keep a compact grid. Text is left-aligned, numbers right-aligned, `0x…` values are shortened in the middle with the full value in `title`, and the page works in Gin, in dark mode and on a phone without JavaScript. The dashboard templates are split into the page, the summary, one card and the changed-wallet list, each part in one file.

Tests for the two services and each form (403 without permission, confirmation before the write, service called once with the right arguments) ran in DDEV on 2026-11-17 after four fixes: the two confirmation forms redeclared FormBase's `$routeMatch` as readonly (a fatal error on every cache rebuild), `Vitals` imported `Markup` from the wrong namespace (the errors card always showed "no data"), and the new kernel tests installed ombu's config before comment's and cast `Url` objects to strings. Dashboard, screening, wallet-change and importer suites: 40 tests, OK.

### Deployed 2026-11-18: dashboard, price-match imports, SubQ and Drupal core 11.4.13

Decidido por Leo (2026-11-18): "deploya", after asking to update Drupal for the critical core advisory (SA-CORE-2026-017, installer RCE).

SER5 went from `a348e51` to `6429954`: the admin dashboard and its forms, the import options, the SubQ backend (`ai_provider_universal` at `f5c81fc`) and core 11.4.10 → 11.4.13. Database dump taken first (`pre-6429954-20261118.sql.gz`). `composer install --no-dev`, `drush deploy` (no pending updates or deploy hooks) and `drush cr` ran clean; `drush status` shows 11.4.13. The post `/blog/whats-new-2026-11-18` is seeded, published and carries the advisory in en, es and pt-br.

Checked on production: 200 on `/`, `/es/`, `/pt-br/`, the post in en and es, `/market.json` and `/mcp`; `/admin/ombu` gives 403 logged out; `drush ombu:screen list` and `drush ombu:stop status` answer (site and payments running). The core fix was applied with `composer update --no-cooldown` once; the two-day cooldown stays in composer.json.

### A2UI: the seller draws the UI, Ombú renders it with Drupal's own elements

Decidido por Leo (2026-11-22 10:12): "porque ombu deberia generar a2ui si no existe? no es algo que debe definir el vendedor?", "no se puede mapear el render de google a componenetes de drupal?", "yo prefiero empezar con x402 que es mas lo nuestro" and, on the plan below, "ok, arranca con el spike".

[A2UI](https://a2ui.org/specification/v1.0-a2ui/) (v1.0, the current spec) is Google's open protocol for an agent to send a UI as JSON instead of code. Today a listing's "Try it" is a textarea of JSON. The plan:

- **The seller defines the UI.** Ombú never invents one from the input schema; a listing without A2UI keeps the textarea.
- **Drupal elements, not Google's JavaScript renderers.** `src/A2ui/` reads the messages (`Surface`, `Pointer`) and draws a subset of the basic catalog as render arrays (`Renderer`). The list of components is the allowlist: what is not in it is skipped and logged, text is always escaped, an image loads only if the caller allows it, functions that act (`openUrl`) are never run, and a button only names its action. `List` and the other containers draw a template over a list in the data model (relative paths and `@index` read the item, at most 100 items), and the functions that only compute run: `formatString` (paths only), `formatNumber`, `formatCurrency` (the code after the amount, `1,234.50 USDC`) and `pluralize` (English forms). Paying stays Ombú's flow; a payload cannot start it.
- **Wired into our own services' "Try it".** A listing has an optional `field_a2ui` (update 10036; staff edit it, a seller does not yet). If it holds a surface, `ListingHooks` draws it in place of the JSON textarea, without the seller's own buttons (the page has one action, Ombú's pay button, and the surface's data model is the body that is sent), and `buy.js` writes what the buyer typed at the bound paths. The field refuses what cannot be drawn when it is saved (`OmbuA2uiSurface`). A listing from `/market/sell` has no "Try it" at all (its buyers pay the seller directly), so a third-party seller gets nothing from the field until that is decided.
- **Tests:** `A2uiSurfaceTest`, `A2uiPointerTest`, `A2uiRendererTest`, `A2uiSurfaceConstraintTest` and the official contact form as a fixture.
- **x402 comes next, then MCP.** The seller would declare the UI in an `extensions.a2ui` of the 402 and the discovery item, as `bazaar` does for schemas. There is no official A2UI extension for x402, so that shape is ours to propose. It needs a small change in `quebracho/x402` (`X402Middleware` builds the 402 body without extensions today), then `x402_pay`. MCP has an official binding (`application/a2ui+json` resources and tool results); `ombu_get_service` could return it.

Checked: `opis/json-schema` 2.6.0 rejects the official example's own components (`unevaluatedProperties`) that upstream's ajv suite accepts, so that one check is skipped in `A2uiConformanceTest` with the reason. No PHP or Drupal renderer is listed on a2ui.org.

Decidido por Leo (2026-11-22): "empecemos con nuestros servicios, quizas crear un servicio nuevo que pueda aprovechar a2ui en su totalidad? luego soportar los otros catalogos". Third-party sellers and catalogs beyond the basic one come after a service of ours uses A2UI end to end.

### The seller check: a service of ours that uses A2UI at both ends

Decidido por Leo (2026-11-22): "si me sirve tu propuesta", after "quizas crear un servicio nuevo que pueda aprovechar a2ui en su totalidad?".

`sellercheck` (0.005 USDC) says whether to hire a listing: hire, reject or ask a human, with the reasons. It is `SellerCheck`: no model, so the answer is the same every time, and it reads only what Ombú holds (price against the budget, retired, the rating of verified reviews, at least three of them before an average counts). It is the same three verdicts the buyer agent reaches with a model.

- **Input** is a listing's id or its endpoint URL and an optional budget; "Try it" is an A2UI form stored on the listing (`field_a2ui`).
- **Answer** is plain JSON for agents (`verdict`, `verdictLabel`, `listing`, `budget`, `reasons`) with an A2UI card under `a2ui` for people: a template over the reasons, `formatString`, `formatCurrency`, `pluralize` and `@index`. Agents ignore the key.
- **The page draws the card** by posting its messages to `/ombu/a2ui/render` (`access content`, POST only, nothing kept): the same renderer and allowlist as the form, answered with headers that make the HTML inert (`default-src 'none'; sandbox`, `nosniff`, `no-store`). The browser never draws A2UI itself.
- **Not done:** the seller key. `seed-listings.php` needs `SELLER_KEY_SELLERCHECK` and a run on production for the listing to exist there; it was only seeded in dev. A paid call and the click on "Pay" were not tried: dev has no gas key and Chrome was not connected.


### The catalogue importers are built on Feeds

Decidido por Leo (2026-11-22 13:24): "me gustaria usar feeds para los importers para quien ya lo use, le agrega mucha flexibilidad, puede ser eso o pulir los importers de bazaar o payai".

Decidido por Leo (2026-11-22, minutes later), which replaces the first reading ("for sites that already run Feeds", an integration next to the importers): "creo que los importers deberian haber sido en feeds desde un inicio, es mas drupal way y ya resuelven un monton de cosas como para extender otros catalogos como autenticacion, plugins, tampers, eventos, batch process, es como reinventar la rueda".

The catalogue importers (`CircleCatalogImporter`, and `DiscoveryCatalogImporter` for Bazaar and PayAI) move onto Feeds: a fetcher, a parser and a processor per catalogue, with tampers, events, batch processing and authentication coming from Feeds instead of from our own code. It is not an adapter beside the current classes, and Feeds is a dependency of Ombú, not an option. Nothing is built yet. The first step is installing Feeds in dev and reading its API to see which version fits `^11.1 || ^12`, where the seller verification, the wallet checks and the budget of `DiscoveryCatalogImporter` live as processor, tamper or event code, and how the rule that only a complete run retires listings (and the guard against a catalogue that shrinks by half) is kept.

Decidido por Leo (2026-11-22): "dejemos el importer actual para testing cuando hagamos el feed de circle", and "ten en cuentas todas nuestras funcionalidades y chequeos para implementar en feeds, actualiza readme y documentacion". The current importer classes stay untouched while the Feeds ones are built, so the Feeds version of each catalogue can be compared against the old one on the same fixtures; the Circle feed comes last and uses that comparison. Every check and feature of the current importers has to exist in the Feeds version, and the README and the docs are updated with it. The development is done by an Opus subagent.

#### How it was built (2026-11-22)

- **Feeds 3.2.0** (`drupal/feeds:^3.2`, released 2025-11-20, outside the two-day cooldown). It is the only line there is: no 4.x exists on drupal.org's packages. Its `feeds.info.yml` says `core_version_requirement: ^10.2 || ^11`, so Ombú's own `^11.1 || ^12` now only holds on 11 until Feeds supports 12. Its plugins are still annotation plugins (`@FeedsFetcher`, `@FeedsParser`, `@FeedsProcessor`, read by `FeedsPluginManager` with `AnnotatedClassDiscovery`), and the states come from `feeds.state_factory`; the code was read in `web/modules/contrib/feeds`, not remembered.
- **Feeds holds the run, Ombú's plugins hold the rules.** One fetcher (`ombu_catalog`: paged discovery API, https only, 10 MB a page, a key from the Key module in a header), two parsers (`ombu_discovery`, `ombu_circle`: an entry as Ombú's shape, deduplicated per run) and two processors (`ombu_discovery_listing`, `ombu_circle_listing`). Feeds gives the paging step by step, the batch on the feed's page, the cron queue, the persistent lock per feed, the clean stage (which is how listings are retired) and its events. Feeds' entity events run on every listing saved.
- **Not Feeds' entity processor, no mapping, no tampers.** A listing is written from what Ombú verified (the live 402 for Bazaar and PayAI, the provider's spec for Circle), not copied field by field from the catalogue; mapping raw catalogue fields onto listings would skip the checks. The processors implement Feeds' `ProcessorInterface` and `CleanableInterface` directly. Tampers act on mapped fields, so they do not apply; a site that wants to change a listing as it is saved listens to `feeds.process_entity_presave`.
- **The catalogue's address is the feed type's configuration**, not the feed's: only who administers feed types can change it, and it is exported and reviewed like the rest. Feeds types every processor's settings as its entity processor's; `CatalogFeedHooks` types them by processor id (`feeds.processor.*` keeps the entity processor's schema for any other).
- **The feed types ship in `config/optional`** (a test or a site without Feeds still installs the module's other config) and are not scheduled. The feeds are content: `CatalogFeeds::feed()` creates each one the first time, and update 10039 installs Feeds and creates the three. Circle's cron still runs its importer, so nothing runs twice.
- **A run is a Feeds state** (`CatalogRun`, stage `ombu_run`): wiped when an import begins, saved after every step, so the rule "only a whole run retires" holds whether the import runs in one request (drush), as a batch or in the cron queue. Whole means: the last page was read, no `max`, no error, every parsed item processed. The keys read in the run (deduplication) are in the key-value store, written once per page, because Feeds saves every state after every item.
- **The guards are in the processor's `initialize()`**, called after each page is parsed: after the last one, a run that read nothing or less than half of the last whole run (`ombu.{source}_read`) gets an empty clean list, so the clean stage retires nothing; `clean()` asks the run again before each retirement.
- **An error in one item no longer aborts the run** (the importers threw): it is counted as `failed`, logged, and the run retires nothing. Feeds turns a run's `RuntimeException` into a message; `CatalogFeeds::import()` reads those, so drush fails with the cause.
- **Deliberate differences with the importers:** Circle has the two guards it lacked (with a 200 without `items`, `CircleCatalogImporter` retired every Circle listing, `~CircleCatalogImporter.php:120-135`), and a shrunk Circle catalogue also unmarks nothing; Circle reads a resource listed twice once; `max` on Circle counts skipped entries, as the importer's sum did; logo file names take a plain host only. The hashes are the importers' (`FORMAT` 1 and 3), so a listing either one wrote is `unchanged` for the other.

| Check or feature of the importers | Where it lives in the feed | Test |
|---|---|---|
| One import of a source at a time (`ombu.{source}_import`) | Feeds' lock per feed; `ListingProcessorBase::begin()` (from `CatalogFeedSubscriber` on `feeds.init_import`) also waits for the importer's lock and any other feed of the source; `CatalogFeeds::import()` refuses a locked feed | `testTheFeedWaitsForTheImporterOfItsSource`, `testLockedFeedIsNotStartedAgain` |
| Pages of 100, the last page (`count < 100` or `pagination.total`) | `CatalogFetcher::fetch()` (pointer in the fetch state) | `testItReadsEveryPageOfTheCatalogue`, `testMaxStopsTheFetcher` |
| An empty or broken answer is not an empty catalogue | `CatalogFetcher::fetch()` | `testBrokenCatalogueAnswerRetiresNothing`, `testBrokenSecondPageRetiresNothing`, Circle `testAnEmptyOrBrokenAnswerRetiresNothingUnlikeTheImporter` |
| `normalize()` (Bazaar and PayAI shapes, https only) | `DiscoveryParser::normalize()`; Circle's entry check in `CircleParser::normalize()` | `CatalogParserTest` (same output as `DiscoveryCatalogImporter::normalize()`) |
| `unsupported` (no usable entry) / Circle `skipped` (no exact) | `CatalogParserBase::parse()` | `CatalogParserTest`, Circle `testAnEntryWithoutAnExactRequirementIsSkipped` |
| A resource listed twice is read once | `CatalogParserBase::parse()` | `testTheSameResourceListedTwiceIsReadOnce` |
| `max`: stop after that many; a partial run never retires nor records its time | `CatalogParserBase::parse()` (stops the fetcher), `CatalogRun::whole()` | `testPartialRunRetiresNothing` (both), `testMaxStopsTheFetcher` |
| `onlyTags` (`skipped`, an existing listing stays) | `DiscoveryListingProcessor::handle()`, setting `only_tags` or the run's option | `testOnlyTagsNarrowWhatIsAsked`, `testOnlyTagsAsTheProcessorsSetting`, `testSkippedListingOfTheSourceIsNotRetired` |
| `blocked` (`ombu.{source}_blocked`, written by `ListingHooks::delete()`) | `ListingProcessorBase::blocked()` | `testDeletedListingStaysDeleted`, Circle `testDeletedListingIsNotImportedAgain` |
| `unsupported` (no exact USDC Ombú can verify) | `DiscoveryListingProcessor::handle()` | `testResourceOnlyPaidWhereOmbuCannotVerifyIsNotAsked` |
| `exists` (another source has it); never touches another source | `handle()`; the clean list holds only the source's listings | `testItNeverTouchesAnotherSourcesListing`, Circle `testFullRunLeavesAnotherSourcesListingsAlone` |
| `unchanged` (hash, volatile fields left out) | `handle()` of each processor, same hash as the importer | `testAnUnchangedEntryIsNotAskedAgainButChangedOneIs`, Circle `testAnEditWithoutNewLastUpdatedStillUpdates`, the comparisons |
| `stale()` and `MAX_AGE` | `DiscoveryListingProcessor::stale()`, `::MAX_AGE` | `testAnUnchangedEntryIsAskedAgainWhenItsCheckIsOld` |
| Budget (`deferred`) | `DiscoveryListingProcessor::handle()`, `CatalogRun::$verified`, setting `budget` | `testTheBudgetLimitsHowManyAreVerifiedAndNothingIsRetiredForIt` |
| Verification; `unverified` keeps an existing listing | `handle()` with `ombu.resource_verifier` (built in `begin()`: no key, no page read) | `testWhatCannotBeAskedIsNotListed`, `testVerifierThatThrowsIsUnverified`, `testListingIsNotRetiredWhenTheCheckCouldNotBeAsked`, `testWithoutTheNodeKeyNothingIsRead` |
| `rejected` and `reasons` (`reason()`) | `handle()`, `reason()`, `CatalogRun::reason()` | `testFailedCheckIsNotListedAndIsCounted`, `testListingThatFailsTheChecksNowIsRetired` |
| `payees()`; another wallet is refused, retired and noted (`ombu.catalog.wallet_changed.{source}`) | `handle()`, `payees()`, `note()` | `testAnExistingListingIsCheckedAgainstTheWalletsItDeclared`, `testAnUnchangedEntryIsAskedAgainWhenItsCheckIsOld` |
| `walletChanges()`, `acceptWallet()` | `DiscoveryListingProcessor::walletChanges()`, `::acceptWallet()` | `testStaffAcceptTheNewWalletAndTheListingStaysTheSame`, `testAcceptingWalletOfAnotherSourceIsRefused` |
| `inactive` (minimum transfers) | `handle()`, setting `min_transfers` | `testResourceWithoutActivityOnChainIsNotListed`, `testTheMinimumActivityIsSetting` |
| `coherent()`, `priceAt()` (price match, window) | `DiscoveryListingProcessor::coherent()`, `::priceAt()`, settings or run options | `testPriceMatchOnFirstImportTakesTheCurrentPrice`, `testPriceMatchDatesEachTransferByThePriceHistory`, `testMaxAgeDaysDemandsRecentTransfer` |
| The listing: fields, variation, SKU, price, provider and tag terms; `checked` noted | `save()`/`handle()`, `ListingProcessorBase::write()`, `term()`, `provider()`, `written()` | `testVerifiedActiveResourceBecomesPublishedListing`, Circle `testListingCarriesItsProviderPaymentAndOperation`, `testEveryChainItIsPaidOnWhateverTheScheme`, the comparisons |
| Circle: ours (URL and payTo), markets marked and unmarked | `CircleListingProcessor::handle()`, `ours()`, `unmarkMissing()` in `afterWholeRun()` | `testListingAddedByHandIsMarkedNeverOverwritten`, `testOurListingOnCircleIsRecognizedByItsUrlAndPayTo` |
| Circle: one spec per provider per run, the OpenAPI operation, an unreachable spec | `CircleListingProcessor::spec()` | `testOneSpecFetchPerProviderPerRun`, `testAnUnreachableSpecLeavesTheListingWithoutIt` |
| Circle: logos | `CircleListingProcessor::logos()` in `afterWholeRun()` | `testProviderGetsItsSiteIconOnce` |
| `retireMissing()`: retired, published, not deleted, comes back | the clean list (`initialize()`), `ListingProcessorBase::clean()` | `testListingTheCatalogueNoLongerAnswersForIsRetiredNotDeleted`, Circle `testWhatCircleDropsIsRetiredAndComesBack` |
| The guard: nothing read, or under half of the last run (`retire_skipped`, `ombu.{source}_read`) | `ListingProcessorBase::initialize()`, `guardsAgree()`, `postProcess()` | `testCatalogueThatShrinksByHalfRetiresNothing`, `testAnEmptyCatalogueRetiresNothing`, Circle `testCatalogueThatShrinksByHalfRetiresNothingUnlikeTheImporter`, `testAnEmptyCatalogueRetiresAndUnmarksNothing` |
| `ombu.{source}_last` only after a whole run | `ListingProcessorBase::postProcess()` | `testPartialRunRetiresNothing`, `testBrokenSecondPageRetiresNothing` |
| The counts and the log | `CatalogRun::summary()`, logged in `postProcess()` and kept as the last report | `testTheLastReportIsKept`, the comparisons (the log line itself is not asserted, as before) |
| `source()` | the processor's `source` setting | `testEachCatalogueHasItsFeedType`, `testCircleHasItsFeedType` |
| The fetch: the catalogue's own query, a key, https, size | `CatalogFetcher::page()` | `testTheFetcherSendsTheKeyAndKeepsTheQuery`, `testTheFetcherRefusesHttpAndOversizedPages` |
| Same result as the importer | the whole feed | `testTheFeedAndTheImporterLeaveTheSame` (both catalogues); live partial runs in dev, both orders |
| A run spread over many requests (Feeds' cron queue or batch) keeps the rules | `CatalogRun` (a Feeds state), the clean list, the keys read in the key-value store | `testCronRunInStepsKeepsTheRules` |

Without an equivalent in the feeds yet, on purpose: `SellForm` (a third party listing a service) still writes through `CircleCatalogImporter::upsert()`, since it is not a catalogue run; `WalletChanges::accept()`, `drush ombu:wallet-changes` and the dashboard's accept form still call the importers' `acceptWallet()` (same state keys as the processor's); Circle's cron (`ListingHooks::cron()`) still runs its importer; the feeds do not implement `CatalogImporterInterface` (Feeds' `import()` is the run). `drush ombu:catalog-survey` is read-only and stays as it is. Switching these over and removing the importers is the next step, Leo's call.

### Review first, then Feeds tampers for the content fields

Decidido por Leo (2026-11-22): "ok, revision y luego paso 2, commit y actualiza documentacion", answering the proposal to keep the security checks inside the processor, make the content fields (name, description, categories, tags) mappable with `feeds_tamper`, and review the new code before wiring anything.

The order is fixed: an independent review of the Feeds code (Drupal review and a security audit) comes first, then the tamper work for the content fields with the review's findings fixed, then commit and documentation. The checks that decide whether a listing enters (verification, OFAC and freeze lists, wallets, allow and deny lists) stay in the processor and no feed configuration can turn them off. Sanitization is applied when the listing is written, whatever a tamper did to the value.

### Where the Feeds work stands (2026-11-22, end of day)

Done in dev: the Bazaar, PayAI and Circle feeds, with the full module suite passing (331 tests). The importers are untouched and are the reference for tests. Not done: wiring (`SellForm`, `WalletChanges`, the Circle cron, the dashboard form still use the importers), the tampers for the content fields, and the fixes of the review, which are listed in `web/modules/custom/ombu/CATALOGUE_FEEDS.md`. The security audit of the new code is in the same file: seven findings, none high or critical. Nothing was run on production. Work continues the next day: review findings first (A1, A3, M3, M4, M5), then the tampers for the content fields, then the wiring.

### The market facets name their sources, and a listing says whether it was paid

Asked by Leo (2026-11-26), to the jcode session: "puedes agregar un campo de origen al indice de search_api y agregarlo al facet?" and "tambien podriamos tener una facet para filtrar listados con transacciones reales?". Requests, not decisions: what follows is how they were done. The facet labels and the field's values are translated in `config/sync/language/es` and `pt-br` (added in review, 2026-11-26).

Both indexes already carried `field_source` and the market view already had the facet, but it showed the keys (`bazaar`, `payai`) and was labelled "Seller". The facet is now labelled **Source** and names each value from the field's own `allowed_values` (`ombu_source_name`, `ListLabelProcessorBase`): Quebracho, Third party, Circle Agent Marketplace, Coinbase Bazaar, PayAI. The URL keeps `?seller[]=` so links that exist keep working. `ombu_update_10041` adds `bazaar` and `payai` to `field_source` on sites where the field did not allow them while listings already carried them.

A new field, `field_activity` (`paid`, `unpaid`, `unknown`; default `unknown`), holds what the on-chain check saw, and the **Transactions** facet filters on it (`?transactions[]=`, `ombu_activity_label`): "With transactions", "No transactions", "Not checked". The Discovery processor writes it from the verifier's answer (`activity`: NULL when the index could not tell); Circle writes `unknown`, because its catalogue is never checked on chain. It is a stored field and not something computed at query time because the answer is only known when the check runs, and the index must hold it to facet on it. `ombu_update_10040` installs the field and fills what existed before it: `paid` for Bazaar and PayAI listings (that was their check) and `unknown` for the rest.

"How do I import only listings with transactions?" is a question about the import, not the facet: the feed type's processor (`/admin/structure/feeds/manage/ombu_bazaar/processor`) holds `min_transfers` (1), `price_match` and `only_tags`, and one run can narrow it from drush (`--min-transfers`, `--price-match`, `--max-age-days`, `--only-tags`); `--min-transfers` was added with this. After the deploy both indexes need indexing again for the new field's values (cron does it, or `drush search-api:index listings_meilisearch`).

### The share links are their networks' marks, and the name stays for whoever needs it

Reported by Leo (2026-11-26), to the jcode session: "no se porque los links para compartir en redes se ven los nombres en lugar del icono, eso ya lo habiamos resuelto". A bug report, not a decision. Git has no earlier commit with share icons in the module (checked 2026-11-26, `git log -S ombu-share__icon`): if they were solved before, it was somewhere else.

Each network is now its mark and not its name (`templates/ombu-share.html.twig`, a macro over the module's own copy of the icons, Bootstrap Icons, MIT): a row of seven words wrapped on a phone and read as a list of labels, and the marks are recognised before the names are. The icons are inline SVG in the module and not a sprite from the theme: the theme's curated set has no Bluesky and no Mastodon, so a `<use>` would leave two links empty, and a subtheme or a change of theme would take the rest away.

Nothing is lost to a screen reader or to a person who does not know a mark: the name stays as the link's accessible name and as its tooltip (`aria-label` and `title`), with "(opens in a new tab)" on the six that leave the site, and the copy button keeps "Copy link" as a visually hidden label while its mark turns into a check for two seconds (`js/share.js`). `Share::links()` and the block are unchanged, so nothing new is loaded from any network: each link is still a plain address until a person follows it.

Tested by `ShareRenderTest` (kernel): one anchor per network of `Share::links()`, each with a mark and with no visible text; the copy button with its two marks; and that no `<use>` or `<img>` is used. A network added to `Share::links()` without a mark here fails that test.

### x402_pay will accept more than USDC, one currency per price, before any swap

Decidido por Leo (2026-11-26): "lo segundo" (first version: price and payment in the same currency, USD or EUR; the exchange rate waits for a second stage), after "me gustaria tener una opcion de multicurrency en x402_pay".

A buyer who holds EURC and not USDC is helped by the seller accepting EURC, not by Ombú quoting a third party's swap: nothing leaves our server, no aggregator sits between buyer and seller, and the payment is still one signed transfer the budget checks already cover. The issue from Peach (an Arc swap aggregator offering funding quotes on listings) is not integrated; if buyers ask, an optional external link the buyer's browser opens. Not started: see HANDOFF.md, "Abierto".

### La seguridad en reposo: primero las copias y el disco, el cifrado de campos al final

Decidido por Leo (2026-11-26): "por ahora deja registrado el hallazgo y tus sugerencias", después de preguntar "¿no deberíamos encriptar el contenido de la base de datos? especialmente los datos sensibles de clientes o para el proyecto de crm? supongo que drupal ya lo tiene resuelto".

Respuesta corta: Drupal no cifra el contenido de la base, y cifrarlo como medida general no resuelve la exposición real. Core resuelve las puertas alrededor de los datos (contraseñas con `password_hash`, sesiones y formularios firmados, tokens de un solo uso, secretos fuera de la configuración con el módulo `key`), no los datos. Lo que los datos necesitan, en este orden, es copias protegidas, disco protegido, acceso acotado y segundo factor para el personal; el cifrado por campo viene último y solo para los pocos campos que lo justifican, porque deja el campo sin consultas, sin filtros ni facets, el índice de Search API guarda el texto plano igual, y la clave vive en el mismo servidor que la aplicación (una SQLi o un admin comprometido la leen).

Nada se implementó: el hallazgo, la evidencia medida el 2026-11-26 y el plan están en `SECURITY.md`. El orden propuesto: (1) dumps con permisos `600` y cifrados con `age`/`gpg`, fuera del checkout y con retención, (2) argon2id para contraseñas, (3) cifrado en reposo de `/data` (LUKS o InnoDB con keyring fuera del volumen), (4) `tfa`/`seckit` y trazas de auditoría, (5) las notas del CRM (`crm_activity.details`) con libsodium y versión de clave, fuera de los índices, (6) nunca datos de tarjeta.

Lo medido: los dumps del nodo en `/data/backups/dumps` son texto plano y modo `644` (419 MB de Ombú, más OpenEMR y Authentik), el deploy deja 17 dumps propios de 912 MB en `/data/docker/ombu` con modo `664`, `/data` y los discos de backup no tienen LUKS, las contraseñas son bcrypt costo 10 (argon2id disponible), no hay segundo factor, y la PII de Ombú es chica (7 usuarios, 1 orden, 0 perfiles en producción). Lo que ya está bien: las 15 claves usan `key_provider: env` y el backup nocturno va a restic, que cifra su repositorio (corrijo lo que dije en el chat sobre backups "sin cifrar": el que no está cifrado es el dump en disco y el del deploy, no el repositorio).

## 2026-12-02

### The market's filters are not links a crawler can pile up

On 2026-12-02 ElevenLabs' crawler made about 45,000 requests to `/market.md?...` in six and a half hours (about two a second; the database and the web container never rested). It did nothing wrong by its own rules: every filtered view of `/market.md` offered the same ~140 filter links (category, network, provider, payment, tag, seller, wallet), each one *added* to the filters of the page it was on, and `robots.txt` and `/llms.txt` said nothing. With 3,782 listings the graph of URLs is, for a crawler, endless, and every node costs a search. The crawler is welcome; the trap was ours. This is the first fix, found with Leo, who asked to tell crawlers how to read us instead of turning them away (a `Disallow` was the first idea, and he did not want it).

What changed, from most to least effective:

1. `/sitemap.xml` (`SitemapController`): every public listing (its address, when it changed, its `.md` as an alternate) and the market's pages; an index of `/sitemap/N.xml` files beyond 10,000 URLs (`ombu.crawler: sitemap_chunk`; the protocol allows 50,000). Built from one query on the tables, not by loading 3,782 products, because the importers touch listings all the time and the file is rebuilt whenever one changes; cached as one page for everyone, tagged `commerce_product_list`. `robots.txt` names it (`Sitemap:` line, appended by composer's scaffold from `scaffold/robots-additions.txt`: `web/robots.txt` is a scaffolded file, not ours).
2. A filtered `/market.md` (any filter, a search, or `retired`; `limit` and `offset` only page) lists no more filters, and says where to find them: the JSON lists every value with its count, and the unfiltered market has the facets as links. Those links are single-valued: each one on its own, never added to the query it came from.
3. A filtered `/market.md` answers `Link: <market.md>; rel="canonical"`: "this is a copy of that", for agents and for search engines. It does not say `noindex`: a canonical that points to another page and a `noindex` are conflicting signals (Google warns it may follow neither), and a markdown view is read by agents more than indexed. The filtered HTML `/market` keeps its own address as canonical, because people share filtered views (the share block, `Share::marketQuery()`) and a shared link whose preview points elsewhere would be worse; there `noindex, follow` is consistent, since nothing points away. A page of the whole market (`offset`, `limit`) is its own canonical. The filters of the HTML page are form fields (Better Exposed Filters), not links, so there is nothing to mark `nofollow`.
4. Every `/market.md` view opens with how to read Ombú efficiently (page with `?offset=N`, or `market.json?limit=100`; do not combine filters; `category` and `network` are the useful ones; the sitemap) and `/llms.txt` has a "How to crawl Ombú" section (`ombu_update_10042` writes it to config; `config/sync` carries the same text). The same words for every visitor, so it caches. A crawler that is a language model may read it; one that is not will not, which is why 1 to 3 do not depend on it.
5. A second line, `CrawlerThrottleSubscriber`: a client whose user agent matches `bot|crawler|spider` and that makes a GET or HEAD request (`ombu.crawler: pattern`) that asks for more than 20 filtered `/market.md`, `/market.json` or `/market` as markdown in 60 seconds (`limit`, `window`) is answered `429` with `Retry-After` and a line saying where to read everything. Counted with Drupal's flood service by *user agent*, not by address, because behind Cloudflare and Caddy every request comes from the proxy's addresses. A user agent is whatever the client says, so this is courtesy, not defence: `deploy/CRAWLERS.md` has the rate limit for Cloudflare and Caddy that is the defence, written, not applied. Never counted: browsers, the unfiltered or merely paged market, anything but GET and HEAD, a request carrying a payment.

Not done, on purpose: no `Disallow` for the crawler (Leo wants to be indexed, efficiently), no change to `/market.json` (its facet `url`s still add to the query; it is a data API, nothing links to it from a page, and `limit` caps it), and no hreflang in the sitemap (the site's default language only, for now).

What the review of the branch found and how it was settled (2026-12-02): the throttle first counted every `Mozilla/5.0 (compatible; ...)` crawler as one, so Googlebot would have shared a counter with the crawler it was meant to slow; it now counts each by its name. The sitemap is cached per host (`url.site`, its addresses carry it) and by `path_alias_list`, and its addresses are percent-encoded, because a seller's title becomes an alias and a sitemap with one invalid address is refused whole. `ombu.crawler` has range constraints, and a pattern that is not a regular expression is logged. Left as they are, and written in `deploy/CRAWLERS.md`: a spoofed user agent can get a chosen crawler throttled for a window, any payment header skips the throttle (the edge rate limit is the defence), a cached filtered response is served without being counted, the sitemap lists published listings from the tables and so may include one the search index does not show (compare its count with `market.json`'s `total`), and only the default language is listed.

Known limits, all on purpose: `/market.json` still lists a facet's `url` that adds to the query (a data API, nothing links to it from a page, `limit` caps it); the sitemap lists the default language only, with no hreflang alternates, although `es` and `pt-br` exist; and the sitemap and the search index may disagree (see above).


## Retired = unpublished (2026-12-03)

Decidido por Leo (2026-12-03): "era para mantener la reputacion de listados borrados en origen, pero si usar el sistema de drupal simplifica bastante, usemoslo". `field_retired` is gone: a listing its catalogue drops, or whose wallet changed, is unpublished, and published again when the catalogue lists it. Its reviews stay in the database and show again when it comes back; while it is unpublished its page is not public and sellercheck answers 400 (not found, not charged). `/market` no longer takes `retired=1`. Update 10043 moves the data before the deploy's config import deletes the field.

## SER5 break glass (2026-12-04)

Decidido por Leo (2026-12-04): "deberiamos cambiar esa politica, que pasa si es una emergencia y tenemos que tocar prod a mano porque el sitio esta caido?", and on the proposal: "me parece bien, deberias actualizar la documentacion y protocolos". The rule stands: Ombú reaches SER5 by commit, push and `scripts/deploy-ser5.sh` (git pull), and the guard (`.claude/hooks/ser5-guard.sh`) blocks the rest. What changes is the way out of an emergency:

- Only Leo opens it, from the prompt: `! scripts/ser5-unlock 60 "<reason>"` (minutes, at most 240). It writes `~/.config/ombu/ser5-unlock` with its expiry; the guard lets SER5 commands through until then and closes by itself. `! scripts/ser5-unlock off` closes it early; with no argument it says whether it is open.
- Not a password said in the chat: Claude would see it and could repeat it, and a log, a page or another session could carry it. The guard refuses any Claude shell command that names the script, its file or the guard (even text that only mentions them: docs about it are written with the editor).
- Every command let through is logged in `~/.config/ombu/ser5-unlock.log`. What was changed by hand goes into a commit afterwards, so prod equals the repo again at the next deploy.
- The guard's refusal says all this, so nobody looks it up mid-emergency: Claude tells Leo the command it needs and why, Leo opens the glass, Claude retries.
- Fridays still have no deploys. A hand change through the glass is not a deploy; the first one is the Apache rule of `6090ae5` (crawlers combining market filters).

### Break glass used: 2026-12-08, the fact-check credential

Leo opened it for 15 minutes ("credencial factcheck en el .env de producción"). The fact-check sellers had answered "Not available right now" for weeks: the checker on its server had been down since 2026-11-16 (its port was bound to an address the machine no longer had), and production never had `OMBU_FACTCHECK_API_AUTH`, nor did the checker have an `ombu` user. Done by hand, nothing in this repository changes:

- The checker's server, its compose file (not in git; backup next to it): port bound to the machine's current LAN address; user `ombu` with role `factcheck_api`, its password generated there and kept in a 0600 file there, for Leo to copy into the password manager.
- Production: one line, `OMBU_FACTCHECK_API_AUTH`, appended to `deploy/.env` (backup kept on the server), then `docker compose up -d web`. The secret never went through the chat.
- Checked: `Settings::get('ombu_factcheck_api')` gives the .60 URL and user `ombu`; a claim posted from `ombu-web-1` with that credential answers 200.

## Bazaar in the 402 and in the catalogue (2026-12-15)

Asked by Leo (2026-12-15 10:16): "no puedo creer que no este hecho bazaar, se lo pedi especificamente a claude code en mas de una oportunidad".

- **What a sale announces.** `quebracho/x402` (branch `feat/bazaar-extension`) puts an `extensions` object in the 402 and ships `Bazaar`, which builds `extensions.bazaar` (an example call and the draft 2020-12 JSON Schema it fits). `x402_pay` (branch `feat/bazaar`) builds it from the price event (method, MIME type, `setInput()`/`setOutput()`) for the 402 and for each `/x402/discovery` item. Ombú's `SellerSubscriber` gives each service's `field_input_schema` and its example (`Sellers::EXAMPLES`, the same the "Try it" form starts from; `names` gets one). An example that does not fit its schema publishes the generic shape instead: a discovery rejects an info that breaks its own schema (x402-conformance P9).
- **What an import keeps.** The Bazaar and PayAI feeds keep `extensions.bazaar.schema` in `field_bazaar_schema` (update 10044, same UUIDs in config/sync); `field_input_schema` and `field_output_schema` of those listings hold the example call, as before. The old importer classes stay as they are (2026-11-22). Circle's catalogue has no bazaar block.
- **Order.** Each piece works without the next: x402_pay leaves the extensions out with a library that has no `Bazaar`, and Ombú skips `setInput()` on an x402_pay without it. To publish them, a release of `quebracho/x402`, then of `x402_pay`, then Ombú's `composer update`.
