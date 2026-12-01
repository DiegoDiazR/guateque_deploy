/*
 * INFORME GENERAL (2026-11-30). Pantalla de Informes, pestaña "Informe general".
 *
 * La persona arma el informe: de qué (predios o vigencias), agrupado o no, los filtros, las columnas y el
 * orden. Esta pantalla solo manda CLAVES del catálogo y valores; el servidor valida todo y arma la consulta
 * (App\Support\Informes\Constructor). El HTML está en resources/views/informes/_general.blade.php.
 *
 * La configuración que viaja:
 *   { fuente, agrupar, filtros: [{c, v}], columnas: [clave], orden: {c, d} }
 */
(function () {
    'use strict';

    var raiz = document.getElementById('ig');
    if (!raiz) { return; }

    var TOKEN = raiz.getAttribute('data-token');
    var catalogo = null;       // lo que entrega el servidor
    var fuente = null;         // la fuente elegida (objeto del catálogo)
    var estado = {             // lo que la persona ha armado
        agrupar: '',
        filtros: [],           // [{c, v}]
        columnas: [],          // [clave]
        orden: { c: '', d: 'asc' }
    };
    var vista = { pagina: 1, porPagina: 25, paginas: 1, hay: false };
    var ocupado = false;

    function el(id) { return document.getElementById(id); }
    function esc(v) { return (typeof escHtml === 'function') ? escHtml(v) : String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
    function aviso(titulo, texto) {
        if (typeof avisoError === 'function') { avisoError(titulo, texto); } else { alert(titulo + '\n' + texto); }
    }
    function sinTildes(t) { return String(t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
    function miles(n) { return Number(n).toLocaleString('es-CO', { maximumFractionDigits: 0 }); }
    function columna(c) { return fuente.columnas.filter(function (x) { return x.c === c; })[0]; }
    function filtro(c) { return fuente.filtros.filter(function (x) { return x.c === c; })[0]; }

    /* ------------------------------------------------------------------ servidor */

    function pedir(ruta, datos) {
        return fetch('/informes/general/' + ruta, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': TOKEN, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: JSON.stringify(datos || {})
        });
    }

    // Lee la respuesta JSON; si es un rechazo, muestra el mensaje del servidor y corta.
    function leer(resp) {
        if (resp.status === 401 || resp.status === 419) {
            if (typeof avisoSesionVencida === 'function') { avisoSesionVencida(); } else { aviso('Sesión terminada', 'Vuelva a iniciar sesión.'); }
            throw new Error('sesion');
        }
        return resp.json().catch(function () { return null; }).then(function (j) {
            if (!resp.ok || !j || !j.ok) {
                aviso('No se pudo generar el informe', (j && j.mensaje) || 'El servidor no respondió como se esperaba. Intente de nuevo.');
                throw new Error('rechazo');
            }
            return j;
        });
    }

    function sinRed(e) {
        if (e && e instanceof TypeError) { aviso('Sin conexión', 'No se pudo comunicar con el servidor. Revise la conexión e intente de nuevo.'); }
    }

    function config() {
        return {
            fuente: fuente.c,
            agrupar: estado.agrupar,
            filtros: estado.filtros.map(function (f) { return { c: f.c, v: f.v }; }),
            columnas: estado.columnas.slice(),
            orden: { c: estado.orden.c, d: estado.orden.d }
        };
    }

    function ocupar(si, texto) {
        ocupado = si;
        ['ig-ver', 'ig-excel', 'ig-pdf'].forEach(function (id) { el(id).disabled = si; });
        el('ig-estado').textContent = si ? (texto || '') : '';
    }

    /* ------------------------------------------------------------------ paso 1: fuente y agrupación */

    function elegirFuente(clave, conservar) {
        fuente = catalogo.fuentes.filter(function (f) { return f.c === clave; })[0] || catalogo.fuentes[0];
        el('ig-fuente').value = fuente.c;
        el('ig-fuente-ayuda').textContent = fuente.ayuda;
        if (!conservar) {
            estado.agrupar = '';
            estado.filtros = [];
            estado.columnas = [];
            estado.orden = { c: '', d: 'asc' };
        }
        var op = '<option value="">Sin agrupar: una fila por ' + esc(fuente.fila) + '</option>';
        fuente.columnas.forEach(function (c) {
            if (c.agrupa) { op += '<option value="' + esc(c.c) + '">' + esc(c.t) + '</option>'; }
        });
        el('ig-agrupar').innerHTML = op;
        el('ig-agrupar').value = estado.agrupar;
        pintarTodo();
    }

    function pintarTodo() {
        pintarOpcionesFiltro();
        pintarFiltros();
        pintarDisponibles();
        pintarElegidas();
        ocultarVista();
    }

    /* ------------------------------------------------------------------ paso 2: filtros */

    function pintarOpcionesFiltro() {
        var usados = {};
        estado.filtros.forEach(function (f) { usados[f.c] = true; });
        var html = '<option value="">+ Agregar un filtro…</option>';
        var grupo = null;
        fuente.filtros.forEach(function (f) {
            if (usados[f.c]) { return; }
            if (f.g !== grupo) { html += (grupo === null ? '' : '</optgroup>') + '<optgroup label="' + esc(f.g) + '">'; grupo = f.g; }
            html += '<option value="' + esc(f.c) + '">' + esc(f.t) + '</option>';
        });
        html += grupo === null ? '' : '</optgroup>';
        el('ig-filtro-nuevo').innerHTML = html;
    }

    function valorInicial(def) {
        if (def.tipo === 'texto') { return ''; }
        if (def.tipo === 'lista') { return []; }
        if (def.tipo === 'sino') { return true; }
        return [null, null];
    }

    function pintarFiltros() {
        var caja = el('ig-filtros');
        if (!estado.filtros.length) {
            caja.innerHTML = '<div class="ig-vacio">Sin filtros: el informe trae todo.</div>';
            return;
        }
        var html = '';
        estado.filtros.forEach(function (f, i) {
            var d = filtro(f.c);
            if (!d) { return; }
            html += '<div class="ig-filtro" data-i="' + i + '"><div class="ig-filtro-nombre">' + esc(d.t) + '</div><div class="ig-filtro-valor">';
            if (d.tipo === 'texto') {
                html += '<input type="text" class="form-control ig-largo" data-campo="texto" maxlength="100" value="' + esc(f.v) + '" placeholder="Contiene…" autocomplete="off">';
            } else if (d.tipo === 'lista') {
                if ((d.opciones || []).length <= 8) {
                    (d.opciones || []).forEach(function (o) {
                        var marcado = f.v.map(String).indexOf(String(o[0])) !== -1;
                        html += '<label class="ig-opcion"><input type="checkbox" data-campo="opcion" value="' + esc(o[0]) + '"' + (marcado ? ' checked' : '') + '> ' + esc(o[1]) + '</label>';
                    });
                } else {
                    html += '<select multiple class="form-control ig-largo" data-campo="multiple" size="5">';
                    (d.opciones || []).forEach(function (o) {
                        var marcado = f.v.map(String).indexOf(String(o[0])) !== -1;
                        html += '<option value="' + esc(o[0]) + '"' + (marcado ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
                    });
                    html += '</select><span class="ig-entre">Ctrl + clic para elegir varios</span>';
                }
            } else if (d.tipo === 'sino') {
                html += '<select class="form-control" data-campo="sino"><option value="1"' + (f.v ? ' selected' : '') + '>Sí</option><option value="0"' + (f.v ? '' : ' selected') + '>No</option></select>';
            } else {
                var tipo = d.tipo === 'fecha' ? 'date' : 'text';
                var extra = d.tipo === 'fecha' ? '' : ' inputmode="numeric" autocomplete="off" placeholder="' + (d.tipo === 'dinero' ? '$' : '') + '"';
                html += '<span class="ig-entre">Desde</span><input type="' + tipo + '" class="form-control" data-campo="desde" value="' + esc(mostrar(f.v[0], d.tipo)) + '"' + extra + '>'
                      + '<span class="ig-entre">hasta</span><input type="' + tipo + '" class="form-control" data-campo="hasta" value="' + esc(mostrar(f.v[1], d.tipo)) + '"' + extra + '>';
            }
            if (d.ayuda) { html += '<span class="ig-entre">' + esc(d.ayuda) + '</span>'; }
            html += '</div><button type="button" class="ig-quitar" data-campo="quitar" title="Quitar este filtro" aria-label="Quitar el filtro ' + esc(d.t) + '"><i class="fa fa-times"></i></button></div>';
        });
        caja.innerHTML = html;
    }

    function mostrar(v, tipo) {
        if (v === null || v === undefined || v === '') { return ''; }
        return tipo === 'dinero' ? miles(v) : String(v);
    }

    // Lo que hay escrito en la casilla de un filtro, ya en la forma que espera el servidor.
    function leerFiltro(fila) {
        var i = Number(fila.getAttribute('data-i'));
        var f = estado.filtros[i];
        var d = filtro(f.c);
        if (d.tipo === 'texto') {
            f.v = fila.querySelector('[data-campo="texto"]').value;
        } else if (d.tipo === 'lista') {
            var sel = fila.querySelector('[data-campo="multiple"]');
            var valores = [];
            if (sel) {
                [].forEach.call(sel.options, function (o) { if (o.selected) { valores.push(o.value); } });
            } else {
                [].forEach.call(fila.querySelectorAll('[data-campo="opcion"]'), function (c) { if (c.checked) { valores.push(c.value); } });
            }
            f.v = valores;
        } else if (d.tipo === 'sino') {
            f.v = fila.querySelector('[data-campo="sino"]').value === '1';
        } else {
            var num = function (t) {
                t = String(t).trim();
                if (t === '') { return null; }
                if (d.tipo === 'fecha') { return t; }
                var n = t.replace(/[^0-9-]/g, '');   // pesos y años enteros: sin puntos de miles
                return n === '' || n === '-' ? null : Number(n);
            };
            f.v = [num(fila.querySelector('[data-campo="desde"]').value), num(fila.querySelector('[data-campo="hasta"]').value)];
        }
    }

    /* ------------------------------------------------------------------ paso 3: columnas */

    function pintarDisponibles() {
        var buscar = sinTildes(el('ig-buscar-columna').value.trim());
        var agrupado = estado.agrupar !== '';
        el('ig-nota-agrupado').style.display = agrupado ? '' : 'none';
        var html = '';
        var grupo = null;
        var hay = false;
        fuente.columnas.forEach(function (c) {
            if (buscar && sinTildes(c.t).indexOf(buscar) === -1) { return; }
            if (c.g !== grupo) { html += '<h5>' + esc(c.g) + '</h5>'; grupo = c.g; }
            var apagada = agrupado && !c.suma;
            var marcada = estado.columnas.indexOf(c.c) !== -1;
            html += '<label class="' + (apagada ? 'ig-apagada' : '') + '"><input type="checkbox" value="' + esc(c.c) + '"' + (marcada ? ' checked' : '') + (apagada ? ' disabled' : '') + '> ' + esc(c.t) + '</label>';
            hay = true;
        });
        el('ig-disponibles').innerHTML = hay ? html : '<div class="ig-vacio">Ninguna columna con ese nombre.</div>';
    }

    // Las columnas que de verdad salen en el informe (agrupado: el grupo, la cantidad y las sumas).
    function columnasDeSalida() {
        var salida = [];
        if (estado.agrupar !== '') {
            var d = columna(estado.agrupar);
            salida.push({ c: d.c, t: d.t });
            salida.push({ c: 'cantidad', t: 'Cantidad de ' + (fuente.fila === 'predio' ? 'predios' : 'vigencias') });
            estado.columnas.forEach(function (c) { var x = columna(c); if (x && x.suma) { salida.push({ c: x.c, t: x.t }); } });
        } else {
            estado.columnas.forEach(function (c) { var x = columna(c); if (x) { salida.push({ c: x.c, t: x.t }); } });
        }
        return salida;
    }

    function pintarElegidas() {
        var agrupado = estado.agrupar !== '';
        // Agrupado: las que no se suman dejan de estar elegidas.
        if (agrupado) {
            estado.columnas = estado.columnas.filter(function (c) { var x = columna(c); return x && x.suma; });
        }
        var lista = el('ig-elegidas');
        var html = '';
        if (agrupado) {
            var d = columna(estado.agrupar);
            html += '<li><span class="ig-n">1</span><span class="ig-t">' + esc(d.t) + ' <small class="ig-ayuda">(el grupo)</small></span></li>'
                  + '<li><span class="ig-n">2</span><span class="ig-t">Cantidad de ' + (fuente.fila === 'predio' ? 'predios' : 'vigencias') + '</span></li>';
        }
        var base = agrupado ? 2 : 0;
        estado.columnas.forEach(function (c, i) {
            var x = columna(c);
            html += '<li data-c="' + esc(c) + '"><span class="ig-n">' + (base + i + 1) + '</span><span class="ig-t">' + esc(x.t) + (agrupado ? ' <small class="ig-ayuda">(suma)</small>' : '') + '</span>'
                  + '<button type="button" data-mover="-1" title="Subir" aria-label="Subir ' + esc(x.t) + '"' + (i === 0 ? ' disabled' : '') + '><i class="fa fa-angle-up"></i></button>'
                  + '<button type="button" data-mover="1" title="Bajar" aria-label="Bajar ' + esc(x.t) + '"' + (i === estado.columnas.length - 1 ? ' disabled' : '') + '><i class="fa fa-angle-down"></i></button>'
                  + '<button type="button" data-mover="0" title="Quitar" aria-label="Quitar ' + esc(x.t) + '"><i class="fa fa-times"></i></button></li>';
        });
        lista.innerHTML = html || '<li class="ig-vacio">Marque a la izquierda las columnas que quiere ver.</li>';
        el('ig-cuenta').textContent = columnasDeSalida().length;

        var salida = columnasDeSalida();
        var op = '';
        salida.forEach(function (c) { op += '<option value="' + esc(c.c) + '">' + esc(c.t) + '</option>'; });
        el('ig-orden').innerHTML = op || '<option value="">(elija columnas)</option>';
        if (!salida.some(function (c) { return c.c === estado.orden.c; })) { estado.orden.c = salida.length ? salida[0].c : ''; }
        el('ig-orden').value = estado.orden.c;
        el('ig-sentido').value = estado.orden.d;
    }

    /* ------------------------------------------------------------------ vista previa */

    function ocultarVista() {
        vista.hay = false;
        el('ig-vista').style.display = 'none';
    }

    function formato(v, tipo) {
        if (v === null || v === undefined) { return ''; }
        if (tipo === 'dinero') { return '$ ' + miles(v); }
        if (tipo === 'decimal') { return Number(v).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        if (tipo === 'fecha') { return String(v).substr(8, 2) + '/' + String(v).substr(5, 2) + '/' + String(v).substr(0, 4); }
        return String(v);
    }

    function clase(tipo) { return tipo === 'dinero' || tipo === 'decimal' ? 'ig-num' : (tipo === 'entero' || tipo === 'fecha' ? 'ig-cen' : ''); }

    function validarAntes() {
        if (estado.agrupar === '' && !estado.columnas.length) {
            aviso('Faltan las columnas', 'Marque al menos una columna en el paso 3.');
            return false;
        }
        return true;
    }

    function verVista(pagina) {
        if (ocupado || !validarAntes()) { return; }
        vista.pagina = pagina || 1;
        ocupar(true, 'Consultando…');
        pedir('vista', { config: JSON.stringify(config()), pagina: vista.pagina, porPagina: vista.porPagina })
            .then(leer)
            .then(function (r) {
                vista.hay = true;
                vista.pagina = r.pagina;
                vista.paginas = r.paginas;
                estado.orden = r.orden;
                el('ig-orden').value = r.orden.c;
                el('ig-sentido').value = r.orden.d;

                var cab = '';
                r.columnas.forEach(function (c) {
                    var flecha = c.c === r.orden.c ? (r.orden.d === 'desc' ? ' <i class="fa fa-caret-down"></i>' : ' <i class="fa fa-caret-up"></i>') : '';
                    cab += '<th data-c="' + esc(c.c) + '" title="Ordenar por esta columna">' + esc(c.t) + flecha + '</th>';
                });
                el('ig-cabecera').innerHTML = cab;

                var cuerpo = '';
                r.filas.forEach(function (f) {
                    cuerpo += '<tr>';
                    r.columnas.forEach(function (c, i) { cuerpo += '<td class="' + clase(c.tipo) + '">' + esc(formato(f[i], c.tipo)) + '</td>'; });
                    cuerpo += '</tr>';
                });
                if (!r.filas.length) {
                    cuerpo = '<tr><td colspan="' + r.columnas.length + '" class="ig-vacio" style="text-align: center;">Ninguna fila con esos filtros.</td></tr>';
                }
                el('ig-filas').innerHTML = cuerpo;

                var pie = '';
                var haySumas = r.total > 0 && r.columnas.some(function (c) { return c.suma; });
                if (haySumas) {
                    r.columnas.forEach(function (c, i) {
                        if (c.suma) {
                            var v = r.totales[c.alias] || 0;
                            pie += '<td class="' + clase(c.tipo) + '">' + esc(c.tipo === 'entero' ? miles(v) : formato(v, c.tipo)) + '</td>';
                        } else {
                            pie += '<td>' + (i === 0 ? 'Total' : '') + '</td>';
                        }
                    });
                }
                el('ig-totales').innerHTML = pie;

                el('ig-total').textContent = miles(r.total) + ' ' + (r.agrupado ? (r.total === 1 ? 'grupo' : 'grupos') : (r.total === 1 ? r.fila[0] : r.fila[1]));
                el('ig-descripcion').textContent = r.descripcion.length ? ' · ' + r.descripcion.join(' · ') : ' · sin filtros';
                el('ig-pagina').textContent = 'Página ' + miles(r.pagina) + ' de ' + miles(r.paginas);
                el('ig-anterior').disabled = r.pagina <= 1;
                el('ig-siguiente').disabled = r.pagina >= r.paginas;
                el('ig-vista').style.display = '';
            })
            .catch(sinRed)
            .then(function () { ocupar(false); });
    }

    function descargar(ruta, texto) {
        if (ocupado || !validarAntes()) { return; }
        ocupar(true, texto);
        var nombre = 'informe';
        pedir(ruta, { config: JSON.stringify(config()) })
            .then(function (resp) {
                var tipo = (resp.headers.get('content-type') || '').toLowerCase();
                if (!resp.ok || tipo.indexOf('application/json') === 0) { return leer(resp).then(function () { throw new Error('rechazo'); }); }
                nombre = (typeof nombreDescarga === 'function') ? nombreDescarga(resp, 'informe') : 'informe';
                return resp.blob();
            })
            .then(function (blob) {
                if (typeof guardarBlob === 'function') { guardarBlob(blob, nombre); return; }
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = nombre;
                document.body.appendChild(a);
                a.click();
                a.remove();
            })
            .catch(sinRed)
            .then(function () { ocupar(false); });
    }

    /* ------------------------------------------------------------------ plantillas */

    function aplicarPlantilla(p) {
        var c = p.config;
        fuente = catalogo.fuentes.filter(function (f) { return f.c === c.fuente; })[0];
        estado.agrupar = c.agrupar || '';
        estado.filtros = (c.filtros || []).map(function (f) { return { c: f.c, v: JSON.parse(JSON.stringify(f.v)) }; });
        estado.columnas = (c.columnas || []).slice();
        estado.orden = { c: (c.orden && c.orden.c) || '', d: (c.orden && c.orden.d) || 'asc' };
        el('ig-buscar-columna').value = '';
        elegirFuente(fuente.c, true);
        verVista(1);
    }

    /* ------------------------------------------------------------------ eventos */

    function conectar() {
        el('ig-fuente').addEventListener('change', function () { elegirFuente(this.value, false); });
        el('ig-agrupar').addEventListener('change', function () {
            estado.agrupar = this.value;
            pintarDisponibles();
            pintarElegidas();
            ocultarVista();
        });

        el('ig-filtro-nuevo').addEventListener('change', function () {
            var d = filtro(this.value);
            if (!d) { return; }
            if (estado.filtros.length >= catalogo.limites.filtros) { aviso('Demasiados filtros', 'El informe admite hasta ' + catalogo.limites.filtros + ' filtros.'); this.value = ''; return; }
            estado.filtros.push({ c: d.c, v: valorInicial(d) });
            pintarOpcionesFiltro();
            pintarFiltros();
            ocultarVista();
            var nuevo = el('ig-filtros').querySelector('.ig-filtro:last-child input, .ig-filtro:last-child select');
            if (nuevo) { nuevo.focus(); }
        });
        el('ig-filtros').addEventListener('click', function (e) {
            var b = e.target.closest('[data-campo="quitar"]');
            if (!b) { return; }
            estado.filtros.splice(Number(b.closest('.ig-filtro').getAttribute('data-i')), 1);
            pintarOpcionesFiltro();
            pintarFiltros();
            ocultarVista();
        });
        var alCambiarFiltro = function (e) {
            var fila = e.target.closest('.ig-filtro');
            if (!fila || e.target.closest('[data-campo="quitar"]')) { return; }
            leerFiltro(fila);
            ocultarVista();
        };
        el('ig-filtros').addEventListener('input', alCambiarFiltro);
        el('ig-filtros').addEventListener('change', alCambiarFiltro);
        // Los valores en pesos se ven con puntos de miles al salir de la casilla.
        el('ig-filtros').addEventListener('focusout', function (e) {
            var fila = e.target.closest('.ig-filtro');
            if (!fila || !e.target.matches('[data-campo="desde"], [data-campo="hasta"]')) { return; }
            var f = estado.filtros[Number(fila.getAttribute('data-i'))];
            var d = filtro(f.c);
            if (d.tipo !== 'dinero') { return; }
            e.target.value = mostrar(f.v[e.target.getAttribute('data-campo') === 'desde' ? 0 : 1], 'dinero');
        });
        el('ig-filtros').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); verVista(1); }
        });

        el('ig-buscar-columna').addEventListener('input', pintarDisponibles);
        el('ig-disponibles').addEventListener('change', function (e) {
            if (e.target.type !== 'checkbox') { return; }
            var c = e.target.value;
            var i = estado.columnas.indexOf(c);
            if (e.target.checked && i === -1) {
                if (estado.columnas.length >= catalogo.limites.columnas) {
                    e.target.checked = false;
                    aviso('Demasiadas columnas', 'El informe admite hasta ' + catalogo.limites.columnas + ' columnas.');
                    return;
                }
                estado.columnas.push(c);
            } else if (!e.target.checked && i !== -1) {
                estado.columnas.splice(i, 1);
            }
            pintarElegidas();
            ocultarVista();
        });
        el('ig-elegidas').addEventListener('click', function (e) {
            var b = e.target.closest('button[data-mover]');
            if (!b) { return; }
            var c = b.closest('li').getAttribute('data-c');
            var i = estado.columnas.indexOf(c);
            var paso = Number(b.getAttribute('data-mover'));
            if (i === -1) { return; }
            if (paso === 0) {
                estado.columnas.splice(i, 1);
            } else {
                var j = i + paso;
                if (j < 0 || j >= estado.columnas.length) { return; }
                estado.columnas.splice(j, 0, estado.columnas.splice(i, 1)[0]);
            }
            pintarDisponibles();
            pintarElegidas();
            ocultarVista();
        });
        el('ig-quitar-todas').addEventListener('click', function () {
            estado.columnas = [];
            pintarDisponibles();
            pintarElegidas();
            ocultarVista();
        });
        el('ig-orden').addEventListener('change', function () { estado.orden.c = this.value; if (vista.hay) { verVista(1); } });
        el('ig-sentido').addEventListener('change', function () { estado.orden.d = this.value; if (vista.hay) { verVista(1); } });

        el('ig-ver').addEventListener('click', function () { verVista(1); });
        el('ig-excel').addEventListener('click', function () { descargar('excel', 'Generando el Excel…'); });
        el('ig-pdf').addEventListener('click', function () { descargar('pdf', 'Generando el PDF…'); });

        el('ig-cabecera').addEventListener('click', function (e) {
            var th = e.target.closest('th[data-c]');
            if (!th) { return; }
            var c = th.getAttribute('data-c');
            estado.orden = { c: c, d: (estado.orden.c === c && estado.orden.d === 'asc') ? 'desc' : 'asc' };
            verVista(1);
        });
        el('ig-anterior').addEventListener('click', function () { verVista(vista.pagina - 1); });
        el('ig-siguiente').addEventListener('click', function () { verVista(vista.pagina + 1); });
        el('ig-por-pagina').addEventListener('change', function () { vista.porPagina = Number(this.value); verVista(1); });

        el('ig-frecuentes').addEventListener('click', function (e) {
            var b = e.target.closest('button[data-f]');
            if (!b || ocupado) { return; }
            aplicarPlantilla(catalogo.fuentes[Number(b.getAttribute('data-f'))].plantillas[Number(b.getAttribute('data-p'))]);
        });
    }

    /* ------------------------------------------------------------------ arranque */

    pedir('catalogo')
        .then(leer)
        .then(function (r) {
            catalogo = r;
            var op = '';
            var frecuentes = '';
            r.fuentes.forEach(function (f, i) {
                op += '<option value="' + esc(f.c) + '">' + esc(f.t) + '</option>';
                f.plantillas.forEach(function (p, j) {
                    frecuentes += '<button type="button" data-f="' + i + '" data-p="' + j + '" title="' + esc(p.ayuda) + '">' + esc(p.t) + '</button>';
                });
            });
            el('ig-fuente').innerHTML = op;
            el('ig-frecuentes').innerHTML = frecuentes;
            var pp = '';
            r.limites.porPagina.forEach(function (n) { pp += '<option value="' + n + '">' + n + '</option>'; });
            el('ig-por-pagina').innerHTML = pp;
            vista.porPagina = r.limites.porPagina[0];
            conectar();
            elegirFuente(r.fuentes[0].c, false);
            el('ig-cargando').style.display = 'none';
            el('ig-cuerpo').style.display = '';
        })
        .catch(function (e) {
            sinRed(e);
            el('ig-cargando').innerHTML = 'No se pudo cargar el Informe general. Recargue la página.';
        });
})();
