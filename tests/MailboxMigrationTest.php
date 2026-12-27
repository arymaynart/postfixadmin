<?php

require_once __DIR__ . '/../model/MailboxMigration.php';

/** mARTdesign: account migrations by IMAP (model/MailboxMigration.php) */
class MailboxMigrationTest extends \PHPUnit\Framework\TestCase
{
    private \OpenSSLAsymmetricKey $key;

    public function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->key = $key;
        Config::write('migration_public_key', openssl_pkey_get_details($key)['key']);
        Config::write('migration_microsoft_client_id', 'id');
        db_execute('DELETE FROM mailbox_migration');
        db_execute("DELETE FROM mailbox WHERE domain = 'mig.test'");
        db_execute("DELETE FROM domain WHERE domain = 'mig.test'");
        db_insert('domain', ['domain' => 'mig.test', 'description' => '', 'transport' => 'virtual']);
        foreach (['a', 'b'] as $n) {
            db_insert('mailbox', ['username' => "$n@mig.test", 'password' => 'x', 'name' => '', 'maildir' => '', 'local_part' => $n, 'domain' => 'mig.test']);
        }
    }

    public function tearDown(): void
    {
        db_execute('DELETE FROM mailbox_migration');
        db_execute("DELETE FROM mailbox WHERE domain = 'mig.test'");
        db_execute("DELETE FROM domain WHERE domain = 'mig.test'");
    }

    private function open(string $t): string
    {
        $out = '';
        foreach (explode(':', $t) as $p) {
            $this->assertTrue(openssl_private_decrypt((string) base64_decode($p), $d, $this->key, OPENSSL_PKCS1_OAEP_PADDING));
            $out .= $d;
        }
        return $out;
    }

    /** @param array<string, mixed> $x */
    private function in(array $x = []): array
    {
        return $x + ['provider' => 'imap', 'src_email' => 'X@old.test', 'src_server' => 'imap.old.test', 'src_port' => '993', 'src_security' => 'ssl', 'src_user' => '', 'src_secret' => ' se nha%"', 'username' => 'a@mig.test'];
    }

    private function add(array $x = []): int
    {
        $r = MailboxMigration::validate($this->in($x));
        $this->assertSame([], $r['errors']);
        return MailboxMigration::save($r['values'], $r['secret']);
    }

    public function testCommonServer(): void
    {
        $row = MailboxMigration::find($this->add());
        $this->assertSame(['x@old.test', 'x@old.test', 'waiting', 'password', 'mig.test'], [$row['src_email'], $row['src_user'], $row['status'], $row['auth'], $row['domain']]);
        $this->assertSame(' se nha%"', $this->open($row['src_secret']));
        $long = str_repeat('token-', 500);
        $this->assertSame($long, $this->open(MailboxMigration::encrypt($long)));
    }

    public function testFormErrors(): void
    {
        $bad = fn (array $x) => array_keys(MailboxMigration::validate($this->in($x))['errors']);
        $this->assertSame(['src_email'], $bad(['src_email' => 'x']));
        foreach (['imap.provedor', 'localhost', '10.0.0.1', 'a b.com', 'imap.x.com/..', ''] as $s) {
            $this->assertSame($s === 'imap.provedor' ? [] : ['src_server'], $bad(['src_server' => $s]), $s);
        }
        $this->assertSame(['provider'], $bad(['src_server' => 'imap.gmail.com']));
        $this->assertSame(['provider'], $bad(['src_server' => 'outlook.office365.com']));
        $this->assertSame(['src_port'], $bad(['src_port' => '99999']));
        $this->assertSame(['src_user'], $bad(['src_user' => 'a #b']));
        $this->assertSame(['src_secret'], $bad(['src_secret' => '']));
        $this->assertSame(['src_secret'], $bad(['src_secret' => "a\nb"]));
        $this->assertSame(['username'], $bad(['username' => 'nobody@mig.test']));
        $this->assertSame(['username'], $bad(['src_email' => 'a@mig.test']));
        $this->assertSame(['src_email', 'src_server', 'src_port', 'src_secret', 'username'], array_keys(MailboxMigration::validate(['src_email' => ['x']])['errors']));
        $this->add();
        $this->assertSame(['username'], $bad([]));
    }

    public function testGmailAndOutlook(): void
    {
        $row = MailboxMigration::find($this->add(['provider' => 'gmail', 'src_server' => 'evil.test', 'src_secret' => 'abcd efgh ijkl mnop']));
        $this->assertSame(['imap.gmail.com', 'abcdefghijklmnop'], [$row['src_server'], $this->open($row['src_secret'])]);
        $this->assertSame(['src_secret' => 'pMig_val_senha_de_app'], MailboxMigration::validate($this->in(['provider' => 'gmail', 'username' => 'b@mig.test']))['errors']);
        $id = $this->add(['provider' => 'outlook', 'username' => 'b@mig.test']);
        $row = MailboxMigration::find($id);
        $this->assertSame(['authorizing', 'xoauth2', '', 'outlook.office365.com'], [$row['status'], $row['auth'], $row['src_secret'], $row['src_server']]);
        $this->assertFalse(MailboxMigration::again($id));
        Config::write('migration_microsoft_client_id', '');
        $this->assertSame(['provider' => 'pMig_val_sem_microsoft'], MailboxMigration::validate($this->in(['provider' => 'outlook', 'src_email' => 'y@old.test']))['errors']);
    }

    public function testEditKeepsThePasswordOnlyForTheSameSource(): void
    {
        $id = $this->add();
        $row = MailboxMigration::find($id);
        $r = MailboxMigration::validate($this->in(['src_secret' => '', 'src_port' => '143', 'src_security' => 'starttls']), $row);
        $this->assertSame([], $r['errors']);
        $this->assertSame($id, MailboxMigration::save($r['values'], $r['secret'], $row));
        $this->assertSame($row['src_secret'], MailboxMigration::find($id)['src_secret']);
        // the saved password is not sent to another server
        $this->assertSame(['src_secret' => 'pMig_val_senha'], MailboxMigration::validate($this->in(['src_secret' => '', 'src_server' => 'imap.other.test']), $row)['errors']);
        // another destination = another row, so the job does not think that everything already came
        $r = MailboxMigration::validate($this->in(['src_secret' => '', 'username' => 'b@mig.test']), $row);
        $new = MailboxMigration::save($r['values'], $r['secret'], $row);
        $this->assertGreaterThan(0, $new);
        $this->assertNotSame($id, $new);
        $this->assertNull(MailboxMigration::find($id));
        // the job started in the meantime
        db_execute("UPDATE mailbox_migration SET status = 'copying'");
        $this->assertSame(0, MailboxMigration::save($r['values'], 'x', MailboxMigration::find($new)));
    }

    public function testActions(): void
    {
        $id = $this->add();
        $st = fn () => MailboxMigration::find($id)['status'];
        $this->assertFalse(MailboxMigration::again($id));
        $this->assertTrue(MailboxMigration::cancel($id));
        $this->assertSame('cancelled', $st());
        $this->assertTrue(MailboxMigration::again($id));
        $this->assertSame('waiting', $st());
        db_execute("UPDATE mailbox_migration SET status = 'copying'");
        $this->assertTrue(MailboxMigration::cancel($id));
        $this->assertFalse(MailboxMigration::cancel($id));
        $this->assertSame('copying', $st()); // the job is the one that stops
        $this->assertFalse(MailboxMigration::remove($id));
        db_execute("UPDATE mailbox_migration SET status = 'error'");
        $this->assertTrue(MailboxMigration::again($id));
        $this->assertSame(0, (int) MailboxMigration::find($id)['cancel_requested']);
        $this->assertTrue(MailboxMigration::remove($id));
    }

    public function testEveryErrorOfTheJobHasAText(): void
    {
        foreach (['servidor', 'servidor_interno', 'sem_starttls', 'senha', 'senha_de_app', 'imap_desligado', 'autorizacao', 'certificado', 'seguranca', 'porta', 'rede', 'origem', 'destino', 'gravar', 'cota', 'segredo', 'cadastro', 'microsoft', 'interno'] as $c) {
            $this->assertNotSame('', Config::lang("pMig_erro_$c"), $c);
        }
        $id = $this->add();
        db_execute("UPDATE mailbox_migration SET status = 'error', error_code = 'cota', error_detail = '{\"origem\": 13314398617, \"livre\": 1048576}'");
        $l = MailboxMigration::listing()[0];
        $this->assertStringContainsString('12.4 GB', $l['apoio']);
        $this->assertSame('copiar', $l['acao']);
        $this->assertSame($id, $l['id']);
    }
}
