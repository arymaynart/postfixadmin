# Clean URLs (Front Controller Routing)

PostfixAdmin includes an optional front controller (`public/router.php` + `model/Router.php`) that replaces direct `*.php` URLs with clean extensionless routes and allows your web server to block external direct access to PHP files.

## Enabling Clean URLs

1. Add the following to `config.local.php`:

```php
$CONF['clean_urls'] = 'YES';
// Optional: if hosted under a subdirectory like https://example.com/postfixadmin
// $CONF['base_url_path'] = '/postfixadmin';
```

2. Configure your web server using one of the examples below.

---

## Route Mapping

### Admin Routes
| Clean URL | Target Script |
| :--- | :--- |
| `/login`, `/login-mfa`, `/main` | `login.php`, `login-mfa.php`, `main.php` |
| `/list/{table}/`, `/list/{table}/{domain}/`, `/list/{table}/{admin address}/` | `list.php?table=…`, plus `domain=…` or `username=…` |
| `/list/{table}/csv/`, `/list/{table}/{domain}/csv/` | `list.php?table=…&output=csv` |
| `/edit/{table}/new/`, `/edit/{table}/new/{domain}/` | `edit.php?table=…` (create), plus `domain=…` |
| `/edit/{table}/{id}/` *(e.g. `/edit/mailbox/user@example.com/`)* | `edit.php?table=…&edit=…` |
| `/editactive/{table}`, `/delete/{table}` | `editactive.php`, `delete.php` (POST only, with the form token) |
| `/virtual`, `/virtual/{domain}/`, `/virtual/{domain}/{mailbox\|alias\|alias_domain}/` | `list-virtual.php`, plus `domain=…` and `tab=…` |
| `/sendmail`, `/broadcast` | `sendmail.php`, `broadcast-message.php` |
| `/viewlog`, `/viewlog/{domain}/` | `viewlog.php`, plus `fDomain=…` |
| `/vacation/{address}/` | `vacation.php?username=…` |
| `/migracoes`, `/migracoes/nova/`, `/migracoes/{editar\|autorizar}/{number}/` | `migracoes.php` |
| `/backup` | `backup.php` (the download is POST only) |
| `/totp`, `/totp-exceptions`, `/app-passwords` | `totp.php`, `totp-exceptions.php`, `app-passwords.php` |
| `/password-recover`, `/password-change` | `password-recover.php`, `password-change.php` |
| `/setup`, `/xmlrpc` | `setup.php`, `xmlrpc.php` |

> **Security note:** `upgrade.php` is intentionally NOT exposed as a public route — database schema upgrades should be run authenticated via `/setup` (or CLI). In production, restrict `/setup` by IP (or return `404`) once installation/upgrade is complete.

**What goes where (mARTdesign):**

- What identifies the screen (table, domain, tab, record) goes in the path. The old addresses with `?` answer `301` with the new one.
- What is passing (search, page, selectors) arrives by POST, lives in the session and is answered with a `303` to the clean address.
- Anything that changes data, and the database download, is POST only, with the token in the form and never in the address.
- Paths with a domain or an address always end in `/`. Many web servers block paths that end in `.py`, `.pl`, `.sh`, `.zip` or `.ht`, which are also real top-level domains.
- In nginx, anchor any cache rule that looks for file extensions in `$request_uri` (`\.(css|js)(\?|$)`): an address such as `/edit/mailbox/ana.jsilva@example.com/` must not be cached as a `.js` file.

### End-User Routes (`/users/*`)
| Clean URL | Target Script |
| :--- | :--- |
| `/users`, `/users/login`, `/users/login-mfa`, `/users/main` | `users/index.php`, `users/login.php`, `users/login-mfa.php`, `users/main.php` |
| `/users/password`, `/users/edit-alias`, `/users/vacation` | `users/password.php`, `users/edit-alias.php`, `users/vacation.php` |
| `/users/totp`, `/users/totp-exceptions`, `/users/app-passwords` | `users/totp.php`, `users/totp-exceptions.php`, `users/app-passwords.php` |
| `/users/password-recover`, `/users/password-change` | `users/password-recover.php`, `users/password-change.php` |

---

## Nginx Configuration (Recommended — Blocks Direct `*.php` Access)

```nginx
server {
    listen 443 ssl;
    server_name mailadmin.example.com;
    root /var/www/postfixadmin/public;

    # Optional: restrict /setup to administrator IP or disable after initial setup
    location = /setup {
        # allow 203.0.113.10;
        # deny all;
        try_files /nonexistent /router.php$is_args$args;
    }

    # Rate-limit authentication and password recovery endpoints (adjust zone name to match nginx.conf)
    location ~ ^/(?:users/)?(?:login|login-mfa|password-recover|password-change)$ {
        limit_req zone=login burst=5 nodelay;
        try_files /nonexistent /router.php$is_args$args;
    }

    # Serve static files directly; route everything else through router.php
    location / {
        try_files $uri /router.php$is_args$args;
    }

    # Only allow internal dispatch to the front controller
    location = /router.php {
        internal;
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/mailadmin.sock;
    }

    # Block direct external requests to any *.php file (e.g. /edit.php, /setup.php, /upgrade.php)
    location ~ \.php$ {
        return 404;
    }
}
```

## Apache Configuration (`.htaccess` inside `public/`)

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Block direct external requests to *.php files (except internal rewrites to router.php)
    RewriteCond %{THE_REQUEST} \s/+[^\s]*\.php[\s?] [NC]
    RewriteRule ^ - [R=404,L]

    # Route all non-file requests to router.php
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ router.php [L,QSA]
</IfModule>
```
