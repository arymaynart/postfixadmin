<?php

/**
 * mARTdesign: account migrations by IMAP (screen public/migracoes.php, table mailbox_migration, upgrade_1858).
 *
 * The panel only writes the request; the copy is made by the server job (root crontab, /opt/migracao-contas), which
 * reads the row, runs the Dovecot connector and updates the status. The secret of the source account (password, Gmail
 * app password or Microsoft refresh token) is encrypted here with the public key of $CONF['migration_public_key'];
 * only the job (root) has the private one, so neither the panel nor a copy of the database can read it back.
 *
 * Status: authorizing (Microsoft sign-in pending), waiting, copying, done, warnings, error, cancelled.
 */
class MailboxMigration
{
    public const TABLE = 'mailbox_migration';
    public const PROVIDERS = ['gmail', 'outlook', 'imap'];
    /** the job removes finished and cancelled rows after these days */
    public const KEEP_DAYS = 7;

    private const FIXED = [
        'gmail' => ['src_server' => 'imap.gmail.com', 'src_port' => 993, 'src_security' => 'ssl', 'auth' => 'password'],
        'outlook' => ['src_server' => 'outlook.office365.com', 'src_port' => 993, 'src_security' => 'ssl', 'auth' => 'xoauth2'],
    ];
    private const SCOPE = 'https://outlook.office.com/IMAP.AccessAsUser.All offline_access';
    private const DEVICE_GRANT = 'urn:ietf:params:oauth:grant-type:device_code';

    /** errors solved by correcting the registration; the others by trying again */
    private const FIXABLE = ['servidor', 'servidor_interno', 'sem_starttls', 'senha', 'senha_de_app', 'certificado', 'seguranca', 'porta', 'segredo', 'cadastro'];

    /** the public key is set: without it nothing can be saved */
    public static function ready(): bool
    {
        return trim(Config::read_string('migration_public_key')) !== '';
    }

    public static function microsoftReady(): bool
    {
        return trim(Config::read_string('migration_microsoft_client_id')) !== '';
    }

    /** a $PALANG text with its values (Config::lang_f() takes only one) */
    public static function text(string $key, string ...$values): string
    {
        return vsprintf(Config::lang($key), $values);
    }

    /** RSA-OAEP in 400-byte pieces (4096-bit key), base64, joined by ':' (the job reads the same format) */
    public static function encrypt(string $secret): string
    {
        $key = openssl_pkey_get_public(Config::read_string('migration_public_key'));
        if ($key === false || $secret === '') {
            throw new RuntimeException('migration_public_key is missing or invalid');
        }
        $parts = [];
        foreach (str_split($secret, 400) as $piece) {
            if (!openssl_public_encrypt($piece, $out, $key, OPENSSL_PKCS1_OAEP_PADDING)) {
                throw new RuntimeException('could not encrypt the migration secret');
            }
            $parts[] = base64_encode($out);
        }
        return implode(':', $parts);
    }

    /**
     * Checks the form. $current = the row being edited (a blank password keeps the saved one).
     * @param array<string, mixed> $in
     * @param array<string, mixed>|null $current
     * @return array{values: array<string, mixed>, secret: string, errors: array<string, string>} errors: field => $PALANG key
     */
    public static function validate(array $in, ?array $current = null): array
    {
        $text = fn (string $k): string => trim(is_string($in[$k] ?? null) ? $in[$k] : '');
        $errors = [];
        $provider = $text('provider');
        if (!in_array($provider, self::PROVIDERS, true)) {
            $provider = 'imap';
        }
        $email = strtolower($text('src_email'));
        $values = ['provider' => $provider, 'src_email' => $email, 'username' => strtolower($text('username'))];
        if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['src_email'] = 'pMig_val_email';
        }
        if (isset(self::FIXED[$provider])) {
            $values += self::FIXED[$provider] + ['src_user' => $email];
        } else {
            $server = strtolower($text('src_server'));
            $port = $text('src_port');
            $security = $text('src_security') === 'starttls' ? 'starttls' : 'ssl';
            $user = $text('src_user') === '' ? $email : $text('src_user');
            $values += ['src_server' => $server, 'src_port' => (int) $port, 'src_security' => $security, 'auth' => 'password', 'src_user' => $user];
            if (strlen($server) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $server)) {
                $errors['src_server'] = 'pMig_val_servidor';
            } elseif (preg_match('/(^|\.)(gmail|googlemail)\.com$/', $server)) {
                $errors['provider'] = 'pMig_val_use_gmail';
            } elseif (preg_match('/(^|\.)(office365|outlook|hotmail|live)\.com$/', $server)) {
                $errors['provider'] = 'pMig_val_use_outlook';
            }
            if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
                $errors['src_port'] = 'pMig_val_porta';
            }
            if (strlen($user) > 255 || preg_match('/[\s#"%\x00-\x1f\x7f]/', $user)) {
                $errors['src_user'] = 'pMig_val_usuario';
            }
        }

        $secret = is_string($in['src_secret'] ?? null) ? $in['src_secret'] : '';
        if ($provider === 'outlook') {
            $secret = '';
            if (!self::microsoftReady()) {
                $errors['provider'] = 'pMig_val_sem_microsoft';
            }
        } else {
            if ($provider === 'gmail') {
                $secret = (string) preg_replace('/\s+/u', '', $secret); // Google shows it in groups of four
                if ($secret !== '' && !preg_match('/^[a-z]{16}$/i', $secret)) {
                    $errors['src_secret'] = 'pMig_val_senha_de_app';
                }
            }
            if (strlen($secret) > 1000 || preg_match('/[\r\n\x00]/', $secret)) {
                $errors['src_secret'] = 'pMig_val_senha_invalida';
            }
            // the saved password only goes on being used with the same account on the same server
            $same = $current !== null && ($current['src_secret'] ?? '') !== '' && $current['auth'] === 'password' && self::sameSource($current, $values);
            if ($secret === '' && !$same) {
                $errors['src_secret'] = 'pMig_val_senha';
            }
        }

        $row = $values['username'] === '' ? null
            : db_query_one('SELECT username, domain FROM ' . table_by_key('mailbox') . ' WHERE username = ?', [$values['username']]);
        if ($row === null) {
            $errors['username'] = $values['username'] === '' ? 'pMig_val_destino' : 'pMig_val_destino_nao_existe';
        } else {
            $values['username'] = (string) $row['username'];
            $values['domain'] = (string) $row['domain'];
            if ($values['username'] === $email) {
                $errors['username'] = 'pMig_val_destino_igual';
            } elseif (!isset($errors['src_email'])) {
                $other = db_query_one(
                    'SELECT id FROM ' . table_by_key(self::TABLE) . ' WHERE src_email = ? AND username = ? AND id <> ?',
                    [$email, $values['username'], (int) ($current['id'] ?? 0)]
                );
                if ($other !== null) {
                    $errors['username'] = 'pMig_val_repetida';
                }
            }
        }
        return ['values' => $values, 'secret' => $secret, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function sameSource(array $a, array $b): bool
    {
        foreach (['provider', 'src_server', 'src_user'] as $k) {
            if ((string) $a[$k] !== (string) $b[$k]) {
                return false;
            }
        }
        return true;
    }

    /**
     * Saves a checked form and returns the row id (0 = not saved: the job started this copy in the meantime).
     * The job remembers, by id, what already came from each source; so another source or destination is a new row.
     * @param array<string, mixed> $values
     * @param array<string, mixed>|null $current
     */
    public static function save(array $values, string $secret, ?array $current = null): int
    {
        $values['status'] = $values['auth'] === 'xoauth2' ? 'authorizing' : 'waiting';
        $values += ['error_code' => '', 'error_detail' => '', 'folder' => '', 'cancel_requested' => 0, 'tries' => 0, 'retry_at' => null, 'finished' => null];
        if ($secret !== '') {
            $values['src_secret'] = self::encrypt($secret);
        } elseif ($current !== null && $values['auth'] === 'password') {
            $values['src_secret'] = $current['src_secret'];
        } else {
            $values['src_secret'] = '';
        }
        $table = table_by_key(self::TABLE);
        if ($current !== null && self::sameSource($current, $values) && $current['username'] === $values['username']) {
            $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($values)));
            $n = db_execute(
                "UPDATE $table SET $set, modified = " . self::now() . " WHERE id = ? AND status IN ('waiting', 'error', 'authorizing')",
                [...array_values($values), (int) $current['id']],
                true
            );
            return $n === 1 ? (int) $current['id'] : 0;
        }
        if ($current !== null && !self::remove((int) $current['id'])) {
            return 0;
        }
        db_insert(self::TABLE, $values, ['created', 'modified'], true);
        $row = db_query_one("SELECT MAX(id) AS id FROM $table WHERE src_email = ? AND username = ?", [$values['src_email'], $values['username']]);
        return (int) ($row['id'] ?? 0);
    }

    private static function now(): string
    {
        return db_sqlite() ? "datetime('now')" : 'now()';
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return db_query_one('SELECT * FROM ' . table_by_key(self::TABLE) . ' WHERE id = ?', [$id]);
    }

    /** Cancels: a waiting copy at once, a running one when the job sees the request (a few seconds). */
    public static function cancel(int $id): bool
    {
        $table = table_by_key(self::TABLE);
        $now = self::now();
        return db_execute("UPDATE $table SET status = 'cancelled', tries = 0, retry_at = NULL, error_code = '', finished = $now, modified = $now WHERE id = ? AND status = 'waiting'", [$id]) === 1
            || db_execute("UPDATE $table SET cancel_requested = 1 WHERE id = ? AND status = 'copying' AND cancel_requested = 0", [$id]) === 1;
    }

    /** Back to the queue: the job brings only what is missing. */
    public static function again(int $id): bool
    {
        return db_execute(
            'UPDATE ' . table_by_key(self::TABLE) . " SET status = 'waiting', error_code = '', error_detail = '', tries = 0, retry_at = NULL, cancel_requested = 0, finished = NULL, modified = " . self::now()
            . " WHERE id = ? AND status IN ('done', 'warnings', 'cancelled', 'error') AND src_secret <> ''",
            [$id]
        ) === 1;
    }

    /** Takes it off the list, with the saved secret (never while it is copying). */
    public static function remove(int $id): bool
    {
        return db_execute('DELETE FROM ' . table_by_key(self::TABLE) . " WHERE id = ? AND status <> 'copying'", [$id]) === 1;
    }

    /** What the button of an error does: corrigir (registration), autorizar (Microsoft sign-in) or copiar (try again). */
    public static function errorAction(string $code, string $auth, string $provider): string
    {
        if ($provider !== 'imap' && in_array($code, ['servidor', 'servidor_interno', 'porta', 'seguranca', 'sem_starttls', 'certificado'], true)) {
            return 'copiar'; // the address is ours: there is no field to correct
        }
        if ($auth === 'xoauth2' && in_array($code, ['autorizacao', 'segredo'], true)) {
            return 'autorizar';
        }
        return in_array($code, self::FIXABLE, true) ? 'corrigir' : 'copiar';
    }

    /**
     * The rows as the list shows them (plain text: the template engine escapes on assign()).
     * @return list<array<string, mixed>>
     */
    public static function listing(): array
    {
        $rows = db_query_all('SELECT id, username, provider, src_email, src_server, src_port, auth, src_secret, status, error_code, error_detail, folder, msgs_done, msgs_total,'
            . ' skipped, skipped_count, cancel_requested, retry_at, modified, finished FROM ' . table_by_key(self::TABLE)
            . " ORDER BY CASE status WHEN 'copying' THEN 0 WHEN 'authorizing' THEN 1 WHEN 'waiting' THEN 2 WHEN 'error' THEN 3 ELSE 4 END, modified DESC, id DESC");
        return array_map([self::class, 'present'], $rows);
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    public static function present(array $r): array
    {
        $status = (string) $r['status'];
        $done = (int) $r['msgs_done'];
        $total = (int) $r['msgs_total'];
        $num = fn (int $n): string => number_format($n, 0, '', Config::lang('pMig_milhar'));
        $code = (string) $r['error_code'];
        $detail = (string) $r['error_detail'];
        $support = '';
        if ($status === 'error') {
            $support = self::errorText($code, $detail);
        } elseif ($status === 'authorizing') {
            $support = Config::lang('pMig_autorizando_apoio');
        } elseif ($status === 'waiting') {
            $support = $code === 'rede' && !empty($r['retry_at'])
                ? self::text('pMig_nova_tentativa', date('H:i', (int) strtotime((string) $r['retry_at'])))
                : Config::lang('pMig_aguardando_apoio');
        } elseif ($status === 'copying') {
            if ((int) $r['cancel_requested'] === 1) {
                $support = Config::lang('pMig_cancelando');
            } elseif ((string) $r['folder'] === '') {
                $support = Config::lang('pMig_lendo');
            } else {
                $support = self::text('pMig_pasta', self::folderName((string) $r['folder']));
            }
        } elseif (!empty($r['finished'])) {
            $support = self::text($status === 'cancelled' ? 'pMig_cancelada_apoio' : 'pMig_sai', date('d/m', (int) strtotime((string) $r['finished']) + self::KEEP_DAYS * 86400));
        }
        $skipped = [];
        foreach ((array) json_decode((string) $r['skipped'], true) as $s) {
            if (is_array($s)) {
                $skipped[] = ['pasta' => self::folderName((string) ($s['pasta'] ?? '')), 'assunto' => (string) ($s['assunto'] ?? ''), 'tamanho' => self::size((int) ($s['tamanho'] ?? 0))];
            }
        }
        $counted = $total > 0 && $status !== 'waiting' && $status !== 'authorizing';
        return [
            'id' => (int) $r['id'],
            'origem' => explode('@', (string) $r['src_email'], 2),
            'destino' => explode('@', (string) $r['username'], 2),
            'email' => (string) $r['src_email'],
            'servidor' => $r['provider'] === 'imap' ? $r['src_server'] . ':' . $r['src_port'] : Config::lang('pMig_tipo_' . $r['provider']),
            'status' => $status,
            'rotulo' => Config::lang("pMig_status_$status"),
            'apoio' => $support,
            'mensagens' => $counted ? self::text('pMig_de', $num($done), $num($total)) : '',
            'percentual' => $status === 'copying' && $total > 0 && (string) $r['folder'] !== '' ? min(100, intdiv($done * 100, $total)) : -1,
            'fora' => $skipped,
            'fora_total' => (int) $r['skipped_count'],
            'quando' => self::when((int) strtotime((string) $r['modified'])),
            'acao' => match (true) {
                $status === 'copying' => (int) $r['cancel_requested'] === 1 ? '' : 'cancelar',
                $status === 'waiting' => 'cancelar',
                $status === 'authorizing' => 'autorizar',
                $status === 'error' => self::errorAction($code, (string) $r['auth'], (string) $r['provider']),
                (string) $r['src_secret'] === '' => '',
                default => 'copiar',
            },
            'erro' => $status === 'error',
            'editar' => in_array($status, ['waiting', 'authorizing', 'error'], true),
            'remover' => $status !== 'copying',
        ];
    }

    private static function errorText(string $code, string $detail): string
    {
        if ($code === 'cota') {
            $d = json_decode($detail, true);
            if (is_array($d) && isset($d['origem'], $d['livre'])) {
                return self::text('pMig_erro_cota', self::size((int) $d['origem']), self::size((int) $d['livre']));
            }
        }
        $text = Config::lang("pMig_erro_$code");
        if ($text === '' || $code === 'cota') {
            $text = Config::lang('pMig_erro_interno');
        }
        // the technical answer only where the text alone does not say what to do
        return in_array($code, ['origem', 'gravar', 'microsoft'], true) && $detail !== '' ? $text . ' ' . self::text('pMig_detalhe', $detail) : $text;
    }

    /** the system folders by the name the webmail shows; the others as they are */
    private static function folderName(string $folder): string
    {
        $name = in_array($folder, ['INBOX', 'Sent', 'Drafts', 'Trash', 'Junk', 'Archive'], true) ? Config::lang("pMig_pasta_$folder") : '';
        return $name === '' ? $folder : $name;
    }

    public static function size(int $bytes): string
    {
        foreach (['GB' => 1073741824, 'MB' => 1048576] as $unit => $div) {
            if ($bytes >= $div) {
                return number_format($bytes / $div, $bytes / $div < 100 ? 1 : 0, Config::lang('pMig_decimal'), Config::lang('pMig_milhar')) . ' ' . $unit;
            }
        }
        return max(0, (int) ceil($bytes / 1024)) . ' KB';
    }

    private static function when(int $time): string
    {
        $days = (int) round((strtotime('today') - strtotime('today', $time)) / 86400);
        $day = $days === 0 ? Config::lang('pMig_hoje') : ($days === 1 ? Config::lang('pMig_ontem') : date('d/m', $time));
        return $day . ', ' . date('H:i', $time);
    }

    // --- Microsoft sign-in (OAuth 2.0 device code: the client types a code on Microsoft's page; no password passes here) ---

    /**
     * Asks Microsoft for a code. @return array{device_code: string, user_code: string, uri: string, expires: int, interval: int}|null
     */
    public static function deviceCode(): ?array
    {
        [$status, $j] = self::post('devicecode', ['client_id' => Config::read_string('migration_microsoft_client_id'), 'scope' => self::SCOPE]);
        $uri = (string) ($j['verification_uri'] ?? '');
        if ($status !== 200 || empty($j['device_code']) || empty($j['user_code']) || !preg_match('#^https://([a-z0-9-]+\.)*(microsoft|microsoftonline|live)\.com(/|$)#', $uri)) {
            error_log("MailboxMigration::deviceCode(): HTTP $status " . (string) ($j['error'] ?? ''));
            return null;
        }
        return ['device_code' => (string) $j['device_code'], 'user_code' => (string) $j['user_code'], 'uri' => $uri,
            'expires' => time() + (int) ($j['expires_in'] ?? 900), 'interval' => max(5, (int) ($j['interval'] ?? 5))];
    }

    /**
     * Has the client typed the code? On yes, saves the refresh token (encrypted) and puts the row in the queue.
     * @return string ok, pendente, expirou, recusada or erro
     */
    public static function deviceCheck(int $id, string $deviceCode): string
    {
        [$status, $j] = self::post('token', ['client_id' => Config::read_string('migration_microsoft_client_id'), 'grant_type' => self::DEVICE_GRANT, 'device_code' => $deviceCode]);
        if ($status === 200 && !empty($j['refresh_token'])) {
            $n = db_execute(
                'UPDATE ' . table_by_key(self::TABLE) . " SET src_secret = ?, status = 'waiting', error_code = '', error_detail = '', tries = 0, retry_at = NULL, finished = NULL, modified = " . self::now()
                . " WHERE id = ? AND auth = 'xoauth2' AND status IN ('authorizing', 'error')",
                [self::encrypt((string) $j['refresh_token']), $id]
            );
            return $n === 1 ? 'ok' : 'erro';
        }
        $error = (string) ($j['error'] ?? '');
        if ($status === 0 || $status >= 500 || in_array($error, ['authorization_pending', 'slow_down'], true)) {
            return 'pendente';
        }
        error_log("MailboxMigration::deviceCheck($id): HTTP $status $error");
        return match ($error) {
            'expired_token', 'bad_verification_code', 'invalid_grant' => 'expirou',
            'authorization_declined', 'access_denied' => 'recusada',
            default => 'erro',
        };
    }

    /**
     * @param array<string, string> $data
     * @return array{0: int, 1: array<string, mixed>}
     */
    private static function post(string $what, array $data): array
    {
        $base = Config::read_string('migration_microsoft_url') ?: 'https://login.microsoftonline.com/common/oauth2/v2.0';
        $ch = curl_init("$base/$what");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $j = is_string($body) ? json_decode($body, true) : null;
        return [$status, is_array($j) ? $j : []];
    }
}
