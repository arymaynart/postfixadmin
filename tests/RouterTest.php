<?php

use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    public function testResolveStaticAdminRoutes(): void
    {
        $r = Router::resolve('/login');
        $this->assertSame(['script' => 'login.php', 'user_context' => false, 'params' => []], $r);

        $r2 = Router::resolve('/broadcast');
        $this->assertSame(['script' => 'broadcast-message.php', 'user_context' => false, 'params' => []], $r2);

        $r3 = Router::resolve('/virtual');
        $this->assertSame(['script' => 'list-virtual.php', 'user_context' => false, 'params' => []], $r3);
    }

    public function testResolveParameterizedTableRoutes(): void
    {
        $r = Router::resolve('/edit/mailbox');
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'mailbox']], $r);

        $r2 = Router::resolve('/list/domain');
        $this->assertSame(['script' => 'list.php', 'user_context' => false, 'params' => ['table' => 'domain']], $r2);

        $r3 = Router::resolve('/delete/alias');
        $this->assertSame(['script' => 'delete.php', 'user_context' => false, 'params' => ['table' => 'alias']], $r3);
    }

    public function testResolveUserRoutes(): void
    {
        $r = Router::resolve('/users/login');
        $this->assertSame(['script' => 'login.php', 'user_context' => true, 'params' => []], $r);

        $r2 = Router::resolve('/users/password-recover');
        $this->assertSame(['script' => 'password-recover.php', 'user_context' => true, 'params' => []], $r2);
    }

    public function testResolveSubdirectoryBasePath(): void
    {
        $r = Router::resolve('/postfixadmin/edit/domain', '/postfixadmin');
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'domain']], $r);

        $this->assertNull(Router::resolve('/other/edit/domain', '/postfixadmin'));
    }

    public function testRejectsTraversalAndInvalidRoutes(): void
    {
        $this->assertNull(Router::resolve('/../config.local.php'));
        $this->assertNull(Router::resolve('/edit/Mailbox123'));
        $this->assertNull(Router::resolve('/nonexistent'));
        $this->assertNull(Router::resolve("/login\0.php"));
        $this->assertNull(Router::resolve('/upgrade'));
    }

    public function testLegacyUrlConversion(): void
    {
        $this->assertSame('/edit/mailbox?domain=example.com', Router::url('edit.php?table=mailbox&domain=example.com'));
        $this->assertSame('/list/domain', Router::url('list.php?table=domain'));
        $this->assertSame('/virtual?domain=example.com', Router::url('list-virtual.php?domain=example.com'));
        $this->assertSame('/broadcast', Router::url('broadcast-message.php'));
        $this->assertSame('/users/main', Router::url('main.php', true));
        $this->assertSame('/login', Router::url('../login.php', true));
        $this->assertSame('/pfa/edit/domain', Router::url('edit.php?table=domain', false, '/pfa'));
        $this->assertSame('https://example.com/a.php', Router::url('https://example.com/a.php'));
        $this->assertSame('//evil.com/login.php', Router::url('//evil.com/login.php'));
    }

    public function testRewriteHtmlRewritesLinksFormsAndAssets(): void
    {
        $html = '<a href="edit.php?table=mailbox&amp;domain=a.com">Add</a>'
            . '<form action="list-virtual.php" method="post"></form>'
            . '<img src="images/postbox.png" />'
            . '<textarea name="message"><a href="login.php">Keep verbatim</a></textarea>'
            . '<script>var x = \'href="login.php"\';</script>';

        $out = Router::rewriteHtml($html, false);

        $this->assertStringContainsString('href="/edit/mailbox?domain=a.com"', $out);
        $this->assertStringContainsString('action="/virtual"', $out);
        $this->assertStringContainsString('src="/images/postbox.png"', $out);
        $this->assertStringContainsString('<textarea name="message"><a href="login.php">Keep verbatim</a></textarea>', $out);
        $this->assertStringContainsString('<script>var x = \'href="login.php"\';</script>', $out);
    }

    public function testExtractBaseUrlPathIgnoresCommentedLines(): void
    {
        $commented = "<?php\n// \$CONF['base_url_path'] = '/postfixadmin';\n# \$CONF['base_url_path'] = '/other';\n";
        $this->assertSame('', Router::extractBaseUrlPathFromSnippet($commented));

        $active = "<?php\n// \$CONF['base_url_path'] = '/wrong';\n\$CONF['base_url_path'] = '/pfa/';\n";
        $this->assertSame('/pfa', Router::extractBaseUrlPathFromSnippet($active));
    }

    public function testUsersAreaDisabledInSnippet(): void
    {
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['configured'] = true;\n"));
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 'NO';\n"));
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF[\"users_area\"]   = \"no\";\n"));
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = false;\n"));
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 'YES';\n"));
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n// \$CONF['users_area'] = 'NO';\n# \$CONF['users_area'] = 'NO';\n"));
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 'NO';\n\$CONF['users_area'] = 'YES';\n"));
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 'YES';\n\$CONF['users_area'] = 'NO';\n"));
        // same rule as usersAreaEnabledValue(): only YES/TRUE/true keep the area on
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 'off';\n"));
        $this->assertTrue(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = 0;\n"));
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = ' yes ';\n"));
        $this->assertFalse(Router::isUsersAreaDisabledInSnippet("<?php\n\$CONF['users_area'] = true; // on\r\n"));
    }

    public function testUsersAreaEnabledValue(): void
    {
        $this->assertTrue(Router::usersAreaEnabledValue(false, null));
        $this->assertTrue(Router::usersAreaEnabledValue(true, 'YES'));
        $this->assertTrue(Router::usersAreaEnabledValue(true, ' yes '));
        $this->assertTrue(Router::usersAreaEnabledValue(true, 'True'));
        $this->assertTrue(Router::usersAreaEnabledValue(true, true));
        $this->assertFalse(Router::usersAreaEnabledValue(true, 'NO'));
        $this->assertFalse(Router::usersAreaEnabledValue(true, 'off'));
        $this->assertFalse(Router::usersAreaEnabledValue(true, false));
        $this->assertFalse(Router::usersAreaEnabledValue(true, 0));
        $this->assertFalse(Router::usersAreaEnabledValue(true, 1));
        $this->assertFalse(Router::usersAreaEnabledValue(true, null));
    }

    public function testIsUsersAreaRequestWithRawUris(): void
    {
        // the query string tricks the shared scripts into the users context
        $this->assertTrue(Router::isUsersAreaRequest('/password-change?x=/users/'));
        $this->assertTrue(Router::isUsersAreaRequest('/password-recover?/users/'));
        $this->assertTrue(Router::isUsersAreaRequest('/totp?x=/users/'));
        // parse_url() would read "users" as a host here
        $this->assertTrue(Router::isUsersAreaRequest('//users/password-change'));
        $this->assertTrue(Router::isUsersAreaRequest('//users//login'));
        $this->assertTrue(Router::isUsersAreaRequest('/users'));
        $this->assertTrue(Router::isUsersAreaRequest('/users?x=1'));
        $this->assertTrue(Router::isUsersAreaRequest('/users/login'));
        $this->assertTrue(Router::isUsersAreaRequest('/users%2Flogin'));
        $this->assertTrue(Router::isUsersAreaRequest('/%75sers/login.php'));
        // direct requests: the script lives in public/users/
        $this->assertTrue(Router::isUsersAreaRequest('/x', '/srv/postfixadmin/public/users/login.php'));
        $this->assertTrue(Router::isUsersAreaRequest('/pfa/users', '', '/pfa'));
        $this->assertTrue(Router::isUsersAreaRequest('/users/login.php', '', '/pfa'));

        $this->assertFalse(Router::isUsersAreaRequest('/login'));
        $this->assertFalse(Router::isUsersAreaRequest('/password-change'));
        $this->assertFalse(Router::isUsersAreaRequest('/password-change?username=a@b.c&code=1'));
        $this->assertFalse(Router::isUsersAreaRequest('/list/virtual?domain=users.com.br'));
        $this->assertFalse(Router::isUsersAreaRequest('/usersx/login'));
        $this->assertFalse(Router::isUsersAreaRequest('/password-change', '/srv/postfixadmin/public/password-change.php'));
        $this->assertFalse(Router::isUsersAreaRequest('/login', '/srv/postfixadmin/public/router.php'));
        $this->assertFalse(Router::isUsersAreaRequest('', ''));
    }

    public function testIsUserContextPath(): void
    {
        $this->assertTrue(Router::isUserContextPath('/users'));
        $this->assertTrue(Router::isUserContextPath('/users/'));
        $this->assertTrue(Router::isUserContextPath('/users/login'));
        $this->assertTrue(Router::isUserContextPath('/users/login.php'));
        $this->assertTrue(Router::isUserContextPath('//users//edit-alias'));
        $this->assertTrue(Router::isUserContextPath('/postfixadmin/users/login', '/postfixadmin'));

        $this->assertFalse(Router::isUserContextPath('/'));
        $this->assertFalse(Router::isUserContextPath('/login'));
        $this->assertFalse(Router::isUserContextPath('/password-change'));
        $this->assertFalse(Router::isUserContextPath('/totp'));
        $this->assertFalse(Router::isUserContextPath('/usersx/login'));
        $this->assertFalse(Router::isUserContextPath('/edit/mailbox'));
        $this->assertFalse(Router::isUserContextPath('/postfixadmin/login', '/postfixadmin'));
        $this->assertFalse(Router::isUserContextPath('/users/login', '/postfixadmin'));
    }
}
