<?php
Config::setConfigurationValues('core', ['palette' => (string) getenv('THEME')]);
echo "palette global = " . getenv('THEME') . "\n";
