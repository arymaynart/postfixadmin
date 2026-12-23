{assign var="file" value=$smarty.config.url_list_virtual}
{if isset($search._)}
    {assign var="searchsuffix" value="&amp;search[_]={$search._|escape:"url"}"}
{else}
    {assign var="searchsuffix" value=""}
{/if}
{assign var="tab_domain_url" value=$smarty.get.domain|default:$fDomain|escape:"url"}

{if $tab=='alias'}
    {assign var="mf_tab_title" value=$PALANG.pOverview_alias_title}
{elseif $tab=='alias_domain'}
    {assign var="mf_tab_title" value=$PALANG.pOverview_alias_domain_title}
{else}
    {assign var="mf_tab_title" value=$PALANG.pOverview_mailbox_title}
{/if}

<div id="overview" class="mf-page-header">
    <div class="mf-page-header-left">
        {* 07/12/2026: "← Domínios" ou "← Painel", a tela de onde se chegou (public/list-virtual.php) *}
        <a class="mf-voltar-link" href="{$voltar_url}" aria-label="{$PALANG.mf_voltar|default:"Voltar"}: {$voltar_rotulo}">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            {$voltar_rotulo}
        </a>
        <p class="mf-eyebrow">{$PALANG.pAdminMenu_virtual} · {$PALANG.pOverview_domain_label}</p>
        <h1 class="mf-page-title">
            {if isset($search._)}
                {$PALANG.pSearch_welcome} {$search._}
            {else}
                {$fDomain}
            {/if}
        </h1>
        {if !isset($search._)}
            <div class="mf-header-meta">
                <span class="mf-badge">{$PALANG.pOverview_mailbox_title}: {$limit.mailbox_count} / {$limit.mailboxes}</span>
                <span class="mf-badge-solid">{$PALANG.aliases}: {$limit.alias_count} / {$limit.aliases}</span>
            </div>
        {/if}
    </div>
</div>

{* Filters: the tabs show one table at a time; domain and search live in the same bar *}
<div class="mf-tab-strip mf-filter-bar">
    <nav class="mf-tabs" aria-label="{$PALANG.pAdminMenu_virtual}">
        {if $tab=='mailbox'}<span class="mf-tab-active" aria-current="page">{$PALANG.pOverview_mailbox_title} <span class="mf-tab-count">{$tMailbox|count}</span></span>
        {else}<a class="mf-tab" href="?domain={$tab_domain_url}&amp;tab=mailbox{$searchsuffix}">{$PALANG.pOverview_mailbox_title} <span class="mf-tab-count">{$tMailbox|count}</span></a>{/if}

        {if $tab=='alias'}<span class="mf-tab-active" aria-current="page">{$PALANG.pOverview_alias_title} <span class="mf-tab-count">{$tAlias|count}</span></span>
        {else}<a class="mf-tab" href="?domain={$tab_domain_url}&amp;tab=alias{$searchsuffix}">{$PALANG.pOverview_alias_title} <span class="mf-tab-count">{$tAlias|count}</span></a>{/if}

        {if $boolconf_alias_domain}
            {if $tab=='alias_domain'}<span class="mf-tab-active" aria-current="page">{$PALANG.pOverview_alias_domain_title} <span class="mf-tab-count">{$tAliasDomains|count}</span></span>
            {else}<a class="mf-tab" href="?domain={$tab_domain_url}&amp;tab=alias_domain{$searchsuffix}">{$PALANG.pOverview_alias_domain_title} <span class="mf-tab-count">{$tAliasDomains|count}</span></a>{/if}
        {/if}
    </nav>
    <div class="mf-filter-controls">
        {if $tab=='mailbox' && $display_mailbox_aliases}
            {* 22/12/2026: who redirects, the panel or the webmail (public/list-virtual.php, model/MailboxRedirect.php) *}
            <form name="frmRedir" method="post" action="list-virtual.php?tab=mailbox" class="mf-filter-redir">
                <label for="mf-filter-redir-select">{$PALANG.pRedir_filtro_rotulo}</label>
                <select name="fRedir" id="mf-filter-redir-select" class="form-control" onchange="this.form.submit();"{if $redir_foco} autofocus{/if}>
                    {foreach from=$redir_opcoes key=opcao item=rotulo}
                        <option value="{$opcao}"{if $opcao == $redir_filtro} selected="selected"{/if}{if !$redir_webmail_ok && ($opcao == 'webmail' || $opcao == 'sem')} disabled="disabled"{/if}>{$rotulo}</option>
                    {/foreach}
                </select>
                <noscript><input class="mf-btn-secondary" type="submit" value="{$PALANG.pRedir_aplicar}"/></noscript>
            </form>
        {/if}
        <form name="frmOverview" method="get" action="{$smarty.config.url_list_virtual}" class="mf-filter-domain">
            <label class="sr-only" for="mf-filter-domain-select">{$PALANG.pOverview_domain_label}</label>
            {html_options name='domain' id='mf-filter-domain-select' class='form-control' output=$domain_list values=$domain_list selected=$domain_selected onchange="this.form.submit();"}
            <input type="hidden" name="limit" value="0"/>
            <input type="hidden" name="tab" value="{$tab|escape:"html"}"/>
            <noscript><input class="mf-btn-secondary" type="submit" name="go" value="{$PALANG.go}"/></noscript>
        </form>
        <form name="search" method="post" action="list-virtual.php?tab={$tab|escape:"url"}" class="mf-filter-search" role="search">
            <label class="sr-only" for="mf-filter-search-input">{$PALANG.pOverview_search_label}</label>
            <svg class="mf-filter-search-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input class="form-control" id="mf-filter-search-input" type="search" name="search[_]" placeholder="{$PALANG.pOverview_search_label}" value="{if isset($search._)}{$search._|escape:"html"}{/if}"/>
        </form>
    </div>
</div>

<div class="mf-content">
    {*** Mailboxes ***}
    {if $tab=='mailbox'}
        <div id="mailboxes" class="mf-table-wrapper mf-table-card">
            <div class="mf-table-card-header">
                <h2 class="mf-table-card-title">
                    {$PALANG.pOverview_mailbox_title}
                    <span class="mf-badge">{$tMailbox|count}</span>
                </h2>
                <div class="mf-page-header-actions">
                    <a role="button" class="mf-btn-secondary" href="list.php?table=mailbox&amp;output=csv&amp;domain={$domain_selected|escape:"url"}">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        {$PALANG.download_csv}
                    </a>
                    {if $tCanAddMailbox}
                        <a href="{#url_create_mailbox#}&amp;domain={$fDomain|escape:"url"}" role="button" class="mf-btn-primary">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            {$PALANG.add_mailbox}
                        </a>
                    {/if}
                </div>
            </div>
            {if $display_mailbox_aliases && !$redir_webmail_ok}<p class="mf-redir-aviso">{$PALANG.pRedir_webmail_erro}</p>{/if}
            {if $nav_bar_mailbox.top}
                <div class="mf-table-card-nav">{$nav_bar_mailbox.top}</div>
            {/if}
            {assign var="colspan" value=9}
            {if $CONF.vacation_control_admin===YES}{assign var="colspan" value="`$colspan+1`"}{/if}
            {if $CONF.alias_control_admin===YES}{assign var="colspan" value="`$colspan+1`"}{/if}
            <div class="mf-table-scroll">
                <table class="table table-hover" id="mailbox_table">
                    {if $tMailbox}
                        {include file="list-virtual_mailbox.tpl"}
                    {else}
                        <tbody><tr><td class="text-center mf-table-empty">{if $display_mailbox_aliases && $redir_filtro != 'todos'}{$PALANG.pRedir_vazio}<form method="post" action="list-virtual.php?tab=mailbox"><input type="hidden" name="fRedir" value="todos"/><button type="submit" class="mf-redir-todos">{$PALANG.pRedir_ver_todos}</button></form>{else}Nenhum e-mail encontrado.{/if}</td></tr></tbody>
                    </table>
                    {/if}
            </div>
            {if $nav_bar_mailbox.bottom}
                <div class="mf-table-card-nav">{$nav_bar_mailbox.bottom}</div>
            {/if}
            {if $tMailbox}
                <form id="lote-senhas" method="post" action="trocar-senhas.php" class="mf-lote-senhas">
                    <input type="hidden" name="token" value="{$smarty.session.PFA_token|escape:'html'}"/>
                    <span class="lote-contador" data-modelo="{$PALANG.pLote_contador}" aria-live="polite">{$PALANG.pLote_contador|replace:'%n':'0'}</span>
                    <button type="submit" class="mf-btn-secondary" disabled>{$PALANG.pLote_botao}</button>
                </form>
            {/if}
        </div>
        {if $display_mailbox_aliases}
            <div class="mf-redir-legenda">
                <span class="mf-redir-legenda-item"><span class="mf-redir-amostra mf-redir--painel" aria-hidden="true"></span><b>{$PALANG.pRedir_origem_painel}:</b> {$PALANG.pRedir_legenda_painel}</span>
                <span class="mf-redir-legenda-item"><span class="mf-redir-amostra mf-redir--webmail" aria-hidden="true"></span><b>{$PALANG.pRedir_origem_webmail}:</b> {$PALANG.pRedir_legenda_webmail}</span>
                <span class="mf-redir-legenda-item"><span><b>{$PALANG.pRedir_tipo_encaminhamento}</b> = {$PALANG.pRedir_legenda_encaminhamento}</span></span>
                <span class="mf-redir-legenda-item"><span><b>{$PALANG.pRedir_tipo_redirecionamento}</b> = {$PALANG.pRedir_legenda_redirecionamento}</span></span>
            </div>
        {/if}
    {/if}

    {*** Aliases ***}
    {if $tab=='alias'}
        {$nav_bar_alias.top}
        {include file="list-virtual_alias.tpl"}
        {$nav_bar_alias.bottom}
    {/if}

    {*** Domain Aliases ***}
    {if $boolconf_alias_domain}
        {if $tab=='alias_domain'}
            {include file="list-virtual_alias_domain.tpl"}
        {/if}
    {/if}

    {if $tab!='alias_domain' && $CONF.show_status===YES && $CONF.show_status_key===YES}
        <div class="mf-status-legend">
            {if $CONF.show_undeliverable===YES}
                <span class="mf-status-legend-item" title="{$PALANG.pStatus_undeliverable_tooltip|escape:"html"}">
                    <span style='background-color:{$CONF.show_undeliverable_color};border-radius:3px;'>{$CONF.show_status_text}</span>
                    {$PALANG.pStatus_undeliverable}
                </span>
                <span class="mf-status-legend-item" title="{$PALANG.pStatus_external_tooltip|escape:"html"}">
                    <span style='background-color:{$CONF.show_external_color};border-radius:3px;'>{$CONF.show_status_text}</span>
                    {$PALANG.pStatus_external}
                </span>
            {/if}
            {if $CONF.show_popimap===YES}
                <span class="mf-status-legend-item">
                    <span style='background-color:{$CONF.show_popimap_color};border-radius:3px;'>{$CONF.show_status_text}</span>
                    {$PALANG.pStatus_popimap}
                </span>
            {/if}
            {if $CONF.show_custom_domains|@count>0}
                {foreach from=$CONF.show_custom_domains item=item key=i}
                    <span class="mf-status-legend-item">
                        <span style='background-color:{$CONF.show_custom_colors[$i]};border-radius:3px;'>{$CONF.show_status_text}</span>
                        {$PALANG.pStatus_custom}{$item}
                    </span>
                {/foreach}
            {/if}
        </div>
    {/if}
</div>
