{*
 mARTdesign (22/12/2026): bloco "Permissões do webmail" do formulário da caixa (incluído pelo
 editform.tpl quando o edit.php entrega $webmail_groups, de WebmailPolicy::formGroups()).

 Uma aba por grupo, um interruptor por recurso e, quando o recurso tem ajustes, uma engrenagem que
 os abre numa janela (permissoes-webmail.js). O interruptor mostra o recurso: ligado = permitido.
 O campo oculto antes dele leva o valor de "desligado" ($it.off); marcado, o interruptor manda o de
 "ligado" ($it.on) depois, e o PHP fica com o último valor do mesmo nome. Assim o campo do
 formulário guarda o sentido de sempre (webmail_forward_external = 1 bloqueia).

 Sem JavaScript: todas as abas abertas, os ajustes no próprio bloco e o campo enviado do mesmo jeito.
 Com erro no ajuste (a página voltou do servidor), ele fica no bloco, com a classe has-error do
 form-group, e o script de erros do editform.tpl leva o foco até ele.
*}
<section class="mf-perm" aria-labelledby="mf-perm-titulo" data-mf-perm>
    <h2 class="mf-perm-title" id="mf-perm-titulo">{$PALANG.pWebmail_permissions}</h2>

    <div class="mf-perm-tabs" role="tablist" aria-labelledby="mf-perm-titulo">
        {foreach $webmail_groups as $g}
            <button type="button" class="mf-perm-tab" role="tab" id="mf-perm-aba-{$g.id}"
                    aria-controls="mf-perm-painel-{$g.id}" aria-selected="{if $g@first}true{else}false{/if}"
                    tabindex="{if $g@first}0{else}-1{/if}">{$g.label}</button>
        {/foreach}
    </div>

    {foreach $webmail_groups as $g}
    <div class="mf-perm-panel" id="mf-perm-painel-{$g.id}" role="tabpanel" aria-labelledby="mf-perm-aba-{$g.id}">
        {foreach $g.items as $it}
        {if $it.settings}{assign var=mf_lista value=$value_{$it.settings}}{assign var=mf_erro value=$fielderror.{$it.settings}}{else}{assign var=mf_lista value=[]}{assign var=mf_erro value=''}{/if}
        <div class="mf-perm-item" data-mf-perm-item
             data-resumo-ligado="{$it.summary_on}" data-resumo-lista="{$it.summary_list}" data-resumo-vazio="{$it.summary_empty}" data-resumo-mais="{$it.summary_more}">
            <div class="mf-perm-row">
                <input type="hidden" name="value[{$it.switch}]" value="{$it.off}"/>
                <input type="checkbox" class="mf-switch" role="switch" id="{$it.switch}" name="value[{$it.switch}]" value="{$it.on}"{if $value_{$it.switch} == $it.on} checked="checked"{/if}
                       aria-describedby="ajuda-{$it.switch}{if $it.settings} resumo-{$it.switch}{/if}{if $it.existing} existe-{$it.switch}{/if}"/>
                <label class="mf-perm-label" for="{$it.switch}">{$it.label}</label>
                {if $it.settings}
                <button type="button" class="mf-perm-gear" aria-label="{$it.settings_button}" title="{$it.settings_button}"
                        aria-haspopup="dialog" hidden data-mf-perm-gear>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
                {/if}
                <span class="mf-perm-state" aria-hidden="true"><span class="mf-perm-state-on">{$PALANG.pWebmail_on}</span><span class="mf-perm-state-off">{$PALANG.pWebmail_off}</span></span>
            </div>
            <p class="mf-perm-desc" id="ajuda-{$it.switch}">{$it.desc}</p>
            {if $it.settings}
            <p class="mf-perm-resumo" id="resumo-{$it.switch}" data-mf-perm-resumo>{if $value_{$it.switch} == $it.on}{$it.summary_on}{elseif $mf_lista|@count > 2 && $it.summary_more}{assign var=mf_resto value=($mf_lista|@count) - 2}{$it.summary_list} {$mf_lista[0]}, {$mf_lista[1]} {$it.summary_more|replace:'%d':$mf_resto}{elseif $mf_lista|@count > 0}{$it.summary_list} {foreach $mf_lista as $d}{$d}{if !$d@last}, {/if}{/foreach}{else}{$it.summary_empty}{/if}</p>
            {/if}
            {if $it.existing}
            <p class="mf-perm-existe" id="existe-{$it.switch}">{$it.existing}</p>
            {/if}
            {if $it.limits}
            <details class="mf-perm-limits">
                <summary>{$it.limits_title}</summary>
                <p>{$it.limits}</p>
            </details>
            {/if}
            {if $it.settings}

            {assign var=mf_linhas value=$mf_lista|@count}
            <div class="mf-perm-settings form-group{if $mf_erro} has-error{/if}" data-mf-perm-settings>
                <div class="mf-perm-settings-head">
                    <h3 class="mf-perm-settings-title" id="titulo-{$it.settings}"><label for="{$it.settings}">{$it.settings_title}</label></h3>
                    <button type="button" class="mf-perm-close" aria-label="{$PALANG.pWebmail_close}" title="{$PALANG.pWebmail_close}" hidden data-mf-perm-close>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                    </button>
                </div>
                <p class="mf-perm-settings-desc" id="desc-{$it.settings}">{$it.settings_desc}</p>
                <textarea class="form-control" rows="{if $mf_linhas >= 12}12{elseif $mf_linhas >= 4}{$mf_linhas + 1}{else}4{/if}" cols="35" id="{$it.settings}"
                          name="value[{$it.settings}]" aria-describedby="desc-{$it.settings} ajuda-{$it.settings}">{foreach $mf_lista as $d}{$d}&#10;{/foreach}</textarea>
                <span class="help-block" id="ajuda-{$it.settings}">{if $mf_erro}{$mf_erro}{else}{$it.settings_hint}{/if}</span>
                <div class="mf-perm-settings-foot" hidden data-mf-perm-actions>
                    <p class="mf-perm-settings-note">{$PALANG.pWebmail_apply_note}</p>
                    <div class="mf-perm-settings-buttons">
                        <button type="button" class="mf-btn-secondary" data-mf-perm-cancel>{$PALANG.cancel}</button>
                        <button type="button" class="mf-btn-primary" data-mf-perm-apply>{$PALANG.pWebmail_apply}</button>
                    </div>
                </div>
            </div>
            {/if}
        </div>
        {/foreach}
    </div>
    {/foreach}
</section>
<script src="{$rel_path}permissoes-webmail.js{if $webmail_js_v}?v={$webmail_js_v}{/if}"></script>
