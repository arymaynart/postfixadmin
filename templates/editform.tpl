{if $table == 'domain'}{assign var="mf_section_label" value=$PALANG.pAdminMenu_domain}
{elseif $table == 'admin'}{assign var="mf_section_label" value=$PALANG.pAdminMenu_admin}
{elseif $table == 'mailbox'}{assign var="mf_section_label" value=$PALANG.pOverview_mailbox_title}
{elseif $table == 'alias' && isset($forward_mode) && $forward_mode}{assign var="mf_section_label" value=$PALANG.pOverview_mailbox_title}
{elseif $table == 'alias'}{assign var="mf_section_label" value=$PALANG.pOverview_alias_title}
{elseif $table == 'aliasdomain'}{assign var="mf_section_label" value=$PALANG.pOverview_alias_domain_title}
{elseif $table == 'fetchmail'}{assign var="mf_section_label" value=$PALANG.pMenu_fetchmail}
{elseif $table == 'dkim'}{assign var="mf_section_label" value=$PALANG.pMenu_dkim}
{elseif $table == 'dkimsigning'}{assign var="mf_section_label" value=$PALANG.pMenu_dkim_signing}
{elseif $table == 'adminpassword'}{assign var="mf_section_label" value=$PALANG.pMenu_security}
{else}{assign var="mf_section_label" value=$table|capitalize}{/if}

<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">Cadastro · {$mf_section_label}</p>
        <h1 class="mf-page-title">{$formtitle}</h1>
    </div>
    <div class="mf-page-header-actions">
        <a class="mf-btn-secondary" href="{$cancelurl}">{$PALANG.cancel}</a>
        <button class="mf-btn-primary" type="submit" name="submit" form="pfa-edit-form">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            {$submitbutton}
        </button>
    </div>
</div>

<div class="mf-content">
    <div class="mf-form-wrap">
        <form id="pfa-edit-form" name="edit_{$table}" method="post" action="" class="form-horizontal">
            <div id="edit_form" class="mf-form-sheet">
                <div class="mf-form-sheet-body enable-asterisk">
                    <input class="flat" type="hidden" name="table" value="{$table}"/>
                    <input class="flat" type="hidden" name="token" value="{$smarty.session.PFA_token|escape:"url"}"/>

                    {foreach key=key item=field from=$struct}
                        {if $field.display_in_form == 1 && !isset($webmail_block_keys.$key)}
                            {if $field.type == 'hidn'}
                                <input type="hidden" name="value[{$key}]" value="{$value_{$key}}"/>
                            {elseif $table == 'foo' && $key == 'bar'}
                                <div class="form-group">Special handling (complete table row) for {$table} / {$key}</div>
                            {else}
                                <div class="form-group {if $fielderror.{$key}}has-error{/if}">
                                    <label class="col-md-4 col-sm-4 control-label" for="{$key}">{$field.label}</label>
                                    <div class="col-md-8 col-sm-8">
                                        {if $field.editable == 0}
                                            <p class="form-control-static">
                                                {if $field.type == 'enma'}
                                                    {$struct.{$key}.options.{$value_{$key}}}
                                                {else}
                                                    {$value_{$key}}
                                                {/if}
                                            </p>
                                        {else}
                                            {if $table == 'foo' && $key == 'bar'}
                                                Special handling (td content) for {$table} / {$key}
                                            {elseif $field.type == 'bool'}
                                                <div class="checkbox"><label>
                                                    <input type="checkbox" value='1' id="{$key}"
                                                           name="value[{$key}]"{if {$value_{$key}} == 1} checked="checked"{/if}{if $fielderror.{$key} || $field.desc} aria-describedby="ajuda-{$key}"{/if}/>
                                                </label></div>
                                            {elseif $field.type == 'enum'}
                                                <select class="form-control" name="value[{$key}]" id="{$key}">
                                                    {html_options output=$struct.{$key}.options values=$struct.{$key}.options selected=$value_{$key}}
                                                </select>
                                            {elseif $field.type == 'enma'}
                                                <select class="form-control" name="value[{$key}]" id="{$key}">
                                                    {html_options options=$struct.{$key}.options selected=$value_{$key}}
                                                </select>
                                            {elseif $field.type == 'list'}
                                                <input type="text" class="form-control" style="margin-bottom: 14px;"
                                                       id="id_searchDomains" onkeyup="searchDomains()"
                                                       placeholder="Filtrar domínios..." title="Filtrar domínios">
                                                <ul id="domainsList" name="value[{$key}][]"
                                                    style="max-height: 250px; overflow: auto; padding-left: 4px;">
                                                    {foreach from=$struct.{$key}.options item=domain}
                                                        <li style="list-style-type: none; padding: 3px 0;">
                                                            {assign var=flag value=0}
                                                            {foreach from=$value_{$key} item=selectedDomain}
                                                                {if $domain == $selectedDomain }
                                                                    <input type="checkbox" checked name="value[{$key}][]"
                                                                           value="{$domain|escape:"html"}" id="{$domain|escape:"html"}_id"/>
                                                                    <label for="{$domain|escape:"html"}_id" style="font-weight:500;margin-left:6px;">{$domain|escape:"html"}</label>
                                                                    {assign var=flag value=$flag+1}
                                                                {/if}
                                                            {/foreach}
                                                            {if $flag == 0 }
                                                                <input type="checkbox" name="value[{$key}][]" value="{$domain|escape:"html"}"
                                                                       id="{$domain|escape:"html"}_id"/>
                                                                <label for="{$domain|escape:"html"}_id" style="font-weight:500;margin-left:6px;">{$domain|escape:"html"}</label>
                                                            {/if}
                                                        </li>
                                                    {/foreach}
                                                </ul>
                                            {elseif $field.type == 'pass' || $field.type == 'b64p'}
                                                {if $key == 'password' && $table == 'mailbox'}
                                                <div class="input-group mf-senha-gerar">
                                                    <input class="form-control" type="password" name="value[{$key}]" id="{$key}" autocomplete="new-password"/>
                                                    <span class="input-group-btn">
                                                        <button type="button" class="btn btn-default mf-btn-gerar" data-gerar-para="password" data-gerar-confirma="password2"
                                                                data-gerar-aviso="password-gerada" data-gerar-texto="{$PALANG.pGerar_aviso}">{$PALANG.pGerar}</button>
                                                    </span>
                                                </div>
                                                {else}
                                                <input class="form-control" type="password" name="value[{$key}]" id="{$key}"
                                                       {if $key == 'password' || $key == 'password2'}autocomplete="new-password"{/if}/>
                                                {/if}
                                                {if $key == 'password'}{include file="forca_senha.tpl" forca_id="password"}{/if}
                                                {if $key == 'password' && $table == 'mailbox'}<span id="password-gerada" class="help-block mf-gerar-aviso" aria-live="polite"></span>{/if}
                                            {elseif $field.type == 'txtl'}
                                                {if $key == 'webmail_forward_allowed_domains'}{assign var=mf_linhas value=$value_webmail_forward_allowed_domains|@count}{/if}
                                                <textarea class="form-control" rows="{if $key == 'webmail_forward_allowed_domains'}{if $mf_linhas >= 12}12{elseif $mf_linhas >= 4}{$mf_linhas + 1}{else}4{/if}{else}8{/if}" cols="35" id="{$key}"
                                                          name="value[{$key}]"{if $fielderror.{$key} || $field.desc} aria-describedby="ajuda-{$key}"{/if}>{foreach key=key2 item=field2 from=$value_{$key}}{$field2}&#10;{/foreach}</textarea>
                                            {elseif $field.type == 'txta'}
                                                <textarea class="form-control" rows="8" cols="35" id="{$key}"
                                                          name="value[{$key}]"{if $fielderror.{$key} || $field.desc} aria-describedby="ajuda-{$key}"{/if}>{$value_{$key}}</textarea>
                                            {else}
                                                <input class="form-control" type="text" name="value[{$key}]" id="{$key}"
                                                       value="{$value_{$key}}"{if $fielderror.{$key} || $field.desc} aria-describedby="ajuda-{$key}"{/if}/>
                                            {/if}
                                        {/if}

                                        {if $table == 'foo' && $key == 'bar'}
                                            <span class="help-block">Special handling (td content) for {$table} / {$key}</span>
                                        {else}
                                            {if $fielderror.{$key}}
                                                <span class="help-block" id="ajuda-{$key}">{$fielderror.{$key}}</span>
                                            {elseif $field.desc}
                                                <span class="help-block" id="ajuda-{$key}">{$field.desc}</span>
                                            {/if}
                                        {/if}
                                    </div>
                                </div>
                            {/if}
                        {/if}
                    {/foreach}
                    {if isset($webmail_groups) && $webmail_groups}{include file="permissoes_webmail.tpl"}{/if}
                </div>
                <div class="mf-form-sheet-footer">
                    <a class="mf-btn-secondary" href="{$cancelurl}">{$PALANG.cancel}</a>
                    <button class="mf-btn-primary" type="submit" name="submit">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                        {$submitbutton}
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{literal}<script type="text/javascript">
    function searchDomains() {
        var input = document.getElementById("id_searchDomains").value.toLowerCase();
        var ul = document.getElementById("domainsList");
        var li = ul.getElementsByTagName("li");
        for (var i = 0; i < li.length; i++) {
            var label = li[i].getElementsByTagName("label")[0];
            var domain = label ? label.textContent : "";
            li[i].style.display = domain.toLowerCase().indexOf(input) > -1 ? "" : "none";
        }
    }

    // After a save with errors the page reloads at the top: bring the first field
    // with an error into view and put the focus on it, so the error is not missed.
    // 07/12/2026: when the server notice sits in the flow (.mf-flash-stack--fluxo, at the
    // top of the content), the page stays at the top so the notice is seen; the field gets
    // the focus only if it fits on the screen, otherwise (phones) the notice itself does.
    (function () {
        var group = document.querySelector(".form-group.has-error");
        if (!group) {
            return;
        }
        var field = group.querySelector("input, select, textarea");
        if (field) {
            field.setAttribute("aria-invalid", "true");
        }
        var notice = document.querySelector(".mf-flash-stack--fluxo .mf-flash-error");
        if (notice) {
            window.scrollTo(0, 0);
            if (field && group.getBoundingClientRect().bottom <= window.innerHeight) {
                field.focus({preventScroll: true});
            } else {
                notice.setAttribute("tabindex", "-1");
                notice.focus({preventScroll: true});
            }
            return;
        }
        group.scrollIntoView({block: "center"});
        if (field) {
            field.focus({preventScroll: true});
        }
    })();
</script>{/literal}
