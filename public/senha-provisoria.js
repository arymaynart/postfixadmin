/**
 * Senha provisória no painel (mARTdesign; troca_senha_obrigatoria/DESENHO.md, seções 2, 4 e 6):
 *  - botão "Gerar" no formulário da caixa: preenche os dois campos e deixa a senha à vista para copiar;
 *  - lista de caixas: "selecionar todas" e o botão da troca em lote só ativo com alguma caixa marcada;
 *  - resultado da troca em lote: a planilha (CSV) é montada aqui, a partir da tabela da tela;
 *    nada fica gravado no servidor.
 *
 * O gerador segue o mesmo desenho do generate_temp_password() do PHP (functions.inc.php):
 * 12 caracteres (ou o mínimo da política, se maior), com os mínimos de maiúsculas, números e
 * símbolos da política, sem os caracteres que se confundem (0, O, 1, l, I) e sem os que o
 * WhatsApp transforma em formatação (* _ ~ `). Começa sempre por letra (planilha não lê como fórmula).
 */
(function () {
    'use strict';

    var CONJ = {
        upper: 'ABCDEFGHJKLMNPQRSTUVWXYZ',
        lower: 'abcdefghijkmnopqrstuvwxyz',
        digits: '23456789',
        symbols: '!@#$%&+=?'
    };

    // inteiro uniforme em [0, n), pelo sorteio seguro do navegador
    function aleatorio(n) {
        var limite = Math.floor(0x100000000 / n) * n, b = new Uint32Array(1);
        do {
            window.crypto.getRandomValues(b);
        } while (b[0] >= limite);
        return b[0] % n;
    }

    function um(s) {
        return s.charAt(aleatorio(s.length));
    }

    function gerar(min) {
        min = min || { length: 8, upper: 2, digits: 2, symbols: 2 };
        var total = Math.max(12, min.length || 0),
            letras = CONJ.lower + CONJ.upper,
            c = [], i, j, t;

        for (i = 0; i < Math.max(2, min.upper || 0); i++) { c.push(um(CONJ.upper)); }
        for (i = 0; i < Math.max(2, min.digits || 0); i++) { c.push(um(CONJ.digits)); }
        for (i = 0; i < Math.max(2, min.symbols || 0); i++) { c.push(um(CONJ.symbols)); }
        while (c.length < total - 1) {
            c.push(um(letras + CONJ.digits));
        }
        for (i = c.length - 1; i > 0; i--) {
            j = aleatorio(i + 1);
            t = c[i]; c[i] = c[j]; c[j] = t;
        }
        return um(letras) + c.join('');
    }

    function minimosDe(campo) {
        var caixa = campo && document.querySelector('.forca-senha[data-forca-para="' + campo.id + '"]'),
            v = ((caixa && caixa.getAttribute('data-forca-min')) || '8,2,2,2').split(',');
        return { length: parseInt(v[0], 10) || 8, upper: parseInt(v[1], 10) || 2, digits: parseInt(v[2], 10) || 2, symbols: parseInt(v[3], 10) || 2 };
    }

    function ligarGerar(botao) {
        botao.addEventListener('click', function () {
            var campo = document.getElementById(botao.getAttribute('data-gerar-para')),
                conf = document.getElementById(botao.getAttribute('data-gerar-confirma')),
                aviso = document.getElementById(botao.getAttribute('data-gerar-aviso')),
                senha;
            if (!campo) {
                return;
            }
            senha = gerar(minimosDe(campo));
            [campo, conf].forEach(function (c) {
                if (c) {
                    c.type = 'text';
                    c.setAttribute('autocomplete', 'off');
                    c.setAttribute('spellcheck', 'false');
                    c.value = senha;
                    c.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            campo.focus();
            campo.select();
            if (aviso) {
                aviso.textContent = '';
                setTimeout(function () {
                    aviso.textContent = botao.getAttribute('data-gerar-texto') || '';
                }, 60);
            }
        });
    }

    function ligarLote() {
        var form = document.getElementById('lote-senhas');
        if (!form) {
            return;
        }
        var todas = document.getElementById('lote-todas'),
            botao = form.querySelector('button[type="submit"]'),
            contador = form.querySelector('.lote-contador');

        function caixas() {
            return [].slice.call(document.querySelectorAll('input[name="contas[]"][form="lote-senhas"]'));
        }

        function atualizar() {
            var lista = caixas(), n = lista.filter(function (c) { return c.checked; }).length;
            if (botao) {
                botao.disabled = n === 0;
            }
            if (contador) {
                // só regrava quando muda: o servidor já entrega o texto com 0, e a região viva não fala à toa
                var texto = (contador.getAttribute('data-modelo') || '%n').replace('%n', String(n));
                if (contador.textContent !== texto) {
                    contador.textContent = texto;
                }
            }
            if (todas) {
                todas.checked = n > 0 && n === lista.length;
                todas.indeterminate = n > 0 && n < lista.length;
            }
        }

        if (todas) {
            todas.addEventListener('change', function () {
                caixas().forEach(function (c) { c.checked = todas.checked; });
                atualizar();
            });
        }
        caixas().forEach(function (c) { c.addEventListener('change', atualizar); });
        atualizar();
    }

    // célula que começa com = + - @ vira texto na planilha (não é lida como fórmula)
    function celula(v) {
        v = String(v == null ? '' : v);
        if (/^[=+\-@\t\r]/.test(v)) {
            v = "'" + v;
        }
        return '"' + v.replace(/"/g, '""') + '"';
    }

    function ligarPlanilha() {
        var botao = document.getElementById('lote-planilha');
        if (!botao) {
            return;
        }
        botao.addEventListener('click', function () {
            var tabela = document.getElementById('lote-resultado'), linhas = [];
            [].forEach.call(tabela.querySelectorAll('tr'), function (tr) {
                linhas.push([].map.call(tr.querySelectorAll('th, td'), function (c) {
                    return celula(c.hasAttribute('data-valor') ? c.getAttribute('data-valor') : c.textContent.trim());
                }).join(';'));
            });
            var blob = new Blob(['﻿' + linhas.join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' }),
                a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = botao.getAttribute('data-arquivo') || 'senhas-provisorias.csv';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () {
                URL.revokeObjectURL(a.href);
                a.parentNode.removeChild(a);
            }, 1000);
        });
    }

    function iniciar() {
        [].forEach.call(document.querySelectorAll('[data-gerar-para]'), ligarGerar);
        ligarLote();
        ligarPlanilha();
    }

    window.SenhaProvisoria = { gerar: gerar };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
