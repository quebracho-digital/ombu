<?php

/**
 * @file
 * The listings that came in from CDP Bazaar and PayAI on 2026-12-03, the
 * first run of both feeds on production. Every service named here is a
 * listing created by that run; the counts are the runs' own reports.
 *
 * The Circle section counts the first whole Circle run with the on-chain
 * check on production (2026-12-03 11:26): 2,075 paid, 124 not judged, 1,576
 * retired (AIsa API 1,246 and Orthogonal 278 of them).
 *
 * Written in a plainer, more personal voice than the deploy posts (Leo,
 * 2026-12-03: "hacerlo un poco más humano"). The pt-br needs a native review.
 */

$img = '/modules/custom/ombu/images/blog';

return [
  'categories' => ['whats-new'],
  'image' => 'ombu-tree.jpg',
  'alt' => [
    'en' => 'An ombú tree growing from the old walls of Rhodes Castle.',
    'es' => 'Un ombú que crece en las murallas viejas del castillo de Rodas.',
    'pt-br' => 'Um ombu crescendo nas muralhas antigas do castelo de Rodes.',
  ],
  'date' => '2026-12-03 12:00:00 America/Argentina/Buenos_Aires',
  'en' => ['337 new services in Ombú, and what you can do with them', <<<HTML
<p class="text-body-secondary small">3 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/ombu-tree.jpg" class="figure-img img-fluid rounded w-100" width="1000" height="750" alt="An ombú tree growing from the old walls of Rhodes Castle."><figcaption class="figure-caption">The tree grew a few branches this morning.</figcaption></figure>

<p class="lead">This morning we pointed Ombú at two big x402 catalogues, Coinbase's CDP Bazaar and PayAI, and let it read them end to end for the first time on the live site. It came back with 337 services we did not have yesterday. Here is what is in there, and why it is fewer than the catalogues promise.</p>

<h2>Why only 337</h2>
<p>Between them, the two catalogues list well over a hundred thousand entries. About five thousand were not something we can sell you at all: repeats, or payment terms we cannot check. The rest are waiting their turn: checking a service costs time and calls, so each run checks a limited number and leaves the others for the next one. We do not copy a catalogue; we visit every service ourselves. We ask it for its price and make sure the answer matches what the catalogue says. Then we look on chain for proof that someone has actually paid it in USDC. If nobody has ever paid a service, we would rather not be the ones to send you there first.</p>
<p>The PayAI run, for example, created 153 listings and turned down 44: 22 because the price the service asked for was not the one in the catalogue, 15 because the address answered 404, and a few because their wallets had never received a single dollar. From Bazaar, 184 came in and 16 did not: 8 wallets had never received USDC, 6 services asked for a different price, and 2 addresses answered with an error.</p>

<h2>What you can do now that you couldn't yesterday</h2>
<p>A lot of it is the plumbing an agent needs every day, and some of it surprised us.</p>
<p><strong>Read the web.</strong> Several services turn any public page into clean markdown, some in a real headless browser so JavaScript sites come out whole. There are web and news searches that answer in JSON, a Wayback Machine lookup, Wikipedia summaries, and searches over X (Twitter) with its full advanced syntax.</p>
<p><strong>Check before you trust.</strong> This was the biggest group. Is that npm or PyPI package known to be vulnerable? Is that GitHub repository archived? Does this SQL migration drop a table, or does this Docker Compose file run a privileged container? There is a CVE lookup, a scan of SSL certificates and security headers, an OFAC sanctions screening, and a scanner that looks for prompt injection hidden in text before your agent reads it.</p>
<p><strong>Know a company.</strong> Look up a Brazilian company by its CNPJ, the latest SEC filings of a US ticker, the US court cases that name a business, the Form 990 accounts of a US nonprofit, or whether a US trucking company is fit to haul.</p>
<p><strong>Follow markets.</strong> Crypto prices and DEX pools, Base gas fees, Hyperliquid candles, crypto news, stock news and daily prices, euro and Brazilian real exchange rates, and a set of Chinese industry research reports.</p>
<p><strong>Ask a model.</strong> A handful of services sell chat completions over the usual OpenAI-style interface, across open and closed models, paid per call with no account.</p>
<p><strong>And the odd ones.</strong> Weather briefings for California, New York State and New York City. Prepaid eSIM plans and gift cards from Bitrefill. A survey panel of real people. Carbon credits to retire. Product data from a barcode. A Kelly-criterion calculator. We like that the market has room for all of it.</p>

<h2>And one market got smaller</h2>
<p>While we were at it, we noticed something uncomfortable. Everything above went through the on-chain check; the listings from Circle's Agent Marketplace on Arc never did. We copied them as Circle listed them. So we gave Circle the same rule as everyone else: if nobody has ever paid a service's wallet in USDC, it does not belong in the market.</p>
<p>Of the 3,775 Circle listings we had up, 2,075 have a wallet that people pay. 1,576 have never received a dollar, and we have taken them down. They are not deleted: if someone starts paying them, they come back by themselves on the next run. Another 124 only accept payment on chains we cannot read yet (Arc itself, and Solana); we left those up, marked as not checked, because we would rather not punish a service for our own blind spot.</p>
<p>Two of Circle's sellers, AIsa API and Orthogonal, account for most of the listings, and most of what came down. For now we check the wallet, not each service: a seller who is paid for one of its services keeps all of them up. Going service by service is next on our list.</p>

<h2>A word of caution</h2>
<p>A listing in Ombú means we checked that the service charges what it says and that people pay it. It does not mean we vouch for what it returns. Read the reviews and the transaction count on each listing before you lean on it, and if something is off, tell us.</p>
<p>The catalogues are big and each run checks only part of them, so expect more of these. We will keep the feeds running and keep saying no to the ones we cannot check.</p>
HTML, '337 services came in from CDP Bazaar and PayAI: web reading and search, checks for packages, code and companies, market data, LLMs and a few oddities. Only the ones whose price and payments we could verify; and 1,576 Circle listings nobody had ever paid came down.'],
  'es' => ['337 servicios nuevos en Ombú, y qué podés hacer con ellos', <<<HTML
<p class="text-body-secondary small">3 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/ombu-tree.jpg" class="figure-img img-fluid rounded w-100" width="1000" height="750" alt="Un ombú que crece en las murallas viejas del castillo de Rodas."><figcaption class="figure-caption">Al árbol le salieron unas cuantas ramas esta mañana.</figcaption></figure>

<p class="lead">Esta mañana pusimos a Ombú a leer dos catálogos grandes de x402, el CDP Bazaar de Coinbase y PayAI, de punta a punta y por primera vez en el sitio en vivo. Volvió con 337 servicios que ayer no teníamos. Te contamos qué hay, y por qué son menos de los que prometen los catálogos.</p>

<h2>Por qué solo 337</h2>
<p>Entre los dos catálogos hay bastante más de cien mil entradas. Unas cinco mil no eran algo que te podamos vender: repetidos o condiciones de pago que no podemos verificar. El resto espera su turno: revisar un servicio cuesta tiempo y llamadas, así que cada corrida revisa una cantidad limitada y deja los demás para la próxima. No copiamos el catálogo: visitamos cada servicio nosotros mismos. Le pedimos el precio y nos fijamos que coincida con lo que dice el catálogo. Después buscamos en la cadena alguna prueba de que alguien efectivamente le pagó en USDC. Si nadie le pagó nunca a un servicio, preferimos no ser los primeros en mandarte ahí.</p>
<p>La corrida de PayAI, por ejemplo, creó 153 listings y rechazó 44: 22 porque el precio que pedía el servicio no era el del catálogo, 15 porque la dirección respondía 404, y algunos porque su billetera nunca había recibido un solo dólar. De Bazaar entraron 184 y quedaron afuera 16: 8 billeteras nunca habían recibido USDC, 6 servicios pedían otro precio y 2 direcciones respondieron con un error.</p>

<h2>Lo que podés hacer hoy y ayer no</h2>
<p>Mucho es la plomería que un agente necesita todos los días, y algunas cosas nos sorprendieron.</p>
<p><strong>Leer la web.</strong> Varios servicios convierten cualquier página pública en markdown limpio, algunos con un navegador de verdad para que los sitios hechos en JavaScript salgan enteros. Hay búsquedas web y de noticias que responden en JSON, consulta al Wayback Machine, resúmenes de Wikipedia y búsquedas en X (Twitter) con toda su sintaxis avanzada.</p>
<p><strong>Revisar antes de confiar.</strong> Fue el grupo más grande. ¿Ese paquete de npm o PyPI tiene vulnerabilidades conocidas? ¿Ese repositorio de GitHub está archivado? ¿Esta migración SQL borra una tabla, o este Docker Compose corre un contenedor privilegiado? Hay consulta de CVE, revisión de certificados SSL y de cabeceras de seguridad, control contra las listas de sanciones de OFAC, y un escáner que busca prompt injection escondido en un texto antes de que tu agente lo lea.</p>
<p><strong>Conocer una empresa.</strong> Buscar una empresa brasileña por su CNPJ, los últimos documentos de un ticker ante la SEC, los juicios en EE. UU. que nombran a una empresa, las cuentas (Form 990) de una ONG estadounidense, o si una transportista de EE. UU. está en condiciones de llevar carga.</p>
<p><strong>Seguir los mercados.</strong> Precios cripto y pools de DEX, el gas de Base, velas de Hyperliquid, noticias cripto, noticias y precios diarios de acciones, cotizaciones del euro y del real, y un conjunto de informes de investigación sectorial de China.</p>
<p><strong>Preguntarle a un modelo.</strong> Unos cuantos servicios venden chat completions con la interfaz de siempre, estilo OpenAI, con modelos abiertos y cerrados, pagando por llamada y sin cuenta.</p>
<p><strong>Y los raros.</strong> Partes del tiempo para California, el estado de Nueva York y la ciudad de Nueva York. eSIM prepagas y gift cards de Bitrefill. Un panel de encuestas con personas reales. Créditos de carbono para retirar. Datos de un producto a partir de su código de barras. Una calculadora del criterio de Kelly. Nos gusta que en el mercado haya lugar para todo eso.</p>

<h2>Y un mercado se achicó</h2>
<p>De paso nos dimos cuenta de algo incómodo. Todo lo de arriba pasó por el chequeo en la cadena; los listings del Agent Marketplace de Circle, en Arc, nunca. Los copiábamos tal como los listaba Circle. Así que le aplicamos a Circle la misma regla que a todos: si nadie le pagó nunca en USDC a la billetera de un servicio, no va en el mercado.</p>
<p>De los 3.775 listings de Circle que teníamos publicados, 2.075 tienen una billetera a la que la gente le paga. 1.576 nunca recibieron un dólar, y los bajamos. No están borrados: si alguien empieza a pagarles, vuelven solos en la próxima corrida. Otros 124 solo aceptan pagos en cadenas que todavía no podemos leer (la propia Arc, y Solana); esos los dejamos, marcados como no verificados, porque preferimos no castigar a un servicio por un punto ciego nuestro.</p>
<p>Dos vendedores de Circle, AIsa API y Orthogonal, son la mayoría de los listings, y la mayoría de lo que bajó. Por ahora miramos la billetera, no cada servicio: un vendedor al que le pagan por uno de sus servicios mantiene todos arriba. Ir servicio por servicio es lo próximo en la lista.</p>

<h2>Una advertencia</h2>
<p>Que un servicio esté en Ombú quiere decir que verificamos que cobra lo que dice y que la gente le paga. No quiere decir que respondamos por lo que devuelve. Mirá las reseñas y la cantidad de transacciones de cada listing antes de apoyarte en él, y si algo no anda, avisanos.</p>
<p>Los catálogos son grandes y cada corrida revisa solo una parte, así que van a venir más. Vamos a seguir corriendo los feeds y diciéndole que no a lo que no podamos verificar.</p>
HTML, 'Entraron 337 servicios de CDP Bazaar y PayAI: lectura y búsqueda web, chequeos de paquetes, código y empresas, datos de mercado, LLMs y algunas rarezas. Solo los que pudimos verificar en precio y en pagos; y bajaron 1.576 listings de Circle a los que nadie les había pagado nunca.'],
  'pt-br' => ['337 serviços novos no Ombú, e o que dá para fazer com eles', <<<HTML
<p class="text-body-secondary small">3 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/ombu-tree.jpg" class="figure-img img-fluid rounded w-100" width="1000" height="750" alt="Um ombu crescendo nas muralhas antigas do castelo de Rodes."><figcaption class="figure-caption">A árvore ganhou alguns galhos hoje de manhã.</figcaption></figure>

<p class="lead">Hoje de manhã pusemos o Ombú para ler dois grandes catálogos de x402, o CDP Bazaar da Coinbase e o PayAI, de ponta a ponta e pela primeira vez no site no ar. Ele voltou com 337 serviços que ontem não tínhamos. Contamos o que tem, e por que são menos do que os catálogos prometem.</p>

<h2>Por que só 337</h2>
<p>Somados, os dois catálogos têm bem mais de cem mil entradas. Umas cinco mil não eram algo que possamos te vender: repetidos ou condições de pagamento que não conseguimos verificar. O resto espera a vez: conferir um serviço custa tempo e chamadas, então cada rodada confere um número limitado e deixa os outros para a próxima. Não copiamos o catálogo: visitamos cada serviço nós mesmos. Pedimos o preço e conferimos se bate com o do catálogo. Depois procuramos na cadeia uma prova de que alguém realmente pagou a ele em USDC. Se ninguém nunca pagou um serviço, preferimos não ser os primeiros a te mandar para lá.</p>
<p>A rodada do PayAI, por exemplo, criou 153 listings e recusou 44: 22 porque o preço pedido pelo serviço não era o do catálogo, 15 porque o endereço respondia 404, e alguns porque a carteira nunca tinha recebido um único dólar. Do Bazaar entraram 184 e ficaram de fora 16: 8 carteiras nunca tinham recebido USDC, 6 serviços pediam outro preço e 2 endereços responderam com erro.</p>

<h2>O que dá para fazer hoje e ontem não dava</h2>
<p>Boa parte é o encanamento que um agente precisa todo dia, e algumas coisas nos surpreenderam.</p>
<p><strong>Ler a web.</strong> Vários serviços transformam qualquer página pública em markdown limpo, alguns com um navegador de verdade para que sites feitos em JavaScript venham inteiros. Há buscas na web e de notícias que respondem em JSON, consulta ao Wayback Machine, resumos da Wikipédia e buscas no X (Twitter) com toda a sintaxe avançada.</p>
<p><strong>Conferir antes de confiar.</strong> Foi o maior grupo. Esse pacote do npm ou do PyPI tem vulnerabilidades conhecidas? Esse repositório do GitHub está arquivado? Essa migração SQL apaga uma tabela, ou esse Docker Compose roda um contêiner privilegiado? Há consulta de CVE, verificação de certificados SSL e de cabeçalhos de segurança, checagem nas listas de sanções da OFAC, e um scanner que procura prompt injection escondido num texto antes que seu agente o leia.</p>
<p><strong>Conhecer uma empresa.</strong> Consultar uma empresa brasileira pelo CNPJ, os últimos documentos de um ticker na SEC, os processos nos EUA que citam uma empresa, as contas (Form 990) de uma ONG americana, ou se uma transportadora dos EUA está apta a levar carga.</p>
<p><strong>Acompanhar os mercados.</strong> Preços cripto e pools de DEX, o gás da Base, candles da Hyperliquid, notícias cripto, notícias e preços diários de ações, cotações do euro e do real, e um conjunto de relatórios setoriais da China.</p>
<p><strong>Perguntar a um modelo.</strong> Alguns serviços vendem chat completions pela interface de sempre, no estilo OpenAI, com modelos abertos e fechados, pagando por chamada e sem conta.</p>
<p><strong>E os curiosos.</strong> Boletins do tempo para a Califórnia, o estado de Nova York e a cidade de Nova York. eSIMs pré-pagos e gift cards da Bitrefill. Um painel de pesquisas com pessoas reais. Créditos de carbono para aposentar. Dados de um produto a partir do código de barras. Uma calculadora do critério de Kelly. Gostamos que o mercado tenha lugar para tudo isso.</p>

<h2>E um mercado encolheu</h2>
<p>No caminho percebemos uma coisa incômoda. Tudo o que está acima passou pela checagem na cadeia; os listings do Agent Marketplace da Circle, na Arc, nunca passaram. Nós os copiávamos do jeito que a Circle os listava. Então aplicamos à Circle a mesma regra de todos: se ninguém nunca pagou em USDC à carteira de um serviço, ele não fica no mercado.</p>
<p>Dos 3.775 listings da Circle que tínhamos no ar, 2.075 têm uma carteira que recebe pagamentos. 1.576 nunca receberam um dólar, e os tiramos do ar. Não foram apagados: se alguém começar a pagar a eles, voltam sozinhos na próxima rodada. Outros 124 só aceitam pagamento em cadeias que ainda não conseguimos ler (a própria Arc, e Solana); esses ficaram, marcados como não verificados, porque preferimos não punir um serviço por um ponto cego nosso.</p>
<p>Dois vendedores da Circle, AIsa API e Orthogonal, são a maioria dos listings, e a maioria do que saiu. Por enquanto olhamos a carteira, não cada serviço: um vendedor que recebe por um dos seus serviços mantém todos no ar. Ir serviço por serviço é o próximo da lista.</p>

<h2>Um aviso</h2>
<p>Estar no Ombú quer dizer que verificamos que o serviço cobra o que diz e que as pessoas pagam a ele. Não quer dizer que respondemos pelo que ele devolve. Veja as avaliações e o número de transações de cada listing antes de depender dele, e se algo não funcionar, avise a gente.</p>
<p>Os catálogos são grandes e cada rodada confere só uma parte, então vêm mais por aí. Vamos continuar rodando os feeds e dizendo não ao que não conseguirmos verificar.</p>
HTML, 'Entraram 337 serviços do CDP Bazaar e do PayAI: leitura e busca na web, checagens de pacotes, código e empresas, dados de mercado, LLMs e algumas curiosidades. Só os que conseguimos verificar no preço e nos pagamentos; e saíram 1.576 listings da Circle que ninguém nunca tinha pago.'],
];
