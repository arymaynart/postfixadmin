<?php

class DomainHandlerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @dataProvider passwordExpiryValuesProvider
     */
    public function testPasswordExpiryValidation($value, $expected): void
    {
        $_SESSION = [
            'sessid' => [
                'roles' => ['global-admin']
            ]
        ];

        $domain = 'password-expiry-' . uniqid() . '.example';
        db_insert(
            'domain',
            ['domain' => $domain, 'description' => 'test', 'transport' => '', 'password_expiry' => 365]
        );
        db_insert(
            'domain_admins',
            ['username' => 'admin', 'domain' => $domain, 'active' => 1],
            ['created'],
            true
        );

        try {
            $handler = new DomainHandler(0, 'admin', true);
            $this->assertTrue($handler->init($domain));
            $this->assertSame($expected, $handler->set(['password_expiry' => $value]));

            if ($expected) {
                $this->assertTrue($handler->save());
                $stored = db_query_one(
                    'SELECT password_expiry FROM domain WHERE domain = :domain',
                    ['domain' => $domain]
                );
                $this->assertSame((int)$value, (int)$stored['password_expiry']);
            }
        } finally {
            db_delete('domain_admins', 'domain', $domain);
            db_delete('domain', 'domain', $domain);
        }
    }

    public function passwordExpiryValuesProvider(): array
    {
        return [
            'no expiration' => [0, true],
            'positive integer' => [365, true],
            'maximum' => [PASSWORD_EXPIRATION_MAX_DAYS, true],
            'negative sentinel' => [-1, false],
            'negative value' => [-2, false],
            'decimal' => ['1.5', false],
            'scientific notation' => ['1e2', false],
            'above maximum' => [PASSWORD_EXPIRATION_MAX_DAYS + 1, false],
            'text' => ['invalid', false],
        ];
    }

    public function testBasic()
    {
        $x = new DomainHandler();

        $list = $x->getList("");

        $this->assertTrue($list);

        $results = $x->result();

        $this->assertEmpty($results);
    }

    public function testAddAndUpdate()
    {
        // Fake being an admin.
        $_SESSION = [
            'sessid' => [
                'roles' => ['global-admin']
            ]
        ];
        // Add example.com
        $username = 'admin';
        $domain = 'example.com';


        $dh = new DomainHandler(1, $username, true);

        $dh->init($domain);

        $ret = $dh->set(
            [
                'domain' => $domain,
                'description' => 'test domain',
                'aliases' => 11,
                'mailboxes' => 12,
                'active' => 1,
                'backupmx' => 0,
                'default_aliases' => 1
            ]
        );


        $this->assertEmpty($dh->errormsg);
        $this->assertEmpty($dh->infomsg);
        $this->assertTrue($ret);
        $ret = $dh->save();
        $this->assertTrue($ret);

        // Need to add 'admin' as a domain_admin
        db_insert('domain_admins', ['username' => $username, 'domain' => $domain, 'created' => '2020-01-01', 'active' => 1], ['created'], true);

        $dh = new DomainHandler(0, $username, true);
        $dh->getList('');
        $result = $dh->result();
        $this->assertEmpty($dh->infomsg);
        $this->assertEmpty($dh->errormsg);

        $this->assertNotEmpty($result);

        $expected = [
            'domain' => $domain,
            'description' => 'test domain',
            'aliases' => 11,
            'alias_count' => 4,
            'mailboxes' => 12,
            'mailbox_count' => 0,
            'backupmx' => 0,
            'active' => 1,
        ];

        foreach ($expected as $k => $v) {
            $this->assertEquals($v, $result[$domain][$k]);
        }

        // perform some token update

        $dh = new DomainHandler(0, 'admin', true);
        $dh->init($domain);

        $ret = $dh->set(
            [
                //'domain' => 'example.com',
                'aliases' => 99,
                'mailboxes' => 88,
                'backupmx' => 0,
                'active' => 1,
            ]
        );

        $this->assertTrue($ret);
        $this->assertTrue($dh->save());
        $this->assertEmpty($dh->errormsg);

        $dh->getList('');
        $d = $dh->result()[$domain];

        $this->assertEquals(99, $d['aliases']);
        $this->assertEquals(88, $d['mailboxes']);
    }

    /**
     * "Send only" (sendonly) and "backup MX" (backupmx) exclude each other,
     * whether both come in the same request or one is already stored.
     */
    public function testSendonlyAndBackupmxExcludeEachOther(): void
    {
        $_SESSION = [
            'sessid' => [
                'roles' => ['global-admin']
            ]
        ];

        $domain = 'sendonly-' . uniqid() . '.example';
        db_insert('domain', ['domain' => $domain, 'description' => 'test', 'transport' => '']);
        db_insert('domain_admins', ['username' => 'admin', 'domain' => $domain, 'active' => 1], ['created'], true);

        try {
            # both in the same request: refused
            $dh = new DomainHandler(0, 'admin', true);
            $this->assertTrue($dh->init($domain));
            $this->assertFalse($dh->set(['backupmx' => 1, 'sendonly' => 1]));
            $this->assertArrayHasKey('sendonly', $dh->errormsg);

            # send only alone: accepted and stored
            $dh = new DomainHandler(0, 'admin', true);
            $this->assertTrue($dh->init($domain));
            $this->assertTrue($dh->set(['backupmx' => 0, 'sendonly' => 1]));
            $this->assertTrue($dh->save());
            $stored = db_query_one('SELECT backupmx, sendonly FROM domain WHERE domain = :domain', ['domain' => $domain]);
            $this->assertEquals(0, (int)$stored['backupmx']);
            $this->assertEquals(1, (int)$stored['sendonly']);

            # backup MX while send only is already stored: refused
            $dh = new DomainHandler(0, 'admin', true);
            $this->assertTrue($dh->init($domain));
            $this->assertFalse($dh->set(['backupmx' => 1]));
            $this->assertArrayHasKey('sendonly', $dh->errormsg);

            # switching in one edit (send only off, backup MX on): accepted
            $dh = new DomainHandler(0, 'admin', true);
            $this->assertTrue($dh->init($domain));
            $this->assertTrue($dh->set(['backupmx' => 1, 'sendonly' => 0]));
        } finally {
            db_delete('domain_admins', 'domain', $domain);
            db_delete('domain', 'domain', $domain);
        }
    }
}
