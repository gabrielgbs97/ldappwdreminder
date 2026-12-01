<?php
use GlpiPlugin\Ldappwdreminder\Installer;
use GlpiPlugin\Ldappwdreminder\ThemePalette;
global $DB;
$p = ThemePalette::current();
echo "tema detectado: {$p['theme']}  acento={$p['primary']}  barra={$p['header_bg']}\n";
if (getenv('EDIT')) { // simula una edición manual de la plantilla
    $DB->update('glpi_notificationtemplatetranslations', ['content_html' => '<p>editada a mano</p>'], ['language' => 'en_GB']);
    echo "plantilla editada a mano\n";
}
echo "resultado: " . Installer::regenerateTemplate((bool) getenv('FORCE')) . "\n";
$row = $DB->request(['FROM' => 'glpi_notificationtemplatetranslations', 'WHERE' => ['language' => 'en_GB']])->current();
preg_match('/border-left:4px solid (#[0-9a-f]{6})/', $row['content_html'], $m);
echo "acento en la plantilla en BD: " . ($m[1] ?? '(ninguno; contenido: ' . substr($row['content_html'], 0, 30) . ')') . "\n";
