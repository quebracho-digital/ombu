<?php

/**
 * @file
 * DRAFT for the next deploy: saved unpublished ('draft' => TRUE).
 *
 * Bazaar, x402's discovery extension, in our 402 and our catalogue
 * (quebracho/x402 573d95c and 9e61b30, x402_pay 24789a6, Ombú d6a1c14),
 * listings from Bazaar and PayAI keeping their input schema (d6a1c14), the
 * claim of imported listings (36d29b9, 68b5403 and 9c9711a), and the names
 * service's "Try it" form (d6a1c14), and the demo articles on mainnet with a
 * dashboard that counts one network (2c6ab56, b8618f3). The library's 0.8.0
 * notes are in its UPGRADE.md (68c4082, 563e226).
 *
 * Before publishing:
 * - The file name, the date and the alias follow the deploy day (decision
 *   0075: never a Friday); rename the file if the day changes.
 * - The version numbers (quebracho/x402 0.8.0, x402_pay 1.0.0) are the ones
 *   suggested, not tagged; match them to the tags.
 * - The claim section goes out only once a claim is tested end to end with a
 *   real wallet in the browser.
 * - The pt-br needs a native review.
 */

$img = '/modules/custom/ombu/images/blog';

return [
  'draft' => TRUE,
  'categories' => ['whats-new'],
  'image' => 'market-hall.jpg',
  'alt' => [
    'en' => 'A municipal market hall full of sacks of grain',
    'es' => 'Un mercado municipal lleno de bolsas de granos',
    'pt-br' => 'Um mercado municipal cheio de sacas de grãos',
  ],
  'date' => '2026-12-16 18:00:00 America/Argentina/Buenos_Aires',
  'en' => ["What's new in Ombú: agents learn how to call a sale, and sellers can claim their listings", <<<HTML
<p class="text-body-secondary small">16 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="A municipal market hall full of sacks of grain"></figure>

<p class="lead">An agent that asks Ombú for a paid service now gets, with the price, how to call it: the method, the input it takes, an example and what it returns. And if a service listed here is yours, you can claim its listing with the wallet it pays to.</p>

<h2>A 402 that says how to call the service</h2>
<p>x402 v2 has an extension for discovery, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: the payment request carries a description of the call, so an agent or a directory can list the service and call it right the first time.</p>
<ul>
<li>Our own services answer with it: the method, a JSON Schema of their input, an example that fits it, and the kind of output.</li>
<li>The same description is in our catalogue, <code>/x402/discovery</code>, next to each sale.</li>
<li>Listings we bring in from the Bazaar and PayAI catalogues now keep the input schema their sellers publish.</li>
</ul>
<p>It ships in quebracho/x402 0.8.0, the PHP library, and in x402_pay 1.0.0, the Drupal module Ombú sells with. Any Drupal site that sells with x402_pay can describe its sales the same way.</p>

<h2>Claim your listing</h2>
<p>Many listings in Ombú come from other catalogues. If one of them is your service, sign in, press <strong>Claim this listing</strong> and sign with the wallet the listing pays to. From then on it is yours: you manage it from <strong>My listings</strong>, and you can add a note for buyers, images, videos and files. Signed out, the listing now asks whether it is your service and takes you to sign in.</p>
<p>Signing proves the wallet is yours and moves no money.</p>

<h2>Smaller things</h2>
<ul>
<li>The names service has a <strong>Try it</strong> form on its listing, like the others.</li>
<li>The demo articles now sell on Arc mainnet, like the listings, and the sales count on the dashboard shows only the network the site charges in.</li>
</ul>
HTML, 'Ombú\'s payment requests now say how to call each service, with its input and an example, and so does its catalogue. And if a service listed in Ombú is yours, you can claim its listing with the wallet it pays to.'],
  'es' => ['Novedades de Ombú: los agentes saben cómo llamar a una venta, y los vendedores pueden reclamar sus listings', <<<HTML
<p class="text-body-secondary small">16 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="Un mercado municipal lleno de bolsas de granos"></figure>

<p class="lead">Un agente que le pide a Ombú un servicio pago ahora recibe, junto con el precio, cómo llamarlo: el método, los datos que recibe, un ejemplo y lo que devuelve. Y si un servicio listado acá es tuyo, puedes reclamar su listing con la wallet a la que paga.</p>

<h2>Un 402 que dice cómo llamar al servicio</h2>
<p>x402 v2 tiene una extensión para el descubrimiento, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: el pedido de pago lleva una descripción de la llamada, para que un agente o un directorio pueda listar el servicio y llamarlo bien a la primera.</p>
<ul>
<li>Nuestros propios servicios responden con ella: el método, un JSON Schema de sus datos de entrada, un ejemplo que lo cumple y el tipo de respuesta.</li>
<li>La misma descripción está en nuestro catálogo, <code>/x402/discovery</code>, junto a cada venta.</li>
<li>Los listings que traemos de los catálogos de Bazaar y PayAI ahora guardan el schema de entrada que publican sus vendedores.</li>
</ul>
<p>Viene en quebracho/x402 0.8.0, la librería de PHP, y en x402_pay 1.0.0, el módulo de Drupal con el que vende Ombú. Cualquier sitio Drupal que venda con x402_pay puede describir sus ventas de la misma forma.</p>

<h2>Reclama tu listing</h2>
<p>Muchos listings de Ombú vienen de otros catálogos. Si uno de ellos es tu servicio, inicia sesión, pulsa <strong>Reclamar este listado</strong> y firma con la wallet a la que paga el listing. Desde ese momento es tuyo: lo gestionas desde <strong>Mis listados</strong>, y puedes agregar una nota para los compradores, imágenes, videos y archivos. Sin sesión iniciada, el listing ahora pregunta si es tu servicio y te lleva a iniciar sesión.</p>
<p>Firmar prueba que la wallet es tuya y no mueve dinero.</p>

<h2>Cosas más chicas</h2>
<ul>
<li>El servicio de nombres tiene un formulario <strong>Try it</strong> en su listing, como los demás.</li>
<li>Los artículos de demostración ahora se venden en Arc mainnet, como los listings, y el conteo de ventas del panel muestra solo la red en la que cobra el sitio.</li>
</ul>
HTML, 'Los pedidos de pago de Ombú ahora dicen cómo llamar a cada servicio, con sus datos de entrada y un ejemplo, y su catálogo también. Y si un servicio listado en Ombú es tuyo, puedes reclamar su listing con la wallet a la que paga.'],
  'pt-br' => ['Novidades do Ombú: os agentes sabem como chamar uma venda, e os vendedores podem reivindicar seus anúncios', <<<HTML
<p class="text-body-secondary small">16 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/market-hall.jpg" class="figure-img img-fluid rounded w-100" alt="Um mercado municipal cheio de sacas de grãos"></figure>

<p class="lead">Um agente que pede ao Ombú um serviço pago agora recebe, junto com o preço, como chamá-lo: o método, os dados que recebe, um exemplo e o que devolve. E se um serviço listado aqui é seu, você pode reivindicar o anúncio com a carteira para a qual ele paga.</p>

<h2>Um 402 que diz como chamar o serviço</h2>
<p>O x402 v2 tem uma extensão para descoberta, <a href="https://docs.x402.org/extensions/bazaar">bazaar</a>: o pedido de pagamento traz uma descrição da chamada, para que um agente ou um diretório possa listar o serviço e chamá-lo certo na primeira vez.</p>
<ul>
<li>Nossos próprios serviços respondem com ela: o método, um JSON Schema dos dados de entrada, um exemplo que o cumpre e o tipo de resposta.</li>
<li>A mesma descrição está no nosso catálogo, <code>/x402/discovery</code>, ao lado de cada venda.</li>
<li>Os anúncios que trazemos dos catálogos do Bazaar e da PayAI agora guardam o schema de entrada que seus vendedores publicam.</li>
</ul>
<p>Isso vem na quebracho/x402 0.8.0, a biblioteca PHP, e na x402_pay 1.0.0, o módulo de Drupal com que o Ombú vende. Qualquer site Drupal que venda com a x402_pay pode descrever suas vendas da mesma forma.</p>

<h2>Reivindique seu anúncio</h2>
<p>Muitos anúncios do Ombú vêm de outros catálogos. Se um deles é o seu serviço, entre, clique em <strong>Reivindicar este anúncio</strong> e assine com a carteira para a qual o anúncio paga. A partir daí ele é seu: você o gerencia em <strong>Meus anúncios</strong>, e pode adicionar uma nota para os compradores, imagens, vídeos e arquivos. Sem estar conectado, o anúncio agora pergunta se o serviço é seu e leva você para entrar.</p>
<p>Assinar prova que a carteira é sua e não movimenta dinheiro.</p>

<h2>Coisas menores</h2>
<ul>
<li>O serviço de nomes tem um formulário <strong>Try it</strong> no seu anúncio, como os outros.</li>
<li>Os artigos de demonstração agora são vendidos na Arc mainnet, como os anúncios, e a contagem de vendas do painel mostra só a rede em que o site cobra.</li>
</ul>
HTML, 'Os pedidos de pagamento do Ombú agora dizem como chamar cada serviço, com seus dados de entrada e um exemplo, e o catálogo também. E se um serviço listado no Ombú é seu, você pode reivindicar o anúncio com a carteira para a qual ele paga.'],
];
