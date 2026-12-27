<?php
/**
 * mARTdesign: account migrations by IMAP (model/MailboxMigration.php). Super administrators only.
 *  GET  (list) | ?acao=nova | ?acao=editar&id= | ?acao=autorizar&id= (Microsoft code)
 *  POST acao = salvar | cancelar | copiar | remover | codigo | verificar (JSON)
 */

require_once('common.php');
require_once(dirname(__DIR__) . '/model/MailboxMigration.php');

authentication_require_role('global-admin');

$smarty = PFASmarty::getInstance();
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$acao = $post ? safepost('acao') : safeget('acao');
$id = (int) ($post ? safepost('id') : safeget('id'));
$row = $id > 0 ? MailboxMigration::find($id) : null;

function mig_volta(string $para = 'migracoes.php'): void
{
    header("Location: $para");
    exit;
}

if ($post) {
    if (!isset($_SESSION['PFA_token']) || !hash_equals((string) $_SESSION['PFA_token'], safepost('token'))) {
        pfa_handle_invalid_token();
    }

    if ($acao === 'salvar') {
        if (!MailboxMigration::ready() || ($id > 0 && $row === null)) {
            flash_error(Config::lang($row === null && $id > 0 ? 'pMig_nao_existe' : 'pMig_sem_chave'));
            mig_volta();
        }
        $r = MailboxMigration::validate($_POST, $row);
        if (!$r['errors']) {
            try {
                $novo = MailboxMigration::save($r['values'], $r['secret'], $row);
            } catch (Throwable $e) {
                error_log('migracoes.php: ' . $e->getMessage());
                flash_error(Config::lang('pMig_erro_salvar'));
                mig_volta();
            }
            if ($novo === 0) {
                flash_error(Config::lang('pMig_ja_comecou'));
                mig_volta();
            }
            unset($_SESSION['pfa_mig'][$id]);
            db_log($r['values']['domain'], 'migration', $r['values']['src_email'] . ' > ' . $r['values']['username']);
            if ($r['values']['auth'] === 'xoauth2') {
                mig_volta("migracoes.php?acao=autorizar&id=$novo");
            }
            flash_info(MailboxMigration::text('pMig_salva', $r['values']['src_email']));
            mig_volta();
        }
        $form = $r['values'];
        if ($r['values']['provider'] === 'imap') {
            $form['src_port'] = safepost('src_port');
        }
        $erros = array_map([Config::class, 'lang'], $r['errors']);
        if ($r['values']['provider'] !== 'outlook' && !isset($erros['src_secret']) && $r['secret'] !== '') {
            $erros['src_secret'] = Config::lang('pMig_val_senha_de_novo'); // a password never goes back to the page
        }
        $acao = $row === null ? 'nova' : 'editar';
    } elseif ($acao === 'verificar') {
        $s = $_SESSION['pfa_mig'][$id] ?? null;
        $r = 'expirou';
        if (is_array($s) && $s['expires'] > time()) {
            $r = $s['proxima'] > time() ? 'pendente' : MailboxMigration::deviceCheck($id, $s['device_code']);
            $_SESSION['pfa_mig'][$id]['proxima'] = time() + $s['interval'] - 1;
        }
        if ($r === 'ok') {
            unset($_SESSION['pfa_mig'][$id]);
            db_log((string) $row['domain'], 'migration', $row['src_email'] . ' > ' . $row['username'] . ' (Microsoft)');
            flash_info(MailboxMigration::text('pMig_salva', $row['src_email']));
        }
        if ($r !== 'ok' && $r !== 'pendente') {
            unset($_SESSION['pfa_mig'][$id]); // a dead code never shows again as a good one
        }
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(['r' => $r, 'texto' => $r === 'ok' || $r === 'pendente' ? '' : Config::lang("pMig_ms_$r")]);
        exit;
    } elseif ($acao === 'codigo') {
        unset($_SESSION['pfa_mig'][$id]);
        mig_volta("migracoes.php?acao=autorizar&id=$id");
    } else {
        $ok = match ($acao) {
            'cancelar' => MailboxMigration::cancel($id),
            'copiar' => MailboxMigration::again($id),
            'remover' => MailboxMigration::remove($id),
            default => false,
        };
        if ($ok && $row !== null) {
            db_log((string) $row['domain'], 'migration', $row['src_email'] . ' > ' . $row['username'] . " ($acao)");
            flash_info(MailboxMigration::text("pMig_feito_$acao", $row['src_email']));
        } else {
            flash_error(Config::lang('pMig_mudou'));
        }
        mig_volta();
    }
}

if (in_array($acao, ['editar', 'autorizar'], true) && $row === null) {
    flash_error(Config::lang('pMig_nao_existe'));
    mig_volta();
}

if ($acao === 'autorizar') {
    if ($row['auth'] !== 'xoauth2' || !in_array($row['status'], ['authorizing', 'error'], true)) {
        mig_volta();
    }
    $s = $_SESSION['pfa_mig'][$id] ?? null;
    if (!is_array($s) || $s['expires'] < time() + 60) {
        $s = MailboxMigration::deviceCode();
        if ($s === null) {
            flash_error(Config::lang('pMig_ms_sem_codigo'));
            mig_volta();
        }
        $_SESSION['pfa_mig'][$id] = $s + ['proxima' => 0];
    }
    $smarty->assign('mig_codigo', ['id' => $id, 'codigo' => $s['user_code'], 'uri' => $s['uri'], 'ate' => date('H:i', $s['expires']), 'intervalo' => $s['interval'], 'email' => $row['src_email'],
        'mensagem' => MailboxMigration::text('pMig_ms_mensagem', $s['uri'], $s['user_code'], $row['src_email'], date('H:i', $s['expires']))]);
    $tela = 'codigo';
} elseif ($acao === 'nova' || $acao === 'editar') {
    if ($acao === 'editar' && !isset($form) && !in_array($row['status'], ['waiting', 'authorizing', 'error'], true)) {
        flash_error(Config::lang('pMig_mudou'));
        mig_volta();
    }
    $form ??= $row ?? ['provider' => 'imap', 'src_port' => 993, 'src_security' => 'ssl'];
    unset($form['src_secret']);
    $erros ??= [];
    // an error of the copy shows next to the field that solves it
    if ($acao === 'editar' && !$erros && $row['status'] === 'error' && MailboxMigration::errorAction((string) $row['error_code'], (string) $row['auth'], (string) $row['provider']) === 'corrigir') {
        $campo = $form['provider'] !== 'imap' ? 'src_secret' : match ($row['error_code']) {
            'servidor', 'servidor_interno', 'certificado' => 'src_server', 'porta' => 'src_port', 'seguranca', 'sem_starttls' => 'src_security', default => 'src_secret',
        };
        $erros[$campo] = Config::lang('pMig_erro_' . $row['error_code']);
    }
    $smarty->assign('mig_form', $form + ['src_email' => '', 'src_server' => '', 'src_user' => '', 'username' => '']);
    $smarty->assign('mig_erros', $erros);
    $smarty->assign('mig_id', $row === null ? 0 : $id);
    $smarty->assign('mig_contas', array_column(db_query_all('SELECT username FROM ' . table_by_key('mailbox') . ' ORDER BY username'), 'username'));
    $smarty->assign('mig_microsoft', MailboxMigration::microsoftReady());
    $tela = 'form';
} else {
    $linhas = MailboxMigration::listing();
    $smarty->assign('mig_linhas', $linhas);
    $smarty->assign('mig_viva', (bool) array_filter($linhas, fn ($l) => in_array($l['status'], ['waiting', 'copying'], true)));
    $tela = 'lista';
}
$smarty->assign('mig_pronta', MailboxMigration::ready());
$smarty->assign('mig_tela', $tela);
$smarty->assign('smarty_template', 'migracoes');
$smarty->display('index.tpl');
