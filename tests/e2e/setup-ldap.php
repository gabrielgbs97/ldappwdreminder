<?php
// Crea el directorio LDAP de pruebas (idempotente). La contraseña se cifra con la clave de la instancia.
global $DB;

$existing = $DB->request(['FROM' => 'glpi_authldaps', 'WHERE' => ['name' => 'ad_test']])->current();
if ($existing !== null) {
    echo "Directorio ya existe: id {$existing['id']}\n";
    return;
}

$ldap = new AuthLDAP();
$id = $ldap->add([
    'name'                 => 'ad_test',
    'host'                 => 'ldappwd-ad',
    'port'                 => 389,
    'basedn'               => 'DC=test,DC=local',
    'rootdn'               => 'CN=Administrator,CN=Users,DC=test,DC=local',
    'rootdn_passwd'        => 'Passw0rd!2026',
    'condition'            => '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))',
    'login_field'          => 'samaccountname',
    'sync_field'           => 'objectguid',
    'email1_field'         => 'mail',
    'realname_field'       => 'sn',
    'firstname_field'      => 'givenname',
    'is_default'           => 1,
    'is_active'            => 1,
    'use_bind'             => 1,
    'use_tls'              => 0,
    'can_support_pagesize' => 1,
    'pagesize'             => 1000,
    'entities_id'          => 0,
    'is_recursive'         => 1,
]);
echo $id ? "Directorio creado: id $id\n" : "ERROR creando el directorio\n";
