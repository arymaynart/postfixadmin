/*
 * mARTdesign (22/12/2026): bloco "Permissões do webmail" do formulário da caixa
 * (templates/permissoes_webmail.tpl).
 *
 * - Abas: clique, setas, Home e End (o foco anda com a escolha). Começa pela aba com erro, se houver.
 * - Interruptor: o resumo ao lado acompanha o estado e a lista do ajuste.
 * - Engrenagem: abre os ajustes do recurso numa janela (<dialog>) que fica dentro do formulário,
 *   para o campo continuar sendo enviado. "Aplicar" só prepara: quem grava é o "Salvar" da caixa.
 *   "Cancelar", o X e o Esc devolvem o que havia ao abrir.
 * - Sem <dialog> no navegador, ou com erro no ajuste (a página voltou do servidor), os ajustes
 *   ficam abertos no próprio bloco, como sem JavaScript.
 */
(function () {
    'use strict';

    var bloco = document.querySelector('[data-mf-perm]');
    if (!bloco) {
        return;
    }
    var cada = function (lista, fn) {
        Array.prototype.forEach.call(lista, fn);
    };

    /* abas */
    var abas = Array.prototype.slice.call(bloco.querySelectorAll('[role="tab"]'));
    var escolher = function (aba, focar) {
        abas.forEach(function (a) {
            var sel = (a === aba);
            a.setAttribute('aria-selected', sel ? 'true' : 'false');
            a.tabIndex = sel ? 0 : -1;
            var painel = document.getElementById(a.getAttribute('aria-controls'));
            if (painel) {
                painel.hidden = !sel;
            }
        });
        if (focar) {
            aba.focus();
        }
    };
    abas.forEach(function (aba, i) {
        aba.addEventListener('click', function () {
            escolher(aba, false);
        });
        aba.addEventListener('keydown', function (e) {
            var alvo = null;
            if (e.key === 'ArrowRight') {
                alvo = abas[(i + 1) % abas.length];
            } else if (e.key === 'ArrowLeft') {
                alvo = abas[(i - 1 + abas.length) % abas.length];
            } else if (e.key === 'Home') {
                alvo = abas[0];
            } else if (e.key === 'End') {
                alvo = abas[abas.length - 1];
            }
            if (alvo) {
                e.preventDefault();
                escolher(alvo, true);
            }
        });
    });
    if (abas.length > 0) {
        var inicial = abas[0];
        var erro = bloco.querySelector('[role="tabpanel"] .has-error');
        var painelErro = erro ? erro.closest('[role="tabpanel"]') : null;
        if (painelErro) {
            abas.forEach(function (a) {
                if (a.getAttribute('aria-controls') === painelErro.id) {
                    inicial = a;
                }
            });
        }
        escolher(inicial, false);
    }

    /* itens */
    cada(bloco.querySelectorAll('[data-mf-perm-item]'), function (item) {
        var chave = item.querySelector('input[type="checkbox"]');
        var resumo = item.querySelector('[data-mf-perm-resumo]');
        var ajustes = item.querySelector('[data-mf-perm-settings]');
        var campo = ajustes ? ajustes.querySelector('textarea') : null;

        var resumir = function () {
            if (!resumo) {
                return;
            }
            if (chave.checked) {
                resumo.textContent = item.getAttribute('data-resumo-ligado');
                return;
            }
            var lista = campo ? campo.value.split(/[\s,;]+/).filter(Boolean) : [];
            var mais = item.getAttribute('data-resumo-mais') || '';
            if (lista.length === 0) {
                resumo.textContent = item.getAttribute('data-resumo-vazio');
            } else if (lista.length > 2 && mais) {
                /* lista longa: os dois primeiros e "e mais N"; a lista inteira fica na janela */
                resumo.textContent = item.getAttribute('data-resumo-lista') + ' ' + lista.slice(0, 2).join(', ')
                    + ' ' + mais.replace('%d', String(lista.length - 2));
            } else {
                resumo.textContent = item.getAttribute('data-resumo-lista') + ' ' + lista.join(', ');
            }
        };
        if (chave) {
            chave.addEventListener('change', resumir);
        }

        if (!ajustes || !campo || typeof HTMLDialogElement !== 'function' || ajustes.classList.contains('has-error')) {
            return;
        }
        var engrenagem = item.querySelector('[data-mf-perm-gear]');
        var titulo = ajustes.querySelector('.mf-perm-settings-title');
        if (!engrenagem || !titulo) {
            return;
        }

        var janela = document.createElement('dialog');
        janela.className = 'mf-perm-dialog';
        /* só o título: a lista, que recebe o foco, já aponta para a descrição e a dica */
        janela.setAttribute('aria-labelledby', titulo.id);
        ajustes.parentNode.insertBefore(janela, ajustes);
        janela.appendChild(ajustes);
        ajustes.classList.add('mf-perm-settings--janela');
        cada(ajustes.querySelectorAll('[data-mf-perm-actions], [data-mf-perm-close]'), function (el) {
            el.hidden = false;
        });
        engrenagem.hidden = false;

        var aoAbrir = '';
        var fechar = function (devolver) {
            if (devolver) {
                campo.value = aoAbrir;
            }
            if (janela.open) {
                janela.close();
            }
            resumir();
            engrenagem.focus();
        };
        engrenagem.addEventListener('click', function () {
            aoAbrir = campo.value;
            janela.showModal();
            campo.focus();
        });
        ajustes.querySelector('[data-mf-perm-apply]').addEventListener('click', function () {
            fechar(false);
        });
        ajustes.querySelector('[data-mf-perm-cancel]').addEventListener('click', function () {
            fechar(true);
        });
        ajustes.querySelector('[data-mf-perm-close]').addEventListener('click', function () {
            fechar(true);
        });
        janela.addEventListener('cancel', function (e) {
            e.preventDefault();
            fechar(true);
        });
    });
})();
