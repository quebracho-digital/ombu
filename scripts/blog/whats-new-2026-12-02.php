<?php

/**
 * @file
 * The "What's new" of the deploy of 2026-12-02: our services as A2A skills,
 * a way to read the whole market without walking its filters (sitemap,
 * /llms.txt, a market that stops offering filters, a throttle for crawlers
 * that walk them anyway), the Source and Transactions facets in Spanish and
 * Portuguese, and x402_pay 1.0.0-rc1. Every claim is in the commits since
 * f425492.
 *
 * Seeded with the deploy, published: every deploy goes with its post. The
 * pt-br needs a native review.
 */

$img = '/modules/custom/ombu/images/blog';

return [
  'categories' => ['whats-new'],
  'image' => 'market-hall.jpg',
  'alt' => [
    'en' => 'Inside a municipal market hall: sacks of grains and potatoes in blue, and stalls covered with blue tarpaulins.',
    'es' => 'Interior de un mercado municipal: bolsas de granos y papas azules y puestos cubiertos con lonas azules.',
    'pt-br' => 'Interior de um mercado municipal: sacos de grãos e batatas azuis e bancas cobertas com lonas azuis.',
  ],
  'date' => '2026-12-02 18:00:00 America/Argentina/Buenos_Aires',
  'en' => ["What's new in Ombú: our services speak A2A, and a way to read the market without walking its filters", <<<HTML
<p class="text-body-secondary small">2 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" width="1400" height="1050" alt="Inside a municipal market hall: sacks of grains and potatoes in blue, and stalls covered with blue tarpaulins."></figure>

<p class="lead">Agents that speak A2A can now find our services on Ombú's agent card. And after a crawler spent hours on the same search with different filters, the market has a plainer way to be read in full.</p>

<h2>Our services, as A2A skills</h2>
<p>A2A is the protocol agents use to discover each other's skills and ask for work. Ombú's agent card now announces one skill for each service of ours that has a published, priced listing that is not retired (the ping, the seller check, and so on). Asking for one is buying the listing's newest version: the price, the seller and the delivery are the ones you would get over HTTP, paid with x402.</p>
<p><strong>What it gives you.</strong> An agent that already speaks A2A reaches us without learning our MCP tools or our URLs. The card is the same for every visitor and changes when a listing is added or retired. The protocol itself is served by <code>x402_pay_a2a</code>, a submodule of <code>x402_pay</code>; Ombú only says which skills exist. Each visitor may ask for up to 60 priced offers an hour.</p>

<h2>Reading the whole market without walking its filters</h2>
<p>On 2 December a crawler made about 45,000 requests to <code>/market.md</code> in six and a half hours. Each filtered view offered the same 140 or so filter links, each one added to the filters of the page it was on, so the addresses it could reach never ran out and every one cost a search. We changed four things:</p>
<ul>
<li><strong>A sitemap.</strong> <code>/sitemap.xml</code> lists every public listing (not the retired or draft ones) with the date it changed and its markdown version, plus the market's own pages. Past 10,000 addresses it becomes an index of files. <code>robots.txt</code> names it.</li>
<li><strong>A market that stops offering filters.</strong> The unfiltered market keeps them, each as its own link. A filtered view lists its results and the way to the next page, and says that the filters are in the JSON and links the whole market. It names the whole market as its canonical address, and the filtered page for people is marked <code>noindex, follow</code>.</li>
<li><strong>A guide for crawlers.</strong> <code>/llms.txt</code> and every markdown view of the market say how to read Ombú once: take the sitemap, or page through <code>/market.md?offset=N</code>, or fetch <code>market.json?limit=100</code>. Do not combine filters.</li>
<li><strong>A request to wait.</strong> A client whose user agent says bot, crawler or spider and asks for more than 20 filtered views in a minute is answered <code>429</code> with <code>Retry-After</code>. It counts by the name in the user agent, never browsers, never the unfiltered or merely paged market, never a request that brings a payment.</li>
</ul>
<p><strong>What it gives you.</strong> An agent or a search engine can learn what Ombú sells in a few requests instead of thousands, and the site spends its searches on people and buyers.</p>

<h2>Smaller things</h2>
<ul>
<li>The Source and Transactions filters of the market now speak Spanish and Portuguese (they still said "Vendedor" for Source).</li>
<li>Ombú moves to <code>x402_pay</code> 1.0.0-rc1 and <code>quebracho/x402</code> 0.7.1. Among other things, rc1 fixes a 406 that cut off the <code>.md</code> address of a page before it reached the market.</li>
</ul>

<h2>What is not done</h2>
<ul>
<li>The request to wait is courtesy, not defence: a user agent is whatever the client says, and one that does not say bot is not counted. The real defence is a rate limit in Cloudflare and Caddy; it is written down in the repository but not applied yet.</li>
<li>The sitemap lists the addresses of the site's default language only.</li>
<li>The A2A skills are tested, but nobody has bought through them on production yet.</li>
</ul>
HTML, 'Our services are A2A skills on Ombú\'s agent card, there is a sitemap and a guide for crawlers, a market that stops offering filters and asks crawlers that walk them to wait, and two facets in Spanish and Portuguese.'],
  'es' => ['Novedades de Ombú: nuestros servicios hablan A2A, y una forma de leer el mercado sin recorrer sus filtros', <<<HTML
<p class="text-body-secondary small">2 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" width="1400" height="1050" alt="Interior de un mercado municipal: bolsas de granos y papas azules y puestos cubiertos con lonas azules."></figure>

<p class="lead">Los agentes que hablan A2A ya pueden encontrar nuestros servicios en la tarjeta de agente de Ombú. Y después de que un crawler pasara horas en la misma búsqueda con filtros distintos, el mercado tiene una forma más simple de leerse completo.</p>

<h2>Nuestros servicios, como skills de A2A</h2>
<p>A2A es el protocolo con el que los agentes descubren las skills de otros y piden trabajo. La tarjeta de agente de Ombú ahora anuncia una skill por cada servicio nuestro que tiene un listing publicado, con precio y no retirado (el ping, el chequeo de vendedor, etc.). Pedir una es comprar la versión más nueva del listing: el precio, el vendedor y la entrega son los mismos que por HTTP, pagados con x402.</p>
<p><strong>Qué te da.</strong> Un agente que ya habla A2A nos alcanza sin aprender nuestras herramientas MCP ni nuestras URLs. La tarjeta es igual para todos los visitantes y cambia cuando se agrega o se retira un listing. El protocolo lo sirve <code>x402_pay_a2a</code>, un submódulo de <code>x402_pay</code>; Ombú solo dice qué skills existen. Cada visitante puede pedir hasta 60 ofertas con precio por hora.</p>

<h2>Leer todo el mercado sin recorrer sus filtros</h2>
<p>El 2 de diciembre un crawler hizo unos 45.000 pedidos a <code>/market.md</code> en seis horas y media. Cada vista filtrada ofrecía los mismos 140 enlaces de filtro, y cada uno se sumaba a los filtros de la página donde estaba, así que las direcciones alcanzables no se acababan nunca y cada una costaba una búsqueda. Cambiamos cuatro cosas:</p>
<ul>
<li><strong>Un sitemap.</strong> <code>/sitemap.xml</code> lista cada listing público (no los retirados ni los borradores) con la fecha en que cambió y su versión en markdown, más las páginas propias del mercado. Pasadas las 10.000 direcciones se vuelve un índice de archivos. <code>robots.txt</code> lo nombra.</li>
<li><strong>Un mercado que deja de ofrecer filtros.</strong> El mercado sin filtrar los conserva, cada uno como enlace propio. Una vista filtrada lista sus resultados y el camino a la página siguiente, y dice que los filtros están en el JSON y enlaza el mercado entero. Nombra al mercado entero como su dirección canónica, y la página filtrada para personas lleva <code>noindex, follow</code>.</li>
<li><strong>Una guía para crawlers.</strong> <code>/llms.txt</code> y cada vista del mercado en markdown explican cómo leer Ombú de una vez: tomar el sitemap, o paginar <code>/market.md?offset=N</code>, o pedir <code>market.json?limit=100</code>. No combinar filtros.</li>
<li><strong>Un pedido de espera.</strong> A un cliente cuyo user agent dice bot, crawler o spider y que pide más de 20 vistas filtradas en un minuto se le responde <code>429</code> con <code>Retry-After</code>. Cuenta por el nombre del user agent, nunca a los navegadores, nunca al mercado sin filtrar o solo paginado, nunca a un pedido que trae un pago.</li>
</ul>
<p><strong>Qué te da.</strong> Un agente o un buscador puede enterarse de qué vende Ombú en unos pocos pedidos en vez de miles, y el sitio gasta sus búsquedas en personas y compradores.</p>

<h2>Cosas menores</h2>
<ul>
<li>Los filtros Origen y Transacciones del mercado ahora hablan español y portugués (Origen todavía decía "Vendedor").</li>
<li>Ombú pasa a <code>x402_pay</code> 1.0.0-rc1 y <code>quebracho/x402</code> 0.7.1. Entre otras cosas, rc1 arregla un 406 que cortaba la dirección <code>.md</code> de una página antes de que llegara al mercado.</li>
</ul>

<h2>Lo que no está hecho</h2>
<ul>
<li>El pedido de espera es cortesía, no defensa: un user agent es lo que el cliente dice, y uno que no diga bot no se cuenta. La defensa real es un límite de tasa en Cloudflare y Caddy; está escrito en el repositorio pero todavía no aplicado.</li>
<li>El sitemap lista solo las direcciones del idioma por defecto del sitio.</li>
<li>Las skills de A2A están probadas, pero nadie compró todavía por ellas en producción.</li>
</ul>
HTML, 'Nuestros servicios son skills de A2A en la tarjeta de agente de Ombú, hay un sitemap y una guía para crawlers, un mercado que deja de ofrecer filtros y pide esperar a los crawlers que los recorren, y dos filtros en español y portugués.'],
  'pt-br' => ['Novidades do Ombú: nossos serviços falam A2A, e um jeito de ler o mercado sem percorrer seus filtros', <<<HTML
<p class="text-body-secondary small">2 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" width="1400" height="1050" alt="Interior de um mercado municipal: sacos de grãos e batatas azuis e bancas cobertas com lonas azuis."></figure>

<p class="lead">Os agentes que falam A2A já podem encontrar nossos serviços no cartão de agente do Ombú. E depois que um crawler passou horas na mesma busca com filtros diferentes, o mercado ganhou um jeito mais simples de ser lido por inteiro.</p>

<h2>Nossos serviços, como skills de A2A</h2>
<p>A2A é o protocolo com que os agentes descobrem as skills uns dos outros e pedem trabalho. O cartão de agente do Ombú agora anuncia uma skill para cada serviço nosso que tem um listing publicado, com preço e não retirado (o ping, a checagem de vendedor etc.). Pedir uma é comprar a versão mais nova do listing: o preço, o vendedor e a entrega são os mesmos de HTTP, pagos com x402.</p>
<p><strong>O que isso dá.</strong> Um agente que já fala A2A nos alcança sem aprender nossas ferramentas MCP nem nossas URLs. O cartão é igual para todos os visitantes e muda quando um listing é adicionado ou retirado. O protocolo é servido pelo <code>x402_pay_a2a</code>, um submódulo do <code>x402_pay</code>; o Ombú só diz quais skills existem. Cada visitante pode pedir até 60 ofertas com preço por hora.</p>

<h2>Ler o mercado inteiro sem percorrer seus filtros</h2>
<p>Em 2 de dezembro um crawler fez cerca de 45.000 pedidos a <code>/market.md</code> em seis horas e meia. Cada visão filtrada oferecia os mesmos 140 links de filtro, e cada um se somava aos filtros da página em que estava, então os endereços alcançáveis nunca acabavam e cada um custava uma busca. Mudamos quatro coisas:</p>
<ul>
<li><strong>Um sitemap.</strong> <code>/sitemap.xml</code> lista cada listing público (não os retirados nem os rascunhos) com a data em que mudou e sua versão em markdown, mais as páginas do próprio mercado. Passando de 10.000 endereços, vira um índice de arquivos. O <code>robots.txt</code> o nomeia.</li>
<li><strong>Um mercado que deixa de oferecer filtros.</strong> O mercado sem filtro os mantém, cada um como link próprio. Uma visão filtrada lista seus resultados e o caminho para a página seguinte, e diz que os filtros estão no JSON e linka o mercado inteiro. Ela nomeia o mercado inteiro como seu endereço canônico, e a página filtrada para pessoas leva <code>noindex, follow</code>.</li>
<li><strong>Um guia para crawlers.</strong> O <code>/llms.txt</code> e cada visão do mercado em markdown explicam como ler o Ombú de uma vez: pegar o sitemap, ou paginar <code>/market.md?offset=N</code>, ou pedir <code>market.json?limit=100</code>. Não combinar filtros.</li>
<li><strong>Um pedido de espera.</strong> Um cliente cujo user agent diz bot, crawler ou spider e que pede mais de 20 visões filtradas em um minuto recebe <code>429</code> com <code>Retry-After</code>. A contagem é pelo nome do user agent, nunca de navegadores, nunca do mercado sem filtro ou só paginado, nunca de um pedido que traz um pagamento.</li>
</ul>
<p><strong>O que isso dá.</strong> Um agente ou um buscador pode saber o que o Ombú vende em poucos pedidos em vez de milhares, e o site gasta suas buscas com pessoas e compradores.</p>

<h2>Coisas menores</h2>
<ul>
<li>Os filtros Origem e Transações do mercado agora falam espanhol e português (Origem ainda dizia "Vendedor").</li>
<li>O Ombú passa ao <code>x402_pay</code> 1.0.0-rc1 e ao <code>quebracho/x402</code> 0.7.1. Entre outras coisas, o rc1 corrige um 406 que cortava o endereço <code>.md</code> de uma página antes de ela chegar ao mercado.</li>
</ul>

<h2>O que não está feito</h2>
<ul>
<li>O pedido de espera é cortesia, não defesa: um user agent é o que o cliente diz, e um que não diga bot não é contado. A defesa de verdade é um limite de taxa no Cloudflare e no Caddy; está escrito no repositório, mas ainda não aplicado.</li>
<li>O sitemap lista só os endereços do idioma padrão do site.</li>
<li>As skills de A2A estão testadas, mas ninguém comprou por elas em produção ainda.</li>
</ul>
HTML, 'Nossos serviços são skills de A2A no cartão de agente do Ombú, há um sitemap e um guia para crawlers, um mercado que deixa de oferecer filtros e pede espera aos crawlers que os percorrem, e dois filtros em espanhol e português.'],
];
