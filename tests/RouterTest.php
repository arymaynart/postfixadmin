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
        $this->assertSame('/edit/mailbox/new/example.com/', Router::url('edit.php?table=mailbox&domain=example.com'));
        $this->assertSame('/list/domain/', Router::url('list.php?table=domain'));
        $this->assertSame('/virtual/example.com/', Router::url('list-virtual.php?domain=example.com'));
        $this->assertSame('/broadcast', Router::url('broadcast-message.php'));
        $this->assertSame('/users/main', Router::url('main.php', true));
        $this->assertSame('/login', Router::url('../login.php', true));
        $this->assertSame('/pfa/edit/domain/new/', Router::url('edit.php?table=domain', false, '/pfa'));
        $this->assertSame('https://example.com/a.php', Router::url('https://example.com/a.php'));
        $this->assertSame('//evil.com/login.php', Router::url('//evil.com/login.php'));
    }

    /**
     * mARTdesign (22/12/2026): what identifies the screen goes in the path, with a trailing slash
     * (DOCUMENTS/CLEAN_URLS.md).
     */
    public function testIdentityGoesInThePath(): void
    {
        $this->assertSame('/virtual/example.com/alias/', Router::url('list-virtual.php?domain=example.com&tab=alias'));
        $this->assertSame('/virtual/Example.COM/mailbox/', Router::url('list-virtual.php?tab=mailbox&domain=Example.COM'));
        $this->assertSame('/virtual?tab=alias', Router::url('list-virtual.php?tab=alias'));
        $this->assertSame('/edit/mailbox/vendas2@example.com.br/', Router::url('edit.php?table=mailbox&edit=vendas2%40example.com.br'));
        $this->assertSame('/edit/alias/a+b@x.com.br/', Router::url('edit.php?table=alias&edit=a%2Bb%40x.com.br'));
        $this->assertSame('/edit/domain/example.com/', Router::url('edit.php?table=domain&edit=example.com'));
        $this->assertSame('/edit/fetchmail/12/', Router::url('edit.php?table=fetchmail&edit=12'));
        $this->assertSame('/edit/mailbox/new/', Router::url('edit.php?table=mailbox'));
        $this->assertSame('/list/mailbox/example.com/', Router::url('list.php?table=mailbox&domain=example.com'));
        $this->assertSame('/viewlog/example.com/?page=2', Router::url('viewlog.php?fDomain=example.com&page=2'));
        $this->assertSame('/list/mailbox/example.com/csv/', Router::url('list.php?table=mailbox&output=csv&domain=example.com'));
        $this->assertSame('/list/domain/csv/', Router::url('list.php?table=domain&output=csv&domain='));
        $this->assertSame('/list/domain/adm@example.com/', Router::url('list.php?table=domain&username=adm%40example.com'));
        $this->assertSame('/edit/adminpassword/', Router::url('edit.php?table=adminpassword'));
        $this->assertSame('/migracoes', Router::url('migracoes.php'));
        $this->assertSame('/migracoes/nova/', Router::url('migracoes.php?acao=nova'));
        $this->assertSame('/migracoes/editar/7/', Router::url('migracoes.php?acao=editar&id=7'));
        $this->assertSame('/vacation/a@example.com/', Router::url('vacation.php?username=a%40example.com'));
        // never a path that ends in a domain (many web servers block .ht, .pl, .py, .sh and .zip)
        foreach (['empresa.com.py', 'loja.pl', 'site.sh', 'x.zip', 'a.ht'] as $d) {
            $this->assertSame('/', substr(Router::url('list-virtual.php?domain=' . $d . '&tab=mailbox'), -1));
            $this->assertSame('/', substr(Router::url('edit.php?table=mailbox&edit=c%40' . $d), -1));
            $this->assertSame('/', substr(Router::url('viewlog.php?fDomain=' . $d), -1));
        }
        // an invalid value stays in the query (and the screen answers as before)
        $this->assertSame('/virtual?domain=not+a+domain', Router::url('list-virtual.php?domain=not+a+domain'));
        $this->assertSame('/edit/mailbox?edit=new', Router::url('edit.php?table=mailbox&edit=new'));
        // other actions keep their parameters
        $this->assertSame('/editactive/mailbox?id=a%40b.com&active=0', Router::url('editactive.php?table=mailbox&id=a%40b.com&active=0'));
    }

    public function testResolveIdentityRoutes(): void
    {
        $this->assertSame(['script' => 'list-virtual.php', 'user_context' => false, 'params' => ['domain' => 'example.com', 'tab' => 'alias']],
            Router::resolve('/virtual/example.com/alias/'));
        $this->assertSame(['script' => 'list-virtual.php', 'user_context' => false, 'params' => ['domain' => 'example.com']],
            Router::resolve('/virtual/example.com/'));
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'mailbox', 'edit' => 'vendas2@example.com.br']],
            Router::resolve('/edit/mailbox/vendas2@example.com.br/'));
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'mailbox', 'edit' => 'a+b@x.com']],
            Router::resolve('/edit/mailbox/a+b%40x.com/'));
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'mailbox', 'domain' => 'example.com']],
            Router::resolve('/edit/mailbox/new/example.com/'));
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'mailbox']],
            Router::resolve('/edit/mailbox/new/'));
        $this->assertSame(['script' => 'list.php', 'user_context' => false, 'params' => ['table' => 'mailbox', 'domain' => 'example.com']],
            Router::resolve('/list/mailbox/example.com/'));
        $this->assertSame(['table' => 'mailbox', 'domain' => 'example.com', 'output' => 'csv'], Router::resolve('/list/mailbox/example.com/csv/')['params']);
        $this->assertSame(['table' => 'domain', 'output' => 'csv'], Router::resolve('/list/domain/csv/')['params']);
        $this->assertSame(['table' => 'domain', 'username' => 'adm@example.com'], Router::resolve('/list/domain/adm%40example.com/')['params']);
        $this->assertSame(['acao' => 'autorizar', 'id' => '7'], Router::resolve('/migracoes/autorizar/7/')['params']);
        $this->assertNull(Router::resolve('/migracoes/remover/7/'));
        $this->assertSame(['script' => 'viewlog.php', 'user_context' => false, 'params' => ['fDomain' => 'example.com']],
            Router::resolve('/viewlog/example.com/'));
        $this->assertSame(['script' => 'vacation.php', 'user_context' => false, 'params' => ['username' => 'a@example.com']],
            Router::resolve('/vacation/a@example.com/'));
        $this->assertSame(['script' => 'edit.php', 'user_context' => false, 'params' => ['table' => 'domain', 'edit' => 'example.com']],
            Router::resolve('/pfa/edit/domain/example.com/', '/pfa'));
        // invalid segments: 404
        $this->assertNull(Router::resolve('/virtual/sem-ponto/'));
        $this->assertNull(Router::resolve('/virtual/a..b.com/'));
        $this->assertNull(Router::resolve('/virtual/.hidden.com/'));
        $this->assertNull(Router::resolve('/viewlog/x%2Fy.com/'));
        $this->assertNull(Router::resolve('/vacation/sem-arroba.com/'));
        $this->assertNull(Router::resolve('/edit/mailbox/a%00b@x.com/'));
        $this->assertNull(Router::resolve('/edit/mailbox/a%20b@x.com/'));
        $this->assertNull(Router::resolve('/virtual/example.com/Alias/'));
    }

    public function testCanonicalRedirect(): void
    {
        // old addresses: 301 to the new one
        $this->assertSame('/virtual/example.com/alias/',
            Router::canonicalRedirect('list-virtual.php', [], ['domain' => 'example.com', 'tab' => 'alias'], '/virtual?domain=example.com&tab=alias'));
        $this->assertSame('/edit/mailbox/a@example.com/',
            Router::canonicalRedirect('edit.php', ['table' => 'mailbox'], ['edit' => 'a@example.com'], '/edit/mailbox?edit=a%40example.com'));
        $this->assertSame('/edit/mailbox/new/',
            Router::canonicalRedirect('edit.php', ['table' => 'mailbox'], [], '/edit/mailbox'));
        // the passing choices of an old address are dropped (they live in the session)
        $this->assertSame('/viewlog/example.com/',
            Router::canonicalRedirect('viewlog.php', [], ['page' => '3', 'fDomain' => 'example.com'], '/viewlog?page=3&fDomain=example.com'));
        // the path wins over a conflicting query
        $this->assertSame('/virtual/a.com/',
            Router::canonicalRedirect('list-virtual.php', ['domain' => 'a.com'], ['domain' => 'b.com'], '/virtual/a.com/?domain=b.com'));
        // already canonical: no redirect (an encoded "@" counts as the same address)
        $this->assertNull(Router::canonicalRedirect('list-virtual.php', ['domain' => 'example.com', 'tab' => 'alias'], [], '/virtual/example.com/alias/'));
        $this->assertNull(Router::canonicalRedirect('edit.php', ['table' => 'mailbox', 'edit' => 'a@example.com'], [], '/edit/mailbox/a%40example.com/'));
        $this->assertSame('/virtual/example.com/mailbox/',
            Router::canonicalRedirect('list-virtual.php', ['domain' => 'example.com', 'tab' => 'mailbox'], ['limit' => '10', 'search' => ['_' => 'x']], '/virtual/example.com/mailbox/?limit=10&search[_]=x'));
        $this->assertNull(Router::canonicalRedirect('list-virtual.php', [], [], '/virtual'));
        // other screens are never redirected (an action by GET is not repeated at another address)
        $this->assertNull(Router::canonicalRedirect('editactive.php', ['table' => 'mailbox'], ['id' => 'a@b.com'], '/editactive/mailbox?id=a%40b.com'));
        $this->assertNull(Router::canonicalRedirect('login.php', [], [], '/login'));
    }

    public function testRewriteHtmlRewritesLinksFormsAndAssets(): void
    {
        $html = '<a href="edit.php?table=mailbox&amp;domain=a.com">Add</a>'
            . '<form action="list-virtual.php" method="post"></form>'
            . '<img src="images/postbox.png" />'
            . '<textarea name="message"><a href="login.php">Keep verbatim</a></textarea>'
            . '<script>var x = \'href="login.php"\';</script>';

        $out = Router::rewriteHtml($html, false);

        $this->assertStringContainsString('href="/edit/mailbox/new/a.com/"', $out);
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
