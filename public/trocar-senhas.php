<?php
/**
 * mARTdesign: troca de senha em lote (troca_senha_obrigatoria/DESENHO.md, seção 6).
 *
 * Vem da lista de caixas (list-virtual), com as caixas marcadas em contas[].
 *  1. Confirmação: mostra as caixas e o que acontece com elas; guarda na sessão a lista e uma
 *     chave de uso único (recarregar ou reenviar não troca de novo).
 *  2. Troca (confirmar=1 + a chave): uma senha provisória diferente para cada caixa
 *     (generate_temp_password()), gravada pelo MailboxHandler, que marca a caixa
 *     (must_change_password = 1). O resultado aparece uma vez; a planilha é montada no navegador
 *     (public/senha-provisoria.js), só com domínio, conta de e-mail e senha (decisão do Ary, 06/12).
 *     Nenhuma senha vai para arquivo, sessão ou registro.
 * Superadministrador: qualquer domínio; administrador de domínio: só os dele (check_owner).
 */

require_once('common.php');

authentication_require_role('admin');

$CONF = Config::getInstance()->getAll();
$smarty = PFASmarty::getInstance();
$PALANG = $CONF['__LANG'];
$admin = authentication_get_username();
# back to the domain the list was showing, with its search and page (public/list-virtual.php)
$lote_volta = 'list-virtual.php';
if (safesession('list-virtual:domain') !== '') {
    $lote_volta .= '?' . http_build_query(['domain' => safesession('list-virtual:domain'), 'tab' => 'mailbox']);
}
$smarty->assign('lote_volta', $lote_volta);

// as senhas aparecem nesta página: nada de cache
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $lote_volta);
    exit;
}

if (!isset($_SESSION['PFA_token']) || !hash_equals((string)$_SESSION['PFA_token'], safepost('token'))) {
    pfa_handle_invalid_token();
}

/**
 * Caixas pedidas que existem e que este administrador pode editar, sem repetição, na ordem do pedido.
 *
 * @param mixed $pedidas
 * @return array<int, array{username:string,name:string,domain:string}>
 */
function lote_contas_validas($pedidas, string $admin): array
{
    if (!is_array($pedidas)) {
        return [];
    }
    $global = authentication_has_role('global-admin');
    $table_mailbox = table_by_key('mailbox');
    $vistas = [];
    $contas = [];
    foreach ($pedidas as $u) {
        if (!is_string($u) || $u === '' || strlen($u) > 255 || isset($vistas[$u])) {
            continue;
        }
        $vistas[$u] = true;
        $row = db_query_one("SELECT username, name, domain FROM $table_mailbox WHERE username = ?", [$u]);
        if (!is_array($row) || !($global || check_owner($admin, (string)$row['domain']))) {
            continue;
        }
        $contas[] = ['username' => (string)$row['username'], 'name' => (string)$row['name'], 'domain' => (string)$row['domain']];
    }
    return $contas;
}

if (safepost('confirmar') !== '1') {
    // 1. confirmação
    $contas = lote_contas_validas($_POST['contas'] ?? [], $admin);
    if (!$contas) {
        flash_error($PALANG['pLote_nenhuma']);
        header('Location: ' . $lote_volta);
        exit;
    }
    $chave = bin2hex(random_bytes(16));
    $_SESSION['pfa_lote_senhas'] = ['chave' => $chave, 'contas' => array_column($contas, 'username')];

    $smarty->assign('lote_etapa', 'confirmar');
    $smarty->assign('lote_contas', $contas);
    $smarty->assign('lote_chave', $chave);
} else {
    // 2. troca (a chave vale uma vez só)
    $sessao = $_SESSION['pfa_lote_senhas'] ?? null;
    unset($_SESSION['pfa_lote_senhas']);
    if (!is_array($sessao) || !hash_equals((string)($sessao['chave'] ?? ''), safepost('chave'))) {
        flash_error($PALANG['pLote_expirou']);
        header('Location: ' . $lote_volta);
        exit;
    }

    $resultado = [];
    $erros = [];
    foreach (lote_contas_validas($sessao['contas'] ?? [], $admin) as $conta) {
        $senha = generate_temp_password();
        $handler = new MailboxHandler(0, $admin, true);
        $ok = $handler->init($conta['username']);
        if ($ok) {
            $valores = $handler->result;
            $valores['password'] = $senha;
            $valores['password2'] = $senha;
            $ok = $handler->set($valores) && $handler->save();
        }
        if ($ok) {
            $resultado[] = [
                'domain' => $conta['domain'],
                'username' => $conta['username'],
                'senha' => $senha,
            ];
        } else {
            $erros[] = Config::lang_f('pLote_erro', $conta['username']);
        }
        unset($senha, $valores);
    }

    if ($resultado) {
        flash_info(Config::lang_f('pLote_feitas', (string)count($resultado)));
    }
    foreach ($erros as $erro) {
        flash_error($erro);
    }

    $smarty->assign('lote_etapa', 'resultado');
    $smarty->assign('lote_resultado', $resultado);
}

$smarty->assign('smarty_template', 'trocar-senhas');
$smarty->display('index.tpl');
