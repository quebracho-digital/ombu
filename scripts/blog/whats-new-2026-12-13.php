<?php

/**
 * @file
 * The "What's new" of the deploy of 2026-12-13: an outside test of our
 * payments by Optitransfer and what changed because of it (fcc19bd, 71ed3da,
 * 60077d3; quebracho/x402 e473d0e), Arc testnet's new RPC (x402 f77f420),
 * a one-pass install again (554b423), and mail through Proton (d67e393).
 *
 * The Optitransfer section names Ryan Gillespie: publish it on production
 * only if he agrees. The "Claim this listing" button (36d29b9 and after) is
 * not announced until it is tested end to end. The pt-br needs a native
 * review.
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
  'date' => '2026-12-13 18:00:00 America/Argentina/Buenos_Aires',
  'en' => ["What's new in Ombú: an outside test of our payments, and what we changed", <<<HTML
<p class="text-body-secondary small">13 December 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="A horse in silhouette against an orange sunset over the pampas, with a few trees."></figure>

<p class="lead">Optitransfer ran its x402 test suite against the payment library Ombú uses. Nothing failed, and its notes changed how our own services charge. Also in this deploy: Arc testnet payments settle again, and Ombú installs in one pass.</p>

<h2>An outside test of our payments</h2>
<p>Ryan Gillespie, of Optitransfer, ran its x402 suite against quebracho/x402 0.7.1, the version Ombú uses, against its own stand-in for the facilitator: 13 of 13 gradable checks pass, with no findings and four notes. This is what we did with them.</p>
<ul>
<li><strong>What runs before the money settles.</strong> The four services of ours that run a model (terms, factcheck, aitext and plagiarism) now settle first, x402's <code>upfront</code> flow, so a model never works for a payment that then fails. You are only charged when the request is complete and the model is ready; if a service fails after you paid, the support link on its listing gets you a refund or the job finished. Sellers from other catalogues are paid directly by their buyers, as before.</li>
<li><strong>A settlement that never answers.</strong> Ombú's HTTP client already gives up after 30 seconds. The library's README now tells everyone else to set a timeout too.</li>
<li><strong>A 200 that is really a payment request.</strong> The README now says to check for it.</li>
</ul>
<p>To test against the real thing, there is now a staging copy of Ombú on Arc testnet, with throwaway keys, running the same build as production: <a href="https://testnet-ombu.quebracho.digital">testnet-ombu.quebracho.digital</a>.</p>

<h2>Arc testnet payments settle again</h2>
<p>Arc testnet moved its RPC to <code>rpc.testnet.arc.io</code>, and testnet payments had stopped settling. quebracho/x402 0.7.2 follows the new address.</p>

<h2>Ombú installs in one pass again</h2>
<p>The installer deleted and recreated the module's configuration translations, and took the search index with them. They now live in the module's <code>.po</code> files, and a fresh install finishes in one pass.</p>

<h2>Smaller things</h2>
<ul>
<li>The site's configuration in the repository is production's again.</li>
<li>Mail goes out through a new SMTP server, with the old one as a fallback.</li>
<li>The sanctions list (OFAC) the library screens payments against is refreshed with the release.</li>
</ul>
HTML, 'Optitransfer tested our x402 payments: 13 of 13 checks pass. Because of its notes, our services that run a model now charge before they run. Also: Arc testnet payments settle again, and Ombú installs in one pass.'],
  'es' => ['Novedades de Ombú: una prueba externa de nuestros pagos, y lo que cambiamos', <<<HTML
<p class="text-body-secondary small">13 de diciembre de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="Un caballo a contraluz frente a un atardecer naranja sobre la pampa, con algunos árboles."></figure>

<p class="lead">Optitransfer corrió su suite de pruebas de x402 sobre la librería de pagos que usa Ombú. No falló nada, y sus notas cambiaron cómo cobran nuestros propios servicios. También en este deploy: los pagos en Arc testnet vuelven a liquidarse y Ombú se instala en una sola pasada.</p>

<h2>Una prueba externa de nuestros pagos</h2>
<p>Ryan Gillespie, de Optitransfer, corrió su suite de x402 sobre quebracho/x402 0.7.1, la versión que usa Ombú, contra su propio reemplazo del facilitador: pasan los 13 chequeos evaluables, sin hallazgos y con cuatro notas. Esto es lo que hicimos con ellas.</p>
<ul>
<li><strong>Lo que corre antes de que se liquide el pago.</strong> Nuestros cuatro servicios que usan un modelo (terms, factcheck, aitext y plagiarism) ahora cobran primero, con el flujo <code>upfront</code> de x402, para que un modelo nunca trabaje por un pago que después falla. Solo se cobra cuando el pedido está completo y el modelo está listo; si un servicio falla después de que pagaste, el enlace de soporte de su listing te devuelve el dinero o te termina el trabajo. A los vendedores de otros catálogos les siguen pagando sus compradores directamente, como antes.</li>
<li><strong>Una liquidación que nunca responde.</strong> El cliente HTTP de Ombú ya se rinde a los 30 segundos. El README de la librería ahora les dice a todos los demás que pongan un límite de tiempo.</li>
<li><strong>Un 200 que en realidad es un pedido de pago.</strong> El README ahora dice que hay que chequearlo.</li>
</ul>
<p>Para probar contra el sistema real, ahora hay una copia de staging de Ombú en Arc testnet, con claves descartables, que corre el mismo build que producción: <a href="https://testnet-ombu.quebracho.digital">testnet-ombu.quebracho.digital</a>.</p>

<h2>Los pagos en Arc testnet vuelven a liquidarse</h2>
<p>Arc testnet mudó su RPC a <code>rpc.testnet.arc.io</code>, y los pagos en testnet habían dejado de liquidarse. quebracho/x402 0.7.2 usa la dirección nueva.</p>

<h2>Ombú vuelve a instalarse en una sola pasada</h2>
<p>El instalador borraba y volvía a crear las traducciones de configuración del módulo, y se llevaba el índice de búsqueda con ellas. Ahora viven en los archivos <code>.po</code> del módulo, y una instalación nueva termina en una sola pasada.</p>

<h2>Cosas más chicas</h2>
<ul>
<li>La configuración del sitio en el repositorio vuelve a ser la de producción.</li>
<li>El correo sale por un servidor SMTP nuevo, con el anterior como respaldo.</li>
<li>La lista de sanciones (OFAC) contra la que la librería revisa los pagos se actualiza con la versión.</li>
</ul>
HTML, 'Optitransfer probó nuestros pagos x402: pasan los 13 chequeos. Por sus notas, nuestros servicios que usan un modelo ahora cobran antes de correr. Además: los pagos en Arc testnet vuelven a liquidarse y Ombú se instala en una sola pasada.'],
  'pt-br' => ['Novidades do Ombú: um teste externo dos nossos pagamentos, e o que mudamos', <<<HTML
<p class="text-body-secondary small">13 de dezembro de 2026 · Quebracho</p>
<figure class="figure w-100 mb-4"><img src="$img/pampa-sunset.jpg" class="figure-img img-fluid rounded w-100" width="1600" height="565" alt="Um cavalo em silhueta contra um pôr do sol laranja sobre o pampa, com algumas árvores."></figure>

<p class="lead">A Optitransfer rodou sua suíte de testes de x402 na biblioteca de pagamentos que o Ombú usa. Nada falhou, e suas notas mudaram a forma como nossos próprios serviços cobram. Também neste deploy: os pagamentos na Arc testnet voltam a ser liquidados e o Ombú se instala de uma vez só.</p>

<h2>Um teste externo dos nossos pagamentos</h2>
<p>Ryan Gillespie, da Optitransfer, rodou sua suíte de x402 na quebracho/x402 0.7.1, a versão que o Ombú usa, contra seu próprio substituto do facilitador: passam as 13 verificações avaliáveis, sem achados e com quatro notas. Isto é o que fizemos com elas.</p>
<ul>
<li><strong>O que roda antes de o pagamento ser liquidado.</strong> Nossos quatro serviços que usam um modelo (terms, factcheck, aitext e plagiarism) agora cobram primeiro, com o fluxo <code>upfront</code> do x402, para que um modelo nunca trabalhe por um pagamento que depois falha. Só se cobra quando o pedido está completo e o modelo está pronto; se um serviço falhar depois que você pagou, o link de suporte do listing devolve o dinheiro ou termina o trabalho. Os vendedores de outros catálogos continuam recebendo diretamente dos seus compradores, como antes.</li>
<li><strong>Uma liquidação que nunca responde.</strong> O cliente HTTP do Ombú já desiste depois de 30 segundos. O README da biblioteca agora diz a todos os outros que definam um tempo limite.</li>
<li><strong>Um 200 que na verdade é um pedido de pagamento.</strong> O README agora diz para verificar isso.</li>
</ul>
<p>Para testar contra o sistema real, agora há uma cópia de staging do Ombú na Arc testnet, com chaves descartáveis, rodando o mesmo build da produção: <a href="https://testnet-ombu.quebracho.digital">testnet-ombu.quebracho.digital</a>.</p>

<h2>Os pagamentos na Arc testnet voltam a ser liquidados</h2>
<p>A Arc testnet mudou seu RPC para <code>rpc.testnet.arc.io</code>, e os pagamentos na testnet tinham deixado de ser liquidados. A quebracho/x402 0.7.2 usa o endereço novo.</p>

<h2>O Ombú volta a se instalar de uma vez só</h2>
<p>O instalador apagava e recriava as traduções de configuração do módulo, e levava o índice de busca junto. Agora elas ficam nos arquivos <code>.po</code> do módulo, e uma instalação nova termina de uma vez só.</p>

<h2>Coisas menores</h2>
<ul>
<li>A configuração do site no repositório volta a ser a da produção.</li>
<li>O e-mail sai por um servidor SMTP novo, com o anterior como reserva.</li>
<li>A lista de sanções (OFAC) que a biblioteca usa para verificar os pagamentos é atualizada com a versão.</li>
</ul>
HTML, 'A Optitransfer testou nossos pagamentos x402: passam as 13 verificações. Por causa das notas, nossos serviços que usam um modelo agora cobram antes de rodar. Além disso: os pagamentos na Arc testnet voltam a ser liquidados e o Ombú se instala de uma vez só.'],
];
