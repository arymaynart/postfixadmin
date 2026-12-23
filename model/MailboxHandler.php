<?php

# $Id$

// mARTdesign: webmail permissions (explicit include: the classmap in vendor/ is not
// regenerated on the server when the fork is updated with git)
require_once __DIR__ . '/WebmailPolicy.php';
require_once __DIR__ . '/MailboxRedirect.php';

/**
 * Simple class to represent a user.
 */
class MailboxHandler extends PFAHandler
{
    protected $db_table = 'mailbox';
    protected $id_field = 'username';
    protected $domain_field = 'domain';
    protected $searchfields = array('username');
    protected $quota_error = 'pEdit_mailbox_quota_text_error';

    /**
     * mARTdesign: who is defining the password in this save().
     * false (default): an admin (create, edit, batch, CLI) - the account is marked must_change_password = 1.
     * true: the user (password recovery with code) - the mark is cleared.
     * @var bool
     */
    public $password_set_by_user = false;

    # init $this->struct, $this->db_table and $this->id_field
    protected function initStruct()
    {
        $passwordReset = (int)(Config::bool('forgotten_user_password_reset') && !Config::read('mailbox_postpassword_script'));
        $smtpActiveFlag = (int)(Config::bool('smtp_active_flag'));
        $reset_by_sms = 0;
        if ($passwordReset && Config::read_string('sms_send_function')) {
            $reset_by_sms = 1;
        }
        $editPw = 1;
        if (!$this->new && Config::read('mailbox_postpassword_script')) {
            $editPw = 0;
        }

        $this->struct = array(

            # field name                allow       display in...   type    $PALANG label                     $PALANG description                 default / options / ...
            #                           editing?    form    list
            'username' => self::pacol($this->new, 1, 1, 'mail', 'pEdit_mailbox_username', '', ''),
            'local_part' => self::pacol($this->new, 0, 0, 'text', 'pEdit_mailbox_username', '', '',
                /*options*/ array('legal_chars' => Config::read('username_legal_chars'), 'legal_char_warning' => Config::lang('pLegal_char_warning'))
            ),
            'domain' => self::pacol($this->new, 0, 1, 'enum', '', '', '',
                /*options*/ $this->allowed_domains),
            # TODO: maildir: display in list is needed to include maildir in SQL result (for post_edit hook)
            # TODO:          (not a perfect solution, but works for now - maybe we need a separate "include in SELECT query" field?)
            'maildir' => self::pacol($this->new, 0, 1, 'text', '', '', ''),
            'password' => self::pacol($editPw, $editPw, 0, 'pass', 'password', 'pCreate_mailbox_password_text', ''),
            'password2' => self::pacol($editPw, $editPw, 0, 'pass', 'password_again', '', '',
                /*options*/ array(),
                /*not_in_db*/ 0,
                /*dont_write_to_db*/ 1,
                /*select*/ 'password as password2'
            ),
            'name' => self::pacol(1, 1, 1, 'text', 'name', 'pCreate_mailbox_name_text', ''),
            'quota' => self::pacol(1, 1, 1, 'int', 'pEdit_mailbox_quota', 'pEdit_mailbox_quota_text', ''), # in MB
            'max_msg_mailsize' => self::pacol(1, 1, 1, 'int', 'pEdit_mailbox_max_msg_mailsize', 'pEdit_mailbox_max_msg_mailsize_desc', 0),
            # read_from_db_postprocess() also sets 'quotabytes' for use in init()
            # TODO: read used quota from quota/quota2 table
            'active' => self::pacol(1, 1, 1, 'bool', 'active', '', 1),
            'smtp_active' => self::pacol($smtpActiveFlag, $smtpActiveFlag, 0, 'bool', 'smtp_active', '', 1),
            'welcome_mail' => self::pacol($this->new, $this->new, 0, 'bool', 'pCreate_mailbox_mail', '', 1,
                /*options*/ array(),
                /*not_in_db*/ 1),
            'phone' => self::pacol(1, $reset_by_sms, 0, 'text', 'pCreate_mailbox_phone', 'pCreate_mailbox_phone_desc', ''),
            'email_other' => self::pacol(1, $passwordReset, 0, 'mail', 'pCreate_mailbox_email', 'pCreate_mailbox_email_desc', ''),
            'token' => self::pacol(1, 0, 0, 'text', '', ''),
            'token_validity' => self::pacol(1, 0, 0, 'ts', '', '', date("Y-m-d H:i:s", time())),
            'created' => self::pacol(0, 0, 1, 'ts', 'created', ''),
            'modified' => self::pacol(0, 0, 1, 'ts', 'last_modified', ''),
            'password_expiry' => self::pacol(0, 0, (int)Config::bool('password_expiration'), 'ts', 'password_expiration', ''),
            # mARTdesign: 1 = the password was defined by an admin; the user must create their own (see preSave())
            'must_change_password' => self::pacol(0, 0, 0, 'bool', '', '', 0),
            # mARTdesign: webmail permissions (stored in webmail_policy by postSave(), read in
            # read_from_db_postprocess(); see model/WebmailPolicy.php and DOCUMENTS/WEBMAIL_POLICY.md)
            'webmail_forward_external' => self::pacol(1, 1, 0, 'bool', 'pWebmail_forward_external', 'pWebmail_forward_external_desc', 0,
                /*options*/ array(),
                /*not_in_db*/ 1),
            'webmail_forward_allowed_domains' => self::pacol(1, 1, 0, 'txtl', 'pWebmail_forward_allowed_domains', 'pWebmail_forward_allowed_domains_desc', array(),
                /*options*/ array(),
                /*not_in_db*/ 1),
            # 'ok:<fingerprint of what was read>' when the permissions above were read from the table,
            # 'erro' when the read failed and the form shows the defaults ('ok', the default, for a new
            # mailbox). It travels with the form (hidden field, type 'hidn') and with $handler->result,
            # so that a save based on a failed or old read never changes the permissions (see postSave()
            # and WebmailPolicy::saveFromForm()).
            'webmail_policy_read' => self::pacol(1, 1, 0, 'hidn', '', '', 'ok',
                /*options*/ array(),
                /*not_in_db*/ 1),
            # TODO: add virtual 'notified' column and allow to display who received a vacation response?
        );

        # update allowed quota
        if (count($this->struct['domain']['options']) > 0) {
            $this->prefill('domain', $this->struct['domain']['options'][0]);
        }
    }

    public function init(string $id): bool
    {
        if (!parent::init($id)) {
            return false;
        }

        if ($this->new) {
            $currentquota = 0;
        } else {
            $currentquota = $this->result['quotabytes']; # parent::init called ->view()
        }

        $this->updateMaxquota($this->domain, $currentquota);

        return true; # still here? good.
    }

    protected function domain_from_id()
    {
        list(/*NULL*/, $domain) = explode('@', $this->id);
        return $domain;
    }

    /**
     * show max allowed quota in quota field description
     * @param string - domain
     * @param int - current quota
     */
    protected function updateMaxquota($domain, $currentquota)
    {
        if ($domain == '') {
            return false;
        }

        $maxquota = $this->allowed_quota($domain, $currentquota);

        if ($maxquota == 0) {
            $this->struct['quota']['desc'] = Config::lang('mb_max_unlimited');
        } elseif ($maxquota < 0) {
            $this->struct['quota']['desc'] = Config::lang('mb_max_disabled');
        } else {
            $this->struct['quota']['desc'] = Config::lang_f('mb_max', "" . $maxquota);
        }

        if ($this->new) {
            $def_quota = Config::read('default_mailbox_quota');
            if ($def_quota !== null && $def_quota !== '' && is_numeric($def_quota) && intval($def_quota) > 0) {
                $def_mb = intval($def_quota);
                if ($maxquota > 0 && $def_mb > $maxquota) {
                    $def_mb = $maxquota;
                }
                if ($maxquota >= 0) {
                    $this->struct['quota']['default'] = $def_mb;
                }
            }
        }
    }

    protected function initMsg()
    {
        $this->msg['error_already_exists'] = 'email_address_already_exists';
        $this->msg['error_does_not_exist'] = 'pCreate_mailbox_username_text_error1';
        $this->msg['confirm_delete'] = 'confirm_delete_mailbox';

        if ($this->new) {
            $this->msg['logname'] = 'create_mailbox';
            $this->msg['store_error'] = 'pCreate_mailbox_result_error';
            $this->msg['successmessage'] = 'pCreate_mailbox_result_success';
        } else {
            $this->msg['logname'] = 'edit_mailbox';
            $this->msg['store_error'] = 'mailbox_update_failed';
            $this->msg['successmessage'] = 'mailbox_updated';
        }
    }

    public function webformConfig()
    {
        if ($this->new) { # the webform will display a local_part field + domain dropdown on $new
            $this->struct['username']['display_in_form'] = 0;
            $this->struct['local_part']['display_in_form'] = 1;
            $this->struct['domain']['display_in_form'] = 1;
        }

        return array(
            # $PALANG labels
            'formtitle_create' => 'pCreate_mailbox_welcome',
            'formtitle_edit' => 'pEdit_mailbox_welcome',
            'create_button' => 'add_mailbox',

            # various settings
            'required_role' => 'admin',
            'listview' => 'list-virtual.php',
            'early_init' => 0,
            'prefill' => array('domain'),
        );
    }


    protected function validate_new_id()
    {
        if ($this->id == '') {
            $this->errormsg[$this->id_field] = Config::lang('pCreate_mailbox_username_text_error1');
            return false;
        }

        $email_check = check_email($this->id);
        if ($email_check != '') {
            $this->errormsg[$this->id_field] = $email_check;
            return false;
        }

        list(/*NULL*/, $domain) = explode('@', $this->id);

        if (!$this->create_allowed($domain)) {
            $this->errormsg[] = Config::lang('pCreate_mailbox_username_text_error3');
            return false;
        }

        # check if an alias with this name already exists - if yes, don't allow to create the mailbox
        $handler = new AliasHandler(1);
        $handler->calledBy('MailboxHandler'); # make sure mailbox creation still works if the alias limit for the domain is hit

        if (!$handler->init($this->id)) {
            # TODO: keep original error message from AliasHandler
            $this->errormsg[] = Config::lang('email_address_already_exists');
            return false;
        }

        return true; # still here? good!
    }

    /**
     * check number of existing mailboxes for this domain - is one more allowed?
     */
    private function create_allowed($domain)
    {
        $limit = get_domain_properties($domain);

        if ($limit['mailboxes'] == 0) {
            return true;
        } # unlimited
        if ($limit['mailboxes'] < 0) {
            return false;
        } # disabled
        if ($limit['mailbox_count'] >= $limit['mailboxes']) {
            return false;
        }
        return true;
    }

    /**
     * merge local_part and domain to address
     * called by edit.php (if id_field is editable and hidden in editform) _before_ ->init
     */
    public function mergeId($values)
    {
        if ($this->struct['local_part']['display_in_form'] == 1 && $this->struct['domain']['display_in_form']) { # webform mode - combine to 'address' field
            return $values['local_part'] . '@' . $values['domain'];
        } else {
            return $values[$this->id_field];
        }
    }


    protected function read_from_db_postprocess($db_result)
    {
        $password_expiration_policies = array();
        $password_expiration_never_label = Config::lang('password_expiration_never');

        foreach ($db_result as $key => $row) {
            if (isset($row['quota']) && is_numeric($row['quota']) && $row['quota'] > -1) { # quota could be disabled in $struct
                $db_result[$key]['quotabytes'] = $row['quota'];
                $db_result[$key]['quota'] = divide_quota((int)$row['quota']); # convert quota to MB
            } else {
                $db_result[$key]['quotabytes'] = -1;
                $db_result[$key]['quota'] = -1;
            }
            if (isset($row['max_msg_mailsize'])) {
                $db_result[$key]['max_msg_mailsize_bytes'] = $row['max_msg_mailsize'];
                $db_result[$key]['max_msg_mailsize'] = divide_quota((int)$row['max_msg_mailsize']);
            }

            if (Config::bool('password_expiration') && isset($row['password_expiry'], $row['domain'])) {
                $domain = (string)$row['domain'];
                if (!array_key_exists($domain, $password_expiration_policies)) {
                    $password_expiration_policies[$domain] = get_password_expiration_value($domain);
                }

                $raw_expiry = $row['_password_expiry'] ?? $row['password_expiry'];
                if (mailbox_password_expiration_is_never(
                    $raw_expiry,
                    $password_expiration_policies[$domain]
                )) {
                    $db_result[$key]['password_expiry'] = $password_expiration_never_label;
                }
            }
        }

        # mARTdesign: webmail permissions, one query for all the rows
        $webmail = WebmailPolicy::formValuesFor(array_map('strval', array_keys($db_result)));
        foreach ($webmail as $username => $fields) {
            if (isset($db_result[$username])) {
                $db_result[$username] = array_merge($db_result[$username], $fields);
            }
        }
        static $warned = false;
        if (!WebmailPolicy::$lastReadOk && count($db_result) === 1 && PHP_SAPI !== 'cli' && !$warned) {
            # one mailbox read (its edit form): the form shows the defaults; say so, once per request
            # (a save will not change the permissions, see postSave()). Lists of mailboxes (fetchmail,
            # DKIM) do not warn.
            $warned = true;
            flash_error(Config::lang('pWebmail_policy_read_error'));
        }

        return $db_result;
    }


    protected function preSave(): bool
    {
        if (isset($this->values['quota']) && $this->values['quota'] != -1 && is_numeric($this->values['quota'])) {
            $multiplier = Config::read_string('quota_multiplier');
            if ($multiplier == 0 || !is_numeric($multiplier)) { // or empty string, or null, or false...
                $multiplier = 1;
            }
            $this->values['quota'] = $this->values['quota'] * $multiplier; # convert quota from MB to bytes


        }
        // Avoid trying to store '' in an integer field
        if (isset($this->values['quota']) && $this->values['quota'] === '') {
            $this->values['quota'] = 0;
        }
        // Convert max_msg_mailsize (MB -> bytes; -1 = unlimited, 0 = inherit from domain)
        if (isset($this->values['max_msg_mailsize'])) {
            $raw = $this->values['max_msg_mailsize'];
            $mult = intval(Config::read_string('quota_multiplier'));
            if ($mult <= 0) {
                $mult = 1024 * 1024;
            }
            if ($raw === '' || $raw === null) {
                $this->values['max_msg_mailsize'] = 0;
            } else {
                $mb = intval($raw);
                if ($mb === -1) {
                    $this->values['max_msg_mailsize'] = -1;
                } elseif ($mb > 0) {
                    $this->values['max_msg_mailsize'] = $mb * $mult;
                } else {
                    $this->values['max_msg_mailsize'] = 0;
                }
            }
        }
        $ah = new AliasHandler($this->new, $this->admin_username);

        $ah->calledBy('MailboxHandler');

        if (!$ah->init($this->id)) {
            $arraykeys = array_keys($ah->errormsg);
            $this->errormsg[] = $ah->errormsg[$arraykeys[0]]; # TODO: implement this as PFAHandler->firstErrormsg()
            return false;
        }

        $alias_data = array();

        if (isset($this->values['active'])) { # might not be set in edit mode
            $alias_data['active'] = $this->values['active'];
        }

        if ($this->new) {
            $alias_data['goto'] = array($this->id); # 'goto_mailbox' = 1; # would be technically correct, but setting 'goto' is easier
        }

        if (!$ah->set($alias_data)) {
            $this->errormsg[] = $ah->errormsg[0];
            return false;
        }

        if (!$ah->save()) {
            $this->errormsg[] = $ah->errormsg[0];
            return false;
        }

        if (!empty($this->values['password'])) {
            $domain = $this->domain_from_id();
            $this->values['password_expiry'] = get_mailbox_password_expiry($domain);
            # mARTdesign: a password defined by an admin marks the account (the user must create their own
            # in the webmail; until then Dovecot only accepts it from the server itself); the user's own clears it
            $this->values['must_change_password'] = $this->password_set_by_user ? 0 : 1;
        }

        return true;
    }

    protected function setmore(array $values)
    {
        if (array_key_exists('quota', $this->values)) {
            $this->values['quota'] = (int)$this->values['quota'];
        }
        # mARTdesign: keep the allowed domains normalised (lower case, no repeats, no leading "@")
        if (array_key_exists('webmail_forward_allowed_domains', $this->values)) {
            $this->values['webmail_forward_allowed_domains'] =
                WebmailPolicy::normalizeDomains($this->values['webmail_forward_allowed_domains'])['ok'];
        }
    }

    /**
     * mARTdesign: every line of the allowed domains must be a domain name (one per line).
     * @param string $field
     * @param mixed $val
     */
    protected function _validate_webmail_forward_allowed_domains($field, $val)
    {
        $check = WebmailPolicy::normalizeDomains(is_array($val) || is_string($val) ? $val : []);
        if (count($check['invalid']) > 0) {
            $this->errormsg[$field] = Config::lang_f('pWebmail_forward_allowed_domains_invalid', implode(', ', $check['invalid']));
            return false;
        }
        if ($check['too_many']) {
            $this->errormsg[$field] = Config::lang_f('pWebmail_forward_allowed_domains_too_many', (string) WebmailPolicy::MAX_DOMAINS);
            return false;
        }
        return true;
    }

    // Could perhaps also use _validate_local_part($new_value) { .... }
    public function set(array $values)
    {
        // See: https://github.com/postfixadmin/postfixadmin/issues/282 - ensure the 'local_part' does not contain an @ sign.
        $ok = true;
        if (isset($values['local_part']) && strpos($values['local_part'], '@')) {
            $this->errormsg['local_part'] = Config::lang('pCreate_mailbox_local_part_error');
            $ok = false;
        }
        return $ok && parent::set($values);
    }

    protected function postSave(): bool
    {
        # mARTdesign: webmail permissions. Only the keys whose value really changes are written
        # (WebmailPolicy reads the table again), so a screen that saves the mailbox with the values
        # it has just read (batch password change, password recovery, any edit) never changes them.
        # A failure is reported, but the mailbox itself was saved: the operation stays a success.
        $webmail_fields_present = array_key_exists('webmail_forward_external', $this->values)
            || array_key_exists('webmail_forward_allowed_domains', $this->values);
        $marker = (string) ($this->values['webmail_policy_read'] ?? 'ok');
        $shownFingerprint = preg_match('/^ok:([0-9a-f]{16})$/', $marker, $m) ? $m[1] : null;
        if ($marker !== 'ok' && $shownFingerprint === null) {
            # the values come from a failed read (the defaults): never write them
            if ($webmail_fields_present) {
                error_log('MailboxHandler::postSave() webmail_policy: not saved, the values came from a failed read');
                $this->errormsg[] = Config::lang('pWebmail_policy_save_error');
            }
        } else {
            try {
                $mbDomain = substr((string) strrchr($this->id, '@'), 1);
                $webmail_changes = WebmailPolicy::saveFromForm($this->id, $mbDomain, $this->values, $shownFingerprint);
                if (count($webmail_changes) > 0) {
                    try {
                        db_log($mbDomain, 'edit_webmail_policy', WebmailPolicy::logLine($this->id, $webmail_changes));
                    } catch (\Throwable $e) {
                        error_log('MailboxHandler::postSave() webmail_policy log: ' . $e->getMessage());
                    }
                }
            } catch (WebmailPolicyConflict $e) {
                $this->errormsg[] = Config::lang('pWebmail_policy_changed');
            } catch (\Throwable $e) {
                error_log('MailboxHandler::postSave() webmail_policy: ' . $e->getMessage());
                $this->errormsg[] = Config::lang('pWebmail_policy_save_error');
            }
        }

        if ($this->new) {
            if (!$this->mailbox_post_script()) {
                # return false; # TODO: should this be fatal?
            }

            if ($this->values['welcome_mail'] == true) {
                if (!$this->send_welcome_mail()) {
                    # return false; # TODO: should this be fatal?
                }
            }

            if (!$this->create_mailbox_subfolders()) {
                $this->infomsg[] = Config::lang_f('pCreate_mailbox_result_succes_nosubfolders', $this->id);
            }

            if (Config::has('mailbox_postcreation_hook')) {
                $mailbox_postcreation_hook = Config::read('mailbox_postcreation_hook');
                if (!empty($mailbox_postcreation_hook) && is_callable($mailbox_postcreation_hook)) {
                    $mailbox_postcreation_hook($this->id, $this->values);
                }
            }
        } else { # edit mode
            # alias active status is updated in before_store()

            # postedit hook
            # TODO: implement a poststore() function? - would make handling of old and new values much easier...

            $old_mh = new MailboxHandler();

            if (!$old_mh->init($this->id)) {
                $this->errormsg[] = $old_mh->errormsg[0];
            } elseif (!$old_mh->view()) {
                $this->errormsg[] = $old_mh->errormsg[0];
            } else {
                $oldvalues = $old_mh->result();

                $this->values['maildir'] = $oldvalues['maildir'];

                if (isset($this->values['quota'])) {
                    $quota = $this->values['quota'];
                } else {
                    $quota = $oldvalues['quota'];
                }

                if (!$this->mailbox_post_script()) {
                    # TODO: should this be fatal?
                }
            }
        }
        return true; # even if a hook failed, mark the overall operation as OK
    }

    public function delete()
    {
        if (!$this->view()) {
            $this->errormsg[] = Config::Lang('pFetchmail_invalid_mailbox'); # TODO: can users hit this message at all? init() should already fail...
            return false;
        }

        # the correct way would be to delete the alias and fetchmail entries with *Handler before
        # deleting the mailbox, but it's easier and a bit faster to do it on the database level.
        # cleaning up all tables doesn't hurt, even if vacation or displaying the quota is disabled

        db_delete('fetchmail', 'mailbox', $this->id);
        db_delete('vacation', 'email', $this->id);
        db_delete('vacation_notification', 'on_vacation', $this->id); # should be caught by cascade, if PgSQL
        db_delete('quota', 'username', $this->id);
        db_delete('quota2', 'username', $this->id);
        db_delete('alias', 'address', $this->id);
        try {
            db_delete('totp_exception_address', 'username', $this->id);
            db_delete('mailbox_app_password', 'username', $this->id);
        } catch (\Throwable $e) {
            error_log('MailboxHandler::delete() optional TOTP/app-password cleanup skipped: ' . $e->getMessage());
        }
        try {
            WebmailPolicy::deleteMailbox($this->id); # mARTdesign: webmail permissions
        } catch (\Throwable $e) {
            error_log('MailboxHandler::delete() webmail_policy cleanup skipped: ' . $e->getMessage());
        }
        try {
            MailboxRedirect::deleteMailbox($this->id); # mARTdesign: the webmail's redirects
        } catch (\Throwable $e) {
            error_log('MailboxHandler::delete() mailbox_redirect cleanup skipped: ' . $e->getMessage());
        }
        db_delete($this->db_table, $this->id_field, $this->id); # finally delete the mailbox

        if (!$this->mailbox_postdeletion()) {
            $this->errormsg[] = Config::Lang('mailbox_postdel_failed');
        }

        list(/*NULL*/, $domain) = explode('@', $this->id);
        db_log($domain, 'delete_mailbox', $this->id);
        $this->infomsg[] = Config::Lang_f('pDelete_delete_success', $this->id);
        return true;
    }


    protected function _prefill_domain($field, $val)
    {
        if (in_array($val, $this->struct[$field]['options'])) {
            $this->struct[$field]['default'] = $val;
            $this->updateMaxquota($val, 0);
        }
    }

    /**
     * check if quota is allowed
     */
    protected function _validate_quota($field, $val)
    {
        if (!$this->check_quota($val)) {
            $this->errormsg[$field] = Config::lang($this->quota_error);
            return false;
        }
        return true;
    }

    /**
     * Validate max_msg_mailsize: prevent integer overflow and stop non-superadmins
     * from bypassing a positive domain-level limit (via -1 or higher MB values).
     */
    protected function _validate_max_msg_mailsize($field, $val)
    {
        if ($val === '' || $val === null) {
            return true;
        }
        $mb = intval($val);
        if ($mb < -1 || $mb > 102400) {
            $this->errormsg[$field] = Config::Lang_f('must_be_numeric', $field);
            return false;
        }
        if (!$this->is_superadmin && $mb !== 0) {
            list(/*NULL*/, $domain) = explode('@', $this->id);
            $dom = get_domain_properties($domain);
            $dom_mb = isset($dom['max_domain_msg_mailsize']) ? intval($dom['max_domain_msg_mailsize']) : 0;
            if ($dom_mb > 0 && ($mb === -1 || $mb > $dom_mb)) {
                $this->errormsg[$field] = Config::lang_f('pEdit_mailbox_max_msg_mailsize_error', (string)$dom_mb);
                return false;
            }
        }
        return true;
    }

    /**
     * - compare password / password2 field (error message will be displayed at password2 field)
     * - autogenerate password if enabled in config and $new
     * - display password on $new if enabled in config or autogenerated
     */
    protected function _validate_password($field, $val)
    {
        if (!$this->_validate_password2($field, $val)) {
            return false;
        }

        if ($this->new && Config::read('generate_password') == 'YES' && $val == '') {
            # auto-generate new password
            unset($this->errormsg[$field]); # remove "password too short" error message
            $val = generate_password();
            $this->values[$field] = $val; # we are doing this "behind the back" of set()
            $this->infomsg[] = Config::Lang('password') . ": $val";
            return false; # to avoid that set() overwrites $this->values[$field]
        } elseif ($this->new && Config::read('show_password') == 'YES') {
            $this->infomsg[] = Config::Lang('password') . ": $val";
        }

        return true; # still here? good.
    }

    /**
     * compare password / password2 field
     * error message will be displayed at the password2 field
     */
    protected function _validate_password2($field, $val)
    {
        return $this->compare_password_fields('password', 'password2');
    }

    /**
     * on $this->new, set localpart based on address
     */
    protected function _missing_local_part($field)
    {
        list($local_part, $domain) = explode('@', $this->id);
        $this->RAWvalues['local_part'] = $local_part;
    }

    /**
     * on $this->new, set domain based on address
     */
    protected function _missing_domain($field)
    {
        list($local_part, $domain) = explode('@', $this->id);
        $this->RAWvalues['domain'] = $domain;
    }

    # TODO: read used quota from quota/quota2 table, then enable _formatted_quota()
    # public function _formatted_quota    ($item) { return $item['used_quota']   . ' / ' . $item['quota']    ; }


    /**
     * calculate maildir path for the mailbox
     */
    protected function _missing_maildir($field)
    {
        list($local_part, $domain) = explode('@', $this->id);

        $maildir_name_hook = Config::read('maildir_name_hook');

        if ($maildir_name_hook != 'NO' && is_callable($maildir_name_hook)) {
            $maildir = $maildir_name_hook($domain, $this->id);
        } elseif (Config::bool('domain_path')) {
            if (Config::bool('domain_in_mailbox')) {
                $maildir = $domain . "/" . $this->id . "/";
            } else {
                $maildir = $domain . "/" . $local_part . "/";
            }
        } else {
            # If $CONF['domain_path'] is set to NO, $CONF['domain_in_mailbox] is forced to YES.
            # Otherwise user@example.com and user@foo.bar would be mixed up in the same maildir "user/".
            $maildir = $this->id . "/";
        }
        $this->RAWvalues['maildir'] = $maildir;
    }

    private function send_welcome_mail()
    {
        $fTo = $this->id;
        $fFrom = smtp_get_admin_email();
        if (empty($fFrom) || $fFrom == 'CLI') {
            $fFrom = $this->id;
        }
        $fSubject = Config::lang('pSendmail_subject_text');
        $fBody = Config::read('welcome_text');

        if (!smtp_mail($fTo, $fFrom, $fSubject, smtp_get_admin_password(), $fBody)) {
            $this->errormsg[] = Config::lang_f('pSendmail_result_error', $this->id);
            return false;
        }

        return true;
    }


    /**
     * Check if the user is creating a mailbox within the quota limits of the domain
     *
     * @param int $quota - quota wanted for the mailbox
     * @return boolean - true if requested quota is OK, otherwise false
     * @todo merge with allowed_quota?
     */
    protected function check_quota($quota)
    {
        $this->quota_error = 'pEdit_mailbox_quota_text_error';

        if (!Config::bool('quota')) {
            return true; # enforcing quotas is disabled - just allow it
        }

        $quota = (int)$quota;

        list(/*NULL*/, $domain) = explode('@', $this->id);
        $limit = get_domain_properties($domain);

        if (($limit['maxquota'] < 0) and ($quota < 0)) {
            return true; # maxquota and $quota are both disabled -> OK, no need for more checks
        }

        if (($limit['maxquota'] > 0) and ($quota == 0)) {
            return false; # mailbox with unlimited quota on a domain with maxquota restriction -> not allowed, no more checks needed
        }

        if ($limit['maxquota'] != 0 && $quota > $limit['maxquota']) {
            return false; # mailbox bigger than maxquota restriction (and maxquota != unlimited) -> not allowed, no more checks needed
        }

        if (!Config::bool('domain_quota')) {
            return true; # enforcing domain_quota is disabled - just allow it
        } elseif ($limit['quota'] <= 0) { # TODO: CHECK - 0 (unlimited) is fine, not sure about <= -1 (disabled)...
            $rval = true;
        } elseif ($quota == 0) { # trying to create an unlimited mailbox, but domain quota is set
            $this->quota_error = 'pEdit_mailbox_domain_quota_text_error';
            return false;
        } else {
            $table_mailbox = table_by_key('mailbox');
            $query = "SELECT SUM(quota) as sum FROM $table_mailbox WHERE domain = ? AND username != ?";

            $rows = db_query_all($query, array($domain, $this->id));

            $cur_quota_total = divide_quota($rows[0]['sum']); # convert to MB
            if (($quota + $cur_quota_total) > $limit['quota']) {
                $this->quota_error = 'pEdit_mailbox_domain_quota_text_error';
                $rval = false;
            } else {
                $rval = true;
            }
        }

        return $rval;
    }


    /**
     * Get allowed maximum quota for a mailbox
     *
     * @param string $domain
     * @param int $current_user_quota (in bytes)
     * @return int allowed maximum quota (in MB)
     */
    protected function allowed_quota($domain, $current_user_quota)
    {
        if (!Config::bool('quota')) {
            return 0; # quota disabled means no limits - no need for more checks
        }

        $domain_properties = get_domain_properties($domain);

        $tMaxquota = $domain_properties['maxquota'];

        if (Config::bool('domain_quota') && $domain_properties['quota']) {
            $dquota = $domain_properties['quota'] - $domain_properties['total_quota'] + divide_quota($current_user_quota);
            if ($dquota < $tMaxquota) {
                $tMaxquota = $dquota;
            }

            if ($tMaxquota == 0) {
                $tMaxquota = $dquota;
            }
        }
        return $tMaxquota;
    }


    /**
     * Called after a mailbox has been created or edited in the DBMS.
     *
     * @return boolean success/failure status
     */
    protected function mailbox_post_script()
    {
        if ($this->new) {
            $cmd = Config::read_string('mailbox_postcreation_script');
            $warnmsg = Config::Lang('mailbox_postcreate_failed');
        } else {
            $cmd = Config::read_string('mailbox_postedit_script');
            $warnmsg = Config::Lang('mailbox_postedit_failed');
        }

        if ($this->new) {
            $cmd_pw = Config::read('mailbox_postpassword_script');
            $warnmsg_pw = Config::Lang('mailbox_postpassword_failed');
        }

        if (empty($cmd) && empty($cmd_pw)) {
            return true;
        } # nothing to do

        list(/*NULL*/, $domain) = explode('@', $this->id);
        $quota = $this->values['quota'];

        if (empty($this->id) || empty($domain) || empty($this->values['maildir'])) {
            trigger_error('In ' . __FUNCTION__ . ': empty username, domain and/or maildir parameter', E_USER_ERROR);
            return false;
        }

        $cmdarg1 = escapeshellarg($this->id);
        $cmdarg2 = escapeshellarg($domain);
        $status = true;

        if (!empty($cmd)) {
            $cmdarg3 = escapeshellarg($this->values['maildir']);
            if ($quota <= 0) {
                $quota = 0;
            } # TODO: check if this is correct behaviour
            $cmdarg4 = escapeshellarg("" . $quota);
            $command = "$cmd $cmdarg1 $cmdarg2 $cmdarg3 $cmdarg4";
            $retval = 0;
            $output = array();
            $firstline = '';
            $firstline = exec($command, $output, $retval);
            if (0 != $retval) {
                error_log("Running $command yielded return value=$retval, first line of output=$firstline");
                $this->errormsg[] .= $warnmsg;
                $status = false;
            }
        }

        if (!empty($cmd_pw)) {
            // Use proc_open call to avoid safe_mode problems and to prevent showing plain password in process table
            $spec = array(
                0 => array("pipe", "r"), // stdin
                1 => array("pipe", "w"), // stdout
            );

            $command = "$cmd_pw $cmdarg1 $cmdarg2 2>&1";

            $proc = proc_open($command, $spec, $pipes);

            if (!$proc) {
                error_log("can't proc_open $cmd_pw");
                $this->errormsg[] .= $warnmsg_pw;
                $status = false;
            } else {
                // Write passwords through pipe to command stdin -- provide old password, then new password.
                fwrite($pipes[0], "\0", 1);
                fwrite($pipes[0], $this->values['password'] . "\0", 1 + strlen($this->values['password']));
                $output = stream_get_contents($pipes[1]);
                fclose($pipes[0]);
                fclose($pipes[1]);

                $retval = proc_close($proc);

                if (0 != $retval) {
                    error_log("Running $command yielded return value=$retval, output was: " . json_encode($output));
                    $this->errormsg[] .= $warnmsg_pw;
                    $status = false;
                }
            }
        }

        return $status;
    }

    /**
     * Called after a mailbox has been deleted
     *
     * @return boolean true on success, false on failure
     * also adds a detailed error message to $this->errormsg[]
     */
    protected function mailbox_postdeletion()
    {
        $cmd = Config::read_string('mailbox_postdeletion_script');

        if (empty($cmd)) {
            return true;
        }

        list(/*NULL*/, $domain) = explode('@', $this->id);

        if (empty($this->id) || empty($domain)) {
            $this->errormsg[] = 'Empty username and/or domain parameter in mailbox_postdeletion';
            return false;
        }

        $cmdarg1 = escapeshellarg($this->id);
        $cmdarg2 = escapeshellarg($domain);
        $command = "$cmd $cmdarg1 $cmdarg2";
        $retval = 0;
        $output = array();
        $firstline = '';
        $firstline = exec($command, $output, $retval);
        if (0 != $retval) {
            error_log("Running $command yielded return value=$retval, first line of output=$firstline");
            $this->errormsg[] = 'Problems running mailbox postdeletion script!';
            return false;
        }

        return true;
    }


    /**
     * Effectively deprecated - see linked issues
     * @see https://github.com/postfixadmin/postfixadmin/issues/472
     * @see https://github.com/postfixadmin/postfixadmin/issues/812
     */
    protected function create_mailbox_subfolders()
    {
        // no longer implemented; code relied on deprecated PHP imap extension, output some sort of error message
        // if it looks like the installation used to support it.

        $create_mailbox_subdirs = Config::read('create_mailbox_subdirs');
        if (empty($create_mailbox_subdirs)) {
            return true;
        }

        error_log(__FILE__ . ' WARNING : PostfixAdmin no longer supports the imap folder population via config parameters, see https://github.com/postfixadmin/postfixadmin/issues/812');
        return true;
    }

    #TODO: more self explaining language strings!
}

/* vim: set expandtab softtabstop=4 tabstop=4 shiftwidth=4: */
