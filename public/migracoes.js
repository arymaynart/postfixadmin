/* mARTdesign: account migrations screen (public/migracoes.php): form fields by account type, the list that refreshes
   itself while there is something in the queue, and the wait for the Microsoft authorization. */
(function () {
    'use strict';
    var $id = function (id) { return document.getElementById(id); };

    document.addEventListener('submit', function (e) {
        var texto = e.target.getAttribute('data-confirma');
        if (texto && !window.confirm(texto)) { e.preventDefault(); }
    });

    // --- form ---
    var form = $id('mig-form');
    if (form) {
        var email = $id('src_email'), usuario = $id('src_user'), porta = $id('src_port'), seguranca = $id('src_security');
        var escolheu = form.elements.id.value !== '0', mexeu = usuario.value !== '' && usuario.value !== email.value;
        var CONHECIDOS = { gmail: /@(gmail|googlemail)\.com$/i, outlook: /@(outlook|hotmail|live|msn)\.[a-z.]+$/i };
        var tipo = function () { return form.elements.provider.value; };
        var mostrar = function () {
            var t = tipo(), partes = document.querySelectorAll('[data-so]'), i, rotulo = document.querySelectorAll('.mig-salvar');
            for (i = 0; i < partes.length; i++) {
                partes[i].hidden = partes[i].getAttribute('data-so').split(' ').indexOf(t) < 0;
            }
            for (i = 0; i < rotulo.length; i++) {
                rotulo[i].textContent = rotulo[i].getAttribute(t === 'outlook' ? 'data-codigo' : 'data-salvar');
            }
            $id('src_secret').setAttribute('aria-describedby', t === 'gmail' ? 'ajuda-src_secret ajuda-gmail' : 'ajuda-src_secret');
        };
        form.addEventListener('change', function (e) {
            if (e.target.name === 'provider') { escolheu = true; mostrar(); }
        });
        email.addEventListener('input', function () {
            if (!mexeu) { usuario.value = email.value; }
        });
        email.addEventListener('change', function () { // a known domain chooses the type, until the person chooses one
            if (escolheu) { return; }
            Object.keys(CONHECIDOS).forEach(function (t) {
                var r = form.querySelector('input[name=provider][value=' + t + ']');
                if (CONHECIDOS[t].test(email.value.trim()) && !r.disabled) { r.checked = true; mostrar(); }
            });
        });
        usuario.addEventListener('input', function () { mexeu = usuario.value !== ''; });
        seguranca.addEventListener('change', function () { porta.value = seguranca.options[seguranca.selectedIndex].getAttribute('data-porta'); });
        mostrar();
        var ruim = form.querySelector('.has-error input:checked, .has-error [aria-invalid=true]');
        (ruim || (form.elements.id.value === '0' ? form.querySelector('input[name=provider]:checked') : email)).focus({ preventScroll: !ruim });
    }

    // --- list: reads the page again and changes only the rows that changed ---
    var lista = $id('mig-lista');
    if (lista) {
        var ler = function () {
            if (document.hidden) { return; }
            // a row may change places: never under the pointer that is about to click
            if (window.matchMedia('(hover: hover)').matches && lista.querySelector('.mig-acoes :hover')) { return; }
            fetch(window.location.href, { credentials: 'same-origin' }).then(function (r) {
                if (r.redirected) { throw new Error('session'); }
                if (!r.ok) { throw new Error('http'); }
                return r.text();
            }).then(function (html) {
                var nova = new DOMParser().parseFromString(html, 'text/html').getElementById('mig-lista');
                if (!nova) { return; }
                var antes = {}, foco = document.activeElement && document.activeElement.getAttribute('data-foco'), avisos = [];
                Array.prototype.forEach.call(lista.querySelectorAll('tr[data-id]'), function (tr) { antes[tr.getAttribute('data-id')] = tr; });
                Array.prototype.forEach.call(nova.querySelectorAll('tr[data-id]'), function (tr) {
                    var velha = antes[tr.getAttribute('data-id')];
                    if (!velha) { return; }
                    if (velha.getAttribute('data-status') !== tr.getAttribute('data-status')) {
                        avisos.push(tr.querySelector('.mf-mig-conta').textContent + ': ' + tr.querySelector('.mf-mig-selo').textContent.trim());
                    }
                    var d = velha.querySelector('details'), n = tr.querySelector('details');
                    if (d && n && d.open) { n.open = true; }
                });
                var a = lista.querySelector('.mf-table-wrapper'), b = nova.querySelector('.mf-table-wrapper');
                if (a.innerHTML !== b.innerHTML) {
                    a.innerHTML = b.innerHTML;
                    if (foco) {
                        var alvo = a.querySelector('[data-foco="' + foco + '"]') || a.querySelector('tr[data-id="' + foco.split('-')[1] + '"] .mig-acoes [data-foco]');
                        if (alvo) { alvo.focus({ preventScroll: true }); }
                    }
                }
                $id('mig-conta').textContent = a.querySelectorAll('tr[data-id]').length;
                if (avisos.length) { $id('mig-aviso').textContent = avisos.join('. '); }
                if (!nova.hasAttribute('data-viva')) { window.clearInterval(relogio); }
            }).catch(function (e) { // a network failure tries again in 10 s; a session that ended goes to the login
                if (e.message === 'session') { window.clearInterval(relogio); window.location.reload(); }
            });
        };
        var relogio = lista.hasAttribute('data-viva') ? window.setInterval(ler, 10000) : 0;
    }

    // --- Microsoft code ---
    var codigo = $id('mig-codigo');
    if (codigo) {
        var espera = $id('mig-espera'), copiar = $id('mig-copiar'), rotuloCopiar = copiar.textContent;
        var fim = function (texto) {
            espera.classList.add('mf-mig-espera--fim');
            espera.lastElementChild.textContent = texto;
            $id('mig-validade').hidden = true;
            copiar.hidden = true;
            document.querySelector('.mf-mig-codigo').classList.add('mf-mig-codigo--fim');
            var f = document.querySelector('.mf-form-sheet-footer .mf-mig-form');
            f.removeAttribute('data-confirma');
            var b = f.querySelector('button');
            b.style.transition = 'none'; // straight to orange, without the fade from the grey button
            b.className = 'mf-btn-primary';
        };
        var perguntar = function () {
            var dados = new URLSearchParams({ acao: 'verificar', id: codigo.getAttribute('data-id'), token: codigo.getAttribute('data-token') });
            fetch(window.location.pathname, { method: 'POST', credentials: 'same-origin', body: dados }).then(function (r) {
                if (r.redirected || r.status === 419) { return { r: 'sessao', texto: codigo.getAttribute('data-sessao') }; }
                if (!r.ok) { throw new Error('http'); }
                return r.json();
            }).then(function (j) {
                if (j.r === 'ok') { window.location.href = window.location.pathname; return; }
                if (j.r === 'pendente') { agenda(); return; }
                fim(j.texto);
            }).catch(agenda);
        };
        var agenda = function () { window.setTimeout(perguntar, Number(codigo.getAttribute('data-intervalo')) * 1000); };
        agenda();
        copiar.addEventListener('click', function () {
            navigator.clipboard.writeText(copiar.getAttribute('data-texto')).then(function () {
                copiar.style.minWidth = copiar.offsetWidth + 'px'; // the neighbour must not slide under the pointer
                copiar.textContent = copiar.getAttribute('data-feito');
                window.setTimeout(function () { copiar.textContent = rotuloCopiar; }, 2500);
            }, function () { window.prompt(rotuloCopiar, copiar.getAttribute('data-texto')); });
        });
    }
})();
