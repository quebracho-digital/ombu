<?php

/**
 * @file
 * Prints the install path of every package composer installed from git
 * although the lock has a zip for it, one per line, relative to the project.
 *
 * Composer keeps a package's installation source when it updates it, so a
 * package once installed from git (a dev branch) stays a git checkout after
 * it moves to a tagged release. Its files then differ from the zip's (the
 * drupal.org packaging lines in .info.yml, LICENSE.txt), and the build hash
 * of production differs from a fresh install's. deploy-ser5.sh removes
 * these paths and runs composer install again, which brings the zips.
 *
 * Run from the project root: php scripts/source-installed.php
 */

$installed = json_decode(file_get_contents('vendor/composer/installed.json'), TRUE, 512, JSON_THROW_ON_ERROR);
foreach ($installed['packages'] ?? $installed as $package) {
  if (($package['installation-source'] ?? '') === 'source' && !empty($package['dist'])) {
    $path = realpath('vendor/composer/' . $package['install-path']);
    if ($path !== FALSE) {
      echo substr($path, strlen(getcwd()) + 1), "\n";
    }
  }
}
