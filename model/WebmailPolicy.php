<?php

/**
 * mARTdesign: webmail permissions, configured per mailbox in the admin area and obeyed by
 * the webmail (Roundcube fork, plugin politicas_webmail).
 *
 * Stored in the webmail_policy table (upgrade_1856), one row per configured key:
 *   scope   'mailbox' (today) or 'domain' (reserved for per-domain defaults)
 *   target  the mailbox address, in lower case (or, later, the domain)
 *   domain  the domain of the target, so that deleting a domain removes its rows
 *   name    the key, from CATALOG below
 *   value   text; its meaning depends on the key
 * No row means the catalog default, which is today's behaviour (everything allowed), so
 * nothing changes for a mailbox until an admin configures it.
 *
 * Writing is careful because several screens save a mailbox with the values they have just
 * read (batch password change, password recovery, any edit): saveFromForm() reads the table
 * again and writes only the keys whose value really changes, in one transaction, and writes
 * nothing when that read fails. The form also carries a fingerprint of what it showed
 * (MailboxHandler field webmail_policy_read): if the table changed after the form was opened
 * (another admin), a form whose webmail fields were not touched writes nothing, and one whose
 * fields were changed is refused (WebmailPolicyConflict). A wrong or old read can therefore
 * never remove a block silently.
 *
 * The keys and what the webmail does with each one are listed in DOCUMENTS/WEBMAIL_POLICY.md.
 * New resources become new keys here (and a field in MailboxHandler), without a new migration.
 */
class WebmailPolicyConflict extends \RuntimeException
{
}

class WebmailPolicy
{
    public const TABLE = 'webmail_policy';
    public const SCOPE_MAILBOX = 'mailbox';

    /** at most this many allowed domains per mailbox */
    public const MAX_DOMAINS = 50;

    /**
     * name => form field in MailboxHandler, default (no row) and the value the webmail must
     * assume when it cannot read the table ("safe").
     */
    public const CATALOG = [
        // automatic copies of whole messages to outside the mailbox domain: Sieve redirect and
        // "send a copy", the identity Bcc, Reply-To and "resend" (bounce)
        'forward.external' => [
            'field' => 'webmail_forward_external',
            'default' => 'allow',
            'safe' => 'block',
        ],
        // extra domains allowed when forward.external is not 'allow' (the mailbox domain always
        // is); exact domains, without subdomains
        'forward.allowed_domains' => [
            'field' => 'webmail_forward_allowed_domains',
            'default' => '',
            'safe' => '',
        ],
    ];

    /**
     * How the mailbox form shows the permissions (templates/permissoes_webmail.tpl): one tab per
     * group and, in each group, one item per resource. An item is a switch that shows the resource
     * ("on" = allowed) and, when the resource has settings, a gear that opens them in a dialog.
     *
     * 'switch' is the form field of the switch; 'on' and 'off' are the values it posts. The field
     * keeps its own meaning (webmail_forward_external = 1 blocks), so the command line, the tests
     * and a form opened before an update all agree; only the screen shows it the other way round.
     * 'settings' is the form field opened by the gear (optional). The other entries are $PALANG
     * keys. A new resource: a catalog key above, its form field(s) in MailboxHandler and an item
     * here, in an existing group or in a new one (a new tab).
     */
    public const FORM_GROUPS = [
        'forward' => [
            'label' => 'pWebmail_group_forward',
            'items' => [
                [
                    'switch' => 'webmail_forward_external',
                    'on' => '0',
                    'off' => '1',
                    'label' => 'pWebmail_forward_external_switch',
                    'desc' => 'pWebmail_forward_external_switch_desc',
                    // shown in the item itself, never only in the dialog: what the switch does not undo
                    'existing' => 'pWebmail_forward_existing',
                    'settings' => 'webmail_forward_allowed_domains',
                    'settings_button' => 'pWebmail_forward_settings_button',
                    'settings_title' => 'pWebmail_forward_allowed_domains_title',
                    'settings_desc' => 'pWebmail_forward_allowed_domains_dialog_desc',
                    'settings_hint' => 'pWebmail_forward_allowed_domains_hint',
                    'limits_title' => 'pWebmail_forward_limits_title',
                    'limits' => 'pWebmail_forward_limits',
                    'summary_on' => 'pWebmail_forward_summary_on',
                    'summary_list' => 'pWebmail_forward_summary_list',
                    'summary_empty' => 'pWebmail_forward_summary_empty',
                    'summary_more' => 'pWebmail_forward_summary_more',
                ],
            ],
        ],
    ];

    /** entries of a FORM_GROUPS item that are form values or field names, not $PALANG keys */
    private const FORM_ITEM_RAW = ['switch', 'on', 'off', 'settings'];

    /** entries a FORM_GROUPS item may leave out */
    private const FORM_ITEM_OPTIONAL = [
        'desc', 'existing', 'limits_title', 'limits', 'settings', 'settings_button', 'settings_title',
        'settings_desc', 'settings_hint', 'summary_on', 'summary_list', 'summary_empty', 'summary_more',
    ];

    /**
     * The groups of FORM_GROUPS whose switch field the form shows and lets edit, with the texts
     * already translated. A settings field the form does not show is dropped from its item.
     *
     * @param array<string, array> $struct the form fields (PFAHandler::getStruct())
     * @return list<array{id: string, label: string, items: list<array<string, string>>}>
     */
    public static function formGroups(array $struct): array
    {
        $shown = function (string $field) use ($struct): bool {
            return $field !== '' && !empty($struct[$field]['display_in_form']) && !empty($struct[$field]['editable']);
        };
        $groups = [];
        foreach (self::FORM_GROUPS as $id => $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (!$shown($item['switch'])) {
                    continue;
                }
                # the template reads every entry: an item without one of them gets an empty text
                $out = array_fill_keys(self::FORM_ITEM_OPTIONAL, '');
                foreach ($item as $k => $v) {
                    $out[$k] = in_array($k, self::FORM_ITEM_RAW, true) ? (string) $v : Config::lang($v);
                }
                if (!$shown($out['settings'] ?? '')) {
                    $out['settings'] = '';
                }
                $items[] = $out;
            }
            if (count($items) > 0) {
                $groups[] = ['id' => (string) $id, 'label' => Config::lang($group['label']), 'items' => $items];
            }
        }
        return $groups;
    }

    /**
     * The form fields shown by the permissions block (so that the generic form leaves them out).
     *
     * @param list<array{items: list<array<string, string>>}> $groups from formGroups()
     * @return array<string, int> field => 1
     */
    public static function formFieldKeys(array $groups): array
    {
        $keys = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $keys[$item['switch']] = 1;
                if ($item['settings'] !== '') {
                    $keys[$item['settings']] = 1;
                }
            }
        }
        return $keys;
    }

    /** @var bool whether the last read of the table worked (see formValuesFor()) */
    public static $lastReadOk = true;

    /**
     * Whether a domain name is acceptable in the allowed list: ASCII (punycode) labels of lower
     * case letters, digits and hyphens, at least two labels, the last one with a letter.
     */
    public static function isValidDomain(string $domain): bool
    {
        if ($domain === '' || strlen($domain) > 253) {
            return false;
        }
        if (!preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain)) {
            return false;
        }
        $labels = explode('.', $domain);
        return (bool) preg_match('/[a-z]/', (string) end($labels));
    }

    /**
     * Normalise a list of domains (array of lines, or one string): split on new lines, commas,
     * semicolons and spaces; trimmed, lower case, a leading "@" and a trailing "." removed,
     * international names converted to ASCII (punycode), empty and repeated items dropped.
     *
     * @param array|string $list
     * @return array{ok: string[], invalid: string[], too_many: bool}
     */
    public static function normalizeDomains($list): array
    {
        $items = [];
        foreach ((array) $list as $line) {
            $split = preg_split('/[\s,;]+/u', (string) $line);
            if ($split === false) {
                $split = [(string) $line]; # invalid UTF-8: kept whole, so that it shows as invalid
            }
            foreach ($split as $item) {
                $items[] = $item;
            }
        }

        $ok = [];
        $invalid = [];
        foreach ($items as $item) {
            $d = rtrim(ltrim(trim($item), '@'), '.');
            if ($d === '') {
                continue;
            }
            $d = mb_strtolower($d, 'UTF-8');
            if (preg_match('/[^\x20-\x7e]/', $d)) {
                $ascii = (function_exists('idn_to_ascii') && mb_check_encoding($d, 'UTF-8'))
                    ? idn_to_ascii($d, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
                $d = is_string($ascii) ? strtolower($ascii) : '';
            }
            if (!self::isValidDomain($d)) {
                $invalid[] = trim($item);
                continue;
            }
            if (!in_array($d, $ok, true)) {
                $ok[] = $d;
            }
        }
        return ['ok' => $ok, 'invalid' => $invalid, 'too_many' => count($ok) > self::MAX_DOMAINS];
    }

    /**
     * Read the stored keys of the given mailboxes (matched without regard to case).
     *
     * @param string[] $usernames
     * @return array{ok: bool, values: array<string, array<string, string>>} values: username => name => value
     */
    public static function read(array $usernames): array
    {
        $values = [];
        if (count($usernames) === 0) {
            return ['ok' => true, 'values' => $values];
        }
        $byLower = [];
        foreach ($usernames as $u) {
            $values[$u] = [];
            $byLower[strtolower($u)][] = $u;
        }

        try {
            $rows = db_query_all(
                "SELECT target, name, value FROM " . table_by_key(self::TABLE)
                . " WHERE scope = '" . self::SCOPE_MAILBOX . "' AND " . db_in_clause('target', array_keys($byLower))
            );
        } catch (\Throwable $e) {
            error_log('WebmailPolicy::read(): ' . $e->getMessage());
            return ['ok' => false, 'values' => $values];
        }

        foreach ($rows as $row) {
            foreach ($byLower[strtolower((string) $row['target'])] ?? [] as $u) {
                if (isset(self::CATALOG[$row['name']])) {
                    $values[$u][$row['name']] = (string) $row['value'];
                }
            }
        }
        return ['ok' => true, 'values' => $values];
    }

    /**
     * The stored values as the panel compares them: 'forward.external' is 'allow' or 'block'
     * (anything but 'allow' counts as 'block', as in the webmail), 'forward.allowed_domains' the
     * normalised list (ASCII), one per line.
     *
     * @param array<string, string> $stored name => value, as read; missing names take the default
     * @return array{forward.external: string, forward.allowed_domains: string}
     */
    public static function canonical(array $stored): array
    {
        $external = $stored['forward.external'] ?? self::CATALOG['forward.external']['default'];
        return [
            'forward.external' => ($external === 'allow') ? 'allow' : 'block',
            'forward.allowed_domains' => implode("\n", self::normalizeDomains($stored['forward.allowed_domains'] ?? '')['ok']),
        ];
    }

    /** A short fingerprint of canonical() values, carried by the form (see saveFromForm()). */
    public static function fingerprint(array $canonical): string
    {
        return substr(sha1(json_encode([$canonical['forward.external'], $canonical['forward.allowed_domains']])), 0, 16);
    }

    /**
     * Form values for the given mailboxes, ready for MailboxHandler::read_from_db_postprocess():
     * [username => ['webmail_forward_external' => 0|1, 'webmail_forward_allowed_domains' => string[],
     *               'webmail_policy_read' => 'ok:<fingerprint>' | 'erro']]
     * Any stored value other than 'allow' shows as blocked, as the webmail treats it; international
     * domains are shown in Unicode (stored in ASCII). A read error sets self::$lastReadOk to false
     * and returns the defaults with the marker 'erro' (the caller warns).
     *
     * @param string[] $usernames
     */
    public static function formValuesFor(array $usernames): array
    {
        $read = self::read($usernames);
        self::$lastReadOk = $read['ok'];

        $out = [];
        foreach ($read['values'] as $u => $stored) {
            $canonical = self::canonical($stored);
            $shown = [];
            foreach (array_filter(explode("\n", $canonical['forward.allowed_domains'])) as $d) {
                $utf8 = (function_exists('idn_to_utf8') && strpos($d, 'xn--') !== false)
                    ? idn_to_utf8($d, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
                $shown[] = is_string($utf8) && $utf8 !== '' ? $utf8 : $d;
            }
            $out[$u] = [
                'webmail_forward_external' => ($canonical['forward.external'] === 'block') ? 1 : 0,
                'webmail_forward_allowed_domains' => $shown,
                'webmail_policy_read' => $read['ok'] ? 'ok:' . self::fingerprint($canonical) : 'erro',
            ];
        }
        return $out;
    }

    /**
     * Save the keys whose form fields are present in $values, writing only those whose value
     * differs from what is stored now (read again here). Fields that are absent (the "active"
     * toggle, a password change) are not touched. A value equal to the default removes the row.
     *
     * $shownFingerprint (from the form marker) is the fingerprint of what the form showed. If the
     * stored values changed since then: when the form values are still the ones shown (the
     * webmail fields were not touched), nothing is written; otherwise WebmailPolicyConflict is
     * thrown and nothing is written. Null (no marker: command line with parameters, a new
     * mailbox) skips this check.
     *
     * @return array<string, string> the keys written (name => new stored value); empty if nothing changed
     * @throws WebmailPolicyConflict when the stored values changed after the form was opened
     * @throws \Throwable when the current values cannot be read (nothing is written) or a write fails
     *                    (the transaction is rolled back)
     */
    public static function saveFromForm(string $username, string $domain, array $values, ?string $shownFingerprint = null): array
    {
        $wanted = [];
        if (array_key_exists('webmail_forward_external', $values)) {
            $wanted['forward.external'] = ((int) $values['webmail_forward_external'] === 1) ? 'block' : 'allow';
        }
        if (array_key_exists('webmail_forward_allowed_domains', $values)) {
            $wanted['forward.allowed_domains'] = implode("\n", self::normalizeDomains($values['webmail_forward_allowed_domains'])['ok']);
        }
        if (count($wanted) === 0) {
            return [];
        }

        $username = strtolower($username);
        $read = self::read([$username]);
        if (!$read['ok']) {
            throw new \RuntimeException('cannot read the current webmail permissions; nothing was written');
        }
        $current = self::canonical($read['values'][$username]);

        if ($shownFingerprint !== null && self::fingerprint($current) !== $shownFingerprint) {
            # the stored values changed after the form was opened (another admin)
            if (count($wanted) === 2 && self::fingerprint($wanted) === $shownFingerprint) {
                return []; # the webmail fields were not touched: keep what is stored now
            }
            throw new WebmailPolicyConflict('the webmail permissions changed after the form was opened; nothing was written');
        }

        $changes = [];
        foreach ($wanted as $name => $value) {
            if ($value !== $current[$name]) {
                $changes[$name] = $value;
            }
        }
        if (count($changes) === 0) {
            return [];
        }

        $table = table_by_key(self::TABLE);
        $link = db_connect();
        $link->beginTransaction();
        try {
            foreach ($changes as $name => $value) {
                db_execute(
                    "DELETE FROM $table WHERE scope = ? AND target = ? AND name = ?",
                    [self::SCOPE_MAILBOX, $username, $name],
                    true
                );
                if ($value !== self::CATALOG[$name]['default']) {
                    db_insert(self::TABLE, [
                        'scope' => self::SCOPE_MAILBOX,
                        'target' => $username,
                        'domain' => strtolower($domain),
                        'name' => $name,
                        'value' => $value,
                    ], ['created', 'modified'], true);
                }
            }
            $link->commit();
        } catch (\Throwable $e) {
            $link->rollBack();
            throw $e;
        }
        return $changes;
    }

    /**
     * Remove every row of a mailbox (called when the mailbox is deleted).
     * @throws \Throwable on a database error
     */
    public static function deleteMailbox(string $username): void
    {
        db_execute("DELETE FROM " . table_by_key(self::TABLE) . " WHERE scope = ? AND target = ?", [self::SCOPE_MAILBOX, strtolower($username)], true);
    }

    /**
     * Remove every row of a domain and of its mailboxes (called when the domain is deleted).
     * @throws \Throwable on a database error
     */
    public static function deleteDomain(string $domain): void
    {
        db_execute("DELETE FROM " . table_by_key(self::TABLE) . " WHERE domain = ?", [strtolower($domain)], true);
    }

    /**
     * One line for the panel log, for people: "<mailbox>: bloqueio: sim; exceções: a.com.br, b.com.br"
     * (the panel is used in Portuguese; the log column may be latin1, which holds these letters).
     *
     * @param array<string, string> $changes
     */
    public static function logLine(string $username, array $changes): string
    {
        $parts = [];
        foreach ($changes as $name => $value) {
            if ($name === 'forward.external') {
                $parts[] = 'bloqueio: ' . ($value === 'allow' ? 'não' : 'sim');
            } elseif ($name === 'forward.allowed_domains') {
                $parts[] = 'exceções: ' . ($value === '' ? 'nenhuma' : str_replace("\n", ', ', $value));
            } else {
                $parts[] = $name . ': ' . $value;
            }
        }
        return strtolower($username) . ': ' . implode('; ', $parts);
    }
}
