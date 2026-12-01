<?php
use GlpiPlugin\Ldappwdreminder\Installer;
use GlpiPlugin\Ldappwdreminder\ThemePalette;
global $DB;
$p = ThemePalette::current();
echo "detected theme: {$p['theme']}  accent={$p['primary']}  bar={$p['header_bg']}\n";
if (getenv('EDIT')) { // simulates a manual edit of the template
    $DB->update('glpi_notificationtemplatetranslations', ['content_html' => '<p>edited by hand</p>'], ['language' => 'en_GB']);
    echo "template edited by hand\n";
}
echo "result: " . Installer::regenerateTemplate((bool) getenv('FORCE')) . "\n";
$row = $DB->request(['FROM' => 'glpi_notificationtemplatetranslations', 'WHERE' => ['language' => 'en_GB']])->current();
preg_match('/border-left:4px solid (#[0-9a-f]{6})/', $row['content_html'], $m);
echo "accent in the template in the DB: " . ($m[1] ?? '(none; content: ' . substr($row['content_html'], 0, 30) . ')') . "\n";
