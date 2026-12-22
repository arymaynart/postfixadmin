<?php

if (!is_file(dirname(__FILE__) . '/vendor/autoload.php')) {
    die("vendor/autoload.php is missing. Please run 'install.sh' or follow the instructions in INSTALL.TXT");
}

require_once(dirname(__FILE__) . '/vendor/autoload.php');

/**
 * Postfix Admin
 *
 * LICENSE
 * This source file is subject to the GPL license that is bundled with
 * this package in the file LICENSE.TXT.
 *
 * Further details on the project are available at https://github.com/postfixadmin/postfixadmin
 *
 * @license GNU GPL v2 or later.
 *
 * File: common.php
 * All pages should include this file - which itself sets up the necessary
 * environment and ensures other functions are loaded.
 */

// See: https://github.com/postfixadmin/postfixadmin/pull/541 - try and check if the user has a turkish locale and warn?
$old = setlocale(LC_ALL, 'C');
if (preg_match('/_TR/i', $old)) {
    error_log("WARNING: You may have a Turkish locale set; this breaks the loading of some libraries (Smarty) we depend upon.");
    // don't revert back to $old?
} else {
    setlocale(LC_ALL, $old); // revert back.
}

if (!defined('POSTFIXADMIN')) {
    define('POSTFIXADMIN', 1);

    if (!defined('POSTFIXADMIN_CLI')) { // postfixadmin-cli
        // this is the default; see also https://sourceforge.net/p/postfixadmin/bugs/347/
        session_cache_limiter('nocache');

        /**
         * @see https://github.com/postfixadmin/postfixadmin/issues/903
         */
        $cookie_params = session_get_cookie_params();
        $cookie_params['samesite'] = 'Strict';
        $cookie_params['httponly'] = true;
        // Is this worthwhile? a non https request will get a non 'secure' cookie.
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {
            $cookie_params['secure'] = true;
        }
        session_set_cookie_params($cookie_params);
        session_name('postfixadmin_session');
        session_start();

        if (empty($_SESSION['flash'])) {
            $_SESSION['flash'] = array();
        }

        // avoid clickjacking attacks?
        header('X-Frame-Options: DENY');
        // see https://github.com/postfixadmin/postfixadmin/issues/905
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:");
    }
}

$incpath = dirname(__FILE__);

if (!is_file("$incpath/config.inc.php")) {
    die("config.inc.php is missing!");
}

global $CONF;

require_once("$incpath/config.inc.php");


if (isset($CONF['configured']) && !defined('PHPUNIT_TEST')) {
    if ($CONF['configured'] == false) {
        die("Please edit config.local.php - change \$CONF['configured'] to true after specifying appropriate local settings (database_type etc)");
    }
}

Config::getInstance()->setAll($CONF);

// mARTdesign: the users area (/users/) can be switched off with $CONF['users_area'] = 'NO'
// (see config.inc.php). public/router.php already refuses those routes; this is the check
// that holds in every case: direct requests to public/users/*.php, the scripts shared with
// the admin area (which pick the users context when "/users/" appears anywhere in the
// request URI, query string included) and sessions opened in the users area before it was
// switched off (they are emptied here, and the request goes on as a fresh visitor, so an
// admin using the same browser is not turned away).
if (PHP_SAPI !== 'cli') {
    $pfaUsersAreaOn = Router::usersAreaEnabledValue(
        Config::has('users_area'),
        Config::has('users_area') ? Config::read('users_area') : null
    );
    if (!$pfaUsersAreaOn) {
        $pfaRoles = $_SESSION['sessid']['roles'] ?? [];
        if (is_array($pfaRoles) && in_array('user', $pfaRoles, true) && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = ['flash' => []];
            session_regenerate_id(true);
        }
        $pfaBasePath = Config::has('base_url_path') ? (string) Config::read('base_url_path') : '';
        if (Router::isUsersAreaRequest(
            (string) ($_SERVER['REQUEST_URI'] ?? ''),
            (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''),
            $pfaBasePath
        )) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo '404 Not Found';
            exit;
        }
    }
}

$PALANG = [];

require_once("$incpath/languages/language.php");
require_once("$incpath/functions.inc.php");

if (defined('POSTFIXADMIN_CLI')) {
    $language = 'en'; # TODO: make configurable or autodetect from locale settings
} else {
    $language = check_language(); # TODO: storing the language only at login instead of calling check_language() on every page would save some processor cycles ;-)
    $_SESSION['lang'] = $language;
}
# mARTdesign: English underneath the chosen language (a missing text shows in English, not empty);
# an empty or unknown language gives English alone
$PALANG = language_texts((string) $language);

if (!empty($CONF['language_hook']) && function_exists($CONF['language_hook'])) {
    $hook_func = $CONF['language_hook'];
    $PALANG = $hook_func($PALANG, $language);
}

Config::write('__LANG', $PALANG);

if (!defined('POSTFIXADMIN_CLI')) {
    if (!isset($PALANG)) {
        die("environment not setup correctly");
    }
    Smarty_Autoloader::register();
}

/* vim: set expandtab softtabstop=4 tabstop=4 shiftwidth=4: */
