<?php

/**
 * Postfix Admin
 *
 * LICENSE
 * This source file is subject to the GPL license that is bundled with
 * this package in the file LICENSE.TXT.
 *
 * Further details on the project are available at https://github.com/postfixadmin/postfixadmin
 *
 * @version $Id$
 * @license GNU GPL v2 or later.
 *
 * File: list-virtual.php
 * List virtual users for a domain.
 *
 * Template File:
 *          list-virutal.tpl
 *                list-virtual-alias.tpl                which incl list-virtual.tpl
 *                list-virtual-alias_domains.tpl        which incl list-virtual.tpl
 *                list-virtual_mailbox.tpl
 *
 * Form POST \ GET Variables:
 *
 * fDomain
 * fDisplay
 * search
 */
require_once('common.php');
require_once(dirname(__DIR__) . '/model/MailboxRedirect.php');


authentication_require_role('admin');

$admin_username = authentication_get_username();

$list_domains = list_domains_for_admin($admin_username);

$CONF = Config::getInstance()->getAll();
$smarty = PFASmarty::getInstance();

$page_size = $CONF['page_size'];

# mARTdesign (07/12/2026): o "Voltar" do cabeçalho leva de volta à tela de onde se chegou (o painel inicial ou a
# lista de domínios), guardada na sessão; as abas, a busca e os formulários desta lista não mudam o destino
$voltar_referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$chegou = false; # came from the start screen or from the domain list: a new visit, without the old search
$voltar_ref = parse_url($voltar_referer);
$voltar_host = ($voltar_ref['host'] ?? '') . (isset($voltar_ref['port']) ? ':' . $voltar_ref['port'] : '');
if (!empty($voltar_ref['path']) && $voltar_host === ($_SERVER['HTTP_HOST'] ?? '')) {
    # vale o endereço antigo (main.php, list.php?table=domain) e o limpo do model/Router.php (/main, /list/domain)
    parse_str($voltar_ref['query'] ?? '', $voltar_query);
    $voltar_path = rtrim($voltar_ref['path'], '/');
    $voltar_base = basename($voltar_path);
    if ($voltar_base === 'main.php' || $voltar_base === 'main') {
        $_SESSION['list-virtual:voltar'] = 'main.php';
        $chegou = true;
    } elseif (($voltar_base === 'list.php' && ($voltar_query['table'] ?? '') === 'domain')
        || preg_match('#/list/domain(/|$)#', $voltar_path)) {
        $_SESSION['list-virtual:voltar'] = 'list.php?table=domain';
        $chegou = true;
    }
}
$voltar_url = $_SESSION['list-virtual:voltar'] ?? 'main.php';
$voltar_rotulo = Config::lang($voltar_url === 'main.php' ? 'pMain_dashboard' : 'pAdminMenu_domain');

$fDomain = safepost('fDomain', safeget('domain', safesession('list-virtual:domain')));

if (count($list_domains) == 0) {
    if (authentication_has_role('global-admin')) {
        flash_error($PALANG['no_domains_exist']);
    } else {
        flash_error($PALANG['no_domains_for_this_admin']);
    }
    header("Location: list.php?table=domain"); # no domains (for this admin at least) - redirect to domain list
    exit;
}

if (sizeof($list_domains) > 0) {
    if (empty($fDomain)) {
        $fDomain = escape_string($list_domains[0]);
    }
}

if (!is_string($fDomain)) {
    die(Config::Lang('invalid_parameter'));
}

if (!in_array($fDomain, $list_domains)) {
    flash_error($PALANG['invalid_parameter']);
    unset($_SESSION['list-virtual:domain']);
    header("Location: list.php?table=domain"); # invalid domain, or not owned by this admin
    exit;
}

if (!check_owner(authentication_get_username(), $fDomain)) {
    flash_error($PALANG['invalid_parameter'] . " If you see this message, please open a bugreport"); # this check is most probably obsoleted by the in_array() check above
    unset($_SESSION['list-virtual:domain']);
    header("Location: list.php?table=domain"); # domain not owned by this admin
    exit(0);
}

// store domain and page browser offset in $_SESSION so after adding/editing aliases/mailboxes we can
// take the user back to the appropriate domain listing.
$_SESSION['list-virtual:domain'] = $fDomain;
$_SESSION['prefill:alias:domain'] = $fDomain;
$_SESSION['prefill:mailbox:domain'] = $fDomain;
$_SESSION['prefill:aliasdomain:target_domain'] = $fDomain;

# mARTdesign: the tabs are filters, one table at a time; "E-mails" (mailbox) by default.
# create / edit / delete come back with the tab of the table.
$valid_tabs = array('mailbox', 'alias');
if (Config::bool('alias_domain')) {
    $valid_tabs[] = 'alias_domain';
}
$tab = safeget('tab');
if (!in_array($tab, $valid_tabs, true)) {
    $tab = 'mailbox';
}

# mARTdesign (28/12/2026): the address says the domain and the tab; what is passing (the search, the page and
# the "Redirecionamento" selector of model/MailboxRedirect.php) arrives by POST, lives in the session, one place
# per domain, and the answer is a redirect to the clean address: reload and back never send a form again
$passing = $_SESSION['list-virtual:passing'][$fDomain] ?? [];
$passing = ['search' => (string) ($passing['search'] ?? ''), 'limit' => (array) ($passing['limit'] ?? [])];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['fDomain'])) {
        $passing = ['search' => '', 'limit' => []]; # another domain chosen: starts clean
    }
    if (isset($_POST['search'])) {
        $term = is_array($_POST['search']) ? ($_POST['search']['_'] ?? '') : '';
        $passing = ['search' => is_string($term) ? substr(trim($term), 0, 255) : '', 'limit' => []];
    }
    if (isset($_POST['limit'])) {
        $passing['limit'][$tab] = max(0, (int) safepost('limit'));
    }
    if (isset($_POST['fRedir'])) {
        $fRedir = safepost('fRedir');
        $_SESSION['list-virtual:redir'] = in_array($fRedir, MailboxRedirect::FILTROS, true) ? $fRedir : 'todos';
        $_SESSION['list-virtual:redir_foco'] = true;
        unset($passing['limit']['mailbox']); # a new choice starts on the first page
    }
    $_SESSION['list-virtual:passing'][$fDomain] = $passing;
    header('Location: list-virtual.php?' . http_build_query(['domain' => $fDomain, 'tab' => $tab]), true, 303);
    exit;
}

if ($chegou || safeget('domain') === '') {
    $passing = ['search' => '', 'limit' => []];
}
$_SESSION['list-virtual:passing'][$fDomain] = $passing;
$search = $passing['search'] === '' ? [] : ['_' => $passing['search']];
$fDisplay = (int) ($passing['limit']['mailbox'] ?? 0);
$fDisplayAlias = (int) ($passing['limit']['alias'] ?? 0);

$fRedir = safesession('list-virtual:redir');
if (!in_array($fRedir, MailboxRedirect::FILTROS, true)) {
    $fRedir = 'todos';
}
# the webmail rows, read before the list: when they cannot be read, "pelo webmail" and "sem" cannot be
# chosen right, so the list shows every e-mail (the choice stays in the session for the next page)
$redir_webmail = MailboxRedirect::readDomain($fDomain);
if (!$redir_webmail['ok'] && ($fRedir === 'webmail' || $fRedir === 'sem')) {
    $fRedir = 'todos';
}

$tAliasDomains = [];
$aliasdomain_data = [];

#
# alias domain
#

if (Config::bool('alias_domain')) {
    $handler = new AliasdomainHandler(0, $admin_username);
    $formconf = $handler->webformConfig(); # might change struct
    $aliasdomain_data = array(
        'struct' => $handler->getStruct(),
        'msg' => $handler->getMsg(),
        'formconf' => $formconf,
    );
    $aliasdomain_data['msg']['show_simple_search'] = false; # hide search box

    $aliasdomain_data['msg']['can_create'] = 1;

    # hide create button if all domains (of this admin) are already used as alias domains
    $handler->getList("");
    if (count($handler->result()) + 1 >= count($list_domains)) {
        $aliasdomain_data['msg']['can_create'] = 0;
    } # all domains (of this admin) are already alias domains

    # get the really requested list
    # mARTdesign (22/12/2026): the search stays inside the chosen domain (upstream searched every domain
    # the admin can see, so a term could bring an item of another client's domain)
    $fDomainSql = escape_string($fDomain);
    if (count($search) == 0 || !isset($search['_'])) {
        $list_param = "alias_domain='$fDomainSql' OR target_domain='$fDomainSql'";
    } else {
        $termSql = escape_string($search['_']);
        $list_param = "(alias_domain='$fDomainSql' OR target_domain='$fDomainSql')"
            . " AND (alias_domain LIKE '%$termSql%' OR target_domain LIKE '%$termSql%')";
    }

    $handler->getList($list_param);
    $tAliasDomains = $handler->result();

    foreach ($tAliasDomains as $row) {
        if ($row['alias_domain'] == $fDomain) {
            $aliasdomain_data['struct']['target_domain']['linkto'] = 'target';
            if (count($search) == 0) {
                $aliasdomain_data['struct']['alias_domain']['linkto'] = '';
                $aliasdomain_data['msg']['can_create'] = 0; # domain is already an alias domain
            }
        }
    }

    if (count($search) > 0) {
        $aliasdomain_data['struct']['target_domain']['linkto'] = 'target';
    }
}

#
# aliases
#

$table_alias = table_by_key('alias');
$table_domain = table_by_key('domain');
$table_mailbox = table_by_key('mailbox');

if (count($search) == 0 || !isset($search['_'])) {
    $search_alias = array('domain' => $fDomain);
} else {
    # mARTdesign (22/12/2026): the term and the chosen domain together (upstream: every domain)
    $search_alias = array('_' => $search['_'], 'domain' => $fDomain);
}

$handler = new AliasHandler(0, $admin_username);
$formconf = $handler->webformConfig(); # might change struct
$alias_data = array(
    'formconf' => $formconf,
    'struct' => $handler->getStruct(),
    'msg' => $handler->getMsg(),
);
$alias_data['struct']['goto_mailbox']['display_in_list'] = 0; # not useful/defined for non-mailbox aliases
$alias_data['struct']['on_vacation']['display_in_list'] = 0;
$alias_data['msg']['show_simple_search'] = false; # hide search box

$handler->getList($search_alias, array(), $page_size, $fDisplayAlias);
$pagebrowser_alias = $handler->getPagebrowser($search_alias, array());
$tAlias = $handler->result();


#
# mailboxes
#

$display_mailbox_aliases = Config::bool('alias_control_admin');
$password_expiration = Config::bool('password_expiration');

# build the sql query
$sql_select = "SELECT $table_mailbox.* ";
$sql_from = " FROM $table_mailbox ";
$sql_join = "";
$sql_where = " WHERE ";
$sql_order = " ORDER BY $table_mailbox.username ";
$sql_limit = " LIMIT $page_size OFFSET $fDisplay";
$sql_params = [];

if (count($search) == 0 || !isset($search['_'])) {
    $sql_where .= " $table_mailbox.domain= :domain ";
    $sql_params['domain'] = $fDomain;
} else {
    $searchterm = escape_string($search['_']);
    # mARTdesign (22/12/2026): the term inside the chosen domain (upstream: every domain of the admin)
    $sql_where .= " $table_mailbox.domain = :domain ";
    $sql_params['domain'] = $fDomain;
    $sql_where .= " AND ( $table_mailbox.username LIKE :searchterm OR $table_mailbox.name LIKE :searchterm ";
    $sql_params['searchterm'] = "%$searchterm%";

    if ($display_mailbox_aliases) {
        $sql_where .= " OR $table_alias.goto LIKE :searchterm ";
    }
    $sql_where .= " ) ";
}
if ($display_mailbox_aliases) {
    $sql_select .= ", $table_alias.goto ";
    $sql_join .= " LEFT JOIN $table_alias ON $table_mailbox.username=$table_alias.address ";
}

if ($password_expiration) {
    $sql_select .= ", $table_mailbox.password_expiry as password_expiration, $table_domain.password_expiry as domain_password_expiration ";
    $sql_join .= " LEFT JOIN $table_domain ON $table_mailbox.domain=$table_domain.domain ";
}

if (Config::bool('vacation_control_admin')) {
    $table_vacation = table_by_key('vacation');
    $sql_select .= ", $table_vacation.active AS v_active ";
    $sql_join .= " LEFT JOIN $table_vacation ON $table_mailbox.username=$table_vacation.email ";
}

if (Config::bool('used_quotas') && Config::bool('new_quota_table')) {
    $table_quota2 = table_by_key('quota2');
    $sql_select .= ", $table_quota2.bytes as current ";
    $sql_join .= " LEFT JOIN $table_quota2 ON $table_mailbox.username=$table_quota2.username ";
}

if (Config::bool('used_quotas') && (!Config::bool('new_quota_table'))) {
    $table_quota = table_by_key('quota');
    $sql_select .= ", $table_quota.current ";
    $sql_join .= " LEFT JOIN $table_quota ON $table_mailbox.username=$table_quota.username ";
    $sql_where .= " AND ( $table_quota.path='quota/storage' OR  $table_quota.path IS NULL ) ";
}

$mailbox_pagebrowser_query = "$sql_from\n$sql_join\n$sql_where\n$sql_order";

$query = "$sql_select\n$mailbox_pagebrowser_query\n$sql_limit";

# mARTdesign (22/12/2026): with the "Redirecionamento" selector on, the choice depends on the webmail rows,
# which are not in this query: read the whole list (one domain), choose in PHP and cut the page below
$redir_filtering = $display_mailbox_aliases && $fRedir !== 'todos';
if ($redir_filtering) {
    $result = db_query_all("$sql_select\n$mailbox_pagebrowser_query", $sql_params);
} else {
    $result = db_query_all($query, $sql_params);
}

$tMailbox = array();


$delimiter = preg_quote($CONF['recipient_delimiter'], "/");
$goto_single_rec_del = "";

foreach ($result as $row) {
    if ($password_expiration) {
        $password_expiration_timestamp = strtotime((string)$row['password_expiration']);
        $row['password_expiration_never'] = mailbox_password_expiration_is_never(
            $row['password_expiration'],
            $row['domain_password_expiration']
        );
        $row['password_expiration_expired'] = !$row['password_expiration_never']
            && $password_expiration_timestamp !== false
            && $password_expiration_timestamp <= time();

        if ($password_expiration_timestamp !== false) {
            $row['password_expiration'] = date('Y-m-d H:i', $password_expiration_timestamp);
        }
    }

    if ($display_mailbox_aliases) {
        $goto_split = explode(",", $row['goto'] ?? '');
        $row['goto_mailbox'] = 0;
        $row['goto_other'] = array();

        foreach ($goto_split as $goto_single) {
            if (!empty($CONF['recipient_delimiter'])) {
                $goto_single_rec_del = preg_replace('/' . $delimiter . '[^' . $delimiter . '@]*@/', "@", $goto_single);
            }

            if ($goto_single == $row['username'] || $goto_single_rec_del == $row['username']) { # delivers to mailbox
                $row['goto_mailbox'] = 1;
            } elseif (Config::bool('vacation') && strstr($goto_single, '@' . $CONF['vacation_domain'])) { # vacation alias - TODO: check for full vacation alias
                # skip the vacation alias, vacation status is detected otherwise
            } else { # forwarding to other alias
                $row['goto_other'][] = $goto_single;
            }
        }

        # mARTdesign (22/12/2026): the panel's and the webmail's redirects, each with its origin
        $row['redirs'] = MailboxRedirect::badges(
            $row['goto_other'],
            (bool) $row['goto_mailbox'],
            $redir_webmail['rows'][strtolower((string) $row['username'])] ?? []
        );
        if ($redir_filtering && !MailboxRedirect::matches($fRedir, $row['redirs'])) {
            continue;
        }
    }
    if (db_pgsql()) {
        $row['modified'] = date('Y-m-d H:i', strtotime($row['modified']));
        $row['created'] = date('Y-m-d H:i', strtotime($row['created']));
        $row['active'] = ('t' == $row['active']) ? 1 : 0;

        if (Config::bool('vacation_control_admin')) {
            if ($row['v_active'] == null) {
                $row['v_active'] = 'f';
            }
            $row['v_active'] = ('t' == $row['v_active']) ? 1 : 0;
        }
    }
    # mARTdesign: same date format as the other lists (dd/mm/aaaa)
    if (!empty($row['modified']) && ($modified_ts = strtotime($row['modified'])) !== false) {
        $row['modified'] = date('d/m/Y', $modified_ts);
    }
    $tMailbox[] = $row;
}

if ($redir_filtering) {
    $redir_all = $tMailbox;
    $tMailbox = array_slice($redir_all, $fDisplay, (int) $page_size);
}

# the page kept in the session no longer exists (its last item was deleted): back to the first one
if (($tab === 'mailbox' && $fDisplay > 0 && !$tMailbox) || ($tab === 'alias' && $fDisplayAlias > 0 && !$tAlias)) {
    unset($_SESSION['list-virtual:passing'][$fDomain]['limit'][$tab]);
    header('Location: list-virtual.php?' . http_build_query(['domain' => $fDomain, 'tab' => $tab]));
    exit;
}

$alias_data['msg']['can_create'] = false;
$tCanAddMailbox = false;

$tDisplay_back = "";
$tDisplay_back_show = "";
$tDisplay_up_show = "";
$tDisplay_next = "";
$tDisplay_next_show = "";

$limit = get_domain_properties($fDomain);

if (isset($limit)) {
    if ($fDisplay >= $page_size) {
        $tDisplay_back_show = 1;
        $tDisplay_back = $fDisplay - $page_size;
    }
    if (($limit['alias_count'] > $page_size) or ($limit['mailbox_count'] > $page_size)) {
        $tDisplay_up_show = 1;
    }
    if (
        (($fDisplay + $page_size) < $limit['alias_count']) or
        (($fDisplay + $page_size) < $limit['mailbox_count'])
    ) {
        $tDisplay_next_show = 1;
        $tDisplay_next = $fDisplay + $page_size;
    }

    if ($limit['aliases'] == 0) {
        $alias_data['msg']['can_create'] = true;
    } elseif ($limit['alias_count'] < $limit['aliases']) {
        $alias_data['msg']['can_create'] = true;
    }

    if ($limit['mailboxes'] == 0) {
        $tCanAddMailbox = true;
    } elseif ($limit['mailbox_count'] < $limit['mailboxes']) {
        $tCanAddMailbox = true;
    }

    $limit ['aliases'] = eval_size($limit ['aliases']);
    $limit ['mailboxes'] = eval_size($limit ['mailboxes']);
    if (Config::bool('quota')) {
        $limit ['maxquota'] = eval_size($limit ['maxquota']);
    }
}

$gen_show_status_mailbox = array();
$divide_quota = array('current' => [], 'quota' => [], 'percent' => [], 'quota_width' => []);

for ($i = 0; $i < sizeof($tMailbox); $i++) {
    $gen_show_status_mailbox[$i] = gen_show_status($tMailbox[$i]['username'], $list_domains);

    $divide_quota['current'][$i] = Config::Lang('unknown');
    $divide_quota['quota_width'][$i] = 0;
    $divide_quota['percent'][$i] = null;
    $divide_quota['quota'][$i] = Config::Lang('unknown');

    if (isset($tMailbox[$i]['current'])) {
        $divide_quota['current'][$i] = divide_quota($tMailbox[$i]['current']);
    }
    if (isset($tMailbox[$i]['quota'])) {
        $divide_quota['quota'][$i] = divide_quota($tMailbox[$i]['quota']);
    }
    if (isset($tMailbox[$i]['quota']) && isset($tMailbox[$i]['current'])) {
        $divide_quota['percent'][$i] = min(100, round(($divide_quota ['current'][$i] / max(1, $divide_quota ['quota'][$i])) * 100));
        $divide_quota['quota_width'][$i] = ($divide_quota['percent'][$i] / 100) * 120; // because 100px wasn't wide enough?
    }
}


class cNav_bar
{
    protected $count;
    protected $title;
    protected $limit;
    protected $page_size;
    protected $pages;

    /* @var string - address of the list, without the page (mARTdesign: the page goes by POST) */
    public $url = '';

    protected $have_run_init = false;
    protected $arr_prev;
    protected $arr_next;
    protected $arr_top; // internal
    protected $anchor;

    public function __construct($aTitle, $aLimit, $aPage_size, $aPages)
    {
        $this->count = count($aPages);
        $this->title = $aTitle;
        $this->limit = $aLimit;
        $this->page_size = $aPage_size;
        $this->pages = $aPages;
    }

    private function button($limit, $content, $label = '')
    {
        $label = $label === '' ? '' : ' title="' . $label . '" aria-label="' . $label . '"';
        return '<button type="submit" name="limit" value="' . (int) $limit . '" class="mf-pag-link"' . $label . '>' . $content . '</button>';
    }

    private function arrow($limit, $image, $text)
    {
        return $this->button($limit, '<img border="0" src="images/' . $image . '" alt=""/>', $GLOBALS['PALANG'][$text]);
    }

    private function init()
    {
        $this->anchor = 'a' . substr($this->title, 3);
        $this->arr_prev = ($this->limit >= $this->page_size) ? $this->arrow($this->limit - $this->page_size, 'arrow-l.png', 'pOverview_left_arrow') : '';
        $this->arr_top = ($this->limit > 0) ? $this->arrow(0, 'arrow-u.png', 'pOverview_up_arrow') : '';
        $this->arr_next = (($this->limit + $this->page_size) < ($this->count * $this->page_size)) ? $this->arrow($this->limit + $this->page_size, 'arrow-r.png', 'pOverview_right_arrow') : '';
        $this->have_run_init = true;
    }

    private function display_pre()
    {
        $ret_val = '<form method="post" action="' . $this->url . '#' . $this->anchor . '" class="nav_bar">';
        $ret_val .= '<table width="730"><colgroup span="1"><col width="550"></col></colgroup> ';
        $ret_val .= '<tr><td align="left">';
        return $ret_val;
    }

    private function display_post()
    {
        $ret_val = '</td></tr></table></form>';
        return $ret_val;
    }

    public function display_top()
    {
        $ret_val = '';
        if ($this->count < 1) {
            return $ret_val;
        }
        if (!$this->have_run_init) {
            $this->init();
        }

        $ret_val .= '<a name="' . $this->anchor . '"></a>';
        $ret_val .= $this->display_pre();
        $ret_val .= '<b>' . $this->title . '</b>&nbsp;&nbsp;';

        $highlight_at = 0;

        if ($this->limit >= $this->page_size) {
            $highlight_at = $this->limit / $this->page_size;
        }

        for ($i = 0; $i < count($this->pages); $i++) {
            $lPage = $this->pages [$i];
            if ($i == $highlight_at) {
                $ret_val .= '<b aria-current="page">' . $lPage . '</b>' . "\n";
            } else {
                $ret_val .= $this->button($i * $this->page_size, $lPage) . "\n";
            }
        }
        $ret_val .= '</td><td valign="middle" align="right">';

        $ret_val .= $this->arr_prev;
        $ret_val .= $this->arr_top;
        $ret_val .= $this->arr_next;

        $ret_val .= $this->display_post();
        return $ret_val;
    }

    public function display_bottom()
    {
        $ret_val = '';
        if ($this->count < 1) {
            return $ret_val;
        }
        if (!$this->have_run_init) {
            $this->init();
        }
        $ret_val .= $this->display_pre();
        $ret_val .= '</td><td valign="middle" align="right">';

        $ret_val .= $this->arr_prev;
        $ret_val .= $this->arr_top;
        $ret_val .= $this->arr_next;

        $ret_val .= $this->display_post();
        return $ret_val;
    }
}


$nav_bar_alias = new cNav_bar($PALANG['pOverview_alias_title'], $fDisplayAlias, $CONF['page_size'], $pagebrowser_alias);
$nav_bar_alias->url = 'list-virtual.php?domain=' . rawurlencode($fDomain) . '&amp;tab=alias';

if ($redir_filtering) {
    # same labels as create_page_browser(), over the chosen e-mails only
    $pagebrowser_mailbox = array();
    if (count($redir_all) > (int) $page_size) {
        foreach (array_chunk($redir_all, (int) $page_size) as $redir_chunk) {
            $redir_first = substr($redir_chunk[0]['username'], 0, 2);
            $redir_last = substr($redir_chunk[count($redir_chunk) - 1]['username'], 0, 2);
            $pagebrowser_mailbox[] = count($redir_chunk) > 1 ? "$redir_first-$redir_last" : $redir_first;
        }
    }
} else {
    $pagebrowser_mailbox = create_page_browser("$table_mailbox.username", $mailbox_pagebrowser_query, $sql_params);
}
$nav_bar_mailbox = new cNav_bar($PALANG['pOverview_mailbox_title'], $fDisplay, $CONF['page_size'], $pagebrowser_mailbox);
$nav_bar_mailbox->url = 'list-virtual.php?domain=' . rawurlencode($fDomain) . '&amp;tab=mailbox';


// this is why we need a proper template layer.
$fDomain = htmlentities($fDomain, ENT_QUOTES);

if (empty($_GET['domain'])) {
    $_GET['domain'] = '';
}
$smarty->assign('admin_list', array());
$smarty->assign('domain_list', $list_domains);
$smarty->assign('domain_selected', $fDomain);
$smarty->assign('voltar_url', $voltar_url);
$smarty->assign('voltar_rotulo', $voltar_rotulo);
$smarty->assign('nav_bar_alias', array('top' => $nav_bar_alias->display_top(), 'bottom' => $nav_bar_alias->display_bottom()), false);
$smarty->assign('nav_bar_mailbox', array('top' => $nav_bar_mailbox->display_top(), 'bottom' => $nav_bar_mailbox->display_bottom()), false);

$smarty->assign('fDomain', $fDomain, false);

$smarty->assign('search', $search);

$smarty->assign('list_domains', $list_domains);
$smarty->assign('limit', $limit);
$smarty->assign('tDisplay_back_show', $tDisplay_back_show);
$smarty->assign('tDisplay_back', $tDisplay_back);
$smarty->assign('tDisplay_up_show', $tDisplay_up_show);
$smarty->assign('tDisplay_next_show', $tDisplay_next_show);
$smarty->assign('tDisplay_next', $tDisplay_next);

if (Config::bool('alias_domain')) {
    $smarty->assign('tAliasDomains', $tAliasDomains);
    $smarty->assign('aliasdomain_data', $aliasdomain_data);
}

$smarty->assign('tAlias', $tAlias);
$smarty->assign('alias_data', $alias_data);

$smarty->assign('tMailbox', $tMailbox);
$smarty->assign('password_expiration', $password_expiration);
$password_expiration_on_label = Config::lang('password_expiration_on');
if ($password_expiration_on_label === '') {
    $password_expiration_on_label = Config::lang('password_expiration');
}
$password_expiration_never_label = Config::lang('password_expiration_never');
if ($password_expiration_never_label === '') {
    $password_expiration_never_label = Config::lang('pOverview_unlimited');
}
$smarty->assign('password_expiration_on_label', $password_expiration_on_label);
$smarty->assign('password_expiration_never_label', $password_expiration_never_label);
$smarty->assign('gen_show_status_mailbox', $gen_show_status_mailbox, false);
$smarty->assign('boolconf_used_quotas', Config::bool('used_quotas'));
$smarty->assign('divide_quota', $divide_quota);
$smarty->assign('tCanAddMailbox', $tCanAddMailbox);
$smarty->assign('display_mailbox_aliases', $display_mailbox_aliases);
$smarty->assign('redir_filtro', $fRedir);
$redir_opcoes = array();
foreach (MailboxRedirect::FILTROS as $redir_opcao) {
    $redir_opcoes[$redir_opcao] = Config::lang('pRedir_opcao_' . $redir_opcao);
}
$smarty->assign('redir_opcoes', $redir_opcoes);
$smarty->assign('redir_webmail_ok', $redir_webmail['ok']);
# the selector sends its form on change: after the reload, the focus goes back to it (keyboard users)
$smarty->assign('redir_foco', !empty($_SESSION['list-virtual:redir_foco']));
unset($_SESSION['list-virtual:redir_foco']);
$smarty->assign('tab', $tab);
$smarty->assign('smarty_template', 'list-virtual');
$smarty->display('index.tpl');

function eval_size($aSize)
{
    if ($aSize == 0) {
        $ret_val = Config::Lang('pOverview_unlimited');
    } elseif ($aSize < 0) {
        $ret_val = Config::Lang('pOverview_disabled');
    } else {
        $ret_val = $aSize;
    }
    return $ret_val;
}
/* vim: set expandtab softtabstop=4 tabstop=4 shiftwidth=4: */
