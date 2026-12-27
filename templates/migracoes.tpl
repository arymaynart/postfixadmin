{* mARTdesign: account migrations by IMAP (public/migracoes.php). $PALANG and everything assigned already come escaped
   for HTML (PFASmarty): do not escape again. *}
{function name=mig_icone}<svg class="{$classe|default:''}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
{if $n == 'waiting'}<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
{elseif $n == 'authorizing'}<circle cx="8" cy="15" r="4"/><path d="m11 12 8-8"/><path d="m16 7 3 3"/>
{elseif $n == 'copying'}<path d="M21 12a9 9 0 1 1-6.2-8.56"/>
{elseif $n == 'done'}<path d="m5 12 5 5L20 7"/>
{elseif $n == 'warnings'}<path d="M12 4 2.8 20h18.4Z"/><path d="M12 10v4"/><path d="M12 17h.01"/>
{elseif $n == 'error'}<circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 16.5h.01"/>
{elseif $n == 'cancelled'}<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>
{elseif $n == 'editar'}<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>
{elseif $n == 'remover'}<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
{elseif $n == 'nova'}<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
{elseif $n == 'salvar'}<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/>
{/if}</svg>{/function}
{function name=mig_campo}
<div class="form-group{if $mig_erros.$id|default:''} has-error{/if}"{if $so|default:''} data-so="{$so}"{/if}>
    <label class="col-md-4 col-sm-4 control-label" for="{$id}">{$rotulo}</label>
    <div class="col-md-8 col-sm-8">
        <input class="form-control{if $id == 'src_port'} mf-mig-porta{/if}" type="{$tipo|default:'text'}" id="{$id}" name="{$id}" value="{$valor|default:''}" {if $id == 'src_port'}inputmode="numeric" {/if}{if $exemplo|default:''}placeholder="{$exemplo}" {/if}autocomplete="{if $tipo|default:'' == 'password'}new-password{else}off{/if}"{if $id == 'username'} list="mig-contas"{/if}{if $mig_erros.$id|default:'' || $ajuda|default:''} aria-describedby="ajuda-{$id}"{/if}{if $mig_erros.$id|default:''} aria-invalid="true"{/if}/>
        {if $mig_erros.$id|default:'' || $ajuda|default:''}<span class="help-block" id="ajuda-{$id}">{$mig_erros.$id|default:$ajuda}</span>{/if}
    </div>
</div>
{/function}
{function name=mig_post}
<form method="post" action="migracoes.php" class="mf-mig-form"{if $confirma|default:''} data-confirma="{$confirma}"{/if}>
    <input type="hidden" name="token" value="{$smarty.session.PFA_token|escape:'html'}"/>
    <input type="hidden" name="id" value="{$id}"/>
    <button type="submit" name="acao" value="{$acao}" class="{$classe|default:'mf-btn-secondary'}" data-foco="{$acao}-{$id}" {if $icone|default:''}title="{$texto}" {/if}aria-label="{$texto}: {$email}">{if $icone|default:''}{mig_icone n=$icone classe='pfa-icon'}{else}{$texto}{/if}</button>
</form>
{/function}

{if $mig_tela == 'lista'}
<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">{$PALANG.pMig_sobre}</p>
        <h1 class="mf-page-title">{$PALANG.pMig_titulo} <span class="mf-badge" id="mig-conta">{$mig_linhas|@count}</span></h1>
    </div>
    <div class="mf-page-header-actions"><a class="mf-btn-primary" href="migracoes.php?acao=nova">{mig_icone n='nova' classe='pfa-icon'}{$PALANG.pMig_nova}</a></div>
</div>
<div class="mf-content" id="mig-lista"{if $mig_viva} data-viva="1"{/if}>
    {if !$mig_pronta}<p class="mf-lote-alerta">{$PALANG.pMig_sem_chave}</p>{/if}
    <div class="mf-table-wrapper">
    {if $mig_linhas}
        <table class="table mf-table mf-mig" role="table">
            <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">{$PALANG.pMig_col_origem}</th><th role="columnheader" scope="col">{$PALANG.pMig_col_destino}</th><th role="columnheader" scope="col">{$PALANG.pMig_col_situacao}</th><th role="columnheader" scope="col">{$PALANG.pMig_col_mensagens}</th><th role="columnheader" scope="col">{$PALANG.pMig_col_quando}</th><th role="columnheader" scope="col"><span class="sr-only">{$PALANG.pMig_col_acoes}</span></th></tr></thead>
            <tbody role="rowgroup">
            {foreach from=$mig_linhas item=l}
                <tr role="row" data-id="{$l.id}" data-status="{$l.status}">
                    <td role="cell" class="mig-origem" data-nome="{$PALANG.pMig_col_origem}"><span class="mf-mig-conta">{$l.origem.0}<span class="mf-mig-dominio">@{$l.origem.1}</span></span><span class="mf-mig-apoio">{$l.servidor}</span></td>
                    <td role="cell" class="mig-destino" data-nome="{$PALANG.pMig_col_destino}"><span class="mf-mig-conta">{$l.destino.0}<span class="mf-mig-dominio">@{$l.destino.1}</span></span></td>
                    <td role="cell" class="mig-situacao" data-nome="{$PALANG.pMig_col_situacao}">
                        <span class="mf-mig-selo mf-mig-selo--{$l.status}">{mig_icone n=$l.status}{$l.rotulo}</span>
                        {if $l.percentual >= 0}<span class="mf-mig-barra" role="progressbar" aria-label="{$PALANG.pMig_barra}" aria-valuenow="{$l.percentual}" aria-valuemin="0" aria-valuemax="100"><span style="width:{$l.percentual}%"></span></span>{/if}
                        {if $l.apoio != ''}<span class="mf-mig-apoio">{$l.apoio}</span>{/if}
                        {if $l.fora_total > 0}
                            <details><summary data-foco="fora-{$l.id}">{if $l.fora_total == 1}{$PALANG.pMig_fora_1}{else}{$PALANG.pMig_fora|replace:'%s':$l.fora_total}{/if}</summary>
                            <ul>{foreach from=$l.fora item=f}<li>{$f.pasta}: {if $f.assunto != ''}{$f.assunto}{else}{$PALANG.pMig_sem_assunto}{/if}, {$f.tamanho}</li>{/foreach}</ul>
                            {$PALANG.pMig_fora_texto}{if $l.fora_total > 50} {$PALANG.pMig_fora_mais}{/if}</details>
                        {/if}
                    </td>
                    <td role="cell" class="mig-msgs{if $l.mensagens == ''} mig-vazio{/if}" data-nome="{$PALANG.pMig_col_mensagens}">{if $l.mensagens == ''}<span aria-hidden="true">—</span>{else}{$l.mensagens}{/if}</td>
                    <td role="cell" class="mig-quando" data-nome="{$PALANG.pMig_col_quando}">{$l.quando}</td>
                    <td role="cell" class="mig-acoes"><div class="mf-mig-acoes">
                        {if $l.acao == 'cancelar'}{mig_post id=$l.id acao='cancelar' texto=$PALANG.pMig_acao_cancelar email=$l.email confirma=$PALANG.pMig_conf_cancelar|replace:'%s':$l.email}
                        {elseif $l.acao == 'copiar'}{if $l.erro}{mig_post id=$l.id acao='copiar' texto=$PALANG.pMig_acao_tentar email=$l.email}{else}{mig_post id=$l.id acao='copiar' texto=$PALANG.pMig_acao_copiar email=$l.email}{/if}
                        {elseif $l.acao == 'corrigir'}<a class="mf-btn-secondary" data-foco="corrigir-{$l.id}" href="migracoes.php?acao=editar&amp;id={$l.id}" aria-label="{$PALANG.pMig_acao_corrigir}: {$l.email}">{$PALANG.pMig_acao_corrigir}</a>
                        {elseif $l.acao == 'autorizar'}<a class="mf-btn-secondary" data-foco="autorizar-{$l.id}" href="migracoes.php?acao=autorizar&amp;id={$l.id}" aria-label="{$PALANG.pMig_acao_autorizar}: {$l.email}">{$PALANG.pMig_acao_autorizar}</a>{/if}
                        {if $l.editar && $l.acao != 'corrigir'}<a class="pfa-action-btn pfa-btn-edit" data-foco="editar-{$l.id}" href="migracoes.php?acao=editar&amp;id={$l.id}" title="{$PALANG.pMig_acao_editar}" aria-label="{$PALANG.pMig_acao_editar}: {$l.email}">{mig_icone n='editar' classe='pfa-icon'}</a>{/if}
                        {if $l.remover}{mig_post id=$l.id acao='remover' texto=$PALANG.pMig_acao_remover email=$l.email confirma=$PALANG.pMig_conf_remover|replace:'%s':$l.email icone='remover' classe='pfa-action-btn pfa-btn-delete'}{/if}
                    </div></td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {else}
        <div class="mf-mig-vazia"><h2>{$PALANG.pMig_vazia_titulo}</h2><p>{$PALANG.pMig_vazia_texto}</p></div>
    {/if}
    </div>
    {if $mig_linhas}<p class="mf-mig-nota">{$PALANG.pMig_nota_1}<br/>{$PALANG.pMig_nota_2}</p>{/if}
</div>
<p class="sr-only" id="mig-aviso" role="status" aria-live="polite"></p>

{elseif $mig_tela == 'form'}
{capture name=botoes}<a class="mf-btn-secondary" href="migracoes.php">{$PALANG.pMig_voltar}</a><button class="mf-btn-primary" type="submit" form="mig-form">{mig_icone n='salvar' classe='pfa-icon'}<span class="mig-salvar" data-codigo="{$PALANG.pMig_salvar_codigo}" data-salvar="{$PALANG.pMig_salvar}">{$PALANG.pMig_salvar}</span></button>{/capture}
<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">{$PALANG.pMig_sobre_form}</p>
        <h1 class="mf-page-title">{if $mig_id}{$PALANG.pMig_editar_titulo}{else}{$PALANG.pMig_nova}{/if}</h1>
    </div>
    <div class="mf-page-header-actions">{$smarty.capture.botoes}</div>
</div>
<div class="mf-content"><div class="mf-form-wrap">
    <form id="mig-form" method="post" action="migracoes.php" class="form-horizontal" novalidate>
        <input type="hidden" name="token" value="{$smarty.session.PFA_token|escape:'html'}"/>
        <input type="hidden" name="acao" value="salvar"/>
        <input type="hidden" name="id" value="{$mig_id}"/>
        <div class="mf-form-sheet"><div class="mf-form-sheet-body">
            <fieldset class="mf-mig-grupo">
                <legend class="mf-mig-secao">{$PALANG.pMig_grupo_origem}</legend>
                <div class="form-group{if $mig_erros.provider|default:''} has-error{/if}" role="radiogroup" aria-labelledby="mig-tipo-rotulo"{if $mig_erros.provider|default:'' || !$mig_microsoft} aria-describedby="ajuda-provider"{/if}>
                    <span class="col-md-4 col-sm-4 control-label" id="mig-tipo-rotulo">{$PALANG.pMig_tipo}</span>
                    <div class="col-md-8 col-sm-8">
                        <div class="mf-mig-tipos">
                            <label><input type="radio" name="provider" value="imap"{if $mig_form.provider == 'imap'} checked{/if}/><span>{$PALANG.pMig_tipo_imap}</span></label>
                            <label><input type="radio" name="provider" value="gmail"{if $mig_form.provider == 'gmail'} checked{/if}/><span>{$PALANG.pMig_tipo_gmail}</span></label>
                            <label><input type="radio" name="provider" value="outlook"{if $mig_form.provider == 'outlook'} checked{/if}{if !$mig_microsoft} disabled{/if}/><span>{$PALANG.pMig_tipo_outlook}</span></label>
                        </div>
                        {if $mig_erros.provider|default:''}<span class="help-block" id="ajuda-provider">{$mig_erros.provider}</span>{elseif !$mig_microsoft}<span class="help-block" id="ajuda-provider">{$PALANG.pMig_tipo_sem_microsoft}</span>{/if}
                    </div>
                </div>
                {mig_campo id='src_email' tipo='email' rotulo=$PALANG.pMig_email valor=$mig_form.src_email}
                {mig_campo id='src_server' so='imap' rotulo=$PALANG.pMig_servidor valor=$mig_form.src_server exemplo='imap.exemplo.com.br'}
                <div class="form-group{if $mig_erros.src_security|default:''} has-error{/if}" data-so="imap">
                    <label class="col-md-4 col-sm-4 control-label" for="src_security">{$PALANG.pMig_seguranca}</label>
                    <div class="col-md-8 col-sm-8"><select class="form-control" id="src_security" name="src_security"{if $mig_erros.src_security|default:''} aria-invalid="true" aria-describedby="ajuda-src_security"{/if}>
                        <option value="ssl" data-porta="993">{$PALANG.pMig_seguranca_ssl}</option><option value="starttls" data-porta="143"{if $mig_form.src_security == 'starttls'} selected{/if}>STARTTLS</option></select>
                        {if $mig_erros.src_security|default:''}<span class="help-block" id="ajuda-src_security">{$mig_erros.src_security}</span>{/if}</div>
                </div>
                {mig_campo id='src_port' so='imap' rotulo=$PALANG.pMig_porta valor=$mig_form.src_port ajuda=$PALANG.pMig_porta_ajuda}
                {mig_campo id='src_user' so='imap' rotulo=$PALANG.pMig_usuario valor=$mig_form.src_user ajuda=$PALANG.pMig_usuario_ajuda}
                <div class="form-group{if $mig_erros.src_secret|default:''} has-error{/if}" data-so="imap gmail">
                    <label class="col-md-4 col-sm-4 control-label" for="src_secret"><span data-so="imap">{$PALANG.pMig_senha}</span><span data-so="gmail">{$PALANG.pMig_senha_de_app}</span></label>
                    <div class="col-md-8 col-sm-8">
                        <input class="form-control" type="password" id="src_secret" name="src_secret" value="" autocomplete="new-password" aria-describedby="ajuda-src_secret ajuda-gmail"{if $mig_erros.src_secret|default:''} aria-invalid="true"{/if}/>
                        <span class="help-block" id="ajuda-src_secret">{if $mig_erros.src_secret|default:''}{$mig_erros.src_secret}{else}{$PALANG.pMig_senha_ajuda}{if $mig_id} {$PALANG.pMig_senha_mantem}{/if}{/if}</span>
                        <p class="mf-mig-ajuda" id="ajuda-gmail" data-so="gmail">{$PALANG.pMig_gmail_ajuda} <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer">myaccount.google.com/apppasswords</a>. {$PALANG.pMig_gmail_ajuda_2}</p>
                    </div>
                </div>
                <div class="form-group" data-so="outlook"><div class="col-md-8 col-sm-8 col-md-offset-4 col-sm-offset-4"><p class="mf-mig-ajuda">{$PALANG.pMig_outlook_ajuda}</p><p class="mf-mig-ajuda">{$PALANG.pMig_outlook_ajuda_2}</p></div></div>
            </fieldset>
            <fieldset class="mf-mig-grupo">
                <legend class="mf-mig-secao">{$PALANG.pMig_grupo_destino}</legend>
                {mig_campo id='username' rotulo=$PALANG.pMig_conta valor=$mig_form.username ajuda=$PALANG.pMig_conta_ajuda exemplo=$PALANG.pMig_conta_busca}
                <datalist id="mig-contas">{foreach from=$mig_contas item=c}<option value="{$c}"></option>{/foreach}</datalist>
            </fieldset>
        </div><div class="mf-form-sheet-footer">{$smarty.capture.botoes}</div></div>
    </form>
    <p class="mf-mig-nota"><span data-so="imap gmail">{$PALANG.pMig_nota_form}</span><span data-so="outlook">{$PALANG.pMig_nota_form_outlook}</span></p>
</div></div>

{else}
<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">{$PALANG.pMig_titulo}</p>
        <h1 class="mf-page-title">{$PALANG.pMig_ms_titulo}</h1>
    </div>
    <div class="mf-page-header-actions"><a class="mf-btn-secondary" href="migracoes.php">{$PALANG.pMig_ms_voltar}</a></div>
</div>
<div class="mf-content"><div class="mf-form-wrap"><div class="mf-form-sheet"><div class="mf-form-sheet-body" id="mig-codigo" data-id="{$mig_codigo.id}" data-token="{$smarty.session.PFA_token|escape:'html'}" data-intervalo="{$mig_codigo.intervalo}" data-sessao="{$PALANG.pMig_ms_sessao}">
    <ol class="mf-mig-passos">
        <li>{$PALANG.pMig_ms_passo_1|replace:'%s':$mig_codigo.email}<br/><a href="{$mig_codigo.uri}" target="_blank" rel="noopener noreferrer">{$mig_codigo.uri}</a></li>
        <li>{$PALANG.pMig_ms_passo_2}<br/><code class="mf-mig-codigo">{$mig_codigo.codigo}</code></li>
        <li>{$PALANG.pMig_ms_passo_3}</li>
    </ol>
    <p class="mf-mig-espera" id="mig-espera" role="status">{mig_icone n='copying'}<span>{$PALANG.pMig_ms_esperando}</span></p>
    <p class="mf-mig-ajuda" id="mig-validade">{$PALANG.pMig_ms_validade|replace:'%s':$mig_codigo.ate}</p>
</div><div class="mf-form-sheet-footer">
    {mig_post id=$mig_codigo.id acao='codigo' texto=$PALANG.pMig_ms_novo email=$mig_codigo.email confirma=$PALANG.pMig_conf_codigo}
    <button type="button" class="mf-btn-primary" id="mig-copiar" data-texto="{$mig_codigo.mensagem}" data-feito="{$PALANG.pMig_ms_copiado}">{$PALANG.pMig_ms_copiar}</button>
</div></div></div></div>
{/if}
<script src="{$rel_path}migracoes.js"></script>
