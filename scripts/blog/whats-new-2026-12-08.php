<?php

/**
 * @file
 * The "What's new" of the deploy after 2026-12-08: the unpaid Circle
 * listings that came back and the cron that brought them, a retired listing
 * is an unpublished one, the market counts what is for sale, combined
 * filters answer 410 and robots.txt disallows them, and the site's own
 * addresses are https again after the tunnel's host moved. Every claim is in
 * the commits since 97bcd51 (2fe4642, c23ef28, 6090ae5, 7d23c62, f83becf,
 * f9c0521).
 *
 * Seeded with the deploy, published: every deploy goes with its post. The
 * pt-br needs a native review.
 */

$img = '/modules/custom/ombu/images/blog';

return [
  'categories' => ['whats-new'],
  'image' => 'pampa-sunset.jpg',
  'alt' => [
    'en' => 'A horse in silhouette against an orange sunset over the pampas, with a few trees.',
    'es' => 'Un caballo a contraluz frente a un atardecer naranja sobre la pampa, con algunos árboles.',
    'pt-br' => 'Um cavalo em silhueta contra um pôr do sol laranja sobre o pampa, com algumas árvores.',
  ],
  'date' => '2026-12-08 18:00:00 America/Argentina/Buenos_Aires',
  'en' => ["What's new in Ombú: the unpaid listings leave for good, and a correction", <<<HTML
<p class="text-body-secondary small">8 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="A horse in silhouette against an orange sunset over the pampas, with a few trees."></figure>

<p class="lead">On 3 December we wrote that we had taken down 1,576 Circle listings nobody had ever paid. They came back a few hours later, and stayed up until this deploy. Here is why, what we changed, and a few other fixes.</p>

<h2>A correction: the unpaid Circle listings came back</h2>
<p>Ombú reads Circle's catalogue twice: once by hand, through the new importer that asks the chain whether each wallet was ever paid, and every six hours on its own, through an older importer that does not ask. The run of 3 December took the unpaid listings down. The next automatic run saw them still in Circle's catalogue and, since a listing the catalogue lists is published again, put every one of them back. The market showed about 4,100 services when it should have shown about 2,500.</p>
<p>The automatic run now uses the same importer as the one by hand, so the check happens every six hours. Within six hours of this deploy the unpaid listings come down again, and they stay down until someone pays them. We are sorry for the numbers that were wrong in the meantime.</p>

<h2>A retired listing is now simply unpublished</h2>
<p>Until now a listing that left its catalogue stayed published with a "retired" mark, so its page and its reviews stayed online. Now it is unpublished, like any other page Drupal hides. Its reviews are kept, and if the catalogue lists it again it is published again, reviews included.</p>

<h2>The market counts what is for sale</h2>
<p>The block of latest sales counted every published listing, retired ones included. It now counts what the market lists, and the market says it above its results: "2516 services for sale · showing 1–24", in English, Spanish and Portuguese.</p>

<h2>Crawlers that combine filters</h2>
<p>A crawler kept asking for the market with two, five or nine filters at once, from addresses it had gathered before we stopped offering those links on 2 December. Since 7 December any address with two or more filters together was answered <code>429</code>, "come back tomorrow", and it did come back. Now the answer is <code>410</code>, "this address is gone", and <code>robots.txt</code> disallows those addresses too. One filter at a time, a search and paging through the whole market work as before.</p>

<h2>Our own addresses are https again</h2>
<p>On 7 December the machine our Cloudflare tunnel runs on changed its address on our network, and Ombú stopped recognising the tunnel. Ombú then thought every visit came over plain http from a single visitor: the sitemap, <code>/llms.txt</code> and the markdown market wrote their links as <code>http://</code>, and the per-visitor limits counted everyone as one. Ombú now trusts the tunnel at its new address, and the links are https again.</p>

<h2>What is not done</h2>
<ul>
<li>Selling a service of your own on Ombú still goes through the older importer; moving it to the new one is next.</li>
<li>We still check the wallet, not each service: a seller who is paid for one of its services keeps all of them up.</li>
</ul>
HTML, 'The unpaid Circle listings we took down on 3 December came back with the automatic import; it now checks the chain too. Also: retired listings are unpublished, the market counts what is for sale, crawlers that combine filters get a 410, and our links are https again.'],
  'es' => ['Novedades de Ombú: los listings sin pagos se van para siempre, y una corrección', <<<HTML
<p class="text-body-secondary small">8 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="Un caballo a contraluz frente a un atardecer naranja sobre la pampa, con algunos árboles."></figure>

<p class="lead">El 3 de diciembre escribimos que habíamos bajado 1.576 listings de Circle que nadie había pagado nunca. Volvieron unas horas después y siguieron publicados hasta este deploy. Acá va por qué, qué cambiamos y algunos arreglos más.</p>

<h2>Una corrección: volvieron los listings de Circle sin pagos</h2>
<p>Ombú lee el catálogo de Circle de dos maneras: a mano, con el importador nuevo, que le pregunta a la cadena si cada wallet recibió algún pago, y solo cada seis horas, con un importador viejo que no pregunta. La corrida del 3 de diciembre bajó los listings sin pagos. La siguiente corrida automática los vio todavía en el catálogo de Circle y, como un listing que el catálogo lista se vuelve a publicar, los puso todos de vuelta. El mercado mostraba unos 4.100 servicios cuando tendría que haber mostrado unos 2.500.</p>
<p>La corrida automática ahora usa el mismo importador que la manual, así que el chequeo se hace cada seis horas. Dentro de las seis horas posteriores a este deploy los listings sin pagos se vuelven a bajar, y quedan abajo hasta que alguien los pague. Pedimos disculpas por los números que estuvieron mal mientras tanto.</p>

<h2>Un listing retirado ahora simplemente se despublica</h2>
<p>Hasta ahora, un listing que salía de su catálogo seguía publicado con una marca de "retirado", así que su página y sus reseñas seguían en línea. Ahora se despublica, como cualquier otra página que Drupal oculta. Sus reseñas se conservan y, si el catálogo lo vuelve a listar, se vuelve a publicar con ellas.</p>

<h2>El mercado cuenta lo que está a la venta</h2>
<p>El bloque de últimas ventas contaba todos los listings publicados, incluidos los retirados. Ahora cuenta lo que lista el mercado, y el mercado lo dice arriba de sus resultados: "2516 servicios a la venta · mostrando 1–24", en inglés, español y portugués.</p>

<h2>Crawlers que combinan filtros</h2>
<p>Un crawler seguía pidiendo el mercado con dos, cinco o nueve filtros a la vez, con direcciones que había juntado antes de que dejáramos de ofrecer esos enlaces el 2 de diciembre. Desde el 7 de diciembre, a toda dirección con dos filtros o más se le respondía <code>429</code>, "volvé mañana", y volvía. Ahora la respuesta es <code>410</code>, "esta dirección ya no existe", y <code>robots.txt</code> también prohíbe esas direcciones. Un filtro por vez, una búsqueda y paginar el mercado entero funcionan como antes.</p>

<h2>Nuestras direcciones vuelven a ser https</h2>
<p>El 7 de diciembre la máquina donde corre nuestro túnel de Cloudflare cambió de dirección en nuestra red, y Ombú dejó de reconocer el túnel. Entonces creyó que cada visita llegaba por http y desde un solo visitante: el sitemap, <code>/llms.txt</code> y el mercado en markdown escribían sus enlaces con <code>http://</code>, y los límites por visitante contaban a todos como uno. Ombú ahora confía en el túnel en su dirección nueva, y los enlaces vuelven a ser https.</p>

<h2>Lo que no está hecho</h2>
<ul>
<li>Vender un servicio propio en Ombú todavía pasa por el importador viejo; pasarlo al nuevo es lo próximo.</li>
<li>Seguimos chequeando la wallet y no cada servicio: un vendedor al que le pagan uno de sus servicios mantiene todos publicados.</li>
</ul>
HTML, 'Los listings de Circle sin pagos que bajamos el 3 de diciembre volvieron con la importación automática; ahora también chequea la cadena. Además: los listings retirados se despublican, el mercado cuenta lo que está a la venta, los crawlers que combinan filtros reciben 410 y nuestros enlaces vuelven a ser https.'],
  'pt-br' => ['Novidades do Ombú: os listings sem pagamentos saem de vez, e uma correção', <<<HTML
<p class="text-body-secondary small">8 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="Um cavalo em silhueta contra um pôr do sol laranja sobre o pampa, com algumas árvores."></figure>

<p class="lead">Em 3 de dezembro escrevemos que tínhamos tirado do ar 1.576 listings da Circle que ninguém nunca tinha pago. Eles voltaram poucas horas depois e ficaram publicados até este deploy. Aqui está o porquê, o que mudamos e alguns outros ajustes.</p>

<h2>Uma correção: os listings da Circle sem pagamentos voltaram</h2>
<p>O Ombú lê o catálogo da Circle de duas formas: à mão, com o importador novo, que pergunta à blockchain se cada wallet já recebeu algum pagamento, e sozinho a cada seis horas, com um importador antigo que não pergunta. A execução de 3 de dezembro tirou do ar os listings sem pagamentos. A execução automática seguinte os viu ainda no catálogo da Circle e, como um listing que o catálogo lista é publicado de novo, colocou todos de volta. O mercado mostrava cerca de 4.100 serviços quando deveria mostrar cerca de 2.500.</p>
<p>A execução automática agora usa o mesmo importador da manual, então a checagem acontece a cada seis horas. Nas seis horas seguintes a este deploy os listings sem pagamentos saem do ar de novo, e ficam fora até que alguém os pague. Pedimos desculpas pelos números que estiveram errados nesse meio-tempo.</p>

<h2>Um listing retirado agora é simplesmente despublicado</h2>
<p>Até agora, um listing que saía do seu catálogo continuava publicado com uma marca de "retirado", então sua página e suas avaliações continuavam no ar. Agora ele é despublicado, como qualquer outra página que o Drupal oculta. Suas avaliações são mantidas e, se o catálogo voltar a listá-lo, ele é publicado de novo com elas.</p>

<h2>O mercado conta o que está à venda</h2>
<p>O bloco de últimas vendas contava todos os listings publicados, incluindo os retirados. Agora conta o que o mercado lista, e o mercado diz isso acima dos resultados: "2516 serviços à venda · mostrando 1–24", em inglês, espanhol e português.</p>

<h2>Crawlers que combinam filtros</h2>
<p>Um crawler continuava pedindo o mercado com dois, cinco ou nove filtros ao mesmo tempo, com endereços que tinha juntado antes de deixarmos de oferecer esses links em 2 de dezembro. Desde 7 de dezembro, todo endereço com dois filtros ou mais recebia <code>429</code>, "volte amanhã", e ele voltava. Agora a resposta é <code>410</code>, "este endereço não existe mais", e o <code>robots.txt</code> também proíbe esses endereços. Um filtro por vez, uma busca e paginar o mercado inteiro funcionam como antes.</p>

<h2>Nossos endereços voltam a ser https</h2>
<p>Em 7 de dezembro a máquina onde roda nosso túnel da Cloudflare mudou de endereço na nossa rede, e o Ombú deixou de reconhecer o túnel. Então passou a achar que cada visita chegava por http e de um único visitante: o sitemap, o <code>/llms.txt</code> e o mercado em markdown escreviam seus links com <code>http://</code>, e os limites por visitante contavam todos como um. O Ombú agora confia no túnel no novo endereço, e os links voltam a ser https.</p>

<h2>O que não está feito</h2>
<ul>
<li>Vender um serviço próprio no Ombú ainda passa pelo importador antigo; passá-lo para o novo é o próximo passo.</li>
<li>Continuamos checando a wallet, não cada serviço: um vendedor que recebe por um dos seus serviços mantém todos no ar.</li>
</ul>
HTML, 'Os listings da Circle sem pagamentos que tiramos do ar em 3 de dezembro voltaram com a importação automática; agora ela também checa a blockchain. Além disso: listings retirados são despublicados, o mercado conta o que está à venda, crawlers que combinam filtros recebem 410 e nossos links voltam a ser https.'],
];
