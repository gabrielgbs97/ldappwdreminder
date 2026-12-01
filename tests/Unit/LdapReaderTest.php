<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use AuthLDAP;
use GlpiPlugin\Ldappwdreminder\LdapReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[CoversClass(LdapReader::class)]
final class LdapReaderTest extends TestCase
{
    /**
     * @return array<string, mixed> Entrada con el formato de ldap_get_entries() (atributos en minúsculas).
     */
    private static function entry(): array
    {
        return [
            'samaccountname'                      => ['count' => 1, 0 => 'jperez'],
            'proxyaddresses'                      => ['count' => 3, 0 => 'smtp:alias@pib.int', 1 => 'SMTP:jperez@pib.int', 2 => 'x500:/o=x'],
            'msds-userpasswordexpirytimecomputed' => ['count' => 1, 0 => '133801632000000000'],
        ];
    }

    public function testMailFallsBackToThePrimarySmtpProxyAddress(): void
    {
        self::assertSame(
            ['login' => 'jperez', 'mail' => 'jperez@pib.int', 'expiry_raw' => '133801632000000000'],
            LdapReader::parseEntry(self::entry())
        );
    }

    public function testTheMailAttributeTakesPrecedence(): void
    {
        $entry         = self::entry();
        $entry['mail'] = ['count' => 1, 0 => 'directo@pib.int'];

        self::assertSame('directo@pib.int', LdapReader::parseEntry($entry)['mail'] ?? null);
    }

    public function testAnEntryWithoutLoginIsSkipped(): void
    {
        self::assertNull(LdapReader::parseEntry(['mail' => ['count' => 1, 0 => 'a@b.c']]));
    }

    public function testLowercaseSmtpAliasesAreNotTheirPrimaryAddress(): void
    {
        self::assertSame('', LdapReader::primarySmtp(['count' => 1, 0 => 'smtp:alias@pib.int']));
    }

    #[RequiresPhpExtension('ldap')]
    public function testTheLoginIsEscapedInTheFilter(): void
    {
        $filter = (new LdapReader(new AuthLDAP(), 'a*)(b'))->buildFilter();

        self::assertStringContainsString('(sAMAccountName=a\2a\29\28b)', $filter);
    }

    #[RequiresPhpExtension('ldap')]
    public function testWithoutLoginTheFilterIsTheBaseFilter(): void
    {
        self::assertSame(LdapReader::BASE_FILTER, (new LdapReader(new AuthLDAP()))->buildFilter());
    }
}
