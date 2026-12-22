<?php

use PHPUnit\Framework\TestCase;

/**
 * mARTdesign: the pure parts of model/WebmailPolicy.php (the database parts are covered by the
 * integration tests of the fork's preview).
 */
class WebmailPolicyTest extends TestCase
{
    public function testIsValidDomain(): void
    {
        $this->assertTrue(WebmailPolicy::isValidDomain('example.com'));
        $this->assertTrue(WebmailPolicy::isValidDomain('mail.example.com.br'));
        $this->assertTrue(WebmailPolicy::isValidDomain('xn--caf-dma.com'));
        $this->assertTrue(WebmailPolicy::isValidDomain('a-b.co'));

        $this->assertFalse(WebmailPolicy::isValidDomain(''));
        $this->assertFalse(WebmailPolicy::isValidDomain('localhost'));
        $this->assertFalse(WebmailPolicy::isValidDomain('user@example.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('exa mple.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('-example.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('example-.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('example..com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('Example.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('*.example.com'));
        $this->assertFalse(WebmailPolicy::isValidDomain('192.168.0.1'));  # last label must have a letter
        $this->assertFalse(WebmailPolicy::isValidDomain('1.2'));
        $this->assertFalse(WebmailPolicy::isValidDomain('example.com.'));  # normalizeDomains() removes the dot
    }

    public function testNormalizeDomains(): void
    {
        $r = WebmailPolicy::normalizeDomains(['Group.com.br', ' @other.com.br ', '', 'group.com.br', 'bad domain', 'a@b.com']);
        $this->assertSame(['group.com.br', 'other.com.br'], $r['ok']);
        $this->assertSame(['bad', 'domain', 'a@b.com'], $r['invalid']); # a space separates items

        $r = WebmailPolicy::normalizeDomains("one.com\r\ntwo.com\n\nthree.com,four.com");
        $this->assertSame(['one.com', 'two.com', 'three.com', 'four.com'], $r['ok']);
        $this->assertSame([], $r['invalid']);

        # separators: new lines, commas, semicolons and spaces; a trailing dot is removed
        $r = WebmailPolicy::normalizeDomains(['one.com; two.com three.com', 'four.com.br.']);
        $this->assertSame(['one.com', 'two.com', 'three.com', 'four.com.br'], $r['ok']);
        $this->assertSame([], $r['invalid']);

        # IP addresses are not domains
        $r = WebmailPolicy::normalizeDomains(['192.168.0.1', '1.2']);
        $this->assertSame([], $r['ok']);
        $this->assertSame(['192.168.0.1', '1.2'], $r['invalid']);

        # international names become ASCII (punycode), as the webmail compares them
        if (function_exists('idn_to_ascii')) {
            $r = WebmailPolicy::normalizeDomains(['Ação.com.br']);
            $this->assertSame(['xn--ao-siap.com.br'], $r['ok']);
        }

        # at most MAX_DOMAINS
        $many = [];
        for ($i = 0; $i <= WebmailPolicy::MAX_DOMAINS; $i++) {
            $many[] = "d$i.com";
        }
        $this->assertTrue(WebmailPolicy::normalizeDomains($many)['too_many']);
        $this->assertFalse(WebmailPolicy::normalizeDomains(array_slice($many, 1))['too_many']);

        $r = WebmailPolicy::normalizeDomains([]);
        $this->assertSame([], $r['ok']);
        $r = WebmailPolicy::normalizeDomains('');
        $this->assertSame([], $r['ok']);
    }

    public function testLogLine(): void
    {
        $this->assertSame(
            'x@a.com.br: bloqueio: sim; exceções: b.com, c.com',
            WebmailPolicy::logLine('X@A.com.br', ['forward.external' => 'block', 'forward.allowed_domains' => "b.com\nc.com"])
        );
        $this->assertSame('x@a.com.br: bloqueio: não; exceções: nenhuma', WebmailPolicy::logLine('x@a.com.br', ['forward.external' => 'allow', 'forward.allowed_domains' => '']));
    }

    public function testCatalogDefaults(): void
    {
        $this->assertSame('allow', WebmailPolicy::CATALOG['forward.external']['default']);
        $this->assertSame('block', WebmailPolicy::CATALOG['forward.external']['safe']);
        $this->assertSame('', WebmailPolicy::CATALOG['forward.allowed_domains']['default']);
    }
}
