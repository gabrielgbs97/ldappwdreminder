<?php
// Boots the GLPI kernel (like front/cron.php) and runs the PHP script given as an argument.
//   podman exec ldappwd-glpi11 php /var/www/glpi/plugins/ldappwdreminder/tests/e2e/boot.php <script.php>
declare(strict_types=1);

use Glpi\Kernel\Kernel;

require '/var/www/glpi/vendor/autoload.php';

$kernel = new Kernel();
$kernel->boot();

global $DB, $CFG_GLPI;
require $argv[1];
