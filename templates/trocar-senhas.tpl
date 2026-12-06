{* mARTdesign: troca de senha em lote (public/trocar-senhas.php). Os textos do $PALANG e tudo o que a
   página entrega pelo $smarty->assign() já chegam prontos para HTML (o PFASmarty escapa ao atribuir):
   não escapar de novo, senão um "&" da senha aparece como "&amp;". *}
<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">{$PALANG.pOverview_mailbox_title}</p>
        <h1 class="mf-page-title">{if $lote_etapa == 'resultado'}{$PALANG.pLote_resultado_titulo}{else}{$PALANG.pLote_titulo}{/if}</h1>
    </div>
</div>

<div class="mf-content">
    <div class="mf-form-wrap{if $lote_etapa == 'confirmar'} mf-lote-wrap--confirmar{/if}">
        <div class="mf-form-sheet">
            <div class="mf-form-sheet-body mf-lote">
            {if $lote_etapa == 'confirmar'}
                <p>{$PALANG.pLote_confirma_texto}</p>
                <p class="mf-lote-alerta">{$PALANG.pLote_confirma_ip}</p>
                {assign var="lote_n" value=$lote_contas|@count}
                <h2 class="mf-lote-subtitulo">{$PALANG.pLote_quantas|replace:'%s':$lote_n}</h2>
                <ul class="mf-lote-lista">
                    {foreach from=$lote_contas item=c}
                        <li><span class="mf-lote-conta">{$c.username}</span>{if $c.name != ''} <span class="mf-lote-nome">{$c.name}</span>{/if}</li>
                    {/foreach}
                </ul>
                <form method="post" action="trocar-senhas.php" class="mf-lote-acoes">
                    <input type="hidden" name="token" value="{$smarty.session.PFA_token|escape:'html'}"/>
                    <input type="hidden" name="chave" value="{$lote_chave}"/>
                    <input type="hidden" name="confirmar" value="1"/>
                    <button type="submit" class="mf-btn-primary">{$PALANG.pLote_confirmar}</button>
                    <a href="list-virtual.php" class="mf-btn-secondary">{$PALANG.pLote_voltar}</a>
                </form>
            {else}
                {if $lote_resultado}
                    <p class="mf-lote-alerta">{$PALANG.pLote_resultado_texto}</p>
                    <div class="mf-lote-acoes">
                        <button type="button" id="lote-planilha" class="mf-btn-primary" data-arquivo="senhas-provisorias-{$smarty.now|date_format:'%Y-%m-%d'}.csv">{$PALANG.pLote_planilha}</button>
                    </div>
                    <div class="mf-table-scroll">
                        <table class="table" id="lote-resultado">
                            <thead>
                                <tr>
                                    <th scope="col">{$PALANG.pLote_col_dominio}</th>
                                    <th scope="col">{$PALANG.pLote_col_email}</th>
                                    <th scope="col">{$PALANG.pLote_col_senha}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {foreach from=$lote_resultado item=r}
                                    <tr>
                                        <td data-rotulo="{$PALANG.pLote_col_dominio}">{$r.domain}</td>
                                        <td data-rotulo="{$PALANG.pLote_col_email}">{$r.username}</td>
                                        <td data-rotulo="{$PALANG.pLote_col_senha}"><code class="mf-senha-provisoria">{$r.senha}</code></td>
                                    </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                {/if}
                <div class="mf-lote-acoes">
                    <a href="list-virtual.php" class="mf-btn-secondary">{$PALANG.pLote_fim}</a>
                </div>
            {/if}
            </div>
        </div>
    </div>
</div>
