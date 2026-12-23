<?php

/**
 * mARTdesign: the redirects and forwards of each mailbox, from the two places that make them.
 *
 * - The panel: the mailbox's own alias (alias.goto). The panel makes this one work: Postfix
 *   applies it on arrival (virtual_alias_maps), before the mailbox. Without the mailbox in goto
 *   ("redirecionamento"), the message never reaches the mailbox, so no webmail filter runs.
 * - The webmail: Sieve rules of the mailbox's active script (filters, the "Encaminhar" screen and
 *   the out-of-office reply that forwards). They run after delivery. The panel only shows them:
 *   the Roundcube fork (plugin redirecionamentos_painel) writes one row per destination in the
 *   mailbox_redirect table (upgrade_1857) every time the mailbox's filters change.
 *
 * Words on the screen (Ary, 22/12/2026): "encaminhamento" = the message stays in the mailbox and
 * also goes to the destination; "redirecionamento" = it goes only to the destination.
 *
 * The lock (approved by Ary on 22/12/2026): a panel redirect without a copy never lives with an
 * active webmail redirect or forward, in either direction, because it would silence the webmail
 * rule. The panel side is lockReason() (called by AliasHandler); the webmail side is in the
 * Roundcube fork (plugin politicas_webmail). Nothing already saved is undone.
 */
class MailboxRedirect
{
    public const TABLE = 'mailbox_redirect';

    /** where a webmail row comes from */
    public const ORIGENS = ['filtro', 'encaminhar', 'resposta'];

    /** redireciona = only the destination gets it; copia = it also stays in the mailbox */
    public const MODOS = ['redireciona', 'copia'];

    /** values of the e-mail list selector (templates/list-virtual.tpl) */
    public const FILTROS = ['todos', 'painel', 'webmail', 'sem'];

    /**
     * The webmail rows of a domain's mailboxes, by mailbox (lower case), in the webmail's order.
     * @return array{ok: bool, rows: array<string, list<array<string, mixed>>>}
     */
    public static function readDomain(string $domain): array
    {
        try {
            $rows = db_query_all(
                "SELECT username, origem, filtro, destino, modo, ligado, posicao FROM " . table_by_key(self::TABLE)
                . " WHERE domain = ? ORDER BY username, posicao, id",
                [strtolower($domain)]
            );
        } catch (\Throwable $e) {
            error_log('MailboxRedirect::readDomain(): ' . $e->getMessage());
            return ['ok' => false, 'rows' => []];
        }
        $byMailbox = [];
        foreach ($rows as $row) {
            $byMailbox[strtolower((string) $row['username'])][] = self::cleanRow($row);
        }
        return ['ok' => true, 'rows' => $byMailbox];
    }

    /**
     * The active webmail rows of one mailbox (the lock reads them on every save).
     * @return list<array<string, mixed>>
     * @throws \Throwable on a database error
     */
    public static function activeFor(string $username): array
    {
        $rows = db_query_all(
            "SELECT username, origem, filtro, destino, modo, ligado, posicao FROM " . table_by_key(self::TABLE)
            . " WHERE username = ? ORDER BY posicao, id",
            [strtolower($username)]
        );
        $active = [];
        foreach ($rows as $row) {
            $row = self::cleanRow($row);
            if ($row['ligado']) {
                $active[] = $row;
            }
        }
        return $active;
    }

    /**
     * The panel side of the lock: why this mailbox's alias may not become a redirect without a
     * copy, or '' when it may. Only the change INTO "redirect without copy" is checked: a redirect
     * that already existed keeps working and can be edited (nothing already saved is undone).
     * When the webmail rows cannot be read, the answer is a refusal (a lock that fails open is no
     * lock).
     */
    public static function lockReason(string $username, bool $wasRedirectOnly, bool $willBeRedirectOnly): string
    {
        if (!$willBeRedirectOnly || $wasRedirectOnly) {
            return '';
        }
        try {
            $active = self::activeFor($username);
        } catch (\Throwable $e) {
            error_log('MailboxRedirect::lockReason(): ' . $e->getMessage());
            return Config::lang('pRedir_trava_erro');
        }
        if (count($active) == 0) {
            return '';
        }
        return Config::lang_f('pRedir_trava_painel', self::describe($active));
    }

    /**
     * "filtro "Notas fiscais" para a@b.com.br; tela Encaminhar para c@d.com.br" (for messages).
     * @param list<array<string, mixed>> $rows
     */
    public static function describe(array $rows): string
    {
        $parts = [];
        foreach ($rows as $row) {
            if ($row['origem'] === 'encaminhar') {
                $parts[] = sprintf(Config::lang('pRedir_desc_encaminhar'), $row['destino']);
            } elseif ($row['origem'] === 'resposta') {
                $parts[] = sprintf(Config::lang('pRedir_desc_resposta'), $row['destino']);
            } else {
                $parts[] = sprintf(Config::lang('pRedir_desc_filtro'), self::filterName($row), $row['destino']);
            }
        }
        return implode('; ', array_unique($parts));
    }

    /**
     * The badges of one mailbox in the e-mail list: the panel's first (they make the forward
     * work), then the webmail's, in the webmail's order.
     *
     * @param list<string> $panelDestinations alias.goto without the mailbox and the vacation alias
     * @param bool $panelKeepsCopy the mailbox itself is in alias.goto
     * @param list<array<string, mixed>> $webmailRows rows of readDomain() for this mailbox
     * @return list<array{origem: string, tipo: string, nome: string, destino: string, ligado: bool}>
     */
    public static function badges(array $panelDestinations, bool $panelKeepsCopy, array $webmailRows): array
    {
        $badges = [];
        foreach ($panelDestinations as $destination) {
            $badges[] = [
                'origem' => 'painel',
                'tipo' => $panelKeepsCopy ? 'encaminhamento' : 'redirecionamento',
                'nome' => '',
                'destino' => (string) $destination,
                'ligado' => true,
            ];
        }
        foreach ($webmailRows as $row) {
            $nome = '';
            if ($row['origem'] === 'filtro') {
                $nome = self::filterName($row);
            } elseif ($row['origem'] === 'resposta') {
                $nome = Config::lang('pRedir_resposta');
            }
            $badges[] = [
                'origem' => 'webmail',
                'tipo' => $row['modo'] === 'copia' ? 'encaminhamento' : 'redirecionamento',
                'nome' => $nome,
                'destino' => $row['destino'],
                'ligado' => $row['ligado'],
            ];
        }
        return $badges;
    }

    /**
     * Does a mailbox with these badges pass the list selector? A disabled webmail rule does not
     * count as a redirect: it does not forward while it is off.
     * @param list<array<string, mixed>> $badges
     */
    public static function matches(string $filter, array $badges): bool
    {
        $painel = false;
        $webmail = false;
        foreach ($badges as $badge) {
            if (!$badge['ligado']) {
                continue;
            }
            if ($badge['origem'] === 'painel') {
                $painel = true;
            } else {
                $webmail = true;
            }
        }
        switch ($filter) {
            case 'painel':
                return $painel;
            case 'webmail':
                return $webmail;
            case 'sem':
                return !$painel && !$webmail;
            default:
                return true;
        }
    }

    /**
     * Remove the rows of a mailbox (called when the mailbox is deleted).
     * @throws \Throwable on a database error
     */
    public static function deleteMailbox(string $username): void
    {
        db_execute("DELETE FROM " . table_by_key(self::TABLE) . " WHERE username = ?", [strtolower($username)], true);
    }

    /**
     * Remove the rows of a domain's mailboxes (called when the domain is deleted).
     * @throws \Throwable on a database error
     */
    public static function deleteDomain(string $domain): void
    {
        db_execute("DELETE FROM " . table_by_key(self::TABLE) . " WHERE domain = ?", [strtolower($domain)], true);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function cleanRow(array $row): array
    {
        $ligado = $row['ligado'] ?? 1;
        return [
            'username' => strtolower((string) ($row['username'] ?? '')),
            'origem' => in_array($row['origem'] ?? '', self::ORIGENS, true) ? (string) $row['origem'] : 'filtro',
            'filtro' => (string) ($row['filtro'] ?? ''),
            'destino' => (string) ($row['destino'] ?? ''),
            'modo' => ($row['modo'] ?? '') === 'copia' ? 'copia' : 'redireciona',
            'ligado' => !($ligado === 0 || $ligado === '0' || $ligado === 'f' || $ligado === false || $ligado === null),
            'posicao' => (int) ($row['posicao'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function filterName(array $row): string
    {
        $name = trim((string) $row['filtro']);
        return $name === '' ? Config::lang('pRedir_filtro_sem_nome') : $name;
    }
}
