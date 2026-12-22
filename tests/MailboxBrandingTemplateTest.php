<?php

class MailboxBrandingTemplateTest extends \PHPUnit\Framework\TestCase
{
    public function testMailboxMenuUsesBrandLogoAndDedicatedTotpExceptionPage(): void
    {
        global $CONF;

        if (!defined('YES')) {
            define('YES', 'YES');
        }
        $session = $_SESSION ?? [];
        $host = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SESSION = ['sessid' => ['username' => 'user@example.com']];
        try {
            // mARTdesign: the texts are loaded as the panel loads them, English underneath the language
            // (the fork keeps its own texts, such as pLogin_title, in en and pt-br only)
            foreach (['en', 'es', 'pt-br'] as $language) {
                $PALANG = language_texts($language);
                $_SESSION['lang'] = $language;
                foreach (['YES', 'NO'] as $totp) {
                    $smarty = new \Smarty();
                    $smarty->setCompileDir(sys_get_temp_dir());
                    $smarty->setTemplateDir(__DIR__ . '/../templates');
                    $smarty->setConfigDir(__DIR__ . '/../configs');
                    $smarty->assign([
                        'CONF' => [
                            'theme_logo' => '../images/corporate-logo.png', 'theme_favicon' => '',
                            'theme_css' => '../css/bootstrap.css', 'theme_custom_css' => '',
                            'vacation' => 'YES', 'edit_alias' => 'YES', 'totp' => $totp,
                            'app_passwords' => 'NO', 'motd_user' => '', 'show_footer_text' => 'NO',
                        ],
                        'PALANG' => $PALANG, 'rel_path' => '../', 'version' => 'test',
                        'authentication_has_role' => ['user' => true, 'admin' => false, 'global_admin' => false],
                        'user_can_edit_mailbox_name' => false, 'tummVacationtext' => 'Vacation',
                        'smarty_template' => 'users_main',
                    ]);
                    $html = $smarty->fetch('index.tpl');
                    $document = new DOMDocument();
                    @$document->loadHTML($html);
                    $xpath = new DOMXPath($document);
                    self::assertSame(1, $xpath->query('//nav')->length);
                    // mARTdesign: the menu shows the brand logo (positive and negative versions, for the
                    // Creme and Carbono themes), not $CONF['theme_logo'], which upstream uses here
                    $brand = '//a[@class="navbar-brand"]/img';
                    self::assertSame(2, $xpath->query($brand)->length);
                    self::assertSame('../images/brand/martdesign-positivo-horizontal.svg', $xpath->query($brand . '[@class="mf-logo-pos"]')->item(0)->getAttribute('src'));
                    self::assertSame('../images/brand/martdesign-negativo-horizontal.svg', $xpath->query($brand . '[@class="mf-logo-neg"]')->item(0)->getAttribute('src'));
                    self::assertSame(0, $xpath->query('//img[@src="../images/corporate-logo.png"]')->length);
                    self::assertSame(1, $xpath->query('//*[@id="navbar"]')->length);
                    self::assertSame(1, $xpath->query('//button[@data-target="#navbar"]')->length);
                    self::assertSame($totp === 'YES' ? 2 : 0, $xpath->query('//a[@href="totp-exceptions.php"]')->length);
                    self::assertSame(0, $xpath->query('//a[contains(@href, "table=totpexception")]')->length);
                }
            }
        } finally {
            $_SESSION = $session;
            if ($host === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $host;
            }
        }
    }
}
