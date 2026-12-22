/*
 * mARTdesign (22/12/2026): bloco "Permissões do webmail" do formulário da caixa
 * (templates/permissoes_webmail.tpl). Layout aprovado pelo Ary no artefato
 * "Permissões do webmail: layout do bloco".
 *
 * - Abas: clique, setas, Home e End entre as abas à vista (o foco anda com a escolha). Começa
 *   pela aba com erro, se houver.
 * - Faixa sem rolagem: as abas que não cabem saem da faixa e vão para o menu do botão de três
 *   pontinhos. A aba aberta fica sempre à vista (escolhida no menu, ela toma o último lugar).
 *   Recalcula quando a faixa muda de largura e quando as fontes terminam de carregar.
 * - Menu: abre e fecha no botão; setas, Home e End entre os itens; Esc fecha e devolve o foco ao
 *   botão; clique fora fecha. Sem espaço embaixo dentro da folha do formulário, abre para cima.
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
    var lista = function (nos) {
        return Array.prototype.slice.call(nos);
    };

    var faixa = bloco.querySelector('[data-mf-perm-strip]');
    var abas = lista(bloco.querySelectorAll('[role="tab"]'));
    var mais = bloco.querySelector('[data-mf-perm-more]');
    var menu = bloco.querySelector('[data-mf-perm-menu]');
    var itensMenu = menu ? lista(menu.querySelectorAll('[role="menuitem"]')) : [];

    var abaDoItem = function (item) {
        return document.getElementById(item.getAttribute('data-aba'));
    };
    var itensVisiveis = function () {
        return itensMenu.filter(function (item) {
            return !item.parentNode.hidden;
        });
    };

    /* faixa: o que cabe fica nela, o resto vai para o menu */
    var arrumar = function () {
        if (!faixa || !mais || !menu || abas.length === 0) {
            return;
        }
        faixa.classList.add('mf-perm-strip--medida');
        abas.forEach(function (a) {
            a.hidden = false;
        });
        mais.hidden = true;
        var estiloAbas = window.getComputedStyle(abas[0].parentNode);
        var vao = parseFloat(estiloAbas.columnGap) || 28;
        var vaoBotao = parseFloat(window.getComputedStyle(faixa).columnGap) || 16;
        var largura = faixa.clientWidth;
        var w = abas.map(function (a) {
            return a.getBoundingClientRect().width;
        });
        var soma = function (indices) {
            return indices.reduce(function (s, i, k) {
                return s + w[i] + (k ? vao : 0);
            }, 0);
        };
        var todas = abas.map(function (a, i) {
            return i;
        });
        var mostrar = todas;
        if (soma(todas) > largura) {
            var livre = largura - 36 - vaoBotao;
            mostrar = [];
            for (var i = 0; i < abas.length; i++) {
                if (soma(mostrar.concat([i])) > livre) {
                    break;
                }
                mostrar.push(i);
            }
            var ativa = abas.findIndex(function (a) {
                return a.getAttribute('aria-selected') === 'true';
            });
            if (ativa >= 0 && mostrar.indexOf(ativa) === -1) {
                while (mostrar.length && soma(mostrar.concat([ativa])) > livre) {
                    mostrar.pop();
                }
                mostrar.push(ativa);
            }
        }
        abas.forEach(function (a, i) {
            a.hidden = mostrar.indexOf(i) === -1;
        });
        var algum = false;
        itensMenu.forEach(function (item) {
            var aba = abaDoItem(item);
            var fora = !!aba && aba.hidden;
            item.parentNode.hidden = !fora;
            algum = algum || fora;
        });
        mais.hidden = !algum;
        if (!algum) {
            /* a tela alargou e tudo coube: o foco que estava no menu volta ao lugar da aba */
            var focoNoMenu = !!menu && menu.contains(document.activeElement);
            fecharMenu(false);
            if (focoNoMenu) {
                var aberta = abas.filter(function (a) {
                    return a.getAttribute('aria-selected') === 'true';
                })[0];
                if (aberta) {
                    aberta.focus();
                }
            }
        } else if (menu && !menu.hidden && menu.contains(document.activeElement) && document.activeElement.parentNode.hidden) {
            var primeiroVisivel = itensVisiveis()[0];
            if (primeiroVisivel) {
                primeiroVisivel.focus();
            }
        }
    };

    /* abas */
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
        arrumar();
        if (focar) {
            aba.focus();
        }
    };
    abas.forEach(function (aba) {
        aba.addEventListener('click', function () {
            escolher(aba, false);
        });
        aba.addEventListener('keydown', function (e) {
            var vistas = abas.filter(function (a) {
                return !a.hidden;
            });
            var i = vistas.indexOf(aba);
            var alvo = null;
            if (e.key === 'ArrowRight') {
                alvo = vistas[(i + 1) % vistas.length];
            } else if (e.key === 'ArrowLeft') {
                alvo = vistas[(i - 1 + vistas.length) % vistas.length];
            } else if (e.key === 'Home') {
                alvo = vistas[0];
            } else if (e.key === 'End') {
                alvo = vistas[vistas.length - 1];
            }
            if (alvo) {
                e.preventDefault();
                escolher(alvo, true);
            }
        });
    });

    /* menu de três pontinhos */
    var fecharMenu = function (devolver) {
        if (!menu || menu.hidden) {
            return;
        }
        menu.hidden = true;
        mais.setAttribute('aria-expanded', 'false');
        if (devolver) {
            mais.focus();
        }
    };
    var abrirMenu = function () {
        menu.classList.remove('mf-perm-menu--acima');
        menu.hidden = false;
        mais.setAttribute('aria-expanded', 'true');
        var folha = bloco.closest('.mf-form-sheet') || document.body;
        if (menu.getBoundingClientRect().bottom > folha.getBoundingClientRect().bottom) {
            menu.classList.add('mf-perm-menu--acima');
        }
        var primeiro = itensVisiveis()[0];
        if (primeiro) {
            primeiro.focus();
        }
    };
    if (mais && menu) {
        mais.addEventListener('click', function () {
            if (menu.hidden) {
                abrirMenu();
            } else {
                fecharMenu(true);
            }
        });
        mais.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' && menu.hidden) {
                e.preventDefault();
                abrirMenu();
            }
        });
        itensMenu.forEach(function (item) {
            item.addEventListener('click', function () {
                var aba = abaDoItem(item);
                fecharMenu(false);
                if (aba) {
                    escolher(aba, true);
                }
            });
        });
        menu.addEventListener('keydown', function (e) {
            var vistos = itensVisiveis();
            var i = vistos.indexOf(document.activeElement);
            var alvo = null;
            if (e.key === 'Escape') {
                e.preventDefault();
                fecharMenu(true);
            } else if (e.key === 'ArrowDown') {
                alvo = vistos[(i + 1) % vistos.length];
            } else if (e.key === 'ArrowUp') {
                alvo = vistos[(i - 1 + vistos.length) % vistos.length];
            } else if (e.key === 'Home') {
                alvo = vistos[0];
            } else if (e.key === 'End') {
                alvo = vistos[vistos.length - 1];
            } else if (e.key === 'Tab') {
                fecharMenu(false);
            }
            if (alvo) {
                e.preventDefault();
                alvo.focus();
            }
        });
        document.addEventListener('click', function (e) {
            if (!menu.hidden && !menu.contains(e.target) && !mais.contains(e.target)) {
                fecharMenu(false);
            }
        });
    }

    /* aba inicial: a que tem erro, se houver */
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
    if (faixa) {
        var pedido = 0;
        var agendar = function () {
            window.cancelAnimationFrame(pedido);
            pedido = window.requestAnimationFrame(arrumar);
        };
        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(agendar).observe(faixa);
        } else {
            window.addEventListener('resize', agendar);
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(agendar);
        }
    }

    /* recursos com ajustes: a engrenagem abre a janela */
    lista(bloco.querySelectorAll('[data-mf-perm-item]')).forEach(function (item) {
        var ajustes = item.querySelector('[data-mf-perm-settings]');
        var campo = ajustes ? ajustes.querySelector('textarea') : null;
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
        lista(ajustes.querySelectorAll('[data-mf-perm-actions], [data-mf-perm-close]')).forEach(function (el) {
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
