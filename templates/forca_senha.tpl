{* mARTdesign: barrinha de força e lista de regras da senha (public/forca-senha.js e css/forca-senha.css,
   os mesmos arquivos do plugin de senha do Roundcube). Só aparece com $CONF['password_rules'].
   Os textos do $PALANG já chegam prontos para HTML (com entidades): não escapar de novo.
   Uso: {include file="forca_senha.tpl" forca_id="ID_DO_CAMPO"} *}
{if !empty($CONF.password_rules)}
<div class="forca-senha" data-forca-para="{$forca_id}"
     data-forca-min="{$CONF.password_rules.length},{$CONF.password_rules.upper},{$CONF.password_rules.digits},{$CONF.password_rules.symbols}"
     data-forca-estado="{$PALANG.pForca_estado}"
     data-forca-ok="{$PALANG.pForca_ok}" data-forca-falta="{$PALANG.pForca_falta}"
     data-forca-incompleta="{$PALANG.pForca_incompleta}">
    <div class="forca-senha__trilho" aria-hidden="true"><div class="forca-senha__barra"></div></div>
    <ul class="forca-senha__regras">
        <li data-regra="length">{$PALANG.pForca_length|replace:'%s':$CONF.password_rules.length}</li>
        <li data-regra="upper">{$PALANG.pForca_upper|replace:'%s':$CONF.password_rules.upper}</li>
        <li data-regra="digits">{$PALANG.pForca_digits|replace:'%s':$CONF.password_rules.digits}</li>
        <li data-regra="symbols">{$PALANG.pForca_symbols|replace:'%s':$CONF.password_rules.symbols}</li>
    </ul>
    <span class="forca-senha__estado" aria-live="polite"></span>
</div>
{/if}
