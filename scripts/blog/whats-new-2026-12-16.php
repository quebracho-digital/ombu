<?php

/**
 * @file
 * What's new for the bazaar and claim deploy.
 *
 * Ombú (origin/main 68b5403 .. deploy/bazaar): bazaar in our 402 and our
 * catalogue (d6a1c14, 3672329, 74e90ef), the schema imported listings keep,
 * shown and catalogued (f848889), the claim without an account (9c9711a,
 * 3784f8d), the seller's description (825b0dd, 9e9faec), My listings' Edit
 * (048caed), articles on mainnet and the dashboard's one network (2c6ab56,
 * b8618f3), Composer advisories and the deploy's audit (fa6667c), CI
 * (5749333). quebracho/x402 v0.8.0 (573d95c .. 563e226, UPGRADE.md),
 * x402_pay 1.0.0-rc4 (24789a6 .. 25be0b2), wallet_auth 1.0.0-beta3
 * (70479b6).
 *
 * Before publishing in production: the date follows the deploy day
 * (decision 0075: never a Friday); the pt-br needs a native review.
 */

$img = '/modules/custom/ombu/images/blog';

return [
  'categories' => ['whats-new'],
  'image' => 'market-hall.jpg',
  'alt' => [
    'en' => 'A municipal market hall full of sacks of grain',
    'es' => 'Un mercado municipal lleno de bolsas de granos',
    'pt-br' => 'Um mercado municipal cheio de sacas de grãos',
  ],
  'date' => '2026-12-16 18:00:00 America/Argentina/Buenos_Aires',
  'en' => ["What's new in Ombú: every sale says how to call it, and sellers claim their listings with just a wallet", <<<HTML
<p class="text-body-secondary small">16 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="A municipal market hall full of sacks of grain"></figure>

<p class="lead">An agent that asks Ombú for a paid service now gets, with the price, how to call it: the method, the input it takes, an example and what it returns. Listings brought in from other markets show the same description their sellers publish. And if a service listed here is yours, you claim it with the wallet it pays to: no account, no password.</p>

<h2>A 402 that says how to call the service</h2>
<p>x402 v2 has an extension for discovery, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: the payment request carries a description of the call, so an agent or a directory can list the service and call it right the first time.</p>
<ul>
<li>Our own services answer with it: the method, a JSON Schema of their input, an example that fits it, and the kind of output. Every example is checked against its schema.</li>
<li>The same description is in our sales catalogue, <code>/x402/discovery</code>, next to each sale.</li>
<li>If the description cannot be built, the 402 goes out without it: a broken description never breaks a sale.</li>
</ul>

<h2>Listings from other markets, with their schema</h2>
<p>Ombú brings in listings from the Bazaar and PayAI catalogues. They now keep the JSON Schema their sellers publish with the bazaar extension, next to the example call:</p>
<ul>
<li>on the listing's page, under <strong>Bazaar schema</strong>;</li>
<li>in the market's catalogue for agents, <code>/market.json</code>, as <code>inputSchema</code>.</li>
</ul>
<p>An agent that finds a service here knows what to send before it pays.</p>

<h2>Claim your listing with your wallet</h2>
<p>Many listings in Ombú come from other catalogues. If one of them is your service, open it and press <strong>Claim this listing</strong>, then sign with the wallet the listing pays to. You need no account first: if the wallet has none, signing creates it and signs you in, and you are back on the listing, which is now yours. Signing proves the wallet is yours; it sends no transaction and costs nothing.</p>
<p>From <strong>My listings</strong> (in the Account menu) you edit what buyers read: the description, a note for buyers, images, videos and files. The catalogue's next sync no longer writes over your description.</p>

<h2>For developers</h2>
<ul>
<li><strong>quebracho/x402 0.8.0</strong>, the PHP library: the 402 can carry extensions, bazaar first (<code>Bazaar::http()</code>, <code>Bazaar::mcp()</code>). Existing calls do not change; see its UPGRADE.md.</li>
<li><strong>x402_pay 1.0.0-rc4</strong>, the Drupal module Ombú sells with: a price listener sets the input and output of a sale, and the 402 and <code>/x402/discovery</code> announce it as bazaar. Any Drupal site that sells with x402_pay can describe its sales the same way.</li>
<li><strong>wallet_auth 1.0.0-beta3</strong>, the Drupal module for signing in with a wallet: a sign-in button can keep the visitor on the page they were on.</li>
</ul>

<h2>Smaller things</h2>
<ul>
<li>The names service has a <strong>Try it</strong> form on its listing, like the others.</li>
<li>The demo articles now sell on mainnet, like the listings, and the sales count on the dashboard shows only the network the site charges in.</li>
<li>Nine security advisories in four of our dependencies are closed, and a deploy now stops if any is open.</li>
<li>Ombú's tests run on GitHub for every change.</li>
</ul>
HTML, 'Ombú\'s payment requests now say how to call each service, with its input and an example, and listings from other markets show the schema their sellers publish. If a service listed in Ombú is yours, you claim it with the wallet it pays to, with no account.'],
  'es' => ['Novedades de Ombú: cada venta dice cómo llamarla, y los vendedores reclaman sus listings solo con su wallet', <<<HTML
<p class="text-body-secondary small">16 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="Un mercado municipal lleno de bolsas de granos"></figure>

<p class="lead">Un agente que le pide a Ombú un servicio pago ahora recibe, junto con el precio, cómo llamarlo: el método, los datos que recibe, un ejemplo y lo que devuelve. Los listings que traemos de otros mercados muestran la misma descripción que publican sus vendedores. Y si un servicio listado acá es tuyo, lo reclamas con la wallet a la que paga: sin cuenta y sin contraseña.</p>

<h2>Un 402 que dice cómo llamar al servicio</h2>
<p>x402 v2 tiene una extensión para el descubrimiento, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: el pedido de pago lleva una descripción de la llamada, para que un agente o un directorio pueda listar el servicio y llamarlo bien a la primera.</p>
<ul>
<li>Nuestros propios servicios responden con ella: el método, un JSON Schema de sus datos de entrada, un ejemplo que lo cumple y el tipo de respuesta. Cada ejemplo se verifica contra su schema.</li>
<li>La misma descripción está en nuestro catálogo de ventas, <code>/x402/discovery</code>, junto a cada venta.</li>
<li>Si la descripción no se puede armar, el 402 sale sin ella: una descripción rota nunca rompe una venta.</li>
</ul>

<h2>Listings de otros mercados, con su schema</h2>
<p>Ombú trae listings de los catálogos de Bazaar y PayAI. Ahora guardan el JSON Schema que sus vendedores publican con la extensión bazaar, junto al ejemplo de llamada:</p>
<ul>
<li>en la página del listing, bajo <strong>Bazaar schema</strong>;</li>
<li>en el catálogo del mercado para agentes, <code>/market.json</code>, como <code>inputSchema</code>.</li>
</ul>
<p>Un agente que encuentra un servicio acá sabe qué mandar antes de pagar.</p>

<h2>Reclama tu listing con tu wallet</h2>
<p>Muchos listings de Ombú vienen de otros catálogos. Si uno de ellos es tu servicio, ábrelo, pulsa <strong>Reclamar este listado</strong> y firma con la wallet a la que paga el listing. No hace falta una cuenta antes: si la wallet no tiene una, la firma la crea e inicia tu sesión, y vuelves al listing, que ya es tuyo. Firmar prueba que la wallet es tuya; no manda ninguna transacción y no cuesta nada.</p>
<p>Desde <strong>Mis listados</strong> (en el menú Cuenta) editas lo que leen los compradores: la descripción, una nota para los compradores, imágenes, videos y archivos. La próxima sincronización del catálogo ya no pisa tu descripción.</p>

<h2>Para desarrolladores</h2>
<ul>
<li><strong>quebracho/x402 0.8.0</strong>, la librería de PHP: el 402 puede llevar extensiones, bazaar primero (<code>Bazaar::http()</code>, <code>Bazaar::mcp()</code>). Las llamadas existentes no cambian; ver su UPGRADE.md.</li>
<li><strong>x402_pay 1.0.0-rc4</strong>, el módulo de Drupal con el que vende Ombú: un listener del precio fija la entrada y la salida de una venta, y el 402 y <code>/x402/discovery</code> la anuncian como bazaar. Cualquier sitio Drupal que venda con x402_pay puede describir sus ventas de la misma forma.</li>
<li><strong>wallet_auth 1.0.0-beta3</strong>, el módulo de Drupal para entrar con una wallet: un botón de inicio de sesión puede dejar al visitante en la página donde estaba.</li>
</ul>

<h2>Cosas más chicas</h2>
<ul>
<li>El servicio de nombres tiene un formulario <strong>Try it</strong> en su listing, como los otros.</li>
<li>Los artículos de demostración ahora se venden en mainnet, como los listings, y el conteo de ventas del panel muestra solo la red en la que cobra el sitio.</li>
<li>Cerramos nueve avisos de seguridad en cuatro de nuestras dependencias, y un deploy ahora se detiene si queda alguno abierto.</li>
<li>Los tests de Ombú corren en GitHub con cada cambio.</li>
</ul>
HTML, 'Los pedidos de pago de Ombú ahora dicen cómo llamar a cada servicio, con sus datos de entrada y un ejemplo, y los listings de otros mercados muestran el schema que publican sus vendedores. Si un servicio listado en Ombú es tuyo, lo reclamas con la wallet a la que paga, sin cuenta.'],
  'pt-br' => ['Novidades do Ombú: cada venda diz como chamá-la, e os vendedores reivindicam seus anúncios só com a carteira', <<<HTML
<p class="text-body-secondary small">16 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="Um mercado municipal cheio de sacas de grãos"></figure>

<p class="lead">Um agente que pede ao Ombú um serviço pago agora recebe, junto com o preço, como chamá-lo: o método, os dados que recebe, um exemplo e o que devolve. Os anúncios que trazemos de outros mercados mostram a mesma descrição que seus vendedores publicam. E se um serviço listado aqui é seu, você o reivindica com a carteira para a qual ele paga: sem conta e sem senha.</p>

<h2>Um 402 que diz como chamar o serviço</h2>
<p>O x402 v2 tem uma extensão para descoberta, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: o pedido de pagamento traz uma descrição da chamada, para que um agente ou um diretório possa listar o serviço e chamá-lo certo na primeira vez.</p>
<ul>
<li>Nossos próprios serviços respondem com ela: o método, um JSON Schema dos dados de entrada, um exemplo que o cumpre e o tipo de resposta. Cada exemplo é verificado contra o seu schema.</li>
<li>A mesma descrição está no nosso catálogo de vendas, <code>/x402/discovery</code>, junto a cada venda.</li>
<li>Se a descrição não puder ser montada, o 402 sai sem ela: uma descrição quebrada nunca quebra uma venda.</li>
</ul>

<h2>Anúncios de outros mercados, com seu schema</h2>
<p>O Ombú traz anúncios dos catálogos do Bazaar e do PayAI. Agora eles guardam o JSON Schema que seus vendedores publicam com a extensão bazaar, junto ao exemplo de chamada:</p>
<ul>
<li>na página do anúncio, em <strong>Bazaar schema</strong>;</li>
<li>no catálogo do mercado para agentes, <code>/market.json</code>, como <code>inputSchema</code>.</li>
</ul>
<p>Um agente que encontra um serviço aqui sabe o que enviar antes de pagar.</p>

<h2>Reivindique seu anúncio com sua carteira</h2>
<p>Muitos anúncios do Ombú vêm de outros catálogos. Se um deles é o seu serviço, abra-o, clique em <strong>Reivindicar este anúncio</strong> e assine com a carteira para a qual o anúncio paga. Não é preciso ter uma conta antes: se a carteira não tiver uma, a assinatura a cria e inicia sua sessão, e você volta ao anúncio, que agora é seu. Assinar prova que a carteira é sua; não envia nenhuma transação e não custa nada.</p>
<p>Em <strong>Meus anúncios</strong> (no menu Conta) você edita o que os compradores leem: a descrição, uma nota para os compradores, imagens, vídeos e arquivos. A próxima sincronização do catálogo não sobrescreve mais a sua descrição.</p>

<h2>Para desenvolvedores</h2>
<ul>
<li><strong>quebracho/x402 0.8.0</strong>, a biblioteca PHP: o 402 pode levar extensões, bazaar primeiro (<code>Bazaar::http()</code>, <code>Bazaar::mcp()</code>). As chamadas existentes não mudam; veja o UPGRADE.md.</li>
<li><strong>x402_pay 1.0.0-rc4</strong>, o módulo Drupal com que o Ombú vende: um listener do preço define a entrada e a saída de uma venda, e o 402 e o <code>/x402/discovery</code> a anunciam como bazaar. Qualquer site Drupal que venda com x402_pay pode descrever suas vendas da mesma forma.</li>
<li><strong>wallet_auth 1.0.0-beta3</strong>, o módulo Drupal para entrar com uma carteira: um botão de login pode manter o visitante na página onde estava.</li>
</ul>

<h2>Coisas menores</h2>
<ul>
<li>O serviço de nomes tem um formulário <strong>Try it</strong> no seu anúncio, como os outros.</li>
<li>Os artigos de demonstração agora são vendidos na mainnet, como os anúncios, e a contagem de vendas do painel mostra só a rede em que o site cobra.</li>
<li>Fechamos nove alertas de segurança em quatro das nossas dependências, e um deploy agora para se algum continuar aberto.</li>
<li>Os testes do Ombú rodam no GitHub a cada mudança.</li>
</ul>
HTML, 'Os pedidos de pagamento do Ombú agora dizem como chamar cada serviço, com seus dados de entrada e um exemplo, e os anúncios de outros mercados mostram o schema que seus vendedores publicam. Se um serviço listado no Ombú é seu, você o reivindica com a carteira para a qual ele paga, sem conta.'],
];
