<?php

/**
 * @file
 * Production settings (SER5, deploy/compose.yaml), included from the site's
 * settings.php when OMBU_PROD is set. Secrets come from the environment.
 */

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => 'db',
  'port' => 3306,
  'database' => getenv('MARIADB_DATABASE'),
  'username' => getenv('MARIADB_USER'),
  'password' => getenv('MARIADB_PASSWORD'),
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
];

// The same salt as before the move: sessions and one-time links survive it.
$settings['hash_salt'] = getenv('OMBU_HASH_SALT');

$settings['trusted_host_patterns'] = [
  '^' . preg_quote(getenv('OMBU_HOST') ?: 'ombu.quebracho.digital') . '$',
  '^192\.168\.1\.66$',
];

// Cloudflare → SER5's tunnel → Caddy (which sets X-Forwarded-For from
// CF-Connecting-IP) → here, over the LAN in plain HTTP. Trust
// the proxy's X-Forwarded-* headers: the visitor's https (so URLs and x402
// resources stay https) and their IP (flood limits per visitor, not one for
// everyone). Caddy connects from 192.168.1.66. .60 is the minisforum, whose
// own tunnel still brings the old name ombu.quebrachos.digital straight to
// Apache (232 requests in December 2026), with Cloudflare's X-Forwarded-For.
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = ['192.168.1.60', '192.168.1.66'];
// Only X-Forwarded-*: Drupal also trusts the standard Forwarded header by
// default, which a visitor can send themselves, and which Cloudflare does not
// set, so the per-visitor limit of refused payments could be dodged with it.
$settings['reverse_proxy_trusted_headers'] = \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR
  | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_HOST
  | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PORT
  | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO;

// The tunnel drops responses slower than 100 s (524): a sale that outlives
// it is not charged, since the buyer never gets the body. Until async jobs.
$settings['x402_pay_deadline'] = 95;
// A terms document over 20k characters runs here instead of the local
// model, which outlives that limit (scripts/remote-llms.php).
$settings['ombu_long_terms_model'] = 'openrouter.qwen_qwen3_6_35b_a3b';

// Fact-check, AI-text and plagiarism sellers run on minisforum's
// ai_provider_universal_factcheck (it holds the Tavily and Serper keys), as
// its "ombu" user (role factcheck_api) over HTTP Basic on the LAN.
if ($factcheck_auth = getenv('OMBU_FACTCHECK_API_AUTH')) {
  $settings['ombu_factcheck_api'] = [
    'url' => getenv('OMBU_FACTCHECK_API_URL') ?: 'http://192.168.1.60:8088',
    'auth' => explode(':', $factcheck_auth, 2),
  ];
}

// Mail through Brevo's SMTP relay, with core's Symfony mailer: the image
// has no sendmail. The key is the one Stalwart relays with, from the env
// only, so it never lands in exported config. ombu@quebracho.digital is a
// verified sender in Brevo.
// Proton's SMTP first (2026-12-11): the address and its SMTP token from the
// env only. Brevo stays as the fallback while the key is set.
if (($proton_user = getenv('OMBU_PROTON_SMTP_USER')) && ($proton_token = getenv('OMBU_PROTON_SMTP_TOKEN'))) {
  $config['system.mail']['interface']['default'] = 'symfony_mailer';
  $config['system.mail']['mailer_dsn'] = [
    'scheme' => 'smtp',
    'host' => 'smtp.protonmail.ch',
    'user' => $proton_user,
    'password' => $proton_token,
    'port' => 587,
    'options' => [],
  ];
  $config['system.site']['mail'] = $proton_user;
}
elseif ($brevo_key = getenv('OMBU_BREVO_SMTP_KEY')) {
  $config['system.mail']['interface']['default'] = 'symfony_mailer';
  $config['system.mail']['mailer_dsn'] = [
    'scheme' => 'smtp',
    'host' => 'smtp-relay.brevo.com',
    'user' => 'af4e22001@smtp-brevo.com',
    'password' => $brevo_key,
    'port' => 587,
    'options' => [],
  ];
}

// Meilisearch (deploy/compose.yaml): the master key only from the env, so
// config/sync keeps api_key empty and cim never writes it.
if ($meili_key = getenv('MEILI_MASTER_KEY')) {
  $config['search_api.server.meilisearch']['backend_config']['api_key'] = $meili_key;
}

// Solana sellers sell on mainnet (Sellers::network()), unless the env says
// another network and its facilitator: dev, on devnet through x402.org's.
if ($solana = getenv('OMBU_SOLANA_NETWORK')) {
  $settings['ombu_solana_network'] = $solana;
  $config['x402_pay.settings']['facilitator']['remote'][$solana] = [
    'url' => getenv('OMBU_SOLANA_FACILITATOR') ?: 'https://x402.org/facilitator',
    'key_id' => '',
  ];
}

$settings['config_sync_directory'] = '../config/sync';
$config['system.logging']['error_level'] = 'hide';
