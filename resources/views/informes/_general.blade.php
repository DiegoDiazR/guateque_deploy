{{--
    Informe general (2026-11-30): la persona arma el informe (de qué, filtros, columnas, agrupación y orden),
    lo ve en pantalla y lo descarga en Excel o PDF. La pantalla la pinta public/theme/js/customjs/informe_general.js
    con el catálogo que entrega InformeGeneralController@catalogo. Solo el Administrador.
--}}
<style>
    .ig-paso { border: 1px solid var(--linea, #dbe5e2); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; background: #fff; }
    .ig-paso > h4 { margin: 0 0 12px; font-size: 15px; font-weight: 700; color: var(--tinta, #10201c); }
    .ig-paso > h4 .ig-num { display: inline-block; width: 24px; height: 24px; line-height: 24px; border-radius: 50%; text-align: center;
        background: var(--primario-oscuro, #17756f); color: #fff; font-size: 13px; margin-right: 8px; }
    .ig-ayuda { color: var(--tenue, #4b5f5a); font-size: 13px; margin: 4px 0 0; }
    .ig-frecuentes { display: flex; flex-wrap: wrap; gap: 8px; }
    .ig-frecuentes button { border: 1px solid var(--linea-fuerte, #c3d2ce); background: var(--suave, #e9f6f5); color: var(--primario-oscuro, #17756f);
        border-radius: 999px; padding: 6px 14px; font-size: 13px; font-weight: 600; }
    .ig-frecuentes button:hover, .ig-frecuentes button:focus { background: var(--suave-fuerte, #c7e8e6); outline: none; }
    .ig-filtro { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 8px 0; border-top: 1px dashed var(--linea, #dbe5e2); }
    .ig-filtro:first-child { border-top: 0; }
    .ig-filtro .ig-filtro-nombre { flex: 0 0 240px; font-weight: 600; color: var(--tinta, #10201c); }
    .ig-filtro .ig-filtro-valor { flex: 1 1 320px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .ig-filtro .ig-filtro-valor input.form-control, .ig-filtro .ig-filtro-valor select.form-control { width: auto; min-width: 150px; display: inline-block; }
    .ig-filtro .ig-filtro-valor input.ig-largo { min-width: 280px; }
    .ig-filtro .ig-filtro-valor label.ig-opcion { font-weight: 400; margin: 0 10px 0 0; cursor: pointer; }
    .ig-filtro .ig-filtro-valor span.ig-entre { color: var(--tenue, #4b5f5a); }
    .ig-quitar { border: 0; background: transparent; color: var(--pendiente, #b4232a); font-size: 16px; padding: 4px 8px; }
    .ig-columnas { display: flex; flex-wrap: wrap; gap: 16px; }
    .ig-disponibles { flex: 1 1 420px; min-width: 280px; }
    .ig-elegidas { flex: 1 1 320px; min-width: 260px; }
    .ig-caja { border: 1px solid var(--linea, #dbe5e2); border-radius: 10px; max-height: 330px; overflow: auto; padding: 8px 12px; }
    .ig-caja h5 { margin: 10px 0 4px; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--tenue, #4b5f5a); }
    .ig-caja h5:first-child { margin-top: 2px; }
    .ig-caja label { display: block; font-weight: 400; margin: 0; padding: 3px 0; cursor: pointer; }
    .ig-caja label.ig-apagada { color: #9aa8a4; cursor: not-allowed; }
    .ig-elegidas ol { list-style: none; margin: 0; padding: 0; }
    .ig-elegidas li { display: flex; align-items: center; gap: 6px; padding: 4px 0; border-bottom: 1px solid var(--linea, #dbe5e2); }
    .ig-elegidas li:last-child { border-bottom: 0; }
    .ig-elegidas li span.ig-n { flex: 0 0 22px; color: var(--tenue, #4b5f5a); font-size: 12px; text-align: right; }
    .ig-elegidas li span.ig-t { flex: 1 1 auto; }
    .ig-elegidas li button { border: 1px solid var(--linea, #dbe5e2); background: #fff; border-radius: 6px; padding: 1px 7px; line-height: 20px; }
    .ig-elegidas li button[disabled] { opacity: .35; }
    .ig-vacio { color: var(--tenue, #4b5f5a); font-size: 13px; padding: 10px 2px; }
    .ig-acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 4px 0 14px; }
    .ig-resumen { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 8px; }
    .ig-resumen strong { font-size: 16px; }
    .ig-tabla-caja { overflow: auto; border: 1px solid var(--linea, #dbe5e2); border-radius: 10px; }
    table.ig-tabla { margin: 0; font-size: 13px; }
    table.ig-tabla thead th { background: var(--primario-oscuro, #17756f); color: #fff; white-space: nowrap; cursor: pointer; border: 0 !important; vertical-align: middle; }
    table.ig-tabla thead th:hover { text-decoration: underline; }
    table.ig-tabla td.ig-num { text-align: right; white-space: nowrap; }
    table.ig-tabla td.ig-cen { text-align: center; white-space: nowrap; }
    table.ig-tabla tfoot td { font-weight: 700; background: var(--suave, #e9f6f5); white-space: nowrap; }
    .ig-pie { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-top: 10px; }
    .ig-pie .btn[disabled] { opacity: .45; }
    @media (max-width: 767px) { .ig-filtro .ig-filtro-nombre { flex-basis: 100%; } }
</style>

<div id="ig" data-token="{{ csrf_token() }}">
    <div id="ig-cargando" class="ig-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando el Informe general…</div>

    <div id="ig-cuerpo" style="display: none;">
        <div class="ig-paso">
            <h4><i class="fa fa-star-o"></i>&nbsp; Informes frecuentes</h4>
            <div id="ig-frecuentes" class="ig-frecuentes"></div>
            <p class="ig-ayuda">Cada uno llena los pasos de abajo; después puede cambiarle lo que quiera.</p>
        </div>

        <div class="ig-paso">
            <h4><span class="ig-num">1</span>De qué quiere el informe</h4>
            <div class="row">
                <div class="col-md-5 col-sm-6 col-xs-12">
                    <label class="control-label" for="ig-fuente">Filas del informe</label>
                    <select id="ig-fuente" class="form-control"></select>
                    <p id="ig-fuente-ayuda" class="ig-ayuda"></p>
                </div>
                <div class="col-md-5 col-sm-6 col-xs-12">
                    <label class="control-label" for="ig-agrupar">Agrupar por</label>
                    <select id="ig-agrupar" class="form-control"></select>
                    <p class="ig-ayuda">Agrupado, el informe trae una fila por cada valor, con la cantidad y las sumas.</p>
                </div>
            </div>
        </div>

        <div class="ig-paso">
            <h4><span class="ig-num">2</span>Filtros <small>(todos opcionales)</small></h4>
            <div id="ig-filtros"></div>
            <div style="margin-top: 10px; max-width: 420px;">
                <select id="ig-filtro-nuevo" class="form-control" aria-label="Agregar un filtro"></select>
            </div>
        </div>

        <div class="ig-paso">
            <h4><span class="ig-num">3</span>Columnas</h4>
            <div class="ig-columnas">
                <div class="ig-disponibles">
                    <input id="ig-buscar-columna" type="text" class="form-control" placeholder="Buscar una columna…" autocomplete="off" style="margin-bottom: 8px;">
                    <div id="ig-disponibles" class="ig-caja"></div>
                    <p id="ig-nota-agrupado" class="ig-ayuda" style="display: none;">En un informe agrupado solo se pueden elegir columnas de valores: se suman por grupo.</p>
                </div>
                <div class="ig-elegidas">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; min-height: 40px;">
                        <strong>Columnas del informe (<span id="ig-cuenta">0</span>)</strong>
                        <button id="ig-quitar-todas" type="button" class="btn btn-default btn-sm">Quitar todas</button>
                    </div>
                    <div class="ig-caja"><ol id="ig-elegidas"></ol></div>
                    <div class="row" style="margin-top: 12px;">
                        <div class="col-xs-7">
                            <label class="control-label" for="ig-orden">Ordenar las filas por</label>
                            <select id="ig-orden" class="form-control"></select>
                        </div>
                        <div class="col-xs-5">
                            <label class="control-label" for="ig-sentido">Sentido</label>
                            <select id="ig-sentido" class="form-control">
                                <option value="asc">Ascendente</option>
                                <option value="desc">Descendente</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="ig-acciones">
            <button id="ig-ver" type="button" class="btn btn-info"><i class="fa fa-eye"></i> Ver vista previa</button>
            <button id="ig-excel" type="button" class="btn btn-success"><i class="fa fa-file-excel-o"></i> Descargar Excel</button>
            <button id="ig-pdf" type="button" class="btn btn-danger"><i class="fa fa-file-pdf-o"></i> Descargar PDF</button>
            <span id="ig-estado" class="ig-ayuda" role="status" aria-live="polite"></span>
        </div>

        <div id="ig-vista" style="display: none;">
            <div class="ig-resumen">
                <div><strong id="ig-total"></strong> <span id="ig-descripcion" class="ig-ayuda"></span></div>
                <div>
                    <label class="control-label" for="ig-por-pagina" style="margin-right: 6px;">Filas por página</label>
                    <select id="ig-por-pagina" class="form-control" style="width: auto; display: inline-block;"></select>
                </div>
            </div>
            <div class="ig-tabla-caja">
                <table class="table table-striped table-hover ig-tabla">
                    <thead><tr id="ig-cabecera"></tr></thead>
                    <tbody id="ig-filas"></tbody>
                    <tfoot><tr id="ig-totales"></tr></tfoot>
                </table>
            </div>
            <div class="ig-pie">
                <span id="ig-pagina" class="ig-ayuda"></span>
                <div>
                    <button id="ig-anterior" type="button" class="btn btn-default btn-sm"><i class="fa fa-angle-left"></i> Anterior</button>
                    <button id="ig-siguiente" type="button" class="btn btn-default btn-sm">Siguiente <i class="fa fa-angle-right"></i></button>
                </div>
            </div>
            <p class="ig-ayuda">El total de abajo suma todo el informe, no solo esta página. El Excel y el PDF traen el informe completo con el mismo orden.</p>
        </div>
    </div>
</div>
