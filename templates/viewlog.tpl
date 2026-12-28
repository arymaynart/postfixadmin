<div class="mf-page-header">
    <div class="mf-page-header-left">
        <p class="mf-eyebrow">Auditoria</p>
        <h1 class="mf-page-title">
            {if $domain_selected}
                {$PALANG.pViewlog_welcome|replace:"%s":$CONF.page_size} {$fDomain}
            {else}
                {$PALANG.pViewlog_welcome_all|replace:"%s":$CONF.page_size}
            {/if}
        </h1>
    </div>
    <div class="mf-page-header-actions">
        <div class="mf-header-control">
            <form name="frmOverview" method="post" action="">
                {html_options name='fDomain' class='form-control' output=$domain_list values=$domain_list selected=$domain_selected onchange="this.form.submit();"}
                <noscript><input class="mf-btn-secondary" type="submit" name="go" value="{$PALANG.go}"/></noscript>
            </form>
        </div>
    </div>
</div>

{if $tLog}
<div class="mf-content">
    <div class="mf-table-wrapper">
        <div class="mf-table-scroll">
            <table id="log_table" class="table">
                <thead>
                    {#tr_header#}
                        <th>{$PALANG.pViewlog_timestamp}</th>
                        <th>{$PALANG.admin}</th>
                        <th>{$PALANG.domain}</th>
                        <th>{$PALANG.pViewlog_action}</th>
                        <th>{$PALANG.pViewlog_data}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$tLog item=item}
                        {assign var=log_data value=$item.data|truncate:45:"...":true}
                        {$smarty.config.tr_hilightoff}
                            <td nowrap="nowrap" style="color:var(--mf-text-muted);font-variant-numeric:tabular-nums;">{$item.timestamp}</td>
                            <td nowrap="nowrap">{$item.username}</td>
                            <td nowrap="nowrap"><strong>{$item.domain}</strong></td>
                            <td nowrap="nowrap"><span class="mf-badge-solid">{$item.action}</span></td>
                            <td>
                                <details>
                                    <summary>{$log_data}</summary>
                                    <div style="overflow-wrap: anywhere;margin-top:6px;">{$item.data}</div>
                                </details>
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
    </div>

    <form method="post" action="viewlog.php?fDomain={$fDomain|escape:"url"}" class="mf-pagination-bar">
        {if $number_of_pages < 6}
            <div class="btn-group" role="group">
                {for $i=1 to $number_of_pages}
                    <button type="submit" name="page" value="{$i}" class="btn {if $i == $page_number}btn-primary{else}btn-secondary{/if}"{if $i == $page_number} aria-current="page"{/if}>{$i}</button>
                {/for}
            </div>
        {elseif $page_number > 3 && $page_number < ($number_of_pages - 2)}
            <div class="btn-group" role="group">
                <button type="submit" name="page" value="1" class="btn {if 1 == $page_number}btn-primary{else}btn-secondary{/if}"{if 1 == $page_number} aria-current="page"{/if}>1</button>
            </div>
            <div class="btn-group" role="group">
                <button type="submit" name="page" value="{$page_number-1}" class="btn btn-secondary">{$page_number-1}</button>
                <button type="submit" name="page" value="{$page_number}" class="btn btn-primary" aria-current="page">{$page_number}</button>
                <button type="submit" name="page" value="{$page_number+1}" class="btn btn-secondary">{$page_number+1}</button>
            </div>
            <div class="btn-group" role="group">
                <button type="submit" name="page" value="{$number_of_pages}" class="btn {if $number_of_pages == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages == $page_number} aria-current="page"{/if}>{$number_of_pages}</button>
            </div>
        {else}
            {if $page_number < 4}
                <div class="btn-group" role="group">
                    <button type="submit" name="page" value="1" class="btn {if 1 == $page_number}btn-primary{else}btn-secondary{/if}"{if 1 == $page_number} aria-current="page"{/if}>1</button>
                    <button type="submit" name="page" value="2" class="btn {if 2 == $page_number}btn-primary{else}btn-secondary{/if}"{if 2 == $page_number} aria-current="page"{/if}>2</button>
                    <button type="submit" name="page" value="3" class="btn {if 3 == $page_number}btn-primary{else}btn-secondary{/if}"{if 3 == $page_number} aria-current="page"{/if}>3</button>
                    <button type="submit" name="page" value="4" class="btn {if 4 == $page_number}btn-primary{else}btn-secondary{/if}"{if 4 == $page_number} aria-current="page"{/if}>4</button>
                </div>
                <div class="btn-group" role="group">
                    <button type="submit" name="page" value="{$number_of_pages}" class="btn {if $number_of_pages == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages == $page_number} aria-current="page"{/if}>{$number_of_pages}</button>
                </div>
            {else}
                <div class="btn-group" role="group">
                    <button type="submit" name="page" value="1" class="btn {if 1 == $page_number}btn-primary{else}btn-secondary{/if}"{if 1 == $page_number} aria-current="page"{/if}>1</button>
                </div>
                <div class="btn-group" role="group">
                    <button type="submit" name="page" value="{$number_of_pages-3}" class="btn {if $number_of_pages-3 == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages-3 == $page_number} aria-current="page"{/if}>{$number_of_pages-3}</button>
                    <button type="submit" name="page" value="{$number_of_pages-2}" class="btn {if $number_of_pages-2 == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages-2 == $page_number} aria-current="page"{/if}>{$number_of_pages-2}</button>
                    <button type="submit" name="page" value="{$number_of_pages-1}" class="btn {if $number_of_pages-1 == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages-1 == $page_number} aria-current="page"{/if}>{$number_of_pages-1}</button>
                    <button type="submit" name="page" value="{$number_of_pages}" class="btn {if $number_of_pages == $page_number}btn-primary{else}btn-secondary{/if}"{if $number_of_pages == $page_number} aria-current="page"{/if}>{$number_of_pages}</button>
                </div>
            {/if}
        {/if}

        <div class="btn-group" role="group">
            <div class="dropdown">
                <button class="btn btn-secondary dropdown-toggle" type="button" data-toggle="dropdown">Página <span class="caret"></span></button>
                <ul class="dropdown-menu dropdown-menu-right" style="max-height: 200px; overflow: auto">
                    {for $i=1 to $number_of_pages}
                        <li><button type="submit" name="page" value="{$i}"{if $i == $page_number} aria-current="page"{/if}>{$i}</button></li>
                    {/for}
                </ul>
            </div>
        </div>
    </form>
</div>
<script>
    /* Bootstrap's arrow keys only find links in the menu; here the items are buttons */
    document.querySelector('.mf-pagination-bar .dropdown').addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
        var itens = [].slice.call(this.querySelectorAll('.dropdown-menu button'));
        if (!this.classList.contains('open') || !itens.length) { return; }
        e.preventDefault();
        var i = itens.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1);
        itens[Math.max(0, Math.min(i, itens.length - 1))].focus();
    });
</script>
{/if}
