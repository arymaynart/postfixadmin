<?php

/**
 * Clean URL Router / Front Controller for PostfixAdmin.
 *
 * Activated opt-in via $CONF['clean_urls'] = 'YES' and public/router.php.
 * Keeps 100% backwards compatibility when disabled ($CONF['clean_urls'] = 'NO').
 */
class Router
{
    /** @var array<string, string> Static admin routes: clean path => script under public/ */
    private const ADMIN_ROUTES = [
        '/'                => 'index.php',
        '/login'           => 'login.php',
        '/login-mfa'       => 'login-mfa.php',
        '/main'            => 'main.php',
        '/virtual'         => 'list-virtual.php',
        '/sendmail'        => 'sendmail.php',
        '/broadcast'       => 'broadcast-message.php',
        '/viewlog'         => 'viewlog.php',
        '/backup'          => 'backup.php',
        '/vacation'        => 'vacation.php',
        '/totp'            => 'totp.php',
        '/totp-exceptions' => 'totp-exceptions.php',
        '/app-passwords'   => 'app-passwords.php',
        '/password-recover' => 'password-recover.php',
        '/password-change' => 'password-change.php',
        '/setup'           => 'setup.php',
        '/xmlrpc'          => 'xmlrpc.php',
        '/delete'          => 'delete.php',
        '/editactive'      => 'editactive.php',
        '/trocar-senhas'   => 'trocar-senhas.php',
        '/migracoes'       => 'migracoes.php',
    ];

    /** @var array<string, string> Static user routes: clean path => script under public/users/ */
    private const USER_ROUTES = [
        '/users'                  => 'index.php',
        '/users/login'            => 'login.php',
        '/users/login-mfa'        => 'login-mfa.php',
        '/users/main'             => 'main.php',
        '/users/password'         => 'password.php',
        '/users/edit-alias'       => 'edit-alias.php',
        '/users/vacation'         => 'vacation.php',
        '/users/totp'             => 'totp.php',
        '/users/totp-exceptions'  => 'totp-exceptions.php',
        '/users/app-passwords'    => 'app-passwords.php',
        '/users/password-recover' => 'password-recover.php',
        '/users/password-change'  => 'password-change.php',
    ];

    /** @var array<string, string> Reverse map for admin script => clean path */
    private const ADMIN_SCRIPT_TO_ROUTE = [
        'index.php'             => '/',
        'login.php'             => '/login',
        'login-mfa.php'         => '/login-mfa',
        'main.php'              => '/main',
        'list-virtual.php'      => '/virtual',
        'sendmail.php'          => '/sendmail',
        'broadcast-message.php' => '/broadcast',
        'viewlog.php'           => '/viewlog',
        'backup.php'            => '/backup',
        'vacation.php'          => '/vacation',
        'totp.php'              => '/totp',
        'totp-exceptions.php'   => '/totp-exceptions',
        'app-passwords.php'     => '/app-passwords',
        'password-recover.php'  => '/password-recover',
        'password-change.php'   => '/password-change',
        'setup.php'             => '/setup',
        'xmlrpc.php'            => '/xmlrpc',
        'delete.php'            => '/delete',
        'editactive.php'        => '/editactive',
        'trocar-senhas.php'     => '/trocar-senhas',
        'migracoes.php'         => '/migracoes',
        'list.php'              => '/list',
        'edit.php'              => '/edit',
    ];

    /** @var array<string, string> Reverse map for user script => clean path */
    private const USER_SCRIPT_TO_ROUTE = [
        'index.php'            => '/users',
        'login.php'            => '/users/login',
        'login-mfa.php'        => '/users/login-mfa',
        'main.php'             => '/users/main',
        'password.php'         => '/users/password',
        'edit-alias.php'       => '/users/edit-alias',
        'vacation.php'         => '/users/vacation',
        'totp.php'             => '/users/totp',
        'totp-exceptions.php'  => '/users/totp-exceptions',
        'app-passwords.php'    => '/users/app-passwords',
        'password-recover.php' => '/users/password-recover',
        'password-change.php'  => '/users/password-change',
    ];

    /** @var array<string, list<string>> Passing choices, kept in the session: never in an address */
    private const PASSING_PARAMS = [
        'list-virtual.php' => ['limit', 'search', 'go'],
        'list.php'         => ['search', 'searchmode', 'reset_search', 'go'],
        'viewlog.php'      => ['page', 'go'],
    ];

    private static bool $currentUserContext = false;
    private static string $currentBasePath = '';

    /**
     * Normalize optional base path (e.g. '' or '/postfixadmin').
     */
    public static function normalizeBasePath(string $basePath): string
    {
        $basePath = trim($basePath);
        if ($basePath === '' || $basePath === '/') {
            return '';
        }
        return '/' . trim($basePath, '/');
    }

    /**
     * Safely extract an uncommented $CONF['base_url_path'] assignment from a PHP config snippet.
     */
    public static function extractBaseUrlPathFromSnippet(string $snippet): string
    {
        if (preg_match('/^\s*\$CONF\s*\[\s*[\'"]base_url_path[\'"]\s*\]\s*=\s*[\'"]([^\'"]*)[\'"]\s*;/m', $snippet, $m)) {
            return self::normalizeBasePath($m[1]);
        }
        return '';
    }

    /**
     * Whether a $CONF['users_area'] value keeps the users area on. Only true, 'YES' or
     * 'TRUE' (any case, surrounding spaces ignored) keep it on; any other value (including
     * 'NO', false, 0 and typos) switches it off, without raising an error. A missing key
     * ($present = false) keeps the default of config.inc.php: on.
     *
     * @param mixed $value
     */
    public static function usersAreaEnabledValue(bool $present, $value): bool
    {
        if (!$present || $value === true) {
            return true;
        }
        if (is_string($value)) {
            $v = strtoupper(trim($value));
            return $v === 'YES' || $v === 'TRUE';
        }
        return false;
    }

    /**
     * Whether the last uncommented $CONF['users_area'] assignment that starts a line in a PHP
     * config snippet switches the users area off, with the same rule as usersAreaEnabledValue()
     * (only YES/TRUE/true keep it on). No assignment: the area stays on.
     * Write the key in the simple form ($CONF['users_area'] = 'NO';) in config.local.php;
     * common.php checks the real value again with the full configuration.
     */
    public static function isUsersAreaDisabledInSnippet(string $snippet): bool
    {
        if (preg_match_all('/^\s*\$CONF\s*\[\s*[\'"]users_area[\'"]\s*\]\s*=\s*(.+?)\s*;/m', $snippet, $m)) {
            $raw = trim((string) end($m[1]));
            if (preg_match('/^([\'"])(.*)\1$/s', $raw, $q)) {
                return !self::usersAreaEnabledValue(true, $q[2]);
            }
            return strtolower($raw) !== 'true';
        }
        return false;
    }

    /**
     * Whether a web request belongs to the users area. Three tests, so that nothing reaches
     * the area while it is switched off:
     *  - the raw request URI contains "/users/" anywhere, query string included: this is how
     *    the scripts shared with the admin area (users/password-change.php and
     *    users/password-recover.php) choose the users context;
     *  - the decoded path, before the query string, is "/users" or below it (after the base
     *    path), so "//users", "/users%2Flogin" and the like are caught too;
     *  - the script being run lives in public/users/ (direct requests, without the router).
     */
    public static function isUsersAreaRequest(string $rawRequestUri, string $scriptFilename = '', string $basePath = ''): bool
    {
        if (strpos($rawRequestUri, '/users/') !== false) {
            return true;
        }

        $rawPath = explode('?', $rawRequestUri, 2)[0];
        if (self::isUserContextPath(rawurldecode($rawPath), $basePath)) {
            return true;
        }

        $scriptDir = dirname(str_replace('\\', '/', $scriptFilename));
        return $scriptFilename !== '' && basename($scriptDir) === 'users';
    }

    /**
     * Whether a request path (without the query string) belongs to the users area:
     * "/users" or anything below "/users/", after the optional base path. Covers clean
     * URLs ("/users/login") and direct script paths ("/users/login.php").
     */
    public static function isUserContextPath(string $requestPath, string $basePath = ''): bool
    {
        $base = self::normalizeBasePath($basePath);
        $path = (string) preg_replace('#/+#', '/', '/' . ltrim($requestPath, '/'));

        if ($base !== '') {
            if (strpos($path, $base . '/') !== 0) {
                return false;
            }
            $path = substr($path, strlen($base));
        }

        return $path === '/users' || strpos($path, '/users/') === 0;
    }

    /**
     * Resolve an incoming clean URL path to a target script and route parameters.
     *
     * @return array{script: string, user_context: bool, params: array<string, string>}|null
     */
    public static function resolve(string $requestPath, string $basePath = ''): ?array
    {
        if (strpos($requestPath, "\0") !== false || strpos($requestPath, '..') !== false) {
            return null;
        }

        $base = self::normalizeBasePath($basePath);
        $path = $requestPath;

        if ($base !== '') {
            if ($path === $base) {
                $path = '/';
            } elseif (strpos($path, $base . '/') === 0) {
                $path = substr($path, strlen($base));
            } else {
                return null;
            }
        }

        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        // Exact user routes
        if (isset(self::USER_ROUTES[$path])) {
            return [
                'script'       => self::USER_ROUTES[$path],
                'user_context' => true,
                'params'       => [],
            ];
        }

        // Exact admin routes
        if (isset(self::ADMIN_ROUTES[$path])) {
            return [
                'script'       => self::ADMIN_ROUTES[$path],
                'user_context' => false,
                'params'       => [],
            ];
        }

        // Parameterized admin routes: /list/{table}, /edit/{table}, /editactive/{table}, /delete/{table}
        if (preg_match('#^/(list|edit|editactive|delete)/([a-z]+)$#', $path, $m)) {
            return [
                'script'       => $m[1] . '.php',
                'user_context' => false,
                'params'       => ['table' => $m[2]],
            ];
        }

        // mARTdesign (22/12/2026): what identifies the screen goes in the path (DOCUMENTS/CLEAN_URLS.md).
        // Generated with a trailing slash, so a path never ends in a domain: many web servers block
        // paths ending in .ht, .pl, .py, .sh or .zip, which are also real top-level domains.
        $seg = '([^/]+)';
        $routes = [
            // /virtual/{domain}/{tab}/ and /virtual/{domain}/
            ['#^/virtual/' . $seg . '(?:/([a-z_]+))?$#', 'list-virtual.php', ['domain', 'tab'], ['domain' => 'domain']],
            // /edit/{table}/new/{domain}/ and /edit/{table}/new/ (create)
            ['#^/edit/([a-z]+)/new(?:/' . $seg . ')?$#', 'edit.php', ['table', 'domain'], ['domain' => 'domain']],
            // /edit/{table}/{id}/ (edit)
            ['#^/edit/([a-z]+)/' . $seg . '$#', 'edit.php', ['table', 'edit'], ['edit' => 'id']],
            // /list/{table}/csv/ and /list/{table}/{domain}/csv/ (file to download, read only)
            ['#^/list/([a-z]+)/(csv)$#', 'list.php', ['table', 'output'], []],
            ['#^/list/([a-z]+)/' . $seg . '/(csv)$#', 'list.php', ['table', 'domain', 'output'], ['domain' => 'domain']],
            // /list/{table}/{admin address}/ (the list as that admin sees it) and /list/{table}/{domain}/
            ['#^/list/([a-z]+)/([^/]+(?:@|%40)[^/]+)$#i', 'list.php', ['table', 'username'], ['username' => 'address']],
            ['#^/list/([a-z]+)/' . $seg . '$#', 'list.php', ['table', 'domain'], ['domain' => 'domain']],
            // /viewlog/{domain}/
            ['#^/viewlog/' . $seg . '$#', 'viewlog.php', ['fDomain'], ['fDomain' => 'domain']],
            // /vacation/{address}/
            ['#^/vacation/' . $seg . '$#', 'vacation.php', ['username'], ['username' => 'address']],
            // /migracoes/nova/, /migracoes/editar/{number}/ and /migracoes/autorizar/{number}/
            ['#^/migracoes/(nova)$#', 'migracoes.php', ['acao'], []],
            ['#^/migracoes/(editar|autorizar)/([0-9]{1,10})$#', 'migracoes.php', ['acao', 'id'], []],
        ];
        foreach ($routes as [$regex, $script, $names, $checks]) {
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            $params = [];
            foreach ($names as $i => $name) {
                if (!isset($m[$i + 1]) || $m[$i + 1] === '') {
                    continue;
                }
                $value = rawurldecode($m[$i + 1]);
                $kind = $checks[$name] ?? null;
                if ($kind !== null && !self::isSegmentValue($value, $kind)) {
                    return null;
                }
                $params[$name] = $value;
            }
            return [
                'script'       => $script,
                'user_context' => false,
                'params'       => $params,
            ];
        }

        return null;
    }

    /**
     * Whether a decoded path segment is acceptable as a domain, a mailbox/alias address or another id.
     * Never a slash, a NUL or a control character; never "." or ".." or starting with a dot.
     */
    public static function isSegmentValue(string $value, string $kind): bool
    {
        if ($value === '' || strlen($value) > 320 || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $value) || $value[0] === '.') {
            return false;
        }
        $domain = '(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z0-9-]{2,63}';
        switch ($kind) {
            case 'domain':
                return (bool) preg_match('/^' . $domain . '$/', $value);
            case 'address':
                return (bool) preg_match('/^[^@\s]+@' . $domain . '$/', $value);
            default: // 'id': any other record key (mailbox, alias, domain, admin, a number)
                return $value !== 'new' && !preg_match('/\s/', $value);
        }
    }

    /**
     * A path segment for a value: percent-encoded, keeping "@" and "+" readable (both are valid in a path).
     */
    private static function segment(string $value): string
    {
        return strtr(rawurlencode($value), ['%40' => '@', '%2B' => '+']);
    }

    /**
     * Move the parameters that identify the screen from the query into the path, with a trailing slash.
     * Returns the path to append to the route ('' when nothing moves); $params keeps the rest.
     *
     * @param array<string, mixed> $params
     */
    private static function identityPath(string $script, array &$params, string $table = ''): string
    {
        $str = static function ($v): ?string {
            return is_string($v) && $v !== '' ? $v : null;
        };
        switch ($script) {
            case 'list-virtual.php':
                $domain = $str($params['domain'] ?? null);
                if ($domain === null || !self::isSegmentValue($domain, 'domain')) {
                    return '';
                }
                unset($params['domain']);
                $path = '/' . self::segment($domain);
                $tab = $str($params['tab'] ?? null);
                if ($tab !== null && preg_match('/^[a-z_]+$/', $tab)) {
                    $path .= '/' . $tab;
                    unset($params['tab']);
                }
                return $path . '/';
            case 'edit.php':
                if ($table === 'adminpassword') { // the admin's own password: nothing is created
                    return '/';
                }
                $id = $str($params['edit'] ?? null);
                if ($id !== null && self::isSegmentValue($id, 'id')) {
                    unset($params['edit']);
                    return '/' . self::segment($id) . '/';
                }
                if ($id !== null) {
                    return '';
                }
                $domain = $str($params['domain'] ?? null);
                if ($domain !== null && self::isSegmentValue($domain, 'domain')) {
                    unset($params['domain']);
                    return '/new/' . self::segment($domain) . '/';
                }
                return '/new/';
            case 'list.php':
                $path = '/';
                $domain = $str($params['domain'] ?? null);
                $username = $str($params['username'] ?? null);
                if ($domain === null) {
                    unset($params['domain']); // an empty "domain=" means no domain
                }
                if ($domain !== null && self::isSegmentValue($domain, 'domain')) {
                    unset($params['domain']);
                    $path .= self::segment($domain) . '/';
                } elseif ($domain === null && $username !== null && ($params['output'] ?? '') === '' && self::isSegmentValue($username, 'address')) {
                    unset($params['username']);
                    $path .= self::segment($username) . '/';
                }
                if (($params['output'] ?? null) === 'csv') {
                    unset($params['output']);
                    $path .= 'csv/';
                }
                return $path;
            case 'migracoes.php':
                $action = $str($params['acao'] ?? null);
                $id = $params['id'] ?? null;
                if ($action === 'nova') {
                    unset($params['acao']);
                    return '/nova/';
                }
                if (in_array($action, ['editar', 'autorizar'], true) && is_string($id) && preg_match('/^[0-9]{1,10}\z/', $id)) {
                    unset($params['acao'], $params['id']);
                    return '/' . $action . '/' . $id . '/';
                }
                return '';
            case 'viewlog.php':
                $domain = $str($params['fDomain'] ?? null);
                if ($domain !== null && self::isSegmentValue($domain, 'domain')) {
                    unset($params['fDomain']);
                    return '/' . self::segment($domain) . '/';
                }
                return '';
            case 'vacation.php':
                $address = $str($params['username'] ?? null);
                if ($address !== null && self::isSegmentValue($address, 'address')) {
                    unset($params['username']);
                    return '/' . self::segment($address) . '/';
                }
                return '';
        }
        return '';
    }

    /**
     * The canonical clean URL of a GET request to one of the screens whose identity now lives in the path
     * (list-virtual, list, edit, viewlog, vacation, migracoes), or null when the request already is canonical or is not
     * one of them. Used by public/router.php to answer old addresses ("?domain=...&tab=...") with a 301.
     *
     * @param array<string, mixed> $routeParams parameters taken from the path
     * @param array<string, mixed> $query       the query string, decoded ($_GET before the route params)
     */
    public static function canonicalRedirect(string $script, array $routeParams, array $query, string $requestUri, string $basePath = ''): ?string
    {
        if (!in_array($script, ['list-virtual.php', 'list.php', 'edit.php', 'viewlog.php', 'vacation.php', 'migracoes.php'], true)) {
            return null;
        }
        // the passing choices (search and page) live in the session: an old address that carries them opens
        // the screen without them
        foreach (self::PASSING_PARAMS[$script] ?? [] as $name) {
            unset($query[$name]);
        }
        $params = array_merge($query, $routeParams); // the path wins over the query
        $legacy = $script . (count($params) > 0 ? '?' . http_build_query($params) : '');
        $canonical = self::url($legacy, false, $basePath);
        if ($canonical === $legacy) {
            return null;
        }

        $reqPath = rawurldecode((string) (parse_url($requestUri, PHP_URL_PATH) ?: '/'));
        $reqQuery = [];
        parse_str((string) (parse_url($requestUri, PHP_URL_QUERY) ?: ''), $reqQuery);
        $canPath = rawurldecode((string) (parse_url($canonical, PHP_URL_PATH) ?: '/'));
        $canQuery = [];
        parse_str((string) (parse_url($canonical, PHP_URL_QUERY) ?: ''), $canQuery);

        if ($reqPath === $canPath && $reqQuery == $canQuery) {
            return null;
        }
        return $canonical;
    }

    /**
     * Convert a legacy PostfixAdmin URL (e.g. "edit.php?table=mailbox&domain=example.com")
     * into its clean URL equivalent (e.g. "/edit/mailbox?domain=example.com").
     */
    public static function url(string $legacyUrl, bool $userContext = false, string $basePath = ''): string
    {
        $trimmed = trim($legacyUrl);
        if (
            $trimmed === ''
            || $trimmed[0] === '#'
            || strpos($trimmed, '//') === 0
            || preg_match('/[\r\n]/', $trimmed)
            || preg_match('#^(?:https?:|mailto:|javascript:|data:)#i', $trimmed)
        ) {
            return $legacyUrl;
        }

        $base = self::normalizeBasePath($basePath);

        // Split fragment
        $fragment = '';
        $hashPos = strpos($trimmed, '#');
        if ($hashPos !== false) {
            $fragment = substr($trimmed, $hashPos);
            $trimmed = substr($trimmed, 0, $hashPos);
        }

        // Split query string (handle HTML-encoded &amp; safely when called from templates)
        $queryStr = '';
        $qPos = strpos($trimmed, '?');
        if ($qPos !== false) {
            $queryStr = substr($trimmed, $qPos + 1);
            $trimmed = substr($trimmed, 0, $qPos);
        }

        // Handle relative prefix like "../login.php" or "users/login.php"
        $targetUserContext = $userContext;
        $cleanScript = ltrim($trimmed, '/');

        if (strpos($cleanScript, '../') === 0) {
            $cleanScript = substr($cleanScript, 3);
            $targetUserContext = false;
        } elseif (strpos($cleanScript, 'users/') === 0) {
            $cleanScript = substr($cleanScript, 6);
            $targetUserContext = true;
        }

        // Only rewrite known PostfixAdmin .php scripts
        $map = $targetUserContext ? self::USER_SCRIPT_TO_ROUTE : self::ADMIN_SCRIPT_TO_ROUTE;
        if (!isset($map[$cleanScript])) {
            return $legacyUrl;
        }

        $route = $map[$cleanScript];

        // Promote ?table={name} into path segment for /list/{table}, /edit/{table}, /editactive/{table}, /delete/{table}
        $params = [];
        if ($queryStr !== '') {
            parse_str(html_entity_decode($queryStr, ENT_QUOTES, 'UTF-8'), $params);
        }

        if (
            !$targetUserContext
            && in_array($cleanScript, ['list.php', 'edit.php', 'editactive.php', 'delete.php'], true)
            && isset($params['table'])
            && is_string($params['table'])
            && preg_match('/^[a-z]+$/', $params['table'])
        ) {
            $route .= '/' . $params['table'];
            unset($params['table']);
            // mARTdesign: the record or the domain goes in the path too (edit and list)
            if (in_array($cleanScript, ['list.php', 'edit.php'], true)) {
                $route .= self::identityPath($cleanScript, $params, (string) substr($route, strrpos($route, '/') + 1));
            }
        } elseif (!$targetUserContext && in_array($cleanScript, ['list-virtual.php', 'viewlog.php', 'vacation.php', 'migracoes.php'], true)) {
            $route .= self::identityPath($cleanScript, $params);
        }

        $rebuiltQuery = count($params) > 0 ? '?' . http_build_query($params) : '';
        return $base . $route . $rebuiltQuery . $fragment;
    }

    /**
     * Rewrite legacy .php href/action links and relative asset paths in rendered HTML.
     * Preserves contents inside <textarea> and <script> elements untouched.
     */
    public static function rewriteHtml(string $html, bool $userContext = false, string $basePath = ''): string
    {
        $base = self::normalizeBasePath($basePath);

        // Preserve <textarea> and <script> blocks verbatim so user message content / inline JS is never altered
        $preserved = [];
        $tokenPrefix = '___PFA_ROUTER_PRESERVE_' . bin2hex(random_bytes(8)) . '_';
        $html = (string) preg_replace_callback(
            '#<(textarea|script)\b[^>]*>.*?</\1>#is',
            static function (array $m) use (&$preserved, $tokenPrefix): string {
                $key = $tokenPrefix . count($preserved) . '___';
                $preserved[$key] = $m[0];
                return $key;
            },
            $html
        );

        // 1. Rewrite href="..." and action="..." targeting PostfixAdmin .php endpoints
        $html = (string) preg_replace_callback(
            '/\b(href|action)\s*=\s*(["\'])([^"\']*\.php(?:\?[^"\']*)?(?:#[^"\']*)?)\2/i',
            static function (array $m) use ($userContext, $base): string {
                $attr = $m[1];
                $quote = $m[2];
                $rawUrl = $m[3];
                $rewritten = self::url($rawUrl, $userContext, $base);
                $escaped = htmlspecialchars($rewritten, ENT_QUOTES, 'UTF-8', false);
                return $attr . '=' . $quote . $escaped . $quote;
            },
            $html
        );

        // 2. Ensure relative static assets resolve from root on multi-segment clean URLs (/edit/mailbox, /users/main)
        $html = (string) preg_replace_callback(
            '/\b(src|href)\s*=\s*(["\'])(?:\.\.\/)?((?:css|images)\/[^"\']+|jquery-[^"\']+\.js)\2/i',
            static function (array $m) use ($base): string {
                return $m[1] . '=' . $m[2] . $base . '/' . $m[3] . $m[2];
            },
            $html
        );

        if (!empty($preserved)) {
            $html = strtr($html, $preserved);
        }

        return $html;
    }

    /**
     * Set active routing context and register Location header rewriter.
     */
    public static function setContext(bool $userContext, string $basePath = ''): void
    {
        self::$currentUserContext = $userContext;
        self::$currentBasePath = self::normalizeBasePath($basePath);
    }

    public static function isUserContext(): bool
    {
        return self::$currentUserContext;
    }

    public static function getBasePath(): string
    {
        return self::$currentBasePath;
    }

    /**
     * Register PHP header callback to rewrite "Location: *.php" redirects to clean URLs.
     */
    public static function registerLocationRewriter(bool $userContext, string $basePath = ''): void
    {
        self::setContext($userContext, $basePath);

        if (function_exists('header_register_callback')) {
            header_register_callback([self::class, 'rewriteLocationHeader']);
        }
    }

    /**
     * Callback invoked by PHP right before flushing response headers.
     */
    public static function rewriteLocationHeader(): void
    {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                $target = trim(substr($header, 9));
                if (preg_match('/[\r\n]/', $target)) {
                    break;
                }
                $rewritten = self::url($target, self::$currentUserContext, self::$currentBasePath);
                if ($rewritten !== $target && !preg_match('/[\r\n]/', $rewritten)) {
                    header('Location: ' . $rewritten, true);
                }
                break;
            }
        }
    }

    /**
     * Smarty output filter registered by PFASmarty when $CONF['clean_urls'] = 'YES'.
     *
     * @param string $source
     * @param mixed  $smarty
     * @return string
     */
    public static function smartyOutputFilter(string $source, $smarty): string
    {
        $userContext = self::$currentUserContext
            || (function_exists('authentication_has_role') && authentication_has_role('user'))
            || (isset($_SERVER['REQUEST_URI']) && preg_match('#/users(?:/|$)#', (string) $_SERVER['REQUEST_URI']) === 1);

        $basePath = self::$currentBasePath;
        if ($basePath === '' && class_exists('Config')) {
            $basePath = self::normalizeBasePath(Config::read_string('base_url_path'));
        }

        return self::rewriteHtml($source, $userContext, $basePath);
    }
}
