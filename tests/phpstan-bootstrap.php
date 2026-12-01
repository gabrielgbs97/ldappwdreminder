<?php

/**
 * Constantes de GLPI que PHPStan no puede descubrir al escanear su src/ (se definen con define() en
 * tiempo de ejecución). Solo importan su existencia y su tipo.
 */

declare(strict_types=1);

define('GLPI_ROOT', '/var/www/glpi');
define('DAY_TIMESTAMP', 86400);
define('READ', 1);
define('UPDATE', 4);
define('INFO', 0);
define('ERROR', 2);
