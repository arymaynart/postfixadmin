# Webmail permissions (mARTdesign)

PostfixAdmin stores, per mailbox, which webmail resources the user may use. The webmail
(mARTdesign's Roundcube fork, plugin `politicas_webmail`) reads them and obeys.

## Storage

Table `webmail_policy` (created by `upgrade_1856`), one row per configured key:

| Column | Meaning |
|---|---|
| `scope` | `mailbox` today; `domain` is reserved for per-domain defaults |
| `target` | the mailbox address (or, later, the domain) |
| `domain` | the domain of the target, so that deleting a domain removes its rows |
| `name` | the key (see below) |
| `value` | text; its meaning depends on the key |
| `created`, `modified` | timestamps |

Unique key: (`scope`, `target`, `name`). **No row means the default**, which is the behaviour
before this feature (everything allowed): nothing changes for a mailbox until an admin
configures it. Rows are removed with the mailbox (`MailboxHandler::delete()`) and with the
domain (`DomainHandler::delete()`).

The admin area shows the keys in the mailbox form (superadmins and the domain's admins). The
code is in `model/WebmailPolicy.php` (catalog, validation, read, write) and
`model/MailboxHandler.php` (form fields).

**The screen** (since 22/12/2026; layout approved by Ary). The mailbox form has its own "Webmail
permissions" block (`templates/permissoes_webmail.tpl`, `public/permissoes-webmail.js`, section 11b
of `public/css/custom-ui.css`), described by `WebmailPolicy::FORM_GROUPS`. Groups are the tabs and
follow the areas of the webmail: Sending (the only one with a resource today), then Downloads,
Filters, Identities, Contacts and Account as resources arrive; a group shows only with an item in
it. Tabs follow the brand design system (text with a 3 px underline in the brand orange) and never
scroll: those that do not fit go to a square "more" button (three vertical dots) that opens a menu,
and the open tab always stays in the strip. Each resource is a switch ("on" = allowed) with its name
and a short description and, when it has settings, a gear that opens them in a dialog (what
turning it off does not reach is said there). The form field keeps its own meaning
(`webmail_forward_external` = 1 blocks): a hidden input before the switch posts the "off" value and
the checked switch posts the "on" value after it, and PHP keeps the last value of a name. So the
command line, the tests and a form opened before an update all agree. "Apply" in the dialog only
prepares the change; the mailbox "Save" writes it. Without JavaScript the tabs wrap instead of
scrolling, every panel shows and the settings stay in the block, as they do after a validation
error. `public/edit.php` passes the groups to the template (and the script's file date, against the
30-day static cache) and the fields they show are left out of the generic list.

## Keys

| Key | Values | Default (no row) | Safe value | What the webmail does |
|---|---|---|---|---|
| `forward.external` | `allow`, `block` | `allow` | `block` | With `block`, the mailbox cannot send whole messages automatically outside its own domain and the allowed domains: Sieve `redirect` (with or without `:copy`) in filters and in the Forward section (on save and on activation), the Bcc of the identities, Reply-To (in the identities and typed when writing; also Mail-Reply-To and Mail-Followup-To) and "Resend" (bounce). Normal sending (compose, reply, forward with typed To/Cc/Bcc) is not affected. A redirect saved before the block keeps running until it is disabled or deleted (see the README of the webmail plugin). |
| `forward.allowed_domains` | domains, one per line (lower case, ASCII/punycode, no `@`; at most 50) | empty | empty | Extra domains accepted when `forward.external` is `block` (exact domains: subdomains are not included). The mailbox's own domain is always accepted. |

The **safe value** is what the webmail must assume when it cannot read the table (database
down, wrong grant): a failure must never open a door that an admin closed. Any stored value of
`forward.external` other than `allow` counts as `block`, in the panel and in the webmail.

**Writing.** Several screens save a mailbox with the values they have just read (batch password
change, password recovery, any edit). `WebmailPolicy::saveFromForm()` reads the table again and
writes only the keys whose value really changes, in one transaction; if that read fails, it writes
nothing and the form shows an error (the mailbox itself is saved). If the table changed after the form was
opened (another admin), a form whose webmail fields were not touched writes nothing, and one whose
fields were changed is refused with a message; nothing is written either way. International
domains are stored in ASCII (punycode) and shown in Unicode. Every change is logged with the
action `edit_webmail_policy` ("edit webmail permissions" in the panel log; "alterar permissões do webmail" in Portuguese), with the new values.

## Adding a key

1. Add it to `WebmailPolicy::CATALOG` and, if it needs a form field, to
   `MailboxHandler::initStruct()` (with `not_in_db = 1`), `WebmailPolicy::canonical()`,
   `WebmailPolicy::fingerprint()`, `WebmailPolicy::formValuesFor()` and
   `WebmailPolicy::saveFromForm()`, the `$webmail_fields_present` test in
   `MailboxHandler::postSave()`, plus the labels in `languages/en.lang` and `pt-br.lang`.
   To show it in the permissions block, add an item to `WebmailPolicy::FORM_GROUPS` (in an
   existing group, or in a new group, which becomes a new tab), with its texts in both languages.
   The hidden field `webmail_policy_read` (type `hidn`) carries `ok:<fingerprint>` of what the form
   showed, or `erro` after a failed read: a new key must enter the fingerprint, or a change made by
   another admin to it could be overwritten by an old form. In interactive `postfixadmin-cli`
   edits, fields whose name starts with `webmail_` are not asked (they are kept).
   Since this change, `postfixadmin-cli <module> add|update` (every module, not only mailboxes)
   prints the errors of a save that worked only in part and exits with 1 (before, it printed only
   the success message and exited with 0).
2. Document it in the table above.
3. Make the webmail obey it (plugin `politicas_webmail` in the Roundcube fork).

No new migration is needed: the table holds any key.
